<?php
ini_set("display_errors", "0");
header(
    "Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'",
);
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: no-referrer");
session_start([
    "use_strict_mode" => 1,
    "cookie_httponly" => true,
    "cookie_samesite" => "Strict",
    "cookie_secure" => !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off",
]);
// Reject malformed request shapes before rendering or validating values.
foreach ([$_GET, $_POST] as $source => $params) {
    foreach ($params as $k => $v) {
        $collection =
            $source === 0
                ? $k === "match"
                : in_array(
                    $k,
                    ["stock", "measure", "units", "value", "roles"],
                    true,
                );
        if (
            $collection !== is_array($v) ||
            ($collection && (count($v) > 100 || array_filter($v, "is_array")))
        ) {
            http_response_code(400);
            exit("Invalid form data. Please reload and try again.");
        }
    }
}
require "../app/db.php";
require "../app/common.php";
require "../app/access.php";
require "../app/recovery.php";
$admin = one("SELECT * FROM admin");
$settings = ($admin ? json_decode($admin["settings"], true) : []) + $defaults;
date_default_timezone_set($settings["timezone"]);
$person = identity((int) ($_SESSION["uid"] ?? 0));
$auth=validSession($person,$_SESSION,time());
if (!$auth) {
    $person = [];
}
$roles = json_decode($person["grants_json"] ?? "[]", true);
if ($auth) {
    $_SESSION["until"] = time() + 1800;
}
if (isset($_GET["file"])) {
    $f = $_GET["file"];
    if (
        !is_string($f) ||
        !preg_match('/^[a-f0-9]{40}\.png$/D', $f) ||
        !is_file("../private/files/$f")
    ) {
        http_response_code(404);
        exit();
    }
    if ($f !== ($settings["logo"] ?? "")) {
        if (!$auth) {
            deny();
        }
        $doc = one("SELECT kind FROM docs WHERE attachment=?", $f);
        if (
            $doc
                ? !canDocument($doc["kind"])
                : !one("SELECT id FROM items WHERE photo=?", $f) ||
                    (!canRead("Products") && !canRead("Reports"))
        ) {
            deny();
        }
    }
    header("Content-Type: image/png");
    readfile("../private/files/$f");
    exit();
}
$page = $auth ? $_GET["p"] ?? homePage() : ($admin ? "Login" : "Setup");
if ($auth && (!is_string($page) || !canRead($page))) {
    deny();
}
$csrf = $_SESSION["csrf"] ??= bin2hex(random_bytes(32));
$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        check(
            hash_equals($csrf, field("csrf")),
            "This form is out of date. Refresh this page, sign in if prompted and try again.",
        );
        $action = required("action");
        if ($action === "Logout") {
            if ($auth) {
                add("audit", [
                    "event" => "Logout",
                    "detail" => "Signed out",
                    "actor" => $person["email"],
                    "token" => bin2hex(random_bytes(24)),
                ]);
            }
            session_destroy();
            header("Location: ./");
            exit();
        }
        if (!$auth) {
            check($action === $page, "Your session expired. Sign in again.");
            $ip = $_SERVER["REMOTE_ADDR"];
            query(
                "DELETE FROM attempts WHERE at_time<NOW()-INTERVAL 15 MINUTE",
            );
            check(
                one("SELECT COUNT(*) n FROM attempts WHERE ip=?", $ip)["n"] < 6,
                "Too many attempts. Try again in 15 minutes.",
            );
            query("INSERT INTO attempts(ip) VALUES(?)", $ip);
            if ($admin) {
                $candidate =
                    strcasecmp(field("email"), $admin["email"]) === 0
                        ? identity(0)
                        : one(
                            "SELECT * FROM staff WHERE email=? AND enabled=1",
                            field("email"),
                        );
                check(
                    password_verify(
                        field("password"),
                        $candidate["secret"] ?? $admin["secret"],
                    ) && $candidate,
                    "Sign-in failed. Check the email and password for this site. If you still cannot sign in, ask the owner to check your access.",
                );
            }
        } elseif (!canWrite($action)) {
            deny();
        }
        $db->beginTransaction();
        if ($admin) {
            $admin = one("SELECT * FROM admin WHERE id=1 FOR UPDATE");
            $settings = json_decode($admin["settings"], true) + $defaults;
            date_default_timezone_set($settings["timezone"]);
            if ($auth) {
                check(
                    ($fresh = identity($person["id"])) &&
                        hash_equals(fingerprint($fresh), $_SESSION["hash"]),
                    "Your access changed. Sign in again.",
                );
            } else {
                check(
                    ($fresh = identity($candidate["id"])) &&
                        hash_equals(
                            fingerprint($fresh),
                            fingerprint($candidate),
                        ),
                    "Sign in again.",
                );
            }
        }
        $token = required("token");
        check(
            strlen($token) === 48 &&
                !one("SELECT id FROM audit WHERE token=?", $token),
            "Already saved. Refresh to see your records.",
        );
        $detail = "";
        $target = $page;
        if (!$auth) {
            if (!$admin) {
                profile(true);
            }
            $admin = one("SELECT * FROM admin");
            $person = identity($candidate["id"] ?? 0);
            $roles = json_decode($person["grants_json"] ?? "[]", true);
            $target = homePage();
        } elseif ($action === "Settings") {
            check(
                !one("SELECT id FROM staff WHERE email=?", field("email")),
                "That email is assigned to a team member.",
            );
            profile(false);
        } elseif (in_array($action, ["User", "Password"])) {
            [$target, $detail] = staffChange($action);
        } elseif (in_array($action, ["Backup", "Restore"])) {
            [$target, $detail, $download] = recoverBusiness($action);
        } else {
            require "../app/operations.php";
            [$target, $detail] = operate($action);
        }
        add("audit", [
            "token" => $token,
            "event" => $action,
            "detail" => $detail,
            "actor" => $person["email"],
        ]);
        $db->commit();
        if (!empty($download)) {
            header("Content-Type: application/octet-stream");
            header(
                'Content-Disposition: attachment; filename="meeha-' .
                    date("Ymd-His") .
                    '.enc"',
            );
            echo $download;
            exit();
        }
        if ($action === "Restore") {
            session_destroy();
            header("Location: ./");
            exit();
        }
        if (!$auth || in_array($action, ["Settings", "Password"])) {
            session_regenerate_id(true);
            $person = identity($person["id"]);
            $_SESSION = [
                "uid" => $person["id"],
                "until" => time() + 1800,
                "hash" => fingerprint($person),
            ];
            if (!$auth) {
                query("DELETE FROM attempts WHERE ip=?", $ip);
            }
        }
        $_SESSION["notice"] =
            $action === "Login" ? "Welcome back." : $action . " saved.";
        header(
            "Location: ?p=" .
                urlencode(canRead($target) ? $target : homePage()),
        );
        exit();
    } catch (Throwable $ex) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $error =
            $ex instanceof DomainException
                ? $ex->getMessage()
                : "The server could not complete your request. Reload and check whether the record exists before retrying. If this continues, tell the owner which page you used and when.";
        if ($auth && in_array($action ?? "", ["User", "Password", "Settings", "Backup", "Restore"], true)) {
            $error .= " For security, re-enter any required passwords or passphrases before retrying.";
        }
        if (!$auth) {
            $person = [];
        }
        if (!($ex instanceof DomainException)) {
            error_log(
                get_class($ex) .
                    " " .
                    $ex->getCode() .
                    " " .
                    $ex->getFile() .
                    " " .
                    $ex->getLine(),
            );
        }
    }
}
require "../app/view.php";
