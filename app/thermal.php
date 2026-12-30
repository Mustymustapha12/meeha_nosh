<?php
function ticket($id)
{
    $r = one(
        "SELECT d.*,p.name,h.invoice,h.day issued,COALESCE((SELECT SUM(amount) FROM credits WHERE doc=d.id),0) credits,COALESCE((SELECT SUM(amount) FROM cash WHERE doc=d.id),0) received FROM docs d JOIN history h ON h.doc=d.id AND h.invoice IS NOT NULL LEFT JOIN parties p ON p.id=d.party WHERE d.id=? AND d.kind='Order'",
        $id,
    );
    if (!$r) {
        return [];
    }
    $r["due"] = $r["total"] - $r["credits"] - $r["received"];
    $r["stamp"] =
        $r["credits"] > 0 && $r["credits"] == $r["total"]
            ? "CREDITED"
            : ($r["due"] == 0 && $r["received"] > 0
                ? "PAID"
                : ($r["received"] > 0
                    ? "PART PAID"
                    : ($r["due"] > 0
                        ? "UNPAID"
                        : "NO CHARGE")));
    $r["lines"] = rows("SELECT * FROM entries WHERE doc=? ORDER BY id", $id);
    return $r;
}
function thermalMarkup($r, $src)
{
    global $settings;
    $html =
        '<div class="ticket"><div class="brandMark"><img src="' .
        h($src) .
        '" alt=""></div>' .
        '<div class="shop">' .
        h($settings["name"]) .
        "</div>" .
        ($settings["contact"]
            ? '<div class="contact">' . h($settings["contact"]) . "</div>"
            : "") .
        '<div class="ticketTitle">INVOICE</div><div class="serial">' .
        h($r["invoice"]) .
        "</div>" .
        '<table class="ticketMeta"><tr><td>Issued</td><td class="right">' .
        h(date("d M Y", strtotime($r["issued"]))) .
        "</td></tr>" .
        '<tr><td>Order</td><td class="right">' .
        h($r["ref"]) .
        "</td></tr></table>" .
        '<div class="buyer">' .
        h($r["name"] ?: "Walk-in") .
        "</div><div>" .
        h($r["label"]) .
        "</div>" .
        '<table class="headings"><tr><td>ITEM</td><td class="right">AMOUNT</td></tr></table>';
    $row = function ($label, $value, $bold = false) {
        return '<table class="' .
            ($label === "Balance" ? "balance" : ($bold ? "emphasis" : "")) .
            '"><tr><td>' .
            h($label) .
            '</td><td class="right">' .
            h(str_replace("₦", "NGN ", money($value))) .
            "</td></tr></table>";
    };
    $base = 0;
    foreach ($r["lines"] as $line) {
        $n = intdiv($line["qty"], 1000);
        $base += $line["amount"];
        $html .=
            '<div class="product">' .
            h($line["label"]) .
            "</div>" .
            $row(
                $n . " × " . decimal(intdiv($line["amount"], $n)),
                $line["amount"],
            );
    }
    $html .= "<div class=rule></div>" . $row("Subtotal", $base);
    foreach (
        ["discount" => "Discount", "extra" => "Delivery", "tax" => "Tax"]
        as $key => $label
    ) {
        if ($r[$key]) {
            $html .= $row($label, $key === "discount" ? -$r[$key] : $r[$key]);
        }
    }
    $html .= $row("Total", $r["total"], true);
    if ($r["credits"]) {
        $html .= $row("Credits", -$r["credits"]);
    }
    $html .=
        $row("Received", $r["received"]) . $row("Balance", $r["due"], true);
    return $html .
        '<div class="signature" data-paid="' .
        ($r["stamp"] === "PAID" ? "yes" : "no") .
        '"><div class="seal">' .
        h($r["stamp"]) .
        '</div><div class="thanks">Thank you for your order!</div><div class="ornament">• &nbsp; ◆ &nbsp; •</div></div></div>';
}
function thermalStyle($width)
{
    $size = $width === 58 ? 7.5 : 9;
    $title = $width === 58 ? 9.5 : 12;
    $small = $width === 58 ? 7 : 8;
    return <<<CSS
    .ticket{box-sizing:border-box;text-align:center;color:#111;background:white;font:{$size}pt/1.32 'DejaVu Sans',Arial,sans-serif;word-wrap:break-word;overflow-wrap:anywhere;padding:3mm}
    .ticket img{width:15mm;display:block;margin:0 auto 1.5mm}
    .ticket .shop{font-weight:bold;font-size:{$title}pt;line-height:1.2}
    .ticket .contact{margin-top:1mm}
    .ticket .ticketTitle{margin:2.5mm 0 .6mm;border-top:.4mm solid;padding-top:2mm;font-size:{$small}pt;letter-spacing:1mm;font-weight:bold}
    .ticket .serial{font-size:11pt;font-weight:bold;letter-spacing:.25mm}
    .ticket table{table-layout:fixed;width:100%;border-collapse:collapse;font-size:inherit;page-break-inside:avoid}
    .ticket td{padding:.75mm 0;text-align:left;color:inherit;white-space:normal;word-wrap:break-word;font-size:inherit;border:0}
    .ticket .right{text-align:right;width:58%}
    .ticket .ticketMeta{margin-top:1.6mm}
    .ticket .ticketMeta td{padding:.35mm 0}
    .ticket .ticketMeta .right{font-weight:bold}
    .ticket .buyer{margin:1.5mm 0 .3mm;border-top:.25mm dashed;padding-top:1.7mm;font-weight:bold}
    .ticket .headings{margin-top:2.4mm;font-size:{$small}pt;letter-spacing:.35mm;font-weight:bold;border-top:.35mm solid;border-bottom:.25mm solid}
    .ticket .headings td{padding:1mm 0}
    .ticket .product{margin-top:1.6mm;font-weight:bold;text-align:left;page-break-after:avoid}
    .ticket .rule{margin:1.4mm 0;border-top:.25mm dashed}
    .ticket .emphasis{font-weight:bold;border-top:.25mm solid}
    .ticket .balance{font-weight:bold;border-top:.45mm solid;border-bottom:.45mm solid;margin:1mm 0}
    .ticket .balance td{padding:1.65mm 0}
    .ticket .signature{page-break-inside:avoid}
    .ticket .seal{display:inline-block;font-weight:bold;letter-spacing:.55mm;font-size:11pt;border:1mm double;padding:1mm 3mm;margin:2.5mm auto}
    .ticket .thanks{font:italic 9pt 'DejaVu Serif',Georgia,serif}
    .ticket .ornament{font-size:7pt;margin-top:1mm}
    CSS;
}
function ticketPreview($ticket, $width)
{
    echo '<div class="panel ticketBox"><div class=bar><div class=tools>';
    foreach ([58, 80] as $w) {
        echo '<a class="btnx ' .
            ($width === $w ? "primary" : "") .
            '" href="' .
            url(["width" => $w]) .
            '">' .
            $w .
            " mm</a>";
    }
    echo "</div>";
    exports();
    echo "</div><p>Match the roll width in your printer settings. Choose 100% scale, no margins and no browser headers.</p><style>" .
        thermalStyle($width) .
        ".ticket{width:" .
        $width .
        "mm;max-width:100%;margin:auto} @media print{@page{margin:0}body{background:white}.desk> .bar,.ticketBox>p,.ticketBox>.bar{display:none!important}.ticketBox{padding:0;border:0;box-shadow:none;margin:0}.ticket{margin:0}}</style>" .
        thermalMarkup($ticket, logo()) .
        "</div>";
}
function thermalPdf($ticket, $width, $logo)
{
    $html =
        '<meta charset="utf-8"><style>@page{margin:0}body{margin:0}' .
        thermalStyle($width) .
        "</style>" .
        thermalMarkup($ticket, "data:image/png;base64," . $logo);
    $height = 0;
    for ($pass = 0; $pass < 2; $pass++) {
        $pdf = new Dompdf\Dompdf();
        $pdf->setPaper([
            0,
            0,
            ($width * 72) / 25.4,
            $pass ? $height + 12 : 14000,
        ]);
        $pdf->loadHtml($html, "UTF-8");
        $pdf->setCallbacks([
            [
                "event" => "end_frame",
                "f" => function ($frame) use (&$height) {
                    $box = $frame->get_border_box();
                    if ($frame->get_node()->nodeName === "body") {
                        $height = max($height, $box["y"] + $box["h"]);
                    }
                },
            ],
        ]);
        $pdf->render();
        if (!$height || $pdf->getCanvas()->get_page_count() > 1) {
            break;
        }
    }
    $pdf->stream("invoice-" . $ticket["invoice"] . ".pdf");
    exit();
}
