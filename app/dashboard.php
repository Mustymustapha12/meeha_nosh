<?php
$s = summary($a, $b);
$low = reportRows("Low stock", $a, $b);
$pending = totalOf("SELECT COUNT(*) FROM docs WHERE status='Pending'");
$upcoming = reportRows("Upcoming", "2000-01-01", today());
if (!totalOf("SELECT COUNT(*) FROM items")) {
    echo '<section class="panel guide"><h3>Start with your stock</h3><p>Add ingredients and products, then enter opening quantities through Adjust stock. Create a recipe to start your first batch.</p><div class=tools><a href="?p=Ingredients&new=Ingredient">Add ingredient →</a><a href="?p=Products&new=Product">Add product →</a><a href="?p=Payments&new=Opening">Opening cash →</a></div></section>';
}
?>
<div class=bar><div class=tools><?php foreach (
    [
        "Today" => today(),
        "This week" => date("Y-m-d", strtotime("monday this week")),
        "This month" => date("Y-m-01"),
    ]
    as $label => $start
) {
    echo '<a class="period ' .
        ($a === $start && $b === today() ? "selected" : "") .
        '" href="?from=' .
        $start .
        '">' .
        $label .
        "</a>";
} ?></div><details><summary>Custom dates</summary><?php filters(); ?></details></div>
<div class=metrics>
<?php foreach (
    [
        "Revenue" => ["Sales", "shop", "Sales detail"],
        "Payments" => ["Payments", "wallet2", "Payments&match[Type]=Order"],
        "Expenses" => ["Expenses", "receipt", "Expenses"],
        "Net profit" => ["Estimated profit", "graph-up-arrow", "Overview"],
        "Orders #" => ["Orders", "bag", "Orders"],
        "Produced #" => ["Produced", "fire", "Production"],
        "Stock value" => ["Inventory value", "layers", "Stock at close"],
        "Outstanding" => ["Outstanding", "hourglass-split", "Outstanding"],
    ]
    as $k => [$title, $icon, $report]
) {
    echo '<a class="panel metric" href="?p=Reports&amp;report=' .
        h($report) .
        "&amp;from=" .
        ($k === "Outstanding" ? "2000-01-01" : $a) .
        "&amp;to=" .
        $b .
        '"><span><i class="bi bi-' .
        $icon .
        '"></i>' .
        $title .
        "</span><strong>" .
        h(formatMetric($k, $s[$k])) .
        "</strong></a>";
} ?>
</div>
<section class="panel quick"><h3>Quick actions</h3><div><?php foreach (
    [
        "Order" => "New order",
        "Sale" => "Record sale",
        "Payment" => "Payment",
        "Expense" => "Expense",
        "Purchase" => "Buy stock",
        "Production" => "Produce",
        "Customer" => "Customer",
    ]
    as $act => $label
) {
    linkAction($act, $label);
} ?><a class=btnx href="?p=Reports"><i class="bi bi-bar-chart"></i>Report</a></div></section>
<?php
$series = [];
$start =
    $a === $b
        ? date("Y-m-d", strtotime("$b -6 days"))
        : max($a, date("Y-m-d", strtotime("$b -30 days")));
$series = trendData($start, $b);
?>
<div class=split><section class=panel><h3>Business trends</h3><p><?= h(
    $start . " – " . $b,
) ?></p><div class=chart><canvas id=trend data-values="<?= h(
    json_encode($series),
) ?>"></canvas></div></section>
<section class=panel><h3>Kitchen watch</h3><p>Current orders and stock</p>
<?php foreach (
    [
        ["Low stock", count($low), "Low stock"],
        ["Pending orders", $pending, "Orders"],
        ["Upcoming orders", count($upcoming), "Upcoming"],
        ["Finished pieces · period end", $s["Finished stock #"], "Inventory"],
        ["Rejected · period", $s["Rejected #"], "Production"],
        ["Fulfilled · period", $s["Fulfilled #"], "Sales"],
    ]
    as [$l, $n, $t]
) {
    echo '<a class=watch href="?p=Reports&amp;report=' .
        urlencode($t) .
        ($t === "Orders" ? "&amp;match[Status]=Pending" : "") .
        "&amp;from=" .
        (in_array($t, ["Production", "Sales"]) ? $a : "2000-01-01") .
        "&amp;to=" .
        $b .
        '">' .
        $l .
        "<b>" .
        $n .
        " ›</b></a>";
} ?>
</section></div>
<section class=panel><h3>Best sellers</h3><?php tableView(
    reportRows("Sales by product", $a, $b),
    4,
); ?></section>
<section class=panel><h3>Recent orders</h3><?php tableView(
    reportRows("Orders", $a, $b),
    5,
); ?></section>
<section class=panel><h3>Recent payments</h3><?php tableView(
    reportRows("Payments", $a, $b),
    5,
); ?></section>
