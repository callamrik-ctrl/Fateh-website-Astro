(function () {
  var API = "/shop/api/";
  var SHOP = "/shop/";
  function money(cents) { return "$" + (cents / 100).toLocaleString("en-CA", { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function dollars(n) { return money(Math.round(n * 100)); }

  // Quantity on the product page (the server allows up to 5 of one product), and the installation price that goes with it.
  var MAX_QTY = 5, qty = 1, labour = null;   // labour = price of the 1st, 2nd ... piece in cents (the last repeats), from catalog.php
  // "2 × $119.00 + 1 more × $100.00 (same visit)" – same wording on the product page and in the cart.
  // steps = [{price, qty}]; later = already past the full price, because of another model in the cart
  function labourText(steps, later) {
    return steps.map(function (t, i) { return (i ? t.qty + " more × " : t.qty > 1 ? t.qty + " × " : "") + money(t.price); }).join(" + ") + (steps.length > 1 || later ? " (same visit)" : "");
  }
  function qtyName() { return (qty > 1 ? qty + " × " : "") + (document.querySelector("[data-product]") || { dataset: {} }).dataset.name; }
  function showQty() {
    var box = document.querySelector("[data-qty-box]"); if (!box) return;
    box.querySelector("[data-qty-n]").textContent = qty;
    box.querySelector('[data-qty="-1"]').disabled = qty <= 1; box.querySelector('[data-qty="1"]').disabled = qty >= MAX_QTY;
    box.querySelector("[data-qty-max]").hidden = qty < MAX_QTY;
    var each = document.querySelector(".pd-bigprice [data-live-price]"), note = document.querySelector("[data-price-note]");
    var cents = each ? Math.round(parseFloat(each.textContent.replace(/[^0-9.]/g, "")) * 100) : NaN;
    if (note) note.textContent = qty > 1 ? "each" + (cents ? " · " + qty + " for " + money(cents * qty) : "") : "product price";
    var inst = document.querySelector(".pd-inst-price"), split = document.querySelector("[data-inst-split]"); if (!inst || !split) return;
    split.hidden = qty < 2;
    if (!labour) { split.textContent = "Enter your address to see the installation price for " + qty + "."; return; }
    var steps = [], total = 0;
    for (var i = 0; i < qty; i++) {
      var c = labour[Math.min(i, labour.length - 1)], last = steps[steps.length - 1]; total += c;
      if (last && last.price === c) last.qty++; else steps.push({ price: c, qty: 1 });
    }
    inst.textContent = money(total); split.textContent = labourText(steps);
  }

  // Live prices from the Google Sheet (cached on the server for 5 minutes).
  if (document.querySelector("[data-live-price]")) {
    fetch(API + "catalog.php").then(function (r) { return r.json(); }).then(function (d) {
      if (!d || !d.ok) return;
      document.querySelectorAll("[data-live-price]").forEach(function (el) {
        var p = d.products[el.dataset.livePrice]; if (!p || p.price == null) return;
        // Colours: each swatch gets its live price, and the big price follows the colour chosen now
        var vOn = el.closest(".pd-bigprice") && document.querySelector(".pd-swatches [data-variant].is-on");
        if (el.closest(".pd-bigprice") && p.variants && p.variants.length) document.querySelectorAll(".pd-swatches [data-variant]").forEach(function (b) {
          var lv = p.variants.filter(function (v) { return v.code === b.dataset.variant; })[0]; if (lv) b.dataset.vPrice = dollars(lv.price); });
        el.textContent = vOn && vOn.dataset.vPrice ? vOn.dataset.vPrice : dollars(p.price);
        var card = el.closest(".shop-card"); if (card) card.dataset.price = p.price;
        if (p.regular) {   // on sale: show the regular price crossed out
          var was = el.parentNode.querySelector("[data-was]");
          if (!was) { was = document.createElement("s"); was.setAttribute("data-was", ""); el.parentNode.insertBefore(was, el.nextSibling); el.parentNode.insertBefore(document.createTextNode(" "), was); }
          was.textContent = dollars(p.regular); was.hidden = false;
          var note = document.querySelector("[data-sale-note]");
          if (note && el.closest(".pd-bigprice") && p.sale_ends) {   // only the main product price, not related products further down
            note.textContent = "Sale ends " + new Date(p.sale_ends + "T12:00:00").toLocaleDateString("en-CA", { month: "long", day: "numeric" });
            note.hidden = false;
          }
        }
      });
      document.querySelectorAll("[data-live-install]").forEach(function (el) {
        var p = d.products[el.dataset.liveInstall]; if (p && p.install != null) el.textContent = dollars(p.install);
      });
      // Turned Off in the admin panel: hide right away (the next site update removes it for good).
      document.querySelectorAll(".shop-card[data-slug]").forEach(function (el) {
        var p = d.products[el.dataset.slug]; if (p && p.show === false) el.hidden = true;
        if (d.categories && d.categories[el.dataset.cat] === false) el.hidden = true;   // category turned Off in the panel
      });
      var pm = document.querySelector("[data-product]"), pp = pm && d.products[pm.dataset.product];
      if (pp && pp.show === false) {
        var buy = pm.querySelector("[data-buy]");
        if (buy) { buy.classList.add("is-dim", "is-off"); buy.setAttribute("aria-disabled", "true"); buy.dataset.live = "0"; buy.textContent = "Not available right now"; }
        var ac = pm.querySelector("[data-add-cart]"); if (ac) { ac.dataset.off = "1"; ac.hidden = true; }
      }
      if (pp && pp.labour) labour = pp.labour;
      if (pp && pp.show === false) { var qb = pm.querySelector("[data-qty-box]"); if (qb) qb.hidden = true; }
      showQty();
      if (pp && pp.oos) showOutOfStock(pm);
      if (pp && pp.addons && pp.addons.length && !pp.oos) showAddons(pp.addons);
    }).catch(function () {});
  }

  // Search panel: tapping the search box opens category boxes; typing shows matching products.
  (function () {
    var form = document.querySelector(".sh-search"), inp = document.getElementById("shop-q");
    var panel = document.querySelector("[data-search-panel]"); if (!form || !inp || !panel) return;
    var res = panel.querySelector("[data-search-results]");
    var idx = []; try { idx = JSON.parse(document.getElementById("shop-search-index").textContent); } catch (e) {}
    var esc = function (t) { var d = document.createElement("div"); d.textContent = t; return d.innerHTML; };
    var render = function () {
      var v = inp.value.trim().toLowerCase();
      if (!v) { panel.hidden = true; res.hidden = true; return; }
      var hits = idx.filter(function (p) { return p.k.indexOf(v) > -1; }).slice(0, 6);
      res.innerHTML = hits.map(function (p) {
        return '<a class="sh-result" href="' + p.u + '">' + (p.i ? '<img src="' + p.i + '" alt="">' : '<span class="sh-result-ph"></span>') + '<span>' + esc(p.n) + '<small>' + esc(p.c) + '</small></span></a>';
      }).join("") + (hits.length ? "" : '<p class="sh-result-all">No products match. Try another word.</p>');
      res.hidden = false; panel.hidden = false;
    };
    var open = function () { render(); };
    var close = function () { panel.hidden = true; };
    inp.addEventListener("focus", open);
    inp.addEventListener("input", render);
    var xBtn = panel.querySelector("[data-panel-close]"); if (xBtn) xBtn.addEventListener("click", function () { close(); inp.blur(); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape") { close(); inp.blur(); } });
    document.addEventListener("click", function (e) { if (!form.contains(e.target)) close(); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape") close(); });
    form.addEventListener("submit", function () { close(); });
  })();

  // Listing pages (shop home, departments, categories): filter & sort panel + search on the shop home page
  var grid = document.querySelector("[data-sf-grid]");
  var heading = document.getElementById("prod-h");
  var input = document.getElementById("shop-q");
  var empty = document.querySelector(".sf-main .shop-empty");
  var panel = document.querySelector("[data-sf]");
  var q = (new URLSearchParams(location.search).get("q") || "").trim().toLowerCase();
  var cards = grid ? Array.prototype.slice.call(grid.querySelectorAll(".shop-card")) : [];
  var mixOrder = null;
  function shuffle(a) { for (var i = a.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)); var t = a[i]; a[i] = a[j]; a[j] = t; } return a; }
  function price(c) { return parseFloat(c.dataset.price) || 0; }
  // "Best deals first": lower-priced products lead (new random order on every visit), pricier ones mixed in a bit further down.
  function buildMix() {
    var t = [[], [], []];
    cards.forEach(function (c) { var p = price(c); t[p < 100 ? 0 : p < 250 ? 1 : 2].push(c); });
    t.forEach(shuffle);
    var out = [], pattern = [0, 0, 1, 0, 1, 2], k = 0;
    for (var i = 0; i < 6 && t[0].length; i++) out.push(t[0].shift());
    while (t[0].length || t[1].length || t[2].length) {
      var want = pattern[k++ % pattern.length], pick = t[want].length ? want : t[0].length ? 0 : t[1].length ? 1 : 2;
      out.push(t[pick].shift());
    }
    return out;
  }
  function sortCards(mode) {
    if (!grid) return;
    var list;
    if (mode === "mix") list = mixOrder || (mixOrder = buildMix());
    else list = cards.slice().sort(function (x, y) {
      if (mode === "new") return (+y.dataset.order || 0) - (+x.dataset.order || 0);
      return mode === "high" ? price(y) - price(x) : price(x) - price(y);
    });
    list.forEach(function (c) { grid.appendChild(c); });
  }
  function picked(key) {
    if (!panel) return [];
    return Array.prototype.map.call(panel.querySelectorAll('input[data-sf-key="' + key + '"]:checked'), function (i) { return i.value; });
  }
  function apply() {
    if (!grid) return;
    var g = picked("dept"), c = picked("cat"), pr = picked("price"), br = picked("brand"), fi = picked("finish"), shown = 0;
    cards.forEach(function (el) {
      var p = price(el), ok = (!q || (el.dataset.name || "").indexOf(q) > -1)
        && (!g.length || g.indexOf(el.dataset.dept) > -1)
        && (!c.length || c.indexOf(el.dataset.cat) > -1)
        && (!br.length || br.indexOf(el.dataset.brand || "") > -1)
        && (!fi.length || fi.indexOf(el.dataset.finish || "") > -1)
        && (!pr.length || pr.some(function (band) { var r = band.split("-"); return p >= +r[0] && (r[1] === "" || p < +r[1]); }));
      el.hidden = !ok; if (ok) shown++;
    });
    if (empty) empty.hidden = shown > 0;
    var n = g.length + c.length + pr.length + br.length + fi.length;
    document.querySelectorAll("[data-sf-count]").forEach(function (x) { x.textContent = shown + (shown === 1 ? " product" : " products"); });
    document.querySelectorAll("[data-sf-n]").forEach(function (x) { x.textContent = shown; });
    document.querySelectorAll("[data-sf-badge]").forEach(function (x) { x.textContent = n; x.hidden = !n; });
  }
  function setSort(v) {
    document.querySelectorAll("[data-sf-sort]").forEach(function (s) { s.value = v; });
    document.querySelectorAll('input[name="sf-sort"]').forEach(function (r) { r.checked = r.value === v; });
    sortCards(v);
  }
  if (grid) {
    var sel = document.querySelector("[data-sf-sort]");
    setSort(sel ? sel.value : "low");
    document.querySelectorAll("[data-sf-sort]").forEach(function (s) { s.addEventListener("change", function () { setSort(s.value); }); });
    document.querySelectorAll('input[name="sf-sort"]').forEach(function (r) { r.addEventListener("change", function () { if (r.checked) setSort(r.value); }); });
    if (panel) panel.addEventListener("change", function (e) { if (e.target.matches("[data-sf-key]")) apply(); });
    var clear = document.querySelector("[data-sf-clear]");
    if (clear) clear.addEventListener("click", function () { panel.querySelectorAll("[data-sf-key]").forEach(function (i) { i.checked = false; }); apply(); });
    var openBtn = document.querySelector("[data-sf-open]"), shade = document.querySelector(".sf-shade");
    var openSheet = function (on) {
      if (!panel) return;
      panel.classList.toggle("is-open", on); if (shade) shade.hidden = !on;
      if (openBtn) openBtn.setAttribute("aria-expanded", on ? "true" : "false");
      document.body.style.overflow = on ? "hidden" : "";
    };
    if (openBtn) openBtn.addEventListener("click", function () { openSheet(true); });
    document.querySelectorAll("[data-sf-close]").forEach(function (x) { x.addEventListener("click", function () { openSheet(false); }); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape") openSheet(false); });
    // Links like /shop/?price=0-100 or /shop/?brand=Moen (Under $100, Shop by brand) open with that filter ticked
    var sp = new URLSearchParams(location.search);
    ["price", "brand", "finish", "dept", "cat"].forEach(function (key) {
      var v = sp.get(key); if (v === null || !panel) return;
      panel.querySelectorAll('input[data-sf-key="' + key + '"]').forEach(function (i) { if (i.value.toLowerCase() === v.toLowerCase()) i.checked = true; });
    });
    if (sp.get("price") === "0-100") setSort("low");
    apply();
  }
  function setQ(v) {
    q = (v || "").trim().toLowerCase();
    if (heading) heading.textContent = q ? 'Results for "' + v.trim() + '"' : heading.dataset.default;
    apply();
  }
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
  // Larger photo (lightbox) with swipe / arrows between photos; page behind does not scroll
  var lb = document.querySelector("[data-lightbox]"), zoom = document.querySelector("[data-zoom]");
  if (lb && zoom) {
    var mainImg = document.getElementById("pd-main-img");
    var pics = [].map.call(document.querySelectorAll(".pd-thumbs button"), function (b) { return b.dataset.src; });
    if (!pics.length && mainImg) pics = [mainImg.src];
    var cur = 0, lbImg = lb.querySelector("img"), count = lb.querySelector("[data-lb-count]");
    var show = function (i) {
      cur = (i + pics.length) % pics.length; lbImg.src = pics[cur]; lbImg.alt = mainImg ? mainImg.alt : "";
      count.textContent = pics.length > 1 ? (cur + 1) + " / " + pics.length : "";
      lb.querySelectorAll(".pd-lb-nav").forEach(function (n) { n.hidden = pics.length < 2; });
    };
    var openLb = function () { var i = pics.indexOf(mainImg ? mainImg.src : ""); show(i < 0 ? 0 : i); lb.hidden = false; document.documentElement.style.overflow = "hidden"; document.body.style.overflow = "hidden"; };
    var closeLb = function () { lb.hidden = true; document.documentElement.style.overflow = ""; document.body.style.overflow = ""; };
    zoom.addEventListener("click", openLb);
    if (mainImg) { mainImg.style.cursor = "zoom-in"; mainImg.addEventListener("click", openLb); }
    lb.querySelector("[data-lb-prev]").addEventListener("click", function (e) { e.stopPropagation(); show(cur - 1); });
    lb.querySelector("[data-lb-next]").addEventListener("click", function (e) { e.stopPropagation(); show(cur + 1); });
    lb.addEventListener("click", function (e) { if (e.target === lb || e.target.closest("[data-lightbox-close]")) closeLb(); });
    document.addEventListener("keydown", function (e) { if (lb.hidden) return; if (e.key === "Escape") closeLb(); if (e.key === "ArrowRight") show(cur + 1); if (e.key === "ArrowLeft") show(cur - 1); });
    var sx = 0, sy = 0;
    lb.addEventListener("touchstart", function (e) { sx = e.touches[0].clientX; sy = e.touches[0].clientY; }, { passive: true });
    lb.addEventListener("touchmove", function (e) { e.preventDefault(); }, { passive: false });
    lb.addEventListener("touchend", function (e) {
      var dx = e.changedTouches[0].clientX - sx, dy = e.changedTouches[0].clientY - sy;
      if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy)) show(cur + (dx < 0 ? 1 : -1));
    });
  }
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
    (navigator.clipboard ? navigator.clipboard.writeText(url) : Promise.reject()).then(function () { copy.title = "Link copied"; copy.classList.add("is-done"); }, function () { prompt("Copy this link:", url); });
  });

  // Address check: travel fee + total
  var qf = document.querySelector("[data-quote-form]");
  if (qf) {
    var quoteNo = 0;
    var box = qf.closest("[data-quote]"), msg = box.querySelector("[data-quote-msg]"), sum = box.querySelector("[data-quote-sum]");
    var addr = qf.querySelector("input[name=address]"), latIn = qf.querySelector("input[name=lat]"), lngIn = qf.querySelector("input[name=lng]");
    try { localStorage.removeItem("fatehShopAddress"); } catch (e) {}
    addr.addEventListener("input", function () { latIn.value = ""; lngIn.value = ""; });
    // Google address auto-fill (same as the booking page). If it can't load, the plain box stays.
    var key = qf.dataset.mapsKey;
    if (key) {
      window.fatehShopMaps = async function () {
        try {
          var lib = await google.maps.importLibrary("places");
          var el = new lib.PlaceAutocompleteElement({ includedRegionCodes: ["ca"], locationRestriction: { north: 44.15, south: 43.20, east: -78.95, west: -80.10 } });
          el.setAttribute("placeholder", "Start typing your address");
          el.className = "pd-place";
          qf.querySelector("[data-place-slot]").appendChild(el);
          addr.type = "hidden";
          // Keep the address box in view on phones while the keyboard and suggestions are open
          var keepInView = function () { setTimeout(function () { el.scrollIntoView({ behavior: "smooth", block: "start" }); window.scrollBy(0, -90); }, 350); };
          el.addEventListener("focusin", keepInView);
          el.addEventListener("gmp-select", async function (ev) {
            var place = ev.placePrediction.toPlace();
            await place.fetchFields({ fields: ["formattedAddress", "location"] });
            addr.value = place.formattedAddress || "";
            latIn.value = place.location ? place.location.lat().toFixed(6) : "";
            lngIn.value = place.location ? place.location.lng().toFixed(6) : "";
            // Close the phone keyboard once an address is picked
            if (document.activeElement && document.activeElement.blur) document.activeElement.blur();
            try { el.blur(); } catch (e2) {}
            qf.requestSubmit ? qf.requestSubmit() : qf.dispatchEvent(new Event("submit", { cancelable: true }));
          });
        } catch (err) { addr.type = "text"; }
      };
      var gs = document.createElement("script");
      gs.src = "https://maps.googleapis.com/maps/api/js?key=" + encodeURIComponent(key) + "&v=weekly&loading=async&callback=fatehShopMaps";
      gs.async = true; document.head.appendChild(gs);
    }
    qf.addEventListener("submit", function (e) {
      e.preventDefault();
      var a = addr.value.trim(); if (a.length < 6) { msg.textContent = "Please choose your address from the list, or type your street address and city."; return; }
      msg.textContent = "Checking your address…"; sum.hidden = true;
      var asked = ++quoteNo, n = qty;   // quantity or colour changed meanwhile: only the newest answer counts
      fetch(API + "cart-quote.php", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ items: [{ product: box.dataset.quote, variant: box.dataset.variant || "", qty: n, addons: pickedAddons() }], promo: pdPromo(), address: a, lat: latIn.value || null, lng: lngIn.value || null }) })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (asked !== quoteNo) return;
          var far = document.querySelector("[data-far-call]"), buyBtn = document.querySelector("[data-buy]"), coForm = document.querySelector("[data-checkout]");
          if (far) {
            far.hidden = !d.far;
            var wa = far.querySelector("[data-far-wa]");
            if (wa) wa.href = "https://wa.me/16479809211?text=" + encodeURIComponent("Hi Fateh Plumbing & Electric, I'd like to order " + (n > 1 ? "" : "the ") + qtyName() + " with installation, but the website says my address is outside the online-order area. Address: " + a + ". Can you send me a quote?");
          }
          if (buyBtn) buyBtn.hidden = !!d.far || (coForm && !coForm.hidden);
          if (buyBtn && d.ok) { buyBtn.classList.remove("is-dim"); buyBtn.removeAttribute("aria-disabled"); var bn = buyBtn.querySelector("[data-buy-note]"); if (bn) bn.textContent = canCheckout ? "Pick a time and pay securely" : "Your total is shown above"; }
          var soonWa = document.querySelector("[data-soon-wa]");
          if (soonWa) soonWa.href = "https://wa.me/16479809211?text=" + encodeURIComponent("Hi Fateh Plumbing & Electric, I'd like to order " + (n > 1 ? "" : "the ") + qtyName() + " with installation. Address: " + a + ".");
          if (d.far && coForm) coForm.hidden = true;
          if (!d.ok) { msg.textContent = d.error || "Something went wrong. Please call 647-980-9211."; return; }
          var set = function (k, v) { var el = sum.querySelector('[data-q="' + k + '"]'); if (el) el.textContent = v; };
          set("product_label", n > 1 ? "Product × " + n : "Product");
          set("product", money(d.product + (d.addons || 0))); set("install", money(d.install));
          set("travel", d.travel ? money(d.travel) : "Free"); set("hst", money(d.hst)); set("total", money(d.total));
          // Promo code (typed above the total): shown as its own line, product price only
          var pr = d.promo || {}, prRow = sum.querySelector('[data-q-row="promo"]'), pm = sum.querySelector("[data-pd-promo-msg]");
          if (prRow) { prRow.hidden = !pr.amount; if (pr.amount) { set("promo", "−" + money(pr.amount)); set("promo_note", "Promo " + pr.code + " (" + pr.pct + "% off product)"); } }
          if (pm) pm.textContent = !pdPromo() ? "" : (pr.error ? pr.error : (pr.amount ? "Code applied." : "This code doesn't apply to this product."));
          sum.hidden = false;
          msg.textContent = "Here is your total for this address.";

        })
        .catch(function () { if (asked === quoteNo) msg.textContent = "We couldn't check the address right now. Please call 647-980-9211."; });
    });
  }

  // − / + on the product page: price, installation, address total, cart and checkout all follow this number
  document.querySelectorAll("[data-qty-box] [data-qty]").forEach(function (b) {
    b.addEventListener("click", function () {
      qty = Math.max(1, Math.min(MAX_QTY, qty + (+b.dataset.qty))); showQty();
      var ab = document.querySelector("[data-add-cart]"); if (ab && ab.classList.contains("is-added")) { ab.classList.remove("is-added"); ab.textContent = "Add to cart"; }
      var a = document.getElementById("pd-address");
      if (qf && a && a.value.trim().length > 5) { if (qf.requestSubmit) qf.requestSubmit(); else qf.dispatchEvent(new Event("submit", { cancelable: true })); }
    });
  });

  // Promo code box above the total on the product page: Apply (or Enter) works the total out again
  function pdPromo() { var i = document.querySelector("[data-pd-promo]"); return i ? i.value.trim() : ""; }
  (function () {
    var pin = document.querySelector("[data-pd-promo]"), pbtn = document.querySelector("[data-pd-promo-apply]"), qf2 = document.querySelector("[data-quote-form]");
    if (!pin || !pbtn || !qf2) return;
    var go = function () { if (qf2.requestSubmit) qf2.requestSubmit(); else qf2.dispatchEvent(new Event("submit", { cancelable: true })); };
    pbtn.addEventListener("click", go);
    pin.addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); go(); } });
  })();

  // Checkout (shown when the shop is live, or with ?test=1 for Square sandbox testing)
  var co = document.querySelector("[data-checkout]"), buy = document.querySelector("[data-buy]");
  var testMode = new URLSearchParams(location.search).get("test") === "1";
  var canCheckout = co && buy && (buy.dataset.live === "1" || testMode);
  if (canCheckout) {
    if (testMode) co.querySelector("[data-co-test]").hidden = false;

    var days = [], daySel = co.querySelector("select[name=date]"), winSel = co.querySelector("select[name=window]");
    var slotFail = function () { daySel.innerHTML = '<option value="">Times not loading, please call 647-980-9211</option>'; };
    var loadSlots = function () {
      var done = false; setTimeout(function () { if (!done) slotFail(); }, 15000);
      fetch("/shop/api/slots.php", { cache: "no-store" }).then(function (r) { return r.json(); }).then(function (d) {
        done = true;
        if (!d.ok) { daySel.innerHTML = '<option value="">Call 647-980-9211 to book</option>'; return; }
        days = d.days.filter(function (x) { return x.windows.some(function (w) { return w.available; }); });
        daySel.innerHTML = '<option value="">Choose a day</option>' + days.map(function (x) {
          var dt = new Date(x.date + "T12:00:00");
          return '<option value="' + x.date + '">' + dt.toLocaleDateString("en-CA", { weekday: "long", month: "short", day: "numeric" }) + "</option>";
        }).join("");
      }).catch(function () { done = true; slotFail(); });
    };
    loadSlots();
    daySel.addEventListener("change", function () {
      var day = days.filter(function (x) { return x.date === daySel.value; })[0];
      winSel.innerHTML = day ? '<option value="">Choose a time</option>' + day.windows.filter(function (w) { return w.available; }).map(function (w) { return '<option value="' + w.start + '">' + w.label + "</option>"; }).join("") : '<option value="">Pick a day first</option>';
    });
    buy.addEventListener("click", function (e) {
      e.preventDefault();
      if (buy.classList.contains("is-off")) return; if (buy.classList.contains("is-dim")) { needAddress(); return; }
      var sum = document.querySelector("[data-quote-sum]");
      if (sum && sum.hidden) { var a = document.getElementById("pd-address"); a.focus(); a.scrollIntoView({ behavior: "smooth", block: "center" }); return; }
      co.hidden = false; buy.hidden = true; if (!days.length) loadSlots();
      co.scrollIntoView({ behavior: "smooth", block: "start" });
    });
    co.addEventListener("submit", function (e) {
      e.preventDefault();
      var m = co.querySelector("[data-co-msg]"), btn = co.querySelector("button[type=submit]");
      var f = new FormData(co), qb2 = document.querySelector("[data-quote]"), body = { items: [{ product: qb2.dataset.quote, variant: qb2.dataset.variant || "", qty: qty, addons: pickedAddons() }], address: document.getElementById("pd-address").value.trim(),
        lat: (document.querySelector("[data-quote-form] input[name=lat]") || {}).value || null, lng: (document.querySelector("[data-quote-form] input[name=lng]") || {}).value || null };
      f.forEach(function (v, k) { body[k] = k === "agree" ? true : v; });
      body.promo = pdPromo();
      if (!co.querySelector("input[name=agree]").checked) { m.textContent = "Please agree to the cancellation & refund policy."; return; }
      btn.disabled = true; m.textContent = "Opening secure payment…";
      fetch(API + "checkout.php", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) })
        .then(function (r) { return r.json(); })
        .then(function (d) { if (d.ok && d.url) { try { sessionStorage.setItem("fatehShopPending", JSON.stringify({ order: d.order, name: qtyName(), date: new Date().toISOString().slice(0, 10) })); } catch (e) {} location.href = d.url; } else { m.textContent = d.error || "Something went wrong. Please call 647-980-9211."; btn.disabled = false; } })
        .catch(function () { m.textContent = "Something went wrong. Please call 647-980-9211."; btn.disabled = false; });
    });
  }

  // Shop not open yet (and no ?test=1): the button explains how to order instead of taking payment
  if (buy && !canCheckout) {
    buy.addEventListener("click", function (e) {
      e.preventDefault();
      if (buy.classList.contains("is-off")) return; if (buy.classList.contains("is-dim")) { needAddress(); return; }
      var s = document.querySelector("[data-soon]"); if (s) s.hidden = false;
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

  // Colour choice: price, SKU, model and photo follow the chosen colour; the quote is worked out again.
  document.querySelectorAll(".pd-swatches [data-variant]").forEach(function (b) {
    b.addEventListener("click", function () {
      document.querySelectorAll(".pd-swatches [data-variant]").forEach(function (x) { x.classList.toggle("is-on", x === b); x.setAttribute("aria-pressed", x === b ? "true" : "false"); });
      var box = document.querySelector("[data-quote]"); if (box) box.dataset.variant = b.dataset.variant;
      var set = function (sel, v) { var el = document.querySelector(sel); if (el && v) el.textContent = v; };
      set("[data-colour-name]", b.dataset.vColour); set(".pd-bigprice [data-live-price]", b.dataset.vPrice); set("[data-sku]", b.dataset.vSku); showQty();
      var img = document.getElementById("pd-main-img"); if (img && b.dataset.vPhoto) img.src = b.dataset.vPhoto;
      var qf = document.querySelector("[data-quote-form]"), addr = document.getElementById("pd-address");
      if (qf && addr && addr.value.trim().length > 5) { if (qf.requestSubmit) qf.requestSubmit(); else qf.dispatchEvent(new Event("submit", { cancelable: true })); }
    });
  });

  // ---------------- Cart (kept in this browser; prices are always worked out on the server) ----------------
  var CART = "fatehShopCart";
  function cartGet() { try { var c = JSON.parse(localStorage.getItem(CART) || "[]"); return Array.isArray(c) ? c : []; } catch (e) { return []; } }
  function cartSet(c) { try { localStorage.setItem(CART, JSON.stringify(c)); } catch (e) {} cartPill(); }
  function cartPill() {
    var n = cartGet().reduce(function (t, x) { return t + (x.qty || 1); }, 0), el = document.querySelector("[data-cart-pill]");
    var hc = document.querySelector("[data-cart-count]"); if (hc) { hc.hidden = !n; hc.textContent = n > 9 ? "9+" : n; }
    if (!n || document.querySelector("[data-cart-page]")) { if (el) el.hidden = true; return; }
    if (!el) { el = document.createElement("a"); el.className = "cart-pill"; el.setAttribute("data-cart-pill", ""); el.href = SHOP + "cart.html"; document.body.appendChild(el); }
    el.hidden = false; el.textContent = "Cart (" + n + ")";
  }
  cartPill();

  var addBtn = document.querySelector("[data-add-cart]");
  if (addBtn) addBtn.addEventListener("click", function () {
    var pm = document.querySelector("[data-product]"), box = document.querySelector("[data-quote]");
    if (!pm || (addBtn.dataset.off === "1")) return;
    var v = box ? box.dataset.variant || "" : "", c = cartGet(), cn = document.querySelector("[data-colour-name]");
    var img = document.getElementById("pd-main-img"), price = document.querySelector(".pd-bigprice [data-live-price]");
    var adds = pickedAddons(), addNames = Array.prototype.map.call(document.querySelectorAll("[data-addon]:checked"), function (x) { return x.dataset.name; });
    var hit = c.filter(function (x) { return x.product === pm.dataset.product && (x.variant || "") === v && (x.addons || []).join() === adds.join(); })[0];
    var had = hit ? hit.qty || 1 : 0, now = Math.min(MAX_QTY, had + qty);
    if (hit) hit.qty = now;
    else c.push({ product: pm.dataset.product, variant: v, qty: now, addons: adds, addonNames: addNames, name: pm.dataset.name, colour: v && cn ? cn.textContent : "", price: price ? price.textContent : pm.dataset.price, img: img ? img.src : (pm.dataset.img || "") });
    cartSet(c);
    addBtn.classList.add("is-added");
    addBtn.innerHTML = (now - had < qty ? "Cart has the maximum of " + MAX_QTY : "Added" + (qty > 1 ? " " + qty : "") + " ✓") + " <a href='" + SHOP + "cart.html'>View cart</a>";
  });

  var cp = document.querySelector("[data-cart-page]");
  if (cp) (function () {
    var wrap = cp.querySelector("[data-cart-wrap]"), empty = cp.querySelector("[data-cart-empty]"), list = cp.querySelector("[data-cart-items]");
    var af = cp.querySelector("[data-cart-addr]"), msg = cp.querySelector("[data-cart-msg]"), sum = cp.querySelector("[data-cart-sum]");
    var buy = cp.querySelector("[data-cart-buy]"), co = cp.querySelector("[data-cart-co]");
    var addr = af.querySelector("input[name=address]"), latIn = af.querySelector("input[name=lat]"), lngIn = af.querySelector("input[name=lng]");
    var testMode = new URLSearchParams(location.search).get("test") === "1", live = cp.dataset.live === "1" || testMode, quoted = false;
    function esc(t) { return String(t || "").replace(/[&<>"']/g, function (ch) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[ch]; }); }
    function items() { return cartGet().map(function (x) { return { product: x.product, variant: x.variant || "", qty: x.qty || 1, addons: x.addons || [] }; }); }
    var promoIn = cp.querySelector("[data-promo]"), promoMsg = cp.querySelector("[data-promo-msg]");
    function promo() { return promoIn ? promoIn.value.trim() : ""; }
    if (promoIn) cp.querySelector("[data-promo-apply]").addEventListener("click", function () { if (addr.value.trim().length > 5) quote(); else promoMsg.textContent = "Enter your address first, then apply the code."; });
    if (promoIn) promoIn.addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); cp.querySelector("[data-promo-apply]").click(); } });
    function stale() { quoted = false; sum.hidden = true; buy.classList.add("is-dim"); buy.setAttribute("aria-disabled", "true"); co.hidden = true; buy.hidden = false; }
    function draw() {
      var c = cartGet();
      empty.hidden = c.length > 0; wrap.hidden = !c.length;
      list.innerHTML = c.map(function (x, i) {
        return "<div class='cart-row'>" + (x.img ? "<img src='" + esc(x.img) + "' alt=''>" : "<span class='ci-noimg'></span>") +
          "<div class='ci-info'><div class='ci-name'><a href='" + SHOP + esc(x.product) + ".html'>" + esc(x.name) + "</a></div>" +
          "<div class='ci-sub'>" + (x.colour ? "Colour: " + esc(x.colour) + " · " : "") + esc(x.price) + " each + installation</div>" +
          ((x.addonNames || []).length ? "<div class='ci-sub'>Add-ons: " + esc(x.addonNames.join(", ")) + "</div>" : "") +
          "<div class='cart-lab' data-lab='" + esc(x.product) + "'></div>" +
          "<div class='cart-qty'><button type='button' data-q='-' data-i='" + i + "' aria-label='One less'>−</button><b>" + (x.qty || 1) + "</b>" +
          "<button type='button' data-q='+' data-i='" + i + "' aria-label='One more'>+</button><button type='button' class='ci-rm' data-q='x' data-i='" + i + "'>Remove</button></div></div></div>";
      }).join("");
    }
    list.addEventListener("click", function (e) {
      var b = e.target.closest("[data-q]"); if (!b) return;
      var c = cartGet(), i = +b.dataset.i; if (!c[i]) return;
      if (b.dataset.q === "+") c[i].qty = Math.min(5, (c[i].qty || 1) + 1);
      if (b.dataset.q === "-") c[i].qty = Math.max(1, (c[i].qty || 1) - 1);
      if (b.dataset.q === "x") c.splice(i, 1);
      cartSet(c); draw(); stale();
      if (c.length && addr.value.trim().length > 5) quote();
    });
    function quote() {
      var a = addr.value.trim(); if (a.length < 6) { msg.textContent = "Please choose your address from the list, or type your street address and city."; return; }
      msg.textContent = "Checking your address…"; stale();
      fetch(API + "cart-quote.php", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ items: items(), promo: promo(), address: a, lat: latIn.value || null, lng: lngIn.value || null }) })
        .then(function (r) { return r.json(); }).then(function (d) {
          if (!d.ok) {
            if (d.gone) { cartSet(cartGet().filter(function (x) { return x.product !== d.gone; })); draw(); }
            msg.innerHTML = esc(d.error || "Something went wrong. Please call 647-980-9211.") + (d.far ? " <a href='https://wa.me/16479809211' target='_blank' rel='noopener'>Message us on WhatsApp</a>" : "");
            return;
          }
          var set = function (k, v) { var el = sum.querySelector('[data-c="' + k + '"]'); if (el) el.textContent = v; };
          set("product", money(d.product + (d.addons || 0))); set("install", money(d.install)); set("travel", d.travel ? money(d.travel) : "Free");
          var pr = d.promo || {}, prRow = sum.querySelector('[data-c-row="promo"]');
          if (prRow) { prRow.hidden = !pr.amount; if (pr.amount) { set("promo", "−" + money(pr.amount)); set("promo_note", "Promo " + pr.code + " (" + pr.pct + "% off products)"); } }
          if (promoMsg) promoMsg.textContent = !promo() ? "" : (pr.error ? pr.error : "Code applied." + (pr.excluded && pr.excluded.length ? " Not applied to: " + pr.excluded.join(", ") + "." : ""));
          set("hst", money(d.hst)); set("total", money(d.total));
          sum.querySelector('[data-c-row="discount"]').hidden = !d.discount;
          if (d.discount) { set("discount", "−" + money(d.discount)); set("discount_note", d.discount_note); }
          Object.keys(d.labour || {}).forEach(function (slug) {
            var l = d.labour[slug], el = list.querySelector('[data-lab="' + slug + '"]');
            if (el) el.textContent = "Installation " + labourText(l.steps, l.later);
          });
          sum.hidden = false; quoted = true;
          buy.classList.remove("is-dim"); buy.removeAttribute("aria-disabled");
          msg.textContent = "Here is your total for this address.";
        }).catch(function () { msg.textContent = "We couldn't check the address right now. Please call 647-980-9211."; });
    }
    af.addEventListener("submit", function (e) { e.preventDefault(); quote(); });
    addr.addEventListener("input", function () { latIn.value = ""; lngIn.value = ""; });
    var key = af.dataset.mapsKey;
    if (key) {
      window.fatehCartMaps = async function () {
        try {
          var lib = await google.maps.importLibrary("places");
          var el = new lib.PlaceAutocompleteElement({ includedRegionCodes: ["ca"], locationRestriction: { north: 44.15, south: 43.20, east: -78.95, west: -80.10 } });
          el.setAttribute("placeholder", "Start typing your address"); el.className = "pd-place";
          af.querySelector("[data-place-slot]").appendChild(el); addr.type = "hidden";
          el.addEventListener("gmp-select", async function (ev) {
            var place = ev.placePrediction.toPlace(); await place.fetchFields({ fields: ["formattedAddress", "location"] });
            addr.value = place.formattedAddress || ""; latIn.value = place.location ? place.location.lat().toFixed(6) : ""; lngIn.value = place.location ? place.location.lng().toFixed(6) : "";
            if (document.activeElement && document.activeElement.blur) document.activeElement.blur();
            quote();
          });
        } catch (err) { addr.type = "text"; }
      };
      var gs = document.createElement("script");
      gs.src = "https://maps.googleapis.com/maps/api/js?key=" + encodeURIComponent(key) + "&v=weekly&loading=async&callback=fatehCartMaps";
      gs.async = true; document.head.appendChild(gs);
    }
    var days = [], daySel = co.querySelector("select[name=date]"), winSel = co.querySelector("select[name=window]");
    function loadSlots() {
      fetch("/shop/api/slots.php", { cache: "no-store" }).then(function (r) { return r.json(); }).then(function (d) {
        if (!d.ok) { daySel.innerHTML = '<option value="">Call 647-980-9211 to book</option>'; return; }
        days = d.days.filter(function (x) { return x.windows.some(function (w) { return w.available; }); });
        daySel.innerHTML = '<option value="">Choose a day</option>' + days.map(function (x) {
          return '<option value="' + x.date + '">' + new Date(x.date + "T12:00:00").toLocaleDateString("en-CA", { weekday: "long", month: "short", day: "numeric" }) + "</option>";
        }).join("");
      }).catch(function () { daySel.innerHTML = '<option value="">Times not loading, please call 647-980-9211</option>'; });
    }
    daySel.addEventListener("change", function () {
      var day = days.filter(function (x) { return x.date === daySel.value; })[0];
      winSel.innerHTML = day ? '<option value="">Choose a time</option>' + day.windows.filter(function (w) { return w.available; }).map(function (w) { return '<option value="' + w.start + '">' + w.label + "</option>"; }).join("") : '<option value="">Pick a day first</option>';
    });
    buy.addEventListener("click", function (e) {
      e.preventDefault();
      if (!quoted) { needAddress(); return; }
      if (!live) { cp.querySelector("[data-cart-soon]").hidden = false; return; }
      if (testMode) co.querySelector("[data-co-test]").hidden = false;
      co.hidden = false; buy.hidden = true; if (!days.length) loadSlots(); co.scrollIntoView({ behavior: "smooth", block: "start" });
    });
    co.addEventListener("submit", function (e) {
      e.preventDefault();
      var m = co.querySelector("[data-co-msg]"), btn = co.querySelector("button[type=submit]");
      if (!co.querySelector("input[name=agree]").checked) { m.textContent = "Please agree to the cancellation & refund policy."; return; }
      var body = { items: items(), promo: promo(), address: addr.value.trim(), lat: latIn.value || null, lng: lngIn.value || null };
      new FormData(co).forEach(function (v, k) { body[k] = k === "agree" ? true : v; });
      btn.disabled = true; m.textContent = "Opening secure payment…";
      fetch(API + "checkout.php", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (d.ok && d.url) {
            var names = cartGet().map(function (x) { return (x.qty > 1 ? x.qty + " × " : "") + x.name; }).join(", ");
            try { sessionStorage.setItem("fatehShopPending", JSON.stringify({ order: d.order, name: names, date: new Date().toISOString().slice(0, 10) })); } catch (e2) {}
            location.href = d.url;
          } else { m.textContent = d.error || "Something went wrong. Please call 647-980-9211."; btn.disabled = false; }
        }).catch(function () { m.textContent = "Something went wrong. Please call 647-980-9211."; btn.disabled = false; });
    });
    draw();
  })();

  // ---------------- Add-ons (tick boxes set in the admin panel) and "out of stock" ----------------
  function pickedAddons() { return Array.prototype.map.call(document.querySelectorAll("[data-addon]:checked"), function (x) { return x.value; }); }
  function showAddons(list) {
    var box = document.querySelector("[data-quote]"); if (!box || document.querySelector("[data-addons]")) return;
    var wrap = document.createElement("div"); wrap.className = "pd-addons"; wrap.setAttribute("data-addons", "");
    wrap.innerHTML = "<p class='pd-addons-t'>Add to your installation <small>(optional)</small></p>" + list.map(function (a) {
      var id = String(a.id).replace(/[^a-z0-9-]/g, "");
      return "<label class='pd-addon'><input type='checkbox' data-addon value='" + id + "' data-name='" + String(a.name).replace(/[<>'"&]/g, "") + "'> <span>" + String(a.name).replace(/[<>&]/g, "") + "</span> <b>+" + dollars(a.price) + "</b></label>";
    }).join("") + "<p class='pd-addons-n'>Need another small part? We can supply it on site.</p>";
    var inst = box.querySelector(".pd-inst"); inst.parentNode.insertBefore(wrap, inst.nextSibling);
    wrap.addEventListener("change", function () { var qf2 = document.querySelector("[data-quote-form]"), a2 = document.getElementById("pd-address");
      if (qf2 && a2 && a2.value.trim().length > 5) { if (qf2.requestSubmit) qf2.requestSubmit(); else qf2.dispatchEvent(new Event("submit", { cancelable: true })); } });
  }
  function showOutOfStock(pm) {
    ["[data-qty-box]", "[data-add-cart]", "[data-buy]", "[data-quote]", "[data-checkout]"].forEach(function (sel) { var el = pm.querySelector(sel); if (el) el.hidden = true; });
    var pa = pm.querySelector(".pd-actions"); if (pa) pa.style.display = "none";
    var buy = pm.querySelector("[data-buy]"); if (!buy || pm.querySelector("[data-oos]")) return;
    var box = document.createElement("div"); box.className = "pd-oos"; box.setAttribute("data-oos", "");
    box.innerHTML = "<p class='pd-oos-t'>Currently out of stock</p><p>Enter your email and we'll let you know as soon as it's available.</p>" +
      "<form class='pd-oos-f'><input type='email' name='email' required placeholder='you@email.com' aria-label='Your email'><input name='website' class='pd-co-hp' tabindex='-1' autocomplete='off' aria-hidden='true'><button type='submit'>Notify me</button></form><p class='pd-oos-m' role='status'></p>";
    var anchor = pm.querySelector(".pd-actions") || buy; anchor.parentNode.insertBefore(box, anchor);
    box.querySelector("form").addEventListener("submit", function (e) {
      e.preventDefault(); var m = box.querySelector(".pd-oos-m"), fm = this;
      fetch(API + "notify.php", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ product: pm.dataset.product, email: fm.email.value.trim(), website: fm.website.value }) })
        .then(function (r) { return r.json(); }).then(function (d) { m.textContent = d.ok ? "Thanks! We'll email you when it's back." : (d.error || "Please try again."); if (d.ok) fm.hidden = true; })
        .catch(function () { m.textContent = "Please try again."; });
    });
  }

  // No "Check" button: the total is worked out as soon as an address is picked, or when a typed address is finished.
  ["[data-quote-form]", "[data-cart-addr]"].forEach(function (sel) {
    var f = document.querySelector(sel), inp = f && f.querySelector("input[name=address]");
    if (!inp) return;
    inp.addEventListener("change", function () { if (inp.type !== "hidden" && inp.value.trim().length > 5) { if (f.requestSubmit) f.requestSubmit(); else f.dispatchEvent(new Event("submit", { cancelable: true })); } });
  });
})();

