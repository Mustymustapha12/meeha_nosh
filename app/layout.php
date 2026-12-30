<?php
require "forms.php";
function url($changes)
{
    return "?" . h(http_build_query(array_merge($_GET, $changes)));
}
function linkAction($action, $title, $id = 0, $class = "btnx")
{
    global $actions, $nav;
    if(!canWrite($action))return;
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
    $offset = $limit ? 0 : max(0, (int) ($_GET["offset"] ?? 0));
    echo "<div class=scroll><table><thead><tr>";
    foreach (visible($data[0]) as $key => $v) {
        echo '<th><a href="' .
            url(["sort" => $key, "desc" => isset($_GET["desc"]) ? null : 1]) .
            '">' .
            h($key) .
            "</a></th>";
    }
    echo "<th></th></tr></thead><tbody>";
    foreach (array_slice($data, $offset, $limit ?: 25) as $r) {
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
                    '<a href="?p=' . (canRead('Reports')?'Reports':$page) . '&amp;doc=' .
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
        if (isset($r["_item"])) {
            if (in_array($type, ["Ingredients", "Products"])) {
                linkAction(rtrim($type, "s"), "Edit", $r["_item"]);
            }
            linkAction("Adjustment", "Adjust", $r["_item"]);
        }
        if (isset($r["_party"])&&canRead("Reports")) {
            echo '<a href="?p=Reports&amp;report=Statements&amp;from=2000-01-01&amp;party=' .
                $r["_party"] .
                '">Statement</a>';
            if ($r["Phone"]) {
                echo '<a href="https://wa.me/' .
                    preg_replace("/\D/", "", $r["Phone"]) .
                    '" rel=noreferrer>WhatsApp</a>';
            }
        }
        if (isset($r["_doc"])) {
            $id = $r["_doc"];
            echo '<a href="?p=' . (canRead('Reports')?'Reports':$page) . '&amp;doc=' . $id . '">View</a>';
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
                echo '<a href="?p=' . (canRead('Reports')?'Reports':$page) . '&amp;doc=' .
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
                url(["offset" => $offset - 25]) .
                '">← Previous</a>';
        }
        if ($offset + 25 < $count) {
            echo '<a href="' . url(["offset" => $offset + 25]) . '">Next →</a>';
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
        ])
    ) {
        input("from", "From", "date", $a);
        input("to", "To", "date", $b);
    }
    if ($type === "Comparison") {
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
            choose(
                "match[" . $key . "]",
                $key,
                array_merge([""], $values),
                $_GET["match"][$key] ?? "",
            );
        }
    }
    echo "<button>Apply</button></form>";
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
    echo "<button id=print>Print</button></div>";
}
?>
<aside><a class=brand href="./"><img src="<?= h(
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
<header><button id=menu aria-label="Toggle navigation"><i class="bi bi-list"></i></button><span><?= h(
    date("l, j F Y"),
) ?></span><div class=tools><a href="?p=<?=owner()?"Settings":"Profile"?>" class=avatar><?= h(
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
<?php if (!$special&&!$form && !$document) {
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
<?php if($special){
if($page==="Recovery")recoveryScreen();else userScreen();
} elseif ($form) {
if($page==='Settings')echo '<div class="tools mb-3"><a href="?p=Users" class=btnx>Users & roles</a><a href="?p=Recovery" class=btnx>Backup & recovery</a></div>';
    renderForm($form);
} elseif($ticket){ticketPreview($ticket,$width);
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
    filters();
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
    if ($sums) {
        echo '<div class="tools mb-3">';
        foreach ($sums as $k => $v) {
            echo "<strong>" .
                h(
                    $k .
                        " · " .
                        (in_array($k, ["Pieces", "Usable", "Rejected"])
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
