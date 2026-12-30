const $ = (s) => document.querySelector(s);
function setMenu(open) {
  document.body.classList.toggle("open", open);
  $("#menu")?.setAttribute("aria-expanded", String(open));
  if (open) $("#sidebar a")?.focus();
  else $("#menu")?.focus();
}
$("#menu")?.addEventListener("click", () =>
  setMenu(!document.body.classList.contains("open")),
);
document.addEventListener("keydown", (e) => {
  if (e.key === "Escape" && document.body.classList.contains("open"))
    setMenu(false);
});
$("#print")?.addEventListener("click", () => window.print());
const trend = $("#trend");
if (trend) {
  const series = JSON.parse(trend.dataset.values);
  new Chart(trend, {
    type: "bar",
    data: {
      labels: Object.keys(series).map((d) => d.slice(5)),
      datasets: ["Revenue", "Expenses", "Profit"].map((label, i) => ({
        label,
        type: i === 2 ? "line" : "bar",
        borderRadius: 6,
        tension: 0.25,
        borderColor: ["#df3656", "#e29a37", "#168471"][i],
        backgroundColor: ["#df3656", "#e29a37", "#168471"][i],
        data: Object.values(series).map((r) => r[i]),
      })),
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: {
          position: "bottom",
          labels: { usePointStyle: true, boxHeight: 7 },
        },
      },
    },
  });
}
const lines = $(".lines");
if (lines) {
  const form = lines.closest("form"),
    input = (k) => form.elements.namedItem(k);
  const fmt = (n) =>
    n.toLocaleString(undefined, {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    });
  function update() {
    let subtotal = 0;
    for (const row of lines.querySelectorAll(".entry")) {
      const get = (k) => row.querySelector('[name="' + k + '[]"]');
      const selection = get("stock").selectedOptions[0];
      if (!selection?.value) {
        row.querySelector("output").textContent = "—";
        continue;
      }
      const d = selection.dataset;
      const unit = get("measure")?.value;
      let qty = Number(get("units").value);
      if (unit && unit !== d.unit)
        qty *= unit === "kg" || unit === "L" ? 1000 : 0.001;
      const price =
        input("tier")?.value === "Wholesale" && Number(d.wholesale)
          ? d.wholesale
          : d.price;
      const value = get("value")
        ? Number(get("value").value)
        : input("tier")
          ? (qty * price) / 100
          : (qty * d.worth * 10) / d.qty;
      row.querySelector("output").textContent = Number.isFinite(value)
        ? fmt(value)
        : "—";
      subtotal += Number.isFinite(value) ? Math.round(value * 100) : 0;
    }
    const base = subtotal - Math.round((input("discount")?.value || 0) * 100);
    const total =
      (base +
        (input("tier") ? Math.round((base * lines.dataset.tax) / 100) : 0) +
        Math.round((input("extra")?.value || 0) * 100)) /
      100;
    const pieces = input("qty")?.value || input("expected")?.value;
    $("#estimate").textContent =
      "Estimated total · " +
      fmt(total) +
      (Number(pieces) ? "  /  " + fmt(total / pieces) + " each" : "") +
      (input("paid") ? "  ·  Balance " + fmt(total - input("paid").value) : "");
  }
  form.addEventListener("input", (e) => {
    if (e.target.name === "service")
      input("extra").value =
        e.target.value === "Delivery" ? $("#delivery").dataset.fee : 0;
    if (e.target.name === "party" && input("tier"))
      input("tier").value = e.target.selectedOptions[0]?.text.endsWith(
        "Wholesale",
      )
        ? "Wholesale"
        : "Retail";
    update();
  });
  lines.addEventListener("click", (e) => {
    const row = $(".entry");
    if (e.target.id === "append") {
      const next = row.cloneNode(true);
      next.querySelectorAll("select").forEach((s) => {
        for (const option of s.options) option.hidden = false;
        s.selectedIndex = 0;
      });
      next
        .querySelectorAll("input")
        .forEach((i) => (i.value = i.name === "units[]" ? "1" : ""));
      lines.insertBefore(next, e.target);
    }
    if (
      e.target.matches(".remove") &&
      lines.querySelectorAll(".entry").length > 1
    )
      e.target.closest(".entry").remove();
    update();
  });
  window.addEventListener("pageshow", update);
  update();
}
window.addEventListener("pageshow", (e) => {
  if (e.persisted)
    document.querySelectorAll("[data-posting]").forEach((button) => {
      button.disabled = false;
      delete button.dataset.posting;
    });
});
for (const form of document.querySelectorAll("form[method=post]"))
  form.addEventListener("submit", (e) => {
    const action = form.elements.namedItem("action").value;
    if (
      action === "Restore" &&
      !confirm("Replace business records and sign out everyone?")
    ) {
      e.preventDefault();
      return;
    }
    if (
      [
        "Credit",
        "Close",
        "Status",
        "Sale",
        "Reverse",
        "Production",
        "Adjustment",
        "Payment",
        "Purchase",
      ].includes(action) &&
      !confirm(
        "Save this " +
          action.toLowerCase() +
          " and post any related stock or payment changes?",
      )
    ) {
      e.preventDefault();
      return;
    }
    if (e.submitter && action !== "Backup") {
      e.submitter.dataset.posting = "1";
      e.submitter.disabled = true;
    }
  });
