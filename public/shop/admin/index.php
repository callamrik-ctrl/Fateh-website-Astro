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
.form{display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start}
.form .col{flex:999 1 560px;min-width:0;display:flex;flex-direction:column;gap:16px}
.form aside{flex:1 1 320px;min-width:0;position:sticky;top:12px}
.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}
.sec-t{font-weight:600;margin-bottom:2px}
.full{grid-column:1/-1}
.heading{background:#f8fafc;border-radius:8px;padding:12px}.heading b{display:block;font-size:18px;margin-top:4px}
.drop{border:2px dashed #93c5fd;background:#eff6ff;border-radius:10px;padding:18px;text-align:center;color:#1e3a8a;cursor:pointer}
.drop.over{background:#dbeafe}
.ph{display:flex;align-items:center;gap:12px;border:1px solid var(--line);border-radius:10px;padding:8px;background:#fff;cursor:grab}
.ph img{width:56px;height:56px;border-radius:8px;object-fit:cover;background:#e2e8f0}
.ph .grip{color:#94a3b8;font-size:20px;letter-spacing:-3px;user-select:none}
.ph .x{margin-left:auto;background:#fff;border:1px solid #cbd5e1;border-radius:8px;width:40px;height:40px;color:var(--red);font-weight:700}
.seg{display:flex;gap:8px;flex-wrap:wrap}.seg button{border:1px solid #cbd5e1;background:#fff;border-radius:8px;padding:10px 16px;font-weight:600}
.seg button.on{background:var(--navy);color:#fff;border-color:var(--navy)}
.money div{display:flex;justify-content:space-between;gap:8px;padding:4px 0}
.badge{border-radius:8px;padding:10px;font-weight:600;font-size:13px}
.badge.good{background:#dcfce7;color:#14532d}.badge.low{background:#fef3c7;color:#78350f}
.ov{position:fixed;inset:0;background:rgba(15,23,42,.6);z-index:8;overflow:auto;padding:16px}
.ov .box{background:#fff;max-width:1100px;margin:0 auto;border-radius:12px;overflow:hidden}
.pv{display:flex;flex-wrap:wrap;gap:28px;padding:24px}
.pv .img{flex:1 1 360px;min-width:0}.pv .img .main{height:360px;border-radius:12px;background:#e2e8f0;display:flex;align-items:center;justify-content:center;color:var(--soft);overflow:hidden}
.pv .img .main img{width:100%;height:100%;object-fit:contain}
.pv .info{flex:1 1 360px;min-width:0;display:flex;flex-direction:column;gap:10px}
.pv h2{margin:0;font-size:28px;line-height:1.2}
.req{color:var(--red)}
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
          <div style="display:flex;gap:8px;flex-wrap:wrap"><button type="button" class="btn-line" id="reload">Refresh</button><button type="button" class="btn" data-add>+ Add product</button></div>
        </div>
        <div class="tools">
          <input class="inp search" id="q" placeholder="Search name, brand, model or ID" aria-label="Search products">
          <select class="inp" id="f-dept" aria-label="Department filter"><option value="">All departments</option></select>
          <select class="inp" id="f-cat" aria-label="Category filter"><option value="">All categories</option></select>
          <div class="count" id="count"></div>
        </div>
        <div class="tablebox">
          <table>
            <thead><tr><th>Product</th><th>Your cost → Price</th><th>Margin</th><th>Installation</th><th>Square cut</th><th>In your pocket</th><th>Live / Off</th><th></th></tr></thead>
            <tbody id="rows"><tr><td colspan="8">Loading…</td></tr></tbody>
          </table>
        </div>
      </section>

      <section data-show="form" hidden id="form-sec">
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px">
          <div><button type="button" class="link" data-back>← Back to products</button><h2 style="margin:6px 0 0;font-size:22px" id="form-title">Add product</h2></div>
          <div class="note" id="form-id"></div>
        </div>
        <form class="form" id="pf" novalidate>
          <div class="col">
            <div class="card grid2">
              <div class="full sec-t">1. Product name (page heading)</div>
              <label class="field">Category <span class="req">*</span><select name="category" required></select></label>
              <div class="field">Department<div class="inp" id="dept-show" style="background:#f8fafc">–</div></div>
              <div class="full" style="display:flex;flex-wrap:wrap;gap:8px;align-items:end" id="newcat" hidden>
                <label class="field" style="flex:1 1 180px">New category name<input class="inp" name="nc_name"></label>
                <label class="field" style="flex:1 1 160px">Department<input class="inp" name="nc_dept" list="depts" placeholder="Bathroom, Kitchen…"></label>
                <button type="button" class="btn-line" data-savecat>Add category</button>
              </div>
              <div class="full"><button type="button" class="link" data-newcat>+ Add a new category</button></div>
              <label class="field">Product type <span class="req">*</span><input name="type" placeholder="e.g. Kitchen Faucet" required></label>
              <div class="field">SKU (automatic)<div class="inp" id="sku-show" style="background:#f8fafc;font-weight:600">Given on first save · never repeats</div></div>
              <label class="field">Brand (optional)<input name="brand"></label>
              <label class="field">Model # (optional)<input name="model"></label>
              <label class="field full">Main feature (size, material – e.g. 60 in, Acrylic)<input name="feature"></label>
              <div class="full heading"><span class="note">Heading on the website (made automatically)</span><b id="heading">–</b>
                <div class="note">Brand + Model + Type. No brand? Type + Main feature.</div></div>
              <div class="full msg err" id="name-err"></div>
            </div>

            <div class="card stack" style="gap:12px">
              <div class="sec-t">2. Photos</div>
              <label class="drop" id="drop">Drag photos here or <b><u>choose files</u></b><input type="file" id="files" accept="image/jpeg,image/png,image/webp" multiple hidden></label>
              <div class="stack" style="gap:8px" id="photos"></div>
              <div class="note" style="background:#f8fafc;border-radius:8px;padding:10px">Hold the dots and drag to change the order. Top photo = main photo. Photos are resized here, then turned into WebP with an SEO file name on the website (shows after the next shop update, up to 30 min). Photos already in Google Drive still work.</div>
            </div>

            <div class="card grid2">
              <label class="field full">3. Short description<textarea class="inp" name="short" rows="3"></textarea></label>
              <label class="field full">Key features (one per line)<textarea class="inp" name="features" rows="4"></textarea></label>
            </div>

            <div class="card grid2">
              <div class="full sec-t">4. Price</div>
              <label class="field">Your cost (private)<input name="cost" type="number" step="0.01" min="0"></label>
              <label class="field">Home Depot price (private)<input name="hd" type="number" step="0.01" min="0"></label>
              <label class="field">Our price <span class="req">*</span><input name="price" type="number" step="0.01" min="0" required></label>
            </div>

            <div class="card grid2">
              <div class="full sec-t">5. Installation (labour – never discounted by promo codes)</div>
              <label class="field">Installation price <span class="req">*</span><input name="install" type="number" step="0.01" min="0" required></label>
              <div class="field">Each extra unit, same visit<div class="inp" id="extra" style="background:#f8fafc">–</div></div>
              <label class="field">Install time (hours)<input name="hours" type="number" step="0.25" min="0"></label>
            </div>

            <div class="card grid2">
              <div class="full sec-t">6. Details &amp; specs</div>
              <label class="field">Size / dimensions<input name="size"></label>
              <label class="field">Finish / colour<input name="finish"></label>
              <label class="field">Warranty<input name="warranty"></label>
              <label class="field">Returns<input name="returns"></label>
            </div>

            <div class="card grid2">
              <div class="full sec-t">Private (only you see these)</div>
              <label class="field">Supplier SKU<input name="supplier_sku"></label>
              <label class="field">Supplier product link<input name="link"></label>
              <label class="field full">Notes<textarea class="inp" name="notes" rows="2"></textarea></label>
            </div>

            <div class="card stack" style="gap:10px">
              <div class="sec-t">7. Show on website</div>
              <div class="seg" id="seg-show"><button type="button" data-v="1">Live</button><button type="button" data-v="0" class="on">Off (hidden)</button></div>
            </div>

            <div style="display:flex;gap:10px;flex-wrap:wrap">
              <button type="button" class="btn" data-preview style="padding:14px 24px;font-size:16px">Preview →</button>
            </div>
          </div>
          <aside class="card money" style="font-size:14px">
            <div style="font-weight:600;font-size:16px">Money check (only you see this)</div>
            <div><span style="color:var(--muted)">Customer pays (product + installation)</span><b id="m-total">–</b></div>
            <div><span style="color:var(--muted)">Your product cost</span><span id="m-cost">–</span></div>
            <div><span style="color:var(--muted)">Product margin</span><b id="m-margin">–</b></div>
            <div><span style="color:var(--muted)">Square cut (2.8% + 30¢)</span><span class="fee" id="m-fee">–</span></div>
            <div style="border-top:1px solid var(--line);margin-top:6px;padding-top:10px;font-size:16px"><b>In your pocket</b><b class="pos" id="m-net">–</b></div>
            <div class="badge" id="m-badge" hidden></div>
          </aside>
        </form>
        <datalist id="depts"></datalist>
      </section>

      <section class="card stack" data-show="categories" hidden>
        <div><div style="font-weight:600;font-size:16px">Categories</div><div class="note">Turning a category Off hides it and all its products on the website.</div></div>
        <div class="cats" id="cats"></div>
      </section>

      <p class="note">Turning a product <b>Off</b> hides it right away. Turning something <b>On</b> (or a category change) shows on the website within about 30 minutes, after the automatic shop update.</p>
    </div>
  </main>
</div>

<div class="ov" id="pv" hidden>
  <div class="box">
    <div style="background:#fef3c7;color:#78350f;padding:12px 16px;font-weight:600">Preview – how customers will see the product page. Nothing is saved yet.</div>
    <div class="pv">
      <div class="img"><div class="main" id="pv-img">No photo yet</div></div>
      <div class="info">
        <div style="font-size:12px;font-weight:700;color:var(--blue);letter-spacing:.04em" id="pv-cat"></div>
        <h2 id="pv-name"></h2>
        <div class="note" id="pv-sku"></div>
        <div style="font-size:30px;font-weight:700" id="pv-price"></div>
        <div style="font-size:15px">+ Professional installation <b id="pv-install"></b></div>
        <div id="pv-short" style="color:#334155;line-height:1.6"></div>
        <ul id="pv-features" style="margin:0;padding-left:20px;line-height:1.7"></ul>
        <div id="pv-specs" class="note" style="line-height:1.8"></div>
        <span style="background:var(--blue);color:#fff;text-align:center;border-radius:10px;padding:14px;font-weight:700">Buy &amp; Book Installation</span>
      </div>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:10px;justify-content:flex-end;padding:16px;border-top:1px solid var(--line)">
      <button type="button" class="btn-line" data-pv-back>← Go back &amp; edit</button>
      <button type="button" class="btn" data-save style="background:#16a34a">Save</button>
    </div>
  </div>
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
        "<div class='swlbl'>" + (p.show ? "Live" : "Off") + "</div></td>" +
        "<td><button type='button' class='btn-line' data-edit='" + esc(p.id) + "'>Edit</button></td></tr>";
    }).join("") : "<tr><td colspan='8'>No products match.</td></tr>";

    $("#cats").innerHTML = DATA.categories.map(function (c) {
      var n = P.filter(function (p) { return p.category === c.name; }).length;
      return "<div class='cat'><div><div class='pname'>" + esc(c.name) + "</div><div class='psub'>" + esc(c.dept) + " · " + n + " products</div></div>" +
        "<div style='text-align:center'><button type='button' class='sw" + (c.show ? " on" : "") + "' data-kind='category' data-key='" + esc(c.name) + "' aria-pressed='" + c.show + "' aria-label='Show category " + esc(c.name) + "'></button>" +
        "<div class='swlbl'>" + (c.show ? "Live" : "Off") + "</div></div></div>";
    }).join("");
  }

  window.ADM = { call: function (a, b) { return call(a, b); }, csrf: function () { return csrf; }, data: function () { return DATA; }, load: load, toast: toast, esc: esc, money: money,
    tab: function (t) { TAB = t; document.querySelectorAll("[data-tab]").forEach(function (x) { x.classList.toggle("on", x.dataset.tab === t); });
      document.querySelectorAll("[data-show]").forEach(function (sec) { sec.hidden = sec.dataset.show.split(" ").indexOf(t) < 0; }); window.scrollTo(0, 0); } };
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
<script>
(function () {
  var A = window.ADM, F = document.getElementById("pf"), $ = function (s) { return document.querySelector(s); };
  var cur = null, draft = "", photos = [], show = false, dragFrom = null;
  function num(v) { var n = parseFloat(v); return isNaN(n) ? null : n; }
  function pid() { return cur ? cur.id : draft; }
  function heading() {
    var b = F.brand.value.trim(), m = F.model.value.trim(), t = F.type.value.trim(), f = F.feature.value.trim();
    return b ? [b, m, t].filter(Boolean).join(" ") : (t + (f ? " – " + f : ""));
  }
  function fillCats(sel) {
    var D = A.data();
    F.category.innerHTML = '<option value="">Choose…</option>' + D.categories.map(function (c) { return "<option>" + A.esc(c.name) + "</option>"; }).join("");
    F.category.value = sel || "";
    var depts = []; D.categories.forEach(function (c) { if (c.dept && depts.indexOf(c.dept) < 0) depts.push(c.dept); });
    $("#depts").innerHTML = depts.map(function (d) { return "<option value='" + A.esc(d) + "'>"; }).join("");
  }
  function update() {
    var D = A.data(), c = D && D.categories.find(function (x) { return x.name === F.category.value; });
    $("#dept-show").textContent = c ? c.dept : "–";
    var h = heading(); $("#heading").textContent = h || "–";
    $("#name-err").textContent = (!F.brand.value.trim() && !F.feature.value.trim()) ? "Fill Brand + Model, or Main feature – one is required." : "";
    var inst = num(F.install.value), price = num(F.price.value), cost = num(F.cost.value);
    $("#extra").textContent = inst == null ? "–" : A.money(Math.round(inst * 0.85 / 5) * 5) + "  (15% less, rounded to $5)";
    var total = (price || 0) + (inst || 0), fee = total ? total * 0.028 + 0.30 : null;
    $("#m-total").textContent = total ? A.money(total) : "–";
    $("#m-cost").textContent = A.money(cost);
    var margin = price != null && cost != null ? price - cost : null, low = margin != null && margin <= cost * 0.1;
    $("#m-margin").textContent = A.money(margin); $("#m-margin").className = low ? "warn" : "pos";
    $("#m-fee").textContent = fee ? A.money(fee) + " (" + (fee / total * 100).toFixed(1) + "%)" : "–";
    $("#m-net").textContent = fee ? A.money(total - fee) : "–";
    var b = $("#m-badge"); b.hidden = margin == null;
    b.className = "badge " + (low ? "low" : "good");
    b.textContent = low ? "Low or no margin – this product will be left out of promo codes" : "Promo codes can apply (product price only)";
  }
  F.addEventListener("input", update);
  F.category.addEventListener("change", update);

  function setShow(v) { show = v; document.querySelectorAll("#seg-show button").forEach(function (b) { b.classList.toggle("on", (b.dataset.v === "1") === v); }); }
  document.querySelectorAll("#seg-show button").forEach(function (b) { b.addEventListener("click", function () { setShow(b.dataset.v === "1"); }); });

  function open(p) {
    cur = p || null; draft = p ? "" : "draft-" + Math.random().toString(36).slice(2, 10);
    F.reset(); fillCats(p ? p.category : "");
    ["type", "brand", "model", "feature", "short", "cost", "hd", "price", "install", "hours", "size", "finish", "warranty", "returns", "supplier_sku", "link", "notes"]
      .forEach(function (k) { if (p && p[k] != null) F[k].value = p[k]; });
    if (p) F.features.value = String(p.features || "").split("|").map(function (x) { return x.trim(); }).filter(Boolean).join("\n");
    if (p && !p.type) F.type.value = "";
    if (!p) F.install.value = A.data().default_install || 120;
    setShow(p ? !!p.show : false);
    photos = p ? (p.photos || []).slice() : [];
    $("#form-title").textContent = p ? "Edit product" : "Add product";
    $("#form-id").textContent = p ? "Web address: /shop/" + p.id + ".html" : "";
    $("#sku-show").textContent = p && p.sku ? p.sku : "Given on first save · never repeats";
    if (p && !p.type) $("#name-err").textContent = "";
    $("#newcat").hidden = true;
    drawPhotos(); update(); A.tab("form");
    if (p && !p.type) A.toast("Older row: fill in Product type and Main feature once.", false);
  }
  document.addEventListener("click", function (e) {
    var ed = e.target.closest("[data-edit]");
    if (ed) { var p = A.data().products.find(function (x) { return x.id === ed.dataset.edit; }); if (p) open(p); }
    if (e.target.closest("[data-add]")) open(null);
    if (e.target.closest("[data-back]")) A.tab("products");
  });

  // ---- categories ----
  $("[data-newcat]").addEventListener("click", function () { $("#newcat").hidden = false; F.nc_name.focus(); });
  $("[data-savecat]").addEventListener("click", function () {
    var n = F.nc_name.value.trim(), d = F.nc_dept.value.trim();
    A.call("add_category", { name: n, dept: d }).then(function (r) {
      if (!r.ok) return A.toast(r.error, true);
      A.data().categories.push({ name: n, dept: d, show: true }); fillCats(n); $("#newcat").hidden = true; update(); A.toast("Category added");
    });
  });

  // ---- photos ----
  function drawPhotos() {
    $("#photos").innerHTML = photos.map(function (id, i) {
      return "<div class='ph' draggable='true' data-i='" + i + "'><span class='grip' aria-hidden='true'>⋮⋮</span>" +
        "<img src='api.php?thumb=" + id + "' alt=''><div><b>" + (i === 0 ? "Main photo" : "Photo " + (i + 1)) + "</b></div>" +
        "<button type='button' class='x' data-del='" + id + "' aria-label='Delete photo'>×</button></div>";
    }).join("");
  }
  function saveOrder() { A.call("photo_order", { product: pid(), order: photos }); }
  $("#photos").addEventListener("dragstart", function (e) { var r = e.target.closest(".ph"); if (r) dragFrom = +r.dataset.i; });
  $("#photos").addEventListener("dragover", function (e) { e.preventDefault(); });
  $("#photos").addEventListener("drop", function (e) {
    e.preventDefault(); var r = e.target.closest(".ph"); if (!r || dragFrom == null) return;
    var to = +r.dataset.i, x = photos.splice(dragFrom, 1)[0]; photos.splice(to, 0, x); dragFrom = null; drawPhotos(); saveOrder();
  });
  $("#photos").addEventListener("click", function (e) {
    var d = e.target.closest("[data-del]"); if (!d) return;
    A.call("photo_delete", { product: pid(), photo: d.dataset.del }).then(function () { photos = photos.filter(function (x) { return x !== d.dataset.del; }); drawPhotos(); });
  });
  function shrink(file) {
    if (!window.createImageBitmap) return Promise.resolve(file);
    return createImageBitmap(file).then(function (bmp) {
      var k = Math.min(1, 1600 / Math.max(bmp.width, bmp.height)), c = document.createElement("canvas");
      c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k);
      var g = c.getContext("2d"); g.fillStyle = "#fff"; g.fillRect(0, 0, c.width, c.height); g.drawImage(bmp, 0, 0, c.width, c.height);
      return new Promise(function (res) { c.toBlob(function (b) { res(b || file); }, "image/jpeg", 0.9); });   // re-saving also drops the hidden photo data (location etc.)
    }).catch(function () { return file; });
  }
  function upload(list) {
    var files = Array.prototype.slice.call(list).filter(function (f) { return /^image\//.test(f.type); });
    var chain = Promise.resolve();
    files.forEach(function (f) {
      chain = chain.then(function () { return shrink(f); }).then(function (blob) {
        var fd = new FormData(); fd.append("action", "photo_upload"); fd.append("product", pid()); fd.append("photo", blob, "photo.jpg");
        return fetch("api.php", { method: "POST", body: fd, credentials: "same-origin", headers: { "X-CSRF": A.csrf() } }).then(function (r) { return r.json(); })
          .then(function (d) { if (!d.ok) return A.toast(d.error, true); photos.push(d.photo); drawPhotos(); });
      });
    });
    chain.then(function () { if (files.length) A.toast(files.length + " photo(s) added"); });
  }
  $("#files").addEventListener("change", function () { upload(this.files); this.value = ""; });
  var drop = $("#drop");
  drop.addEventListener("dragover", function (e) { if (e.dataTransfer.types.indexOf("Files") >= 0) { e.preventDefault(); drop.classList.add("over"); } });
  drop.addEventListener("dragleave", function () { drop.classList.remove("over"); });
  drop.addEventListener("drop", function (e) { e.preventDefault(); drop.classList.remove("over"); upload(e.dataTransfer.files); });

  // ---- preview + save ----
  function fields() {
    var f = {};
    ["category", "type", "brand", "model", "feature", "short", "cost", "hd", "price", "install", "hours", "size", "finish", "warranty", "returns", "supplier_sku", "link", "notes"]
      .forEach(function (k) { f[k] = F[k].value.trim(); });
    f.features = F.features.value.split("\n").map(function (x) { return x.trim(); }).filter(Boolean).join(" | ");
    f.name = heading(); f.show = show;
    return f;
  }
  function check() {
    var f = fields(), miss = [];
    if (!f.category) miss.push("Category"); if (!f.type) miss.push("Product type");
    if (!f.brand && !f.feature) miss.push("Brand + Model, or Main feature");
    if (num(f.price) == null) miss.push("Our price"); if (num(f.install) == null) miss.push("Installation price");
    if (miss.length) { A.toast("Please fill: " + miss.join(", "), true); return null; }
    return f;
  }
  $("[data-preview]").addEventListener("click", function () {
    var f = check(); if (!f) return;
    var c = A.data().categories.find(function (x) { return x.name === f.category; });
    $("#pv-cat").textContent = ((c ? c.dept + " · " : "") + f.category).toUpperCase();
    $("#pv-name").textContent = f.name;
    $("#pv-sku").textContent = cur && cur.sku ? "SKU " + cur.sku : "SKU given on save";
    $("#pv-price").textContent = A.money(num(f.price));
    $("#pv-install").textContent = A.money(num(f.install));
    $("#pv-short").textContent = f.short;
    $("#pv-features").innerHTML = f.features ? f.features.split(" | ").map(function (x) { return "<li>" + A.esc(x) + "</li>"; }).join("") : "";
    $("#pv-specs").innerHTML = [["Size", f.size || f.feature], ["Finish", f.finish], ["Warranty", f.warranty], ["Returns", f.returns]]
      .filter(function (r) { return r[1]; }).map(function (r) { return "<b>" + r[0] + ":</b> " + A.esc(r[1]); }).join("<br>");
    $("#pv-img").innerHTML = photos.length ? "<img src='api.php?thumb=" + photos[0] + "' alt=''>" : "No photo yet";
    $("[data-save]").textContent = f.show ? "Save & show on website" : "Save (stays Off)";
    $("#pv").hidden = false;
  });
  $("[data-pv-back]").addEventListener("click", function () { $("#pv").hidden = true; });
  $("[data-save]").addEventListener("click", function () {
    var f = check(); if (!f) return; var b = this; b.disabled = true;
    A.call("save_product", { id: cur ? cur.id : "", fields: f, draft: draft }).then(function (d) {
      b.disabled = false;
      if (!d.ok) { if (/Editor/.test(d.error || "")) document.getElementById("needs-edit").hidden = false; return A.toast(d.error || "Could not save.", true); }
      $("#pv").hidden = true; A.toast((d.new ? "Added · SKU " + d.sku : "Saved") + (f.show ? " · shows on the website within ~30 min" : ""));
      A.load(); A.tab("products");
    });
  });
})();
</script>
</body>
</html>
