<?php
function choose($name, $label, $values, $default = "", $map = false)
{
    echo "<label>" .
        h($label) .
        '<select class="form-select" name="' .
        h($name) .
        '">';
    foreach ($values as $k => $v) {
        if (!$map) {
            $k = $v;
        }
        echo '<option value="' .
            h($k) .
            '" ' .
            ((string) $k === field($name, $default) ? "selected" : "") .
            ">" .
            h($v) .
            "</option>";
    }
    echo "</select></label>";
}
function picker($name, $label, $list, $default = "")
{
    choose($name, $label, $list, $default, true);
}
function numberInput($key, $label, $value = 0)
{
    input($key, $label, "number", $value);
}
function pieces($name, $label, $default = 1)
{
    echo "<label>" .
        h($label) .
        '<input class=form-control type=number min=0 step=".001" name="' .
        $name .
        '" required value="' .
        h(field($name, $default)) .
        '"></label>';
}
function attachment($label)
{
    echo "<label>" .
        h($label) .
        ' · optional PNG/JPEG<input class=form-control type=file name=file accept="image/png,image/jpeg"></label>';
}
function notes($required = false)
{
    input("notes", "Notes", "text", "", !$required);
}
function method()
{
    choose("method", "Payment method", optionsFor("methods"));
}
function batchFields()
{
    input("batch", "Lot number", "text", "", true);
    input("expiry", "Expiry", "date", "", true);
}
function entryRows($a, $list, $recipe)
{
    global $settings;
    echo '<div class="wide lines" data-kind="' .
        $a .
        '" data-tax="' .
        h($settings["tax"]) .
        '">';
    $initial = $_POST["stock"] ?? array_column($recipe, "item");
    if (!$initial) {
        $initial = [""];
    }
    foreach ($initial as $i => $key) {
        echo '<div class="entry"><label>' .
            (in_array($a, ["Sale", "Order"]) ? "Product" : "Ingredient") .
            '<select required name="stock[]" class=form-select><option value="">Choose…</option>';
        foreach ($list as $r) {
            echo '<option value="' .
                $r["id"] .
                '" data-price="' .
                ($r["promo"] ?: $r["price"]) .
                '" data-wholesale="' .
                $r["wholesale"] .
                '" data-unit="' .
                h($r["unit"]) .
                '" data-worth="' .
                $r["worth"] .
                '" data-qty="' .
                $r["qty"] .
                '" ' .
                ($key == $r["id"] ? "selected" : "") .
                ">" .
                h(
                    $r["name"] .
                        " " .
                        $r["variant"] .
                        " · " .
                        decimal($r["qty"], 3) .
                        " " .
                        $r["unit"],
                ) .
                "</option>";
        }
        $step = in_array($a, ["Sale", "Order"]) ? "1" : "0.001";
        echo '</select></label><label>Quantity<input class=form-control name="units[]" required type=number min="' .
            $step .
            '" step="' .
            $step .
            '" value="' .
            h(
                $_POST["units"][$i] ??
                    (isset($recipe[$i]) ? decimal($recipe[$i]["qty"], 3) : 1),
            ) .
            '"></label>';
        if (!in_array($a, ["Order", "Sale"])) {
            echo '<label>Unit<select class=form-select name="measure[]">';
            foreach (
                [
                    "" => "As stocked",
                    "kg" => "kg",
                    "g" => "g",
                    "ml" => "ml",
                    "L" => "L",
                    "pcs" => "pcs",
                    "packs" => "packs",
                ]
                as $u => $label
            ) {
                echo '<option value="' .
                    $u .
                    '" ' .
                    (($_POST["measure"][$i] ?? "") === $u ? "selected" : "") .
                    ">" .
                    $label .
                    "</option>";
            }
            echo "</select></label>";
        }
        if ($a === "Purchase") {
            echo '<label>Line cost<input name="value[]" type=number min=".01" step=".01" required class=form-control value="' .
                h($_POST["value"][$i] ?? "") .
                '"></label>';
        }
        echo '<output></output><button type=button aria-label="Remove line" class=remove>×</button></div>';
    }
    echo "<button type=button id=append>＋ Add another item</button></div>";
}
function renderForm($a)
{
    global $admin, $settings, $page;
    $edit = (int) ($_GET["id"] ?? 0);
    $items = rows("SELECT * FROM items ORDER BY name");
    $stock = [];
    $products = [];
    $ingredients = [];
    $sell = [];
    foreach ($items as $i) {
        $stock[$i["id"]] =
            $i["name"] .
            " " .
            $i["variant"] .
            " · " .
            decimal($i["qty"], 3) .
            " " .
            $i["unit"];
        if ($i["kind"] === "Ingredient") {
            $ingredients[] = $i;
        } else {
            $products[$i["id"]] = $i["name"] . " " . $i["variant"];
            if ($i["availability"] === "Available") {
                $sell[] = $i;
            }
        }
    }
    $parties = rows("SELECT * FROM parties ORDER BY name");
    $customers = ["" => "Walk-in"];
    $suppliers = [];
    foreach ($parties as $p) {
        if ($p["kind"] === "Customer") {
            $customers[$p["id"]] = $p["name"] . " · " . $p["tier"];
        } else {
            $suppliers[$p["id"]] = $p["name"];
        }
    }
    echo '<section class="panel editor"><div class="bar"><h3>' .
        h($a) .
        '</h3><a class=btnx href="?p=' .
        urlencode($page) .
        '">Cancel</a></div>';
    formStart($a);
    if (
        !in_array($a, [
            "Settings",
            "Product",
            "Ingredient",
            "Customer",
            "Supplier",
            "Close",
        ])
    ) {
        input("day", "Date", "date", today());
    }
    switch ($a) {
        case "Product":
        case "Ingredient":
            $r = $edit
                ? one("SELECT * FROM items WHERE id=? AND kind=?", $edit, $a)
                : [];
            echo '<input type=hidden name=id value="' . $edit . '">';
            input("name", "Name", "text", $r["name"] ?? "");
            input("category", "Category", "text", $r["category"] ?? "");
            if ($a === "Product") {
                input(
                    "variant",
                    "Flavour, size, finish or pack",
                    "text",
                    $r["variant"] ?? "",
                    true,
                );
                foreach (
                    [
                        "price" => "Retail price",
                        "wholesale" => "Wholesale · 0 uses retail offer",
                        "promo" => "Promotion · 0 disables",
                    ]
                    as $key => $title
                ) {
                    numberInput($key, $title, decimal($r[$key] ?? 0));
                }
                choose(
                    "availability",
                    "Availability",
                    ["Available", "Unavailable", "Archived"],
                    $r["availability"] ?? "",
                );
                attachment("Product photo");
            } elseif (!$edit) {
                choose("unit", "Stock unit", [
                    "kg",
                    "g",
                    "L",
                    "ml",
                    "pcs",
                    "packs",
                ]);
            }
            pieces(
                "minimum",
                "Alert when at or below",
                decimal($r["minimum"] ?? 0, 3),
            );
            break;
        case "Customer":
        case "Supplier":
            $contact = $edit
                ? one("SELECT * FROM parties WHERE id=? AND kind=?", $edit, $a)
                : [];
            echo '<input type=hidden name=id value="' . $edit . '">';
            input("name", "Name", "text", $contact["name"] ?? "");
            input(
                "phone",
                "Phone with country code",
                "tel",
                $contact["phone"] ?? "",
                true,
            );
            input("email", "Email", "email", $contact["email"] ?? "", true);
            input(
                "address",
                "Address",
                "text",
                $contact["address"] ?? "",
                true,
            );
            if ($a === "Customer") {
                choose(
                    "tier",
                    "Pricing",
                    ["Retail", "Wholesale"],
                    $contact["tier"] ?? "Retail",
                );
            } else {
                input("tier", "Supplies", "text", $contact["tier"] ?? "", true);
            }
            input("notes", "Notes", "text", $contact["notes"] ?? "", true);
            break;
        case "Order":
        case "Sale":
            picker("party", "Customer", $customers);
            choose("tier", "Pricing", ["Retail", "Wholesale"]);
            choose("service", "Fulfilment", ["Pickup", "Delivery"]);
            input("due", "Scheduled for", "datetime-local", "", true);
            entryRows($a, $sell, []);
            numberInput("discount", "Discount");
            numberInput("extra", "Delivery charge");
            echo '<span hidden id=delivery data-fee="' .
                h($settings["delivery"]) .
                '"></span>';
            numberInput("paid", "Received now");
            method();
            notes();
            break;
        case "Purchase":
            picker("party", "Supplier", $suppliers);
            entryRows($a, $ingredients, []);
            numberInput("paid", "Paid now");
            method();
            batchFields();
            notes();
            break;
        case "Recipe":
        case "Production":
        case "Plan":
            if ($a === "Production") {
                picker(
                    "plan",
                    "Production plan",
                    ["" => "Unplanned batch"] +
                        array_column(
                            rows(
                                "SELECT d.id, CONCAT(d.ref,' · ',i.name,' · ',d.expected/1000,' on ',d.day) title FROM docs d JOIN items i ON d.item=i.id WHERE d.kind='Plan' AND d.status IS NULL ORDER BY d.day",
                            ),
                            "title",
                            "id",
                        ),
                    $_GET["plan"] ?? "",
                );
            }
            $recipe = $edit
                ? one("SELECT * FROM docs WHERE kind='Recipe' AND id=?", $edit)
                : [];
            picker(
                "item",
                "Finished product",
                $products,
                $recipe["item"] ?? "",
            );
            pieces(
                "expected",
                "Expected pieces",
                isset($recipe["expected"])
                    ? decimal($recipe["expected"], 3)
                    : 10,
            );
            if ($a === "Production" && $recipe) {
                echo "<button class=wide type=button id=scaleRecipe>Scale recipe to expected pieces</button>";
            }
            if ($a !== "Plan") {
                entryRows(
                    $a,
                    $ingredients,
                    $recipe
                        ? rows("SELECT * FROM entries WHERE doc=?", $edit)
                        : [],
                );
                numberInput(
                    "extra",
                    "Direct costs",
                    decimal($recipe["extra"] ?? 0),
                );
            }
            if ($a === "Production") {
                pieces(
                    "qty",
                    "Usable pieces",
                    isset($recipe["expected"])
                        ? decimal($recipe["expected"], 3)
                        : 10,
                );
                pieces("waste", "Rejected pieces", 0);
                method();
                batchFields();
            }
            notes();
            break;
        case "Adjustment":
            picker("item", "Stock item", $stock, $edit);
            choose("label", "Reason", [
                "Opening stock",
                "Increase",
                "Decrease",
                "Damaged",
                "Expired",
                "Wastage",
            ]);
            pieces("qty", "Quantity in stock unit");
            numberInput("amount", "Total value added · increases only");
            batchFields();
            notes(true);
            break;
        case "Status":
            echo '<input type=hidden name=id value="' . $edit . '">';
            choose("status", "New order status", [
                "Confirmed",
                "Preparing",
                "Ready",
                "Completed",
                "Delivered",
                "Cancelled",
                "Pending",
            ]);
            break;
        case "Credit":
            echo "<p class=wide>Reduce revenue on a fulfilled sale. Enter the tax-inclusive amount. Any overpayment is refunded now. Returned food is not restocked.</p>";
            picker(
                "id",
                "Fulfilled order",
                array_column(
                    rows(
                        "SELECT id,ref FROM docs WHERE status IN ('Completed','Delivered') ORDER BY id DESC",
                    ),
                    "ref",
                    "id",
                ),
            );
            numberInput("amount", "Credit amount");
            input("memo", "Reason");
            method();
            break;
        case "Payment":
            $list = [];
            foreach (
                rows(
                    "SELECT d.*,p.name,COALESCE((SELECT SUM(amount) FROM credits WHERE doc=d.id),0) credit,COALESCE((SELECT SUM(amount) FROM cash WHERE doc=d.id),0) paid FROM docs d LEFT JOIN parties p ON p.id=d.party WHERE d.kind IN ('Order','Purchase') AND COALESCE(d.status,'')!='Cancelled' ORDER BY d.id DESC",
                )
                as $d
            ) {
                $list[$d["id"]] =
                    $d["ref"] .
                    " · " .
                    ($d["name"] ?? "Walk-in") .
                    " · " .
                    money($d["total"] - $d["credit"] - abs($d["paid"])) .
                    " due";
            }
            picker("id", "Order or purchase", $list, $edit);
            echo "<p>Refunding a payment reopens the balance. For a price reduction use Add credit.</p>";
            choose("direction", "Type", ["Payment", "Refund"]);
            input("memo", "Reference or reason", "text", "", true);
            numberInput("amount", "Amount");
            method();
            break;
        case "Reverse":
            echo '<input type=hidden name=id value="' . $edit . '">';
            input("memo", "Reason for reversal");
            break;
        case "Opening":
        case "Expense":
        case "Capital":
            if ($a === "Expense") {
                choose("label", "Category", optionsFor("categories"));
            }
            numberInput("amount", "Amount");
            method();
            notes();
            attachment("Supporting receipt");
            break;
        case "Close":
            echo '<div class="wide tools"><button type=button data-start="' .
                today() .
                '">Daily</button><button type=button data-start="' .
                date("Y-m-d", strtotime("monday this week")) .
                '">Weekly</button><button type=button data-start="' .
                date("Y-m-01") .
                '">Monthly</button></div>';
            method();
            input("from", "Start", "date", $_GET["from"] ?? today());
            input("to", "End", "date", $_GET["to"] ?? today());
            numberInput("amount", "Actual closing balance");
            notes(true);
            break;
        case "Settings":
            foreach (
                [
                    "name" => "Business name",
                    "contact" => "Address & contact",
                    "currency" => "Currency code · no conversion",
                    "timezone" => "Time zone",
                    "order" => "Order prefix",
                    "receipt" => "Receipt prefix",
                    "invoice" => "Invoice prefix",
                    "tax" => "Tax % · 0 disables",
                    "delivery" => "Default delivery charge",
                    "methods" => "Payment methods · comma separated",
                    "categories" => "Expense categories · comma separated",
                ]
                as $k => $l
            ) {
                input($k, $l, "text", $settings[$k], $k === "contact");
            }
            attachment("Replacement logo");
            input("email", "Admin email", "email", $admin["email"]);
            input("password", "New password", "password", "", true);
            input("current", "Current password", "password");
            break;
    }
    echo "<strong class=wide id=estimate></strong>";
    save("Save " . strtolower($a));
    echo "</section>";
}
