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
table{width:100%;border-collapse:collapse;min-width:760px}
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
.st3{display:inline-flex;border:1px solid #cbd5e1;border-radius:8px;overflow:hidden}
.st3 button{border:0;background:#fff;color:var(--muted);padding:8px 9px;font-size:12px;font-weight:600;white-space:nowrap}
.st3 button.on.yes{background:var(--green);color:#fff}.st3 button.on.oos{background:var(--amber);color:#fff}.st3 button.on.no{background:#64748b;color:#fff}
.st3 button:disabled{opacity:.6;cursor:wait}
.chk{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:6px;max-height:260px;overflow:auto;border:1px solid var(--line);border-radius:8px;padding:10px}
.chk label{display:flex;gap:8px;align-items:flex-start;font-size:13px}
.pcard{border:1px solid var(--line);border-radius:10px;padding:14px;display:flex;flex-direction:column;gap:6px}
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
.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;align-items:end}
.grid2 > .sec-t,.grid2 > .full{align-self:start}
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
.var{border:1px solid var(--line);border-radius:10px;padding:12px;display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:10px;align-items:end}
.var input[type=color]{height:42px;padding:2px;width:100%}
.var .vsku{background:#f8fafc;border:1px solid var(--line);border-radius:8px;padding:10px;font-weight:600;font-size:13px}
.stk{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;border-radius:999px;padding:4px 8px;background:#f1f5f9;color:#334155;white-space:nowrap}
.stk.low{background:#fef3c7;color:#78350f}
.stk button{border:1px solid #cbd5e1;background:#fff;border-radius:6px;padding:2px 7px;font-weight:700}
.setup code{background:#fff;border:1px solid #fcd34d;border-radius:6px;padding:2px 6px;word-break:break-all}
.thumb{width:52px;height:52px;border-radius:8px;object-fit:contain;background:#f8fafc;border:1px solid var(--line);display:block;cursor:pointer}
.neg{color:var(--red);font-weight:600}
.pill{display:inline-flex;align-items:center;gap:7px;border:1px solid #cbd5e1;border-radius:999px;padding:6px 10px 6px 9px;background:#fff;font-weight:600;font-size:12px;color:#0f172a;white-space:nowrap}
.pill:hover{border-color:#94a3b8}.pill:disabled{opacity:.6;cursor:wait}
.pill .dot{width:9px;height:9px;border-radius:50%;background:#64748b;flex:none}.pill .dot.yes{background:var(--green)}.pill .dot.oos{background:#d97706}
.pill .car{color:var(--soft);font-size:10px}
.pmenu{position:absolute;z-index:20;background:#fff;border:1px solid var(--line);border-radius:10px;box-shadow:0 10px 30px rgba(15,23,42,.18);padding:6px;min-width:170px}
.pmenu button{display:flex;align-items:center;gap:8px;width:100%;border:0;background:#fff;padding:9px 10px;border-radius:8px;font-weight:600;font-size:13px;text-align:left}
.pmenu button:hover,.pmenu button.on{background:#f1f5f9}
.pmenu .dot{width:9px;height:9px;border-radius:50%;background:#64748b}.pmenu .dot.yes{background:var(--green)}.pmenu .dot.oos{background:#d97706}
.pv-nav{position:fixed;top:50%;transform:translateY(-50%);z-index:9;width:52px;height:52px;border-radius:50%;border:0;background:#fff;color:var(--navy);font-size:26px;font-weight:700;box-shadow:0 6px 20px rgba(15,23,42,.35);display:flex;align-items:center;justify-content:center}
.pv-nav:hover{background:#eff6ff}.pv-nav.prev{left:14px}.pv-nav.next{right:14px}
.pv-count{font-size:12px;color:#78350f;font-weight:600;margin-left:8px}
.pv-thumbs{display:flex;gap:8px;margin-top:10px;flex-wrap:wrap}.pv-thumbs img{width:58px;height:58px;object-fit:contain;border:1px solid var(--line);border-radius:8px;background:#fff;cursor:pointer}
.pv-thumbs img.on{border-color:var(--blue);box-shadow:0 0 0 2px var(--blue)}
.priv{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px 18px;padding:14px 16px;background:#f8fafc;border-top:1px solid var(--line);font-size:14px}
.priv .k{display:block;font-size:12px;color:var(--soft)}.priv .full{grid-column:1/-1}
.catin{display:flex;align-items:center;gap:6px;margin-top:8px;font-size:12px;color:var(--muted)}.catin input{width:90px;padding:6px 8px;border:1px solid #cbd5e1;border-radius:6px}
.catin button{border:1px solid #cbd5e1;background:#fff;border-radius:6px;padding:6px 9px;font-weight:600;font-size:12px}
@media (max-width:700px){.pv-nav{width:42px;height:42px;font-size:20px}.pv-nav.prev{left:4px}.pv-nav.next{right:4px}}
#p-head [data-sort]{cursor:pointer;user-select:none;white-space:nowrap}#p-head [data-sort]:hover{color:var(--blue)}#p-head [data-sort]::after{content:attr(data-arrow);font-size:11px}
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
        <button type="button" data-tab="orders">Orders</button>
        <button type="button" data-tab="promos">Promotions</button>
        <button type="button" data-tab="addons">Add-ons</button>
        <button type="button" data-tab="settings">Settings</button>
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
        <div class="card stat"><div class="k">Out of stock (shown)</div><div class="v" id="s-oos" style="color:var(--amber)">–</div><small id="s-wait"></small></div>
        <div class="card stat"><div class="k">Off (hidden)</div><div class="v" id="s-off" style="color:var(--soft)">–</div></div>
        <div class="card stat"><div class="k">Sample rows</div><div class="v" id="s-sample" style="color:var(--amber)">–</div><small>Example products to replace</small></div>
        <div class="card stat"><div class="k">Sales this month</div><div class="v" id="s-month">–</div><small id="s-month-sub">Before HST · paid orders</small></div>
        <div class="card stat"><div class="k">Sales all time</div><div class="v" id="s-all">–</div><small id="s-all-sub">Before HST</small></div>
      </section>

      <section class="card stack" data-show="overview" style="gap:10px" id="upcoming-sec" hidden>
        <div style="font-weight:600">Coming up</div>
        <div id="upcoming" class="stack" style="gap:8px"></div>
      </section>

      <section class="card" style="padding:0;overflow:hidden" data-show="overview products">
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;padding:16px 18px;border-bottom:1px solid var(--line)">
          <div><div style="font-weight:600;font-size:16px">Products</div><div class="note">From your Google Sheet · Labour you keep = price + installation − your cost − Square fee (2.8% + 30¢). Red = less than the installation price. Click a product to see all its numbers · <span id="at"></span></div></div>
          <div style="display:flex;gap:8px;flex-wrap:wrap"><button type="button" class="btn-line" id="reload">Refresh</button><button type="button" class="btn" data-add>+ Add product</button></div>
        </div>
        <div class="tools">
          <input class="inp search" id="q" placeholder="Search name, brand, model or ID" aria-label="Search products">
          <select class="inp" id="f-dept" aria-label="Department filter"><option value="">All departments</option></select>
          <select class="inp" id="f-cat" aria-label="Category filter"><option value="">All categories</option></select>
          <select class="inp" id="f-st" aria-label="Status filter"><option value="">All status</option><option value="yes">Live</option><option value="no">Off</option><option value="oos">Out of stock</option><option value="featured">In top slider</option><option value="sample">Samples</option></select>
          <div class="count" id="count"></div>
        </div>
        <div class="tablebox">
          <table>
            <thead id="p-head"><tr><th style="width:68px"></th><th data-sort="name">Product</th><th data-sort="price">Price</th><th data-sort="install">Installation</th><th data-sort="keep" title="Price + installation − your cost − Square fee">Labour you keep</th><th>Status</th><th></th></tr></thead>
            <tbody id="rows"><tr><td colspan="7">Loading…</td></tr></tbody>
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
            <div class="card stack" style="gap:10px;background:#eff6ff;border-color:#bfdbfe">
              <div class="sec-t" style="color:#1e3a8a">Fill from a link</div>
              <div style="display:flex;flex-wrap:wrap;gap:8px"><input class="inp" name="fetch_url" placeholder="Paste the supplier or brand product link" style="flex:1 1 280px"><button type="button" class="btn" data-fetch>Get data</button></div>
              <div class="note" id="fetch-note">Fills brand, model, description and specs from the page. Always check before saving – some websites block this.</div>
              <button type="button" class="link" data-fetch-alt style="font-size:13px;align-self:flex-start">Site blocked? Paste text or a screenshot instead</button>
              <div id="fetch-alt" hidden style="display:flex;flex-direction:column;gap:8px">
                <textarea class="inp" name="fetch_text" rows="4" placeholder="On the product page press Ctrl+A, Ctrl+C, then paste here (Ctrl+V). You can also paste a screenshot here."></textarea>
                <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center"><label class="btn-line" style="cursor:pointer">Choose screenshot<input type="file" accept="image/*" name="fetch_img" hidden></label><span class="note" id="fetch-img-name"></span><button type="button" class="btn" data-fetch-read style="margin-left:auto">Read</button></div>
              </div>
            </div>
            <div class="card grid2">
              <div class="full sec-t">1. Product name (page heading)</div>
              <label class="field"><span>Category <span class="req">*</span></span><select name="category" required></select></label>
              <div class="field">Department<div class="inp" id="dept-show" style="background:#f8fafc">–</div></div>
              <div class="full" style="display:flex;flex-wrap:wrap;gap:8px;align-items:end" id="newcat" hidden>
                <label class="field" style="flex:1 1 180px">New category name<input class="inp" name="nc_name"></label>
                <label class="field" style="flex:1 1 160px">Department<input class="inp" name="nc_dept" list="depts" placeholder="Bathroom, Kitchen…"></label>
                <button type="button" class="btn-line" data-savecat>Add category</button>
              </div>
              <div class="full"><button type="button" class="link" data-newcat>+ Add a new category</button></div>
              <label class="field"><span>Product type <span class="req">*</span></span><input name="type" placeholder="e.g. Kitchen Faucet" required></label>
              <div class="field">SKU (automatic)<div class="inp" id="sku-show" style="background:#f8fafc;font-weight:600">Given on first save · never repeats</div></div>
              <label class="field">Brand (optional)<input name="brand"></label>
              <label class="field">Model # (optional)<input name="model"></label>
              <label class="field full">Main feature (size, material – e.g. 60 in, Acrylic)<input name="feature"></label>
              <div class="full heading"><span class="note">Heading on the website (made automatically)</span><b id="heading">–</b>
                <div class="note">Known brand: Brand + Model + Type. Other brands: Type – Main feature. Our SKU is added at the end.</div></div>
              <div class="full msg err" id="name-err"></div>
            </div>

            <div class="card stack" style="gap:12px">
              <div class="sec-t">2. Photos</div>
              <label class="drop" id="drop">Drag photos here or <b><u>choose files</u></b><input type="file" id="files" accept="image/jpeg,image/png,image/webp" multiple hidden></label>
              <div class="stack" style="gap:8px" id="photos"></div>
              <div class="note" style="background:#f8fafc;border-radius:8px;padding:10px">Hold the dots and drag to change the order. Top photo = main photo. Photos are resized here, then turned into WebP with an SEO file name on the website (shows after the next shop update, up to 10 min). Photos already in Google Drive still work.</div>
            </div>

            <div class="card grid2">
              <label class="field full">3. Short description<textarea class="inp" name="short" rows="3"></textarea></label>
              <label class="field full">Key features (one per line)<textarea class="inp" name="features" rows="4"></textarea></label>
            </div>

            <div class="card grid2">
              <div class="full sec-t">4. Price</div>
              <label class="field">Your cost (private)<input name="cost" type="number" step="0.01" min="0"></label>
              <label class="field">Home Depot price (private)<input name="hd" type="number" step="0.01" min="0"></label>
              <label class="field"><span>Our price <span class="req">*</span></span><input name="price" type="number" step="0.01" min="0" required></label>
              <label class="field" data-nosale>Sale price (optional)<input name="sale" type="number" step="0.01" min="0"></label>
              <label class="field" data-nosale>Sale ends<input name="sale_ends" type="date"></label>
              <div class="note full" data-nosale>Customers see the regular price crossed out until the end date; then it goes back by itself.</div>
              <div class="note full" id="price-vnote" hidden>This product has colours: each colour's own price is used, and the first colour's price shows in lists. Sale price is not used with colours.</div>
            </div>

            <div class="card stack" style="gap:12px">
              <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px">
                <div><div class="sec-t">Colours / variants</div><div class="note">Only if it comes in more than one colour. Each has its own price, cost, model #, SKU and photo.</div></div>
                <button type="button" class="btn-line" data-addvar style="color:var(--blue);border-color:var(--blue)">+ Add colour</button>
              </div>
              <div class="stack" style="gap:10px" id="vars"></div>
            </div>

            <div class="card grid2">
              <div class="full sec-t">5. Installation (labour – never discounted by promo codes)</div>
              <label class="field"><span>Installation price <span class="req">*</span></span><input name="install" type="number" step="0.01" min="0" required></label>
              <div class="note full" id="inst-note"></div>
              <div class="field">Each extra unit, same visit<div class="inp" id="extra" style="background:#f8fafc">–</div></div>
              <label class="field">Install time (hours)<input name="hours" type="number" step="0.25" min="0"></label>
            </div>

            <div class="card grid2">
              <div class="full sec-t">6. Details &amp; specs</div>
              <label class="field">Size / dimensions<input name="size"></label>
              <label class="field">Finish / colour<input name="finish"></label>
              <label class="field">Warranty<input name="warranty"></label>
            </div>

            <div class="card grid2">
              <div class="full sec-t">Private (only you see these)</div>
              <label class="field">Supplier SKU<input name="supplier_sku"></label>
              <label class="field">Supplier product link<input name="link"></label>
              <label class="field full">Notes<textarea class="inp" name="notes" rows="2"></textarea></label>
            </div>

            <div class="card stack" style="gap:10px">
              <div class="sec-t">Stock</div>
              <div class="seg" id="seg-stock"><button type="button" data-v="0" class="on">Pick up from supplier</button><button type="button" data-v="1">We keep it in stock</button></div>
              <label class="field" id="stock-qty" hidden style="max-width:220px">Pieces on hand<input name="stock" type="number" min="0" step="1"></label>
              <div class="note" id="stock-note" hidden>Use the −1 button on the product list when one is used. At 1 left you get an email. At 0 it goes back to "pick up from supplier" – the shop never shows it as out of stock.</div>
            </div>

            <div class="card stack" style="gap:10px">
              <div class="sec-t">7. Show on website</div>
              <div class="seg" id="seg-show"><button type="button" data-v="yes">Live</button><button type="button" data-v="oos">Out of stock (shown)</button><button type="button" data-v="no" class="on">Off (hidden)</button></div>
              <div class="note">Out of stock: the page stays up, the buy buttons are off and customers can leave their email – they get one automatically when you set it back to Live.</div>
              <label class="field" style="max-width:260px">Go live on (optional – leave empty for now)<input name="golive" type="date"></label>
              <label style="display:flex;gap:8px;align-items:center;font-weight:600"><input type="checkbox" name="featured" style="width:18px;height:18px"> Show in the top slider on the shop page</label>
              <div class="note">With a date and "Live", the product appears by itself on that day.</div>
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
            <div style="border-top:1px solid var(--line);margin-top:6px;padding-top:10px;font-size:16px"><b title="Price + installation − your cost − Square fee">Labour you keep</b><b class="pos" id="m-net">–</b></div>
            <div class="note" id="m-keepnote"></div>
            <div class="badge" id="m-badge" hidden></div>
          </aside>
        </form>
        <datalist id="depts"></datalist>
      </section>

      <section class="stack" data-show="orders" hidden>
        <div class="stats">
          <div class="card stat"><div class="k">This month (before HST)</div><div class="v" id="o-month">–</div><small id="o-month-sub"></small></div>
          <div class="card stat"><div class="k">All time (before HST)</div><div class="v" id="o-all">–</div><small id="o-all-sub"></small></div>
        </div>
        <div class="card" style="padding:0;overflow:hidden">
          <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;padding:16px 18px;border-bottom:1px solid var(--line)">
            <div><div style="font-weight:600;font-size:16px">Orders</div><div class="note">From the "Orders" tab of your product sheet. A payment is confirmed when the customer comes back to the thank-you page, or with the button.</div></div>
            <button type="button" class="btn-line" data-checkpay>Check payments with Square</button>
          </div>
          <div class="tablebox"><table><thead><tr><th>Order</th><th>Customer</th><th>Items</th><th>Install time</th><th>Total paid</th><th>Square fee</th><th>In your pocket</th><th>Status</th></tr></thead>
            <tbody id="orders"><tr><td colspan="8">Loading…</td></tr></tbody></table></div>
        </div>
      </section>

      <section class="stack" data-show="promos" hidden>
        <div class="card stack" style="gap:12px">
          <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px">
            <div><div style="font-weight:600;font-size:16px">Promo codes</div><div class="note">Product price only. Left out automatically: on sale, low margin, or discount bigger than the margin.</div></div>
            <button type="button" class="btn" data-newpromo>+ New promo code</button>
          </div>
          <div class="grid2" id="promos"></div>
        </div>
        <div class="card stack" id="pp" hidden style="gap:10px">
          <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px">
            <div style="font-weight:600;font-size:16px" id="pp-title">Products</div>
            <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
              <div class="seg" id="pp-filter"><button type="button" data-f="all" class="on">All</button><button type="button" data-f="in">Included</button><button type="button" data-f="out">Left out</button></div>
              <select class="inp" id="pp-sort" style="width:auto"><option value="az">A – Z</option><option value="za">Z – A</option><option value="mhi">Margin after: high → low</option><option value="mlo">Margin after: low → high</option><option value="phi">Price: high → low</option><option value="plo">Price: low → high</option></select>
              <button type="button" class="btn-line" data-pp-close>Close</button>
            </div>
          </div>
          <div style="overflow:auto"><table class="tbl" style="width:100%;border-collapse:collapse;font-size:14px"><thead><tr><th style="text-align:left">Product</th><th>Price</th><th>Cost</th><th>Margin</th><th>Discount</th><th>Margin after</th><th style="text-align:left">Promo</th></tr></thead><tbody id="pp-body"></tbody></table></div>
        </div>
        <form class="card grid2" id="prf" hidden>
          <div class="full sec-t" id="prf-title">New promo code</div>
          <label class="field">Code (letters / numbers)<input name="code" maxlength="20" required style="text-transform:uppercase"></label>
          <label class="field">Percent off product price<input name="pct" type="number" min="1" max="90" step="1" required></label>
          <label class="field">Starts (optional)<input name="starts" type="date"></label>
          <label class="field">Expires<input name="expires" type="date"></label>
          <label class="field">Max uses (blank = no limit)<input name="max" type="number" min="1" step="1"></label>
          <label class="field" style="flex-direction:row;align-items:center;gap:8px;margin-top:22px"><input type="checkbox" name="active" checked style="width:18px;height:18px"> Active</label>
          <div class="full" hidden><div class="note" id="prf-auto">–</div></div>
          <div class="full"><div class="sec-t" style="font-size:13px">Also leave out these products</div><div class="chk" id="prf-ex"></div></div>
          <label class="field full">Notes (private)<input name="notes"></label>
          <div class="full" style="display:flex;gap:10px;flex-wrap:wrap"><button type="submit" class="btn">Save code</button><button type="button" class="btn-line" data-prf-cancel>Cancel</button></div>
        </form>
      </section>

      <section class="stack" data-show="addons" hidden>
        <div class="card stack" style="gap:12px">
          <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px">
            <div><div style="font-weight:600;font-size:16px">Add-ons</div><div class="note">Small items shown as a tick box on the products you choose. Never sold alone, not part of the installation price, no promo codes. Change a price here and every product uses it.</div></div>
            <button type="button" class="btn" data-newaddon>+ New add-on</button>
          </div>
          <div class="grid2" id="addons"></div>
        </div>
        <form class="card grid2" id="adf" hidden>
          <div class="full sec-t" id="adf-title">New add-on</div>
          <label class="field">Name (customers see this)<input name="name" maxlength="80" required placeholder="e.g. Shut-off valve"></label>
          <label class="field">Price $<input name="price" type="number" step="0.01" min="0" required></label>
          <label class="field">Your cost $ (private)<input name="cost" type="number" step="0.01" min="0"></label>
          <label class="field" style="flex-direction:row;align-items:center;gap:8px;margin-top:22px"><input type="checkbox" name="active" checked style="width:18px;height:18px"> Active</label>
          <div class="full"><div class="sec-t" style="font-size:13px">Show on these products</div><div class="chk" id="adf-on"></div></div>
          <label class="field full">Notes (private)<input name="notes"></label>
          <div class="full" style="display:flex;gap:10px;flex-wrap:wrap"><button type="submit" class="btn">Save add-on</button><button type="button" class="btn-line" data-adf-cancel>Cancel</button></div>
        </form>
      </section>

      <section class="card stack" data-show="settings" hidden style="gap:12px">
        <div style="font-weight:600;font-size:16px">Faster website updates</div>
        <div class="note" id="gh-state">Checking…</div>
                <div style="display:flex;flex-wrap:wrap;gap:8px"><input class="inp" id="gh-key" type="password" placeholder="github_pat_…" style="flex:1 1 280px" autocomplete="off"><button type="button" class="btn" data-ghsave>Save key</button><button type="button" class="btn-line" data-ghrun>Update website now</button></div>
      </section>

      <section class="card stack" data-show="settings" hidden style="gap:12px">
        <div style="font-weight:600;font-size:16px">AI for "Fill from a link"</div>
        <div class="note" id="ai-state">Checking…</div>
                <div style="display:flex;flex-wrap:wrap;gap:8px"><input class="inp" id="ai-key" type="password" placeholder="sk-ant-…" style="flex:1 1 280px" autocomplete="off"><button type="button" class="btn" data-aisave>Save key</button></div>
      </section>

      <section class="card stack" data-show="settings" hidden style="gap:12px">
        <div style="font-weight:600;font-size:16px">Earliest installation</div>
        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center"><input class="inp" id="lead-days" type="number" min="0" max="14" style="width:90px"><span class="note">business days after the order (Mon–Fri installs)</span><button type="button" class="btn" data-leadsave>Save</button></div>
      </section>

      <section class="card stack" data-show="settings" hidden style="gap:12px">
        <div style="font-weight:600;font-size:16px">Payments</div>
        <div class="note" id="sq-state">Checking…</div>
        <div style="display:flex;flex-wrap:wrap;gap:8px"><button type="button" class="btn" data-sqmode="live">Switch to Live</button><button type="button" class="btn-line" data-sqmode="test">Switch to Test</button></div>
      </section>

      <section class="card stack" data-show="settings" hidden style="gap:12px">
        <div style="font-weight:600;font-size:16px">Zoho Books invoices</div>
        <div class="note" id="zo-state">Checking…</div>
        <div class="grid2" id="zo-form">
          <label class="field">Client ID<input class="inp" id="zo-id" autocomplete="off"></label>
          <label class="field">Client Secret<input class="inp" id="zo-sec" type="password" autocomplete="off"></label>
          <label class="field full">Code<input class="inp" id="zo-code" autocomplete="off" placeholder="1000.…"></label>
          <div class="full"><button type="button" class="btn" data-zosave>Connect Zoho</button></div>
        </div>
      </section>

      <section class="card stack" data-show="settings" hidden>
        <div style="font-weight:600;font-size:16px">Labour &amp; travel rules</div>
        <form id="sf" class="form" style="gap:20px">
          <div class="col" style="gap:14px">
            <div class="grid2">
              <label class="field">Square online fee<input class="inp" value="2.8% + $0.30" disabled></label>
              <label class="field">Default installation price for new products ($)<input name="default_install" type="number" step="1" min="0"></label>
              <label class="field">Same product, extra unit – labour less by (%)<input name="extra_pct" type="number" step="1" min="0" max="100"></label>
              <label class="field">Round the result to nearest ($)<input name="round_to" type="number" step="1" min="1"></label>
              <div class="note full">Toilets and bidets have their own prices in one order. Two-piece toilets: first 2 at $119 each, then $100 each. One-piece toilets: first 2 at $149 each, then $129 each. Bidets: 1st $99, 2nd $85, then $60 each.</div>
            </div>
            <div style="border:1px solid var(--line);border-radius:10px;padding:14px;display:flex;flex-wrap:wrap;align-items:center;gap:14px">
              <button type="button" class="sw" id="mix-sw" aria-pressed="false" aria-label="Discount on different products"></button>
              <div style="flex:1 1 220px;font-weight:600">Discount on different products, same visit · <span id="mix-lbl">Off</span></div>
              <div id="mix-fields" hidden style="flex:1 1 100%;display:flex;flex-wrap:wrap;gap:12px">
                <label class="field" style="flex:0 1 200px">Discount type<select class="inp" name="mix_type"><option value="$">Fixed $</option><option value="%">Percent %</option></select></label>
                <label class="field" style="flex:0 1 200px"><span id="mix-amt-lbl">Dollars off cheaper labour</span><input class="inp" name="mix_amount" type="number" step="1" min="0"></label>
              </div>
            </div>
            <div style="border:1px solid var(--line);border-radius:10px;padding:14px" class="grid2">
              <div class="full sec-t">Travel fee (once per order)</div>
              <label class="field">Free drive time up to (minutes)<input name="free_minutes" type="number" step="1" min="0"></label>
              <label class="field">Each extra 15 minutes ($)<input name="fee_per_15" type="number" step="1" min="0"></label>
              <label class="field">No online orders beyond (minutes)<input name="max_minutes" type="number" step="1" min="5"></label>
              <label class="field">No online orders beyond (km)<input name="max_km" type="number" step="1" min="1"></label>
            </div>
            <div><button type="submit" class="btn">Save rules</button></div>
          </div>
          <aside class="note" style="background:#f8fafc;border-radius:10px;padding:14px;line-height:1.6;position:static">
            <p style="margin:0 0 6px"><b>Extra unit:</b> 2nd seat $120 → $100</p>
            <p style="margin:0"><b>Different products:</b> highest full, 2nd–3rd discounted, 4th+ full</p>
          </aside>
        </form>
      </section>

      <section class="card stack" data-show="categories" hidden>
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px">
          <div><div style="font-weight:600;font-size:16px">Departments &amp; categories</div><div class="note">Turning a category Off hides its products at once. New departments and categories appear on the shop within about 10 minutes.</div></div>
          <div style="display:flex;gap:8px;flex-wrap:wrap"><button type="button" class="btn-line" data-cat-new="dept">+ Department</button><button type="button" class="btn" data-cat-new="cat">+ Category</button></div>
        </div>
        <form class="grid2" id="cf" hidden style="border:1px solid var(--line);border-radius:10px;padding:14px">
          <div class="full sec-t" id="cf-title">New category</div>
          <label class="field" id="cf-dept-new" hidden>New department name<input name="dept_new" placeholder="e.g. Outdoor"></label>
          <label class="field" id="cf-dept-pick">Department<select name="dept_pick" class="inp"></select></label>
          <label class="field">Category name<input name="cat" placeholder="e.g. Outdoor Faucets" required></label>
          <div class="full note" id="cf-note"></div>
          <div class="full" style="display:flex;gap:10px;flex-wrap:wrap"><button type="submit" class="btn">Save</button><button type="button" class="btn-line" data-cf-cancel>Cancel</button></div>
        </form>
        <div class="cats" id="cats"></div>
      </section>

      <p class="note">Turning a product <b>Off</b> hides it right away. Turning something <b>On</b> (or a category change) shows on the website within about 10 minutes, after the automatic shop update.</p>
    </div>
  </main>
</div>

<div class="ov" id="pv" hidden>
  <div class="box">
    <div style="background:#fef3c7;color:#78350f;padding:12px 16px;font-weight:600">Preview – how customers will see the product page. Nothing is saved yet.<span class="pv-count" id="pv-count"></span></div>
    <div class="pv">
      <div class="img"><div class="main" id="pv-img">No photo yet</div><div class="pv-thumbs" id="pv-thumbs"></div></div>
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
    <div id="pv-money" class="priv"></div>
    <div style="display:flex;flex-wrap:wrap;gap:10px;justify-content:flex-end;padding:16px;border-top:1px solid var(--line)">
      <button type="button" class="btn-line" data-pv-back>← Go back &amp; edit</button>
      <button type="button" class="btn-line" data-save>Save</button>
      <button type="button" class="btn" data-golive style="background:#16a34a">Go live now</button>
    </div>
  </div>
</div>

<button type="button" class="pv-nav prev" id="pv-prev" aria-label="Previous product" hidden>‹</button>
<button type="button" class="pv-nav next" id="pv-next" aria-label="Next product" hidden>›</button>
<div class="pmenu" id="pmenu" role="menu" hidden></div>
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
      DATA = d; $("#at").textContent = "loaded " + d.at; fillFilters(); render(); loadPromos();
    });
    // Photos already on the website (Drive, links and uploads, after the shop update) – for thumbnails and previews
    fetch("/shop/photos.json?t=" + Date.now(), { credentials: "same-origin" }).then(function (r) { return r.ok ? r.json() : {}; })
      .then(function (j) { window.ADM_PHOTOS = j || {}; render(); }).catch(function () { window.ADM_PHOTOS = window.ADM_PHOTOS || {}; });
    loadOrders(); loadSettings(); loadAddons(); ghStatus(); aiStatus(); sqStatus(); zoStatus(); leadLoad();
  }
  $("#reload").addEventListener("click", load);

  document.querySelectorAll("[data-tab]").forEach(function (b) {
    b.addEventListener("click", function () { TAB = b.dataset.tab;
      document.querySelectorAll("[data-tab]").forEach(function (x) { x.classList.toggle("on", x === b); });
      document.querySelectorAll("[data-show]").forEach(function (sec) { sec.hidden = sec.dataset.show.split(" ").indexOf(TAB) < 0 || (sec.id === "upcoming-sec" && !sec.dataset.has); });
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
  $("#f-st").addEventListener("change", render);
  $("#p-head").addEventListener("click", function (e) {
    var th = e.target.closest("[data-sort]"); if (!th) return;
    var k = th.dataset.sort;
    if (SORT.k === k) SORT.dir = -SORT.dir; else { SORT.k = k; SORT.dir = k === "name" ? 1 : -1; }   // numbers: high → low first
    render();
  });
  $("#q").addEventListener("input", render);

  var SORT = { k: "", dir: 1 };
  var NOPHOTO = "/assets/shop/product-photos-coming-soon.webp?v=2";
  // Website photos of a product (uploads first, then the photos already on the website)
  function sitePhotos(p) { return ((window.ADM_PHOTOS || {})[p.id] || []); }
  function thumbOf(p) { if (p.photos && p.photos.length) return "api.php?thumb=" + p.photos[0]; var s = sitePhotos(p); return s.length ? s[0].url : NOPHOTO; }
  // Labour you keep = price + installation − your cost − Square fee (2.8% + 30¢ on the whole amount)
  function keepOf(p) { if (p.price == null || p.install == null || p.cost == null || p.cost === "") return null; var t = +p.price + +p.install; return Math.round((t - +p.cost - (t * 0.028 + 0.30)) * 100) / 100; }
  var STL = { yes: "Live", oos: "Out of stock", no: "Off" };
  function pillHtml(kind, key, st) { return "<button type='button' class='pill' data-pill='" + kind + "' data-key='" + esc(key) + "' data-st='" + st + "' aria-haspopup='menu'><i class='dot " + st + "'></i>" + STL[st] + " <span class='car'>▾</span></button>"; }
  function render() {
    if (!DATA) return;
    var P = DATA.products, live = P.filter(function (p) { return p.status === "yes"; }).length, oos = P.filter(function (p) { return p.status === "oos"; });
    $("#s-total").textContent = P.length; $("#s-live").textContent = live; $("#s-oos").textContent = oos.length; $("#s-off").textContent = P.length - live - oos.length;
    var waitN = P.reduce(function (t, p) { return t + (p.waiting || 0); }, 0);
    $("#s-wait").textContent = waitN ? waitN + " customers waiting for an email" : "";
    $("#s-sample").textContent = P.filter(function (p) { return p.sample; }).length;
    var up = [];
    P.forEach(function (p) {
      if (p.scheduled) up.push([p.golive, "<b>" + esc(p.name) + "</b> goes live on " + esc(p.golive)]);
      if (p.sale && p.sale_ends >= DATA.today) up.push([p.sale_ends, "<b>" + esc(p.name) + "</b> sale " + money(p.sale) + " ends " + esc(p.sale_ends)]);
      if (p.stock === 1) up.push(["0", "<b>" + esc(p.name) + "</b>: only 1 left in stock"]);
    });
    up.sort(function (a, b) { return a[0] < b[0] ? -1 : 1; });
    $("#upcoming").innerHTML = up.map(function (u) { return "<div class='note' style='font-size:13px'>" + u[1] + "</div>"; }).join("");
    $("#upcoming-sec").dataset.has = up.length ? "1" : "";
    if (TAB === "overview") $("#upcoming-sec").hidden = !up.length;

    var q = $("#q").value.trim().toLowerCase(), d = $("#f-dept").value, c = $("#f-cat").value, st = $("#f-st").value;
    var list = P.filter(function (p) {
      return (!d || p.dept === d) && (!c || p.category === c) && (!st || (st === "sample" ? p.sample : st === "featured" ? p.featured : p.status === st && !p.sample)) && (!q || [p.name, p.brand, p.model, p.id, p.sku].join(" ").toLowerCase().indexOf(q) >= 0);
    });
    if (SORT.k) list.sort(function (a, b) {
      var x = a[SORT.k], y = b[SORT.k];
      if (SORT.k === "name") return SORT.dir * String(x || "").localeCompare(String(y || ""));
      if (SORT.k === "keep") { x = keepOf(a); y = keepOf(b); }
      x = x == null || x === "" ? -Infinity : +x; y = y == null || y === "" ? -Infinity : +y;
      return SORT.dir * (x - y);
    });
    document.querySelectorAll("#p-head [data-sort]").forEach(function (th) { th.dataset.arrow = th.dataset.sort === SORT.k ? (SORT.dir > 0 ? " ▲" : " ▼") : ""; });
    var l = list.filter(function (p) { return p.status === "yes"; }).length;
    $("#count").textContent = (c || d || "All products") + ": " + list.length + " (" + l + " live, " + (list.length - l) + " off)";
    window.ADM_LIST = list.map(function (p) { return p.id; });
    $("#rows").innerHTML = list.length ? list.map(function (p) {
      var k = keepOf(p), kc = k == null ? "" : (k < (p.install || 0) ? "neg" : "pos");
      return "<tr><td><img class='thumb' src='" + esc(thumbOf(p)) + "' alt='' loading='lazy' data-pview='" + esc(p.id) + "'></td>" +
        "<td><div class='pname'><button type='button' class='link' data-pview='" + esc(p.id) + "' title='Preview' style='font-size:14px;text-align:left'>" + esc(p.name) + "</button>" + (p.sample ? "<span class='tag'>Sample</span>" : "") + "</div>" +
        "<div class='psub'>" + esc(p.sku || p.id) + "</div>" +
        (p.variants && p.variants.length ? "<div class='psub' style='color:var(--blue);font-weight:600'>" + p.variants.length + " colours: " + esc(p.variants.map(function (v) { return v.colour; }).join(", ")) + "</div>" : "") +
        (p.scheduled ? "<div class='psub warn'>Goes live " + esc(p.golive) + "</div>" : "") +
        (p.sale && p.sale_ends >= DATA.today ? "<div class='psub warn'>Sale " + money(p.sale) + " until " + esc(p.sale_ends) + "</div>" : "") + "</td>" +
        "<td><b>" + money(p.price) + "</b></td>" +
        "<td>" + money(p.install) + "</td>" +
        "<td class='" + kc + "'>" + (k == null ? "<span class='psub'>add your cost</span>" : money(k)) + (k != null && k < (p.install || 0) ? "<div class='psub neg'>below installation</div>" : "") + "</td>" +
        "<td>" + pillHtml("product", p.id, p.status) + (p.waiting ? "<div class='swlbl warn'>" + p.waiting + " waiting for email</div>" : "") + "</td>" +
        "<td><div style='display:flex;flex-wrap:wrap;gap:6px;align-items:center'>" +
        "<button type='button' class='btn-line' data-edit='" + esc(p.id) + "'>Edit</button>" +
        (/^https?:\/\//.test(p.link || "") ? "<a class='btn-line' href='" + esc(p.link) + "' target='_blank' rel='noopener noreferrer' style='text-align:center;text-decoration:none;color:#0f172a'>Supplier ↗</a>" : "") + "</div></td></tr>";
    }).join("") : "<tr><td colspan='7'>No products match.</td></tr>";

    $("#cats").innerHTML = DATA.categories.map(function (c) {
      var n = P.filter(function (p) { return p.category === c.name; }).length;
      return "<div class='cat'><div><div class='pname'>" + esc(c.name) + "</div><div class='psub'>" + esc(c.dept) + " · " + n + " products</div>" +
        "<label class='catin'>Base installation $<input type='number' min='0' step='1' data-catinst='" + esc(c.name) + "' value='" + (c.install == null ? "" : c.install) + "' placeholder='" + esc(DATA.default_install) + "'><button type='button' data-catinst-save='" + esc(c.name) + "'>Save</button></label></div>" +
        "<div>" + pillHtml("category", c.name, c.show ? "yes" : "no") + "</div></div>";
    }).join("");
  }

  // ---- Orders ----
  function loadOrders() {
    call("orders").then(function (d) {
      if (!d.ok) { $("#orders").innerHTML = "<tr><td colspan='8'>" + esc(d.error || "Could not load") + "</td></tr>"; return; }
      var S = d.sum;
      $("#s-month").textContent = money(S.month.sales); $("#s-month-sub").textContent = S.month.count + " paid orders · in pocket " + money(S.month.pocket);
      $("#s-all").textContent = money(S.all.sales); $("#s-all-sub").textContent = S.all.count + " paid · Square fees " + money(S.all.fees);
      $("#o-month").textContent = money(S.month.sales); $("#o-month-sub").textContent = S.month.count + " orders · Square fees " + money(S.month.fees) + " · in pocket " + money(S.month.pocket);
      $("#o-all").textContent = money(S.all.sales); $("#o-all-sub").textContent = S.all.count + " orders · Square fees " + money(S.all.fees) + " · in pocket " + money(S.all.pocket);
      $("#orders").innerHTML = d.orders.length ? d.orders.map(function (o) {
        var paid = o.status === "Paid";
        return "<tr><td><b>" + esc(o.id) + "</b><div class='psub'>" + esc(o.created) + "</div></td><td>" + esc(o.name) + "<div class='psub'>" + esc(o.phone) + "</div><div class='psub'>" + esc(o.address) + "</div></td>" +
          "<td style='white-space:pre-line;font-size:13px'>" + esc(o.items) + (o.stock && o.stock !== "No stock items" ? "<div class='psub'>Stock: " + esc(o.stock) + "</div>" : "") + "</td><td>" + esc(o.when) + "</td>" +
          "<td>" + money(o.total) + "<div class='psub'>HST " + money(o.hst) + "</div></td><td class='fee'>" + money(o.fee) + "</td><td class='pos'>" + money(o.pocket) + "</td>" +
          "<td><span class='stk" + (paid ? "" : " low") + "'>" + esc(o.status) + "</span></td></tr>";
      }).join("") : "<tr><td colspan='8'>No orders yet.</td></tr>";
    });
  }
  document.querySelector("[data-checkpay]").addEventListener("click", function () {
    var b = this; b.disabled = true; b.textContent = "Checking…";
    call("check_payments").then(function (d) { b.disabled = false; b.textContent = "Check payments with Square";
      if (!d.ok) return toast(d.error, true); toast(d.checked + " checked · " + d.paid + " newly paid"); loadOrders(); });
  });
  // ---- Labour settings ----
  var SF = document.getElementById("sf"), mixOn = false;
  function setMix(on) { mixOn = on; var b = $("#mix-sw"); b.classList.toggle("on", on); b.setAttribute("aria-pressed", on); $("#mix-lbl").textContent = on ? "On" : "Off"; $("#mix-fields").hidden = !on; }
  $("#mix-sw").addEventListener("click", function () { setMix(!mixOn); });
  SF.mix_type.addEventListener("change", function () { $("#mix-amt-lbl").textContent = SF.mix_type.value === "%" ? "Percent off cheaper labour" : "Dollars off cheaper labour"; });
  function loadSettings() {
    call("settings").then(function (d) { if (!d.ok) return; var s = d.settings; window.ADM_SET = s;
      ["default_install", "extra_pct", "round_to", "mix_amount", "free_minutes", "fee_per_15", "max_minutes", "max_km"].forEach(function (k) { SF[k].value = s[k]; });
      SF.mix_type.value = s.mix_type; SF.mix_type.dispatchEvent(new Event("change")); setMix(!!s.mix_on); });
  }
  SF.addEventListener("submit", function (e) { e.preventDefault();
    var v = { default_install: SF.default_install.value, extra_pct: SF.extra_pct.value, round_to: SF.round_to.value, mix_on: mixOn, mix_type: SF.mix_type.value, mix_amount: SF.mix_amount.value,
      free_minutes: SF.free_minutes.value, fee_per_15: SF.fee_per_15.value, max_minutes: SF.max_minutes.value, max_km: SF.max_km.value };
    call("settings_save", { settings: v }).then(function (d) { if (!d.ok) return toast(d.error, true); toast("Labour rules saved"); loadSettings(); }); });

  // ---- Departments & categories ----
  var CF = document.getElementById("cf");
  document.querySelectorAll("[data-cat-new]").forEach(function (b) { b.addEventListener("click", function () {
    var dept = b.dataset.catNew === "dept"; CF.reset(); CF.hidden = false;
    $("#cf-title").textContent = dept ? "New department" : "New category";
    $("#cf-dept-new").hidden = !dept; $("#cf-dept-pick").hidden = dept;
    $("#cf-note").textContent = dept ? "A department shows on the shop once it has at least one category, so add its first category here too." : "";
    var depts = []; (DATA ? DATA.categories : []).forEach(function (c) { if (c.dept && depts.indexOf(c.dept) < 0) depts.push(c.dept); });
    CF.dept_pick.innerHTML = depts.map(function (x) { return "<option>" + esc(x) + "</option>"; }).join("");
    CF.dataset.mode = b.dataset.catNew; (dept ? CF.dept_new : CF.cat).focus();
  }); });
  document.querySelector("[data-cf-cancel]").addEventListener("click", function () { CF.hidden = true; });
  CF.addEventListener("submit", function (e) {
    e.preventDefault();
    var dept = CF.dataset.mode === "dept" ? CF.dept_new.value.trim() : CF.dept_pick.value, name = CF.cat.value.trim();
    if (!dept || !name) return toast("Type the department and the category name.", true);
    call("add_category", { name: name, dept: dept }).then(function (d) {
      if (!d.ok) { if (/Editor|permission/i.test(d.error || "")) $("#needs-edit").hidden = false; return toast(d.error, true); }
      DATA.categories.push({ name: name, dept: dept, show: true }); CF.hidden = true; render(); fillFilters();
      toast("Saved · shows on the shop within about 10 minutes");
    });
  });

  // ---- Promo codes ----
  var PRF = document.getElementById("prf"), PROMOS = [], prfEdit = null;
  function lowMargin(p) { return p.margin != null && p.cost != null && p.margin <= p.cost * 0.1; }
  function productChecks(box, name, checked) {
    box.innerHTML = (DATA ? DATA.products : []).map(function (p) {
      return "<label><input type='checkbox' name='" + name + "' value='" + esc(p.id) + "'" + (checked.indexOf(p.id) >= 0 ? " checked" : "") + "> <span>" + esc(p.name) + (p.status === "yes" ? "" : " <span class='psub'>(" + (p.status === "oos" ? "out of stock" : "off") + ")</span>") + "</span></label>";
    }).join("") || "<span class='note'>No products yet.</span>";
  }
  function loadPromos() {
    call("promos").then(function (d) {
      if (!d.ok) { $("#promos").innerHTML = "<div class='note'>" + esc(d.error) + "</div>"; return; }
      PROMOS = d.promos; var today = DATA ? DATA.today : "";
      $("#promos").innerHTML = PROMOS.length ? PROMOS.map(function (p, i) {
        var state = !p.active ? "Off" : (p.expires && p.expires < today ? "Expired" : (p.starts && p.starts > today ? "Starts " + p.starts : "Active"));
        return "<div class='pcard'><div style='display:flex;justify-content:space-between;gap:8px'><b style='font-size:18px'>" + esc(p.code) + "</b><span class='stk" + (state === "Active" ? "" : " low") + "'>" + esc(state) + "</span></div>" +
          "<div class='note'>" + p.pct + "% off product price · " + (p.expires ? "expires " + esc(p.expires) : "no end date") + "</div>" +
          "<div class='note'>Used " + p.used + (p.max ? " of " + p.max : "") + " times" + (p.exclude.length ? " · " + p.exclude.length + " products left out by hand" : "") + "</div>" +
          "<div style='display:flex;gap:8px;flex-wrap:wrap'><button type='button' class='btn-line' data-editpromo='" + i + "'>Edit</button><button type='button' class='btn-line' data-ppromo='" + i + "'>Products · " + promoRows(p.pct, p.exclude).filter(function (r) { return r.ok; }).length + " in / " + promoRows(p.pct, p.exclude).filter(function (r) { return !r.ok; }).length + " out</button></div></div>";
      }).join("") : "<div class='note'>No promo codes yet.</div>";
    });
  }
  function openPromo(p) {
    prfEdit = p; PRF.reset(); PRF.hidden = false; $("#prf-title").textContent = p ? "Edit " + p.code : "New promo code";
    PRF.code.readOnly = !!p;
    if (p) { PRF.code.value = p.code; PRF.pct.value = p.pct; PRF.starts.value = p.starts; PRF.expires.value = p.expires; PRF.max.value = p.max || ""; PRF.active.checked = p.active; PRF.notes.value = p.notes; }
    $("#prf-auto").textContent = "See the product list below – it updates as you change the %.";
    productChecks($("#prf-ex"), "ex", p ? p.exclude : []);
    showPP((p ? p.code : "New code") + " · " + (p ? p.pct : 0) + "% off", p ? p.pct : 0, p ? p.exclude : []);
    PRF.scrollIntoView({ behavior: "smooth", block: "start" });
  }
  document.querySelector("[data-newpromo]").addEventListener("click", function () { openPromo(null); });
  document.querySelector("[data-prf-cancel]").addEventListener("click", function () { PRF.hidden = true; $("#pp").hidden = true; });
  $("#promos").addEventListener("click", function (e) {
    var b = e.target.closest("[data-editpromo]"); if (b) openPromo(PROMOS[+b.dataset.editpromo]);
    var q = e.target.closest("[data-ppromo]"); if (q) { var pr = PROMOS[+q.dataset.ppromo]; showPP(pr.code + " · " + pr.pct + "% off", pr.pct, pr.exclude); }
  });
  // ---- Which products a promo code applies to (same rules as the cart) ----
  var PP = { pct: 0, ex: [], f: "all" }; function pnum(v) { var n = parseFloat(v); return isNaN(n) ? null : n; }
  function promoRows(pct, ex) {
    var today = DATA ? DATA.today : "";
    return (DATA ? DATA.products : []).filter(function (x) { return !x.sample; }).map(function (x) {
      var price = pnum(x.price), cost = pnum(x.cost), m = price != null && cost != null ? price - cost : null, d = price != null ? Math.round(price * pct) / 100 : null, why = "";
      if ((ex || []).indexOf(x.id) >= 0) why = "Left out by you";
      else if (x.sale && x.sale_ends >= today) why = "On sale";
      else if (m != null && m <= cost * 0.1) why = "Low margin";
      else if (m != null && d > m) why = "Discount bigger than margin";
      return { name: x.name, off: x.status !== "yes", price: price, cost: cost, m: m, d: why ? 0 : d, after: m == null ? null : (why ? m : m - d), ok: !why, why: why };
    });
  }
  function drawPP() {
    var rows = promoRows(PP.pct, PP.ex).filter(function (r) { return PP.f === "all" || (PP.f === "in" ? r.ok : !r.ok); });
    var k = $("#pp-sort").value, n = function (v) { return v == null ? -1e9 : v; };
    rows.sort(function (a, b) { return k === "az" ? a.name.localeCompare(b.name) : k === "za" ? b.name.localeCompare(a.name) : k === "mhi" ? n(b.after) - n(a.after) : k === "mlo" ? n(a.after) - n(b.after) : k === "phi" ? n(b.price) - n(a.price) : n(a.price) - n(b.price); });
    var m = function (v) { return v == null ? "–" : money(v); };
    $("#pp-body").innerHTML = rows.map(function (r) {
      return "<tr style='border-top:1px solid var(--line)'><td style='padding:8px 6px'>" + esc(r.name) + (r.off ? " <span class='psub'>(off)</span>" : "") + "</td><td style='text-align:right'>" + m(r.price) + "</td><td style='text-align:right'>" + m(r.cost) + "</td><td style='text-align:right'>" + m(r.m) +
        "</td><td style='text-align:right'>" + (r.ok ? "−" + m(r.d) : "–") + "</td><td style='text-align:right;font-weight:600' class='" + (r.after != null && r.after < 0 ? "warn" : "pos") + "'>" + m(r.after) + "</td><td>" + (r.ok ? "<span class='pos'>✓ Included</span>" : "<span class='warn'>✗ " + esc(r.why) + "</span>") + "</td></tr>";
    }).join("") || "<tr><td colspan='7' class='note' style='padding:10px'>No products here.</td></tr>";
  }
  function showPP(title, pct, ex) { PP.pct = pnum(pct) || 0; PP.ex = ex || []; $("#pp-title").textContent = title; $("#pp").hidden = false; drawPP(); }
  $("#pp-sort").addEventListener("change", drawPP);
  $("#pp-filter").addEventListener("click", function (e) { var b = e.target.closest("[data-f]"); if (!b) return; PP.f = b.dataset.f; this.querySelectorAll("button").forEach(function (x) { x.classList.toggle("on", x === b); }); drawPP(); });
  document.querySelector("[data-pp-close]").addEventListener("click", function () { $("#pp").hidden = true; });
  // While editing a code: the list follows the % and the "leave out" ticks
  PRF.addEventListener("input", function () { if (!PRF.hidden) showPP((PRF.code.value || "New code").toUpperCase() + " · " + (PRF.pct.value || 0) + "% off", PRF.pct.value, Array.prototype.map.call(PRF.querySelectorAll("input[name=ex]:checked"), function (x) { return x.value; })); });
  PRF.addEventListener("submit", function (e) {
    e.preventDefault();
    var v = { code: PRF.code.value.trim().toUpperCase(), pct: PRF.pct.value, starts: PRF.starts.value, expires: PRF.expires.value, max: PRF.max.value, active: PRF.active.checked,
      notes: PRF.notes.value, is_new: !prfEdit, exclude: Array.prototype.map.call(PRF.querySelectorAll("input[name=ex]:checked"), function (x) { return x.value; }) };
    call("promo_save", { promo: v }).then(function (d) { if (!d.ok) return toast(d.error, true); toast("Promo code saved"); PRF.hidden = true; $("#pp").hidden = true; loadPromos(); });
  });
  // ---- Add-ons ----
  var ADF = document.getElementById("adf"), ADDONS = [], adfEdit = null;
  function loadAddons() {
    call("addons").then(function (d) {
      if (!d.ok) { $("#addons").innerHTML = "<div class='note'>" + esc(d.error) + "</div>"; return; }
      ADDONS = d.addons;
      var names = {}; (DATA ? DATA.products : []).forEach(function (p) { names[p.id] = p.name; });
      $("#addons").innerHTML = ADDONS.length ? ADDONS.map(function (a, i) {
        return "<div class='pcard'><div style='display:flex;justify-content:space-between;gap:8px'><b>" + esc(a.name) + "</b><span class='stk" + (a.active ? "" : " low") + "'>" + (a.active ? "Active" : "Off") + "</span></div>" +
          "<div class='note'>Price " + money(a.price) + (a.cost != null ? " · your cost " + money(a.cost) : "") + "</div>" +
          "<div class='note'>On: " + (a.on.length ? esc(a.on.map(function (id) { return names[id] || id; }).join(", ")) : "no products yet") + "</div>" +
          "<div><button type='button' class='btn-line' data-editaddon='" + i + "'>Edit</button></div></div>";
      }).join("") : "<div class='note'>No add-ons yet.</div>";
    });
  }
  function openAddon(a) {
    adfEdit = a; ADF.reset(); ADF.hidden = false; $("#adf-title").textContent = a ? "Edit " + a.name : "New add-on";
    if (a) { ADF.name.value = a.name; ADF.price.value = a.price; ADF.cost.value = a.cost == null ? "" : a.cost; ADF.active.checked = a.active; ADF.notes.value = a.notes; }
    productChecks($("#adf-on"), "on", a ? a.on : []);
    ADF.scrollIntoView({ behavior: "smooth", block: "start" });
  }
  document.querySelector("[data-newaddon]").addEventListener("click", function () { openAddon(null); });
  document.querySelector("[data-adf-cancel]").addEventListener("click", function () { ADF.hidden = true; });
  $("#addons").addEventListener("click", function (e) { var b = e.target.closest("[data-editaddon]"); if (b) openAddon(ADDONS[+b.dataset.editaddon]); });
  ADF.addEventListener("submit", function (e) {
    e.preventDefault();
    var v = { id: adfEdit ? adfEdit.id : "", name: ADF.name.value, price: ADF.price.value, cost: ADF.cost.value, active: ADF.active.checked, notes: ADF.notes.value,
      on: Array.prototype.map.call(ADF.querySelectorAll("input[name=on]:checked"), function (x) { return x.value; }) };
    call("addon_save", { addon: v }).then(function (d) { if (!d.ok) return toast(d.error, true); toast("Add-on saved · shows on the products within 5 minutes"); ADF.hidden = true; loadAddons(); });
  });

  function aiStatus() { call("ai_status").then(function (d) { $("#ai-state").innerHTML = d.connected ? "<b class='pos'>Connected</b> – Get data rewrites the wording." : "<b class='warn'>Not connected</b> – Get data fills the facts only."; }); }
  document.querySelector("[data-aisave]").addEventListener("click", function () {
    var v = $("#ai-key").value.trim(); if (!v) return;
    call("ai_save", { key: v }).then(function (d) { if (!d.ok) return toast(d.error, true); $("#ai-key").value = ""; toast("Claude key saved"); aiStatus(); });
  });
  function leadLoad() { call("lead_get").then(function (d) { if (d.ok) $("#lead-days").value = d.days; }); }
  document.querySelector("[data-leadsave]").addEventListener("click", function () {
    call("lead_save", { days: $("#lead-days").value }).then(function (d) { if (!d.ok) return toast(d.error, true); $("#lead-days").value = d.days; toast("Saved – customers can book from " + d.days + " day(s) after ordering"); }); });
  function sqStatus() { call("square_status").then(function (d) { if (!d.ok) return;
    $("#sq-state").innerHTML = !d.found ? "<b class='warn'>Square not set up</b>" : d.mode === "live" ? "<b class='pos'>Live</b> – real card payments." : "<b class='warn'>Test</b> – no real money." + (d.live_ready ? "" : " Real key missing.");
    document.querySelector("[data-sqmode=live]").hidden = d.mode === "live"; document.querySelector("[data-sqmode=test]").hidden = d.mode !== "live"; }); }
  document.querySelectorAll("[data-sqmode]").forEach(function (b) { b.addEventListener("click", function () {
    var live = b.dataset.sqmode === "live";
    if (!confirm(live ? "Switch to LIVE? Customers will pay with real cards." : "Switch back to TEST? Real payments stop.")) return;
    call("square_mode", { mode: b.dataset.sqmode }).then(function (d) { if (!d.ok) return toast(d.error, true); toast(live ? "Payments are LIVE" : "Payments in test mode"); sqStatus(); }); }); });
  function zoStatus() { call("zoho_status").then(function (d) { if (!d.ok) return;
    $("#zo-state").innerHTML = d.connected ? "<b class='pos'>Connected</b> – " + esc(d.org) + (d.tax ? " · " + esc(d.tax) : " · <span class='warn'>13% tax not found</span>") : "<b class='warn'>Not connected</b>";
    $("#zo-form").hidden = !!d.connected; }); }
  document.querySelector("[data-zosave]").addEventListener("click", function () {
    var b = this; b.disabled = true; b.textContent = "Connecting…";
    call("zoho_save", { client_id: $("#zo-id").value.trim(), client_secret: $("#zo-sec").value.trim(), code: $("#zo-code").value.trim() }).then(function (d) {
      b.disabled = false; b.textContent = "Connect Zoho"; if (!d.ok) return toast(d.error, true);
      $("#zo-id").value = $("#zo-sec").value = $("#zo-code").value = ""; toast("Zoho connected"); zoStatus(); }); });
  function ghStatus() { call("gh_status").then(function (d) { $("#gh-state").innerHTML = d.connected ? "<b class='pos'>Connected</b> – saves update the website in about 3–4 minutes." : "<b class='warn'>Not connected</b> – updates wait for GitHub's timer."; }); }
  document.querySelector("[data-ghsave]").addEventListener("click", function () {
    var v = $("#gh-key").value.trim(); if (!v) return;
    call("gh_save", { token: v }).then(function (d) { if (!d.ok) return toast(d.error, true); $("#gh-key").value = ""; toast("Key saved · website update started"); ghStatus(); });
  });
  document.querySelector("[data-ghrun]").addEventListener("click", function () {
    call("update_site").then(function (d) { toast(d.ok ? "Website update started · about 3–4 minutes" : d.error, !d.ok); });
  });

  window.ADM = { keepOf: function (p) { return keepOf(p); }, sitePhotos: function (p) { return sitePhotos(p); }, thumbOf: function (p) { return thumbOf(p); }, list: function () { return window.ADM_LIST || []; }, render: function () { render(); },
    call: function (a, b) { return call(a, b); }, csrf: function () { return csrf; }, data: function () { return DATA; }, load: load, toast: toast, esc: esc, money: money,
    tab: function (t) { TAB = t; document.querySelectorAll("[data-tab]").forEach(function (x) { x.classList.toggle("on", x.dataset.tab === t); });
      document.querySelectorAll("[data-show]").forEach(function (sec) { sec.hidden = sec.dataset.show.split(" ").indexOf(t) < 0 || (sec.id === "upcoming-sec" && !sec.dataset.has); }); window.scrollTo(0, 0); } };
  document.addEventListener("click", function (e) {
    var mn = e.target.closest("[data-minus]");
    if (mn) { mn.disabled = true; call("stock_minus", { id: mn.dataset.minus }).then(function (d) { mn.disabled = false;
      if (!d.ok) return toast(d.error, true);
      DATA.products.forEach(function (p) { if (p.id === mn.dataset.minus) p.stock = d.stock; });
      render(); toast(d.stock == null ? "Last one used – now from supplier" : d.stock + " left" + (d.stock === 1 ? " · email sent" : "")); }); return; }
  });
  // Status pill: click → small menu (Live / Out of stock / Off). Same pill for products and categories.
  var PM = $("#pmenu"), pmBtn = null;
  function pmClose() { PM.hidden = true; pmBtn = null; }
  document.addEventListener("click", function (e) {
    var b = e.target.closest("[data-pill]");
    if (b) {
      e.preventDefault();
      if (pmBtn === b) return pmClose();
      pmBtn = b; var opts = b.dataset.pill === "product" ? ["yes", "oos", "no"] : ["yes", "no"];
      PM.innerHTML = opts.map(function (o) { return "<button type='button' role='menuitem' data-pick='" + o + "' class='" + (o === b.dataset.st ? "on" : "") + "'><i class='dot " + o + "'></i>" + STL[o] + "</button>"; }).join("");
      var r = b.getBoundingClientRect(); PM.hidden = false;
      PM.style.top = (window.scrollY + r.bottom + 6) + "px"; PM.style.left = Math.max(8, Math.min(window.scrollX + r.left, window.scrollX + document.documentElement.clientWidth - PM.offsetWidth - 8)) + "px";
      return;
    }
    var pk = e.target.closest("[data-pick]");
    if (pk && pmBtn) {
      var btn = pmBtn, st = pk.dataset.pick, kind = btn.dataset.pill, key = btn.dataset.key; pmClose();
      if (st === btn.dataset.st) return;
      btn.disabled = true;
      call("set_show", kind === "product" ? { kind: "product", key: key, state: st } : { kind: "category", key: key, show: st === "yes" }).then(function (d) {
        btn.disabled = false;
        if (!d.ok) { if (/Editor/.test(d.error || "")) $("#needs-edit").hidden = false; toast(d.error || "Could not save.", true); return; }
        if (kind === "product") {
          DATA.products.forEach(function (x) { if (x.id === key) { x.status = d.state; x.show = d.show; if (d.told) x.waiting = 0; } });
          toast({ yes: "Live", oos: "Out of stock – shown, can't be bought", no: "Off – hidden" }[d.state] + (d.told ? " · " + d.told + " waiting customers emailed" : "") + (d.state === "yes" && !d.synced ? " · on the website within ~10 min" : ""));
        } else {
          DATA.categories.forEach(function (x) { if (x.name === key) x.show = d.show; });
          toast((d.show ? "Category Live" : "Category Off") + (d.show && !d.synced ? " · shows on the website within ~10 min" : " · saved"));
        }
        render(); document.dispatchEvent(new CustomEvent("adm:status", { detail: { key: key, kind: kind } }));
      });
      return;
    }
    if (!PM.hidden && !e.target.closest("#pmenu")) pmClose();
  });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape" && !PM.hidden) pmClose(); });
  window.addEventListener("resize", pmClose);
  // Category base installation price
  document.addEventListener("click", function (e) {
    var b = e.target.closest("[data-catinst-save]"); if (!b) return;
    var name = b.dataset.catinstSave, inp = document.querySelector("[data-catinst='" + name.replace(/'/g, "\\'") + "']");
    b.disabled = true;
    call("cat_install", { name: name, install: inp ? inp.value : "" }).then(function (d) {
      b.disabled = false; if (!d.ok) return toast(d.error, true);
      DATA.categories.forEach(function (c) { if (c.name === name) c.install = d.install; });
      toast(d.install == null ? name + ": uses the default installation price" : name + ": new products start at " + money(d.install));
    });
  });
})();
</script>
<script>
(function () {
  var A = window.ADM, F = document.getElementById("pf"), $ = function (s) { return document.querySelector(s); };
  var cur = null, draft = "", photos = [], show = false, dragFrom = null, vars = [], stockOn = false, fromList = false, dirty = false, instTouched = false;
  function catBase(name) { var D = A.data(), c = D && D.categories.find(function (x) { return x.name === name; }); return c && c.install != null ? c.install : null; }
  function defInstall() { var D = A.data(); return D && D.default_install != null ? D.default_install : 120; }
  function num(v) { var n = parseFloat(v); return isNaN(n) ? null : n; }
  function pid() { return cur ? cur.id : draft; }
  // Known manufacturers keep their name in the heading. Store / seller / unknown brands never show:
  // the heading is then Type – Main feature. Our SKU is added at the end, e.g. "(FPE-KIT-24806)".
  var KNOWN = ["delta","moen","pfister","price pfister","american standard","kohler","grohe","hansgrohe","toto","brizo","rohl","riobel","danze","gerber","glacier bay","peerless","vigo","kraus","blanco","franke","elkay","insinkerator","waste king","moen","fluidmaster","korky","sharkbite","zurn","sloan","watts","uponor","rheem","a.o. smith","bradford white","giant","navien","rinnai","culligan","leviton","lutron","eaton","schneider","legrand","philips","lithonia","halo","commercial electric","ecobee","google nest","ring","brondell","bio bidet","swash","tushy","ove","woodbridge","mirabelle","bemis","church","swiss madison","duravit","geberit","jacuzzi","maax","mirolin","aquabrass","kingston brass","bosch","whirlpool","ge"];
  function knownBrand(b) { return KNOWN.indexOf(String(b || "").trim().toLowerCase()) >= 0; }
  function tcase(x) { return String(x || "").replace(/\b([a-z])/g, function (m) { return m.toUpperCase(); }); }
  function heading() {
    var b = F.brand.value.trim(), m = F.model.value.trim(), t = F.type.value.trim(), f = F.feature.value.trim(), sku = cur && cur.sku ? " (" + cur.sku + ")" : "";
    return (b && knownBrand(b) ? [b, m, t].filter(Boolean).join(" ") : (t + (f ? " – " + tcase(f) : ""))) + sku;
  }
  function fillCats(sel) {
    var D = A.data();
    F.category.innerHTML = '<option value="">Choose…</option>' + D.categories.map(function (c) { return "<option>" + A.esc(c.name) + "</option>"; }).join("");
    F.category.value = sel || "";
    var depts = []; D.categories.forEach(function (c) { if (c.dept && depts.indexOf(c.dept) < 0) depts.push(c.dept); });
    $("#depts").innerHTML = depts.map(function (d) { return "<option value='" + A.esc(d) + "'>"; }).join("");
  }
  // Same check as shop_labour_kind() in shop/api/_shop.php: which labour steps fit, and is the price the one they need?
  function labourRule(inst) {
    var R = (window.ADM_SET || {}).labour_steps, n = heading(), k = "", m = null; if (!R) return null;
    if (/bidet/i.test(F.category.value) || /bidet/i.test(n)) k = "bidet";
    else {
      if (!/toilet/i.test(F.category.value) || !/toilet/i.test(n) || /\btoilet seat\b/i.test(n)) return null;
      [n, [F.short.value, F.features.value, F.size.value].join(" ")].forEach(function (t) { m = m || t.match(/\b(one|two|1|2)[\s‑–-]*(?:piece|pc)\b/i); });
      if (m) k = /two|2/i.test(m[1]) ? "two" : "one"; else ["two", "one"].forEach(function (x) { if (inst === R[x][0]) k = x; });
    }
    return k ? { name: { two: "Two-piece toilets", one: "One-piece toilets", bidet: "Bidets" }[k], first: R[k][0], on: inst === R[k][0],
      text: "1st " + A.money(R[k][0]) + ", 2nd " + A.money(R[k][1]) + ", then " + A.money(R[k][2]) + " each" } : null;
  }
  function update() {
    document.querySelectorAll("[data-nosale]").forEach(function (el) { el.hidden = vars.length > 0; });
    $("#price-vnote").hidden = !vars.length;
    if (vars.length) { F.price.value = vars[0].price || ""; if (vars[0].cost !== "" && vars[0].cost != null) F.cost.value = vars[0].cost; }
    var D = A.data(), c = D && D.categories.find(function (x) { return x.name === F.category.value; });
    $("#dept-show").textContent = c ? c.dept : "–";
    var h = heading(); $("#heading").textContent = h || "–";
    $("#name-err").textContent = (!F.brand.value.trim() && !F.feature.value.trim()) ? "Fill Brand + Model, or Main feature – one is required." : "";
    var inst = num(F.install.value), price = num(F.price.value), cost = num(F.cost.value);
    var ST = window.ADM_SET || { extra_pct: 15, round_to: 5 };
    $("#extra").textContent = inst == null ? "–" : A.money(Math.round(inst * (1 - ST.extra_pct / 100) / ST.round_to) * ST.round_to) + "  (" + ST.extra_pct + "% less, rounded to $" + ST.round_to + ")";
    var LR = labourRule(inst);
    if (LR && LR.on) $("#extra").textContent = LR.text;
    var total = (price || 0) + (inst || 0), fee = total ? total * 0.028 + 0.30 : null;
    $("#m-total").textContent = total ? A.money(total) : "–";
    $("#m-cost").textContent = A.money(cost);
    var margin = price != null && cost != null ? price - cost : null, low = margin != null && margin <= cost * 0.1;
    $("#m-margin").textContent = A.money(margin); $("#m-margin").className = low ? "warn" : "pos";
    $("#m-fee").textContent = fee ? A.money(fee) + " (" + (fee / total * 100).toFixed(1) + "%)" : "–";
    var keep = fee && cost != null ? Math.round((total - cost - fee) * 100) / 100 : null;
    $("#m-net").textContent = keep == null ? (fee ? "add your cost" : "–") : A.money(keep);
    $("#m-net").className = keep != null && keep < (inst || 0) ? "neg" : "pos";
    $("#m-keepnote").textContent = keep == null ? "" : (keep < (inst || 0) ? "Less than your installation price (" + A.money(inst) + ") – the product price doesn't cover your cost and the Square fee." : "Your full installation price is covered.");
    var cb = catBase(F.category.value);
    $("#inst-note").textContent = F.category.value ? (cb != null ? "Base price for " + F.category.value + ": " + A.money(cb) + " (change it in the Categories tab). A price typed here is used for this product only." : "No base price set for " + F.category.value + " – default " + A.money(defInstall()) + ". Set one in the Categories tab.") : "";
    if (LR && !LR.on) $("#inst-note").textContent += " " + LR.name + " use their own prices (" + LR.text + ") only when the installation price is " + A.money(LR.first) + ".";
    var b = $("#m-badge"); b.hidden = margin == null;
    b.className = "badge " + (low ? "low" : "good");
    b.textContent = low ? "Low or no margin – this product will be left out of promo codes" : "Promo codes can apply (product price only)";
  }
  F.addEventListener("input", function (e) { dirty = true; if (e.target === F.install) instTouched = true; update(); });
  // New product: the installation price follows the category's base price until you type your own
  F.category.addEventListener("change", function () { dirty = true; if (!cur && !instTouched) { var b = catBase(F.category.value); F.install.value = b != null ? b : defInstall(); } update(); });

  function setShow(v) { show = v; document.querySelectorAll("#seg-show button").forEach(function (b) { b.classList.toggle("on", b.dataset.v === v); }); }
  document.querySelectorAll("#seg-show button").forEach(function (b) { b.addEventListener("click", function () { setShow(b.dataset.v); }); });

  function open(p) {
    cur = p || null; draft = p ? "" : "draft-" + Math.random().toString(36).slice(2, 10);
    F.reset(); fillCats(p ? p.category : "");
    ["type", "brand", "model", "feature", "short", "cost", "hd", "price", "install", "hours", "size", "finish", "warranty", "supplier_sku", "link", "notes"]
      .forEach(function (k) { if (p && p[k] != null) F[k].value = p[k]; });
    if (p) F.features.value = String(p.features || "").split("|").map(function (x) { return x.trim(); }).filter(Boolean).join("\n");
    if (p && !p.type) F.type.value = "";
    if (!p) F.install.value = defInstall();
    dirty = false; instTouched = !!p;   // saved products keep their own installation price
    F.sale.value = p && p.sale != null ? p.sale : ""; F.sale_ends.value = p ? p.sale_ends || "" : ""; F.golive.value = p ? p.golive || "" : ""; F.featured.checked = !!(p && p.featured);
    vars = p && p.variants ? p.variants.map(function (v) { return Object.assign({}, v, { cost: v.cost == null ? "" : v.cost }); }) : [];
    setStock(p ? p.stock != null : false); F.stock.value = p && p.stock != null ? p.stock : "";
    $("#fetch-note").textContent = "Fills brand, model, description and specs from the page. Always check before saving – some websites block this.";
    $("#fetch-alt").hidden = true; fetchImg = ""; $("#fetch-img-name").textContent = "";
    setShow(p ? p.status || "no" : "no");
    photos = p ? (p.photos || []).slice() : [];
    $("#form-title").textContent = p ? "Edit product" : "Add product";
    $("#form-id").textContent = p ? "Web address: /shop/" + p.id + ".html" : "";
    $("#sku-show").textContent = p && p.sku ? p.sku : "Given on first save · never repeats";
    if (p && !p.type) $("#name-err").textContent = "";
    $("#newcat").hidden = true;
    drawPhotos(); update(); A.tab("form");
    if (!fromList) try { history.pushState({ v: "form" }, ""); } catch (e) {}
    if (p && !p.type && !fromList) A.toast("Older row: fill in Product type and Main feature once.", false);
  }
  document.addEventListener("click", function (e) {
    var ed = e.target.closest("[data-edit]");
    if (ed) { var p = A.data().products.find(function (x) { return x.id === ed.dataset.edit; }); if (p) open(p); }
    if (e.target.closest("[data-add]")) open(null);
    var pvb = e.target.closest("[data-pview]");
    if (pvb) { var pp = A.data().products.find(function (x) { return x.id === pvb.dataset.pview; }); if (pp) { fromList = true; open(pp); $("[data-preview]").click(); } }
    if (e.target.closest("[data-back]")) A.tab("products");
  });

  document.addEventListener("adm:status", function (e) { if (cur && e.detail.kind === "product" && e.detail.key === cur.id) { var p = A.data().products.find(function (x) { return x.id === cur.id; }); if (p) { cur = p; setShow(p.status); } } });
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
    drawVars();
  }
  // ---- colours ----
  var VCOLS = { black: "#1f2937", "matte black": "#111827", chrome: "#c0c7cf", "brushed nickel": "#a8a29e", nickel: "#b4b0a8", white: "#f8fafc", gold: "#ca8a04",
    "brushed gold": "#b8892e", stainless: "#b7bcc2", bronze: "#7c4a21", "oil rubbed bronze": "#4a2f1d", grey: "#9ca3af", gray: "#9ca3af", silver: "#d1d5db", brass: "#b5a642", copper: "#b87333" };
  function drawVars() {
    $("#vars").innerHTML = vars.map(function (v, i) {
      var all = photos.map(function (id) { return id; }), n = all.length;
      if (cur) A.sitePhotos(cur).forEach(function (sp) { if (sp.id && all.indexOf(sp.id) < 0) all.push(sp.id); });
      if (v.photo && all.indexOf(v.photo) < 0) all.push(v.photo);   // never lose a colour's photo on save
      var opts = '<option value="">Main photo</option>' + all.map(function (id, j) { return "<option value='" + A.esc(id) + "'" + (v.photo === id ? " selected" : "") + ">Photo " + (j + 1) + (j >= n ? " (website)" : "") + "</option>"; }).join("");
      return "<div class='var' data-vi='" + i + "'>" +
        "<label class='field'>Colour<input class='inp' data-k='colour' value='" + A.esc(v.colour || "") + "' placeholder='Black'></label>" +
        "<label class='field'>Swatch<input type='color' class='inp' data-k='swatch' value='" + A.esc(v.swatch || "#cbd5e1") + "'></label>" +
        "<label class='field'>Brand model #<input class='inp' data-k='model' value='" + A.esc(v.model || "") + "'></label>" +
        "<label class='field'>Your cost<input class='inp' type='number' step='0.01' data-k='cost' value='" + A.esc(v.cost) + "'></label>" +
        "<label class='field'>Price<input class='inp' type='number' step='0.01' data-k='price' value='" + A.esc(v.price == null ? "" : v.price) + "'></label>" +
        "<label class='field'>Photo<select class='inp' data-k='photo'>" + opts + "</select></label>" +
        "<div class='field'>SKU<div class='vsku'>" + A.esc(v.sku || "Given on save") + "</div></div>" +
        "<button type='button' class='btn-line' data-delvar='" + i + "' style='color:var(--red)'>Remove</button></div>";
    }).join("");
  }
  $("[data-addvar]").addEventListener("click", function () { vars.push({ colour: "", swatch: "#cbd5e1", model: F.model.value.trim(), cost: F.cost.value, price: F.price.value, photo: "" }); drawVars(); update(); });
  $("#vars").addEventListener("input", function (e) {
    var row = e.target.closest("[data-vi]"), k = e.target.dataset.k; if (!row || !k) return;
    var v = vars[+row.dataset.vi]; v[k] = e.target.value;
    if (k === "colour" && VCOLS[v.colour.trim().toLowerCase()]) { v.swatch = VCOLS[v.colour.trim().toLowerCase()]; row.querySelector("[data-k=swatch]").value = v.swatch; }
    update();
  });
  $("#vars").addEventListener("change", function (e) { var row = e.target.closest("[data-vi]"), k = e.target.dataset.k; if (row && k) vars[+row.dataset.vi][k] = e.target.value; });
  $("#vars").addEventListener("click", function (e) { var d = e.target.closest("[data-delvar]"); if (!d) return; vars.splice(+d.dataset.delvar, 1); drawVars(); update(); });

  // ---- stock ----
  function setStock(on) { stockOn = on; document.querySelectorAll("#seg-stock button").forEach(function (b) { b.classList.toggle("on", (b.dataset.v === "1") === on); });
    $("#stock-qty").hidden = !on; $("#stock-note").hidden = !on; }
  document.querySelectorAll("#seg-stock button").forEach(function (b) { b.addEventListener("click", function () { setStock(b.dataset.v === "1"); if (stockOn && !F.stock.value) F.stock.value = 1; }); });

  // ---- fill from a link ----
  var fetchImg = "";
  function fillFrom(d, b, label) {
    b.disabled = false; b.textContent = label;
    if (!d.ok) { if (d.blocked) { $("#fetch-alt").hidden = false; $("#fetch-note").textContent = "This website blocks automatic reading. Paste the page text or a screenshot below."; } return A.toast(d.error, true); }
    var f = d.fields, put = function (k, v) { if (v && F[k]) F[k].value = v; };
    ["type", "brand", "model", "feature", "short", "size", "finish", "warranty"].forEach(function (k) { put(k, f[k]); });
    if (f.features && f.features.length) F.features.value = [].concat(f.features).join("\n");
    if (!F.link.value && d.link) F.link.value = d.link;
    if (F.brand.value && !knownBrand(F.brand.value)) {   // seller / unknown brand: keep it private, off the website
      F.notes.value = (F.notes.value ? F.notes.value + "\n" : "") + "Seller brand (not shown on site): " + F.brand.value + (F.model.value ? " " + F.model.value : "");
      F.brand.value = ""; F.model.value = "";
    }
    $("#fetch-note").textContent = d.ai ? "Filled and reworded in our own words. Check every field before saving." :
      "Filled from the page" + (f.name_hint ? " (\u201c" + f.name_hint + "\u201d)" : "") + ". The description is the supplier's own text – reword it before saving.";
    update();
  }
  $("[data-fetch]").addEventListener("click", function () {
    var url = F.fetch_url.value.trim(), b = this; if (!/^https?:\/\//i.test(url)) return A.toast("Paste a full link starting with https://", true);
    b.disabled = true; b.textContent = "Reading…";
    A.call("fetch_link", { url: url }).then(function (d) { fillFrom(d, b, "Get data"); });
  });
  $("[data-fetch-alt]").addEventListener("click", function () { $("#fetch-alt").hidden = !$("#fetch-alt").hidden; });
  function takeImage(file) {
    if (!file || !/^image\//.test(file.type)) return;
    var img = new Image(), r = new FileReader();
    r.onload = function () { img.onload = function () {
      var k = Math.min(1, 1600 / Math.max(img.width, img.height)), c = document.createElement("canvas");
      c.width = Math.round(img.width * k); c.height = Math.round(img.height * k); c.getContext("2d").drawImage(img, 0, 0, c.width, c.height);
      fetchImg = c.toDataURL("image/jpeg", 0.85); $("#fetch-img-name").textContent = "Screenshot added ✓";
    }; img.src = r.result; };
    r.readAsDataURL(file);
  }
  F.fetch_img.addEventListener("change", function () { takeImage(this.files[0]); });
  F.fetch_text.addEventListener("paste", function (e) {
    var it = Array.prototype.filter.call((e.clipboardData || {}).items || [], function (x) { return x.type.indexOf("image/") === 0; })[0];
    if (it) { e.preventDefault(); takeImage(it.getAsFile()); }
  });
  $("[data-fetch-read]").addEventListener("click", function () {
    var t = F.fetch_text.value.trim(), b = this;
    if (!t && !fetchImg) return A.toast("Paste the page text or add a screenshot first.", true);
    b.disabled = true; b.textContent = "Reading…";
    A.call("fetch_link", { url: F.fetch_url.value.trim(), text: t, image: fetchImg }).then(function (d) { fillFrom(d, b, "Read"); if (d.ok) { fetchImg = ""; F.fetch_text.value = ""; $("#fetch-img-name").textContent = ""; $("#fetch-alt").hidden = true; } });
  });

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
    ["category", "type", "brand", "model", "feature", "short", "cost", "hd", "price", "install", "hours", "size", "finish", "warranty", "supplier_sku", "link", "notes"]
      .forEach(function (k) { f[k] = F[k].value.trim(); });
    f.features = F.features.value.split("\n").map(function (x) { return x.trim(); }).filter(Boolean).join(" | ");
    f.name = heading(); f.show = show === "oos" ? "oos" : show === "yes";
    f.sale = vars.length ? "" : F.sale.value; f.sale_ends = vars.length ? "" : F.sale_ends.value; f.golive = F.golive.value; f.featured = F.featured.checked ? "Yes" : "";
    f.stock = stockOn ? F.stock.value : "";
    if (vars.length) { f.price = vars[0].price; if (vars[0].cost !== "") f.cost = vars[0].cost; }
    return f;
  }
  function check() {
    var f = fields(), miss = [];
    if (!f.category) miss.push("Category"); if (!f.type) miss.push("Product type");
    if (!f.brand && !f.feature) miss.push("Brand + Model, or Main feature");
    if (vars.some(function (v) { return !String(v.colour || "").trim() || num(v.price) == null; })) miss.push("each colour's name and price");
    if (num(f.price) == null) miss.push("Our price"); if (num(f.install) == null) miss.push("Installation price");
    if (miss.length) { A.toast("Please fill: " + miss.join(", "), true); return null; }
    return f;
  }
  $("[data-preview]").addEventListener("click", function () {
    var f = fromList ? fields() : check(); if (!f) return;
    if (fromList && cur) { f.name = cur.name || f.name; f.category = f.category || cur.category || ""; }
    var c = A.data().categories.find(function (x) { return x.name === f.category; });
    $("#pv-cat").textContent = ((c ? c.dept + " · " : "") + f.category).toUpperCase();
    $("#pv-name").textContent = f.name;
    $("#pv-sku").textContent = cur && cur.sku ? "SKU " + cur.sku : "SKU given on save";
    var onSale = !vars.length && num(f.sale) && f.sale_ends && f.sale_ends >= A.data().today;
    $("#pv-price").innerHTML = A.money(num(onSale ? f.sale : f.price)) + (onSale ? " <s style='color:var(--soft);font-size:18px;font-weight:500'>" + A.money(num(f.price)) + "</s><div class='warn' style='font-size:14px'>Sale ends " + A.esc(f.sale_ends) + "</div>" : "") +
      (vars.length ? "<div style='display:flex;gap:10px;margin-top:10px'>" + vars.map(function (v, i) { return "<span title='" + A.esc(v.colour) + "' style='width:34px;height:34px;border-radius:50%;background:" + A.esc(v.swatch || "#cbd5e1") + ";border:2px solid #fff;box-shadow:0 0 0 " + (i ? "2px #cbd5e1" : "3px var(--blue)") + "'></span>"; }).join("") + "</div><div class='note' style='font-size:13px;font-weight:500'>Colour: " + A.esc(vars[0].colour) + "</div>" : "");
    $("#pv-install").textContent = A.money(num(f.install));
    $("#pv-short").textContent = f.short;
    $("#pv-features").innerHTML = f.features ? f.features.split(" | ").map(function (x) { return "<li>" + A.esc(x) + "</li>"; }).join("") : "";
    $("#pv-specs").innerHTML = [["Size", f.size || f.feature], ["Finish", f.finish], ["Warranty", f.warranty]]
      .filter(function (r) { return r[1]; }).map(function (r) { return "<b>" + r[0] + ":</b> " + A.esc(r[1]); }).join("<br>");
    var pics = photos.map(function (id) { return "api.php?thumb=" + id; });
    if (!pics.length && cur) pics = A.sitePhotos(cur).map(function (x) { return x.url; });
    $("#pv-img").innerHTML = "<img src='" + A.esc(pics[0] || "/assets/shop/product-photos-coming-soon.webp?v=2") + "' alt=''>";
    $("#pv-thumbs").innerHTML = pics.length > 1 ? pics.map(function (u, i) { return "<img src='" + A.esc(u) + "' alt='' class='" + (i ? "" : "on") + "'>"; }).join("") : "";
    $("[data-save]").textContent = f.show === true ? "Save (Live)" : (f.show === "oos" ? "Save (shown as out of stock)" : "Save (stays Off)");
    $("[data-golive]").hidden = f.show === true;
    // Private: every number for this product (only you see this)
    var pr = num(f.price) || 0, co = num(f.cost), ins = num(f.install) || 0, tot = pr + ins, fee = tot * 0.028 + 0.30, mg = co == null ? null : pr - co;
    var keep = co == null ? null : Math.round((tot - co - fee) * 100) / 100, low = mg != null && mg <= co * 0.1;
    var cell = function (k, v) { return "<div><span class='k'>" + k + "</span>" + v + "</div>"; };
    $("#pv-money").innerHTML = "<div class='full'><b>Only you see this</b></div>" +
      cell("Your cost", A.money(co)) +
      (num(f.hd) ? cell("Home Depot price", A.money(num(f.hd)) + (pr > num(f.hd) ? " <span class='psub warn'>cheaper than us</span>" : "")) : "") +
      cell("Product margin", "<b class='" + (low ? "warn" : "pos") + "'>" + A.money(mg) + "</b>" + (low ? " <span class='psub warn'>no promo codes</span>" : "")) +
      cell("Square fee (2.8% + 30¢)", "<span class='fee'>" + A.money(fee) + "</span> <span class='psub'>(" + (tot ? (fee / tot * 100).toFixed(1) : "0") + "%)</span>") +
      cell("Labour you keep", keep == null ? "add your cost" : "<b class='" + (keep < ins ? "neg" : "pos") + "'>" + A.money(keep) + "</b>" + (keep < ins ? " <span class='psub neg'>below installation " + A.money(ins) + "</span>" : "")) +
      cell("Stock", cur && cur.stock != null ? "<span class='stk" + (cur.stock <= 1 ? " low" : "") + "'>" + cur.stock + " in stock <button type='button' data-minus='" + A.esc(cur.id) + "' aria-label='One used'>−1</button></span>" : "Pick up from supplier") +
      (cur ? cell("Web address", cur.status !== "no" ? "<a href='/shop/" + A.esc(cur.id) + ".html' target='_blank' rel='noopener'>/shop/" + A.esc(cur.id) + ".html ↗</a>" : "/shop/" + A.esc(cur.id) + ".html") : "") +
      (/^https?:\/\//.test(f.link || "") ? cell("Supplier", "<a href='" + A.esc(f.link) + "' target='_blank' rel='noopener noreferrer'>Open supplier page ↗</a>") : "") +
      (cur && cur.waiting ? cell("Waiting customers", "<span class='warn'>" + cur.waiting + "</span>") : "") +
      (f.notes ? "<div class='full'><span class='k'>Notes</span>" + A.esc(f.notes) + "</div>" : "");
    // Arrows: the other products of the list as it is filtered now
    var L = A.list(), at = cur ? L.indexOf(cur.id) : -1;
    $("#pv-prev").hidden = $("#pv-next").hidden = at < 0 || L.length < 2;
    $("#pv-count").textContent = at >= 0 ? " · Product " + (at + 1) + " of " + L.length + " (use ← → keys)" : "";
    $("#pv").hidden = false;
    try { if (history.state && history.state.v === "pv") history.replaceState({ v: "pv" }, ""); else history.pushState({ v: "pv" }, ""); } catch (e) {}
  });
  function pvGo(step) {
    var L = A.list(); if (!cur || L.length < 2) return;
    if (!fromList && dirty && !confirm("You have changes that are not saved. Leave them and open the next product?")) return;
    var at = L.indexOf(cur.id); if (at < 0) return;
    var p = A.data().products.find(function (x) { return x.id === L[(at + step + L.length) % L.length]; }); if (!p) return;
    fromList = true; open(p); $("[data-preview]").click(); $("#pv").scrollTop = 0;
  }
  $("#pv-prev").addEventListener("click", function () { pvGo(-1); });
  $("#pv-next").addEventListener("click", function () { pvGo(1); });
  $("#pv-thumbs").addEventListener("click", function (e) { var im = e.target.closest("img"); if (!im) return; $("#pv-img img").src = im.src; this.querySelectorAll("img").forEach(function (x) { x.classList.toggle("on", x === im); }); });
  document.addEventListener("keydown", function (e) {
    if ($("#pv").hidden || /INPUT|TEXTAREA|SELECT/.test((document.activeElement || {}).tagName || "")) return;
    if (e.key === "ArrowLeft") pvGo(-1); if (e.key === "ArrowRight") pvGo(1);
  });
  function pvShut() { $("#pv").hidden = true; $("#pv-prev").hidden = $("#pv-next").hidden = true; if (fromList) { A.tab("products"); try { history.replaceState({ v: "list" }, ""); } catch (e) {} } fromList = false; }
  function pvClose() { if (history.state && history.state.v === "pv") history.back(); else pvShut(); }
  // Browser Back inside the panel: closes the preview / the edit page instead of leaving the admin
  window.addEventListener("popstate", function () {
    if (!$("#pv").hidden) return pvShut();
    var fm = document.querySelector('[data-show="form"]');
    if (fm && !fm.hidden) A.tab("products");
  });
  // Leaving the admin (Back past the first page, closing the tab, typing another address): ask first
  window.addEventListener("beforeunload", function (e) { var lo = document.getElementById("logout"); if (!lo || !lo.offsetParent) return; e.preventDefault(); e.returnValue = ""; });
  $("[data-pv-back]").addEventListener("click", pvClose);
  $("#pv").addEventListener("click", function (e) { if (e.target === this) pvClose(); });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape" && !$("#pv").hidden) pvClose(); });
  $("[data-golive]").addEventListener("click", function () { setShow("yes"); $("[data-save]").click(); });
  $("[data-save]").addEventListener("click", function () {
    var f = check(); if (!f) return; var b = this; b.disabled = true;
    A.call("save_product", { id: cur ? cur.id : "", fields: f, draft: draft, variants: vars }).then(function (d) {
      b.disabled = false;
      if (!d.ok) { if (/Editor/.test(d.error || "")) document.getElementById("needs-edit").hidden = false; return A.toast(d.error || "Could not save.", true); }
      $("#pv").hidden = true; $("#pv-prev").hidden = $("#pv-next").hidden = true; dirty = false; A.toast((d.new ? "Added · SKU " + d.sku : "Saved") + (f.show === true ? " · Live – on the website within ~10 min" : ""));
      A.load(); A.tab(fromList ? "products" : "products"); fromList = false;
    });
  });
})();
</script>
</body>
</html>
