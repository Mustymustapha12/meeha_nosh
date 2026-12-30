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
        "SELECT $group Segment,COUNT(*) Orders,SUM(total-tax+discount-extra)/100 Subtotal,SUM(discount)/100 Discount,SUM(extra)/100 Delivery,SUM(total-tax)/100 Revenue,SUM(cost)/100 Cost,SUM(total-tax-cost)/100 Gross FROM docs d JOIN history h ON h.doc=d.id AND h.invoice IS NOT NULL WHERE h.day BETWEEN ? AND ? GROUP BY $group ORDER BY Segment",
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
