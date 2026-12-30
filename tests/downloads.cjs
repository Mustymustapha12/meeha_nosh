if (process.env.MEEHA_DEMO !== "disposable")
  throw Error("Disposable samples only");
const { chromium } = require("playwright"),
  assert = require("node:assert/strict"),
  fs = require("fs");
(async () => {
  const br = await chromium.launch({ channel: "chrome" }),
    p = await br.newPage();
  const base = "http://127.0.0.1:" + (process.env.MEEHA_PORT || 8765) + "/";
  await p.goto(base);
  await p.fill("[name=email]", "owner@example.invalid");
  await p.fill("[name=password]", process.env.MEEHA_TEST_PASSWORD);
  await p.click("button.primary");
  await p.goto(base + "?p=Reports");
  const reports = await p
    .locator("select[name=report] option")
    .allTextContents();
  assert(reports.length >= 60);
  for (const name of reports) {
    for (const [format, signature] of Object.entries({
      pdf: "%PDF",
      xlsx: "PK",
      csv: "\ufeff",
    })) {
      const url =
        base +
        "?p=Reports&report=" +
        encodeURIComponent(name) +
        "&export=" +
        format;
      const response = await p.request.get(url);
      const data = await response.body();
      assert.equal(response.status(), 200, name + " " + format);
      assert(
        data.toString("utf8", 0, 10).startsWith(signature),
        name + " " + format,
      );
      if (format === "pdf") assert(data.length > 4000, "Blank PDF " + name);
      if (name === "Activity" || name === "Sales detail")
        fs.writeFileSync("private/" + name + "." + format, data);
    }
  }
  console.log(
    reports.length +
      " reports · " +
      reports.length * 3 +
      " export responses verified",
  );
  await br.close();
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