function searchable(root) {
  for (const select of root.querySelectorAll(
    ".editor select,select[name=report],.entry select",
  )) {
    if (
      select.options.length < 9 ||
      select.previousElementSibling?.classList.contains("lookup")
    )
      continue;
    const field = document.createElement("input");
    field.className = "form-control lookup";
    field.placeholder = "Type to filter choices";
    field.type = "search";
    field.setAttribute("aria-label", field.placeholder);
    select.before(field);
  }
}
document.addEventListener("input", (e) => {
  if (e.target.matches(".lookup")) {
    const select = e.target.nextElementSibling;
    for (const o of select.options)
      o.hidden = !o.textContent
        .toLowerCase()
        .includes(e.target.value.toLowerCase());
  }
});
searchable(document);
if (lines)
  new MutationObserver(() => searchable(lines)).observe(lines, {
    childList: true,
  });
const plot = $("#analysis");
if (plot) {
  const list = JSON.parse(plot.dataset.chart),
    title = plot.dataset.title;
  new Chart(plot, {
    type:
      ["Expense categories", "Receipts by method"].includes(title) &&
      list.every((r) => r[1] >= 0)
        ? "doughnut"
        : "bar",
    data: {
      labels: list.map((r) => r[0]),
      datasets: [
        {
          label: title,
          data: list.map((r) => r[1]),
          backgroundColor: [
            "#cc2449",
            "#257768",
            "#f3ac4a",
            "#653447",
            "#597bc2",
            "#818444",
          ],
          borderRadius: 4,
        },
      ],
    },
    options: { maintainAspectRatio: false },
  });
}
const expected = $("input[name=expected]");
if (expected && lines && lines.dataset.kind === "Production") {
  const start = Number(expected.value),
    fields = Array.from(lines.querySelectorAll('[name="units[]"]')).map(
      (el) => [el, Number(el.value)],
    );
  const cost = $("[name=extra]"),
    base = Number(cost.value);
  $("#scaleRecipe")?.addEventListener("click", () => {
    if (
      start > 0 &&
      Number(expected.value) > 0 &&
      confirm("Scale ingredient amounts and direct costs to this output?")
    ) {
      for (const [el, n] of fields)
        el.value = ((n * expected.value) / start).toFixed(3);
      cost.value = ((base * expected.value) / start).toFixed(2);

      cost.dispatchEvent(new Event("input", { bubbles: true }));
    }
  });
}
for (const button of document.querySelectorAll("[data-start]"))
  button.addEventListener("click", () => {
    $("[name=from]").value = button.dataset.start;
    $("[name=to]").value = $("[data-start]").dataset.start;
  });
const reports = document.querySelector("select[name=report]");
reports?.addEventListener("change", () => {
  const q = new URLSearchParams({ p: "Reports", report: reports.value });
  for (const name of ["from", "to", "since", "until"])
    if (reports.form.elements.namedItem(name)?.value)
      q.set(name, reports.form.elements.namedItem(name).value);
  location.search = q.toString();
});
if (new URLSearchParams(location.search).has("print"))
  addEventListener("load", () => window.print());
const comparison = $("#compare");
if (comparison) {
  const datasets = JSON.parse(comparison.dataset.values);
  datasets.forEach((r, i) => {
    r.backgroundColor = ["#cb2245", "#257768"][i];
    r.borderRadius = 4;
  });
  new Chart(comparison, {
    type: "bar",
    data: {
      labels: ["Revenue", "Expenses", "Gross profit", "Net profit"],
      datasets,
    },
    options: {
      maintainAspectRatio: false,
      plugins: { legend: { position: "bottom" } },
    },
  });
}
