<?php
ini_set("display_errors", "0");
header(
    "Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'",
);
header("X-Content-Type-Options: nosniff");
session_start([
    "use_strict_mode" => 1,
    "cookie_httponly" => true,
    "cookie_samesite" => "Strict",
    "cookie_secure" => !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off",
]);
require "../app/db.php";
require "../app/common.php";
$admin = one("SELECT * FROM admin");
$settings = ($admin ? json_decode($admin["settings"], true) : []) + $defaults;
date_default_timezone_set($settings["timezone"]);
$auth =
    $admin &&
    ($_SESSION["until"] ?? 0) > time() &&
    ($_SESSION["hash"] ?? "") === hash("sha256", $admin["secret"]);
if ($auth) {
    $_SESSION["until"] = time() + 1800;
}
if (isset($_GET["file"])) {
    $f = $_GET["file"];
    if (
        !preg_match('/^[a-f0-9]{40}\.png$/D', $f) ||
        (!$auth && $f !== ($settings["logo"] ?? "")) ||
        !is_file("../private/files/$f")
    ) {
        http_response_code(404);
        exit();
    }
    header("Content-Type: image/png");
    readfile("../private/files/$f");
    exit();
}
$page = $auth ? $_GET["p"] ?? "Dashboard" : ($admin ? "Login" : "Setup");
$csrf = $_SESSION["csrf"] ??= bin2hex(random_bytes(32));
$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        check(
            hash_equals($csrf, field("csrf")),
            "Refresh this page and try again.",
        );
        $action = required("action");
        if ($action === "Logout") {
            session_destroy();
            header("Location: ./");
            exit();
        }
        if (!$auth) {
            check($action === $page, "Your session expired. Sign in again.");
            $ip = $_SERVER["REMOTE_ADDR"];
            check(
                count(
                    rows(
                        "SELECT ip FROM attempts WHERE ip=? AND at_time>NOW()-INTERVAL 15 MINUTE",
                        $ip,
                    ),
                ) < 6,
                "Too many attempts. Try again in 15 minutes.",
            );
            query("INSERT INTO attempts(ip) VALUES(?)", $ip);
            if ($admin) {
                check(
                    password_verify(field("password"), $admin["secret"]) &&
                        field("email") === $admin["email"],
                    "Check your email and password.",
                );
            }
        }
        $db->beginTransaction();
        if ($admin) {
            one("SELECT id FROM admin WHERE id=1 FOR UPDATE");
        }
        $token = required("token");
        check(
            strlen($token) === 48 &&
                !one("SELECT id FROM audit WHERE token=?", $token),
            "Already saved. Refresh to see your records.",
        );
        $target = "Dashboard";
        $detail = "";
        if (in_array($action, ["Setup", "Settings"])) {
            check(
                ($action === "Setup" && !$admin) ||
                    ($action === "Settings" && $auth),
            );
            profile(!$admin);
        } elseif ($auth) {
            require "../app/operations.php";
            [$target, $detail] = operate($action);
        }
        add("audit", [
            "token" => $token,
            "event" => $action,
            "detail" => $detail,
        ]);
        $db->commit();
        if (!$auth || $action === "Settings") {
            session_regenerate_id(true);
            $_SESSION = [
                "until" => time() + 1800,
                "hash" => hash(
                    "sha256",
                    one("SELECT secret FROM admin")["secret"],
                ),
            ];
            if (!$auth) {
                query("DELETE FROM attempts WHERE ip=?", $ip);
            }
        }
        $_SESSION["notice"] =
            $action === "Login" ? "Welcome back." : $action . " saved.";
        header("Location: ?p=" . urlencode($target));
        exit();
    } catch (Throwable $ex) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $error =
            $ex instanceof DomainException
                ? $ex->getMessage()
                : "Unable to save. Check your entries and try again.";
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
