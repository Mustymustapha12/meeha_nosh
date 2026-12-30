<?php
function totalOf($sql, ...$params)
{
    return (int) (array_values(one($sql, ...$params))[0] ?? 0);
}
function summary($a, $b, $method = "")
{
    $period = [$a, $b];
    $sale =
        " FROM docs d JOIN history h ON h.doc=d.id AND invoice IS NOT NULL WHERE h.day BETWEEN ? AND ?";
    $rev = totalOf("SELECT SUM(total-tax)" . $sale, ...$period);
    $cogs = totalOf("SELECT SUM(cost)" . $sale, ...$period);
    $expense = -totalOf(
        "SELECT SUM(amount) FROM cash c JOIN docs d ON d.id=c.doc WHERE d.kind='Expense' AND c.day BETWEEN ? AND ?",
        ...$period,
    );
    $loss = -totalOf(
        "SELECT SUM(amount) FROM moves WHERE reason IN ('Expired','Damaged','Wastage','Decrease') AND day BETWEEN ? AND ?",
        ...$period,
    );
    $payments = totalOf(
        "SELECT SUM(amount) FROM cash c JOIN docs d ON d.id=c.doc WHERE kind='Order' AND c.day BETWEEN ? AND ?",
        ...$period,
    );
    $cash =
        " FROM cash c JOIN docs d ON d.id=c.doc WHERE (?='' OR method=?) AND ";
    $opening = totalOf(
        "SELECT SUM(amount)" .
            $cash .
            "(c.day<? OR (kind='Opening' AND c.day BETWEEN ? AND ?))",
        $method,
        $method,
        $a,
        $a,
        $b,
    );
    $in = totalOf(
        "SELECT SUM(amount)" .
            $cash .
            "kind!='Opening' AND amount>0 AND c.day BETWEEN ? AND ?",
        $method,
        $method,
        $a,
        $b,
    );
    $out = -totalOf(
        "SELECT SUM(amount)" . $cash . "amount<0 AND c.day BETWEEN ? AND ?",
        $method,
        $method,
        $a,
        $b,
    );
    $balance = totalOf(
        "SELECT SUM(total-COALESCE((SELECT SUM(amount) FROM cash WHERE doc=d.id AND day<=?),0)) FROM docs d WHERE kind='Order' AND day<=? AND NOT EXISTS(SELECT 1 FROM history WHERE doc=d.id AND status='Cancelled' AND day<=?)",
        $b,
        $b,
        $b,
    );
    $credits = totalOf(
        "SELECT SUM(amount-tax) FROM credits WHERE day BETWEEN ? AND ?",
        ...$period,
    );
    $rev -= $credits;
    $balance -= totalOf("SELECT SUM(amount) FROM credits WHERE day<=?", $b);
    $net = $rev - $cogs - $expense - $loss;
    return [
        "Revenue" => $rev,
        "Payments" => $payments,
        "Expenses" => $expense,
        "Net profit" => $net,
        "Sales credits" => $credits,
        "Cost of goods sold" => $cogs,
        "Gross profit" => $rev - $cogs,
        "Stock losses" => $loss,
        "Outstanding" => $balance,
        "Stock value" => totalOf(
            "SELECT SUM(amount) FROM moves WHERE day<=?",
            $b,
        ),
        "Purchases" => totalOf(
            "SELECT SUM(total) FROM docs WHERE kind='Purchase' AND day BETWEEN ? AND ?",
            ...$period,
        ),
        "Opening cash" => $opening,
        "Cash in" => $in,
        "Cash out" => $out,
        "Closing cash" => $opening + $in - $out,
        "Orders #" => totalOf(
            "SELECT COUNT(*) FROM docs WHERE kind='Order' AND day BETWEEN ? AND ?",
            ...$period,
        ),
        "Fulfilled #" => totalOf(
            "SELECT COUNT(*) FROM history WHERE invoice IS NOT NULL AND day BETWEEN ? AND ?",
            ...$period,
        ),
        "Produced #" => totalOf(
            "SELECT SUM(qty)/1000 FROM docs WHERE kind='Production' AND day BETWEEN ? AND ?",
            ...$period,
        ),
        "Sold #" => totalOf(
            "SELECT SUM(e.qty)/1000 FROM entries e JOIN history h ON h.doc=e.doc WHERE invoice IS NOT NULL AND h.day BETWEEN ? AND ?",
            ...$period,
        ),
        "Rejected #" => totalOf(
            "SELECT SUM(waste)/1000 FROM docs WHERE kind='Production' AND day BETWEEN ? AND ?",
            ...$period,
        ),
        "Finished stock #" => totalOf(
            "SELECT SUM(m.qty)/1000 FROM moves m JOIN items i ON i.id=m.item WHERE i.kind='Product' AND m.day<=?",
            $b,
        ),
    ];
}
function formatMetric($key, $n)
{
    return str_ends_with($key, "#") ? number_format($n) : money($n);
}
function trendData($start, $end)
{
    $result = [];
    for (
        $day = $start;
        $day <= $end;
        $day = date("Y-m-d", strtotime("$day +1 day"))
    ) {
        $result[$day] = [0, 0, 0];
    }
    foreach (
        rows(
            "SELECT h.day,SUM(total-tax) sales,SUM(cost) cogs FROM history h JOIN docs d ON d.id=h.doc WHERE h.invoice IS NOT NULL AND h.day BETWEEN ? AND ? GROUP BY h.day",
            $start,
            $end,
        )
        as $r
    ) {
        $result[$r["day"]] = [
            $r["sales"] / 100,
            0,
            ($r["sales"] - $r["cogs"]) / 100,
        ];
    }
    foreach (
        rows(
            "SELECT c.day,SUM(amount) n FROM cash c JOIN docs d ON d.id=c.doc WHERE d.kind='Expense' AND c.day BETWEEN ? AND ? GROUP BY c.day",
            $start,
            $end,
        )
        as $r
    ) {
        $result[$r["day"]][1] = -$r["n"] / 100;
        $result[$r["day"]][2] += $r["n"] / 100;
    }
    foreach (
        rows(
            "SELECT day,SUM(amount) n FROM moves WHERE reason IN ('Decrease','Wastage','Damaged','Expired') AND day BETWEEN ? AND ? GROUP BY day",
            $start,
            $end,
        )
        as $r
    ) {
        $result[$r["day"]][2] += $r["n"] / 100;
    }
    foreach (
        rows(
            "SELECT day,SUM(amount-tax) n FROM credits WHERE day BETWEEN ? AND ? GROUP BY day",
            $start,
            $end,
        )
        as $r
    ) {
        $result[$r["day"]][0] -= $r["n"] / 100;
        $result[$r["day"]][2] -= $r["n"] / 100;
    }
    return $result;
}
