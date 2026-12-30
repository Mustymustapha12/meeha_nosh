if (process.env.MEEHA_DEMO !== "disposable")
  throw Error("Use an isolated, empty local demo database only");
const { chromium } = require("playwright"),
  fs = require("fs");
(async () => {
  const br = await chromium.launch({ channel: "chrome" }),
    p = await br.newPage({ viewport: { width: 1440, height: 960 } });
  fs.mkdirSync("private", { recursive: true });
  p.setDefaultTimeout(10000);
  p.on("dialog", (d) => d.accept());
  const errors = [];
  p.on("pageerror", (e) => errors.push(e.stack));
  p.on("console", (m) => {
    if (m.type() === "error") errors.push(m.text());
  });
  const go = async (q) => {
    await p.goto("http://127.0.0.1:8765/?" + q);
    if (!(await p.locator("main").count())) throw Error("failed " + q);
  };
  const key = fs.readFileSync(".env", "utf8").match(/SETUP_KEY="(.+)"/)[1],
    password = process.env.MEEHA_TEST_PASSWORD,
    email = "owner@example.invalid";
  const shot = async (name) => {
    await p.waitForTimeout(450);
    await p.screenshot({
      path: "docs/screens/" + name + ".png",
      fullPage: true,
    });
  };
  const post = async (data) => {
    for (let [k, v] of Object.entries(data)) {
      const el = p.locator('main [name="' + k + '"]').first();
      if ((await el.evaluate((e) => e.tagName)) === "SELECT")
        await el.selectOption(v === true ? { index: 1 } : String(v));
      else await el.fill(String(v));
    }
    await p.locator("main button.primary").click();
    await p.waitForTimeout(200);
    if (await p.locator("[role=alert]").count())
      throw Error(await p.locator("[role=alert]").innerText());
    if (!(await p.locator("aside").count()))
      throw Error("save failed " + p.url());
  };
  await go("");
  const denied = await p.request.get(
    "http://127.0.0.1:8765/?p=Reports&export=csv",
  );
  if (!/Sign in|Create account/.test(await denied.text()))
    throw Error("private export");
  await go("");
  if (!password) throw Error("Provide MEEHA_TEST_PASSWORD");
  if (await p.locator("[name=key]").count())
    await post({ key, email, password });
  else await post({ email, password });
  const csrfTest = await p.request.post("http://127.0.0.1:8765/?p=Customers", {
    form: { action: "Customer", name: "Blocked" },
  });
  if (!(await csrfTest.text()).includes("Refresh this page"))
    throw Error("CSRF test");
  if (process.argv[2] === "seed") {
    for (let [q, data] of [
      ["Ingredients&new=Ingredient", { name: "Flour", category: "Dry goods" }],
      [
        "Products&new=Product",
        {
          name: "Beef samosa",
          category: "Samosas",
          price: 500,
          variant: "Fried",
        },
      ],
      ["Suppliers&new=Supplier", { name: "Example Mill" }],
      [
        "Purchases&new=Purchase",
        { "stock[]": true, "units[]": 10, "value[]": 18000, paid: 18000 },
      ],
      [
        "Recipes&new=Recipe",
        { "stock[]": true, "units[]": 2, expected: 100, extra: 2400 },
      ],
      [
        "Production&new=Production",
        {
          "stock[]": true,
          "units[]": 2,
          expected: 100,
          qty: 96,
          waste: 4,
          extra: 2400,
        },
      ],
      ["Customers&new=Customer", { name: "Sample customer" }],
      [
        "Sales&new=Sale",
        { party: true, "stock[]": true, "units[]": 50, paid: 20000 },
      ],
      ["Orders&new=Order", { "stock[]": true, "units[]": 12 }],
      ["Expenses&new=Expense", { amount: 1200 }],
      ["Payments&new=Payment", { id: true, amount: 2000 }],
      ["Closings&new=Close", { amount: 400, notes: "Training close" }],
    ]) {
      console.log(q);
      await go("p=" + q);
      await post(data);
    }
  }
  for (let width of [1440, 768, 390]) {
    await p.setViewportSize({ width, height: width === 390 ? 844 : 960 });
    for (let [name, q] of Object.entries({
      dashboard: "",
      order: "p=Orders&new=Order",
      reports: "p=Reports",
      inventory: "p=Inventory",
      production: "p=Production",
      settings: "p=Settings",
      orders: "p=Orders",
      expenses: "p=Expenses",
    })) {
      await go(q);
      if (
        await p.evaluate(
          () => document.documentElement.scrollWidth > innerWidth,
        )
      )
        throw Error("overflow " + name + " " + width);
      if (width === 1440 || ["dashboard", "order", "reports"].includes(name))
        await shot(name + width);
    }
  }
  await go("p=Reports&report=Sales+by+product");
  await shot("analytics390");
  await go("p=Reports");
  for (const t of await p.locator("[name=report] option").allTextContents()) {
    await go("p=Reports&report=" + encodeURIComponent(t));
    if (
      !(await p.locator(".panel").count()) ||
      (await p.locator("section.panel h3").first().textContent()) !== t
    )
      throw Error("report failed " + t);
  }
  for (const ext of ["csv", "xlsx", "pdf"]) {
    const r = await p.request.get(
      "http://127.0.0.1:8765/?p=Reports&export=" + ext,
    );
    const body = await r.body();
    if (
      !r.ok() ||
      !body
        .subarray(0, 200)
        .toString()
        .includes({ pdf: "%PDF", xlsx: "PK", csv: "25,000.00" }[ext])
    )
      throw Error("export " + ext);
    if (ext === "csv")
      for (const figure of [
        "₦20,675.00",
        "₦3,125.00",
        "₦17,275.00",
        '"Produced #",96',
        '"Finished stock #",46',
      ]) {
        if (!body.toString().includes(figure))
          throw Error("Unexpected ledger, missing " + figure);
      }
    console.log(ext, r.status(), body.length);
    fs.writeFileSync("private/overview." + ext, body);
  }
  await go("p=Payments");
  const receipt = await p
    .getByText("Receipt", { exact: true })
    .and(p.locator('a[href*="receipt="]'))
    .first()
    .getAttribute("href");
  const invoice = await p
    .locator('a[href*="doc="]')
    .first()
    .getAttribute("href");
  for (const [key, link] of Object.entries({ receipt, invoice })) {
    const pdf = await p.request.get(
      "http://127.0.0.1:8765/" + link + "&export=pdf",
    );
    const body = await pdf.body();
    if (!body.toString("ascii", 0, 4).includes("%PDF")) throw Error(key);
    fs.writeFileSync("private/" + key + ".pdf", body);
  }
  await go("p=Reports&report=Orders&match[Status]=Pending");
  if ((await p.locator("tbody tr").count()) !== 1) throw Error("filter");
  const pageForm = await p
    .locator("aside form")
    .evaluate((f) => Object.fromEntries(new FormData(f)));
  const testForm = { ...pageForm, action: "Customer", name: "Duplicate test" };
  await p.request.post("http://127.0.0.1:8765/?p=Customers", {
    form: testForm,
  });
  const retry = await p.request.post("http://127.0.0.1:8765/?p=Customers", {
    form: testForm,
  });
  if (!(await retry.text()).includes("Already saved"))
    throw Error("duplicate submission");
  await p.locator("#menu").click();
  await p.locator("aside button").click();
  await shot("login390");
  await p.setViewportSize({ width: 1440, height: 960 });
  await shot("login1440");
  if (errors.length) throw Error(errors.join("\n"));
  await br.close();
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
