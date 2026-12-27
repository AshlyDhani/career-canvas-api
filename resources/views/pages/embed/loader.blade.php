/*
 * Embed widget loader. An employer drops one tag on their own site:
 *
 *   <script src="https://this-site/embed.js" data-token="XYZ" data-theme="auto"></script>
 *
 * It fetches that employer's live jobs from the public embed API and renders a
 * responsive list where the tag sits. No iframe, so nothing to size. Plain ES5.
 */
(function () {
  "use strict";
  var current = document.currentScript;
  if (!current) return;

  // The site this script was loaded from; the API lives on the same origin.
  var BASE = {!! json_encode($base, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!};
  try {
    var origin = new URL(current.src, window.location.href).origin;
    if (origin && origin !== "null") BASE = origin;
  } catch (e) {
    /* keep the fallback */
  }

  var token = current.getAttribute("data-token");
  if (!token) {
    console.error("[jobs embed] missing data-token attribute");
    return;
  }
  var theme = (current.getAttribute("data-theme") || "auto").toLowerCase();

  function resolvedTheme() {
    if (theme === "light" || theme === "dark") return theme;
    try {
      return window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light";
    } catch (e) {
      return "light";
    }
  }

  var host = document.createElement("div");
  host.className = "zjw-root" + (resolvedTheme() === "dark" ? " zjw-dark" : "");
  current.parentNode.insertBefore(host, current.nextSibling);

  function injectStyles() {
    if (document.getElementById("zjw-styles")) return;
    var css =
      ".zjw-root{--zjw-bg:#ffffff;--zjw-fg:#0a1930;--zjw-muted:#5a6b85;--zjw-border:#e6e8ee;--zjw-chip:#eef1f5;--zjw-accent:#0d7a6f;--zjw-link:#0d7a6f;--zjw-salary:#3f7d19;font-family:ui-sans-serif,system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:var(--zjw-fg);text-align:left}" +
      ".zjw-root.zjw-dark{--zjw-bg:#0f1729;--zjw-fg:#e6edf7;--zjw-muted:#8ba0bd;--zjw-border:rgba(255,255,255,.1);--zjw-chip:rgba(255,255,255,.1);--zjw-link:#5fd4c4;--zjw-salary:#8fd14f}" +
      ".zjw-root *{box-sizing:border-box}" +
      ".zjw-grid{display:grid;gap:12px;grid-template-columns:repeat(auto-fill,minmax(260px,1fr))}" +
      ".zjw-card{display:flex;flex-direction:column;border:1px solid var(--zjw-border);background:var(--zjw-bg);border-radius:14px;padding:16px;text-decoration:none;color:var(--zjw-fg);transition:border-color .2s,transform .2s}" +
      ".zjw-card:hover{border-color:var(--zjw-accent);transform:translateY(-2px)}" +
      ".zjw-title{font-size:15px;font-weight:600;margin:0 0 4px;line-height:1.3}" +
      ".zjw-meta{font-size:12.5px;color:var(--zjw-muted);margin:0 0 2px}" +
      ".zjw-salary{font-size:13px;font-weight:600;color:var(--zjw-salary);margin-top:8px}" +
      ".zjw-badges{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}" +
      ".zjw-badge{font-size:11px;font-weight:600;padding:2px 8px;border-radius:999px;background:var(--zjw-chip);color:var(--zjw-muted)}" +
      ".zjw-featured{color:#fff;background:var(--zjw-accent)}" +
      ".zjw-footer{margin-top:14px;font-size:12px;color:var(--zjw-muted);text-align:right}" +
      ".zjw-footer a{color:var(--zjw-link);font-weight:600;text-decoration:none}" +
      ".zjw-empty{border:1px dashed var(--zjw-border);border-radius:14px;padding:24px;text-align:center;color:var(--zjw-muted);font-size:14px;background:var(--zjw-bg)}";
    var style = document.createElement("style");
    style.id = "zjw-styles";
    style.appendChild(document.createTextNode(css));
    document.head.appendChild(style);
  }

  function esc(s) {
    return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }

  // Only http(s) links are rendered; anything else falls back to the job page.
  function safeUrl(url, fallback) {
    return /^https?:\/\//i.test(String(url || "")) ? url : fallback;
  }

  function labelize(s) {
    return String(s || "").replace(/_/g, " ").replace(/\b\w/g, function (m) { return m.toUpperCase(); });
  }

  function salaryText(sal) {
    if (!sal) return "";
    var cur = sal.currency || "";
    function fmt(n) { return n == null ? "" : Number(n).toLocaleString(); }
    if (sal.min != null && sal.max != null) return cur + " " + fmt(sal.min) + " - " + fmt(sal.max) + (sal.period ? " / " + sal.period : "");
    if (sal.min != null) return "From " + cur + " " + fmt(sal.min);
    return "";
  }

  function render(jobs, meta) {
    injectStyles();
    var parts = [];
    if (!jobs || !jobs.length) {
      parts.push('<div class="zjw-empty">No open positions right now. Check back soon.</div>');
    } else {
      parts.push('<div class="zjw-grid">');
      for (var i = 0; i < jobs.length; i++) {
        var j = jobs[i];
        var page = safeUrl(j.page_url, BASE + "/jobs/" + encodeURIComponent(j.slug || ""));
        parts.push('<a class="zjw-card" href="' + esc(safeUrl(j.apply_url, page)) + '" target="_blank" rel="noopener">');
        parts.push('<div class="zjw-title">' + esc(j.title) + "</div>");
        if (j.location) parts.push('<div class="zjw-meta">' + esc(j.location) + "</div>");
        var badges = [];
        if (j.is_featured) badges.push('<span class="zjw-badge zjw-featured">Featured</span>');
        if (j.employment_type) badges.push('<span class="zjw-badge">' + esc(labelize(j.employment_type)) + "</span>");
        if (j.level) badges.push('<span class="zjw-badge">' + esc(labelize(j.level)) + "</span>");
        if (j.mode) badges.push('<span class="zjw-badge">' + esc(labelize(j.mode)) + "</span>");
        var st = salaryText(j.salary);
        if (st) parts.push('<div class="zjw-salary">' + esc(st) + "</div>");
        if (badges.length) parts.push('<div class="zjw-badges">' + badges.join("") + "</div>");
        parts.push("</a>");
      }
      parts.push("</div>");
    }
    if (meta && meta.branding && meta.powered_by) {
      parts.push('<div class="zjw-footer"><a href="' + esc(safeUrl(meta.powered_by.url, BASE)) + '" target="_blank" rel="noopener">' + esc(meta.powered_by.label) + "</a></div>");
    }
    host.innerHTML = parts.join("");
  }

  fetch(BASE + "/api/embed/employers/" + encodeURIComponent(token) + "/jobs", { headers: { Accept: "application/json" } })
    .then(function (r) {
      if (!r.ok) throw new Error("HTTP " + r.status);
      return r.json();
    })
    .then(function (body) {
      if (!body || body.success === false) throw new Error("bad response");
      render(body.data || [], body.meta || {});
    })
    .catch(function (err) {
      injectStyles();
      host.innerHTML = '<div class="zjw-empty">Unable to load jobs right now.</div>';
      console.error("[jobs embed]", err);
    });
})();
