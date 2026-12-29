// Change time, Return visit, New job and Book again (api/booking-action.php): day, time and price.
// The day and time picker works like the one on the owner booking page (src/pages/owner-booking.astro).
// It also shows the jobs already on the picked day, and tells the message preview which day and time was picked (form data-d / data-t).
(function () {
  var $ = function (id) { return document.getElementById(id); };
  var form = $("bf"); if (!form) return;
  var F = form.elements, err = $("ob-error"), dateIn = $("ob-date"), slotsEl = $("ob-slots"), note = $("ob-note"), jobsEl = $("ob-jobs");
  var picked = { date: "", start: "", custom: false }, jobs = [], known = false, labels = [], cust = null, t = new Date();
  function pad(n) { return String(n).padStart(2, "0"); }
  function iso(d) { return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate()); }
  function hm(m) { return pad(Math.floor(m / 60)) + ":" + pad(m % 60); }
  function mins(s) { return Number(s.slice(0, 2)) * 60 + Number(s.slice(3, 5)); }
  function fmt(m, full) { var h = Math.floor(m / 60) % 24, mm = m % 60; return (h % 12 || 12) + (mm || full ? ":" + pad(mm) : "") + " " + (h >= 12 ? "PM" : "AM"); }
  function dur(m) { var h = Math.floor(m / 60), r = m % 60; return (h ? h + (h === 1 ? " hr" : " hrs") : "") + (r ? (h ? " " : "") + r + " min" : ""); }
  function el(tag, cls, text) { var x = document.createElement(tag); if (cls) x.className = cls; if (text != null) x.textContent = text; return x; }

  // ---------- What was picked -> hidden fields and the message preview ----------
  // Written the same way as bk_when_parts() in _booking.php, because the preview must match the message that is sent
  function dayText(v) {
    var d = new Date(Number(v.slice(0, 4)), Number(v.slice(5, 7)) - 1, Number(v.slice(8, 10)));
    return ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"][d.getDay()] + ", " + ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"][d.getMonth()] + " " + d.getDate();
  }
  function timeText(s, e) {
    for (var i = 0; i < labels.length; i++) if (labels[i][0] === hm(s) && e - s === 120) return labels[i][1];
    return fmt(s, true) + "–" + fmt(e, true);
  }
  function range() { return !picked.start ? null : picked.custom ? [cust.s, cust.e] : [mins(picked.start), mins(picked.start) + 120]; }
  function overlaps(s, e) { return jobs.filter(function (j) { return j.busy && j.s < e && j.e > s; }); }
  function tell() {
    var r = range();
    F.date.value = picked.date; F.start.value = r && !picked.custom ? picked.start : "";
    F.custom_start.value = r && picked.custom ? hm(r[0]) : ""; F.custom_end.value = r && picked.custom ? hm(r[1]) : "";
    form.dataset.d = picked.date ? dayText(picked.date) : ""; form.dataset.t = r ? timeText(r[0], r[1]) : "";
    if (r) {
      err.textContent = "";
      var o = overlaps(r[0], r[1]), on = slotsEl.querySelector(".ob-slot.is-on"), busy = o.length || (on && on.classList.contains("is-busy"));
      note.className = "ob-note" + (busy ? " is-busy" : "");
      note.textContent = o.length ? "⚠️ Overlaps " + o.map(function (j) { return j.time + " " + j.name; }).join(" and ") + ". You can still book it." : busy ? "⚠️ This time is busy in the calendar. You can still book it." : !known ? "" : "✅ " + form.dataset.d + ", " + form.dataset.t + " is free.";
    }
    form.dispatchEvent(new Event("when"));
  }

  // ---------- Day -> time slots and the jobs already there ----------
  dateIn.min = iso(t);
  dateIn.addEventListener("change", function () {
    picked = { date: dateIn.value, start: "", custom: false }; cust = null; jobs = []; slotsEl.innerHTML = ""; jobsEl.hidden = true; note.className = "ob-note";
    tell();
    if (!picked.date) { note.textContent = "Pick a date to see the times and the jobs on that day."; return; }
    note.textContent = "Checking the calendar…";
    var asked = picked.date;
    fetch(form.dataset.day + "&date=" + asked, { cache: "no-store" }).then(function (r) { return r.json(); }).then(function (j) {
      if (picked.date !== asked) return;
      if (!j.ok) { note.textContent = j.error || "Could not load the times."; return; }
      labels = j.labels; jobs = j.jobs || []; known = !!j.jobs;
      var wins = j.windows.filter(function (w) { return !w.past; });
      note.textContent = wins.length ? "Tap a time. Busy ones can still be picked." : "No standard times left on this day. Use Custom.";
      wins.forEach(function (w) {
        var s = mins(w.start), o = overlaps(s, s + 120), b = el("button", "ob-slot" + (w.free ? "" : " is-busy"), w.label);
        b.type = "button"; b.dataset.start = w.start;
        if (!w.free) b.appendChild(el("small", "", "⚠️ " + (o.length ? o[0].name : "busy")));
        slotsEl.appendChild(b);
      });
      var c = el("button", "ob-slot ob-slot-custom", "Custom"); c.type = "button"; c.dataset.custom = "1"; c.appendChild(el("small", "", "pick any time"));
      slotsEl.appendChild(c);
      showJobs(j);
    }).catch(function () { if (picked.date === asked) note.textContent = "Network error. Pick the date again."; });
  });
  function showJobs(j) {
    jobsEl.innerHTML = ""; jobsEl.hidden = false;
    if (!j.jobs) { jobsEl.appendChild(el("strong", "", "The jobs on this day could not be loaded. Busy times are still marked.")); return; }
    jobsEl.appendChild(el("strong", "", j.jobs.length ? "Already on " + dayText(j.date) + ":" : "Nothing else on " + dayText(j.date) + "."));
    var ul = el("ul");
    j.jobs.forEach(function (x) {
      var li = el("li", x.busy ? (x.isNew ? "is-new" : "") : "is-free");
      li.appendChild(el("b", "", x.time + (x.isNew ? " · not confirmed yet" : ""))); li.appendChild(document.createTextNode(x.name)); ul.appendChild(li);
    });
    if (j.jobs.length) jobsEl.appendChild(ul);
  }
  function light(b) { slotsEl.querySelectorAll(".ob-slot").forEach(function (x) { x.classList.toggle("is-on", x === b); }); }
  slotsEl.addEventListener("click", function (e) {
    var b = e.target.closest(".ob-slot"); if (!b) return;
    if (b.dataset.custom) { openPop(); return; }
    light(b); picked.custom = false; picked.start = b.dataset.start; tell();
  });

  // ---------- Custom time: scroll wheels ----------
  var STEP = 15, ROW = 40, DAY_START = 360, DAY_END = 1380, draft = null, endTouched = false, quiet = false;
  var pop = $("ob-pop"), wS = $("ob-w-start"), wE = $("ob-w-end"), durEl = $("ob-dur"), okBtn = $("ob-pop-ok");
  function earliest() {
    if (picked.date !== iso(new Date())) return DAY_START;
    var n = new Date(); return Math.max(DAY_START, Math.ceil((n.getHours() * 60 + n.getMinutes() + 1) / STEP) * STEP);
  }
  function fill(w, from, to) {
    var h = '<div class="ob-wpad"></div>';
    for (var m = from; m <= to; m += STEP) h += '<div class="ob-witem" data-m="' + m + '">' + fmt(m) + "</div>";
    w.innerHTML = h + '<div class="ob-wpad"></div>'; w.dataset.from = from; w.dataset.to = to;
  }
  function goTo(w, m, smooth) {
    quiet = true; w.scrollTo({ top: ((m - Number(w.dataset.from)) / STEP) * ROW, behavior: smooth ? "smooth" : "auto" });
    setTimeout(function () { quiet = false; }, smooth ? 400 : 50);
  }
  function showDur() {
    [[wS, draft.s], [wE, draft.e]].forEach(function (p) { p[0].querySelectorAll(".ob-witem").forEach(function (x) { x.classList.toggle("is-on", Number(x.dataset.m) === p[1]); }); });
    var ok = draft.e > draft.s;
    durEl.textContent = ok ? fmt(draft.s) + " – " + fmt(draft.e) + " · " + dur(draft.e - draft.s) : "End must be after start";
    durEl.classList.toggle("is-bad", !ok); okBtn.disabled = !ok;
  }
  function onScroll(w, isEnd) {
    var timer;
    w.addEventListener("scroll", function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        var m = Math.min(Number(w.dataset.from) + Math.round(w.scrollTop / ROW) * STEP, Number(w.dataset.to));
        if (isEnd) { if (!quiet) endTouched = true; draft.e = m; }
        else { draft.s = m; if (!endTouched) { draft.e = Math.min(m + 120, DAY_END + 45); goTo(wE, draft.e, true); } }
        showDur();
      }, 90);
    });
    w.addEventListener("click", function (e) {
      var it = e.target.closest(".ob-witem"); if (!it) return;
      if (isEnd) endTouched = true;
      w.scrollTo({ top: ((Number(it.dataset.m) - Number(w.dataset.from)) / STEP) * ROW, behavior: "smooth" });
    });
  }
  onScroll(wS, false); onScroll(wE, true);
  function openPop() {
    var first = earliest();
    if (first > DAY_END) { note.textContent = "Too late today. Pick another date."; return; }
    fill(wS, first, DAY_END); fill(wE, first + STEP, DAY_END + 45);
    draft = cust && cust.s >= first ? { s: cust.s, e: cust.e } : { s: Math.max(first, 960), e: 0 };
    if (!draft.e) draft.e = Math.min(draft.s + 120, DAY_END + 45);
    endTouched = !!(cust && cust.e - cust.s !== 120);
    pop.hidden = false; document.body.classList.add("ob-noscroll");
    requestAnimationFrame(function () { goTo(wS, draft.s); goTo(wE, draft.e); showDur(); });
  }
  function closePop() { pop.hidden = true; document.body.classList.remove("ob-noscroll"); }
  $("ob-pop-cancel").addEventListener("click", closePop);
  pop.addEventListener("click", function (e) { if (e.target === pop) closePop(); });
  okBtn.addEventListener("click", function () {
    closePop(); cust = { s: draft.s, e: draft.e }; picked.custom = true; picked.start = "custom";
    var c = slotsEl.querySelector(".ob-slot-custom"); light(c);
    c.textContent = fmt(cust.s) + " – " + fmt(cust.e); c.appendChild(el("small", "", "custom · " + dur(cust.e - cust.s) + " · tap to change"));
    tell();
  });

  // ---------- Month calendar on wide screens (phones keep their own date picker) ----------
  var cal = $("ob-cal"), wide = window.matchMedia("(min-width: 900px)"), view = new Date(t.getFullYear(), t.getMonth(), 1);
  function drawCal() {
    var days = new Date(view.getFullYear(), view.getMonth() + 1, 0).getDate(), today = iso(t);
    var h = '<div class="ob-cal-head"><button type="button" data-nav="-1" aria-label="Previous month">‹</button><strong>' + view.toLocaleString("en-CA", { month: "long", year: "numeric" }) +
      '</strong><button type="button" data-nav="1" aria-label="Next month">›</button></div><div class="ob-cal-grid">';
    ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"].forEach(function (d) { h += '<span class="ob-cal-dow">' + d + "</span>"; });
    for (var i = 0; i < view.getDay(); i++) h += "<span></span>";
    for (var d = 1; d <= days; d++) {
      var v = iso(new Date(view.getFullYear(), view.getMonth(), d));
      h += '<button type="button" data-day="' + v + '"' + (v < today ? " disabled" : "") + ' class="' + (v === today ? "is-today " : "") + (v === dateIn.value ? "is-on" : "") + '">' + d + "</button>";
    }
    cal.innerHTML = h + "</div>";
  }
  cal.addEventListener("click", function (e) {
    var b = e.target.closest("button"); if (!b || b.disabled) return;
    if (b.dataset.nav) { view.setMonth(view.getMonth() + Number(b.dataset.nav)); drawCal(); return; }
    dateIn.value = b.dataset.day; drawCal(); dateIn.dispatchEvent(new Event("change"));
  });
  function applyWide() { cal.hidden = !wide.matches; dateIn.closest(".ob-field").hidden = wide.matches; if (wide.matches) drawCal(); }
  (wide.addEventListener ? wide.addEventListener("change", applyWide) : wide.addListener(applyWide)); applyWide();

  // ---------- Price: the first tap selects the whole number ----------
  var priceIn = F.price, fresh = false;
  if (priceIn) {
    var all = function () { priceIn.setSelectionRange(0, priceIn.value.length); };
    priceIn.addEventListener("focus", function () { fresh = true; setTimeout(all, 0); });
    priceIn.addEventListener("click", function () { if (fresh) { fresh = false; all(); } });
    priceIn.addEventListener("blur", function () { fresh = false; if (!priceIn.value.trim()) { priceIn.value = priceIn.dataset.def; form.dispatchEvent(new Event("when")); } });
  }

  // ---------- New job: "Other…" opens a box to type the service ----------
  var svc = $("ob-service");
  function other(focus) { var on = svc.value === "other"; $("ob-service-other").hidden = !on; if (on && focus) F.service_other.focus(); }
  function noService() { return !svc ? "" : !svc.value ? "Choose a service first." : svc.value === "other" && !F.service_other.value.trim() ? "Type the service first." : ""; }
  if (svc) svc.addEventListener("change", function () { other(true); if (!noService()) err.textContent = ""; });

  // ---------- Sending the form ----------
  // "Return" on the keyboard must not send anything: only a button press does
  form.addEventListener("keydown", function (e) { if (e.key === "Enter" && e.target.tagName === "INPUT") { e.preventDefault(); e.target.blur(); } });
  form.addEventListener("submit", function (e) {
    var bad = !picked.date ? "Pick a date first." : !picked.start ? "Pick a time first." : noService() ? noService() : form.dataset.badprice ? "Check the price. It must be a number, like 120." : "";
    err.textContent = bad;
    if (bad) { e.preventDefault(); return; }
    form.querySelectorAll("button").forEach(function (b) { b.disabled = true; });
  });
  window.addEventListener("pageshow", function () { form.querySelectorAll("button:not([data-day])").forEach(function (b) { b.disabled = false; }); if (F.go) F.go.value = ""; if (svc) other(false); tell(); });
})();
