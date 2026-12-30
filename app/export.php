<?php
require __DIR__ . "/../vendor/autoload.php";
$ext = $_GET["export"];
if (!in_array($ext, ["pdf", "xlsx", "csv"])) {
    exit();
}
$title = $settings["name"] . " · " . $type;
$meta =
    ($document ? "" : "$a to $b ") .
    (in_array($type, [
        "Comparison",
        "Sales growth",
        "Product comparison",
        "Profit vs wastage",
    ])
        ? "compared with $before to $until "
        : "") .
    ($_GET["search"] ?? "") .
    " · Generated " .
    date("Y-m-d H:i");
foreach ($_GET["match"] ?? [] as $k => $v) {
    if ($v !== "") {
        $meta .= " · " . $k . " = " . $v;
    }
}
if (
    !empty($_GET["itemFilter"]) &&
    in_array($type, [
        "Sales",
        "Orders",
        "Outstanding",
        "Purchases",
        "Payments",
        "Upcoming",
    ])
) {
    $meta .=
        " · Contains " .
        (one("SELECT name FROM items WHERE id=?", (int) $_GET["itemFilter"])[
            "name"
        ] ??
            "");
}
if ($type === "Statements" && !empty($_GET["party"])) {
    $meta .=
        " · " .
        (one("SELECT name FROM parties WHERE id=?", (int) $_GET["party"])[
            "name"
        ] ??
            "");
}
$head = visible($data[0] ?? ["Records" => ""]);
$matrix = [array_keys($head)];
foreach ($data as $r) {
    $matrix[] = array_values(
        array_replace(array_fill_keys(array_keys($head), ""), visible($r)),
    );
}
if ($sums) {
    $last = array_replace(array_fill_keys(array_keys($head), ""), $sums);
    foreach ($last as $column => $value) {
        if (!isset($sums[$column])) {
            $last[$column] = "Total";
            break;
        }
    }
    $matrix[] = array_values($last);
}
header(
    'Content-Disposition: attachment; filename="meeha-' .
        date("Ymd") .
        "." .
        $ext .
        '"',
);
if ($ext === "csv") {
    header("Content-Type: text/csv; charset=utf-8");
    $out = fopen("php://output", "w");
    fwrite($out, "\xEF\xBB\xBF");
    foreach ($matrix as $r) {
        fputcsv(
            $out,
            array_map(
                fn($x) => !is_numeric($x) &&
                preg_match("/^\s*[=@+\-]/u", (string) $x)
                    ? "'" . $x
                    : $x,
                $r,
            ),
            ",",
            '"',
            "",
        );
    }
    exit();
}
if ($ext === "xlsx") {
    $book = new PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $book->getActiveSheet();
    foreach ($matrix as $i => $r) {
        foreach ($r as $j => $v) {
            $sheet->setCellValueExplicit(
                [$j + 1, $i + 1],
                $v,
                is_numeric($v) &&
                !in_array($matrix[0][$j], ["Phone", "Reference", "Lot"])
                    ? "n"
                    : "s",
            );
        }
    }
    $sheet->getStyle("1:1")->getFont()->setBold(true);
    $sheet->freezePane("A2");
    foreach ($sheet->getColumnIterator() as $col) {
        $sheet->getColumnDimension($col->getColumnIndex())->setAutoSize(true);
    }
    header(
        "Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
    );
    (new PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save("php://output");
    exit();
}
$logo = base64_encode(
    file_get_contents(
        empty($settings["logo"])
            ? "assets/logo.png"
            : "../private/files/" . $settings["logo"],
    ),
);
if ($ticket) {
    thermalPdf($ticket, $width, $logo);
}
$html =
    '<meta charset="utf-8"><style>@page{margin:34pt 28pt 45pt}body{font:9pt DejaVu Sans;color:#371623}table{width:100%;table-layout:fixed;border-collapse:collapse;margin-bottom:20px}th,td{font-size:8pt;padding:5px;overflow-wrap:anywhere;word-wrap:break-word;text-align:left;border-bottom:1px solid #ddd}th{background:#733447;color:white}img{height:60px;float:right}</style><img src="data:image/png;base64,' .
    $logo .
    '"><h2>' .
    h($title) .
    "</h2>" .
    h($settings["contact"]) .
    "<p>" .
    h($meta) .
    " · " .
    count($data) .
    " records</p>";
foreach (array_chunk(array_keys($matrix[0]), 8) as $index => $chunk) {
    if ($index) {
        array_unshift($chunk, 0);
    }
    $html .= "<table>";
    foreach ($matrix as $i => $r) {
        $tag = $i ? "td" : "th";
        $html .= $i ? "<tr>" : "<thead><tr>";
        foreach ($chunk as $j) {
            $html .= "<{$tag}>" . h($r[$j]) . "</{$tag}>";
        }
        $html .= $i ? "</tr>" : "</tr></thead><tbody>";
    }
    $html .= "</tbody></table>";
}
$pdf = new Dompdf\Dompdf();
$pdf->setPaper("A4", count($head) > 5 ? "landscape" : "portrait");
$pdf->loadHtml(str_replace("₦", "NGN ", $html), "UTF-8");
$pdf->render();
$pdf->getCanvas()->page_text(
    32,
    $pdf->getCanvas()->get_height() - 30,
    "Page {PAGE_NUM} / {PAGE_COUNT}",
    "Helvetica",
    9,
);
$pdf->stream("meeha.pdf");
exit();
