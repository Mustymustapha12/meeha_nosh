<?php
function item($id, $kind = null)
{
    $r = one("SELECT * FROM items WHERE id=?", $id);
    check($r && (!$kind || $kind === $r["kind"]), "Select a valid stock item.");
    return $r;
}
function doc($id)
{
    $r = one("SELECT * FROM docs WHERE id=?", $id);
    check($r, "Choose a document.");
    return $r;
}
function amount($key = "amount")
{
    return scaled(field($key));
}
function quantity($key = "qty")
{
    return scaled(field($key), 3);
}
function convertUnit($n, $from, $to)
{
    if (!$from || $from === $to) {
        return $n;
    }
    foreach ([["g", "kg"], ["ml", "L"]] as [$small, $large]) {
        if ($from === $large && $to === $small) {
            return $n * 1000;
        }
        if ($from === $small && $to === $large) {
            check(
                $n % 1000 === 0,
                "Use a whole number of grams or millilitres.",
            );
            return intdiv($n, 1000);
        }
    }
    throw new DomainException(
        "Choose a matching unit. Packs and pieces are separate units.",
    );
}
function move($doc, $id, $qty, $reason, $value = null)
{
    $r = item($id);
    check(
        $qty != 0 && $r["qty"] + $qty >= 0,
        "Check available stock for " . $r["name"] . ".",
    );
    check(
        day() >=
            (one("SELECT MAX(day) latest FROM moves WHERE item=?", $id)[
                "latest"
            ] ??
                "0000-00-00"),
        "Stock movements must follow date order.",
    );
    if ($qty < 0) {
        $value = -ratio($r["worth"], -$qty, $r["qty"]);
    }
    check($value !== null, "Enter the cost of the incoming stock.");
    query(
        "UPDATE items SET qty=qty+?,worth=worth+? WHERE id=?",
        $qty,
        $value,
        $id,
    );
    $moveId = add("moves", [
        "doc" => $doc,
        "day" => day(),
        "item" => $id,
        "qty" => $qty,
        "amount" => $value,
        "reason" => $reason,
        "batch" => $qty > 0 ? field("batch") : "",
        "expiry" =>
            $qty > 0 && field("expiry") ? validDay(field("expiry")) : null,
    ]);
    if ($qty < 0) {
        $left = -$qty;
        foreach (
            rows(
                "SELECT m.id,m.expiry,m.batch,m.qty-COALESCE((SELECT SUM(qty) FROM allocations WHERE incoming=m.id),0) available FROM moves m WHERE m.item=? AND m.qty>0 ORDER BY m.expiry IS NULL,m.expiry,m.id",
                $id,
            )
            as $lot
        ) {
            if ($reason === "Consumption" || $reason === "Sale") {
                if ($lot["expiry"] && $lot["expiry"] < day()) {
                    continue;
                }
            } elseif (
                field("batch") !== "" &&
                field("batch") !== $lot["batch"]
            ) {
                continue;
            }
            $take = min($left, $lot["available"]);
            if ($take <= 0) {
                continue;
            }
            add("allocations", [
                "incoming" => $lot["id"],
                "outgoing" => $moveId,
                "qty" => $take,
            ]);
            $left -= $take;
            if (!$left) {
                break;
            }
        }
        check(
            !$left,
            "Insufficient eligible stock. Check the lot number or record expired stock separately.",
        );
    }
    return abs($value);
}
function reference($prefix, $id)
{
    return $prefix . "-" . str_pad($id, 6, "0", STR_PAD_LEFT);
}
function paid($id)
{
    return (int) one(
        "SELECT COALESCE(SUM(amount),0) n FROM cash WHERE doc=?",
        $id,
    )["n"];
}
function pay($id, $n, $reverse = null)
{
    global $settings;
    $r = doc($id);
    check(
        day() >= $r["day"],
        "Choose a payment date on or after " . $r["day"] . ".",
    );
    check(
        $r["status"] !== "Cancelled",
        "This record is cancelled. Choose an active record for this payment.",
    );
    check($n != 0, "Enter a payment amount greater than zero.");
    $method = $reverse["method"] ?? field("method");
    check(
        $reverse || in_array($method, optionsFor("methods")),
        "Select a payment method.",
    );
    $net = paid($id) + $n;
    $r["total"] -= one(
        "SELECT COALESCE(SUM(amount),0) n FROM credits WHERE doc=?",
        $id,
    )["n"];
    $direction = in_array($r["kind"], ["Order", "Opening"]) ? 1 : -1;
    check(
        $net * $direction >= 0 && abs($net) <= $r["total"],
        "Amount exceeds the balance or available payment.",
    );
    $cid = add("cash", [
        "doc" => $id,
        "day" => day(),
        "method" => $method,
        "amount" => $n,
        "memo" => field("memo"),
        "reversal" => $reverse["id"] ?? null,
    ]);
    query(
        "UPDATE cash SET ref=? WHERE id=?",
        reference($settings["receipt"], $cid),
        $cid,
    );
}
function statusChange($id, $status)
{
    global $settings;
    $d = doc($id);
    $final = ["Completed", "Delivered"];
    $old = $d["status"];
    check(
        $d["kind"] === "Order" &&
            $status !== $old &&
            in_array($status, [
                "Pending",
                "Confirmed",
                "Preparing",
                "Ready",
                "Completed",
                "Delivered",
                "Cancelled",
            ]) &&
            $old !== "Cancelled" &&
            (!in_array($old, $final) ||
                ($old === "Completed" && $status === "Delivered")),
        "This order cannot be changed to that status.",
    );
    check(
        day() >= $d["day"] &&
            day() >=
                (one("SELECT MAX(day) n FROM history WHERE doc=?", $id)["n"] ??
                    ""),
        "Choose a date on or after both the order date and the most recent status change.",
    );
    if ($status === "Cancelled") {
        check(!paid($id), "Refund all payments before cancelling.");
    }
    $inv = null;
    if (in_array($status, $final) && !in_array($old, $final)) {
        $total = 0;
        foreach (rows("SELECT * FROM entries WHERE doc=?", $id) as $line) {
            $cost = move($id, $line["item"], -$line["qty"], "Sale");
            $total += $cost;
            query("UPDATE entries SET cost=? WHERE id=?", $cost, $line["id"]);
        }
        query("UPDATE docs SET cost=? WHERE id=?", $total, $id);
        $sequence = one(
            "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(invoice,'-',-1) AS UNSIGNED)),0)+1 n FROM history WHERE invoice IS NOT NULL",
        );
        $inv = reference($settings["invoice"], $sequence["n"]);
    }
    query("UPDATE docs SET status=? WHERE id=?", $status, $id);
    add("history", [
        "doc" => $id,
        "day" => day(),
        "status" => $status,
        "invoice" => $inv,
    ]);
}
function operate($action)
{
    global $settings;
    check(
        day() <= today() || $action === "Plan",
        "Use today or an earlier posting date.",
    );
    $id = (int) field("id");
    $notes = field("notes");
    if (in_array($action, ["Customer", "Supplier"])) {
        if (field("email")) {
            check(
                filter_var(field("email"), FILTER_VALIDATE_EMAIL),
                "Enter a complete contact email such as name@example.com or leave it blank.",
            );
        }
        $data = [
            "kind" => $action,
            "name" => required("name"),
            "phone" => field("phone"),
            "address" => field("address"),
            "email" => field("email"),
            "tier" => field("tier"),
            "notes" => $notes,
        ];
        if ($id) {
            check(
                one(
                    "SELECT id FROM parties WHERE id=? AND kind=?",
                    $id,
                    $action,
                ),
                "Choose a valid contact.",
            );
            query(
                "UPDATE parties SET kind=?,name=?,phone=?,address=?,email=?,tier=?,notes=? WHERE id=?",
                ...array_merge(array_values($data), [$id]),
            );
        } else {
            $id = add("parties", $data + ["joined" => today()]);
        }
        return [$action . "s", $id];
    }
    if (in_array($action, ["Ingredient", "Product"])) {
        $unit = $id
            ? item($id, $action)["unit"]
            : ($action === "Product"
                ? "pcs"
                : required("unit"));
        check(
            in_array($unit, ["kg", "g", "L", "ml", "pcs", "packs"]),
            "Choose kg, g, L, ml, pcs or packs as the stock unit.",
        );
        $data = [
            "name" => required("name"),
            "category" => field("category"),
            "variant" => field("variant"),
            "price" => amount("price"),
            "wholesale" => amount("wholesale"),
            "promo" => amount("promo"),
            "minimum" => quantity("minimum"),
            "availability" => field("availability", "Available"),
        ];
        if ($photo = fileUpload()) {
            $data["photo"] = $photo;
        }
        if ($id) {
            item($id, $action);
            query(
                "UPDATE items SET " .
                    implode("=?,", array_keys($data)) .
                    "=? WHERE id=?",
                ...array_merge(array_values($data), [$id]),
            );
        } else {
            $id = add("items", $data + ["kind" => $action, "unit" => $unit]);
        }
        return [$action . "s", $id];
    }
    if ($action === "Status") {
        statusChange($id, required("status"));
        return ["Orders", $id . " " . field("status")];
    }
    if ($action === "Credit") {
        $d = doc($id);
        $n = amount();
        check(
            $d["kind"] === "Order" &&
                in_array($d["status"], ["Delivered", "Completed"]) &&
                $n > 0 &&
                day() >=
                    one(
                        "SELECT day FROM history WHERE doc=? AND invoice IS NOT NULL",
                        $id,
                    )["day"],
            "Select a fulfilled sale and check the date.",
        );
        $remaining =
            $d["total"] -
            one(
                "SELECT COALESCE(SUM(amount),0) n FROM credits WHERE doc=?",
                $id,
            )["n"] -
            $n;
        check($remaining >= 0, "Credit exceeds sale value.");
        $previousTax = one(
            "SELECT COALESCE(SUM(tax),0) n FROM credits WHERE doc=?",
            $id,
        )["n"];
        $creditTax =
            ratio($d["tax"], $d["total"] - $remaining, $d["total"]) -
            $previousTax;
        add("credits", [
            "tax" => $creditTax,
            "doc" => $id,
            "day" => day(),
            "amount" => $n,
            "reason" => required("memo"),
        ]);
        if (paid($id) > $remaining) {
            pay($id, $remaining - paid($id));
        }
        return ["Payments", $id . " credit " . $n];
    }
    if ($action === "Payment") {
        $r = doc($id);
        check(
            in_array($r["kind"], ["Order", "Purchase"]),
            "Choose an order or purchase to record a payment.",
        );
        pay(
            $id,
            amount() *
                ($r["kind"] === "Purchase" ? -1 : 1) *
                (field("direction") === "Refund" ? -1 : 1),
        );
        return ["Payments", $id];
    }
    if ($action === "Reverse") {
        $c = one("SELECT * FROM cash WHERE id=?", $id);
        check(
            $c &&
                !$c["reversal"] &&
                day() >= $c["day"] &&
                !one("SELECT id FROM cash WHERE reversal=?", $id),
            "This payment cannot be reversed.",
        );
        required("memo");
        $d = doc($c["doc"]);
        check(
            in_array($d["kind"], ["Expense", "Capital", "Order", "Purchase"]),
            "This entry cannot be reversed here.",
        );
        pay($c["doc"], -$c["amount"], $c);
        return ["Payments", $id];
    }
    if ($action === "Close") {
        require_once "accounting.php";
        $a = validDay(required("from"));
        $b = validDay(required("to"));
        check(
            $a <= $b && $b <= today(),
            "Choose a closing period with the start on or before the end and no dates after today.",
        );
        $channel = field("method", "Cash");
        check(
            in_array($channel, optionsFor("methods")),
            "Choose a payment method listed in Settings.",
        );
        $s = summary($a, $b, $channel);
        $s["Channel"] = $channel;
        $s["Actual cash"] = amount();
        $s["Difference"] = amount() - $s["Closing cash"];
        add("closings", [
            "start_day" => $a,
            "end_day" => $b,
            "snapshot" => json_encode($s),
            "notes" => required("notes"),
        ]);
        return ["Closings", $a . " to " . $b];
    }
    check(
        in_array($action, [
            "Opening",
            "Adjustment",
            "Recipe",
            "Production",
            "Plan",
            "Purchase",
            "Expense",
            "Capital",
            "Sale",
            "Order",
        ]),
    );
    $kind = $action === "Sale" ? "Order" : $action;
    $party = field("party") ?: null;
    $product = field("item") ?: null;
    if ($party) {
        check(
            one("SELECT kind FROM parties WHERE id=?", $party)["kind"] ===
                ($kind === "Purchase" ? "Supplier" : "Customer"),
        );
    }
    if ($kind === "Purchase") {
        check($party, "Select a supplier.");
    }
    if (in_array($kind, ["Production", "Plan", "Recipe"])) {
        item($product, "Product");
    }
    $qty = quantity();
    $expected = quantity("expected");
    $extra = amount("extra");
    $waste = quantity("waste");
    $label = field("label");
    $discount = amount("discount");
    check(
        !$discount || $kind === "Order",
        "Only sales and orders accept discounts. Clear the discount and try again.",
    );
    check(
        !$extra || in_array($kind, ["Order", "Recipe", "Production"]),
        "Remove the extra charge. This record does not support it.",
    );
    if ($kind === "Order") {
        check(
            in_array(field("tier"), ["Retail", "Wholesale"]) &&
                in_array(field("service"), ["Pickup", "Delivery"]),
        );
        $label = field("tier") . " · " . field("service");
    }
    if ($kind === "Expense") {
        check(
            in_array($label, optionsFor("categories")),
            "Choose an expense category listed in Settings.",
        );
    }
    if ($kind !== "Plan") {
        check(
            day() <= today(),
            "Use a plan for future production. Record transactions on or before today.",
        );
    }
    $plan = $kind === "Production" ? (int) field("plan") : 0;
    if ($plan) {
        $source = doc($plan);
        check(
            $source["kind"] === "Plan" &&
                $source["item"] == $product &&
                !$source["status"],
            "Select an open plan for this product.",
        );
        query("UPDATE docs SET status='Completed' WHERE id=?", $plan);
    }
    $id = add("docs", [
        "plan_id" => $plan ?: null,
        "kind" => $kind,
        "day" => day(),
        "party" => $party,
        "item" => $product,
        "label" => $label,
        "qty" => $qty,
        "expected" => $expected,
        "extra" => $extra,
        "discount" => $discount,
        "waste" => $waste,
        "notes" => $notes,
        "due" => field("due") ?: null,
        "attachment" => fileUpload(),
    ]);
    $ref = reference(
        $kind === "Order"
            ? $settings["order"]
            : strtoupper(substr($kind, 0, 3)),
        $id,
    );
    query("UPDATE docs SET ref=? WHERE id=?", $ref, $id);
    if (in_array($kind, ["Opening", "Expense", "Capital"])) {
        $n = amount();
        query("UPDATE docs SET total=? WHERE id=?", $n, $id);
        pay($id, $kind === "Opening" ? $n : -$n);
        return [$kind === "Opening" ? "Payments" : "Expenses", $ref];
    }
    if ($kind === "Adjustment") {
        check(
            in_array($label, [
                "Opening stock",
                "Increase",
                "Decrease",
                "Damaged",
                "Expired",
                "Wastage",
            ]),
        );
        required("notes");
        move(
            $id,
            $product,
            $qty * (in_array($label, ["Increase", "Opening stock"]) ? 1 : -1),
            $label,
            amount(),
        );
        return ["Inventory", $ref];
    }
    if ($kind === "Plan") {
        check(
            $expected > 0,
            "Enter the number of units you plan to produce. It must be greater than zero.",
        );
        return ["Production", $ref];
    }
    if (in_array($kind, ["Recipe", "Production"])) {
        check(
            $expected > 0 && $expected % 1000 === 0,
            "Enter expected pieces.",
        );
    }
    if ($kind === "Production") {
        check(
            $qty > 0 && ($qty % 1000) + ($waste % 1000) === 0,
            "Enter usable and rejected pieces as whole numbers.",
        );
    }
    $total = 0;
    $list = $_POST["stock"] ?? [];
    check(
        is_array($list) && count($list) > 0 && count($list) <= 100,
        "Add at least one line.",
    );
    foreach ($list as $i => $key) {
        $r = item($key, $kind === "Order" ? "Product" : "Ingredient");
        $q = convertUnit(
            scaled($_POST["units"][$i] ?? "", 3),
            $_POST["measure"][$i] ?? "",
            $r["unit"],
        );
        check($q > 0, "Enter a quantity for each line.");
        $cost = 0;
        if ($kind === "Order") {
            check(
                $q % 1000 === 0 && $r["availability"] === "Available",
                "Choose whole pieces of an available product.",
            );
            $price =
                field("tier") === "Wholesale" && $r["wholesale"]
                    ? $r["wholesale"]
                    : ($r["promo"] ?:
                    $r["price"]);
            $value = ratio($price, $q, 1000);
        } elseif ($kind === "Purchase") {
            $value = scaled($_POST["value"][$i] ?? "");
            check($value > 0, "Enter total cost for each line.");
            move($id, $key, $q, "Purchase", $value);
        } elseif ($kind === "Production") {
            $value = $cost = move($id, $key, -$q, "Consumption");
        } else {
            $value = $cost = $r["qty"] ? ratio($r["worth"], $q, $r["qty"]) : 0;
        }
        $total += $value;
        add("entries", [
            "doc" => $id,
            "item" => $key,
            "label" => $r["name"] . " " . $r["variant"],
            "category" => $r["category"],
            "qty" => $q,
            "amount" => $value,
            "cost" => $cost,
        ]);
    }
    check($discount <= $total, "Discount exceeds subtotal.");
    $tax =
        $kind === "Order"
            ? ratio($total - $discount, scaled($settings["tax"]), 10000)
            : 0;
    $total += $extra + $tax - $discount;
    query("UPDATE docs SET total=?,tax=? WHERE id=?", $total, $tax, $id);
    if ($kind === "Production") {
        move($id, $product, $qty, "Production", $total);
        if ($extra) {
            pay($id, -$extra);
        }
    }
    if ($kind === "Order") {
        statusChange($id, $action === "Sale" ? "Completed" : "Pending");
    }
    if (in_array($kind, ["Order", "Purchase"]) && amount("paid")) {
        pay($id, amount("paid") * ($kind === "Order" ? 1 : -1));
    }
    return [
        match ($kind) {
            "Order" => "Orders",
            "Purchase" => "Purchases",
            "Recipe" => "Recipes",
            default => "Production",
        },
        $ref,
    ];
}