// Buy pressed before an address: short message + jump to the address box
function needAddress() {
  var pl = document.querySelector(".pd-place") || document.getElementById("pd-address") || document.querySelector("[data-cart-addr]");
  var t = document.querySelector(".shop-toast");
  if (!t) { t = document.createElement("div"); t.className = "shop-toast"; t.setAttribute("role", "alert"); document.body.appendChild(t); }
  t.textContent = "Please enter your installation address first.";
  t.classList.add("is-on"); clearTimeout(needAddress.t); needAddress.t = setTimeout(function () { t.classList.remove("is-on"); }, 3500);
  if (pl) { pl.scrollIntoView({ behavior: "smooth", block: "center" }); setTimeout(function () { try { pl.focus(); } catch (e) {} }, 400); }
}

// Top slider (coverflow): random order on every visit with the categories mixed; the middle card is big,
// two smaller tilted cards on each side. Moves every 3 s; arrows, dots, swipe; clicking a side card brings it to the middle.
(function () {
  var s = document.querySelector("[data-slider]"); if (!s) return;
  var tr = s.querySelector("[data-sx-track]"), dotsBox = s.querySelector("[data-sx-dots]"), hold = false, cur = 0;
  var all = Array.prototype.slice.call(tr.children), byCat = {}, keys = [];
  all.forEach(function (el) { var k = el.dataset.cat || ""; if (!byCat[k]) { byCat[k] = []; keys.push(k); } byCat[k].push(el); });
  function mix(a) { for (var i = a.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)); var t = a[i]; a[i] = a[j]; a[j] = t; } return a; }
  keys.forEach(function (k) { mix(byCat[k]); }); mix(keys);
  var order = [], last = null;
  while (order.length < all.length) {
    keys.sort(function (a, b) { return byCat[b].length - byCat[a].length; });
    var k = keys.find(function (x) { return byCat[x].length && x !== last; }) || keys.find(function (x) { return byCat[x].length; });
    order.push(byCat[k].shift()); last = k;
  }
  order.forEach(function (el) { tr.appendChild(el); });
  var n = order.length;
  order.forEach(function (_, i) {
    var d = document.createElement("button"); d.type = "button"; d.setAttribute("aria-label", "Go to product " + (i + 1));
    d.addEventListener("click", function () { go(i); }); dotsBox.appendChild(d);
  });
  var dots = dotsBox.children;
  function go(i) {
    cur = (i + n) % n;
    order.forEach(function (el, j) {
      var d = j - cur; if (d > n / 2) d -= n; if (d < -n / 2) d += n;
      if (Math.abs(d) <= 2) el.setAttribute("data-pos", d); else el.removeAttribute("data-pos");
      el.setAttribute("aria-hidden", d === 0 ? "false" : "true"); el.tabIndex = d === 0 ? 0 : -1;
      var img = el.querySelector("img"); if (img && Math.abs(d) <= 3) img.loading = "eager";
    });
    for (var j = 0; j < dots.length; j++) dots[j].classList.toggle("is-on", j === cur);
  }
  s.querySelector("[data-sx-prev]").addEventListener("click", function () { go(cur - 1); });
  s.querySelector("[data-sx-next]").addEventListener("click", function () { go(cur + 1); });
  tr.addEventListener("click", function (e) {
    var card = e.target.closest(".sx-card"); if (!card) return;
    if (moved) { e.preventDefault(); moved = false; return; }
    var p = +card.getAttribute("data-pos"); if (p) { e.preventDefault(); go(cur + p); }
  }, true);
  var x0 = null, moved = false;
  tr.addEventListener("touchstart", function (e) { x0 = e.touches[0].clientX; moved = false; }, { passive: true });
  tr.addEventListener("touchmove", function (e) { if (x0 !== null && Math.abs(e.touches[0].clientX - x0) > 10) moved = true; }, { passive: true });
  tr.addEventListener("touchend", function (e) { if (x0 === null) return; var dx = e.changedTouches[0].clientX - x0; x0 = null; if (Math.abs(dx) > 40) go(cur + (dx < 0 ? 1 : -1)); });
  ["mouseenter", "touchstart", "focusin"].forEach(function (e) { s.addEventListener(e, function () { hold = true; }, { passive: true }); });
  ["mouseleave", "touchend", "focusout"].forEach(function (e) { s.addEventListener(e, function () { setTimeout(function () { hold = false; }, 2500); }, { passive: true }); });
  go(0);
  if (n > 1 && !(window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches))
    setInterval(function () { if (!hold && !document.hidden) go(cur + 1); }, 3000);
})();

// Shop home: live Google rating, count and newest 5-star reviews (same source as the main site).
(function () {
  var box = document.querySelector(".rv"); if (!box || !window.fetch) return;
  fetch("/api/google-reviews.php", { credentials: "omit" }).then(function (r) { return r.json(); }).then(function (d) {
    if (!d || !d.ok) return;
    var st = box.querySelector(".rv-score strong"); if (st && st.firstChild) st.firstChild.nodeValue = d.rating.toFixed(1) + " ";
    var sm = box.querySelector(".rv-score small"); if (sm) sm.textContent = d.count + " Google reviews for Fateh Plumbing & Electric";
    var list = d.reviews || [];
    box.querySelectorAll(".rv-card").forEach(function (c, i) {
      if (i >= list.length) return;
      c.querySelector("blockquote").textContent = list[i].text;
      c.querySelector("figcaption").innerHTML = "<b></b> · Google review"; c.querySelector("figcaption b").textContent = list[i].name;
    });
  }).catch(function () {});
})();
