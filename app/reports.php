<?php
require_once "accounting.php";
require_once "analytics.php";
require_once "insights.php";
$nav = [
    "Dashboard" => "grid-fill",
    "Orders" => "bag",
    "Sales" => "shop",
    "Payments" => "wallet2",
    "Customers" => "people",
    "Products" => "box-seam",
    "Inventory" => "layers",
    "Ingredients" => "basket",
    "Recipes" => "journal-text",
    "Production" => "fire",
    "Purchases" => "cart3",
    "Suppliers" => "truck",
    "Expenses" => "receipt",
    "Reports" => "bar-chart-line",
    "Closings" => "calendar-check",
    "Settings" => "gear",
    "Activity" => "clock-history",
];
$nav += ["Users" => "person-gear", "Recovery" => "database-lock"];
if (!owner()) {
    $nav["Profile"] = "person-circle";
}
$nav = array_filter($nav, fn($p) => canRead($p), ARRAY_FILTER_USE_KEY);
$actions = ACTIONS;
if (!isset($nav[$page])) {
    deny();
}
$form = $_GET["new"] ?? ($page === "Settings" ? "Settings" : "");
if (!isset($actions[$form]) || $actions[$form] !== $page) {
    $form = "";
}
if ($form && !canWrite($form)) {
    deny();
}
$special = in_array($page, ["Users", "Recovery", "Profile"]);
$reportGroups = [
    "Detailed reports" => INSIGHTS,
    "Business" => [
        "Overview",
        "Comparison",
        "Cash flow",
        "Credits",
        "Payments",
        "Expenses",
        "Purchases",
        "Outstanding",
        "Closings",
    ],
    "Sales" => [
        "Sales",
        "Sales by product",
        "Sales by category",
        "Sales by customer",
        "Sales by channel",
        "Orders",
        "Upcoming",
        "Status history",
    ],
    "Kitchen" => [
        "Production",
        "Recipes",
        "Inventory",
        "Low stock",
        "Movements",
        "Expiry",
        "Ingredients",
        "Products",
    ],
    "People" => ["Customers", "Suppliers", "Statements", "Activity"],
    "Analysis" => [
        "Daily sales",
        "Weekly sales",
        "Monthly sales",
        "Quarterly sales",
        "Annual sales",
        "Retail vs wholesale",
        "Pickup vs delivery",
        "Customer performance",
        "Order performance",
        "Production by product",
        "Consumption",
        "Wastage",
        "Adjustments",
        "Purchase prices",
        "Receipts by method",
        "Refunds and reversals",
        "Expense categories",
    ],
];
if (!canRead("Activity")) {
    $reportGroups["People"] = array_diff($reportGroups["People"], ["Activity"]);
}
$type = $page === "Reports" ? $_GET["report"] ?? "Overview" : $page;
if (!in_array($type, array_merge(...array_values($reportGroups)))) {
    if (!$special && $page !== "Settings" && $page !== "Dashboard") {
        deny();
    }
    $type = "Overview";
}
function dateParam($key, $default)
{
    $d = $_GET[$key] ?? "";
    return preg_match('/^\d{4}-\d\d-\d\d$/D', $d) && strtotime($d)
        ? $d
        : $default;
}
$a = dateParam(
    "from",
    $page === "Dashboard"
        ? today()
        : ($page === "Reports"
            ? date("Y-m-01")
            : "2000-01-01"),
);
$b = dateParam("to", today());
if ($a > $b) {
    [$a, $b] = [$b, $a];
}
$periods = [];
$quarter = sprintf(
    "%s-%02d-01",
    date("Y"),
    intdiv((int) date("n") - 1, 3) * 3 + 1,
);
foreach (
    [
        "Today" => [today(), "-1 day"],
        "This week" => [
            date("Y-m-d", strtotime("monday this week")),
            "-1 week",
        ],
        "This month" => [date("Y-m-01"), "-1 month"],
        "This quarter" => [$quarter, "-3 months"],
        "This year" => [date("Y-01-01"), "-1 year"],
    ]
    as $key => [$start, $shift]
) {
    $periods[$key] = [
        "from" => $start,
        "to" => today(),
        "since" => date("Y-m-d", strtotime("$start $shift")),
        "until" => date("Y-m-d", strtotime("$start -1 day")),
    ];
}
$days = (new DateTime($a))->diff(new DateTime($b))->days + 1;
$before = dateParam("since", date("Y-m-d", strtotime("$a -$days days")));
$until = dateParam("until", date("Y-m-d", strtotime("$a -1 day")));
if ($before > $until) {
    [$before, $until] = [$until, $before];
}
function reportRows($type, $a, $b)
{
    global $before, $until, $settings, $reportGroups;
    if (in_array($type, INSIGHTS) || $type === "Customer performance") {
        return insights($type, $a, $b);
    }
    if (in_array($type, $reportGroups["Analysis"])) {
        return extraReport($type, $a, $b);
    }
    $period = [$a, $b];
    $data = [];
    if (in_array($type, ["Comparison", "Overview"])) {
        $now = summary($a, $b);
        $prior = summary($before, $until);
        foreach ($now as $k => $n) {
            $row = ["Measure" => $k, "Selected period" => formatMetric($k, $n)];
            if ($type === "Comparison") {
                $row += [
                    "Comparison period" => formatMetric($k, $prior[$k]),
                    "Change" => formatMetric($k, $n - $prior[$k]),
                    "Growth" => $prior[$k]
                        ? round(
                                (100 * ($n - $prior[$k])) / abs($prior[$k]),
                                1,
                            ) . "%"
                        : "—",
                ];
            }
            $data[] = $row;
        }
        $data[] = [
            "Measure" => "Net margin",
            "Selected period" => $now["Revenue"]
                ? round((100 * $now["Net profit"]) / $now["Revenue"], 2) . "%"
                : "—",
        ];
        return $data;
    }
    $docs =
        " FROM docs d LEFT JOIN parties p ON d.party=p.id LEFT JOIN items i ON i.id=d.item LEFT JOIN history h ON h.doc=d.id AND h.invoice IS NOT NULL ";
    $due =
        "d.total-COALESCE((SELECT SUM(amount) FROM credits WHERE doc=d.id),0)-ABS(COALESCE((SELECT SUM(amount) FROM cash WHERE doc=d.id),0))";
    $stock =
        "SELECT id _item,name Item,category Category,variant Variant,qty/1000 Quantity,unit Unit,minimum/1000 Minimum,worth/100 AS Worth,IF(qty=0,'Out of stock',IF(qty<=minimum,'Low','In stock')) AS Availability FROM items";
    if (str_starts_with($type, "Sales by")) {
        return lineSales($type, $a, $b);
    }
    switch ($type) {
        case "Customers":
        case "Suppliers":
            return rows(
                "SELECT p.id _party,p.name Name,p.phone Phone,p.email Email,p.address Address,p.tier Details,p.notes Notes,COUNT(d.id) Documents,COALESCE(SUM($due),0)/100 Balance FROM parties p LEFT JOIN docs d ON d.party=p.id AND COALESCE(d.status,'')!='Cancelled' WHERE p.kind=? GROUP BY p.id,p.name,p.phone,p.email,p.address,p.tier,p.notes",
                rtrim($type, "s"),
            );
        case "Products":
            return rows(
                "SELECT id _item,photo _photo,name Product,variant Variant,category Category,price/100 Retail,wholesale/100 Wholesale,promo/100 Promo,qty/1000 Pieces,availability Availability FROM items WHERE kind='Product'",
            );
        case "Ingredients":
            return rows($stock . " WHERE kind='Ingredient'");
        case "Inventory":
            return rows($stock);
        case "Low stock":
            return rows($stock . " WHERE qty<=minimum ORDER BY qty");
        case "Expiry":
            return rows(
                "SELECT m.doc _doc,d.ref Reference,i.name Item,m.batch Lot,m.expiry Expiry,(m.qty-COALESCE((SELECT SUM(qty) FROM allocations WHERE incoming=m.id),0))/1000 Available,i.unit Unit FROM moves m JOIN items i ON i.id=m.item JOIN docs d ON d.id=m.doc WHERE m.qty>0 AND m.expiry BETWEEN ? AND ? HAVING Available>0 ORDER BY m.expiry",
                $a,
                $b,
            );
        case "Movements":
            return rows(
                "SELECT d.id _doc,m.day Date,d.ref Reference,i.name Item,m.reason Reason,m.qty/1000 Quantity,i.unit Unit,m.amount/100 AS Value,m.batch Lot,m.expiry Expiry FROM moves m JOIN docs d ON m.doc=d.id JOIN items i ON m.item=i.id WHERE " .
                    ($type === "Expiry"
                        ? "m.expiry IS NOT NULL AND m.expiry"
                        : "m.day") .
                    " BETWEEN ? AND ? ORDER BY m.id DESC",
                ...$period,
            );
        case "Credits":
            return rows(
                "SELECT d.id _doc,d.ref Reference,c.day Date,c.amount/100 Amount,c.tax/100 Tax,c.reason Reason FROM credits c JOIN docs d ON d.id=c.doc WHERE c.day BETWEEN ? AND ?",
                ...$period,
            );
        case "Activity":
            return rows(
                "SELECT created Time,actor Actor,event Action,detail Details FROM audit WHERE DATE(created) BETWEEN ? AND ? ORDER BY id DESC",
                ...$period,
            );
        case "Closings":
            foreach (
                rows(
                    "SELECT * FROM closings WHERE end_day BETWEEN ? AND ? ORDER BY id DESC",
                    ...$period,
                )
                as $r
            ) {
                $row = [
                    "Revision" => $r["id"],
                    "Start" => $r["start_day"],
                    "End" => $r["end_day"],
                    "Channel" =>
                        json_decode($r["snapshot"], true)["Channel"] ?? "Cash",
                    "Notes" => $r["notes"],
                ];
                foreach (json_decode($r["snapshot"], true) as $k => $n) {
                    if ($k !== "Channel") {
                        $row[$k] = formatMetric($k, $n);
                    }
                }
                $data[] = $row;
            }
            return $data;
        case "Cash flow":
            return rows(
                "SELECT method Method,SUM(GREATEST(amount,0))/100 Inflows,SUM(GREATEST(-amount,0))/100 Outflows,SUM(amount)/100 Net FROM cash WHERE day BETWEEN ? AND ? GROUP BY method",
                ...$period,
            );
        case "Payments":
            return rows(
                "SELECT c.id _cash,c.doc _doc,c.day Date,c.ref Receipt,d.ref Reference,d.kind Type,p.name Account,c.method Method,c.amount/100 Amount,c.memo Memo,c.reversal Reverses FROM cash c JOIN docs d ON d.id=c.doc LEFT JOIN parties p ON p.id=d.party WHERE c.day BETWEEN ? AND ? ORDER BY c.id DESC",
                ...$period,
            );
        case "Statements":
            $party = (int) ($_GET["party"] ?? 0);
            return rows(
                "SELECT d.id _doc,d.day Date,p.name Account,d.ref Reference,d.kind Type,d.total/100 ChangeDue FROM docs d JOIN parties p ON p.id=d.party WHERE d.day BETWEEN ? AND ? AND COALESCE(d.status,'')!='Cancelled' AND (?=0 OR p.id=?) UNION ALL SELECT d.id,c.day,p.name,c.ref,c.method,IF(d.kind='Order',-c.amount,c.amount)/100 FROM cash c JOIN docs d ON c.doc=d.id JOIN parties p ON p.id=d.party WHERE c.day BETWEEN ? AND ? AND COALESCE(d.status,'')!='Cancelled' AND (?=0 OR p.id=?) UNION ALL SELECT d.id,c.day,p.name,d.ref,'Credit',-c.amount/100 FROM credits c JOIN docs d ON c.doc=d.id JOIN parties p ON p.id=d.party WHERE c.day BETWEEN ? AND ? AND (?=0 OR p.id=?) ORDER BY Date",
                $a,
                $b,
                $party,
                $party,
                $a,
                $b,
                $party,
                $party,
                $a,
                $b,
                $party,
                $party,
            );
        case "Status history":
            return rows(
                "SELECT d.id _doc,d.ref Reference,h.day Date,h.status Status,h.invoice Invoice FROM history h JOIN docs d ON d.id=h.doc WHERE h.day BETWEEN ? AND ? ORDER BY h.id DESC",
                ...$period,
            );
        case "Expenses":
            return rows(
                "SELECT d.id _doc,c.day Date,d.ref Reference,d.kind Type,d.label Category,c.method Method,-c.amount/100 Amount,d.notes Notes FROM cash c JOIN docs d ON c.doc=d.id WHERE d.kind IN ('Expense','Capital') AND c.day BETWEEN ? AND ? ORDER BY c.id DESC",
                ...$period,
            );
        case "Recipes":
            return rows(
                "SELECT d.id _doc,d.day Date,d.ref Reference,i.name Product,i.variant Variant,d.expected/1000 Pieces,d.total/100 Cost,ROUND(d.total*10/d.expected,2) UnitCost,i.price/100 Retail,ROUND((i.price*d.expected/1000-d.total)/100,2) Gross,ROUND(100*(1-1000*d.total/NULLIF(i.price*d.expected,0)),1) MarginPercent FROM docs d JOIN items i ON d.item=i.id WHERE d.kind='Recipe' AND d.day BETWEEN ? AND ? ORDER BY d.id DESC",
                $a,
                $b,
            );
        case "Production":
            return rows(
                "SELECT d.id _doc,d.day Date,d.ref Reference,i.name Product,d.kind Type,d.status PlanStatus,d.expected/1000 Expected,d.qty/1000 Usable,d.waste/1000 Rejected,d.total/100 Cost,ROUND(d.total*10/NULLIF(IF(d.kind='Recipe',d.expected,d.qty),0),2) UnitCost,ROUND(100*d.qty/NULLIF(d.expected,0),1) YieldPercent,d.notes Notes " .
                    $docs .
                    "WHERE d.kind " .
                    ($type === "Recipes"
                        ? "='Recipe'"
                        : "IN ('Plan','Production')") .
                    " AND d.day BETWEEN ? AND ? ORDER BY d.id DESC",
                ...$period,
            );
        default:
            $condition = match ($type) {
                "Purchases" => "d.kind='Purchase'",
                "Outstanding"
                    => "d.kind='Order' AND d.status!='Cancelled' AND $due>0",
                "Sales" => "h.invoice IS NOT NULL",
                "Upcoming"
                    => "d.due>=NOW() AND d.status NOT IN ('Cancelled','Completed','Delivered')",
                default => "d.kind='Order'",
            };
            $date = $type === "Sales" ? "h.day" : "d.day";
            return rows(
                "SELECT d.id _doc,$date Date,d.ref Reference,COALESCE(p.name,'Walk-in') Account,d.label Details,d.status Status,d.due Scheduled,d.total/100 Total,IF(d.status='Cancelled',0,$due/100) Balance,h.invoice Invoice " .
                    $docs .
                    " WHERE $condition AND $date BETWEEN ? AND ? ORDER BY d.id DESC",
                ...$period,
            );
    }
}
function filtered($rows)
{
    global $type;
    if (
        isset($_GET["itemFilter"]) &&
        $_GET["itemFilter"] !== "" &&
        in_array($type, [
            "Sales",
            "Orders",
            "Outstanding",
            "Purchases",
            "Payments",
            "Upcoming",
        ])
    ) {
        $ids = array_flip(
            array_column(
                rows(
                    "SELECT DISTINCT doc FROM entries WHERE item=?",
                    (int) $_GET["itemFilter"],
                ),
                "doc",
            ),
        );
        $rows = array_values(
            array_filter($rows, fn($r) => isset($ids[$r["_doc"]])),
        );
    }
    $q = trim($_GET["search"] ?? "");
    if ($q !== "") {
        $rows = array_values(
            array_filter(
                $rows,
                fn($r) => mb_stripos(implode(" ", visible($r)), $q) !== false,
            ),
        );
    }
    foreach ($_GET["match"] ?? [] as $col => $v) {
        if ($v !== "") {
            $rows = array_values(
                array_filter(
                    $rows,
                    fn($r) => isset($r[$col]) && (string) $r[$col] === $v,
                ),
            );
        }
    }
    $key = $_GET["sort"] ?? "";
    if (isset($rows[0][$key])) {
        usort(
            $rows,
            fn($x, $y) => (($x[$key] ?? "") <=> ($y[$key] ?? "")) *
                (isset($_GET["desc"]) ? -1 : 1),
        );
    }
    return $rows;
}
function visible($r)
{
    return array_filter(
        $r,
        fn($k) => !str_starts_with($k, "_"),
        ARRAY_FILTER_USE_KEY,
    );
}
function documentRows($id, $receipt)
{
    global $type;
    $d = one(
        "SELECT d.*,p.name,p.address,p.phone,h.invoice FROM docs d LEFT JOIN parties p ON p.id=d.party LEFT JOIN history h ON h.doc=d.id AND h.invoice IS NOT NULL WHERE d.id=?",
        $id,
    );
    if (!$d) {
        return [];
    }
    $c = one("SELECT * FROM cash WHERE id=? AND doc=?", $receipt, $id);
    $type = $c
        ? "Receipt " . $c["ref"]
        : ($d["invoice"]
            ? "Invoice " . $d["invoice"]
            : $d["kind"] . " " . $d["ref"]);
    $data = [];
    foreach (
        [
            "ref",
            "day",
            "name",
            "phone",
            "address",
            "label",
            "status",
            "due",
            "notes",
        ]
        as $k
    ) {
        if ($d[$k]) {
            $data[] = ["Description" => ucfirst($k), "Detail" => $d[$k]];
        }
    }
    if ($c) {
        return array_merge($data, [
            [
                "Description" => $c["day"] . " · " . $c["method"],
                "Detail" => money($c["amount"]),
            ],
            ["Description" => "Reference", "Detail" => $c["memo"]],
        ]);
    }
    foreach (
        rows(
            "SELECT e.*,i.unit FROM entries e JOIN items i ON i.id=e.item WHERE doc=?",
            $id,
        )
        as $e
    ) {
        $data[] = [
            "Description" =>
                $e["label"] . " × " . decimal($e["qty"], 3) . " " . $e["unit"],
            "Detail" => money($e["amount"]),
        ];
    }
    foreach (["discount", "extra", "tax", "total"] as $k) {
        if ($d[$k]) {
            $data[] = ["Description" => ucfirst($k), "Detail" => money($d[$k])];
        }
    }
    foreach (rows("SELECT * FROM credits WHERE doc=?", $id) as $credit) {
        $data[] = [
            "Description" => "Credit · " . $credit["reason"],
            "Detail" => money(-$credit["amount"]),
        ];
        $d["total"] -= $credit["amount"];
    }
    $paid = 0;
    foreach (rows("SELECT * FROM cash WHERE doc=?", $id) as $c) {
        $paid += $c["amount"];
        $data[] = [
            "Description" =>
                $c["ref"] . " · " . $c["method"] . " · " . $c["day"],
            "Detail" => money($c["amount"]),
        ];
    }
    if (in_array($d["kind"], ["Order", "Purchase"])) {
        $data[] = [
            "Description" => "Balance",
            "Detail" => money(
                $d["status"] === "Cancelled" ? 0 : $d["total"] - abs($paid),
            ),
        ];
    }
    return $data;
}
$document = (int) ($_GET["doc"] ?? 0);
if ($special && ($document || isset($_GET["export"]))) {
    deny();
}
if (
    $document &&
    !canDocument(
        one("SELECT kind FROM docs WHERE id=?", $document)["kind"] ?? "",
    )
) {
    deny();
}
$raw = $document || $form || $special ? [] : reportRows($type, $a, $b);
$data = $document
    ? documentRows($document, (int) ($_GET["receipt"] ?? 0))
    : ($form
        ? []
        : filtered($raw));
