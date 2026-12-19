(() => {
  "use strict";

  const JSON_FILE = "./results.json";
  const init = async () => {
    const tbody = document.querySelector("#psi-table tbody");
    const filter = document.getElementById("filter");
    const stats = document.querySelectorAll(".summary .stat-val");
    const meta = document.querySelector("header .meta");
    if (!tbody || !filter || stats.length < 3) {
      console.error("PageSpeed report: required HTML elements are missing.");
      return;
    }
    const headers = document.querySelectorAll("#psi-table th[data-sort]");
    let data = [];
    let sortKey = null;
    let direction = 1;

    const element = (tag, className, text) => {
      const node = document.createElement(tag);
      if (className) node.className = className;
      if (text !== undefined) node.textContent = text;
      return node;
    };
    const score = (value) => {
      if (typeof value !== "number" && typeof value !== "string") return null;
      if (typeof value === "string" && !value.trim()) return null;
      const n = Number(value);
      return Number.isFinite(n) && n >= 0 && n <= 100 ? n : null;
    };
    const link = (url, label, className) => {
      const node = element("a", className, label);
      try {
        const parsed = new URL(url);
        if (!["http:", "https:"].includes(parsed.protocol)) throw new Error();
        node.href = parsed.href;
        node.target = "_blank";
        node.rel = "noopener noreferrer";
        return node;
      } catch {
        return element(
          "span",
          "page-url",
          label === url ? label : "Report unavailable",
        );
      }
    };
    const badge = (value) => {
      const n = score(value);
      return element(
        "span",
        "badge badge-" +
          (n === null ? "err" : n >= 90 ? "good" : n >= 50 ? "avg" : "poor"),
        n === null ? "N/A" : String(n),
      );
    };
    const message = (text) => {
      const tr = element("tr");
      const td = element("td", "center", text);
      td.colSpan = 5;
      tr.append(td);
      tbody.replaceChildren(tr);
    };
    const render = () => {
      const q = filter.value.trim().toLowerCase();
      const rows = data.filter((p) =>
        `${p.name ?? ""} ${p.url ?? ""}`.toLowerCase().includes(q),
      );
      if (sortKey)
        rows.sort((a, b) => {
          const x = score(a[sortKey + "_score"]);
          const y = score(b[sortKey + "_score"]);
          if (x === null) return y === null ? 0 : 1;
          if (y === null) return -1;
          return (x - y) * direction;
        });
      if (!rows.length) return message("No matching pages found.");
      const fragment = document.createDocumentFragment();
      rows.forEach((p, i) => {
        const tr = element("tr");
        tr.dataset.mobile = score(p.mobile_score) ?? "";
        tr.dataset.desktop = score(p.desktop_score) ?? "";
        const page = element("td");
        page.append(element("div", "page-name", p.name || "Unnamed page"));
        if (p.url) page.append(link(p.url, p.url, "page-url"));
        if (p.error) page.append(element("div", "err-msg", String(p.error)));
        const mobile = element("td", "center");
        mobile.append(badge(p.mobile_score));
        const desktop = element("td", "center");
        desktop.append(badge(p.desktop_score));
        const reports = element("td", "links");
        reports.append(
          link(p.mobile_link, "Mobile Report", "btn-link"),
          document.createTextNode(" "),
          link(p.desktop_link, "Desktop Report", "btn-link"),
        );
        tr.append(
          element("td", "num", String(i + 1)),
          page,
          mobile,
          desktop,
          reports,
        );
        fragment.append(tr);
      });
      tbody.replaceChildren(fragment);
    };
    const average = (key) => {
      const values = data.map((p) => score(p[key])).filter((n) => n !== null);
      return values.length
        ? String(Math.round(values.reduce((a, b) => a + b, 0) / values.length))
        : "N/A";
    };
    filter.addEventListener("input", render);
    headers.forEach((th) => {
      th.addEventListener("click", () => {
        const key = th.dataset.sort;
        direction = sortKey === key ? -direction : 1;
        sortKey = key;
        headers.forEach((h) => {
          h.setAttribute(
            "aria-sort",
            h === th ? (direction === 1 ? "ascending" : "descending") : "none",
          );
          h.textContent =
            (h.dataset.sort === "mobile" ? "Mobile" : "Desktop") +
            (h === th ? (direction === 1 ? " ↑" : " ↓") : " ↕");
        });
        render();
      });
    });
    filter.disabled = true;
    stats.forEach((s) => (s.textContent = "—"));
    if (meta) meta.textContent = "Loading JSON report…";
    message("Loading PageSpeed results…");
    try {
      const response = await fetch(JSON_FILE, { cache: "no-store" });
      if (!response.ok) throw new Error(`HTTP ${response.status}`);
      const result = await response.json();
      if (
        !Array.isArray(result) ||
        result.some((p) => !p || typeof p !== "object" || Array.isArray(p))
      )
        throw new Error("Expected a JSON array of page objects.");
      data = result;
      stats[0].textContent = String(data.length);
      stats[1].textContent = average("mobile_score");
      stats[2].textContent = average("desktop_score");
      if (meta)
        meta.textContent = `Loaded: ${new Date().toLocaleString()} · Source: ${JSON_FILE} · Mode: Browser (pagespeed.web.dev snapshot links)`;
      filter.disabled = false;
      render();
    } catch (err) {
      if (meta) meta.textContent = "Unable to load JSON report.";
      message(
        `Could not load ${JSON_FILE}: ${err.message}. Serve the files over HTTP and check the filename and JSON syntax.`,
      );
      console.error("PageSpeed report:", err);
    }
  };
  if (document.readyState === "loading")
    document.addEventListener("DOMContentLoaded", init, { once: true });
  else init();
})();
