(function () {
  // Filters + search on /shop.html
  var grid = document.querySelector(".shop-grid");
  var filters = document.querySelectorAll(".shop-filters button");
  var empty = document.querySelector(".shop-empty");
  var q = (new URLSearchParams(location.search).get("q") || "").trim().toLowerCase();
  function apply(cat) {
    if (!grid) return;
    var shown = 0;
    grid.querySelectorAll(".shop-card").forEach(function (c) {
      var ok = (cat === "all" || c.dataset.dept === cat) && (!q || (c.dataset.name || "").indexOf(q) > -1);
      c.hidden = !ok; if (ok) shown++;
    });
    if (empty) empty.hidden = shown > 0;
  }
  filters.forEach(function (b) {
    b.addEventListener("click", function () {
      filters.forEach(function (x) { x.classList.toggle("is-on", x === b); });
      apply(b.dataset.filter);
    });
  });
  var heading = document.getElementById("prod-h");
  var input = document.getElementById("shop-q");
  function setQ(v) {
    q = (v || "").trim().toLowerCase();
    if (heading) heading.textContent = q ? 'Results for "' + v.trim() + '"' : heading.dataset.default;
    var on = document.querySelector(".shop-filters .is-on");
    apply(on ? on.dataset.filter : "all");
  }
  if (input) input.value = new URLSearchParams(location.search).get("q") || "";
  if (heading && grid && input) {
    // On the shop page, results filter as you type.
    input.addEventListener("input", function () { setQ(input.value); });
    input.form.addEventListener("submit", function (e) { e.preventDefault(); setQ(input.value); if (heading) heading.scrollIntoView({ behavior: "smooth", block: "start" }); });
  }
  if (filters.length) setQ(input ? input.value : "");

  // Product page: gallery, tabs, copy link, recently viewed
  document.querySelectorAll(".pd-thumbs button").forEach(function (b) {
    b.addEventListener("click", function () {
      var m = document.getElementById("pd-main-img");
      if (m) m.src = b.dataset.src;
      document.querySelectorAll(".pd-thumbs button").forEach(function (x) { x.classList.toggle("is-on", x === b); });
    });
  });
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
  var copy = document.querySelector(".pd-copy");
  if (copy) copy.addEventListener("click", function () {
    var url = copy.dataset.url;
    if (navigator.share && /Mobi/i.test(navigator.userAgent)) { navigator.share({ url: url }).catch(function () {}); return; }
    (navigator.clipboard ? navigator.clipboard.writeText(url) : Promise.reject()).then(function () { copy.textContent = "Link copied"; }, function () { prompt("Copy this link:", url); });
  });
  var main = document.querySelector("[data-product]");
  if (main) {
    var key = "fatehShopRecent", list = [];
    try { list = JSON.parse(localStorage.getItem(key) || "[]"); } catch (e) {}
    var me = { slug: main.dataset.product, name: main.dataset.name, total: main.dataset.total };
    var others = list.filter(function (x) { return x && x.slug !== me.slug; }).slice(0, 4);
    if (others.length) {
      var box = document.querySelector("#recently-viewed .shop-recent");
      others.forEach(function (x) {
        var a = document.createElement("a");
        a.href = "/shop/" + x.slug + ".html";
        var n = document.createElement("span"); n.textContent = x.name;
        var s = document.createElement("strong"); s.textContent = x.total + " installed";
        a.appendChild(n); a.appendChild(s); box.appendChild(a);
      });
      document.getElementById("recently-viewed").hidden = false;
    }
    try { localStorage.setItem(key, JSON.stringify([me].concat(others).slice(0, 8))); } catch (e) {}
  }
})();
