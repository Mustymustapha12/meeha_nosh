<?php
const INSIGHTS = [
    "Profit and loss",
    "Sales detail",
    "Product comparison",
    "Least sold",
    "Customer ranking",
    "Repeat customers",
    "New customers",
    "Supplier balances",
    "Stock at close",
    "Out of stock",
    "Expired stock",
    "Damaged stock",
    "Cash reconciliation",
    "Closing history",
    "Order breakdown",
    "Production vs sales",
    "Profit vs wastage",
    "Discounts",
    "Sales growth",
];
function insights($type, $a, $b)
{
    global $before, $until;
    switch ($type) {
        case "Profit and loss":
            $s = summary($a, $b);
            $out = [];
            foreach (
                [
                    "Revenue",
                    "Cost of goods sold",
                    "Gross profit",
                    "Expenses",
                    "Stock losses",
                    "Net profit",
                ]
                as $k
            ) {
                $out[] = ["Measure" => $k, "Value" => decimal($s[$k])];
            }
            return $out;
        case "Sales detail":
            return lineSales($type, $a, $b);
        case "Sales growth":
        case "Product comparison":
            $group =
                $type === "Product comparison"
                    ? "Sales by product"
                    : "Sales by category";
            $now = array_column(lineSales($group, $a, $b), null, "Segment");
            $past = array_column(
                lineSales($group, $before, $until),
                null,
                "Segment",
            );
            $out = [];
            foreach (array_keys($now + $past) as $k) {
                $x = $now[$k]["Revenue"] ?? "0.00";
                $y = $past[$k]["Revenue"] ?? "0.00";
                $out[] = [
                    "Segment" => $k,
                    "Revenue" => $x,
                    "Previous" => $y,
                    "Change" => bcsub($x, $y, 2),
                    "Growth" =>
                        $y != 0
                            ? round((100 * ($x - $y)) / abs($y), 1) . "%"
                            : "—",
                    "Gross" => $now[$k]["Gross"] ?? "0.00",
                ];
            }
            return $out;
        case "Least sold":
            $stock = array_column(
                lineSales("Sales by product", $a, $b),
                null,
                "Segment",
            );
            foreach (
                rows(
                    "SELECT name,variant FROM items WHERE kind='Product' AND availability<>'Archived'",
                )
                as $item
            ) {
                $name = $item["name"] . " " . $item["variant"];
                $stock[$name] ??= [
                    "Segment" => $name,
                    "Pieces" => 0,
                    "Subtotal" => 0,
                    "Revenue" => 0,
                    "Cost" => 0,
                    "Gross" => 0,
                ];
            }
            usort($stock, fn($l, $r) => $l["Pieces"] <=> $r["Pieces"]);
            return $stock;
        case "Customer ranking":
        case "Repeat customers":
        case "Customer performance":
            return rows(
                "SELECT p.id _party,p.name Account,p.phone Phone,p.tier Tier,SUM(x.sale) Orders,SUM(x.net)/100 Revenue,MAX(x.day) Latest FROM parties p JOIN docs d ON d.party=p.id JOIN (SELECT t.doc,t.day,1 sale,d.total-d.tax net FROM history t JOIN docs d ON d.id=t.doc WHERE invoice IS NOT NULL AND t.day BETWEEN ? AND ? UNION ALL SELECT doc,day,0,tax-amount FROM credits WHERE day BETWEEN ? AND ?) x ON x.doc=d.id GROUP BY p.id,p.name,p.phone,p.tier " .
                    ($type === "Repeat customers"
                        ? "HAVING SUM(x.sale)>1 "
                        : "") .
                    "ORDER BY Revenue DESC",
                $a,
                $b,
                $a,
                $b,
            );
        case "New customers":
            return rows(
                "SELECT id _party,name Account,phone Phone,tier Tier,joined Date FROM parties WHERE kind='Customer' AND joined BETWEEN ? AND ? ORDER BY joined DESC",
                $a,
                $b,
            );
        case "Supplier balances":
            return rows(
                "SELECT p.id _party,p.name Account,p.phone Phone,SUM(d.total)/100 Purchases,SUM(d.total+COALESCE((SELECT SUM(amount) FROM cash WHERE doc=d.id AND day<=?),0))/100 Balance FROM parties p JOIN docs d ON d.party=p.id WHERE d.kind='Purchase' AND d.day<=? GROUP BY p.id,p.name,p.phone ORDER BY Balance DESC",
                $b,
                $b,
            );
        case "Stock at close":
            return rows(
                "SELECT i.name Item,i.variant Variant,i.kind Type,i.unit Unit,COALESCE(SUM(m.qty),0)/1000 Quantity,COALESCE(SUM(m.amount),0)/100 Worth FROM items i LEFT JOIN moves m ON m.item=i.id AND m.day<=? GROUP BY i.id,i.name,i.variant,i.kind,i.unit",
                $b,
            );
        case "Out of stock":
            return array_values(
                array_filter(
                    reportRows("Inventory", $a, $b),
                    fn($r) => $r["Quantity"] == 0,
                ),
            );
        case "Expired stock":
            return reportRows(
                "Expiry",
                "1000-01-01",
                date("Y-m-d", strtotime(today() . " -1 day")),
            );
        case "Damaged stock":
            return array_values(
                array_filter(
                    reportRows("Wastage", $a, $b),
                    fn($r) => $r["Reason"] === "Damaged",
                ),
            );
        case "Cash reconciliation":
            $out = [];
            foreach (
                array_unique(
                    array_merge(
                        optionsFor("methods"),
                        array_column(
                            rows("SELECT DISTINCT method FROM cash"),
                            "method",
                        ),
                    ),
                )
                as $method
            ) {
                $s = summary($a, $b, $method);
                $r = ["Method" => $method];
                foreach (
                    ["Opening cash", "Cash in", "Cash out", "Closing cash"]
                    as $key
                ) {
                    $r[$key] = decimal($s[$key]);
                }
                $count = null;
                foreach (
                    rows(
                        "SELECT snapshot FROM closings WHERE start_day=? AND end_day=? ORDER BY id DESC",
                        $a,
                        $b,
                    )
                    as $close
                ) {
                    $c = json_decode($close["snapshot"], true);
                    if (($c["Channel"] ?? "Cash") === $method) {
                        $count = $c["Actual cash"];
                        break;
                    }
                }
                $r["Counted"] = $count === null ? "—" : decimal($count);
                $r["Difference"] =
                    $count === null
                        ? "—"
                        : decimal($count - $s["Closing cash"]);
                $out[] = $r;
            }
            return $out;
        case "Closing history":
            return rows(
                "SELECT id Revision,start_day Start,end_day End,notes Notes FROM closings WHERE end_day BETWEEN ? AND ? ORDER BY id DESC",
                $a,
                $b,
            );
        case "Order breakdown":
            return rows(
                "SELECT status Status,COUNT(*) Orders,SUM(IF(status='Cancelled',0,total))/100 Amount FROM docs WHERE kind='Order' AND day BETWEEN ? AND ? GROUP BY status",
                $a,
                $b,
            );
        case "Production vs sales":
            return rows(
                "SELECT i.name Product,i.variant Variant,SUM(IF(m.reason='Production',m.qty,0))/1000 Produced,-SUM(IF(m.reason='Sale',m.qty,0))/1000 Sold,SUM(m.qty)/1000 StockChange FROM moves m JOIN items i ON i.id=m.item WHERE i.kind='Product' AND m.day BETWEEN ? AND ? GROUP BY i.id,i.name,i.variant",
                $a,
                $b,
            );
        case "Profit vs wastage":
            $out = [];
            foreach ([[$a, $b], [$before, $until]] as [$start, $end]) {
                $s = summary($start, $end);
                $out[] = [
                    "Period" => "$start – $end",
                    "Revenue" => decimal($s["Revenue"]),
                    "Profit" => decimal($s["Net profit"]),
                    "Losses" => decimal($s["Stock losses"]),
                    "Rejected" => $s["Rejected #"],
                ];
            }
            return $out;
        case "Discounts":
            return rows(
                "SELECT d.id _doc,d.day Date,d.ref Reference,COALESCE(p.name,'Walk-in') Account,d.discount/100 Discount,d.total/100 Total FROM docs d LEFT JOIN parties p ON p.id=d.party WHERE d.kind='Order' AND d.status<>'Cancelled' AND d.discount>0 AND d.day BETWEEN ? AND ?",
                $a,
                $b,
            );
    }
}
function drilldown($row, $type)
{
    global $a, $b;
    $report = "";
    $match = [];
    if (isset($row["Measure"])) {
        $report =
            [
                "Revenue" => "Sales detail",
                "Sales credits" => "Credits",
                "Payments" => "Payments",
                "Expenses" => "Expenses",
                "Cost of goods sold" => "Sales detail",
                "Stock losses" => "Wastage",
                "Outstanding" => "Outstanding",
                "Stock value" => "Stock at close",
                "Purchases" => "Purchases",
                "Orders #" => "Orders",
                "Fulfilled #" => "Sales",
                "Produced #" => "Production",
                "Sold #" => "Sales detail",
                "Rejected #" => "Production",
                "Finished stock #" => "Stock at close",
                "Closing cash" => "Cash reconciliation",
            ][$row["Measure"]] ?? "";
        if ($row["Measure"] === "Payments") {
            $match = ["Type" => "Order"];
        }
    }
    if (isset($row["Segment"])) {
        $key =
            [
                "Sales by product" => "Product",
                "Product comparison" => "Product",
                "Least sold" => "Product",
                "Sales by customer" => "Account",
                "Sales by channel" => "Channel",
                "Sales by category" => "Category",
                "Sales growth" => "Category",
            ][$type] ?? null;
        if ($key) {
            $report = "Sales detail";
            $match = [$key => $row["Segment"]];
        }
    }
    if ($type === "Order breakdown") {
        $report = "Orders";
        $match = ["Status" => $row["Status"]];
    }
    if ($type === "Production by product") {
        $report = "Production";
        $match = ["Product" => $row["Product"]];
    }
    if ($type === "Expense categories") {
        $report = "Expenses";
        $match = ["Category" => $row["Category"]];
    }
    if (
        in_array($type, [
            "Cash reconciliation",
            "Cash flow",
            "Receipts by method",
        ])
    ) {
        $report = "Payments";
        $match = ["Method" => $row["Method"]];
        if ($type === "Receipts by method") {
            $match["Type"] = "Order";
        }
    }
    if (!$report) {
        return "";
    }
    return "?" .
        h(
            http_build_query([
                "p" => "Reports",
                "report" => $report,
                "from" => $report === "Outstanding" ? "2000-01-01" : $a,
                "to" => $b,
                "match" => $match,
            ]),
        );
}
function statements($a, $b, $party)
{
    $events = rows(
        "SELECT d.party,d.id _doc,d.day event_day,d.ref,d.kind description,d.total delta,0 seq FROM docs d WHERE d.party IS NOT NULL AND d.kind IN ('Order','Purchase') AND d.day<=? AND (?=0 OR d.party=?)
    UNION ALL SELECT d.party,d.id,c.day,c.ref,c.method,IF(d.kind='Order',-c.amount,c.amount),c.id FROM cash c JOIN docs d ON d.id=c.doc WHERE d.party IS NOT NULL AND c.day<=? AND (?=0 OR d.party=?)
    UNION ALL SELECT d.party,d.id,c.day,d.ref,'Credit',-c.amount,c.id FROM credits c JOIN docs d ON d.id=c.doc WHERE d.party IS NOT NULL AND c.day<=? AND (?=0 OR d.party=?)
    UNION ALL SELECT d.party,d.id,h.day,d.ref,'Cancellation',-d.total,h.id FROM history h JOIN docs d ON d.id=h.doc WHERE d.party IS NOT NULL AND h.status='Cancelled' AND h.day<=? AND (?=0 OR d.party=?)
    ORDER BY party,event_day,_doc,seq",
        ...array_merge(...array_fill(0, 4, [$b, $party, $party])),
    );
    $accounts = array_column(
        rows("SELECT id,name,kind FROM parties"),
        "name",
        "id",
    );
    $balances = [];
    $open = [];
    $out = [];
    foreach ($events as $event) {
        $id = $event["party"];
        $balances[$id] ??= 0;
        if ($event["event_day"] < $a) {
            $balances[$id] += $event["delta"];
            continue;
        }
        if (!isset($open[$id])) {
            $out[] = [
                "Date" => $a,
                "Account" => $accounts[$id],
                "Reference" => "—",
                "Type" => "Opening balance",
                "ChangeDue" => "0.00",
                "Running balance" => decimal($balances[$id]),
            ];
            $open[$id] = true;
        }
        $balances[$id] += $event["delta"];
        $out[] = [
            "_doc" => $event["_doc"],
            "Date" => $event["event_day"],
            "Account" => $accounts[$id],
            "Reference" => $event["ref"],
            "Type" => $event["description"],
            "ChangeDue" => decimal($event["delta"]),
            "Running balance" => decimal($balances[$id]),
        ];
    }
    foreach ($balances as $id => $balance) {
        if (!isset($open[$id]) && ($balance || $party)) {
            $out[] = [
                "Date" => $a,
                "Account" => $accounts[$id],
                "Reference" => "—",
                "Type" => "Opening balance",
                "ChangeDue" => "0.00",
                "Running balance" => decimal($balance),
            ];
        }
    }
    return $out;
}
