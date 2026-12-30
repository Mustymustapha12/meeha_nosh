<?php
function h($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}
function check($ok, $message = "Please check the required fields.")
{
    if (!$ok) {
        throw new DomainException($message);
    }
}
function field($key, $fallback = "")
{
    return trim((string) ($_POST[$key] ?? $fallback));
}
function required($k)
{
    $v = field($k);
    check($v !== "", "Please enter $k.");
    return $v;
}
function validDay($v)
{
    check(
        date("Y-m-d", strtotime($v) ?: 0) === $v,
        "Choose a real calendar date in the date picker, using YYYY-MM-DD.",
    );
    return $v;
}
function today()
{
    return date("Y-m-d");
}
function day()
{
    return validDay(field("day", today()));
}
function scaled($v, $digits = 2)
{
    $v = $v === "" ? "0" : (string) $v;
    check(
        preg_match("/^\d{1,10}(?:\.\d{1," . $digits . '})?$/D', $v),
        "Enter a positive number with up to " . $digits . " decimal places.",
    );
    return (int) bcmul($v, "1" . str_repeat("0", $digits), 0);
}
function ratio($value, $mult, $div)
{
    check($div > 0);
    $n = bcdiv(bcadd(bcmul($value, $mult, 0), intdiv($div, 2), 0), $div, 0);
    check(bccomp($n, "99999999999999", 0) <= 0, "Value too large.");
    return (int) $n;
}
function decimal($n, $scale = 2)
{
    return bcdiv($n, 10 ** $scale, $scale);
}
function money($n)
{
    global $settings;
    return ($settings["currency"] === "NGN"
        ? "₦"
        : $settings["currency"] . " ") . number_format($n / 100, 2);
}
function fileUpload()
{
    if (empty($_FILES["file"]["name"])) {
        return null;
    }
    $f = $_FILES["file"];
    check(
        !$f["error"] && $f["size"] <= 2000000,
        "Use a PNG or JPEG under 2 MB.",
    );
    $size = @getimagesize($f["tmp_name"]);
    check(
        $size && in_array($size[2], [2, 3]) && $size[0] * $size[1] <= 8000000,
        "Choose a valid PNG or JPEG with at most 8 million pixels. Resize large photos first.",
    );
    $image = @imagecreatefromstring(file_get_contents($f["tmp_name"]));
    check(
        $image,
        "This image could not be opened. Save it as a new PNG or JPEG and upload it again.",
    );
    $dir = __DIR__ . "/../private/files";
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    $id = bin2hex(random_bytes(20)) . ".png";
    check(
        imagepng($image, "$dir/$id"),
        "The server could not store the image. Ask the owner to check storage space and upload folder permissions.",
    );
    return $id;
}
function logo()
{
    global $settings;
    return empty($settings["logo"])
        ? "assets/logo.png"
        : "?file=" . $settings["logo"];
}
$defaults = [
    "name" => "Meeha’s Nosh Services",
    "contact" => "",
    "currency" => "NGN",
    "timezone" => "Africa/Lagos",
    "order" => "ORD",
    "receipt" => "RCP",
    "invoice" => "INV",
    "tax" => "0",
    "delivery" => "0",
    "methods" => "Cash, Bank transfer",
    "categories" =>
        "Transportation, Delivery, Gas, Electricity, Salaries and wages, Rent, Equipment maintenance, Marketing, Administration, Other",
];
function optionsFor($k)
{
    global $settings;
    return array_filter(array_map("trim", explode(",", $settings[$k])));
}
function profile($setup)
{
    global $settings, $admin, $config;
    if ($setup) {
        check(
            strlen($config["SETUP_KEY"]) >= 20 &&
                hash_equals($config["SETUP_KEY"], field("key")),
            "The setup key does not match this installation. Copy SETUP_KEY from the private .env file without the quotation marks.",
        );
    } else {
        confirmAccountPassword();
    }
    $email = required("email");
    check(
        filter_var($email, FILTER_VALIDATE_EMAIL),
        "Enter a complete email address such as name@example.com.",
    );
    $pass = field("password");
    check(
        (!$setup && !$pass) || (strlen($pass) >= 12 && strlen($pass) <= 72),
        "Use 12 to 72 bytes for your password.",
    );
    foreach ($settings as $k => $v) {
        if ($k !== "logo" && isset($_POST[$k])) {
            $settings[$k] = field($k);
        }
    }
    check(
        in_array($settings["timezone"], timezone_identifiers_list()),
        "Choose a valid timezone such as Africa/Lagos.",
    );
    check(
        preg_match('/^[A-Z]{3}$/D', $settings["currency"]),
        "Enter a three-letter currency code in capitals, such as NGN.",
    );
    check($settings["name"], "Enter your business name.");
    check(
        optionsFor("methods"),
        "Add at least one payment method, such as Cash.",
    );
    check(optionsFor("categories"), "Add at least one expense category.");
    check(
        scaled($settings["tax"]) <= 10000,
        "Tax cannot exceed 100%. Enter 7.5 for a 7.5% rate.",
    );
    scaled($settings["delivery"]);
    foreach (["order", "invoice", "receipt"] as $k) {
        check(
            preg_match('/^[A-Za-z0-9-]{1,15}$/D', $settings[$k]),
            "For the $k prefix, use 1 to 15 letters, numbers or hyphens.",
        );
    }
    if ($logo = fileUpload()) {
        $settings["logo"] = $logo;
    }
    query(
        $setup
            ? "INSERT INTO admin(email,secret,settings,id) VALUES(?,?,?,1)"
            : "UPDATE admin SET email=?,secret=?,settings=? WHERE id=1",
        $email,
        $pass ? password_hash($pass, PASSWORD_DEFAULT) : $admin["secret"],
        json_encode($settings, JSON_THROW_ON_ERROR),
    );
}
