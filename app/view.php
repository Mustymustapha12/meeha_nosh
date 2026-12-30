<?php
function formStart($action)
{
    global $csrf;
    echo '<form method="post" enctype="multipart/form-data"><input type=hidden name=csrf value="' .
        $csrf .
        '"><input type=hidden name=token value="' .
        bin2hex(random_bytes(24)) .
        '"><input type=hidden name=action value="' .
        h($action) .
        '">';
}
function input($name, $label, $type = "text", $default = "", $optional = false)
{
    $value = $type === "password" ? "" : field($name, $default);
    global $page;
    $autocomplete = "";
    if ($type === "password") {
        $hint =
            $name === "current" || ($name === "password" && $page === "Login")
                ? "current-password"
                : ($name === "password"
                    ? "new-password"
                    : "off");
        $autocomplete = ' autocomplete="' . $hint . '"';
    }
    echo "<label>" .
        h($label) .
        ($optional ? " <small>Optional</small>" : "") .
        '<input class="form-control" name="' .
        h($name) .
        '" type="' .
        $type .
        '" value="' .
        h($value) .
        '" ' .
        ($optional ? "" : "required") .
        $autocomplete .
        " " .
        ($type === "number" ? 'min="0" step="0.01" inputmode="decimal"' : "") .
        "></label>";
}
function save($name = "Save changes")
{
    echo '<button class="primary">' . h($name) . "</button></form>";
}
if ($auth) {
    require "reports.php";
}
?>
<!doctype html><html lang=en><meta charset=utf-8><meta name=viewport content="width=device-width,initial-scale=1"><title><?= h(
    $page . " · " . $settings["name"],
) ?></title>
<link rel=stylesheet href="assets/bootstrap.min.css"><link rel=stylesheet href="assets/bootstrap-icons.min.css"><link rel=stylesheet href="style.css">
<script defer src="assets/chart.umd.min.js"></script><script defer src="ui.js"></script>
<body>
<?php if (!$auth): ?>
<main class="welcome"><section class="poster"><img src="<?= h(
    logo(),
) ?>" alt="Business logo"><div><b>THE KITCHEN DESK</b><h1>From the first fold<br>to the last sale.</h1></div></section>
<section class="signin"><img src="<?= h(logo()) ?>" alt=""><b><?= h(
    $settings["name"],
) ?></b>
<h2><?= $admin ? "Welcome back" : "Set up your kitchen" ?></h2><p><?= $admin
    ? "Sign in to manage your business."
    : "Use the setup key from your private configuration." ?></p>
<?php
if ($error) {
    echo "<div role=alert>" . h($error) . "</div>";
}
formStart($page);
if (!$admin) {
    input("key", "Setup key", "password");
    input("name", "Business name", "text", $settings["name"]);
    input("currency", "Currency code", "text", "NGN");
}
input("email", "Email address", "email");
input(
    "password",
    $admin ? "Password" : "Password · 12 or more characters",
    "password",
);
save($admin ? "Sign in →" : "Create account");
?>
</section></main>
<?php else:require "layout.php";endif; ?></body></html>
