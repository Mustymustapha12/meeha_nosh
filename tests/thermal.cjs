if (process.env.MEEHA_DEMO !== "disposable")
  throw Error("Use a disposable fixture only");
const { chromium } = require("playwright"),
  fs = require("fs"),
  assert = require("node:assert/strict");
const host = "http://127.0.0.1:" + (process.env.MEEHA_PORT || 8765) + "/";
(async () => {
  const browser = await chromium.launch({ channel: "chrome" }),
    p = await browser.newPage(),
    errors = [];
  p.setDefaultTimeout(8000);
  p.on("pageerror", (e) => errors.push(e.stack));
  p.on("console", (m) => {
    if (m.type() === "error") errors.push(m.text());
  });
  p.on("dialog", (d) => d.accept());
  const go = async (q) => {
    const r = await p.goto(host + q);
    assert.equal(r.status(), 200, q);
  };
  await go("");
  await p.fill("[name=email]", "owner@example.invalid");
  await p.fill("[name=password]", process.env.MEEHA_TEST_PASSWORD);
  await p.click("main button.primary");
  await go("?p=Orders");
  const pending = await p
    .locator("tr")
    .filter({ hasText: "Pending" })
    .first()
    .locator('a[href*="doc="]')
    .first()
    .getAttribute("href");
  await go("?p=Payments");
  const payment = await p
    .locator("tr")
    .filter({ hasText: "Order" })
    .first()
    .locator('a[href*="receipt="]')
    .getAttribute("href");
  const purchase = await p
    .locator("tr")
    .filter({ hasText: "Purchase" })
    .first()
    .locator('a[href*="receipt="]')
    .getAttribute("href");
  for (const [name, link, title, stamp] of [
    ["summary", pending, "ORDER SUMMARY", "UNPAID"],
    ["receipt", payment, "PAYMENT RECEIPT", "RECEIVED"],
    ["outgoing", purchase, "PAYMENT RECEIPT", "PAID OUT"],
  ]) {
    for (const width of [58, 80]) {
      await p.setViewportSize({
        width: width === 58 ? 390 : 1280,
        height: 900,
      });
      await go(link + "&width=" + width);
      assert.equal(await p.locator(".ticketTitle").textContent(), title);
      assert.equal(await p.locator(".seal").textContent(), stamp);
      const contents = await p.locator(".ticket").innerText();
      if (name === "summary") {
        assert.match(contents, /Pending/);
        assert.match(contents, /6,000.00/);
      }
      if (name === "receipt") {
        assert.match(contents, /2,000.00/);
        assert.match(contents, /3,000.00/);
      }
      assert.equal(
        await p.evaluate(
          () => document.documentElement.scrollWidth > innerWidth,
        ),
        false,
      );
      await p
        .locator(".ticket")
        .screenshot({ path: "docs/screens/" + name + width + ".png" });
      await p.emulateMedia({ media: "print" });
      assert.equal(await p.locator(".ticketBox>.bar").isVisible(), false);
      assert.equal(await p.locator(".seal").isVisible(), true);
      await p.emulateMedia({ media: "screen" });
      const pdf = await (await p.request.get(p.url() + "&export=pdf")).body();
      const size = pdf
        .toString("latin1")
        .match(
          /\/MediaBox\s*\[\s*0(?:\.0+)?\s+0(?:\.0+)?\s+([\d.]+)\s+([\d.]+)/,
        );
      assert(
        pdf.length > 4000 &&
          size &&
          Math.abs(+size[1] - (width * 72) / 25.4) < 1 &&
          +size[2] < 2000,
      );
      assert.match(pdf.toString("latin1"), /\/Count 1\b/);
      fs.writeFileSync("private/" + name + width + ".pdf", pdf);
    }
  }
  await go(payment + "&width=58");
  await p.getByText("Order summary", { exact: true }).click();
  assert.equal(await p.locator(".seal").textContent(), "PART PAID");
  await p.getByRole("link", { name: "Invoice", exact: true }).click();
  assert.equal(await p.locator(".ticketTitle").textContent(), "INVOICE");
  assert.match(p.url(), /width=58/);
  console.log(
    "Order summaries, receipts, outgoing payments, print mode and PDF widths passed",
  );
  await go("?p=Sales&new=Sale");
  for (const name of ["party", "stock[]"]) {
    await p.locator('select[name="' + name + '"]').evaluate((el) => {
      el.selectedIndex = -1;
      el.dispatchEvent(new Event("input", { bubbles: true }));
    });
    await p.selectOption('select[name="' + name + '"]', { index: 1 });
  }
  await p.selectOption("[name=service]", "Delivery");
  await p.fill("[name=extra]", "50");
  await p.fill("[name=discount]", "100");
  await p.click("#append");
  await p.locator('select[name="stock[]"]').last().selectOption({ index: 1 });
  assert.match(await p.locator("#estimate").textContent(), /950.00/);
  await p.locator(".remove").first().click();
  assert.match(await p.locator("#estimate").textContent(), /450.00/);
  await p.fill("[name=paid]", "451");
  await p.click("main button.primary");
  await p.locator("[role=alert]").waitFor();
  assert.equal(await p.inputValue("[name=paid]"), "451");
  assert.deepEqual(errors, []);
  console.log(
    "Selection reset, delivery, discount, row changes and overpayment handling passed",
  );
  await browser.close();
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
