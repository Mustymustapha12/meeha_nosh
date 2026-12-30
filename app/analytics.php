<?php
function groupedSales($type, $a, $b)
{
    $group = match ($type) {
        "Daily sales" => "h.day",
        "Weekly sales" => "DATE_FORMAT(h.day,'%x-W%v')",
        "Quarterly sales" => "CONCAT(YEAR(h.day),'-Q',QUARTER(h.day))",
        "Annual sales" => "YEAR(h.day)",
        "Retail vs wholesale" => "SUBSTRING_INDEX(d.label,' · ',1)",
        "Pickup vs delivery" => "SUBSTRING_INDEX(d.label,' · ',-1)",
        default => "DATE_FORMAT(h.day,'%Y-%m')",
    };
    return rows(
        "SELECT $group Segment,SUM(h.posted) Orders,SUM(h.subtotal)/100 Subtotal,SUM(h.discount)/100 Discount,SUM(h.extra)/100 Delivery,SUM(h.credit)/100 Credits,SUM(h.net)/100 Revenue,SUM(h.cost)/100 Cost,SUM(h.net-h.cost)/100 Gross
FROM (SELECT t.doc,t.day,1 posted,d.total-d.tax+d.discount-d.extra subtotal,d.discount,d.extra,0 credit,d.total-d.tax net,d.cost FROM docs d JOIN history t ON t.doc=d.id AND t.invoice IS NOT NULL WHERE t.day BETWEEN ? AND ?
UNION ALL SELECT doc,day,0,0,0,0,amount-tax,tax-amount,0 FROM credits WHERE day BETWEEN ? AND ?) h JOIN docs d ON d.id=h.doc GROUP BY $group ORDER BY Segment",
        $a,
        $b,
        $a,
        $b,
    );
}
function extraReport($type, $a, $b)
{
    return match ($type) {
        "Consumption", "Wastage", "Adjustments", "Purchase prices" => rows(
            "SELECT m.doc _doc,m.day Date,d.ref Reference,i.name Item,m.reason Reason,m.qty/1000 Quantity,i.unit Unit,ROUND(ABS(m.amount*10/m.qty),2) UnitCost,m.amount/100 Amount,d.notes Notes FROM moves m JOIN items i ON i.id=m.item JOIN docs d ON d.id=m.doc WHERE m.day BETWEEN ? AND ? AND " .
                match ($type) {
                    "Consumption" => "reason='Consumption'",
                    "Wastage" => "reason IN ('Wastage','Expired','Damaged')",
                    "Adjustments" => "d.kind='Adjustment'",
                    default => "reason='Purchase'",
                } .
                " ORDER BY m.day DESC",
            $a,
            $b,
        ),
        "Customer performance" => rows(
            "SELECT p.id _party,p.name Account,p.phone Phone,p.tier Tier,COUNT(*) Orders,SUM(d.total-d.tax)/100 Revenue,MAX(h.day) Latest FROM parties p JOIN docs d ON d.party=p.id JOIN history h ON h.doc=d.id WHERE h.invoice IS NOT NULL AND h.day BETWEEN ? AND ? GROUP BY p.id,p.name,p.phone,p.tier ORDER BY Revenue DESC",
            $a,
            $b,
        ),
        "Receipts by method" => rows(
            "SELECT method Method,SUM(GREATEST(amount,0))/100 Received,SUM(GREATEST(-amount,0))/100 Returned,SUM(amount)/100 Net FROM cash c JOIN docs d ON d.id=c.doc WHERE kind='Order' AND c.day BETWEEN ? AND ? GROUP BY method",
            $a,
            $b,
        ),
        "Refunds and reversals" => rows(
            "SELECT c.doc _doc,c.day Date,d.ref Reference,c.ref Receipt,c.method Method,c.amount/100 Amount,c.memo Reason FROM cash c JOIN docs d ON d.id=c.doc WHERE c.day BETWEEN ? AND ? AND (c.reversal IS NOT NULL OR (kind='Order' AND amount<0) OR (kind='Purchase' AND amount>0))",
            $a,
            $b,
        ),
        "Expense categories" => rows(
            "SELECT d.label Category,-SUM(amount)/100 Amount FROM cash c JOIN docs d ON d.id=c.doc WHERE d.kind='Expense' AND c.day BETWEEN ? AND ? GROUP BY d.label ORDER BY Amount DESC",
            $a,
            $b,
        ),
        "Production by product" => rows(
            "SELECT i.name Product,i.variant Variant,SUM(d.expected)/1000 Expected,SUM(d.qty)/1000 Usable,SUM(d.waste)/1000 Rejected,SUM(d.total)/100 Cost,ROUND(SUM(d.total)*10/NULLIF(SUM(d.qty),0),2) UnitCost FROM docs d JOIN items i ON i.id=d.item WHERE d.kind='Production' AND d.day BETWEEN ? AND ? GROUP BY i.id,i.name,i.variant",
            $a,
            $b,
        ),
        "Order performance" => rows(
            "SELECT d.id _doc,d.ref Reference,d.status Status,d.due Scheduled,h.day Fulfilled,DATEDIFF(h.day,d.day) DaysToFill,DATEDIFF(h.day,d.due) DaysLate FROM docs d LEFT JOIN history h ON h.doc=d.id AND h.invoice IS NOT NULL WHERE d.kind='Order' AND d.day BETWEEN ? AND ?",
            $a,
            $b,
        ),
        default => groupedSales($type, $a, $b),
    };
}