require_once "thermal.php";
$ticket = $document && empty($_GET["receipt"]) ? ticket($document) : [];
$width = ($_GET["width"] ?? "80") === "58" ? 58 : 80;
$sums = [];
if (
    !$document &&
    $data &&
    !in_array($type, [
        "Recipes",
        "Production",
        "Overview",
        "Comparison",
        "Closings",
        "Products",
        "Profit vs wastage",
        "Orders",
        "Status history",
        "Upcoming",
    ])
) {
    foreach (
        [
            "Amount",
            "Worth",
            "Discount",
            "Purchases",
            "Produced",
            "Sold",
            "Orders",
            "Credits",
            "Cash in",
            "Cash out",
            "Closing cash",
            "Cost",
            "Subtotal",
            "Gross",
            "Revenue",
            "Balance",
            "Net",
            "Inflows",
            "Outflows",
            "ChangeDue",
            "Usable",
            "Rejected",
            "Pieces",
            "Received",
            "Returned",
        ]
        as $col
    ) {
        if (!isset($data[0][$col])) {
            continue;
        }
        $v = "0";
        foreach ($data as $r) {
            $v = bcadd($v, $r[$col] ?? "0", 4);
        }
        $sums[$col] = bcdiv($v, "1", 2);
    }
}
if (isset($_GET["export"])) {
    require "export.php";
}
