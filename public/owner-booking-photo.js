// Owner booking page only: reads a WhatsApp screenshot, or a message that was copied and pasted, and gives back the booking details.
// The photo is read on the phone / computer itself (Tesseract, free, no key). It is never uploaded or saved.
// ObPhoto.read(file, progress) -> { lines, width, height }
// ObPhoto.parse([{ paste: text }], now) -> the same, from a pasted message: same rules, no picture reading
// ObPhoto.parse(pages, now)    -> { name, phone, email, street, unit, city, postal, guesses, date, start, end, text, left, found, check: {field: why} }
//   text = only what the job is, from the customer's own messages; left = their other lines (greetings, times, side talk); guesses = other bits that may be the address (used only if Google knows them)
// ObPhoto.pick(places, want)   -> the Google places that fit the read address, best first (one = sure, several = he chooses)
(function (root) {
  "use strict";
  var OCR = root.OB_OCR || {
    script: "https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist/tesseract.min.js",
    integrity: "sha384-GJqSu7vueQ9qN0E9yLPb3Wtpd7OrgK8KmYzC8T1IysG1bcvxvIO4qtYR/D3A991F",
    workerPath: "https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist/worker.min.js",
    corePath: "https://cdn.jsdelivr.net/npm/tesseract.js-core@5.1.1",
    langPath: "https://cdn.jsdelivr.net/npm/@tesseract.js-data/eng@1.0.0/4.0.0_best_int"
  };
  var OWN_PHONES = ["6479809211", "3435120411"], OWN_EMAIL = /@fatehplumelec\.com$|^fatehplumelec@/i;
  var CITIES = ["Brampton", "Mississauga", "Caledon East", "Caledon", "Bolton", "Vaughan", "Woodbridge", "Maple", "Concord", "Kleinburg", "Thornhill", "Etobicoke",
    "North York", "Scarborough", "East York", "Toronto", "Oakville", "Burlington", "Milton", "Georgetown", "Halton Hills", "Acton", "Orangeville", "Richmond Hill", "Markham",
    "Unionville", "Stouffville", "Aurora", "Newmarket", "King City", "Nobleton", "Pickering", "Ajax", "Whitby", "Oshawa", "Hamilton", "Guelph", "Cambridge", "Kitchener", "Waterloo", "Barrie", "Bradford", "Alliston", "Tottenham"];
  var TYPES = "street|st|road|rd|drive|dr|avenue|ave|av|boulevard|blvd|crescent|cres|crsnt|cr|court|crt|ct|lane|ln|way|place|pl|trail|trl|circle|cir|terrace|terr|ter|gate|heights|hts|parkway|pkwy|pky|square|sq|grove|hill|path|close|line|sideroad|highway|hwy|row|run|gardens|gdns|manor|mews|common|park|ridge|point|landing|hollow|view|green";

  // ---------- Reading the photo ----------
  function loadScript() {
    if (root.Tesseract) return Promise.resolve();
    return new Promise(function (ok, bad) {
      var s = document.createElement("script");
      s.src = OCR.script; if (OCR.integrity) { s.integrity = OCR.integrity; s.crossOrigin = "anonymous"; }
      s.onload = ok; s.onerror = function () { s.remove(); bad(new Error("The photo reader could not load. Check the internet and try again.")); };
      document.head.appendChild(s);
    });
  }
  function toImage(file) {
    return new Promise(function (ok, bad) {
      var u = URL.createObjectURL(file), im = new Image();
      im.onload = function () { URL.revokeObjectURL(u); ok(im); };
      im.onerror = function () { URL.revokeObjectURL(u); bad(new Error("This photo could not be opened. Use a screenshot (PNG or JPG).")); };
      im.src = u;
    });
  }
  /** Grey copy at a size the reader likes: small pictures (computer screenshots) are made bigger, huge ones smaller. */
  function toCanvas(img) {
    var w = img.naturalWidth || img.width, h = img.naturalHeight || img.height, r = 1;
    if (w < 1000) r = Math.min(2.5, 1200 / w);
    if (w * r > 1600) r = 1600 / w;
    if (w * r * h * r > 12e6) r = Math.sqrt(12e6 / (w * h));
    var c = document.createElement("canvas"); c.width = Math.round(w * r); c.height = Math.round(h * r);
    var g = c.getContext("2d"); g.imageSmoothingQuality = "high"; g.drawImage(img, 0, 0, c.width, c.height);
    var d = g.getImageData(0, 0, c.width, c.height), p = d.data;
    for (var i = 0; i < p.length; i += 4) p[i] = p[i + 1] = p[i + 2] = p[i] * 0.3 + p[i + 1] * 0.59 + p[i + 2] * 0.11;
    g.putImageData(d, 0, 0);
    return c;
  }
  /** Where a solid top bar (like the green one in TELUS Business Connect) ends: one straight edge across the picture. 0 = none. */
  function barEnd(c) {
    if (c.height / c.width < 1.6) return 0;
    var from = Math.round(c.height * 0.07), n = Math.round(c.height * 0.1), d = c.getContext("2d").getImageData(0, from, c.width, n).data, best = 0, at = 0;
    for (var y = 0; y < n - 3; y++) {
      var hit = 0; for (var x = 0; x < c.width; x += 6) if (Math.abs(d[(y * c.width + x) * 4] - d[((y + 3) * c.width + x) * 4]) > 40) hit++;
      if (hit > best) { best = hit; at = y; }
    }
    return best > c.width / 6 * 0.75 ? from + at + 3 : 0;
  }
  function fromOcr(data, width, height) {
    return { width: width, height: height, lines: (data.lines || []).map(function (l) {
      return l.words.map(function (w) { return { t: w.text, c: w.confidence, x0: w.bbox.x0, y0: w.bbox.y0, x1: w.bbox.x1, y1: w.bbox.y1 }; });
    }) };
  }
  async function read(files, progress) {
    await loadScript();
    var done = 0, worker = await root.Tesseract.createWorker("eng", 1, {
      workerPath: OCR.workerPath, corePath: OCR.corePath, langPath: OCR.langPath,
      logger: function (m) { if (m.status === "recognizing text" && progress) progress(Math.round((done + m.progress) / files.length * 100)); }
    });
    try {
      var pages = [];
      await worker.setParameters({ tessedit_pageseg_mode: "3" });
      for (var i = 0; i < files.length; i++) {
        var c = toCanvas(await toImage(files[i]));
        var r = await worker.recognize(c);
        var page = fromOcr(r.data, c.width, c.height), y = barEnd(c);
        if (y) {                          // a message half hidden under the app's top bar is missed in the whole picture: read that strip again
          page.barY = y;
          var strip = document.createElement("canvas"); strip.width = c.width; strip.height = Math.round(c.height * 0.1);
          strip.getContext("2d").drawImage(c, 0, -y);
          var top = fromOcr((await worker.recognize(strip)).data, c.width, c.height).lines;
          var had = page.lines.filter(function (l) { return l.some(function (w) { return /[A-Za-z0-9]{2}/.test(w.t); }); });
          top.forEach(function (l) {
            l.forEach(function (w) { w.y0 += y; w.y1 += y; });
            if (l.length && l[0].y1 < y + strip.height * 0.6 && !had.some(function (h) { return h[0].y0 < l[0].y1 && h[0].y1 > l[0].y0; })) page.lines.push(l);
          });
        }
        pages.push(page); done++;
      }
      return pages;
    } finally { worker.terminate(); }
  }

  // ---------- Words -> clean message lines ----------
  function median(a) { a = a.slice().sort(function (x, y) { return x - y; }); return a.length ? a[Math.floor(a.length / 2)] : 0; }
  var CLOCK = /^\(?\d{1,2}[:.]\d{1,2}\s?([ap]\.?m\.?)?$/i, AMPM = /^[ap]\.?m\.?$/i;

  var DAYCHIP = /^(?:today|yesterday|(?:(?:mon|tues?|wed(?:nes)?|thu(?:rs)?|fri|sat(?:ur)?|sun)(?:day)?)?[,.]?\s*(?:(?:jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.? \d{1,2}|\d{1,2} (?:jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?)?(?:,? 20\d\d)?)$/i;

  /** One screenshot -> { head: "chat title", chips: [...], groups: [{ mine, lines: [{ text, words }] }] } */
  function clean(page) {
    var W = page.width, H = page.height, phoneShot = H / W > 1.6;
    var good = [];
    page.lines.forEach(function (ws) {
      var sure = ws.map(function (w, i) { return w.c >= 60 && /[A-Za-z0-9]/.test(w.t) ? i : -1; }).filter(function (i) { return i >= 0; });
      ws = ws.filter(function (w, i) {
        var t = w.t.trim(); if (!t) return false;
        if (t === "|" && w.c >= 80) { w.t = "I"; return true; }          // a thin capital I
        if (!/[A-Za-z0-9]/.test(t)) return /^[&:,.\-–@#?!]+$/.test(t) && w.c >= 60;
        // A word between two well-read words is kept even if the reader was unsure of it, so nothing goes missing from the middle
        return w.c >= 30 || i > sure[0] && i < sure[sure.length - 1];
      });
      if (ws.length) good.push(ws);
    });
    // The box where a new message is typed: it and everything under it is the app, not the chat
    var endY = Infinity;
    good.forEach(function (ws) {
      var t = ws.map(function (w) { return w.t; }).join(" ");
      if (ws[0].y0 > H * 0.6 && /^\W{0,3}(?:text from \W?\d|(?:type a |text |rcs |sms )?message\W{0,4}$|imessage\b.{0,4}$|sms\W{0,4}$)/i.test(t)) endY = Math.min(endY, ws[0].y0);
    });
    good = good.filter(function (ws) { return ws[0].y0 < endY; });
    // On a phone the chat fills the picture; a cut-out from a computer is measured by its own text
    var left = 0, span = W;
    if (!phoneShot && good.length) {
      left = Math.min.apply(null, good.map(function (ws) { return ws[0].x0; }));
      span = Math.max(1, Math.max.apply(null, good.map(function (ws) { return ws[ws.length - 1].x1; })) - left);
    }
    var hts = []; good.forEach(function (ws) { ws.forEach(function (w) { if (w.c >= 80 && w.t.length > 1) hts.push(w.y1 - w.y0); }); });
    var hh = median(hts) || 40, out = { head: "", headConf: 0, chips: [], groups: [] }, prev = null;
    good.sort(function (a, b) { return a[0].y0 - b[0].y0; });
    good.forEach(function (ws) {
      var y0 = Math.min.apply(null, ws.map(function (w) { return w.y0; })), y1 = Math.max.apply(null, ws.map(function (w) { return w.y1; }));
      // Top bar of the phone: clock, battery, then the chat's title
      if (phoneShot && (page.barY ? y1 <= page.barY + 4 : y1 < H * 0.135)) {
        if (y0 > H * 0.055) {
          var hw = ws.filter(function (w) { return w.x0 > W * 0.12 && w.x0 < W * 0.7 && w.c >= 50; });
          var ht = hw.map(function (w) { return w.t; }).join(" ").replace(/^[^+\w@(]+/, "").trim();
          if (ht.length > out.head.length && !/^(online|last seen|typing|tap here)/i.test(ht)) { out.head = ht; out.headConf = Math.min.apply(null, hw.map(function (w) { return w.c; })); }
        }
        return;
      }
      // A clock or day in the middle of the chat ("9:14 AM", "Sat, Dec 26, 9:14 AM") belongs to the app
      var line = ws.map(function (w) { return w.t; }).join(" ").trim(), lx0 = ws[0].x0, lmid = (lx0 + ws[ws.length - 1].x1) / 2;
      if (Math.abs(lmid - left - span / 2) < span * 0.07 && lx0 - left > span * 0.24) {
        var cl = line.match(/^(.*?)[\s,]*(?:\bat\s+)?\d{1,2}[:.]\d{1,2}\s?(?:[ap]\.?m\.?)?\W{0,2}$/i);
        if (cl && (!cl[1] || DAYCHIP.test(cl[1]))) { if (cl[1]) out.chips.push(cl[1].toLowerCase()); prev = null; return; }
        if (DAYCHIP.test(line)) { out.chips.push(line.toLowerCase()); prev = null; return; }
      }
      // Small clock at the end of a bubble (2:27 PM) is not part of the message
      var n = ws.length, hadClock = false;
      for (var k = 0; k < n; k++) {       // a small clock with only marks read after it: cut from there
        if ((/^\W?\d{1,2}[:.]\d{1,2}(\s?[ap]m)?\W?$/i.test(ws[k].t) || /^\d{3,4}$/.test(ws[k].t) && ws[k + 1] && AMPM.test(ws[k + 1].t)) && (ws[k].y1 - ws[k].y0) < hh * 0.85 && ws[k].x0 > W * 0.25 &&
            ws.slice(k + 1).every(function (w) { return AMPM.test(w.t) || w.t.length <= 3 || w.c < 40; })) { ws = ws.slice(0, k); n = ws.length; hadClock = true; break; }
      }
      if (hadClock && ws.every(function (w) { return w.t.length < 2 || w.c < 40; })) return;
      while (n) {
        var last = ws[n - 1], two = AMPM.test(last.t) && n > 1 && CLOCK.test(ws[n - 2].t) ? 2 : 1, t = ws[n - two];
        var isClock = CLOCK.test(t.t) || (two === 1 && /^\d{1,2}[:.]\d{2}[ap]m\W{0,3}$/i.test(t.t));
        if (isClock && (t.y1 - t.y0) < hh * 0.85 && t.x0 > W * 0.25) { ws = ws.slice(0, n - two); n = ws.length; continue; }
        if (n > 1 && last.t.length <= 3 && (last.y1 - last.y0) < hh * 0.75 && (CLOCK.test(ws[n - 2].t) || AMPM.test(ws[n - 2].t))) { ws = ws.slice(0, n - 1); n--; continue; }
        // read ticks / emoji bits after or instead of the clock
        if (last.c < 60 && last.t.replace(/[^A-Za-z0-9]/g, "").length < 2) { ws = ws.slice(0, n - 1); n--; continue; }
        break;
      }
      // stray marks before the text (wallpaper seen as letters)
      while (ws.length > 1 && ws[0].c < 60 && ws[0].t.replace(/[^A-Za-z0-9]/g, "").length < 2) ws = ws.slice(1);
      if (!ws.length) return;
      var text = ws.map(function (w) { return w.t; }).join(" ").replace(/\s+([,.!?])(?=\s|$)/g, "$1").trim();
      if (!/[A-Za-z0-9]/.test(text)) return;
      if (ws.every(function (w) { return w.c < 55; })) return;                      // wallpaper noise
      if (text.length <= 3 && y1 - y0 < hh * 0.75 && ws[0].c < 80) return;          // reactions, icons
      var x0 = ws[0].x0;
      if (/^\d+ unread messages?$/i.test(text)) return;
      if (y0 > H * 0.8 && /^(message|type a message|my reply)\b.{0,6}$/i.test(text)) return;
      var mine = x0 - left > span * 0.2, conf = ws;
      if (!prev || y0 - prev.y1 > hh * 1.7 || prev.mine !== mine && y0 - prev.y1 > hh * 0.9) { prev = { mine: mine, lines: [] }; out.groups.push(prev); }
      prev.lines.push({ text: text, words: conf, x0: x0 }); prev.y1 = y1;
      prev.mine = Math.min.apply(null, prev.lines.map(function (l) { return l.x0; })) - left > span * 0.2;
    });
    return out;
  }

  // ---------- A pasted message ----------
  // Several messages copied together from WhatsApp: "[2:27 PM, 12/26/2026] Ravi Sample: text" or "[2026-12-26, 2:27:33 PM] Ravi Sample: text"
  var STAMP = /^\[([^\]]{6,40})\]\s*([^:]{1,60}):\s?(.*)$/, ME = /^(?:you|fateh\b.*)$/i;
  /** Pasted text -> the same shape clean() gives for a picture. A lone message is the customer's. */
  function fromPaste(text, now) {
    var out = { head: "", headConf: 100, chips: [], groups: [] }, g = null, y = 0;
    text = String(text).slice(0, 12000).replace(/[\u200b-\u200f\u202a-\u202e\u2060-\u2069\ufeff]/g, "").replace(/[\u00a0\u2007\u202f\t]/g, " ").replace(/[\u2010-\u2012]/g, "-").replace(/[\u2018\u2019]/g, "'").replace(/[\u201c\u201d]/g, '"').replace(/\r\n?|\u2028|\u2029/g, "\n");
    text.split("\n").forEach(function (l) {
      var st = l.trim().match(STAMP);
      if (st && /\d[:.]\d\d/.test(st[1])) {
        var who = st[2].replace(/^~\s?/, "").trim(), mine = ME.test(who), day = stampDay(st[1], now);
        if (!mine && !out.head) out.head = who;
        if (day) out.chips.push(day);
        g = { mine: mine, real: true, lines: [] }; out.groups.push(g); l = st[3];
      }
      l = l.replace(/[\u{1F000}-\u{1FAFF}\u{2600}-\u{27BF}\u{FE0F}\u{200D}\u{1F3FB}-\u{1F3FF}]/gu, " ").replace(/ +/g, " ").trim();
      if (!/[A-Za-z0-9]/.test(l)) return;
      if (!g) { g = { mine: false, real: true, lines: [] }; out.groups.push(g); }
      y += 60;
      var x = 0; g.lines.push({ text: l, x0: 0, words: l.split(" ").map(function (w) { var o = { t: w, c: 100, x0: x, x1: x + w.length * 20, y0: y, y1: y + 30 }; x = o.x1 + 10; return o; }) });
    });
    out.groups = out.groups.filter(function (q) { return q.lines.length; });
    return out;
  }
  /** Day of a copied message as "dec 26", so "tomorrow" counts from there. 5/1/2027 can be read two ways: the one that is not ahead of today and nearest to it. */
  function stampDay(t, now) {
    var m = t.match(/(\d{4})-(\d{1,2})-(\d{1,2})/), c = [];
    if (m) c.push([+m[2], +m[3], +m[1]]);
    else if ((m = t.match(/(\d{1,2})[\/.](\d{1,2})[\/.](\d{4}|\d{2})\b/))) { var yr = +m[3] < 100 ? 2000 + +m[3] : +m[3]; c.push([+m[1], +m[2], yr], [+m[2], +m[1], yr]); }
    c = c.filter(function (x) { return x[0] >= 1 && x[0] <= 12 && x[1] >= 1 && x[1] <= 31; }).map(function (x) { return { x: x, d: addDays(now, 1) - new Date(x[2], x[0] - 1, x[1]) }; }).filter(function (o) { return o.d > 0; }).sort(function (a, b) { return a.d - b.d; });
    return c.length ? MONTHS[c[0].x[0] - 1] + " " + c[0].x[1] : "";
  }

  // ---------- Fields ----------
  var LABELS = [
    ["name", /^(?:full|your|customer|client|first(?: and last)?)?\s*name$/i], ["phone", /^(?:phone|cell|mobile|contact|tel|telephone|ph|whatsapp)(?:\s*(?:number|no\.?|num|#|phone))?$/i],
    ["email", /^e-?\s?mail(?:\s*(?:address|id))?$/i], ["postal", /^(?:postal|zip)(?:\s*code)?$/i], ["city", /^(?:city|town)$/i], ["unit", /^(?:unit|apt|apartment|suite)(?:\s*(?:number|no\.?|#))?$/i],
    ["address", /^(?:(?:property|home|street|job|house|full|service|site|my)\s*)*(?:address|location)$/i],
    ["when", /^(?:preferred|best|available|availability|suitable)?\s*(?:day|date|time|timing|availability|when)?(?:\s*(?:and|&|\/|or)\s*(?:day|date|time))?s?$/i]
  ];
  function label(line) {
    var m = line.match(/^[^A-Za-z]{0,3}([A-Za-z][A-Za-z .\/&#-]{1,38}?)\s*[:;=]\s*(.*)$/), dash = false;
    if (!m) { m = line.match(/^([A-Za-z][A-Za-z ]{1,28}?)\s+[-–—]\s+(.*)$/); dash = true; }
    if (!m || /https?$/i.test(m[1])) return null;
    var k = m[1].trim(), f = "other";
    LABELS.some(function (l) { if (k && l[1].test(k)) { f = l[0]; return true; } return false; });
    if (dash && f === "other") return null;
    return { f: f, rest: m[2] };
  }
  function low(words, value) {        // lowest reading confidence among the words that make up this value
    var c = 100, v = value.toLowerCase().replace(/[^a-z0-9]/g, ""), parts = value.toLowerCase().split(/\s+/).map(function (x) { return x.replace(/[^a-z0-9]/g, ""); });
    words.forEach(function (w) { var t = w.t.toLowerCase().replace(/[^a-z0-9]/g, ""); if (t && (parts.indexOf(t) !== -1 || t.length > 3 && v.indexOf(t) !== -1)) c = Math.min(c, w.c); });
    return c;
  }
  var DIG = { O: "0", o: "0", Q: "0", D: "0", I: "1", l: "1", i: "1", "|": "1", S: "5", s: "5", B: "8", Z: "2", z: "2" }, LET = { "0": "O", "1": "I", "5": "S", "8": "B", "2": "Z", "6": "G" };
  function phones(t) {
    var out = [], m, re = /(?:\+?\s?1[\s.\-]*)?\(?(\d{3})\)?[\s.\-]*(\d{3})[\s.\-]*(\d{4})(?!\d)/g;
    while ((m = re.exec(t))) { var d = m[1] + m[2] + m[3]; if (/^[2-9]/.test(d) && !/\d/.test(t[m.index - 1] || "") && OWN_PHONES.indexOf(d) === -1) out.push(d); }
    return out;
  }
  function showPhone(d) { return d.slice(0, 3) + "-" + d.slice(3, 6) + "-" + d.slice(6); }
  var MAIL = /[A-Z0-9._%+\-]+\s?@\s?[A-Z0-9\-]+(?:\s?\.\s?[A-Z0-9\-]+)*\s?\.\s?(?:com|ca|net|org|edu|info|biz|io|me|co\.uk|co|in|on\.ca|live|us)\b/i;
  function postalIn(t, loose) {
    var m = t.match(/\b([A-Z]\d[A-Z])[\s\-]*(\d[A-Z]\d)\b/i); if (m) return { v: (m[1] + " " + m[2]).toUpperCase(), raw: m[0], sure: true };
    if (!loose) return null;
    var re = /\b([A-Z][0-9A-Z][0-9A-Z])[\s\-]?([0-9A-Z]{3})\b/gi, x;
    while ((x = re.exec(t))) {
      var s = (x[1] + x[2]).split(""), ok = /\d/.test(x[0]);
      s = s.map(function (ch, i) { if (i % 2) return /\d/.test(ch) ? ch : DIG[ch] || (ok = false, ch); return /[A-Z]/i.test(ch) ? ch : LET[ch] || (ok = false, ch); });
      if (ok) return { v: (s.slice(0, 3).join("") + " " + s.slice(3).join("")).toUpperCase(), raw: x[0], sure: false };
    }
    return null;
  }
  function esc(s) { return s.replace(/[.*+?^${}()|[\]\\]/g, "\\$&"); }
  function cityIn(t) {
    var hit = null, best = -1;
    CITIES.forEach(function (c) { var re = new RegExp("\\b" + esc(c).replace(/ /g, "\\s+") + "\\b(?!\\s+(?:" + TYPES + ")\\b)", "ig"), m; while ((m = re.exec(t))) if (m.index > best) { best = m.index; hit = c; } });
    return hit;
  }
  function splitAddress(raw) {
    var a = { street: "", unit: "", city: "", postal: "", postalSure: true }, t = " " + raw.replace(/\s+/g, " ").trim() + " ";
    var p = postalIn(t, true); if (p) { a.postal = p.v; a.postalSure = p.sure; t = t.replace(p.raw, " "); }
    a.city = cityIn(t) || "";
    if (a.city) t = t.replace(new RegExp("[,\\s]+" + esc(a.city).replace(/ /g, "\\s+") + "\\b(?!\\s+(?:" + TYPES + ")\\b)[\\s\\S]*$", "i"), " ");
    t = t.replace(/[,\s]+(?:ontario|ont\.?|on|canada)\b\.?(?=[,\s]|$)/ig, " ");
    var dash = t.match(/^\s*#?(\d{1,5})\s?-\s?(\d{1,6}[A-Z]?)\s+(?=[A-Z])/i); if (dash) { a.unit = dash[1]; t = " " + t.slice(t.indexOf("-") + 1); }   // 1205-30 Malta Ave
    var u = t.match(/[,\s]\(?((?:unit|apt\.?|apartment|suite|ste)\s*#?\s*[A-Z0-9\-]+|#\s?\d+[A-Z]?|(?:walkout |walk-out |lower |legal )?basement(?: (?:unit|apartment))?|(?:upper|lower|main) (?:level|floor|unit))\)?(?=[,\s])/i);
    if (u) { a.unit = u[1].trim(); t = t.replace(u[0], " "); }
    a.street = t.replace(/\s+/g, " ").replace(/^[\s,.\-]+|[\s,.\-]+$/g, "").trim();
    return a;
  }
  // What follows a number that is not a house number
  var NOTNUM = "am|pm|a\\.m|p\\.m|o'?clock|st|nd|rd|th|x|days?|hours?|hrs?|weeks?|months?|years?|yrs?|min(?:ute)?s?|inch(?:es)?|in|ft|feet|sq|people|persons?|kids|pieces?|pcs|toilets?|washrooms?|bathrooms?|bedrooms?|taps?|faucets?|sinks?|units?|floors?|levels?|storey|story|dollars?|bucks|cad|percent|or|and|to|of|for|more|times?|jan|feb|mar|apr|may|jun|jul|aug|sept?|oct|nov|dec|january|february|march|april|june|july|august|september|october|november|december";
  var STREET = new RegExp("\\b(?:\\d{1,5}-)?\\d{1,6}[A-Z]?[ ,]+(?!(?:" + NOTNUM + ")\\b)(?:[A-Z0-9][\\w'.\\-]*\\s+){1,4}?(?:" + TYPES + ")\\b\\.?(?:\\s+(?:north|south|east|west|[nsew])\\b)?", "i");

  function noContact(t) { return t.replace(/(?:\+?\s?1[\s.\-]*)?\(?\d{3}\)?[\s.\-]*\d{3}[\s.\-]*\d{4}(?!\d)/g, " ; ").replace(/\S+@\S+/g, " ; "); }
  /** Number + name without Drive / Court ("12 Maplewood"), line by line. Only possible addresses: Google has the last word. */
  function looseAddresses(groups) {
    var out = [], re = new RegExp("(?:^|[\\s,;:(\\-])((?:\\d{1,5}-)?\\d{1,6}[A-Z]?)[ ,]+(?!(?:" + NOTNUM + ")\\b)([A-Z][A-Z'.\\-]{2,}[^;!?]*)", "ig");
    groups.forEach(function (g) {
      var L = g.lines.map(function (l) {
        return noContact(l.text).replace(/\b\d{1,2}[:.]\d{2}\b/g, " ; ").trim();
      });
      L.forEach(function (t, i) {
        if (/(?:^|[\s;,\-])\d{1,6}[A-Z]?,?$/i.test(t) && L[i + 1]) t += " " + L[i + 1];      // the number ends one line, the street starts the next
        var m; re.lastIndex = 0;
        while ((m = re.exec(t))) {
          var a = splitAddress(m[1] + " " + m[2].split(/[.]\s|\b(?:my|phone|email|call|we|i|please|thanks?|and|is|tomorrow|today|between|after|before)\b/i)[0]);
          var w = a.street.split(" ").slice(0, 5); while (w.length > 5) w.pop();
          if (w.length > 1) { a.street = w.join(" "); out.push(a); }
          re.lastIndex = m.index + m[1].length + 1;
        }
      });
    });
    return out.slice(0, 4);
  }

  // ---------- Day and time ----------
  function iso(d) { return d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0"); }
  function addDays(d, n) { return new Date(d.getFullYear(), d.getMonth(), d.getDate() + n); }
  var DAYS = ["sun", "mon", "tue", "wed", "thu", "fri", "sat"], MONTHS = ["jan", "feb", "mar", "apr", "may", "jun", "jul", "aug", "sep", "oct", "nov", "dec"];
  var MON = "jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sept?(?:ember)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?";
  function tidy(t) { return t.toLowerCase().replace(/\bafter\s+noon\b/g, "afternoon").replace(/\b([ap])\s?\.\s?m\b\.?/g, "$1m").replace(/\btmrw?\b|\btomm?orr?ow\b|\btmw\b/g, "tomorrow").replace(/\s+/g, " "); }
  function denied(t, i) { return /(?:\bnot\b|n't\b|\bexcept\b|\bcannot\b|\bcant\b|\bno\b|\bbusy\b)[^.,;!?]{0,25}$/.test(t.slice(0, i)); }
  function findDates(t, base, now) {
    var hits = [], today = addDays(now, 0);
    function each(re, fn) { var m; while ((m = re.exec(t))) { if (denied(t, m.index)) continue; var r = fn(m); if (r) hits.push({ i: m.index, d: r[0], sure: r[1] !== false }); } }
    each(/\b(today|tonight|day after tomorrow|tomorrow)\b/g, function (m) { return [addDays(base, /^to(day|night)/.test(m[1]) ? 0 : m[1] === "tomorrow" ? 1 : 2)]; });
    each(/\b(?:(next|this|coming)\s+)?(sun|mon|tues?|wed(?:nes)?|thu(?:rs?)?|fri|sat(?:ur)?)(?:day)?\b/g, function (m) {
      if (m[2] === "sat" || m[2] === "sun" || m[2] === "wed") { if (!/day$/.test(m[0]) && !/\b(?:on|this|next|or|and)\s+$/.test(t.slice(0, m.index))) return null; }
      var n = (DAYS.indexOf(m[2].slice(0, 3)) - base.getDay() + 7) % 7; if (m[1] === "next" && n === 0) n = 7;
      return [addDays(base, n), m[1] !== "next"];
    });
    each(/\bweekend\b/g, function () { return [addDays(base, (6 - base.getDay() + 7) % 7), false]; });
    function dated(mon, day, y) {
      var mi = MONTHS.indexOf(mon.slice(0, 3)), dd = +day; if (mi < 0 || dd < 1 || dd > 31) return null;
      var d = new Date(y ? +y : now.getFullYear(), mi, dd); if (d.getMonth() !== mi) return null;
      if (!y && d < addDays(today, -60)) d = new Date(now.getFullYear() + 1, mi, dd);
      return [d];
    }
    each(new RegExp("\\b(" + MON + ")\\.?\\s+(\\d{1,2})(?:st|nd|rd|th)?\\b(?!\\s*(?::|[ap]m))(?:,?\\s+(20\\d\\d))?", "g"), function (m) { return dated(m[1], m[2], m[3]); });
    each(new RegExp("\\b(\\d{1,2})(?:st|nd|rd|th)?\\s+(?:of\\s+)?(" + MON + ")\\b(?:,?\\s+(20\\d\\d))?", "g"), function (m) { return dated(m[2], m[1], m[3]); });
    each(/\b(?:the |on )?(\d{1,2})(?:st|nd|rd|th)\b(?!\s+(?:of\s+)?(?:jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec|street|st|ave|line|floor|sideroad|side))/g, function (m) {
      if (+m[1] < 1 || +m[1] > 31 || new RegExp("(?:" + MON + ")\\.?\\s+$").test(t.slice(0, m.index))) return null;
      var d = new Date(now.getFullYear(), now.getMonth(), +m[1]); if (d < today) d = new Date(now.getFullYear(), now.getMonth() + 1, +m[1]);
      return [d, false];
    });
    hits.sort(function (a, b) { return a.i - b.i; });
    return hits;
  }
  function mins(h, m, ap, sure) {
    h = +h; m = +(m || 0); if (h > 23 || m > 59 || (ap && h > 12)) return null;
    if (ap === "pm" && h < 12) h += 12; if (ap === "am" && h === 12) h = 0;
    if (!ap && h >= 1 && h <= 7) h += 12;
    return h * 60 + m;
  }
  function findTime(t) {
    var m, re = /\b(between|from|btw)?\s*(\d{1,2})(?:[:.](\d{2}))?\s*(am|pm)?\s*(?:-|–|to|and|till|til|until)\s*(\d{1,2})(?:[:.](\d{2}))?\s*(am|pm)?\b/g;
    while ((m = re.exec(t))) {
      if (!m[7] && !m[4] && !m[1]) continue; if (denied(t, m.index)) continue;
      var e = mins(m[5], m[6], m[7]), s = mins(m[2], m[3], m[4] || (m[7] && +m[2] <= +m[5] && +m[5] !== 12 ? m[7] : ""));
      if (s !== null && e !== null && e > s && s >= 360) return { s: s, e: e, kind: "range", sure: !!m[7], i: m.index, raw: m[0].trim() };
    }
    re = /\b(?:(after|before|by|around|at|from|past|till|until|@)\s*)?(\d{1,2})(?:[:.](\d{2}))?\s*(am|pm|o'?clock)\b/g;
    while ((m = re.exec(t))) { if (denied(t, m.index)) continue; var r = one(m[1], m[2], m[3], /m$/.test(m[4]) ? m[4] : "", m); if (r) return r; }
    re = /\b(after|before|by|around|at)\s+(\d{1,2})(?:[:.](\d{2}))?(?![\d\w\-\/]|\s*(?:days?|hours?|hrs?|weeks?|min))/g;
    while ((m = re.exec(t))) { if (denied(t, m.index) || +m[2] > 12) continue; var q = one(m[1], m[2], m[3], "", m); if (q) { q.sure = false; return q; } }
    re = /(?:^|[\s(])(\d{1,2})(?:[:.](\d{2}))?\s?(?:-|–|to)\s?(\d{1,2})(?:[:.](\d{2}))?(?![\d\-\/]|\s*(?:days?|hours?|hrs?|weeks?|months?|years?|min|inch|in\b|ft|feet|people|pieces|pcs|x\b|"|%))/g;
    while ((m = re.exec(t))) {                                   // "10-12" with no AM / PM: used, but marked to check
      if (denied(t, m.index) || +m[1] > 12 || +m[3] > 12 || !+m[1] || !+m[3]) continue;
      var bs = mins(m[1], m[2], ""), be = mins(m[3], m[4], ""); if (be > bs && be - bs <= 480) return { s: bs, e: be, kind: "range", sure: false, i: m.index, raw: m[0].trim() };
    }
    var words = [[/\bmorning\b/, 540, 660], [/\b(?:at|around|12) noon\b/, 720, 840], [/\bafternoon\b/, 780, 900], [/\b(?:evening|tonight|after work)\b/, 1020, 1140]];
    for (var i = 0; i < words.length; i++) { m = t.match(words[i][0]); if (m && !/good\s$/.test(t.slice(0, m.index)) && !denied(t, m.index)) return { s: words[i][1], e: words[i][2], kind: "word", sure: true, i: m.index, raw: m[0] }; }
    return null;
    function one(pre, h, mm, ap, m) {
      var v = mins(h, mm, ap); if (v === null || v < 360 || v > 1380) return null;
      if (/before|by|till|until/.test(pre || "")) return { s: Math.max(360, v - 120), e: v, kind: "before", sure: true, i: m.index, raw: m[0].trim() };
      return { s: v, e: v + 120, kind: /after|past|from/.test(pre || "") ? "after" : "at", sure: true, i: m.index, raw: m[0].trim() };
    }
  }
  /** Picks the first day the customer named that has not passed. */
  function when(texts, base, now) {
    var time = null, dates = [];
    texts.forEach(function (t) { t = tidy(t.replace(STREET, function (x) { return x.replace(/\d+[a-z]?[ ,]+\D*$/i, " ; "); }));      // "at 12 Sample Court" is not 12 o'clock
      if (!time) time = findTime(t); if (!dates.length) dates = findDates(t, base, now); });
    var r = { date: "", start: null, end: null, raw: time ? time.raw : "", sure: true };
    var nowM = now.getHours() * 60 + now.getMinutes(), today = iso(now);
    if (time) { r.start = Math.ceil(time.s / 15) * 15; r.end = Math.max(r.start + 15, Math.floor(time.e / 15) * 15); r.sure = time.sure; }
    for (var i = 0; i < dates.length; i++) {
      var d = iso(dates[i].d); if (d < today) continue;
      if (d === today && time && r.start <= nowM) {
        var next = Math.ceil((nowM + 1) / 15) * 15;
        if ((time.kind === "after" || time.kind === "range" && next < r.end - 45) && next <= 20 * 60) { r.date = d; if (time.kind === "after") r.end = next + 120; r.start = next; break; }
        continue;
      }
      r.date = d; if (!dates[i].sure) r.sure = false; break;
    }
    return r;
  }

  // ---------- What the job is ----------
  /** "John Smith (text)" -> "John Smith"; a number, an @name or an app's own word is not a name. */
  function nameOnTop(head) {
    var t = head.replace(/^~\s?/, "").replace(/\((?:text|sms|call|mobile|cell|home|work|whatsapp)\).*$/i, "").replace(/[^\p{L}' .\-]+$/u, "").replace(/\s+/g, " ").trim();
    if (!/^\p{Lu}[\p{L}'.\-]+(?: \p{Lu}[\p{L}'.\-]*){0,3}$/u.test(t) || t.length < 3) return "";
    if (/\b(?:whatsapp|messages?|chats?|business|inbox|telus|connect|today|yesterday|unknown|customer|new|group|plumbing|plumber|electric(?:al)?|calls?|edit|back|search|info|contact|online)\b/i.test(t) || cityIn(t) === t) return "";
    return t;
  }
  // Words that say what the job is
  var JOB = new RegExp("\\b(?:leak\\w*|drip\\w*|clog\\w*|block(?:ed|age)|unclog\\w*|back(?:ed|ing|s)?[ -]?up|drain\\w*|pipes?|piping|taps?|faucets?|toilets?|flush\\w*|sinks?|showers?|(?:bath)?tubs?|bidets?|water|heaters?|tanks?|tankless|boilers?|furnace|pumps?|sump|sewer|sewage|" +
    "valves?|shut[ -]?offs?|hose|bibb?|dishwasher|washer|washing machine|dryer|laundry|fridge|stove|cooktop|range|oven|microwave|gas|lights?|lighting|lamps?|bulbs?|switch(?:es)?|dimmers?|outlets?|plugs?|sockets?|breakers?|panel|wires?|wiring|rewir\\w*|electric\\w*|power|circuit|fuses?|gfci|charger|ev|" +
    "fans?|chandeliers?|fixtures?|detectors?|alarm|thermostat|doorbell|install\\w*|replac\\w*|repair\\w*|fix(?:ed|ing|es)?|broken?|damaged?|crack\\w*|burst|froze\\w*|freez\\w*|flood\\w*|overflow\\w*|pressure|softener|osmosis|r\\.?o\\.? system|plumb\\w*|rough[ -]?in|renovat\\w*|reno|" +
    "vanity|garburator|disposal|humidifier|sprinklers?|backflow|backwater|caulk\\w*|noises?|smell\\w*|sparks?|sparking|tripp?(?:ed|ing|s)?|hook(?:ed|ing)?[ -]?up|not working|(?:does|do|did|is)(?:n'?t| not) (?:work|turn|flush|drain|open|close|heat)\\w*|stopped working|" +
    "pani|paani|nalka|tooti|bijli|batti|geyser|kharab)\\b", "i");
  // The same, but these also turn up in side talk ("can you change the time")
  var MAYBE = /\b(?:basement|kitchen|washroom|bathroom|powder room|garage|attic|ceiling|walls?|hot|cold|change|changed|move|remove|add|upgrade|connect|disconnect|seal|inspect\w*|permit|quote|estimate|issue|problem|handyman|work done|buzz(?:er)?|entry code|side door|lockbox)\b/i;
  // Goes with a job line of another message ("It started yesterday")
  var GOES = /\b(?:it|its|it's|they|them|this|that|these|those|one|both|started|since|years? old|new|model|brand|inch(?:es)?|photos?|pictures?|video|upstairs|downstairs|floor|level|room|outside|behind|under|above|below)\b/i;
  // His own lines asking for the details, and other talk that is never the job
  var ASKS = /\b(?:reply (?:here|back)|(?:these|your|the|following) (?:\w+ )?(?:details|info(?:rmation)?)|(?:send|share|provide|give|text|confirm|need|have)(?: me| us)? (?:(?:your|the|ur|my) )+(?:\w+ )?(?:name|address|email|phone|number|location|details|info(?:rmation)?|postal code|pictures?|photos?|video)|book it for you|once it'?s booked|get a confirmation|what'?s your|what is your|fateh(?:plumelec)?|our (?:rate|price|service charge)|i(?:'ll| will) (?:be there|come|call|send|let you know|text|explain)|(?:we|i) can come|on my way|running late)\b/i;
  var TALK = /\b(?:my name is|this is|i am|i'm|how are you|hope (?:you|all|this)|nice to|(?:got|found|saw|took) (?:your|ur|you)|referred|recommended|(?:gave|give) me your|reviews?|google|kijiji|facebook|instagram|how much|charge|price|cost|cash|e-?transfer|payment|pay|paid|invoice|receipt|discount|(?:can|could|when|will|would|are|r) (?:you|u) (?:please )?(?:come|available|free|send|call|text|here|there|let)|what time|which day|let (?:me|us) know|(?:call|text|message|reach|whatsapp) (?:me|us|my)|thank\w*|sorry|confirm\w*|appointment|booking|booked|weekend|kids|school|vacation|church|gurdwara|temple|lunch|dinner|weather|traffic|happy|merry|congrat\w*|birthday|christmas)\b/i;
  // Words that carry nothing by themselves: small talk, days, times, being at home
  var FILL = {};
  ("a an the and or but so if then of to in on at by for from with as is are was be been am do does did not no will would can could should may might must shall i me my mine we us our you u ur your yours he she his her it its this that there here what when where which who how " +
   "hi hello hey dear sir madam mam maam bro brother bhai ji paji uncle sat sri akal ssa namaste salam good morning afternoon evening night noon ok okay k kk sure yes yeah yep yup nope thanks thank thx ty tks much so very really welcome please plz pls perfect great fine cool nice awesome alright right got get done bye see soon later no problem np worries lol haha oh ah well just also too even still again " +
   "today tonight tomorrow yesterday tmrw tmw monday tuesday wednesday thursday friday saturday sunday mon tue tues wed thu thur thurs fri sat sun week weeks weekend weekday weekdays day days date time times hour hours hrs minute minutes min mins month next last coming after before between around about until till past early earlier late later am pm oclock clock asap now anytime any some all whole every each " +
   "lets kindly available availability free home open busy possible prefer preferred preferable preference works work working suit suits suitable best better convenient accommodate come coming came arrive visit reach go going back be ready wait waiting know let sounds like need want have has had having full name first phone number cell mobile email mail e address property postal code city unit apt service location details detail info information reply send sent ontario canada on ca").split(" ").forEach(function (w) { FILL[w] = 1; });
  var MONTH = new RegExp("^(?:" + MON + ")$");
  function content(t) {                 // the words that are left when small talk, days, times and numbers are taken out
    return t.toLowerCase().replace(/[’`]/g, "'").replace(/\b(\w+)'(?:s|m|re|ll|ve|d|t)\b/g, "$1").split(/[^\p{L}\p{N}]+/u).filter(function (w) {
      return w.length > 1 && !FILL[w] && !/^\d+(?:st|nd|rd|th|am|pm)?$/.test(w) && !MONTH.test(w);
    });
  }
  /** One message, as the customer typed it: lines that only wrapped at the edge of the bubble are joined again. */
  function typed(g) {
    if (g.real) return g.lines.map(function (l) { return { text: l.text, x0: l.x0 }; });      // pasted: the lines are the customer's own
    var out = [], R = Math.max.apply(null, g.lines.map(function (l) { return l.words[l.words.length - 1].x1; }));
    g.lines.forEach(function (l, i) {
      var p = g.lines[i - 1], w = l.words[0], joined = p && !label(l.text) && !/^(?:[•*\-–]|\d{1,2}[.)])\s*\S/.test(l.text) && R - p.words[p.words.length - 1].x1 < (w.x1 - w.x0) + (w.y1 - w.y0) * 0.7;
      if (joined) out[out.length - 1].text += " " + l.text; else out.push({ text: l.text, x0: l.x0 });
    });
    return out;
  }
  /** Fills r.text (the job) and r.left (the customer's other lines). */
  var TIMES = /\b(?:\d*(?:am|pm)|morning|noon|afternoon|evening|night|today|tomorrow|week\w*|any ?time|(?:mon|tues|wednes|thurs|fri|satur|sun)day)\b/i;
  function jobText(theirs, r) {
    var name = r.name.toLowerCase().split(/\s+/), streets = [r.street].concat(r.guesses.map(function (g) { return g.street; }).filter(function (x) { return !JOB.test(x); })).filter(function (x) { return /\s/.test(x); });
    function bare(t) {                   // without phone, email, address, postal code, city and the customer's own name
      t = noContact(t).replace(/\b(?:fix|change|move|set)(?: up)? (?:(?:a|the|my) )?(?:time|timing|day|date|appointment)\b/ig, " ");
      var pc = postalIn(t, false); if (pc) t = t.replace(pc.raw, " ; ");
      t = t.replace(STREET, " ; ");
      streets.forEach(function (x) { t = t.replace(new RegExp(esc(x).replace(/ /g, "[\\s,]+"), "i"), " ; "); });
      var c = cityIn(t); if (c) t = t.replace(new RegExp("\\b" + esc(c).replace(/ /g, "\\s+") + "\\b", "i"), " ");
      return t;
    }
    function weigh(t) {                  // 2 = the job, 1 = could belong to it, 0 = not the job
      var b = bare(t), c = content(b).filter(function (w) { return name.indexOf(w) === -1; });
      if (ASKS.test(b)) return 0;
      if (!c.length && !JOB.test(b)) return 0;
      if (JOB.test(b)) return 2;
      if (TALK.test(b)) return 0;
      return MAYBE.test(b) ? 2 : t.trim().split(/\s+/).length >= 3 || /\bsince\b/i.test(b) ? 1 : 0;
    }
    var HELLO = /^(?:(?:hi+|hello|hey|dear|good (?:morning|afternoon|evening)|sat sri akal|ssa|namaste|ok(?:ay)?|yes|sure|thank(?:s| you)?(?: (?:so|very) much)?|sir|madam|there|bro|brother|bhai|ji|fateh)\b[\s,.!-]*)+/i;
    var said = [];                       // [message][{ t, w }]
    theirs.forEach(function (g) {
      var L = typed(g), min = Math.min.apply(null, L.map(function (l) { return l.x0; })), quote = false, m = [];
      L.forEach(function (l, i) {
        // An answer with my own message quoted above it: "You", then the quoted words a little further in
        if (/^(?:you|fateh\b.*)$/i.test(l.text) && L[i + 1] && L.length > 1) { quote = true; return; }
        if (quote && l.x0 > min + 4) return;
        quote = false;
        var lb = label(l.text), t = lb && lb.f !== "other" ? lb.rest : l.text;
        t = t.replace(/^[•*–\-]\s*/, "").replace(HELLO, "");
        (t.match(/[^.!?;]+(?:[.!?;](?!\s|$)[^.!?;]*)*[.!?;]*/g) || []).forEach(function (q) {
          q = q.trim().replace(HELLO, ""); if (!/[A-Za-z0-9]{2}/.test(q)) return;
          var w = weigh(q);
          if (lb && lb.f !== "other" && w < 2) w = 0;
          // "My address is … and the tap is leaking": only the part about the job
          if (w === 2 && (bare(q) !== q || /\b(?:my name is|this is|i am|i'm)\b/i.test(q))) {
            var part = q.split(/\s*,\s+|\s+-\s+|\s+and\s+/i).filter(function (x) { return weigh(x) === 2 || bare(x) === x && weigh(x) === 1; });
            if (part.length) q = part.join(", ").replace(/^(?:and|but|so)\s+/i, "");
            if (noContact(q) !== q || postalIn(q, false) || STREET.test(q)) {             // everything in one line without commas: what is left around the phone and address
              var rest = bare(q).split(/\s*[;,]\s*/).filter(function (x) { return weigh(x) === 2; });
              if (rest.length) q = rest.map(function (x) { return x.replace(/(?:\s+(?:at|in|on|to|from|for|my|the))+$/i, ""); }).join(", ").replace(/^[-.\s]*(?:(?:and|but|so)\s+)?/i, "");
            }
          }
          var b = bare(q); m.push({ t: q.charAt(0).toUpperCase() + q.slice(1), w: w, line: i, done: ASKS.test(b) || !TIMES.test(q) && (b !== q || !content(b).length || name.indexOf(q.toLowerCase().split(/\s+/)[0]) !== -1) && !content(b).some(function (z) { return name.indexOf(z) === -1; }) });
        });
      });
      if (m.length) said.push(m);
    });
    var has = said.map(function (m) { return m.some(function (x) { return x.w === 2; }); }), any = has.indexOf(true) !== -1, job = [];
    said.forEach(function (m, i) {
      var out = [], at = -1;
      m.forEach(function (x) {
        var keep = x.w === 2 || x.w === 1 && (!any || has[i] || (has[i - 1] || has[i + 1]) && GOES.test(x.t));
        if (!keep) { if (!x.done && x.t.split(/\s+/).length > 1) r.left.push(x.t); return; }
        if (x.line === at) out[out.length - 1] += " " + x.t; else out.push(x.t);
        at = x.line;
      });
      if (out.length) job.push(out.join("\n"));
    });
    r.text = job.join("\n"); r.job = any;
  }

  // ---------- Everything together ----------
  function parse(pages, now) {
    now = now || new Date();
    var pg = pages.map(function (p) { return p.paste === undefined ? clean(p) : fromPaste(p.paste, now); }), groups = [], chips = [], head = "", headConf = 0;
    pg.forEach(function (p) { groups = groups.concat(p.groups); chips = chips.concat(p.chips); if (!head && p.head) { head = p.head; headConf = p.headConf; } });
    var r = { name: "", phone: "", email: "", street: "", unit: "", city: "", postal: "", date: "", start: null, end: null, whenRaw: "", text: "", left: [], check: {}, note: {} };
    r.found = groups.length > 0; r.guesses = [];
    var theirs = groups.filter(function (g) { return !g.mine; }), mine = groups.filter(function (g) { return g.mine; });
    // The customer's details stand on the right side (a computer picture with the chat list on the left): then every message counts
    function told(gs) { var t = gs.map(function (g) { return g.lines.map(function (l) { return l.text; }).join(" "); }).join("\n"), m = t.match(MAIL); return phones(t).length > 0 || !!m && !OWN_EMAIL.test(m[0].replace(/\s/g, "")) || STREET.test(t); }
    if (mine.length && !told(theirs) && told(mine)) { theirs = groups; mine = []; }

    // Labelled lines ("Full name : ..."), with wrapped lines joined back. The newest filled answer wins.
    var F = {}, free = [];
    theirs.forEach(function (g) {
      var cur = null, any = false;
      g.lines.forEach(function (l) {
        var lb = label(l.text);
        if (lb) { any = true; cur = { f: lb.f, v: lb.rest, parts: [lb.rest], words: l.words.slice() }; if (cur.f !== "other") (F[cur.f] = F[cur.f] || []).push(cur); }
        else if (cur) { cur.v += " " + l.text; cur.parts.push(l.text); cur.words = cur.words.concat(l.words); }
      });
      free.push({ labelled: any, text: g.lines.map(function (l) { return l.text; }).join(" "), lines: g.lines, words: [].concat.apply([], g.lines.map(function (l) { return l.words; })) });
    });
    function got(f) { var a = (F[f] || []).filter(function (x) { return /[A-Za-z0-9]{2}/.test(x.v); }); return a.length ? a[a.length - 1] : null; }
    var all = free.map(function (x) { return x.text; }).join("\n");

    // Phone
    var p = got("phone"), pv = p && phones(p.v)[0], src = p;
    if (p && !pv) { var fix = phones(p.v.replace(/[OoQDIli|SsBZz]/g, function (c) { return DIG[c] || c; }))[0]; if (fix) { pv = fix; r.check.phone = "One digit was hard to read."; } }
    if (!pv) free.some(function (x) { var q = phones(x.text)[0]; if (q) { pv = q; src = x; } return !!q; });
    if (!pv && phones(head)[0]) { pv = phones(head)[0]; src = null; if (headConf < 70) r.check.phone = "Read from the top of the chat."; }
    var topPhone = phones(head)[0] || "";
    if (pv && src && topPhone && topPhone !== pv) r.note.phone = "The top of the chat shows " + showPhone(topPhone) + ".";
    if (pv) { r.phone = showPhone(pv); if (src && lowPhone(src.words, pv) < 75) r.check.phone = r.check.phone || "Hard to read. Check every digit."; }

    // Email (a long one can wrap to the next line; an underline can hide "_")
    var e = got("email"), ev = "";
    function mail(t) { var m = t.match(MAIL); return m && !OWN_EMAIL.test(m[0].replace(/\s/g, "")) ? m[0].replace(/\s/g, "") : ""; }
    if (e) {
      ev = mail(e.parts[0]);
      if (!ev && e.parts.length > 1) ev = mail(e.parts[0].trim() + e.parts[1].trim());
      var lead = e.parts[0].slice(0, e.parts[0].indexOf("@")).trim();
      if (ev && /\s/.test(lead) && /^[A-Z0-9._%+\-\s]+$/i.test(lead)) { ev = lead.replace(/\s+/g, "_") + ev.slice(ev.indexOf("@")); r.check.email = "There may be a _ or no space here."; }
      if (!ev && /@/.test(e.v)) { ev = e.parts[0].replace(/\s/g, ""); r.check.email = "Not read fully."; }
      if (ev && low(e.words, ev) < 75) r.check.email = r.check.email || "Hard to read. Check every letter.";
    }
    if (!ev) free.some(function (x) {
      x.lines.some(function (l, i) { ev = mail(l.text) || (/@/.test(l.text) && x.lines[i + 1] ? mail(l.text.trim() + x.lines[i + 1].text.trim()) : ""); return !!ev; });
      if (ev && low(x.words, ev) < 75) r.check.email = "Hard to read. Check every letter.";
      return !!ev;
    });
    r.email = ev.toLowerCase();

    // Address
    var a = got("address"), rawA = a ? a.v : "";
    if (!rawA) free.some(function (x) { var xt = noContact(x.text), m = xt.match(STREET); if (m) { rawA = m[0] + xt.slice(m.index + m[0].length).split(/[.!?;\n]|\b(?:my|phone|email|call|we|i|please|thanks?|and|today|tonight|tomorrow|(?:mon|tues|wednes|thurs|fri|satur|sun)day|morning|afternoon|evening|after|before|between|at|anytime|any)\b/i)[0].slice(0, 60); a = { words: x.words }; } return !!m; });
    if (rawA) {
      var s = splitAddress(rawA);
      r.street = s.street; r.unit = s.unit; r.city = s.city; r.postal = s.postal;
      if (!s.postalSure) r.check.postal = "Hard to read.";
      if (!/^\d/.test(r.street)) r.check.address = "House number not found.";
      else if (low(a.words, r.street) < 60) r.check.address = "Hard to read.";
    }
    if (!a || !/\d/.test(r.street) || !got("address")) r.guesses = looseAddresses(theirs).filter(function (x) { return x.street !== r.street; });
    if (got("unit")) r.unit = got("unit").v.trim().slice(0, 40);
    if (got("city")) r.city = cityIn(got("city").v) || got("city").v.trim();
    if (got("postal")) { var pc = postalIn(got("postal").v, true); if (pc) { r.postal = pc.v; if (!pc.sure) r.check.postal = "Hard to read."; else delete r.check.postal; } }
    if (!r.postal) { var pf = postalIn(all, false); if (pf) r.postal = pf.v; }
    if (!r.city) r.city = cityIn(all) || "";

    // Name
    var n = got("name"), nv = n ? n.parts[0].trim() || (n.parts[1] || "").trim() : "";
    nv = nv.replace(/[^\p{L}' .\-]/gu, " ").replace(/\s+/g, " ").trim();
    if (nv && low(n.words, nv) < 60) r.check.name = "Hard to read.";
    if (!nv) {
      var mm = all.match(/\b(?:my name is|this is|name is|i am|i'm|im)\s+([A-Z][a-z]+(?: +[A-Z][a-z]+){0,2})/);
      if (mm) nv = mm[1];
      if (!nv) theirs.some(function (g) {
        return g.lines.some(function (l, i) {
          if (!/^[A-Z][a-z'\-]+(?:\s+[A-Z][a-z'\-]+){1,2}$/.test(l.text) || cityIn(l.text) || new RegExp("\\b(?:" + TYPES + ")$", "i").test(l.text)) return false;
          var next = g.lines.slice(i + 1, i + 3).map(function (z) { return z.text; }).join(" ");
          if (!phones(next).length && !/@/.test(next) && !STREET.test(next)) return false;
          nv = l.text; return true;
        });
      });
      // "ravi sample" or "Ravi" with the phone, email or address right after it or on the next line. The name on top of the chat is surer than this.
      if (!nv && !nameOnTop(head)) theirs.some(function (g) {
        return g.lines.some(function (l, i) {
          var NM = "\\p{L}[\\p{L}'.\\-]+(?: \\p{L}[\\p{L}'.\\-]*){0,3}", TEL = "\\(?(?:\\+?1[\\s.\\-]*)?\\(?\\d{3}\\)?[\\s.\\-]*\\d{3}[\\s.\\-]*\\d{4}(?!\\d)|\\S+@\\S+";
          var nx = g.lines[i + 1] ? g.lines[i + 1].text : "", m = l.text.match(new RegExp("^(" + NM + ")[\\s,;|\\-]+(?:" + TEL + ")", "u")), t = m ? m[1] : l.text.replace(/[\s,.]+$/, "");
          if (!m && !(new RegExp("^" + NM + "$", "u").test(t) && (new RegExp("^\\W*(?:" + TEL + ")").test(nx) || STREET.test(nx)))) return false;
          if (t.length < 3 || JOB.test(t) || MAYBE.test(t) || cityIn(t) || new RegExp("\\b(?:" + TYPES + ")$", "i").test(t) || /\b(?:call|text|tel|ph|contact|whatsapp|tenant|landlord|owner|wife|husband|mother|father|info|details?)\b/i.test(t) || t.toLowerCase().split(" ").some(function (w) { return FILL[w]; })) return false;
          nv = t.split(" ").map(function (w) { return w === w.toLowerCase() || w === w.toUpperCase() ? w.charAt(0).toUpperCase() + w.slice(1).toLowerCase() : w; }).join(" "); return true;
        });
      });
      if (nv) r.check.name = pages[0] && pages[0].paste !== undefined ? "Guessed from the message." : "Guessed from the chat.";
    }
    // The name on top of the chat: used when no name was written, or when it is the longer form of the same name
    var topName = nameOnTop(head);
    if (topName && (!nv || !/\s/.test(nv) && topName.toLowerCase().indexOf(nv.toLowerCase() + " ") === 0)) { nv = topName; r.check.name = "Name from the top of the chat."; }
    r.name = nv;

    jobText(theirs, r);

    // Day and time: "Preferred day and time" first, then the rest of the customer's words, then my own message ("I'll come tomorrow at 5")
    // "Today" and "tomorrow" count from the day the chat shows above the messages
    var base = addDays(now, 0), chip = chips[chips.length - 1] || "", wd = DAYS.indexOf(chip.slice(0, 3)), md = chip.match(new RegExp("(" + MON + ")\\.? (\\d{1,2})|(\\d{1,2}) (" + MON + ")"));
    if (chip === "yesterday") base = addDays(now, -1);
    else if (md) { base = new Date(now.getFullYear(), MONTHS.indexOf((md[1] || md[4]).slice(0, 3)), +(md[2] || md[3])); if (base > now) base = new Date(now.getFullYear() - 1, base.getMonth(), base.getDate()); }
    else if (wd >= 0) base = addDays(now, -((now.getDay() - wd + 7) % 7));
    var texts = (F.when || []).map(function (x) { return x.v; }).reverse().concat(free.map(function (x) { return x.text; }).reverse());
    var w = when(texts, base, now);
    if (!w.date || w.start === null) {
      var w2 = when(mine.map(function (g) { return g.lines.map(function (l) { return l.text; }).join(" "); }).reverse(), base, now);
      if (!w.date && w2.date) { w.date = w2.date; w.sure = false; }
      if (w.start === null && w2.start !== null) { w.start = w2.start; w.end = w2.end; w.raw = w2.raw; w.sure = false; }
    }
    r.date = w.date; r.start = w.start; r.end = w.end; r.whenRaw = w.raw;
    if (w.raw && theirs.some(function (g) { return g.lines.some(function (l) { var t = tidy(l.text); return t.indexOf(w.raw) !== -1 && l.words.some(function (x) { return x.c < 40; }); }); })) w.sure = false;
    if (r.date && !w.sure) r.check.when = "Check the day and time.";
    return r;

    function lowPhone(words, d) {
      var c = 100; words.forEach(function (w) { var t = w.t.replace(/\D/g, ""); if (t.length >= 3 && d.indexOf(t.length > 10 ? t.slice(-10) : t) !== -1) c = Math.min(c, w.c); }); return c;
    }
  }

  // ---------- Address match (Google) ----------
  var SAME = [["st", "street"], ["rd", "road"], ["dr", "drive"], ["ave", "av", "avenue"], ["blvd", "boulevard"], ["cres", "cr", "crsnt", "crescent"], ["crt", "ct", "court"], ["ln", "lane"], ["pl", "place"], ["trl", "trail"],
    ["cir", "circle"], ["terr", "ter", "terrace"], ["hts", "heights"], ["pkwy", "pky", "parkway"], ["sq", "square"], ["gdns", "gardens"], ["hwy", "highway"], ["n", "north"], ["s", "south"], ["e", "east"], ["w", "west"]];
  function one(w) { for (var i = 0; i < SAME.length; i++) if (SAME[i].indexOf(w) !== -1) return SAME[i][0]; return w; }
  /** "12 Maple Wood Drive" -> { no: "12", full: "maplewooddrive", name: "maplewood", type: "dr", dir: "" } */
  function street(s) {
    var w = s.toLowerCase().replace(/[.,]/g, " ").trim().split(/\s+/), r = { no: "", full: "", name: "", type: "", dir: "" };
    if (/^\d+[a-z]?$/.test(w[0])) r.no = w.shift();
    if (w.length > 1 && /^[nsew]$/.test(one(w[w.length - 1]))) r.dir = one(w.pop());
    r.full = w.join("").replace(/[^a-z0-9]/g, "");
    if (w.length > 1 && new RegExp("^(?:" + TYPES + ")$").test(w[w.length - 1])) r.type = one(w.pop());
    r.name = w.join("").replace(/[^a-z0-9]/g, "");
    return r;
  }
  function alike(a, b) {              // 0..1, how alike two words are
    if (!a || !b) return 0; if (a === b) return 1;
    var row = []; for (var j = 0; j <= b.length; j++) row[j] = j;
    for (var i = 1; i <= a.length; i++) { var prev = row[0]; row[0] = i; for (j = 1; j <= b.length; j++) { var t = row[j]; row[j] = Math.min(row[j] + 1, row[j - 1] + 1, prev + (a[i - 1] === b[j - 1] ? 0 : 1)); prev = t; } }
    return 1 - row[b.length] / Math.max(a.length, b.length);
  }
  /** How alike two street names are, with or without Drive / Court at the end ("Valley View" = "Valley View Rd"). */
  function near(a, b) { a = street(a); b = street(b); return Math.max(alike(a.name, b.name), a.type && b.type === a.type ? 0 : alike(a.full, b.name), alike(a.full, b.full)); }

  // Places people name that Google files under the bigger city
  var PART = { bolton: "caledon", "caledon east": "caledon", woodbridge: "vaughan", maple: "vaughan", concord: "vaughan", kleinburg: "vaughan", thornhill: "vaughan|markham", etobicoke: "toronto", "north york": "toronto", scarborough: "toronto",
    "east york": "toronto", georgetown: "halton hills", acton: "halton hills", unionville: "markham", stouffville: "whitchurch-stouffville", nobleton: "king", "king city": "king", alliston: "new tecumseth", tottenham: "new tecumseth", bradford: "bradford west gwillimbury" };
  function sameCity(a, b) {
    a = (a || "").toLowerCase(); b = (b || "").toLowerCase();
    return a === b || (PART[a] || "").split("|").indexOf(b) > -1 || (PART[b] || "").split("|").indexOf(a) > -1;
  }
  /** Keeps the places that fit. want = { street, city, postal }; places = [{ number, street, city, postal }]. */
  function pick(places, want) {
    var w = street(want.street), seen = {}, list = places.filter(function (g) {
      var k = (g.street + "|" + g.city).toLowerCase(); if (seen[k] || !w.no || g.number.toLowerCase() !== w.no) return false;
      seen[k] = 1; g.near = near(want.street, g.street); return g.near >= 0.7;
    });
    function keep(f) { var x = list.filter(f); if (x.length) list = x; }
    if (want.city) keep(function (g) { return sameCity(g.city, want.city); });
    keep(function (g) { return g.near === 1; });
    if (w.type) keep(function (g) { return street(g.street).type === w.type; });
    if (w.dir) keep(function (g) { return street(g.street).dir === w.dir; });
    if (list.length > 1 && want.postal) { keep(function (g) { return g.postal === want.postal; }); keep(function (g) { return g.postal.slice(0, 3) === want.postal.slice(0, 3); }); }
    list.forEach(function (g) { var t = street(g.street); g.other = !!(w.type && t.type && w.type !== t.type || w.dir && t.dir && w.dir !== t.dir); });   // Drive / Court or East / West is another one
    return list.sort(function (a, b) { return b.near - a.near; });
  }

  root.ObPhoto = { read: read, parse: parse, splitAddress: splitAddress, near: near, pick: pick, sameCity: sameCity, fromOcr: fromOcr };
  if (typeof module !== "undefined") module.exports = root.ObPhoto;
})(typeof window !== "undefined" ? window : globalThis);
