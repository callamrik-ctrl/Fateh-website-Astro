<?php
// Shop admin panel – page shell. All data comes from api.php after login.
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'");
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Fateh Shop Admin</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<style>
:root{--navy:#0f2a4a;--blue:#2563eb;--green:#15803d;--amber:#b45309;--red:#b91c1c;--line:#e2e8f0;--muted:#475569;--soft:#64748b;--bg:#f1f5f9}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);font-family:Inter,system-ui,sans-serif;color:#0f172a;font-size:14px}
button,input,select{font-family:inherit;font-size:14px}
button{cursor:pointer}
[hidden]{display:none!important}
.card{background:#fff;border:1px solid var(--line);border-radius:12px;padding:18px}
.btn{background:var(--blue);color:#fff;border:0;border-radius:8px;padding:11px 16px;font-weight:600}
.btn:disabled{opacity:.6;cursor:wait}
.btn-line{background:#fff;color:#0f172a;border:1px solid #cbd5e1;border-radius:8px;padding:9px 12px;font-weight:600}
.field{display:flex;flex-direction:column;gap:6px;font-size:13px;color:var(--muted)}
.field input,.field select,.inp{border:1px solid #cbd5e1;border-radius:8px;padding:10px;background:#fff;color:#0f172a}
.msg{font-size:13px;font-weight:600;min-height:18px}
.msg.err{color:var(--red)}.msg.ok{color:var(--green)}
/* login */
.auth{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px}
.auth .card{width:100%;max-width:380px;display:flex;flex-direction:column;gap:14px}
.auth h1{margin:0;font-size:20px}
.auth p{margin:0;color:var(--muted);line-height:1.5}
.link{background:none;border:0;padding:0;color:var(--blue);font-weight:600;text-align:left}
/* panel */
header.top{background:var(--navy);color:#fff;padding:0 16px}
.wrap{max-width:1280px;margin:0 auto}
.top .row{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding:14px 0}
.logo{display:flex;align-items:center;gap:12px}
.logo b{width:36px;height:36px;border-radius:8px;background:var(--blue);display:flex;align-items:center;justify-content:center}
.logo small{display:block;font-size:12px;color:#cbd5e1}
.who{display:flex;align-items:center;gap:10px;font-size:13px;color:#e2e8f0}
.who button{background:transparent;color:#fff;border:1px solid #475569;border-radius:8px;padding:8px 12px;font-weight:600}
nav.tabs{display:flex;flex-wrap:wrap;gap:4px}
nav.tabs button{border:0;border-radius:8px 8px 0 0;padding:12px 16px;font-weight:600;background:transparent;color:#cbd5e1}
nav.tabs button.on{background:var(--bg);color:var(--navy)}
main{padding:24px 16px}
.stack{display:flex;flex-direction:column;gap:20px}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px}
.stat .k{font-size:13px;color:var(--muted)}.stat .v{font-size:30px;font-weight:700;margin-top:6px}
.stat small{font-size:12px;color:var(--soft)}
.tools{display:flex;flex-wrap:wrap;gap:10px;align-items:center;padding:14px 18px;background:#f8fafc;border-bottom:1px solid var(--line)}
.tools .inp{flex:1 1 160px}.tools .search{flex:2 1 240px}
.count{flex:1 1 100%;font-weight:600;color:var(--navy);font-size:13px}
.tablebox{overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:960px}
th{background:#f8fafc;color:var(--muted);font-size:12px;text-align:left;padding:10px;font-weight:600}
td{border-top:1px solid var(--line);padding:12px 10px;vertical-align:middle}
td:first-child,th:first-child{padding-left:18px}
.pname{font-weight:600}.psub{font-size:12px;color:var(--soft)}
.tag{display:inline-block;font-size:11px;font-weight:700;padding:3px 7px;border-radius:999px;background:#e2e8f0;color:#334155;margin-left:6px}
.pos{color:var(--green);font-weight:600}.warn{color:var(--amber);font-weight:600}.fee{color:var(--red)}
.sw{width:48px;height:28px;border-radius:999px;border:0;padding:3px;display:flex;background:#94a3b8;justify-content:flex-start;flex:none}
.sw::after{content:"";width:22px;height:22px;border-radius:50%;background:#fff;display:block}
.sw.on{background:var(--green);justify-content:flex-end}
.sw:disabled{opacity:.5;cursor:wait}
.swlbl{font-size:12px;color:var(--muted);margin-top:4px}
.cats{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px}
.cat{display:flex;align-items:center;justify-content:space-between;gap:12px;border:1px solid var(--line);border-radius:10px;padding:12px}
.note{font-size:12px;color:var(--muted);line-height:1.5}
.toast{position:fixed;left:50%;bottom:20px;transform:translateX(-50%);background:var(--navy);color:#fff;padding:12px 16px;border-radius:10px;font-weight:600;max-width:calc(100% - 32px);z-index:9}
.toast.err{background:var(--red)}
.setup{background:#fffbeb;border:1px solid #fcd34d;color:#78350f;border-radius:12px;padding:14px 16px;line-height:1.6}
.setup code{background:#fff;border:1px solid #fcd34d;border-radius:6px;padding:2px 6px;word-break:break-all}
</style>
</head>
<body>

<!-- Login / setup screens -->
<div class="auth" id="auth" hidden>
  <div class="card">
    <div class="logo" style="color:var(--navy)"><b style="color:#fff">F</b><div><strong>Fateh Shop Admin</strong><small style="color:var(--soft)">Private</small></div></div>

    <form id="f-setup" hidden>
      <h1>First-time setup</h1>
      <p>We'll email a one-time link to <b data-email></b>. Open it to set your password.</p>
      <button class="btn" type="submit">Email me the setup link</button>
      <div class="msg"></div>
    </form>

    <form id="f-newpw" hidden>
      <h1>Set your password</h1>
      <label class="field">New password (at least 10 characters)<input type="password" name="pw" autocomplete="new-password" required minlength="10"></label>
      <label class="field">Type it again<input type="password" name="pw2" autocomplete="new-password" required minlength="10"></label>
      <button class="btn" type="submit">Save password</button>
      <div class="msg"></div>
    </form>

    <form id="f-login" hidden>
      <h1>Log in</h1>
      <label class="field">Password<input type="password" name="pw" autocomplete="current-password" required></label>
      <button class="btn" type="submit">Next</button>
      <div class="msg"></div>
      <button class="link" type="button" data-forgot>Forgot password? Email me a reset link</button>
    </form>

    <form id="f-code" hidden>
      <h1>Check your email</h1>
      <p>We sent a 6-digit code to <b data-email></b>. It works for 10 minutes.</p>
      <label class="field">Code<input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required></label>
      <button class="btn" type="submit">Log in</button>
      <div class="msg"></div>
    </form>
  </div>
</div>

<!-- Panel -->
<div id="app" hidden>
  <header class="top">
    <div class="wrap">
      <div class="row">
        <div class="logo"><b>F</b><div><strong>Fateh Shop Admin</strong><small>fatehplumelec.com · private</small></div></div>
        <div class="who"><span>Signed in · 2-step</span><button type="button" id="logout">Log out</button></div>
      </div>
      <nav class="tabs" aria-label="Admin sections">
        <button type="button" data-tab="overview" class="on">Overview</button>
        <button type="button" data-tab="products">Products</button>
        <button type="button" data-tab="categories">Categories</button>
      </nav>
    </div>
  </header>

  <main class="wrap">
    <div class="stack">
      <div class="setup" id="needs-edit" hidden>
        <b>One step left:</b> the website can read your product sheet but can't change it yet. Open the sheet
        "Fateh Shop – Product Catalogue (Website)" → Share → add <code id="sa-email"></code> as <b>Editor</b> (untick "Notify").
        Then try the switch again.
      </div>

      <section class="stats" data-show="overview">
        <div class="card stat"><div class="k">Total products</div><div class="v" id="s-total">–</div></div>
        <div class="card stat"><div class="k">Live on website</div><div class="v" id="s-live" style="color:var(--green)">–</div></div>
        <div class="card stat"><div class="k">Off (hidden)</div><div class="v" id="s-off" style="color:var(--soft)">–</div></div>
        <div class="card stat"><div class="k">Sample rows</div><div class="v" id="s-sample" style="color:var(--amber)">–</div><small>Example products to replace</small></div>
        <div class="card stat"><div class="k">Sales this month</div><div class="v">–</div><small>Comes with orders (next part)</small></div>
      </section>

      <section class="card" style="padding:0;overflow:hidden" data-show="overview products">
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;padding:16px 18px;border-bottom:1px solid var(--line)">
          <div><div style="font-weight:600;font-size:16px">Products</div><div class="note">From your Google Sheet · Square online fee 2.8% + 30¢ on product + installation · <span id="at"></span></div></div>
          <button type="button" class="btn-line" id="reload">Refresh</button>
        </div>
        <div class="tools">
          <input class="inp search" id="q" placeholder="Search name, brand, model or ID" aria-label="Search products">
          <select class="inp" id="f-dept" aria-label="Department filter"><option value="">All departments</option></select>
          <select class="inp" id="f-cat" aria-label="Category filter"><option value="">All categories</option></select>
          <div class="count" id="count"></div>
        </div>
        <div class="tablebox">
          <table>
            <thead><tr><th>Product</th><th>Your cost → Price</th><th>Margin</th><th>Installation</th><th>Square cut</th><th>In your pocket</th><th>Live / Off</th></tr></thead>
            <tbody id="rows"><tr><td colspan="7">Loading…</td></tr></tbody>
          </table>
        </div>
      </section>

      <section class="card stack" data-show="categories" hidden>
        <div><div style="font-weight:600;font-size:16px">Categories</div><div class="note">Turning a category Off hides it and all its products on the website.</div></div>
        <div class="cats" id="cats"></div>
      </section>

      <p class="note">Turning a product <b>Off</b> hides it right away. Turning something <b>On</b> (or a category change) shows on the website within about 30 minutes, after the automatic shop update.</p>
    </div>
  </main>
</div>

<div class="toast" id="toast" hidden></div>

<script>
(function () {
  var API = "api.php", csrf = "", DATA = null, TAB = "overview";
  var $ = function (s) { return document.querySelector(s); };
  function esc(s) { return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; }); }
  function money(n) { return n == null ? "—" : "$" + Number(n).toLocaleString("en-CA", { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function call(action, body) {
    return fetch(API, { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json", "X-CSRF": csrf },
      body: JSON.stringify(Object.assign({ action: action }, body || {})) })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: "Server error (" + r.status + ")" }; }); })
      .then(function (d) { if (d && d.login) showLogin(); return d; })
      .catch(function () { return { ok: false, error: "No connection. Try again." }; });
  }
  var tt;
  function toast(t, err) { var el = $("#toast"); el.textContent = t; el.className = "toast" + (err ? " err" : ""); el.hidden = false; clearTimeout(tt); tt = setTimeout(function () { el.hidden = true; }, 4000); }
  function screen(id) { ["#f-setup", "#f-newpw", "#f-login", "#f-code"].forEach(function (s) { $(s).hidden = s !== id; }); $("#auth").hidden = false; $("#app").hidden = true;
    var i = $(id).querySelector("input"); if (i) i.focus(); }
  function msg(form, t, ok) { var m = form.querySelector(".msg"); m.textContent = t || ""; m.className = "msg " + (ok ? "ok" : "err"); }
  function busy(form, on) { form.querySelector(".btn").disabled = on; }
  function showLogin() { screen("#f-login"); }

  var setupToken = new URLSearchParams(location.search).get("setup");

  call("status").then(function (s) {
    document.querySelectorAll("[data-email]").forEach(function (e) { e.textContent = s.email || "the business email"; });
    if (!s.storage) { screen("#f-setup"); msg($("#f-setup"), "The server's private folder was not found. Tell Claude."); return; }
    if (setupToken) { screen("#f-newpw"); return; }
    if (s.logged_in) { csrf = s.csrf; openApp(s); return; }
    screen(s.configured ? "#f-login" : "#f-setup");
  });

  $("#f-setup").addEventListener("submit", function (e) { e.preventDefault(); var f = this; busy(f, true);
    call("setup_send").then(function (d) { busy(f, false); msg(f, d.ok ? "Sent. Open the link in the email (check spam too)." : d.error, d.ok); }); });

  $("#f-newpw").addEventListener("submit", function (e) { e.preventDefault(); var f = this;
    if (f.pw.value !== f.pw2.value) return msg(f, "The two passwords are different.");
    busy(f, true);
    call("setup_save", { token: setupToken, password: f.pw.value }).then(function (d) { busy(f, false);
      if (!d.ok) return msg(f, d.error);
      history.replaceState(null, "", location.pathname); setupToken = null; screen("#f-login"); msg($("#f-login"), "Password saved. Log in now.", true); }); });

  $("#f-login").addEventListener("submit", function (e) { e.preventDefault(); var f = this; busy(f, true);
    call("login", { password: f.pw.value }).then(function (d) { busy(f, false); f.pw.value = "";
      if (!d.ok) return msg(f, d.error); screen("#f-code"); }); });

  $("[data-forgot]").addEventListener("click", function () { var f = $("#f-login");
    call("setup_send").then(function (d) { msg(f, d.ok ? "Reset link sent to the business email." : d.error, d.ok); }); });

  $("#f-code").addEventListener("submit", function (e) { e.preventDefault(); var f = this; busy(f, true);
    call("code", { code: f.code.value }).then(function (d) { busy(f, false); f.code.value = "";
      if (!d.ok) { if (d.restart) { screen("#f-login"); return msg($("#f-login"), d.error); } return msg(f, d.error); }
      csrf = d.csrf; call("status").then(openApp); }); });

  $("#logout").addEventListener("click", function () { call("logout").then(function () { csrf = ""; showLogin(); }); });

  function openApp(s) {
    if (s && s.sa_email) $("#sa-email").textContent = s.sa_email;
    $("#auth").hidden = true; $("#app").hidden = false; load();
  }
  function load() {
    call("data").then(function (d) {
      if (!d.ok) { if (!d.login) toast(d.error || "Could not load.", true); return; }
      DATA = d; $("#at").textContent = "loaded " + d.at; fillFilters(); render();
    });
  }
  $("#reload").addEventListener("click", load);

  document.querySelectorAll("[data-tab]").forEach(function (b) {
    b.addEventListener("click", function () { TAB = b.dataset.tab;
      document.querySelectorAll("[data-tab]").forEach(function (x) { x.classList.toggle("on", x === b); });
      document.querySelectorAll("[data-show]").forEach(function (sec) { sec.hidden = sec.dataset.show.split(" ").indexOf(TAB) < 0; });
    });
  });

  function fillFilters() {
    var depts = [], cd = $("#f-dept").value, cc = $("#f-cat").value;
    DATA.categories.forEach(function (c) { if (c.dept && depts.indexOf(c.dept) < 0) depts.push(c.dept); });
    $("#f-dept").innerHTML = '<option value="">All departments</option>' + depts.map(function (x) { return "<option>" + esc(x) + "</option>"; }).join("");
    $("#f-dept").value = cd; fillCats(cc);
  }
  function fillCats(keep) {
    var d = $("#f-dept").value;
    $("#f-cat").innerHTML = '<option value="">All categories</option>' + DATA.categories.filter(function (c) { return !d || c.dept === d; })
      .map(function (c) { return "<option>" + esc(c.name) + "</option>"; }).join("");
    $("#f-cat").value = keep || "";
  }
  $("#f-dept").addEventListener("change", function () { fillCats(""); render(); });
  $("#f-cat").addEventListener("change", render);
  $("#q").addEventListener("input", render);

  function render() {
    if (!DATA) return;
    var P = DATA.products, live = P.filter(function (p) { return p.show; }).length;
    $("#s-total").textContent = P.length; $("#s-live").textContent = live; $("#s-off").textContent = P.length - live;
    $("#s-sample").textContent = P.filter(function (p) { return p.sample; }).length;

    var q = $("#q").value.trim().toLowerCase(), d = $("#f-dept").value, c = $("#f-cat").value;
    var list = P.filter(function (p) {
      return (!d || p.dept === d) && (!c || p.category === c) && (!q || [p.name, p.brand, p.model, p.id].join(" ").toLowerCase().indexOf(q) >= 0);
    });
    var l = list.filter(function (p) { return p.show; }).length;
    $("#count").textContent = (c || d || "All products") + ": " + list.length + " (" + l + " live, " + (list.length - l) + " off)";
    $("#rows").innerHTML = list.length ? list.map(function (p) {
      var low = p.margin != null && p.cost != null && p.margin <= p.cost * 0.1;
      return "<tr><td><div class='pname'>" + esc(p.name) + (p.sample ? "<span class='tag'>Sample</span>" : "") + "</div>" +
        "<div class='psub'>" + esc([p.brand, p.model].filter(Boolean).join(" · ")) + "</div><div class='psub'>" + esc(p.category) + " · " + esc(p.id) + "</div></td>" +
        "<td>" + money(p.cost) + " → <b>" + money(p.price) + "</b></td>" +
        "<td class='" + (low ? "warn" : "pos") + "'>" + money(p.margin) + (low ? "<div class='psub warn'>Low margin – no promo</div>" : "") + "</td>" +
        "<td>" + money(p.install) + "</td>" +
        "<td class='fee'>" + (p.fee == null ? "—" : money(p.fee) + " <span class='psub'>(" + ((p.fee / (p.price + p.install)) * 100).toFixed(1) + "%)</span>") + "</td>" +
        "<td class='pos'>" + money(p.net) + "</td>" +
        "<td><button type='button' class='sw" + (p.show ? " on" : "") + "' data-kind='product' data-key='" + esc(p.id) + "' aria-pressed='" + p.show + "' aria-label='Show " + esc(p.name) + " on website'></button>" +
        "<div class='swlbl'>" + (p.show ? "Live" : "Off") + "</div></td></tr>";
    }).join("") : "<tr><td colspan='7'>No products match.</td></tr>";

    $("#cats").innerHTML = DATA.categories.map(function (c) {
      var n = P.filter(function (p) { return p.category === c.name; }).length;
      return "<div class='cat'><div><div class='pname'>" + esc(c.name) + "</div><div class='psub'>" + esc(c.dept) + " · " + n + " products</div></div>" +
        "<div style='text-align:center'><button type='button' class='sw" + (c.show ? " on" : "") + "' data-kind='category' data-key='" + esc(c.name) + "' aria-pressed='" + c.show + "' aria-label='Show category " + esc(c.name) + "'></button>" +
        "<div class='swlbl'>" + (c.show ? "Live" : "Off") + "</div></div></div>";
    }).join("");
  }

  document.addEventListener("click", function (e) {
    var b = e.target.closest(".sw[data-kind]"); if (!b || b.disabled) return;
    var on = b.getAttribute("aria-pressed") !== "true"; b.disabled = true;
    call("set_show", { kind: b.dataset.kind, key: b.dataset.key, show: on }).then(function (d) {
      b.disabled = false;
      if (!d.ok) { if (/Editor/.test(d.error || "")) $("#needs-edit").hidden = false; toast(d.error || "Could not save.", true); return; }
      var arr = b.dataset.kind === "product" ? DATA.products : DATA.categories, k = b.dataset.kind === "product" ? "id" : "name";
      arr.forEach(function (x) { if (x[k] === b.dataset.key) x.show = d.show; });
      render();
      toast((d.show ? "Turned On" : "Turned Off") + (d.show && !d.synced ? " · shows on the website within ~30 min" : " · saved"));
    });
  });
})();
</script>
</body>
</html>
