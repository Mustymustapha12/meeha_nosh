<?php
require __DIR__ . "/../app/db.php";
require __DIR__ . "/../app/common.php";
require __DIR__ . "/../app/operations.php";
require __DIR__ . "/../app/thermal.php";
$settings = $defaults;
date_default_timezone_set("Africa/Lagos");
function expect($actual, $expected)
{
    if ($actual != $expected) {
        throw new Exception("$actual != $expected");
    }
}
function postOp($action, $data)
{
    $_POST = $data;
    operate($action);
    return one("SELECT MAX(id) n FROM docs")["n"];
}
require __DIR__ . "/../app/accounting.php";
require __DIR__ . "/../app/analytics.php";
function lineRevenue()
{
    return array_sum(
        array_column(
            lineSales("Sales by product", today(), today()),
            "Revenue",
        ),
    );
}
$beforeLines = lineRevenue();
$base = summary(today(), today());
$db->beginTransaction();
try {
    postOp("Ingredient", ["name" => "Flour", "unit" => "kg"]);
    $f = one("SELECT MAX(id) n FROM items")["n"];
    postOp("Product", ["name" => "Beef", "price" => "500"]);
    $p = one("SELECT MAX(id) n FROM items")["n"];
    postOp("Supplier", ["name" => "Mill"]);
    $supplier = one("SELECT MAX(id) n FROM parties")["n"];
    $line = ["stock" => [$f], "units" => [2]];
    postOp(
        "Purchase",
        $line + [
            "party" => $supplier,
            "value" => [2000],
            "paid" => 2000,
            "method" => "Cash",
        ],
    );
    postOp("Adjustment", [
        "item" => $f,
        "qty" => 2,
        "amount" => 4000,
        "label" => "Increase",
        "notes" => "test",
    ]);
    expect(item($f)["worth"], 600000);
    $batch = [
        "stock" => [$f],
        "units" => [500],
        "measure" => ["g"],
        "expected" => 10,
        "item" => $p,
        "extra" => 250,
        "method" => "Cash",
    ];
    $recipe = postOp("Recipe", $batch);
    expect(doc($recipe)["total"], 100000);
    postOp("Production", $batch + ["qty" => 10]);
    expect(item($f)["qty"], 3500);
    expect(item($p)["worth"], 100000);
    $order = postOp("Order", [
        "stock" => [$p],
        "units" => [4],
        "discount" => 100,
        "extra" => 50,
        "tier" => "Retail",
        "service" => "Pickup",
        "paid" => 500,
        "method" => "Cash",
    ]);
    expect(doc($order)["total"], 195000);
    expect(paid($order), 50000);
    postOp("Status", ["id" => $order, "status" => "Completed"]);
    postOp("Status", ["id" => $order, "status" => "Delivered"]);
    expect(item($p)["qty"], 6000);
    expect(doc($order)["cost"], 40000);
    postOp("Payment", ["id" => $order, "amount" => 1450, "method" => "Cash"]);
    expect(paid($order), 195000);
    try {
        pay($order, 1);
        throw new Exception("overpayment accepted");
    } catch (DomainException) {
    }
    postOp("Payment", [
        "id" => $order,
        "direction" => "Refund",
        "amount" => 50,
        "method" => "Cash",
    ]);
    expect(paid($order), 190000);
    postOp("Expense", ["amount" => 200, "label" => "Gas", "method" => "Cash"]);
    $s = summary(today(), today());
    foreach (
        [
            "Revenue" => 195000,
            "Payments" => 190000,
            "Net profit" => 135000,
            "Closing cash" => -55000,
            "Outstanding" => 5000,
            "Stock value" => 585000,
        ]
        as $k => $v
    ) {
        expect($s[$k] - $base[$k], $v);
    }
    postOp("Credit", [
        "id" => $order,
        "amount" => 150,
        "memo" => "Quality",
        "method" => "Cash",
    ]);
    expect(paid($order), 180000);
    $s = summary(today(), today());
    expect($s["Revenue"] - $base["Revenue"], 180000);
    expect($s["Outstanding"] - $base["Outstanding"], 0);
    $pending = postOp("Order", [
        "stock" => [$p, $p],
        "units" => [1, 2],
        "tier" => "Retail",
        "service" => "Delivery",
    ]);
    postOp("Status", ["id" => $pending, "status" => "Cancelled"]);
    expect(item($p)["qty"], 6000);
    try {
        move($order, $p, -7000, "Sale");
        throw new Exception("negative inventory");
    } catch (DomainException) {
    }
    $plan = postOp("Plan", ["item" => $p, "expected" => 10]);
    postOp("Production", $batch + ["plan" => $plan, "qty" => 10]);
    expect(doc($plan)["status"], "Completed");
    expect(
        totalOf(
            "SELECT SUM(a.qty) FROM allocations a JOIN moves m ON m.id=a.outgoing WHERE m.item=?",
            $f,
        ),
        1000,
    );
    $settings["tax"] = "10";
    $taxed = postOp("Sale", [
        "stock" => [$p],
        "units" => [1],
        "paid" => 550,
        "method" => "Cash",
        "tier" => "Retail",
        "service" => "Pickup",
    ]);
    expect(doc($taxed)["tax"], 5000);
    postOp("Credit", [
        "id" => $taxed,
        "amount" => 275,
        "memo" => "Partial concession",
        "method" => "Cash",
    ]);
    expect(paid($taxed), 27500);
    expect(summary(today(), today())["Revenue"] - $base["Revenue"], 205000);
    postOp("Close", [
        "from" => today(),
        "to" => today(),
        "notes" => "Check bank",
        "amount" => 0,
        "method" => "Bank transfer",
    ]);
    $close = json_decode(
        one("SELECT snapshot FROM closings ORDER BY id DESC LIMIT 1")[
            "snapshot"
        ],
        true,
    );
    expect($close["Channel"], "Bank transfer");
    expect($close["Difference"], -$close["Closing cash"]);
    expect(lineRevenue() - $beforeLines, 2050);
    $daily = groupedSales("Daily sales", today(), today());
    expect($daily[0]["Revenue"] * 100, $base["Revenue"] + 205000);
    require __DIR__ . "/../app/insights.php";
    $ledger = statements(today(), today(), $supplier);
    expect(end($ledger)["Running balance"], 0);
    $expense = postOp("Expense", [
        "amount" => 340,
        "method" => "Cash",
        "label" => "Gas",
    ]);
    $entry = totalOf("SELECT id FROM cash WHERE doc=?", $expense);
    $expected = summary(today(), today())["Net profit"] + 34000;
    postOp("Reverse", ["id" => $entry, "memo" => "Entered twice"]);
    expect(summary(today(), today())["Net profit"], $expected);
    try {
        postOp("Reverse", ["id" => $entry, "memo" => "Repeat"]);
        throw new Exception("Duplicate reversal");
    } catch (DomainException) {
    }
    $before = item($f);
    query("SAVEPOINT test_batch");
    try {
        postOp("Production", [
            "stock" => [$f, $f],
            "units" => [1, 50],
            "item" => $p,
            "expected" => 10,
            "qty" => 10,
        ]);
        throw new Exception("Insufficient ingredients accepted");
    } catch (DomainException) {
        query("ROLLBACK TO SAVEPOINT test_batch");
    }
    expect(item($f)["worth"], $before["worth"]);
    expect(item($f)["qty"], $before["qty"]);
    expect(convertUnit(2000, "L", "ml"), 2000000);
    postOp("Customer", ["name" => "Fictional customer"]);
    $buyer = totalOf("SELECT MAX(id) FROM parties");
    $booking = postOp("Order", [
        "stock" => [$p],
        "units" => [1],
        "tier" => "Retail",
        "service" => "Pickup",
        "party" => $buyer,
        "paid" => 250,
        "method" => "Cash",
    ]);
    $ledger = statements(today(), today(), $buyer);
    expect(end($ledger)["Running balance"], 300);
    postOp("Payment", [
        "id" => $booking,
        "direction" => "Refund",
        "amount" => 250,
        "method" => "Cash",
    ]);
    postOp("Status", ["id" => $booking, "status" => "Cancelled"]);
    $ledger = statements(today(), today(), $buyer);
    expect(end($ledger)["Running balance"], 0);
    expect(ticket($pending)["stamp"], "CANCELLED");
    expect(ticket($order, 0, true)["title"], "Order summary");
    expect(ticket($expense, $entry)["stamp"], "REVERSED");
    $rev = totalOf("SELECT id FROM cash WHERE reversal=?", $entry);
    expect(ticket($expense, $rev)["stamp"], "REVERSAL");
    $refund = totalOf(
        "SELECT id FROM cash WHERE doc=? AND amount<0 LIMIT 1",
        $booking,
    );
    expect(ticket($booking, $refund)["stamp"], "REFUND");
    expect(ticket($order, $entry), []);
    echo "Ledger tests passed\n";
} finally {
    $db->rollBack();
}
