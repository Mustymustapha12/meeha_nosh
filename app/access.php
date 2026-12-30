<?php
const ROLES = [
    "Administrator" => [
        "Dashboard",
        "Orders",
        "Sales",
        "Payments",
        "Customers",
        "Products",
        "Inventory",
        "Ingredients",
        "Recipes",
        "Production",
        "Purchases",
        "Suppliers",
        "Expenses",
        "Reports",
        "Closings",
        "Activity",
        "Users",
    ],
    "Manager" => [
        "Dashboard",
        "Orders",
        "Sales",
        "Payments",
        "Customers",
        "Products",
        "Inventory",
        "Ingredients",
        "Recipes",
        "Production",
        "Purchases",
        "Suppliers",
        "Expenses",
        "Reports",
        "Closings",
        "Activity",
    ],
    "Sales" => ["Orders", "Sales", "Customers"],
    "Cashier" => ["Payments", "Sales", "Orders", "Customers"],
    "Finance" => [
        "Payments",
        "Expenses",
        "Reports",
        "Closings",
        "Purchases",
        "Suppliers",
    ],
    "Inventory" => [
        "Inventory",
        "Ingredients",
        "Products",
        "Purchases",
        "Suppliers",
    ],
    "Production" => [
        "Production",
        "Recipes",
        "Inventory",
        "Ingredients",
        "Products",
    ],
    "Analyst" => ["Reports"],
];
const ACTIONS = [
    "Order" => "Orders",
    "Sale" => "Sales",
    "Payment" => "Payments",
    "Credit" => "Payments",
    "Expense" => "Expenses",
    "Purchase" => "Purchases",
    "Production" => "Production",
    "Customer" => "Customers",
    "Product" => "Products",
    "Ingredient" => "Ingredients",
    "Recipe" => "Recipes",
    "Supplier" => "Suppliers",
    "Adjustment" => "Inventory",
    "Plan" => "Production",
    "Status" => "Orders",
    "Reverse" => "Payments",
    "Close" => "Closings",
    "Opening" => "Payments",
    "Capital" => "Expenses",
    "Settings" => "Settings",
    "User" => "Users",
    "Password" => "Profile",
    "Backup" => "Recovery",
    "Restore" => "Recovery",
];
function identity($id)
{
    if (!$id) {
        return one(
            "SELECT 0 id,email,secret,epoch revision,1 enabled FROM admin",
        );
    }
    return one("SELECT * FROM staff WHERE id=? AND enabled=1", $id);
}
function fingerprint($person)
{
    global $admin;
    return hash(
        "sha256",
        json_encode([
            $person["id"],
            $person["secret"],
            $person["revision"],
            $admin["epoch"],
        ]),
    );
}
function owner()
{
    global $person;
    return $person && !$person["id"];
}
function hasRole(...$names)
{
    global $roles;
    return owner() || array_intersect($roles, $names);
}
function canRead($module)
{
    global $roles;
    if (owner() || $module === "Profile") {
        return true;
    }
    foreach ($roles as $role) {
        if (in_array($module, ROLES[$role] ?? [], true)) {
            return true;
        }
    }
    return false;
}
function canWrite($action)
{
    if (!isset(ACTIONS[$action]) || !canRead(ACTIONS[$action])) {
        return false;
    }
    if (owner() || $action === "Password") {
        return true;
    }
    if (in_array($action, ["Backup", "Restore", "Settings"])) {
        return false;
    }
    if (hasRole("Administrator", "Manager")) {
        return true;
    }
    return match ($action) {
        "Order", "Status", "Customer", "Sale" => hasRole("Sales", "Cashier"),
        "Payment" => hasRole("Cashier", "Finance"),
        "Credit",
        "Reverse",
        "Close",
        "Expense",
        "Capital",
        "Opening"
            => hasRole("Finance"),
        "Production", "Recipe", "Plan" => hasRole("Production"),
        "Adjustment",
        "Ingredient",
        "Product",
        "Purchase",
        "Supplier"
            => hasRole("Inventory"),
        default => false,
    };
}
function homePage()
{
    foreach (
        [
            "Dashboard",
            "Orders",
            "Production",
            "Inventory",
            "Payments",
            "Reports",
        ]
        as $p
    ) {
        if (canRead($p)) {
            return $p;
        }
    }
    return "Profile";
}
function canDocument($kind)
{
    return canRead("Reports") ||
        canRead(
            match ($kind) {
                "Order" => "Orders",
                "Purchase" => "Purchases",
                "Plan", "Production" => "Production",
                "Recipe" => "Recipes",
                "Adjustment" => "Inventory",
                "Expense", "Capital" => "Expenses",
                "Opening" => "Payments",
                default => "None",
            },
        );
}
function deny()
{
    http_response_code(403);
    exit('Access denied. <a href="./">Return to your workspace</a>');
}
function confirmAccountPassword()
{
    global $person;
    $current = field("current");
    $account = $person["email"];
    check(
        $current !== "",
        "Enter the current sign-in password for $account to authorize this change.",
    );
    if (!password_verify($current, $person["secret"])) {
        $hint =
            field("action") === "User" && $current === field("password")
                ? "Both password boxes contain the same entry. The staff password goes in the first box. "
                : "";
        throw new DomainException(
            $hint .
                "The current password did not match $account. Enter the password you use to sign in to Meeha’s Nosh. Check Caps Lock and any saved password your browser filled in.",
        );
    }
}
function staffChange($action)
{
    global $person, $admin;
    confirmAccountPassword();
    $password = field("password");
    $id = (int) field("id");
    if ($password !== "" || !$id || $action === "Password") {
        check(
            strlen($password) >= 12 && strlen($password) <= 72,
            $action === "User"
                ? "The staff password must be 12 to 72 bytes. Use at least 12 ordinary letters, numbers or symbols. Spaces at the ends do not count."
                : "Choose a new password of 12 to 72 bytes. Accented characters and emoji may use several bytes.",
        );
    }
    if ($action === "Password") {
        check(!owner(), "Use Settings to update the owner password.");
        query(
            "UPDATE staff SET secret=?,revision=revision+1 WHERE id=?",
            password_hash($password, PASSWORD_DEFAULT),
            $person["id"],
        );
        return ["Profile", "Changed own password"];
    }
    $old = $id ? one("SELECT * FROM staff WHERE id=?", $id) : [];
    $selected = $_POST["roles"] ?? [];
    check(
        is_array($selected) &&
            $selected &&
            !array_diff($selected, array_keys(ROLES)),
        "Select at least one role under Assign one or more roles to give this user access.",
    );
    check(
        !$id || ($old && $id != $person["id"]),
        "You cannot manage your own access here.",
    );
    check(
        owner() ||
            (!in_array("Administrator", $selected) &&
                !in_array(
                    "Administrator",
                    json_decode($old["grants_json"] ?? "[]", true),
                )),
        "Only the owner can manage administrators.",
    );
    $email = required("email");
    check(
        strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL),
        "Enter a valid staff email address, such as name@example.com, up to 190 characters.",
    );
    check(
        !one("SELECT id FROM admin WHERE email=?", $email),
        "This is the owner’s email. Enter a separate email for the staff member.",
    );
    check(
        !one("SELECT id FROM staff WHERE email=? AND id<>?", $email, $id),
        "A staff account already uses this email. Edit that account in Users, including if it is disabled, or enter another email.",
    );
    check(
        mb_strlen(required("name")) <= 120,
        "Shorten the full name to 120 characters or fewer.",
    );
    $data = [
        "name" => required("name"),
        "email" => $email,
        "grants_json" => json_encode(array_values(array_unique($selected))),
        "enabled" => field("enabled") === "1" ? 1 : 0,
        "secret" =>
            $password !== ""
                ? password_hash($password, PASSWORD_DEFAULT)
                : $old["secret"],
    ];
    if (!$id) {
        $id = add("staff", $data);
    } else {
        query(
            "UPDATE staff SET name=?,email=?,grants_json=?,enabled=?,secret=?,revision=revision+1 WHERE id=?",
            ...array_merge(array_values($data), [$id]),
        );
    }
    return [
        "Users",
        "User #$id · " .
        implode(", ", $selected) .
        ($data["enabled"] ? " enabled" : " disabled"),
    ];
}
function userScreen()
{
    global $person, $page;
    if ($page === "Profile") {
        echo '<section class="panel editor"><h3>' .
            h($person["name"]) .
            "</h3><p>" .
            h($person["email"]) .
            "</p>";
        formStart("Password");
        input("current", "Current password", "password");
        input("password", "New password · at least 12 characters", "password");
        save("Change password");
        echo "</section>";
        return;
    }
    $id = (int) ($_GET["id"] ?? 0);
    $r = $id ? one("SELECT * FROM staff WHERE id=?", $id) : [];
    if (isset($_GET["edit"]) || $id) {
        echo '<section class="panel editor"><div class=bar><h3>' .
            ($r ? "Edit user" : "Create user") .
            '</h3><a href="?p=Users">Cancel</a></div>';
        formStart("User");
        echo '<input type=hidden name=id value="' . $id . '">';
        input("name", "Full name", "text", $r["name"] ?? "");
        input("email", "Email", "email", $r["email"] ?? "");
        input(
            "password",
            $r
                ? "Staff password · leave blank to keep existing password"
                : "New staff password · at least 12 characters",
            "password",
            "",
            (bool) $r,
        );
        picker(
            "enabled",
            "Access",
            [1 => "Enabled", 0 => "Disabled"],
            $r["enabled"] ?? 1,
        );
        echo '<fieldset class="wide roles"><legend>Assign one or more roles</legend>';
        foreach (ROLES as $name => $pages) {
            if ($name === "Administrator" && !owner()) {
                continue;
            }
            $checked = in_array(
                $name,
                field("action") === "User"
                    ? $_POST["roles"] ?? []
                    : json_decode($r["grants_json"] ?? "[]", true),
            );
            echo '<label><input type=checkbox name="roles[]" value="' .
                $name .
                '" ' .
                ($checked ? "checked" : "") .
                "><span>" .
                $name .
                "<small>" .
                h(implode(", ", $pages)) .
                "</small></span></label>";
        }
        echo "</fieldset>";
        echo '<div class="wide"><strong>Authorize this change</strong><p>Signed in as ' .
            h($person["email"]) .
            ". Enter your own Meeha’s Nosh sign-in password below. The staff member will use the password above.</p></div>";
        input("current", "Your current sign-in password", "password");
        save($id ? "Save user" : "Create user");
        echo "</section>";
        return;
    }
    echo '<section class=panel><div class=bar><h3>Team access</h3><a class="btnx primary" href="?p=Users&edit=1">Create user</a></div><p>Disabled users lose access immediately. Only the owner can change administrators or restore backups.</p>';
    foreach (
        rows(
            "SELECT id,name,email,grants_json,enabled FROM staff ORDER BY name",
        )
        as $r
    ) {
        $assigned = json_decode($r["grants_json"], true);
        echo "<div class=watch><span><b>" .
            h($r["name"]) .
            "</b> · " .
            h($r["email"]) .
            "<br>" .
            h(implode(", ", $assigned)) .
            " · " .
            ($r["enabled"] ? "Enabled" : "Disabled") .
            "</span>";
        if (
            $person["id"] != $r["id"] &&
            (owner() || !in_array("Administrator", $assigned))
        ) {
            echo '<a class=btnx href="?p=Users&id=' .
                $r["id"] .
                '">Edit access</a>';
        }
        echo "</div>";
    }
    echo "</section>";
}
function validSession($identity, $session, $now)
{
    return $identity &&
        ($session["until"] ?? 0) > $now &&
        hash_equals(fingerprint($identity), $session["hash"] ?? "");
}
