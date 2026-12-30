<?php
require __DIR__ . "/../app/access.php";
$person = ["id" => 1, "secret" => "fixture", "revision" => 1];
$admin = ["epoch" => 1];
foreach (
    [
        "Administrator" => ["User", "Expense", "Close"],
        "Manager" => ["Order", "Reverse", "Adjustment"],
        "Inventory" => ["Purchase", "Supplier", "Ingredient"],
        "Production" => ["Recipe", "Production", "Plan"],
        "Sales" => ["Sale", "Customer", "Status"],
        "Cashier" => ["Order", "Payment", "Sale"],
        "Finance" => ["Credit", "Reverse", "Close"],
        "Analyst" => [],
    ]
    as $role => $actions
) {
    $roles = [$role];
    foreach ($actions as $action) {
        if (!canWrite($action)) {
            throw new Exception("Missing $role $action");
        }
    }
    foreach (["Restore", "Backup", "Settings"] as $action) {
        if (canWrite($action)) {
            throw new Exception("Unexpected $role $action");
        }
    }
    if (canWrite("User") !== ($role === "Administrator")) {
        throw new Exception("User management boundary");
    }
    if ($role === "Analyst") {
        foreach (array_keys(ACTIONS) as $action) {
            if ($action !== "Password" && canWrite($action)) {
                throw new Exception("Analyst is read only");
            }
        };
    }
}
$roles = ["Sales", "Production"];
if (
    !canWrite("Order") ||
    !canWrite("Recipe") ||
    canWrite("Credit") ||
    canRead("Activity") ||
    canDocument("Expense")
) {
    throw new Exception("Combined roles");
}
$old = fingerprint($person);
$person["revision"]++;
if ($old === fingerprint($person)) {
    throw new Exception("Access invalidation");
}
$person["id"] = 0;
foreach (array_keys(ACTIONS) as $action) {
    if (!canWrite($action)) {
        throw new Exception("Owner $action");
    }
}
echo "Role matrix passed\n";
