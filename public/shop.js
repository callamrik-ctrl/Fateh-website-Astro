(function () {
  var API = location.hostname.indexOf("shop.") === 0 ? location.origin + "/api/" : "https://shop.fatehplumelec.com/api/";
  var SHOP = location.hostname.indexOf("shop.") === 0 ? location.origin + "/" : "https://shop.fatehplumelec.com/";
  function money(cents) { return "$" + (cents / 100).toLocaleString("en-CA", { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function dollars(n) { return money(Math.round(n * 100)); }

  // Live prices from the Google Sheet (cached on the server for 5 minutes).
  if (document.querySelector("[data-live-price]")) {
    fetch(API + "catalog.php").then(function (r) { return r.json(); }).then(function (d) {
      if (!d || !d.ok) return;
      document.querySelectorAll("[data-live-price]").forEach(function (el) {
        var p = d.products[el.dataset.livePrice]; if (p && p.price != null) el.textContent = dollars(p.price);
      });
      document.querySelectorAll("[data-live-install]").forEach(function (el) {
        var p = d.products[el.dataset.liveInstall]; if (p && p.install != null) el.textContent = dollars(p.install);
      });
    }).catch(function () {});
  }

  // Filters + search on the shop home page
  var grid = document.querySelector(".shop-grid");
  var filters = document.querySelectorAll(".shop-filters button");
  var empty = document.querySelector(".shop-empty[hidden], .shop-empty");
  var heading = document.getElementById("prod-h");
  var input = document.getElementById("shop-q");
  var q = (new URLSearchParams(location.search).get("q") || "").trim().toLowerCase();
  function apply(cat) {
    if (!grid || !heading) return;
    var shown = 0;
    grid.querySelectorAll(".shop-card").forEach(function (c) {
      var ok = (cat === "all" || c.dataset.dept === cat) && (!q || (c.dataset.name || "").indexOf(q) > -1);
      c.hidden = !ok; if (ok) shown++;
    });
    if (empty) empty.hidden = shown > 0;
  }
  function setQ(v) {
    q = (v || "").trim().toLowerCase();
    if (heading) heading.textContent = q ? 'Results for "' + v.trim() + '"' : heading.dataset.default;
    var on = document.querySelector(".shop-filters .is-on");
    apply(on ? on.dataset.filter : "all");
  }
  filters.forEach(function (b) {
    b.addEventListener("click", function () {
      filters.forEach(function (x) { x.classList.toggle("is-on", x === b); });
      apply(b.dataset.filter);
    });
  });
  if (input) input.value = new URLSearchParams(location.search).get("q") || "";
  if (heading && grid && input) {
    input.addEventListener("input", function () { setQ(input.value); });
    input.form.addEventListener("submit", function (e) { e.preventDefault(); setQ(input.value); heading.scrollIntoView({ behavior: "smooth", block: "start" }); });
    setQ(input.value);
    if (q) setTimeout(function () { heading.scrollIntoView({ block: "start" }); }, 50);
  }

  // Product page: gallery
  document.querySelectorAll(".pd-thumbs button").forEach(function (b) {
    b.addEventListener("click", function () {
      var m = document.getElementById("pd-main-img");
      if (m) m.src = b.dataset.src;
      document.querySelectorAll(".pd-thumbs button").forEach(function (x) { x.classList.toggle("is-on", x === b); });
    });
  });
  // Tabs
  var tabs = document.querySelectorAll(".pd-tablist [role=tab]");
  tabs.forEach(function (t) {
    t.addEventListener("click", function () {
      tabs.forEach(function (x) {
        var on = x === t;
        x.setAttribute("aria-selected", on ? "true" : "false");
        var p = document.getElementById(x.getAttribute("aria-controls"));
        if (p) p.hidden = !on;
      });
    });
  });
  // Copy / share link
  var copy = document.querySelector(".pd-copy");
  if (copy) copy.addEventListener("click", function () {
    var url = copy.dataset.url;
    if (navigator.share && /Mobi/i.test(navigator.userAgent)) { navigator.share({ url: url }).catch(function () {}); return; }
    (navigator.clipboard ? navigator.clipboard.writeText(url) : Promise.reject()).then(function () { copy.textContent = "Link copied"; }, function () { prompt("Copy this link:", url); });
  });

  // Address check: travel fee + total
  var qf = document.querySelector("[data-quote-form]");
  if (qf) {
    var box = qf.closest("[data-quote]"), msg = box.querySelector("[data-quote-msg]"), sum = box.querySelector("[data-quote-sum]");
    var addr = qf.querySelector("input[name=address]");
    try { var saved = localStorage.getItem("fatehShopAddress"); if (saved) addr.value = saved; } catch (e) {}
    qf.addEventListener("submit", function (e) {
      e.preventDefault();
      var a = addr.value.trim(); if (a.length < 6) { msg.textContent = "Please enter your street address and city."; return; }
      msg.textContent = "Checking your address…"; sum.hidden = true;
      fetch(API + "quote.php", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ product: box.dataset.quote, address: a }) })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d.ok) { msg.textContent = d.error || "Something went wrong. Please call 647-980-9211."; return; }
          try { localStorage.setItem("fatehShopAddress", a); } catch (e) {}
          var set = function (k, v) { var el = sum.querySelector('[data-q="' + k + '"]'); if (el) el.textContent = v; };
          set("product", money(d.product)); set("install", money(d.install));
          set("travel", d.travel ? money(d.travel) : "Free"); set("hst", money(d.hst)); set("total", money(d.total));
          sum.hidden = false;
          msg.textContent = d.travel ? "Your address is outside our free area, so a travel fee applies." : "Good news: no travel fee for your address.";
          if (canCheckout) {
            var note = document.querySelector("[data-buy-note]"); if (note) note.textContent = "Pick a time and pay securely";
          }
        })
        .catch(function () { msg.textContent = "We couldn't check the address right now. Please call 647-980-9211."; });
    });
  }

  // Checkout (shown when the shop is live, or with ?test=1 for Square sandbox testing)
  var co = document.querySelector("[data-checkout]"), buy = document.querySelector("[data-buy]");
  var testMode = new URLSearchParams(location.search).get("test") === "1";
  var canCheckout = co && buy && (buy.dataset.live === "1" || testMode);
  if (canCheckout) {
    if (testMode) co.querySelector("[data-co-test]").hidden = false;
    buy.setAttribute("href", "#");
    buy.querySelector("[data-buy-note]").textContent = "Check your address first";
    var days = [], daySel = co.querySelector("select[name=date]"), winSel = co.querySelector("select[name=window]");
    var loadSlots = function () {
      fetch(API + "slots.php").then(function (r) { return r.json(); }).then(function (d) {
        if (!d.ok) { daySel.innerHTML = '<option value="">Call 647-980-9211 to book</option>'; return; }
        days = d.days.filter(function (x) { return x.windows.some(function (w) { return w.available; }); });
        daySel.innerHTML = '<option value="">Choose a day</option>' + days.map(function (x) {
          var dt = new Date(x.date + "T12:00:00");
          return '<option value="' + x.date + '">' + dt.toLocaleDateString("en-CA", { weekday: "long", month: "short", day: "numeric" }) + "</option>";
        }).join("");
      }).catch(function () { daySel.innerHTML = '<option value="">Call 647-980-9211 to book</option>'; });
    };
    daySel.addEventListener("change", function () {
      var day = days.filter(function (x) { return x.date === daySel.value; })[0];
      winSel.innerHTML = day ? '<option value="">Choose a time</option>' + day.windows.filter(function (w) { return w.available; }).map(function (w) { return '<option value="' + w.start + '">' + w.label + "</option>"; }).join("") : '<option value="">Pick a day first</option>';
    });
    buy.addEventListener("click", function (e) {
      e.preventDefault();
      var sum = document.querySelector("[data-quote-sum]");
      if (sum && sum.hidden) { var a = document.getElementById("pd-address"); a.focus(); a.scrollIntoView({ behavior: "smooth", block: "center" }); return; }
      co.hidden = false; buy.hidden = true; if (!days.length) loadSlots();
      co.scrollIntoView({ behavior: "smooth", block: "start" });
    });
    co.addEventListener("submit", function (e) {
      e.preventDefault();
      var m = co.querySelector("[data-co-msg]"), btn = co.querySelector("button[type=submit]");
      var f = new FormData(co), body = { product: document.querySelector("[data-quote]").dataset.quote, address: document.getElementById("pd-address").value.trim() };
      f.forEach(function (v, k) { body[k] = k === "agree" ? true : v; });
      if (!co.querySelector("input[name=agree]").checked) { m.textContent = "Please agree to the cancellation & refund policy."; return; }
      btn.disabled = true; m.textContent = "Opening secure payment…";
      fetch(API + "checkout.php", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) })
        .then(function (r) { return r.json(); })
        .then(function (d) { if (d.ok && d.url) { location.href = d.url; } else { m.textContent = d.error || "Something went wrong. Please call 647-980-9211."; btn.disabled = false; } })
        .catch(function () { m.textContent = "Something went wrong. Please call 647-980-9211."; btn.disabled = false; });
    });
  }

  // Recently viewed (kept in this browser only)
  var main = document.querySelector("[data-product]");
  if (main) {
    var key = "fatehShopRecent", list = [];
    try { list = JSON.parse(localStorage.getItem(key) || "[]"); } catch (e) {}
    var me = { slug: main.dataset.product, name: main.dataset.name, price: main.dataset.price, img: main.dataset.img || "" };
    var others = list.filter(function (x) { return x && x.slug && x.slug !== me.slug; }).slice(0, 8);
    if (others.length) {
      var row = document.querySelector("#recently-viewed .shop-recent");
      others.forEach(function (x) {
        var a = document.createElement("a"); a.className = "shop-rv"; a.href = SHOP + x.slug + ".html";
        var pic = document.createElement("span"); pic.className = "shop-rv-img";
        if (x.img) { var im = document.createElement("img"); im.src = x.img; im.alt = ""; im.loading = "lazy"; pic.appendChild(im); }
        var n = document.createElement("span"); n.className = "shop-rv-name"; n.textContent = x.name;
        var s = document.createElement("strong"); s.textContent = x.price || "";
        a.appendChild(pic); a.appendChild(n); a.appendChild(s); row.appendChild(a);
      });
      document.getElementById("recently-viewed").hidden = false;
    }
    try { localStorage.setItem(key, JSON.stringify([me].concat(others).slice(0, 10))); } catch (e) {}
  }
})();
