<?php
require "forms.php";
function url($changes)
{
    return "?" . h(http_build_query(array_merge($_GET, $changes)));
}
function linkAction($action, $title, $id = 0, $class = "btnx")
{
    global $actions, $nav;
    if (!canWrite($action)) {
        return;
    }
    $p = $actions[$action];
    echo '<a class="' .
        h($class) .
        '" href="?p=' .
        $p .
        "&amp;new=" .
        $action .
        "&amp;id=" .
        $id .
        '"><i class="bi bi-' .
        $nav[$p] .
        '"></i>' .
        h($title) .
        "</a>";
}
function tableView($data, $limit = false)
{
    global $type, $page, $document;
    if (!$data) {
        echo '<div class=blank><i class="bi bi-inbox"></i><h3>No records here yet</h3><p>Add a record or change your filters.</p></div>';
        return;
    }
    $count = count($data);
    $size = (int) ($_GET["size"] ?? 25);
    if (!in_array($size, [10, 25, 50, 100])) {
        $size = 25;
    }
    if (isset($_GET["print"])) {
        $limit = $count;
    }
    $offset = $limit
        ? 0
        : min(
            intdiv($count - 1, $size) * $size,
            max(0, (int) ($_GET["offset"] ?? 0)),
        );
    echo "<div class=scroll><table><thead><tr>";
    foreach (visible($data[0]) as $key => $v) {
        echo '<th><a href="' .
            url([
                "offset" => 0,
                "sort" => $key,
                "desc" => isset($_GET["desc"]) ? null : 1,
            ]) .
            '">' .
            h($key) .
            "</a></th>";
    }
    echo "<th></th></tr></thead><tbody>";
    foreach (array_slice($data, $offset, $limit ?: $size) as $r) {
        echo "<tr>";
        foreach (visible($r) as $k => $v) {
            $text = h($v);
            if ($k === "Status" || $k === "Availability") {
                $text =
                    '<span class="badgeX ' .
                    (in_array($v, [
                        "Completed",
                        "Delivered",
                        "In stock",
                        "Available",
                    ])
                        ? "good"
                        : "") .
                    '">' .
                    $text .
                    "</span>";
            }
            if ($k === "Reference" && isset($r["_doc"])) {
                $text =
                    '<a href="?p=' .
                    (canRead("Reports") ? "Reports" : $page) .
                    "&amp;doc=" .
                    $r["_doc"] .
                    '">' .
                    $text .
                    "</a>";
            }
            if ($k === "Product" && !empty($r["_photo"])) {
                $text =
                    '<img width=36 alt="" src="?file=' .
                    h($r["_photo"]) .
                    '"> ' .
                    $text;
            }
            if (
                is_numeric($v) &&
                in_array($k, [
                    "Amount",
                    "Balance",
                    "Cost",
                    "Total",
                    "Subtotal",
                    "Worth",
                    "Retail",
                    "Wholesale",
                    "Promo",
                    "Value",
                    "UnitCost",
                    "Before discounts",
                    "Inflows",
                    "Outflows",
                    "Net",
                    "ChangeDue",
                    "Running balance",
                    "Previous",
                    "Profit",
                    "Purchases",
                    "Discount",
                    "Credits",
                    "Losses",
                    "Opening cash",
                    "Closing cash",
                    "Cash in",
                    "Cash out",
                    "Difference",
                    "Counted",
                    "Gross",
                    "Revenue",
                    "Discount",
                    "Delivery",
                    "Received",
                    "Returned",
                ])
            ) {
                $text = h(money(round($v * 100)));
            }
            echo '<td data-label="' . h($k) . '">' . $text . "</td>";
        }
        echo "<td class=actions><div class=tools>";
        if (
            $page === "Reports" &&
            !$document &&
            ($href = drilldown($r, $type))
        ) {
            echo '<a href="' . $href . '">Details →</a>';
        }
        if (isset($r["_item"])) {
            if (in_array($type, ["Ingredients", "Products"])) {
                linkAction(rtrim($type, "s"), "Edit", $r["_item"]);
            }
            linkAction("Adjustment", "Adjust", $r["_item"]);
        }
        if (
            isset($r["_party"]) &&
            in_array($type, ["Customers", "Suppliers"])
        ) {
            linkAction(rtrim($type, "s"), "Edit", $r["_party"]);
        }
        if (isset($r["_party"])) {
            if (canRead("Reports")) {
                echo '<a href="?p=Reports&amp;report=Statements&amp;from=2000-01-01&amp;party=' .
                    $r["_party"] .
                    '">Statement</a>';
            }
            if ($r["Phone"]) {
                echo '<a href="https://wa.me/' .
                    preg_replace("/\D/", "", $r["Phone"]) .
                    '" rel=noreferrer>WhatsApp</a>';
            }
        }
        if (isset($r["_doc"])) {
            $id = $r["_doc"];
            echo '<a href="?p=' .
                (canRead("Reports") ? "Reports" : $page) .
                "&amp;doc=" .
                $id .
                '">View</a>';
            if ($type === "Recipes") {
                linkAction("Production", "Produce", $id);
            }
            if (
                isset($r["Status"]) &&
                !in_array($r["Status"], ["Cancelled", "Delivered"])
            ) {
                linkAction("Status", "Update", $id);
            }
            if (isset($r["Balance"]) && $r["Balance"] > 0) {
                linkAction("Payment", "Pay", $id);
            }
            if (isset($r["_cash"])) {
                echo '<a href="?p=' .
                    (canRead("Reports") ? "Reports" : $page) .
                    "&amp;doc=" .
                    $id .
                    "&amp;receipt=" .
                    $r["_cash"] .
                    '">Receipt</a>';
                if (
                    !$r["Reverses"] &&
                    in_array($r["Type"], [
                        "Order",
                        "Purchase",
                        "Expense",
                        "Capital",
                    ])
                ) {
                    linkAction("Reverse", "Reverse", $r["_cash"]);
                }
            }
        }
        echo "</div></td></tr>";
    }
    echo "</tbody></table></div>";
    if (!$limit) {
        echo '<div class="bar paging"><small>' . $count . " records</small>";
        if ($offset) {
            echo '<a href="' .
                url(["offset" => $offset - $size]) .
                '">← Previous</a>';
        }
        if ($offset + $size < $count) {
            echo '<a href="' .
                url(["offset" => $offset + $size]) .
                '">Next →</a>';
        }
        echo "</div>";
    }
}
function filters()
{
    global $page, $type, $a, $b, $before, $until, $reportGroups, $raw;
    echo '<form class=filters method=get><input type=hidden name=p value="' .
        $page .
        '">';
    if ($page === "Reports") {
        echo "<label>Report<select class=form-select name=report>";
        foreach ($reportGroups as $group => $values) {
            echo '<optgroup label="' . $group . '">';
            foreach ($values as $v) {
                echo "<option " .
                    ($type === $v ? "selected" : "") .
                    ">" .
                    $v .
                    "</option>";
            }
            echo "</optgroup>";
        }
        echo "</select></label>";
    }
    if (
        !in_array($type, [
            "Ingredients",
            "Inventory",
            "Products",
            "Customers",
            "Suppliers",
            "Low stock",
            "Out of stock",
            "Expired stock",
        ])
    ) {
        input("from", "From", "date", $a);
        input("to", "To", "date", $b);
    }
    if (
        in_array($type, [
            "Comparison",
            "Product comparison",
            "Sales growth",
            "Profit vs wastage",
        ])
    ) {
        input("since", "Compare from", "date", $before);
        input("until", "Compare to", "date", $until);
    }
    if ($type === "Statements") {
        picker(
            "party",
            "Account",
            ["" => "All"] +
                array_column(rows("SELECT id,name FROM parties"), "name", "id"),
            $_GET["party"] ?? "",
        );
    }
    if (!in_array($type, ["Comparison", "Overview"]) && $page !== "Dashboard") {
        input("search", "Search", "search", $_GET["search"] ?? "", true);
    }
    if ($page !== "Dashboard") {
        foreach (
            [
                "Product",
                "Item",
                "Category",
                "Account",
                "Status",
                "Method",
                "Type",
                "Tier",
                "Segment",
                "Channel",
                "Unit",
                "Availability",
                "Reason",
            ]
            as $key
        ) {
            $values = array_unique(array_filter(array_column($raw, $key)));
            if (
                !$values ||
                count($values) > 300 ||
                ($key === "Reason" && $type !== "Movements")
            ) {
                continue;
            }
            sort($values);
            picker(
                "match[" . $key . "]",
                $key,
                ["" => "All"] + array_combine($values, $values),
                $_GET["match"][$key] ?? "",
            );
        }
    }
    if (
        in_array($type, [
            "Sales",
            "Orders",
            "Outstanding",
            "Purchases",
            "Payments",
            "Upcoming",
        ])
    ) {
        $kind = $type === "Purchases" ? "Ingredient" : "Product";
        $list = rows(
            "SELECT id,CONCAT(name,' ',variant) display_name FROM items WHERE kind=? ORDER BY name",
            $kind,
        );
        picker(
            "itemFilter",
            "Contains " . $kind,
            ["" => "All"] + array_column($list, "display_name", "id"),
            $_GET["itemFilter"] ?? "",
        );
    }
    if ($page !== "Dashboard") {
        choose("size", "Rows", [10, 25, 50, 100], $_GET["size"] ?? 25);
    }
    echo '<button>Apply</button><a class=btnx href="?' .
        h(http_build_query(["p" => $page, "report" => $type])) .
        '">Reset</a></form>';
}
function exports()
{
    echo "<div class=tools>";
    foreach (["pdf", "xlsx", "csv"] as $ext) {
        echo '<a class=btnx href="' .
            url(["export" => $ext]) .
            '">' .
            strtoupper($ext) .
            "</a>";
    }
    global $document;
    if ($document || isset($_GET["print"])) {
        echo "<button id=print>Print</button>";
    } else {
        echo '<a class="btnx" href="' .
            url(["print" => 1, "offset" => 0]) .
            '">Print all</a>';
    }
    echo "</div>";
}
?>
<aside id=sidebar><a class=brand href="./"><img src="<?= h(
    logo(),
) ?>" alt=""><strong><?= h($settings["name"]) ?></strong></a>
<nav><?php foreach ($nav as $p => $icon) {
    if (
        $label =
            [
                "Dashboard" => "Overview",
                "Products" => "Kitchen",
                "Purchases" => "Business",
                "Settings" => "Manage",
            ][$p] ?? null
    ) {
        echo "<div class=eyebrow>" . $label . "</div>";
    }
    echo '<a href="?p=' .
        $p .
        '" class="' .
        ($p === $page ? "active" : "") .
        '"><i class="bi bi-' .
        $icon .
        '"></i>' .
        $p .
        "</a>";
} ?></nav>
<?php
formStart("Logout");
save("Sign out");
?></aside>
<main class=desk>
<header><button id=menu aria-label="Toggle navigation" aria-expanded="false" aria-controls=sidebar><i class="bi bi-list"></i></button><span><?= h(
    date("l, j F Y"),
) ?></span><div class=tools><a href="?p=<?= owner()
    ? "Settings"
    : "Profile" ?>" class=avatar><?= h(
    mb_strtoupper(mb_substr($person["email"], 0, 1)),
) ?></a></div></header>
<?php
if ($error) {
    echo "<div role=alert>" . h($error) . "</div>";
}
if (isset($_SESSION["notice"])) {
    echo "<div class=notice>" . h($_SESSION["notice"]) . "</div>";
    unset($_SESSION["notice"]);
}
?>
<div class=bar><h1><?= h($document ? $type : $page) ?></h1><div class=tools>
<?php if (!$special && !$form && !$document) {
    if ($page === "Dashboard") {
        linkAction("Order", "New order", 0, "btnx primary");
    } elseif ($page === "Reports") {
        exports();
    } else {
        foreach ($actions as $act => $p) {
            if ($p === $page && !in_array($act, ["Status", "Reverse"])) {
                linkAction(
                    $act,
                    [
                        "Close" => "Close period",
                        "Adjustment" => "Adjust stock",
                        "Opening" => "Opening balance",
                    ][$act] ??
                        "Add " . strtolower($act),
                    0,
                    "btnx primary",
                );
            }
        }
    }
} ?></div></div>
<?php if ($special) {
    if ($page === "Recovery") {
        recoveryScreen();
    } else {
        userScreen();
    }
} elseif ($form) {
    if ($page === "Settings") {
        echo '<div class="tools mb-3"><a href="?p=Users" class=btnx>Users & roles</a><a href="?p=Recovery" class=btnx>Backup & recovery</a></div>';
    }
    renderForm($form);
} elseif ($ticket) {
    ticketPreview($ticket, $width);
} elseif ($document) {
    echo '<section class=panel><div class=bar><div><img width=76 src="' .
        h(logo()) .
        '" alt=""><h3>' .
        h($settings["name"]) .
        "</h3>" .
        h($settings["contact"]) .
        "</div>";
    exports();
    echo "</div>";
    tableView($data, 10000);
    if (
        $file =
            one("SELECT attachment FROM docs WHERE id=?", $document)[
                "attachment"
            ] ?? null
    ) {
        echo '<a href="?file=' . h($file) . '">Open attachment</a>';
    }
    echo "</section>";
} elseif ($page === "Dashboard") {
    require "dashboard.php";
} else {
    if ($page === "Reports") {
        echo '<div class="tools shortcuts">';
        foreach (
            [
                "Overview",
                "Comparison",
                "Sales by product",
                "Cash flow",
                "Low stock",
                "Out of stock",
                "Expired stock",
                "Statements",
            ]
            as $t
        ) {
            echo '<a class=btnx href="?p=Reports&amp;report=' .
                urlencode($t) .
                '">' .
                $t .
                "</a>";
        }
        echo "</div>";
    }
    if ($page === "Reports") {
        echo '<div class="tools periods">';
        foreach ($periods as $label => $values) {
            echo '<a class=period href="' .
                url($values + ["offset" => 0]) .
                '">' .
                $label .
                "</a>";
        }
        echo "</div>";
    }
    filters();
    if (isset($_GET["print"])) {
        echo "<h3>" .
            h($settings["name"]) .
            "</h3><p>" .
            h($a . " – " . $b) .
            "</p>";
    }
    echo "<section class=panel><div class=bar><h3>" . h($type) . "</h3>";
    if ($page !== "Reports") {
        exports();
    }
    echo "</div>";
    if (
        $page === "Reports" &&
        count($data) &&
        in_array($type, [
            "Sales by product",
            "Sales by customer",
            "Expense categories",
            "Production by product",
            "Daily sales",
            "Weekly sales",
            "Monthly sales",
            "Quarterly sales",
            "Annual sales",
            "Receipts by method",
        ])
    ) {
        $values = [];
        foreach (array_slice($data, 0, 12) as $r) {
            $values[] = [
                $r["Segment"] ??
                ($r["Category"] ?? ($r["Product"] ?? $r["Method"])),
                $r["Revenue"] ??
                ($r["Subtotal"] ??
                    ($r["Amount"] ?? ($r["Usable"] ?? $r["Net"]))),
            ];
        }
        echo '<div class=chart><canvas id=analysis data-chart="' .
            h(json_encode($values)) .
            '" data-title="' .
            h($type) .
            '"></canvas></div>';
    }
    if ($type === "Comparison") {
        $values = [];
        foreach ([[$a, $b], [$before, $until]] as [$start, $end]) {
            $s = summary($start, $end);
            $values[] = [
                "label" => "$start – $end",
                "data" => [
                    $s["Revenue"] / 100,
                    $s["Expenses"] / 100,
                    $s["Gross profit"] / 100,
                    $s["Net profit"] / 100,
                ],
            ];
        }
        echo '<div class=chart><canvas id=compare data-values="' .
            h(json_encode($values)) .
            '"></canvas></div>';
    }
    if ($sums) {
        echo '<div class="tools mb-3">';
        foreach ($sums as $k => $v) {
            echo "<strong>" .
                h(
                    $k .
                        " · " .
                        (in_array($k, [
                            "Pieces",
                            "Usable",
                            "Rejected",
                            "Produced",
                            "Sold",
                            "Orders",
                        ])
                            ? $v
                            : money(bcmul($v, 100, 0))),
                ) .
                "</strong>";
        }
        echo "</div>";
    }
    tableView($data);
    echo "</section>";
} ?></main>