// Allocate cumulative invoice value, then take differences so each document
// reconciles to the last kobo even when its lines cannot divide evenly.
function lineSales($type, $a, $b)
{
    $events = rows(
        "SELECT d.id,d.ref,x.event_day,d.label channel,COALESCE(p.name,'Walk-in') customer,e.item,e.label product,e.category,e.qty,e.amount,e.cost,x.posted,x.net
 FROM (SELECT h.doc,h.day event_day,1 posted,d.total-d.tax net FROM history h JOIN docs d ON d.id=h.doc WHERE h.invoice IS NOT NULL AND h.day BETWEEN ? AND ?
 UNION ALL SELECT doc,day,0,-SUM(amount-tax) FROM credits WHERE day BETWEEN ? AND ? GROUP BY doc,day) x
 JOIN docs d ON x.doc=d.id JOIN entries e ON d.id=e.doc LEFT JOIN parties p ON p.id=d.party ORDER BY d.id,x.posted,e.id",
        $a,
        $b,
        $a,
        $b,
    );
    $groups = [];
    $out = [];
    foreach ($events as $line) {
        $groups[
            $line["id"] . "-" . $line["posted"] . "-" . $line["event_day"]
        ][] = $line;
    }
    $column = match ($type) {
        "Sales by product" => "product",
        "Sales by customer" => "customer",
        "Sales by category" => "category",
        default => "channel",
    };
    foreach ($groups as $lines) {
        $basis = array_sum(array_column($lines, "amount")) ? "amount" : "qty";
        $total = array_sum(array_column($lines, $basis));
        $running = $allocated = 0;
        foreach ($lines as $line) {
            $running += $line[$basis];
            $next = ratio(abs($line["net"]), $running, $total);
            if ($type === "Sales detail") {
                $share = ($line["net"] < 0 ? -1 : 1) * ($next - $allocated);
                $allocated = $next;
                $cost = $line["posted"] ? $line["cost"] : 0;
                $out[] = [
                    "_doc" => $line["id"],
                    "Date" => $line["event_day"],
                    "Reference" => $line["ref"],
                    "Product" => $line["product"],
                    "Category" => $line["category"] ?: "Uncategorised",
                    "Account" => $line["customer"],
                    "Channel" => $line["channel"],
                    "Pieces" => $line["posted"]
                        ? intdiv($line["qty"], 1000)
                        : 0,
                    "Revenue" => decimal($share),
                    "Cost" => decimal($cost),
                    "Gross" => decimal($share - $cost),
                ];
                continue;
            }
            $segment = $line[$column] ?: "Uncategorised";
            $out[$segment] ??= [
                "Segment" => $segment,
                "Pieces" => 0,
                "Subtotal" => 0,
                "Revenue" => 0,
                "Cost" => 0,
            ];
            $out[$segment]["Revenue"] +=
                ($line["net"] < 0 ? -1 : 1) * ($next - $allocated);
            $allocated = $next;
            if ($line["posted"]) {
                $out[$segment]["Pieces"] += intdiv($line["qty"], 1000);
                $out[$segment]["Subtotal"] += $line["amount"];
                $out[$segment]["Cost"] += $line["cost"];
            }
        }
    }
    if ($type === "Sales detail") {
        return $out;
    }
    foreach ($out as &$row) {
        $row["Gross"] = $row["Revenue"] - $row["Cost"];
        foreach (["Subtotal", "Revenue", "Cost", "Gross"] as $k) {
            $row[$k] = decimal($row[$k]);
        }
    }
    unset($row);
    usort($out, fn($l, $r) => $r["Pieces"] <=> $l["Pieces"]);
    return $out;
}
