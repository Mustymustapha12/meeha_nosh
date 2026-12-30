<?php
function ticket($id, $receipt = 0, $summary = false)
{
    $r = one(
        "SELECT d.*,p.name,p.phone,p.address,h.invoice,h.day issued,
    COALESCE((SELECT SUM(amount) FROM credits WHERE doc=d.id),0) credits,
    COALESCE((SELECT SUM(amount) FROM cash WHERE doc=d.id),0) received
    FROM docs d LEFT JOIN history h ON h.doc=d.id AND h.invoice IS NOT NULL
    LEFT JOIN parties p ON p.id=d.party WHERE d.id=?",
        $id,
    );
    if (!$r || (!$receipt && $r["kind"] !== "Order")) {
        return [];
    }
    $r["scheduled"] = $r["due"];
    $r["due"] =
        $r["status"] === "Cancelled"
            ? 0
            : $r["total"] - $r["credits"] - abs($r["received"]);
    if ($receipt) {
        $c = one(
            "SELECT c.*,orig.ref original,rev.ref reversed_by FROM cash c
        LEFT JOIN cash orig ON c.reversal=orig.id LEFT JOIN cash rev ON rev.reversal=c.id
        WHERE c.id=? AND c.doc=?",
            $receipt,
            $id,
        );
        if (!$c) {
            return [];
        }
        $r["payment"] = $c;
        $r["title"] = "Payment receipt";
        $r["number"] = $c["ref"];
        $r["issued"] = $c["day"];
        $refund =
            ($r["kind"] === "Order" && $c["amount"] < 0) ||
            ($r["kind"] === "Purchase" && $c["amount"] > 0);
        $r["stamp"] = match (true) {
            !empty($c["reversed_by"]) => "REVERSED",
            !empty($c["original"]) => "REVERSAL",
            $refund => "REFUND",
            $r["kind"] === "Opening" => "OPENING",
            $c["amount"] < 0 => "PAID OUT",
            default => "RECEIVED",
        };
        return $r;
    }
    $r["summary"] = $summary || !$r["invoice"];
    $r["title"] = $r["summary"] ? "Order summary" : "Invoice";
    $r["number"] = $r["summary"] ? $r["ref"] : $r["invoice"];
    if ($r["summary"]) {
        $r["issued"] = $r["day"];
    }
    $r["stamp"] = match (true) {
        $r["status"] === "Cancelled" => "CANCELLED",
        $r["credits"] > 0 && $r["credits"] == $r["total"] => "CREDITED",
        $r["due"] == 0 && $r["received"] > 0 => "PAID",
        $r["received"] > 0 => "PART PAID",
        $r["due"] > 0 => "UNPAID",
        default => "NO CHARGE",
    };
    $r["lines"] = rows("SELECT * FROM entries WHERE doc=? ORDER BY id", $id);
    return $r;
}
function thermalMarkup($r, $src)
{
    global $settings;
    $pair = static function ($label, $value) {
        return "<tr><td>" .
            h($label) .
            '</td><td class="right">' .
            h($value) .
            "</td></tr>";
    };
    $row = static function ($label, $value, $bold = false) use ($pair) {
        $class = in_array($label, ["Balance", "Amount"])
            ? "balance"
            : ($bold
                ? "emphasis"
                : "");
        return '<table class="' .
            $class .
            '">' .
            $pair($label, str_replace("₦", "NGN ", money($value))) .
            "</table>";
    };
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
        '<div class="ticketTitle">' .
        h(strtoupper($r["title"])) .
        '</div><div class="serial">' .
        h($r["number"]) .
        "</div>" .
        '<table class="ticketMeta">' .
        $pair(
            !empty($r["summary"]) ? "Ordered" : "Issued",
            date("d M Y", strtotime($r["issued"])),
        );
    if (empty($r["summary"])) {
        $html .= $pair($r["kind"], $r["ref"]);
    }
    if ($r["invoice"] && $r["title"] !== "Invoice") {
        $html .= $pair("Invoice", $r["invoice"]);
    }
    if (!empty($r["summary"])) {
        $html .= $pair("Status", $r["status"]);
        if ($r["scheduled"]) {
            $html .= $pair(
                "Scheduled",
                date("d M Y, H:i", strtotime($r["scheduled"])),
            );
        }
    }
    $html .=
        '</table><div class="buyer">' .
        h($r["name"] ?: ($r["kind"] === "Order" ? "Walk-in" : $r["kind"])) .
        "</div><div>" .
        h($r["label"]) .
        "</div>";
    if (!empty($r["payment"])) {
        $c = $r["payment"];
        $html .=
            '<div class="rule"></div><table class="ticketMeta">' .
            $pair("Method", $c["method"]) .
            $pair("Direction", $c["amount"] < 0 ? "Outgoing" : "Incoming");
        if ($c["original"]) {
            $html .= $pair("Reverses", $c["original"]);
        }
        if ($c["reversed_by"]) {
            $html .= $pair("Reversed by", $c["reversed_by"]);
        }
        $html .= "</table>";
        if ($c["memo"] !== "") {
            $html .=
                '<div class="memo">Reference · ' . h($c["memo"]) . "</div>";
        }
        $html .= $row("Amount", abs($c["amount"]));
        if (in_array($r["kind"], ["Order", "Purchase"])) {
            $html .= $row("Due now", $r["due"]);
        }
    } else {
        if ($r["summary"]) {
            if ($r["phone"]) {
                $html .= "<div>" . h($r["phone"]) . "</div>";
            }
            if ($r["address"] && str_contains($r["label"], "Delivery")) {
                $html .= "<div>" . h($r["address"]) . "</div>";
            }
            if ($r["notes"]) {
                $html .=
                    '<div class="memo">Notes · ' . h($r["notes"]) . "</div>";
            }
        }
        $html .=
            '<table class="headings"><tr><td>ITEM</td><td class="right">AMOUNT</td></tr></table>';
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
        $html .= '<div class="rule"></div>' . $row("Subtotal", $base);
        foreach (
            ["discount" => "Discount", "extra" => "Delivery", "tax" => "Tax"]
            as $key => $label
        ) {
            if ($r[$key]) {
                $html .= $row(
                    $label,
                    $key === "discount" ? -$r[$key] : $r[$key],
                );
            }
        }
        $html .= $row("Total", $r["total"], true);
        if ($r["credits"]) {
            $html .= $row("Credits", -$r["credits"]);
        }
        $html .=
            $row("Received", $r["received"]) . $row("Balance", $r["due"], true);
    }
    $thanks = isset($r["payment"]) ? "Thank you!" : "Thank you for your order!";
    return $html .
        '<div class="signature" data-paid="' .
        (in_array($r["stamp"], ["PAID", "RECEIVED"]) ? "yes" : "no") .
        '"><div class="seal">' .
        h($r["stamp"]) .
        '</div><div class="thanks">' .
        $thanks .
        '</div><div class="ornament">• &nbsp; ◆ &nbsp; •</div></div></div>';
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
    .ticket .memo{margin:1.5mm 0;white-space:pre-wrap}.ticket .serial{font-size:11pt;font-weight:bold;letter-spacing:.25mm}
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
    if (
        $ticket["invoice"] ||
        (isset($ticket["payment"]) && $ticket["kind"] === "Order")
    ) {
        if ($ticket["title"] !== "Order summary") {
            echo '<a class=btnx href="' .
                url(["summary" => 1, "receipt" => null]) .
                '">Order summary</a>';
        }
        if ($ticket["invoice"] && $ticket["title"] !== "Invoice") {
            echo '<a class=btnx href="' .
                url(["summary" => null, "receipt" => null]) .
                '">Invoice</a>';
        }
    }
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
    $prefix = match ($ticket["title"]) {
        "Payment receipt" => "receipt",
        "Order summary" => "order",
        default => "invoice",
    };
    $pdf->stream($prefix . "-" . $ticket["number"] . ".pdf");
    exit();
}
