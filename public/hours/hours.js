// Worker hours dashboard. Talks to /hours/api.php; the Google Sheet is the store.
(function () {
  'use strict';
  const S = { d: null, w: '', year: 0, mode: 'period', from: '', pend: {}, notes: {}, ed: null, login: false };
  const app = document.getElementById('app');

  // ---------- helpers ----------
  function h(tag, attrs, ...kids) {
    const el = document.createElement(tag);
    for (const k in attrs || {}) {
      const v = attrs[k];
      if (v === null || v === undefined || v === false) continue;
      if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
      else if (k === 'class') el.className = v;
      else if (k === 'value') el.value = v;
      else if (k === 'checked') el.checked = !!v;
      else el.setAttribute(k, v === true ? '' : v);
    }
    for (const c of kids.flat(3)) if (c !== null && c !== undefined && c !== false) el.append(c.nodeType ? c : String(c));
    return el;
  }
  const ICON = {
    user: '<circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 4-6 8-6s8 2 8 6"/>', cal: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    bag: '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18"/>', clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    cash: '<ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v12c0 1.7 3.1 3 7 3s7-1.3 7-3V6M5 12c0 1.7 3.1 3 7 3s7-1.3 7-3"/>', doc: '<path d="M6 3h9l4 4v14H6zM9 12h7M9 16h7M9 8h3"/>',
    bars: '<path d="M5 20v-7M12 20V5M19 20V9"/>', pen: '<path d="M4 20l1-4L16 5l3 3L8 19z"/>', plus: '<path d="M12 5v14M5 12h14"/>', reset: '<path d="M20 11a8 8 0 1 0-2 6M20 5v6h-6"/>',
    left: '<path d="M15 6l-6 6 6 6"/>', right: '<path d="M9 6l6 6-6 6"/>', out: '<path d="M7 17L17 7M9 7h8v8"/>', x: '<path d="M6 6l12 12M18 6L6 18"/>', check: '<path d="M5 13l4 4L19 7"/>', warn: '<path d="M12 4l9 16H3zM12 10v4M12 17v.5"/>',
    dots: '<path d="M5 12h.01M12 12h.01M19 12h.01"/>', note: '<path d="M5 4h14v12h-8l-4 4v-4H5zM9 8.5h6M9 11.5h4"/>', gear: '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
    undo: '<path d="M9 7L4 12l5 5M4 12h10a6 6 0 0 1 6 6"/>',
  };
  function ic(n) { const s = h('span', { class: 'ic', 'aria-hidden': 'true' }); s.innerHTML = '<svg viewBox="0 0 24 24">' + ICON[n] + '</svg>'; return s; }
  const btn = (cls, on, ...k) => h('button', { type: 'button', class: 'btn ' + cls, onclick: on }, ...k);

  async function api(a, body) {
    const opt = body === undefined ? {} : { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Hours': '1' }, body: JSON.stringify(body) };
    let j;
    try { const r = await fetch('/hours/api.php?a=' + a, Object.assign({ credentials: 'same-origin' }, opt)); j = await r.json(); }
    catch (e) { throw new Error('No connection. Try again.'); }
    if (j.login) { S.login = true; render(); throw new Error('Please log in again.'); }
    if (!j.ok) throw new Error(j.error || 'Something went wrong');
    return j;
  }
  let toastT;
  function toast(msg, undo, err) {
    const t = document.getElementById('toast');
    t.innerHTML = ''; t.className = err ? 'err' : '';
    t.append(h('span', null, msg));
    if (undo) t.append(h('button', { type: 'button', onclick: () => { t.hidden = true; doUndo(); } }, 'Undo'));
    t.hidden = false; clearTimeout(toastT);
    toastT = setTimeout(() => { t.hidden = true; }, undo ? 9000 : err ? 6000 : 3000);
  }

  // ---------- dates, money ----------
  const DN = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'], MN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  const D = s => new Date(s + 'T12:00:00Z');
  const addD = (s, n) => new Date(D(s).getTime() + n * 864e5).toISOString().slice(0, 10);
  const thisYear = () => S.d ? S.d.today.slice(0, 4) : '';
  /** "Wed, Dec 16"; the year only when it is not this one (or asked for). */
  const dm = (s, y) => { const d = D(s); return MN[d.getUTCMonth()] + ' ' + d.getUTCDate() + (y || s.slice(0, 4) !== thisYear() ? ', ' + d.getUTCFullYear() : ''); };
  const day = (s, y) => DN[D(s).getUTCDay()] + ', ' + dm(s, y);
  const md = s => dm(s, 1).split(',')[0];   // "Jul 6"
  /** Always the month on both sides: "Jul 6 – Jul 19". The years only when they are needed. */
  const range = (a, b) => a === b ? dm(a) : a.slice(0, 4) !== b.slice(0, 4) ? rangeY(a, b) : md(a) + ' – ' + dm(b);
  /** The dates of the top strip, always with the year. */
  const rangeY = (a, b) => (a.slice(0, 4) !== b.slice(0, 4) ? dm(a, 1) : md(a)) + ' – ' + dm(b, 1);
  // One colour for each worker, in the order they were given (server: hours-colors.json). No red (review) and no blue (changed).
  const COLORS = ['#047a69', '#6b3fa0', '#8a5a00', '#a0287f', '#475569', '#5b6b00', '#6b4a32', '#0b6f80', '#2f6b2f', '#7a4a78'];
  const mix = (c, t, p) => '#' + [1, 3, 5].map(i => Math.round(parseInt(c.slice(i, i + 2), 16) * (1 - p) + t * p).toString(16).padStart(2, '0')).join('');
  const colorOf = w => COLORS[((S.d.colors || {})[w.key] || 0) % COLORS.length];
  function paintWorker(el, c) { for (const [k, v] of [['--g', c], ['--g2', mix(c, 0, .22)], ['--gl', mix(c, 255, .88)]]) el.style.setProperty(k, v); }
  const r2 = n => Math.floor(n * 100 + 0.5) / 100;
  const money = n => n === null || n === undefined ? '—' : '$' + n.toLocaleString('en-CA', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const hrs = n => n === null || n === undefined ? '—' : r2(n).toLocaleString('en-CA', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const t12 = t => { if (!t) return ''; const [a, b] = t.split(':').map(Number); return ((a + 11) % 12 + 1) + ':' + String(b).padStart(2, '0') + ' ' + (a < 12 ? 'AM' : 'PM'); };
  const mins = t => { const p = t.split(':').map(Number); return p[0] * 60 + p[1]; };
  const sum = (a, k) => a.reduce((n, x) => n + (x[k] || 0), 0);
  const plural = (n, w) => n + ' ' + w + (n === 1 ? '' : 's');

  // ---------- hours and pay (same rules as the server; the server's figures are the saved ones) ----------
  function calc(hours, s) {
    if (hours === null || s.as !== 'Paid' || !s.rate) return null;
    if (s.type === 'Hourly') return r2(r2(Math.max(0, hours - (hours > 6 ? 0.5 : 0))) * s.rate);
    return hours < 4 ? r2(s.rate / 2) : hours <= 6.5 ? r2(hours * s.rate / 8) : r2(s.rate);
  }
  const W = () => S.d.workers.find(w => w.key === S.w);
  const setAt = (w, d) => { let c = w.settings[0]; for (const s of w.settings) if (!s.from || s.from <= d) c = s; return c; };
  /** A day as it will be once the unsaved changes are saved. */
  function shown(w, x) {
    const p = S.pend[x.date];
    if (!p) return x;
    const o = Object.assign({}, x, { dirty: true, skip: !!p.skip });
    if ('note' in p) o.note = p.note;
    if ('start' in p || 'end' in p) {
      if ('start' in p) { o.start = p.start; o.s = p.start ? mins(p.start) : null; }
      if ('end' in p) { o.end = p.end; o.e = p.end ? mins(p.end) : null; }
      let m = null;
      if (o.s !== null && o.e !== null && o.s !== undefined && o.e !== undefined) m = x.multi && x.mins !== null ? x.mins + (x.s - o.s) + (o.e - x.e) : o.e - o.s;
      const good = m !== null && m >= 15;
      o.hours = good ? r2(m / 60) : null; o.break = good && o.hours > 6 ? 0.5 : 0; o.calc = calc(o.hours, setAt(w, x.date));
      o.need = good ? '' : !o.start ? 'Forgot check in' : !o.end ? 'Forgot check out' : 'Check the time';
    }
    if ('amount' in p) o.ovr = p.amount === '' ? null : Number(p.amount);
    if (o.ovr !== null) { if (o.need !== 'Working now') o.need = ''; }
    else if (o.hours === null && !o.need) o.need = 'Add the time';
    o.amount = o.ovr !== null ? o.ovr : o.calc;
    if ('ok' in p) o.ok = p.ok;
    o.edited = o.start !== x.logStart || o.end !== x.logEnd;
    o.review = !!x.differs && !o.ok && !o.edited && !x.paid && !o.need;
    return o;
  }
  function allDays(w) {
    const out = w.days.map(x => shown(w, x)), have = new Set(w.days.map(x => x.date));
    for (const d in S.pend) if (!have.has(d) && !S.pend[d].skip) out.push(shown(w, { date: d, start: '', end: '', s: null, e: null, mins: null, inLog: false, multi: false, break: 0, hours: null, calc: null, ovr: null, amount: null, need: '', note: '', logNote: '', job: '', logStart: '', logEnd: '', added: true }));
    return out.sort((a, b) => a.date < b.date ? -1 : 1);
  }
  const counts = l => l.filter(x => !x.need && !x.skip);
  const nPend = () => Object.keys(S.pend).length + Object.keys(S.notes).length;
  const look = x => !x.skip && (x.need && x.need !== 'Working now' || x.review);   // a red day
  const pendText = () => { const n = Object.keys(S.pend).length; return [n ? plural(n, 'day') : '', Object.keys(S.notes).length ? 'note' : ''].filter(Boolean).join(' + ') + ' changed'; };

  /** The note of a pay period, as it will be once confirmed; waits for "Confirm changes" like every other change. */
  const noteOf = p => S.notes[p.from] ? S.notes[p.from].v : p.note;
  function setNote(p, v) { v = v.replace(/\s+/g, ' ').trim(); if (v === p.note) delete S.notes[p.from]; else S.notes[p.from] = { from: p.from, to: p.to, v, old: p.note }; }
  function noteBox(p, attrs) {   // grows with the text, so the whole note can be read
    const t = h('textarea', Object.assign({ rows: '1', maxlength: '500', value: noteOf(p) }, attrs)), fit = () => { t.style.height = 'auto'; if (t.scrollHeight) t.style.height = t.scrollHeight + 2 + 'px'; };
    t.addEventListener('input', fit); t.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); t.blur(); } }); setTimeout(fit, 0);
    return t;
  }

  // ---------- period ----------
  const periods = w => w.periods;
  const P = w => periods(w).find(p => p.from === S.from);
  function homePeriod(w) {   // where the page opens: the running pay period, so wrong times can be put right as the days go
    const t = S.d.today, all = periods(w), now = all.find(p => p.from <= t && p.to >= t), worked = all.filter(p => w.days.some(x => x.date >= p.from && x.date <= p.to));
    if (w.status !== 'Active' && worked.length) return worked.pop().from;   // has left: the last period he worked
    return (now || all[all.length - 1]).from;
  }
  const isPeriodOf = p => p.to < S.d.today ? 'done' : p.from <= S.d.today ? 'running' : 'future';

  function years(w) { const a = Number(w.first.slice(0, 4)), out = []; for (let y = Number(w.last.slice(0, 4)); y >= a; y--) out.push(y); return out; }
  const homeYear = w => S.mode === 'year' ? years(w)[0] : Number(S.from.slice(0, 4));
  // ---------- open / closed sections: remembered, phone and computer each on their own ----------
  const phone = () => window.matchMedia ? window.matchMedia('(max-width: 700px)').matches : false;
  const touch = () => window.matchMedia ? window.matchMedia('(pointer: coarse)').matches : false;
  const OPEN = { phone: { period: true, days: true, more: false, job: false, tools: false }, desk: { period: true, days: true, more: true, job: true, tools: true } };
  const kind = () => phone() ? 'phone' : 'desk';
  const isOpen = k => { const v = (S.d.view || {})[kind()] || {}; return k in v ? v[k] : OPEN[kind()][k]; };
  function toggle(k) {
    const n = kind(), v = S.d.view = Object.assign({}, S.d.view); v[n] = Object.assign({}, v[n], { [k]: !isOpen(k) });
    render(); api('view', { kind: n, open: { [k]: v[n][k] } }).catch(() => {});
  }
  function section(k, title, brief, ...kids) {
    const on = isOpen(k);
    return h('section', { class: 'sec' + (on ? ' on' : ''), id: 'sec-' + k }, h('button', { type: 'button', class: 'sh', 'aria-expanded': on ? 'true' : 'false', onclick: () => toggle(k) }, h('b', null, title), h('span', { class: 'brief' }, brief || ''), h('span', { class: 'pm', 'aria-hidden': 'true' }, on ? '−' : '+')),
      on ? h('div', { class: 'sb' }, kids) : null);
  }

  function guard(go) {   // nothing is lost by a wrong click
    if (!nPend()) return go();
    dialog('Changes not confirmed', [h('p', null, pendText() + '.')],
      [['ghost', 'Stay here'], ['ghost', 'Discard', () => { S.pend = {}; S.notes = {}; go(); }], ['green', 'Confirm changes', () => { setTimeout(saveDialog, 0); }]]);
    render();
  }

  // ---------- dialogs ----------
  let shut = null;   // what to do after the open window closes
  function closeDialog() { const m = document.querySelector('.modal'), f = shut; shut = null; if (m) m.remove(); if (f) f(); }
  /**
   * buttons: [class, text, action]; the action may return a promise, an error keeps the window open.
   * opt: wide, color (else the worker's own), who (name in the heading, '' = none), free (closing loses nothing), closed (called after it closes).
   * A tap outside, X and Escape close it; when something typed in it is not saved, it asks first.
   */
  function dialog(title, body, buttons, opt) {
    opt = opt || {}; closeDialog();
    const err = h('div', { class: 'err', role: 'alert' });
    const row = h('div', { class: 'dlg-btns' }), main = h('div', { class: 'dlg-body' }, body), w = W(), who = 'who' in opt ? opt.who : w ? w.name : '';
    const vals = () => [...main.querySelectorAll('input, select, textarea')].map(x => x.type === 'checkbox' || x.type === 'radio' ? x.checked : x.value).join('\n');
    const stop = () => { const a = box.querySelector('.ask'); if (a) a.remove(); row.hidden = false; };
    let base = '';
    const leave = go => {
      if (row.querySelector('.wait') || main.querySelector('.wait')) return;   // saving right now
      if (opt.free || vals() === base) return go();
      if (box.querySelector('.ask')) return;
      row.hidden = true;
      box.append(h('div', { class: 'ask', role: 'alert' }, h('b', null, 'Not saved yet.'), h('span', { class: 'grow' }), btn('', stop, 'Keep editing'), btn('red', () => { stop(); go(); }, "Don't save")));
      box.querySelector('.ask .btn').focus();
    };
    const box = h('div', { class: 'dlg' + (opt.wide ? ' wide' : '') + (opt.big ? ' xl' : ''), role: 'dialog', 'aria-modal': 'true', 'aria-label': title }, h('div', { class: 'dlg-head' }, h('h2', null, title), who ? h('span', { class: 'dwho' }, who) : null, h('span', { class: 'grow' }), h('button', { type: 'button', class: 'iconbtn', 'aria-label': 'Close', onclick: () => leave(closeDialog) }, ic('x'))), main, err, row);
    for (const [cls, text, act] of buttons) row.append(btn(cls, async e => {
      if (!act) return closeDialog();
      const b = e.currentTarget; err.textContent = '';
      [...row.children].forEach(x => { x.disabled = true; }); b.classList.add('wait');
      try { const keep = await act(); if (keep !== 'keep') { if (box.isConnected) closeDialog(); return; } } catch (x) { err.textContent = x.message; }
      [...row.children].forEach(x => { x.disabled = false; }); b.classList.remove('wait');
    }, text));
    let down = false;
    const m = h('div', { class: 'modal', onkeydown: e => { if (e.key === 'Escape') { e.stopPropagation(); leave(closeDialog); } }, onpointerdown: e => { down = e.target === m; }, onclick: e => { if (e.target === m && down) leave(closeDialog); down = false; } }, box);
    if (opt.color) paintWorker(m, opt.color);
    document.body.append(m); shut = opt.closed || null;
    const f = !phone() && !opt.quiet && box.querySelector('.dlg-body input, .dlg-body select') || row.lastChild; if (f) f.focus();
    const clean = () => { base = vals(); }; clean();
    return { box, err, main, leave, clean, dirty: () => vals() !== base };
  }
  function took(j, msg) { S.d = Object.assign(S.d, j); if (!P(W())) S.from = homePeriod(W()); if (S.mode === 'year' && !years(W()).includes(S.year)) S.year = years(W())[0]; render(); toast(msg, true); sync(); }
  let syncing = false, again = false;
  async function sync() {   // brings the clean tabs of the sheet up to date, in the background
    if (syncing) { again = true; return; }
    syncing = true; mark('Updating the sheet…');
    try { await api('sync', {}); mark('Sheet up to date'); } catch (e) { mark('Sheet not updated: ' + e.message); toast('Sheet not updated: ' + e.message, false, true); }
    syncing = false; if (again) { again = false; sync(); }
  }
  function mark(t) { S.sync = t; const e = document.getElementById('sync'); if (e) e.textContent = t; }

  // ---------- saving days ----------
  function edit(d, f, v, wait) {
    const w = W(), x = w.days.find(y => y.date === d), p = Object.assign({}, S.pend[d]), done = wait || render;
    if (f === 'amount' && v !== '') v = String(r2(Number(v)));
    p[f] = v;
    if (x) {   // back to what is saved = no change
      if (f === 'start' && v === x.start) delete p.start;
      if (f === 'end' && v === x.end) delete p.end;
      if (f === 'amount' && (v === '' ? x.ovr === null : x.ovr !== null && Number(v) === x.ovr)) delete p.amount;
      if (f === 'note' && v === x.note) delete p.note;
      if (f === 'skip' && !v) delete p.skip;
      if (f === 'ok' && !v === !x.ok) delete p.ok;
      if (!Object.keys(p).length) { delete S.pend[d]; return done(); }
    }
    S.pend[d] = p; done();
  }
  function changeList(w) {
    const rows = [], line = (d, what, a, b) => rows.push(h('tr', null, h('td', null, h('b', null, d), h('small', null, what)), h('td', { class: 'old' }, a || '—'), h('td', { class: 'new' }, b || '—')));
    for (const d of Object.keys(S.pend).sort()) {
      const p = S.pend[d], x = w.days.find(y => y.date === d), n = allDays(w).find(y => y.date === d), t = day(d);
      if (p.skip) { line(t, 'Removed', x ? money(x.amount) : '', 'Not a work day'); continue; }
      if (!x) line(t, 'New day', '', [n.start && n.end ? t12(n.start) + ' – ' + t12(n.end) : '', n.amount !== null ? money(n.amount) : ''].filter(Boolean).join(', '));
      else {
        if ('start' in p) line(t, 'Check in', t12(x.start), t12(p.start));
        if ('end' in p) line(t, 'Check out', t12(x.end), t12(p.end));
        if ('ok' in p && p.ok) line(t, 'Worker note', 'To review', 'Time is right');
        if (n.amount !== x.amount) line(t, 'Amount', x.amount === null ? 'Not counted' : money(x.amount), money(n.amount));
        else if ('amount' in p) line(t, 'Amount', x.ovr === null ? 'Calculated' : 'Changed by you', p.amount === '' ? 'Calculated' : 'Set by you');
      }
      if ('note' in p) line(t, 'Your note', x ? x.note : '', p.note);
    }
    return rows;
  }
  function saveDialog() {
    if (fin) { fin(true); render(); }
    if (!nPend()) return;
    const w = W(), a = r2(sum(w.days, 'amount')), n = shownTotal(w), list = changeList(w), all = allDays(w).filter(x => !x.skip);
    const ps = periods(w).filter(p => S.notes[p.from] || Object.keys(S.pend).some(d => d >= p.from && d <= p.to)).reverse();
    const paid = ps.filter(p => p.paid !== null && p.state === 'Paid').map(p => [p, r2(sum(all.filter(x => x.date >= p.from && x.date <= p.to), 'amount'))]).filter(([p, now]) => now !== p.amount);
    dialog('Confirm changes', [list.length ? h('div', { class: 'tw' }, h('table', { class: 'chg' }, h('thead', null, h('tr', null, h('th', null, 'Day'), h('th', null, 'Old'), h('th', null, 'New'))), h('tbody', null, list))) : null,
      a !== n && w.now.as === 'Paid' ? h('p', { class: 'strong' }, 'All days: ' + money(a) + ' → ' + money(n)) : null,
      paid.map(([p, now]) => h('p', { class: now > p.paid ? 'err in' : 'strong' }, range(p.from, p.to) + ' is already paid (' + money(p.paid) + '). ' + (now === p.paid ? 'After this it matches.' : 'After this: ' + diffText(now - p.paid) + '.'))),
      ps.map(p => field(ps.length > 1 ? 'Note for ' + range(p.from, p.to) + ' (optional)' : 'Note for this pay period (optional)', noteBox(p, { placeholder: 'Why this changed…', oninput: e => setNote(p, e.target.value) })))],
      [['', 'Back'], ['green', 'Confirm', async () => {
        if (!nPend()) return;
        const q = { worker: w.key, days: Object.keys(S.pend).map(d => Object.assign({ date: d }, S.pend[d])), periods: Object.values(S.notes).map(x => ({ from: x.from, to: x.to, note: x.v })) };
        const j = await api('days', q);
        S.pend = {}; S.notes = {}; closeDialog(); took(j, 'Saved');
      }]], { wide: true, free: true, quiet: true, closed: render });   // a note typed here waits with the other changes
  }
  /** "on Sep 18", or "in 2 payments: Oct 10, Oct 23". */
  function paidOn(w, p) {
    const on = [...new Set(p.pays.map(([i]) => w.payments[i].on))].filter(Boolean).sort().map(x => dm(x)).join(', '), n = p.pays.length;
    return n > 1 ? 'in ' + n + ' payments' + (on ? ': ' + on : '') : on ? 'on ' + on : '(date not recorded)';
  }
  /** What a later change means for a period that is paid: "$80.00 left to pay" or "$40.00 paid extra". */
  const diffText = d => d > 0 ? money(r2(d)) + ' left to pay' : money(r2(-d)) + ' paid extra';
  const shownTotal = w => r2(sum(allDays(w).filter(x => !x.skip), 'amount'));
  async function doUndo() {
    if (nPend()) return toast('Confirm or discard your changes first.', false, true);
    try { const j = await api('undo', {}); S.d = Object.assign(S.d, j); if (!W()) S.w = S.d.workers[0].key; if (!P(W())) S.from = homePeriod(W()); if (S.mode === 'year' && !years(W()).includes(S.year)) S.year = years(W())[0]; render(); toast('Undone'); sync(); if (redraw && document.querySelector('.modal')) redraw(); } catch (e) { toast(e.message, false, true); }
  }

  // ---------- small windows ----------
  function addDayDialog() {
    const w = W(), p = S.mode === 'period' ? P(w) : null, t = S.d.today, paid = w.now.as === 'Paid';
    const date = h('input', { type: 'date', max: t, min: p ? p.from : null, value: p && p.to < t ? p.to : t }), a = h('input', { type: 'time' }), b = h('input', { type: 'time' }), amt = h('input', { type: 'number', min: '0', step: '0.01', }), note = h('input', { type: 'text', maxlength: '300' });
    if (p) date.max = p.to < t ? p.to : t;
    dialog('Add a day', [h('div', { class: 'form' }, field('Day', date), field('Check in', a), field('Check out', b), paid ? field('Amount ($), only if different', amt) : null, field('Note', note))],
      [['ghost', 'Cancel'], ['green', 'Add day', () => {
        const d = date.value;
        if (!d || d > t) throw new Error('Choose a day up to today.');
        if (w.days.some(x => x.date === d) || S.pend[d]) throw new Error('This day is already in the list. Change it there.');
        if (!!a.value !== !!b.value) throw new Error('Enter both check in and check out.');
        if (a.value && mins(b.value) - mins(a.value) < 15) throw new Error('Check out must be after check in.');
        if (!a.value && amt.value === '') throw new Error(paid ? 'Enter the times or an amount.' : 'Enter the times.');
        const q = {}; if (a.value) { q.start = a.value; q.end = b.value; } if (amt.value !== '') q.amount = amt.value; if (note.value.trim()) q.note = note.value.trim();
        if (w.skipped.includes(d)) q.skip = false;
        S.pend[d] = q; closeDialog(); render();
      }]]);
  }
  function field(label, el, hint) { return h('label', { class: 'fld' }, h('span', null, label), el, hint ? h('small', null, hint) : null); }
  /** One day: the worker's note, the times, his own note. Opens from the date, a red tag or the note mark. */
  function dayDialog(date) {
    const w = W(), x = allDays(w).find(y => y.date === date), first = w.name.split(' ')[0]; if (!x) return;
    const a = h('input', { type: 'time', value: x.start }), b = h('input', { type: 'time', value: x.end }), n = h('input', { type: 'text', maxlength: '300', value: x.note });
    const say = x.review ? 'Please review note, time not matching' : x.need === 'Forgot check out' ? first + ' forgot to check out. Type the time.' : x.need === 'Forgot check in' ? first + ' forgot to check in. Type the time.'
      : x.need === 'Check the time' ? 'Check in and check out are at the same time. Type the right times.' : x.need === 'Add the time' ? 'No time for this day yet.' : '';
    const keep = () => {
      if (a.validity && a.validity.badInput || b.validity && b.validity.badInput) throw new Error('Finish the time, or clear it.');
      if (a.value && b.value && mins(b.value) - mins(a.value) < 15) throw new Error('Check out must be after check in.');
      const hold = () => {};
      if (a.value !== x.start) edit(date, 'start', a.value || x.logStart, hold);
      if (b.value !== x.end) edit(date, 'end', b.value || x.logEnd, hold);
      if (n.value.trim() !== x.note) edit(date, 'note', n.value.trim(), hold);
      closeDialog(); render();
    };
    dialog(day(date), [say ? h('p', { class: 'say' }, say) : null,
      x.logNote || x.job ? h('div', { class: 'wnote' }, h('small', null, first + "'s note"), h('p', null, [x.job, x.logNote].filter(Boolean).join(' · '))) : null,
      h('div', { class: 'form two' }, field('Check in', a, x.logStart && x.logStart !== x.start ? 'Was ' + t12(x.logStart) : ''), field('Check out', b, x.logEnd && x.logEnd !== x.end ? 'Was ' + t12(x.logEnd) : '')), field('Your note', n)],
      [['red left', x.skip ? 'Keep this day' : 'Remove day', () => { closeDialog(); if (x.added) { delete S.pend[date]; render(); } else edit(date, 'skip', !x.skip); }],
        x.review ? ['ghost', 'Time is right', () => { closeDialog(); if (n.value.trim() !== x.note) edit(date, 'note', n.value.trim(), () => {}); edit(date, 'ok', true); }] : ['ghost', 'Cancel'],
        ['green', x.review ? 'Change time' : 'OK', () => { if (x.review && a.value === x.start && b.value === x.end) throw new Error('Type the right time above, or press "Time is right".'); keep(); }]]);
  }
  function resetDialog(list) {
    const l = list.filter(x => x.ovr !== null), keep = l.filter(x => x.hours === null && x.calc === null), go = l.filter(x => !keep.includes(x));
    if (!go.length) return toast(l.length ? 'These days have only an amount and no times.' : 'No changed amounts here.');
    dialog('Use the calculated amounts?', [h('ul', null, go.map(x => h('li', null, day(x.date) + ': ' + money(x.ovr) + ' → ' + money(x.calc)))),
      keep.length ? h('p', { class: 'hint' }, plural(keep.length, 'day') + ' with no times stays as it is.') : null], [['ghost', 'Cancel'], ['green', 'Reset', () => { closeDialog(); go.forEach(x => edit(x.date, 'amount', '', () => {})); render(); }]]);
  }
  /** Marks everything up to the end of this period as paid: one line for each pay period, the cheque's Friday already filled in. */
  function paidDialog(p, back) {
    const w = W(), t = S.d.today, to = p.to < t ? p.to : t, red = w.days.filter(x => x.date > w.paidTo && x.date <= to && x.need).length;
    const lines = periods(w).map(q => ({ q, l: w.days.filter(x => x.date > w.paidTo && x.date <= to && x.date >= q.from && x.date <= q.to) })).filter(x => x.l.length)
      .map(x => Object.assign(x, { ahead: r2(sum(w.payments.filter(m => m.status === 'Part' && m.from >= x.q.from && m.from <= x.q.to), 'amount')) }))
      .map(x => Object.assign(x, { amt: h('input', { type: 'number', min: '0', step: '0.01', value: Math.max(0, r2(sum(x.l, 'amount') - x.ahead)).toFixed(2) }), on: h('input', { type: 'date', value: x.q.cheque }) }));
    const missed = w.payments.filter(x => x.status === 'Missed' && x.to <= to), mk = h('input', { type: 'checkbox' }), note = h('input', { type: 'text', maxlength: '300', placeholder: 'Cheque no., cash…' });
    dialog('Mark paid', [lines.map(x => h('div', { class: 'payset' }, h('p', { class: 'strong' }, range(x.l[0].date > x.q.from && w.paidTo >= x.q.from ? x.l[0].date : x.q.from, x.q.to < to ? x.q.to : to) + ', ' + plural(counts(x.l).length, 'day')),
        h('div', { class: 'form two' }, field('Amount ($)', x.amt, x.ahead ? money(x.ahead) + ' was paid before, this is the rest' : null), field('Paid on', x.on, 'Cheque day: ' + day(x.q.cheque))))),
      red ? h('p', { class: 'err in' }, plural(red, 'red day') + ' not counted.') : null,
      missed.map(m => h('label', { class: 'tick' }, mk, 'Missed payment of ' + dm(m.from) + ' (' + money(m.amount) + ') is paid too')), field('Cash or cheque no.', note)],
      [['', 'Cancel', () => { if (back) setTimeout(() => paymentsDialog(p.from), 0); }], ['green', 'Mark paid', async () => {
        const q = { worker: w.key, to, note: note.value, missed: mk.checked, lines: lines.map(x => { if (x.amt.value === '') throw new Error('Enter the amount.'); return { from: x.q.from, amount: x.amt.value, on: x.on.value }; }) };
        const j = await api('paid', q); closeDialog(); took(j, 'Paid up to ' + dm(to)); if (back) paymentsDialog(p.from);
      }]], { quiet: true });
  }
  let redraw = null;
  /** One line for each pay period. A tap opens what was paid; a double tap on the note changes it there. */
  function paymentsDialog(open) {
    let edit = -1, noteAt = '', tap = ['', 0];
    const list = h('div', { class: 'pays' }), dlg = dialog('Payments', [list], [['green', 'Close']], { big: true, quiet: true, closed: () => { redraw = null; } });
    const go = f => dlg.leave(() => { f(); draw(); });
    const save = (btnEl, a, q, msg) => { btnEl.disabled = true; btnEl.classList.add('wait'); dlg.err.textContent = ''; api(a, Object.assign({ worker: W().key }, q)).then(j => { edit = -1; noteAt = ''; took(j, msg); draw(); }, e => { dlg.err.textContent = e.message; btnEl.disabled = false; btnEl.classList.remove('wait'); }); };
    function payRow(w, p, [i, share]) {
      const x = w.payments[i];
      if (edit === i) {
        const a = h('input', { type: 'number', min: '0', step: '0.01', value: x.amount.toFixed(2) }), on = h('input', { type: 'date', value: x.on }), n = h('input', { type: 'text', maxlength: '300', value: x.note }), id = { from: x.from, to: x.to, was: x.amount, wasOn: x.on };
        return h('div', { class: 'pay1 ed' }, h('div', { class: 'form' }, field('Paid amount ($)', a), field('Paid on', on, 'Can stay empty')), field('Cash or cheque no.', n),
          h('div', { class: 'line' }, p.pays.length > 1 || x.status === 'Part' ? h('button', { type: 'button', class: 'link red first', onclick: e => save(e.currentTarget, 'payment', Object.assign({ remove: true }, id), 'Payment removed') }, 'Remove this payment') : null, h('span', { class: 'grow' }), btn('small', () => go(() => { edit = -1; }), 'Cancel'), btn('green small', e => save(e.currentTarget, 'payment', { ...id, amount: a.value, on: on.value, note: n.value }, 'Saved'), 'Save')));
      }
      return h('div', { class: 'pay1' }, h('b', null, money(x.amount)), x.from === p.from && x.to === p.to ? null : h('span', null, range(x.from, x.to) + (share !== x.amount ? ' (' + money(share) + ' for this period)' : '')),
        h('span', { class: 'mut' }, x.on ? 'Paid on ' + dm(x.on) : 'Paid date not recorded' + (x.marked ? ', marked ' + dm(x.marked) : '')), x.note ? h('span', { class: 'mut' }, x.note) : null, h('button', { type: 'button', class: 'link', onclick: () => go(() => { edit = i; }) }, 'Change'));
    }
    /** One more payment for this period: an advance, or the rest of it. */
    function addRow(p) {
      const left = r2(p.amount - (p.paid || 0)), a = h('input', { type: 'number', min: '0', step: '0.01', value: p.to < S.d.today && left > 0 ? left.toFixed(2) : '' }), on = h('input', { type: 'date', value: S.d.today }), n = h('input', { type: 'text', maxlength: '300' });
      return h('div', { class: 'pay1 ed' }, h('div', { class: 'form' }, field('Amount ($)', a), field('Paid on', on)), field('Cash or cheque no.', n),
        h('div', { class: 'line' }, h('span', { class: 'grow' }), btn('small', () => go(() => { edit = -1; }), 'Cancel'), btn('green small', e => save(e.currentTarget, 'payment', { add: true, from: p.from, amount: a.value, on: on.value, note: n.value }, 'Payment added'), 'Add payment')));
    }
    function line(w, p) {
      const diff = p.paid === null ? 0 : r2(p.amount - p.paid), full = p.state === 'Paid', on = open === p.from, run = p.to >= S.d.today, dates = [...new Set(p.pays.map(([i]) => w.payments[i].on))].sort(), none = dates.includes('');
      const last = p.pays.map(([i]) => w.payments[i]).find(x => x.to === w.paidTo);
      const flip = () => go(() => { open = on ? '' : p.from; edit = -1; noteAt = ''; });
      const noteTap = e => { e.stopPropagation(); const n = Date.now(); if (e.detail === 0 || !p.note || tap[0] === p.from && n - tap[1] < 500) { tap = ['', 0]; go(() => { noteAt = p.from; }); setTimeout(() => { const t = list.querySelector('.pnote textarea'); if (t) { t.focus(); t.setSelectionRange(t.value.length, t.value.length); } }, 0); } else tap = [p.from, n]; };
      const t = noteAt === p.from ? h('textarea', { rows: '2', maxlength: '500', value: p.note, 'aria-label': 'Note for ' + range(p.from, p.to) }) : null;
      return h('div', { class: 'pl' + (on ? ' on' : '') }, h('div', { class: 'plr', onclick: flip },
        h('button', { type: 'button', class: 'dbtn pd1', 'aria-expanded': on ? 'true' : 'false' }, md(p.from) + ' – ' + md(p.to), h('small', null, [...new Set([p.from.slice(0, 4), p.to.slice(0, 4)])].join(' – '))), h('span', { class: 'pdays' }, plural(p.days, 'day')),
        h('span', { class: 'pamt' }, full && diff ? [h('s', null, money(p.paid)), h('b', { class: 'new' }, money(p.amount)), h('small', { class: diff > 0 ? 'due' : 'xtra' }, (diff > 0 ? '+' : '−') + diffText(diff))] : [h('b', null, money(p.amount)), p.state === 'Part paid' ? h('small', { class: 'due' }, money(p.paid) + ' paid') : null]),
        h('span', { class: 'pst' }, p.state ? h('span', { class: 'tag' + (full ? '' : ' grey') }, p.state) : h('span', { class: 'tag grey' }, run ? 'Running' : 'Not paid')),
        h('span', { class: 'pon' }, p.pays.length ? (dates.some(Boolean) ? [h('span', { class: 'mut ph' }, 'Paid on '), dates.filter(Boolean).map(x => dm(x)).join(', ')] : h('span', { class: 'mut' }, h('span', { class: 'dk' }, 'Not recorded'), h('span', { class: 'ph' }, 'Paid date not recorded'))) : h('span', { class: 'mut' }, 'Cheque ' + md(p.cheque)), p.pays.length && none && dates.length > 1 ? h('span', { class: 'mut' }, ' + not recorded') : null),
        t ? h('span', { class: 'pnote ed', onclick: e => e.stopPropagation() }, t, h('span', { class: 'line' }, h('span', { class: 'grow' }), btn('small', () => go(() => { noteAt = ''; }), 'Cancel'), btn('green small', e => save(e.currentTarget, 'days', { days: [], periods: [{ from: p.from, to: p.to, note: t.value }] }, 'Note saved'), 'Save')))
          : h('span', { class: 'pnote', onclick: e => e.stopPropagation() }, h('button', { type: 'button', class: 'ntap' + (p.note ? '' : ' none1'), title: p.note ? 'Double tap to change the note' : 'Add a note', onclick: noteTap }, p.note || 'Add note'))),
        on ? h('div', { class: 'plx' }, p.pays.map(x => payRow(w, p, x)), edit === 'add' ? addRow(p) : null, !p.pays.length && edit !== 'add' ? h('p', { class: 'mut' }, run ? 'This period is still running.' : 'Nothing paid yet.') : null,
          h('div', { class: 'line' }, btn('small', () => go(() => setTimeout(() => { closeDialog(); guard(() => { S.mode = 'period'; S.from = p.from; render(); }); }, 0)), 'Open these days'),
            !full && p.days && !run ? btn('green small', () => go(() => setTimeout(() => nPend() ? toast('Confirm or discard your changes first.', false, true) : paidDialog(p, true), 0)), 'Mark paid') : null,
            edit === 'add' ? null : btn('small', () => go(() => { edit = 'add'; }), ic('plus'), 'Add payment'),
            last && p.pays.length === 1 ? h('button', { type: 'button', class: 'link red', onclick: e => save(e.currentTarget, 'paid', { remove: true }, 'Paid mark removed') }, 'Remove paid mark') : null)) : null);
    }
    function draw() {
      const w = W(), y = dlg.main.scrollTop, t = S.d.today;
      const l = periods(w).filter(p => p.days || p.paid !== null || p.note || w.status === 'Active' && p.from <= t && p.to >= t).reverse();
      list.replaceChildren(h('div', { class: 'plh' }, ['Pay period', 'Days', 'Amount', 'Status', 'Paid on', 'Note'].map(x => h('span', { class: x === 'Amount' ? 'num' : null }, x))), ...l.map(p => line(w, p)), h('p', { class: 'hint' }, l.length ? 'Tap a line to open it. Double tap a note to change it.' : 'Nothing here yet.'));
      dlg.main.scrollTop = y; dlg.clean();
    }
    redraw = draw; draw();
    const o = open && list.querySelector('.pl.on'); if (o && o.scrollIntoView) o.scrollIntoView({ block: 'nearest' });
  }

  // ---------- manage / new worker ----------
  function employed(a, b) {
    if (!a) return '—';
    const x = D(a), y = D(b && b < S.d.today ? b : S.d.today);
    if (y < x) return '—';
    let m = (y.getUTCFullYear() - x.getUTCFullYear()) * 12 + y.getUTCMonth() - x.getUTCMonth();
    if (y.getUTCDate() < x.getUTCDate()) m--;
    if (m < 1) return plural(Math.round((y - x) / 864e5) + 1, 'day');
    const yr = Math.floor(m / 12); m %= 12;
    return [yr ? plural(yr, 'year') : '', m ? plural(m, 'month') : ''].filter(Boolean).join(' ');
  }
  const sel = (opts, v) => { const s = h('select', null, opts.map(o => h('option', { value: o }, o))); s.value = v; return s; };
  const ROLES = ['Plumber', 'Electrician', 'Helper', 'Co-op student', 'Office'];
  async function manageDialog(isNew) {
    const w = isNew ? null : W(), last = isNew ? { as: 'Paid', type: 'Flat day', rate: null, period: 'Biweekly' } : w.settings[w.settings.length - 1], t = S.d.today;
    const f = {
      name: h('input', { type: 'text', maxlength: '60', value: isNew ? '' : w.name, readonly: !isNew }), role: sel([...new Set([...(isNew || w.role ? [] : ['']), ...ROLES, ...(isNew ? [] : [w.role])])], isNew ? 'Helper' : w.role),
      status: sel(['Active', 'Not active'], isNew ? 'Active' : w.setStatus), start: h('input', { type: 'date', value: isNew ? t : w.startDate }), end: h('input', { type: 'date', value: isNew ? '' : w.endDate }),
      pin: h('input', { type: 'text', inputmode: 'numeric', maxlength: '8', autocomplete: 'off', placeholder: '4 to 8 numbers' }),
      as: sel(['Paid', 'Unpaid', 'Co-op student'], last.as), type: sel(['Flat day', 'Hourly'], last.type), rate: h('input', { type: 'number', min: '0', step: '0.01', value: last.rate === null ? '' : last.rate }), period: sel(['Weekly', 'Biweekly'], last.period),
    };
    let oldPin = '';
    const newPin = btn('ghost small', () => { let p = ''; const r = new Uint32Array(1); crypto.getRandomValues(r); p = String(100000 + r[0] % 900000).slice(0, 4); f.pin.value = p; }, 'New PIN');
    const applyBox = h('div', { class: 'apply', hidden: true }), rateF = field('Rate ($)', f.rate, 'per full day'), typeF = field('Pay type', f.type);
    let mode = 'new';
    const newDate = h('input', { type: 'date', value: t });
    newDate.addEventListener('input', paint);
    const nextPeriod = () => { const p = w.periods[w.periods.length - 1]; return addD(p.to, 1); };
    let touched = false; newDate.addEventListener('input', () => { touched = true; });
    const changed = () => !isNew && (f.as.value !== last.as || f.type.value !== last.type || (f.as.value === 'Paid' ? Number(f.rate.value || 0) !== Number(last.rate || 0) : false) || f.period.value !== last.period);
    const from = () => mode === 'new' ? newDate.value : last.from || 'start';
    function paint() {
      const paid = f.as.value === 'Paid';
      typeF.hidden = !paid; rateF.hidden = !paid; rateF.querySelector('small').textContent = f.type.value === 'Hourly' ? 'per hour' : 'per full day';
      applyBox.hidden = !changed(); if (applyBox.hidden) return;
      if (!touched) newDate.value = f.period.value !== last.period ? nextPeriod() : t;
      const s = { as: f.as.value, type: f.type.value, rate: Number(f.rate.value) || null }, d0 = from();
      const hit = d0 ? w.days.filter(x => d0 === 'start' || x.date >= d0) : [];
      const a = sum(hit, 'amount'), b = hit.reduce((n, x) => n + ((s.as === 'Paid' ? x.ovr : null) ?? calc(x.hours, s) ?? 0), 0), pd = hit.filter(x => x.paid).length;
      const opt = (v, text, extra) => h('label', { class: 'tick' }, h('input', { type: 'radio', name: 'apply', checked: mode === v, onchange: () => { mode = v; paint(); } }), h('span', null, text), extra);
      applyBox.innerHTML = '';
      applyBox.append(h('b', null, 'Where should the new pay setting apply?'), opt('new', 'Only from this day on:', newDate), opt('old', 'Existing days too (' + (last.from ? 'since ' + dm(last.from) : 'all days') + ')'),
        h('p', { class: 'hint' }, hit.length ? 'This changes ' + plural(hit.length, 'existing day') + ': ' + money(a) + ' → ' + money(b) + '.' + (pd ? ' ' + pd + ' of them already marked paid.' : '') : 'No existing day changes.'));
    }
    [f.as, f.type, f.rate, f.period].forEach(x => x.addEventListener('input', paint));
    const dates = h('p', { class: 'hint' });
    const lastDay = !isNew && w.days.length ? w.days[w.days.length - 1].date : '', endF = field('Last day', f.end, lastDay ? 'Last worked ' + day(lastDay) : 'The PIN stops after this day');
    const paintDates = () => {
      const off = f.status.value === 'Not active', e = f.end.value; endF.hidden = !off;
      dates.textContent = 'Time employed: ' + employed(f.start.value, off ? e : '') + (!off ? '' : !e ? '. Choose the last day.' : e >= t ? '. The PIN works up to ' + dm(e) + ', then it stops.' : '. The PIN does not work any more.');
    };
    [f.start, f.end, f.status].forEach(x => x.addEventListener('input', paintDates));
    const { box, clean, dirty } = dialog(isNew ? 'New worker' : 'Manage worker', [h('div', { class: 'form' }, field('Name', f.name), field('Role', f.role), field('Start date', f.start), field('Check-in PIN', h('span', { class: 'pin' }, f.pin, newPin), 'For the check-in page'), field('Status', f.status), endF), dates,
      h('h3', null, 'Pay ', h('small', null, 'The role does not change the pay.')), h('div', { class: 'form' }, field('Paid as', f.as), field('Pay period', f.period), typeF, rateF), applyBox],
      [['ghost', 'Cancel'], ['green', isNew ? 'Add worker' : 'Save', async () => {
        const off = f.status.value === 'Not active';
        if (off && !f.end.value) { f.end.focus(); throw new Error('Choose the last day.'); }
        const q = { new: isNew, name: f.name.value, role: f.role.value, status: f.status.value, start: f.start.value, end: off ? f.end.value : '', as: f.as.value, type: f.type.value, rate: f.as.value === 'Paid' ? f.rate.value : '', period: f.period.value };
        if (isNew || f.pin.value !== oldPin) q.pin = f.pin.value;
        if (changed()) q.applyFrom = from();
        const j = await api('worker', q); closeDialog();
        if (isNew) { S.d = Object.assign(S.d, j); S.w = f.name.value.trim().replace(/\s+/g, ' ').toLowerCase(); S.mode = 'period'; S.from = homePeriod(W()); }
        took(j, isNew ? 'Worker added' : 'Saved');
      }]], Object.assign({ wide: true }, isNew ? { who: '', color: '#101f3c' } : {}));
    paint(); paintDates(); clean();
    if (!isNew && w.hasPin) { f.pin.placeholder = 'Loading…'; try { oldPin = (await api('pin', { worker: w.key })).pin; if (box.isConnected && f.pin.value === '') { const was = dirty(); f.pin.value = oldPin; if (!was) clean(); } } catch (e) { f.pin.placeholder = 'PIN not loaded'; } }
  }

  // ---------- page ----------
  const logo = () => h('img', { class: 'logo', src: '/assets/fateh-logo-clean.webp', alt: 'Fateh Plumbing & Electric' });
  function loginView() {
    const err = h('div', { class: 'err', role: 'alert' }), code = h('input', { inputmode: 'numeric', autocomplete: 'one-time-code', maxlength: '6', placeholder: '••••••', 'aria-label': '6-digit code', hidden: true });
    let busy = false;
    const go = btn('green', async () => {
      if (busy) return; busy = true; go.disabled = true; err.textContent = '';
      try { await api('verify', { code: code.value.trim() }); await start(); } catch (e) { err.textContent = e.message; }
      busy = false; go.disabled = false;
    }, 'Log in'); go.hidden = true;
    const send = btn('green', async () => { send.disabled = true; err.textContent = ''; try { await api('send_code', {}); code.hidden = go.hidden = false; send.textContent = 'Send a new code'; send.className = 'btn ghost'; code.focus(); } catch (e) { err.textContent = e.message; } send.disabled = false; }, 'Send login code to my phone');
    code.addEventListener('input', () => { if (/^\d{6}$/.test(code.value.trim())) go.click(); });
    code.addEventListener('keydown', e => { if (e.key === 'Enter') go.click(); });
    return h('div', { class: 'login' }, logo(), h('h1', null, 'Worker Hours'), h('p', null, 'A 6-digit code comes by text message to the business phone. This computer then stays logged in.'), code, go, send, err);
  }

  // ---------- changing a time or an amount in the list ----------
  // The box stays until he is finished (Enter, or a tap somewhere else). While he types or turns the
  // phone's time wheel the list is not drawn again, so the box never loses the focus.
  let later = 0, held = false, fin = null;
  document.addEventListener('pointerdown', e => { held = true; if (fin && !e.target.closest('.box')) fin(true); }, true);
  ['pointerup', 'pointercancel'].forEach(n => document.addEventListener(n, () => { held = false; }, true));
  // Drawn a moment later: the tap that ended the typing may be on a button, and that button must still be there
  function soon() { clearTimeout(later); later = setTimeout(function go() { if (held) later = setTimeout(go, 100); else render(); }, 250); }
  function openEdit(d, f) { S.ed = { d, f }; render(); }
  function editBox(x, f) {
    const amt = f === 'amount', was = amt ? (x.amount === null ? '' : String(x.amount)) : x[f], before = S.pend[x.date];
    const i = h('input', amt ? { type: 'text', inputmode: 'decimal', class: 'box', value: was, maxlength: '9', autocomplete: 'off' } : { type: 'time', class: 'box', value: was });
    i.setAttribute('aria-label', (amt ? 'Amount' : f === 'start' ? 'Check in' : 'Check out') + ' ' + day(x.date));
    let over = false, touched = false;
    const put = draw => {
      if (i.validity && i.validity.badInput) return draw();
      let v = i.value.trim();
      if (!amt) return edit(x.date, f, v || (f === 'start' ? x.logStart : x.logEnd) || '', draw);
      v = v.replace(/[$,\s]/g, '');
      if (v !== '' && !(/^\d*\.?\d*$/.test(v) && v !== '.' && Number(v) <= 100000)) { toast('Check the amount.', false, true); return draw(); }
      if (v !== '' && x.calc !== null && r2(Number(v)) === x.calc) v = '';   // same as calculated = no change
      edit(x.date, 'amount', v, draw);
    };
    const finish = fin = save => {
      if (over) return; over = true; if (fin === finish) fin = null; S.ed = null;
      if (!save) { if (before) S.pend[x.date] = before; else delete S.pend[x.date]; }
      if (save && (touched || i.value.trim() !== was)) put(soon); else soon();
    };
    i.addEventListener('change', () => { touched = true; if (!over) put(bar); });   // a phone's clock window closes without leaving the box
    i.addEventListener('blur', () => finish(true));
    i.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === 'Escape') { e.preventDefault(); finish(e.key === 'Enter'); render(); } });
    return i;
  }
  const editing = (x, f) => S.ed && S.ed.d === x.date && S.ed.f === f;
  function timeCell(x, f) {
    const v = x[f], cls = f === 'start' ? 'in' : 'out', mine = v && v !== (f === 'start' ? x.logStart : x.logEnd);
    if (editing(x, f)) return h('td', { class: 'num ' + cls }, editBox(x, f));
    const was = f === 'start' ? x.logStart : x.logEnd;
    return h('td', { class: 'num ' + cls }, mine ? was ? h('s', { title: 'Original time' }, t12(was)) : h('small', { class: 'added' }, 'Added') : null, h('button', { type: 'button', class: 'tap' + (!v ? ' miss' : mine ? ' mine' : ''), title: 'Change ' + (f === 'start' ? 'check in' : 'check out'), disabled: x.skip, onclick: () => openEdit(x.date, f) }, v ? t12(v) : x.need === 'Working now' ? '…' : '?'));
  }
  function amountCell(x) {
    if (editing(x, 'amount')) return h('td', { class: 'num amt' }, h('span', { class: 'usd' }, '$', editBox(x, 'amount')));
    const mine = x.ovr !== null, none = x.amount === null;
    if (none && x.need === 'Working now') return h('td', { class: 'num amt' }, '—');
    return h('td', { class: 'num amt' }, mine && x.calc !== null && x.calc !== x.ovr ? h('s', null, money(x.calc)) : null, h('button', { type: 'button', class: 'tap' + (none ? ' miss' : mine ? ' mine' : ''), title: 'Change the amount', disabled: x.skip, onclick: () => openEdit(x.date, 'amount') }, none ? (x.need ? 'Not counted' : 'Set amount') : money(x.amount)));
  }
  function dayRow(w, x, paid) {
    const open = () => dayDialog(x.date), t = x.review ? 'Review note' : x.need;
    const tag = x.skip ? h('span', { class: 'tag grey' }, 'Removed') : t === 'Working now' ? h('span', { class: 'tag' }, t) : t ? h('button', { type: 'button', class: 'tag bad', onclick: open }, t) : null;
    return h('tr', { class: (x.dirty ? 'dirty ' : '') + (x.skip ? 'gone' : '') },
      h('td', { class: 'date' }, h('button', { type: 'button', class: 'dbtn', title: 'Open this day', onclick: open }, day(x.date)),
        x.logNote || x.note || x.job ? h('button', { type: 'button', class: 'iconbtn mark', title: 'Read the note', 'aria-label': 'Note ' + day(x.date), onclick: open }, ic('note')) : null, x.paid ? h('span', { class: 'pd' }, 'Paid') : null),
      timeCell(x, 'start'), timeCell(x, 'end'), h('td', { class: 'brk' }, x.break ? '30 min' : ''), h('td', { class: 'num hr' }, x.hours === null ? '' : [hrs(x.hours), h('span', { class: 'u' }, ' h')]),
      paid ? amountCell(x) : null, h('td', { class: 'tags' }, tag));
  }

  /**
   * A finger on the dates of the strip: from right to left = the next period, from left to right = the one before (like turning a page).
   * Same limits and same question about unsaved changes as the arrows. The worker list, the view buttons and the
   * edge of the screen (the phone's own "back") are left alone, and up and down still scrolls the page.
   */
  function swipe(go, can) {
    let x0 = null, y0 = 0, dx = 0, on = false, b = null;
    const end = ok => { const n = -Math.sign(dx), far = Math.abs(dx) >= 45, was = on; x0 = null; on = false; dx = 0;
      if (!was) return;
      b.style.transform = ''; b.style.opacity = '';
      if (!ok || !far || !can(n)) return;
      go(n);
      const now = document.querySelector('.when b'); if (now && !document.querySelector('.modal')) now.classList.add(n < 0 ? 'inl' : 'inr');
    };
    return {
      ontouchstart: e => {
        const t = e.touches[0]; if (on) end(false); x0 = null;
        if (e.touches.length > 1 || e.target.closest('.who, .seg') || t.clientX < 24 || t.clientX > window.innerWidth - 24) return;
        x0 = t.clientX; y0 = t.clientY; dx = 0; b = e.currentTarget.querySelector('.when b');
      },
      ontouchmove: e => {
        if (x0 === null) return;
        const t = e.touches[0], y = t.clientY - y0; dx = t.clientX - x0;
        if (e.touches.length > 1) return end(false);
        if (!on) { if (Math.abs(dx) < 10 && Math.abs(y) < 10) return; if (Math.abs(dx) < Math.abs(y) * 1.3) { x0 = null; return; } on = true; }
        if (e.cancelable) e.preventDefault();   // the page does not move, and the finger's end is not a tap on an arrow
        const more = can(-Math.sign(dx)), k = more ? .6 : .15;   // the dates go with the finger
        b.style.transform = 'translateX(' + Math.max(-70, Math.min(70, dx * k)).toFixed(0) + 'px)'; b.style.opacity = more ? String(Math.max(.45, 1 - Math.abs(dx) / 200)) : '';
      },
      ontouchend: () => end(true), ontouchcancel: () => end(false),
    };
  }

  function page() {
    const w = W(), d = S.d, paid = w.settings.some(s => s.as === 'Paid'), yr = S.mode === 'year', fix = S.mode === 'fix', p = P(w), all = allDays(w), live = all.filter(x => !x.skip);
    const a = yr ? S.year + '-01-01' : p.from, b = yr ? S.year + '-12-31' : p.to;
    const list = (fix ? all.filter(x => look(x) || x.dirty) : all.filter(x => x.date >= a && x.date <= b)).reverse();
    const inR = list.filter(x => !x.skip), ok = counts(inR), H = r2(sum(ok, 'hours')), A = r2(sum(ok, 'amount'));
    const Y = yr ? S.year : Number(p.to.slice(0, 4)) > Number(thisYear()) ? Number(thisYear()) : Number(p.to.slice(0, 4)), ytd = counts(live.filter(x => x.date.slice(0, 4) === String(Y) && (yr || x.date <= p.to)));
    const reds = live.filter(look).length, state = isPeriodOf(p), i = periods(w).indexOf(p);
    const prev = yr ? years(w).includes(S.year - 1) : i > 0, next = yr ? years(w).includes(S.year + 1) : i < periods(w).length - 1;
    const step = n => guard(() => { if (yr) S.year += n; else S.from = periods(w)[i + n].from; if (fix) S.mode = 'period'; render(); });
    const f = document.createDocumentFragment();
    f.append(h('header', { class: 'top' }, h('h1', null, 'Worker Hours'), d.copy ? h('span', { class: 'copy' }, 'Test copy') : null, h('span', { class: 'grow' }), logo()));
    // strip: worker, view, dates
    const ws = h('select', { 'aria-label': 'Worker', onchange: e => { const v = e.target.value; e.target.value = S.w; guard(() => { S.w = v; if (S.mode === 'fix') S.mode = 'period'; S.from = homePeriod(W()); S.year = homeYear(W()); render(); }); } });
    for (const [t, st] of [['Active', true], ['Not active', false]]) { const l = d.workers.filter(x => (x.status === 'Active') === st); if (l.length) ws.append(h('optgroup', { label: t }, l.map(x => h('option', { value: x.key, style: 'color:' + colorOf(x) }, x.name)))); }
    ws.value = S.w;
    const seg = (m, t) => h('button', { type: 'button', class: (m === 'year') === yr ? 'on' : '', 'aria-pressed': (m === 'year') === yr ? 'true' : 'false', onclick: () => { S.mode = m; if (m === 'year') S.year = years(w).includes(Y) ? Y : years(w)[0]; render(); } }, t);
    f.append(h('nav', Object.assign({ class: 'strip' }, swipe(n => (n < 0 ? prev : next) && step(n), n => n < 0 ? prev : next)), h('span', { class: 'who' }, ws), h('span', { class: 'seg', role: 'group', 'aria-label': 'View' }, seg('period', w.now.period), seg('year', 'Yearly')),
      h('span', { class: 'when' }, h('button', { type: 'button', 'aria-label': 'Previous', disabled: !prev, onclick: () => step(-1) }, ic('left')), h('b', null, yr ? S.year : rangeY(a, b)), h('button', { type: 'button', 'aria-label': 'Next', disabled: !next, onclick: () => step(1) }, ic('right')))));
    // days to review: always in view
    if (fix) f.append(h('button', { type: 'button', class: 'rev back', onclick: () => { S.mode = 'period'; render(); } }, ic('left'), h('b', null, reds ? plural(reds, 'day') + ' to review' : 'All reviewed'), h('span', { class: 'grow' }), 'Back'));
    else if (reds) f.append(h('button', { type: 'button', class: 'rev', onclick: () => { S.mode = 'fix'; render(); } }, h('b', null, plural(reds, 'day') + ' to review'), h('span', { class: 'grow' }), 'Show', ic('right')));
    // totals
    const big = (v, l) => h('div', { class: 'big' }, h('b', null, v), h('small', null, l)), brief = plural(ok.length, 'day') + ' · ' + hrs(H) + ' h' + (paid ? ' · ' + money(A) : '');
    const canPay = paid && !yr && p.state !== 'Paid', left = !paid || yr || p.paid === null || canPay ? 0 : r2(A - p.paid), to = p.to < d.today ? p.to : d.today;
    if (!fix) f.append(section('period', yr ? 'Year ' + S.year : 'Pay period', isOpen('period') ? (state === 'running' && !yr ? 'Not finished yet' : '') : brief,
      h('div', { class: 'bigs' }, big(ok.length, ok.length === 1 ? 'day' : 'days'), big(hrs(H), 'hours'), paid ? big(money(A), 'amount') : big(w.now.as, 'no pay')),
      paid ? h('div', { class: 'line' }, h('span', null, w.paidTo ? ['Paid up to ', h('b', null, dm(w.paidTo))] : 'Not marked paid yet'), h('button', { type: 'button', class: 'link', onclick: () => paymentsDialog(yr ? '' : p.from) }, 'Payments'), h('span', { class: 'grow' }),
        yr ? null : h('span', { class: 'paidbox' }, p.pays.length ? h('span', { class: 'paidinfo' }, h('b', null, money(p.paid)), ' paid ' + paidOn(w, p)) : null, canPay ? h('button', { type: 'button', class: 'btn small', disabled: !ok.length || nPend() > 0, title: nPend() ? 'Confirm your changes first' : '', onclick: () => paidDialog(p) }, 'Mark paid to ' + dm(to)) : [left ? h('button', { type: 'button', class: 'tag bad', onclick: () => paymentsDialog(p.from) }, diffText(left)) : null, h('span', { class: 'tag' }, ic('check'), 'Paid')])) : null));
    // days
    const cols = paid ? 7 : 6, body = [];
    if (yr) for (const q of periods(w).filter(x => x.to >= a && x.from <= b).reverse()) {
      const l = list.filter(x => x.date >= q.from && x.date <= q.to); if (!l.length) continue;
      const g = counts(l); body.push(h('tr', { class: 'gap' }, h('td', { colspan: cols }, h('button', { type: 'button', class: 'link', onclick: () => { S.mode = 'period'; S.from = q.from; render(); } }, range(q.from, q.to)), h('span', null, plural(g.length, 'day') + ' · ' + hrs(sum(g, 'hours')) + ' h' + (paid ? ' · ' + money(sum(g, 'amount')) : '')))));
      l.forEach(x => body.push(dayRow(w, x, paid)));
    } else list.forEach(x => body.push(dayRow(w, x, paid)));
    if (!body.length) body.push(h('tr', null, h('td', { class: 'none', colspan: cols }, fix ? 'Nothing left to review.' : 'No work days.')));
    const table = h('div', { class: 'tw days' + (yr || fix ? ' tall' : '') }, h('table', { class: 'days' }, h('thead', null, h('tr', null, ['Day', 'Check in', 'Check out', 'Break'].map(x => h('th', { class: x[0] === 'C' ? 'num' : null }, x)), h('th', { class: 'num' }, 'Hours'), paid ? h('th', { class: 'num' }, 'Amount') : null, h('th', null, h('span', { class: 'sr' }, 'Review')))), h('tbody', null, body)));
    const foot = h('div', { class: 'line' }, btn('small', addDayDialog, ic('plus'), 'Add day'), paid && inR.some(x => x.ovr !== null && x.calc !== null && x.ovr !== x.calc) ? btn('small', () => resetDialog(list), ic('reset'), 'Reset amounts') : null, h('span', { class: 'grow' }), h('small', { class: 'hint' }, 'Tap a time or amount to change it'));
    const pnote = yr || fix ? null : h('div', { class: 'pernote' }, field('Period note', noteBox(p, { placeholder: 'Add a note for this pay period', onchange: e => { setNote(p, e.target.value); soon(); } })));
    f.append(fix ? h('section', { class: 'sec on' }, h('div', { class: 'sb' }, table)) : section('days', 'Days', isOpen('days') ? '' : plural(ok.length, 'day'), table, pnote, foot));
    if (!fix) {
      // year so far, averages
      const kv = (k, v) => h('div', { class: 'kv' }, h('small', null, k), h('b', null, v));
      f.append(section('more', yr ? 'Averages' : 'Year so far and averages', '', h('div', { class: 'kvs' }, yr ? null : [kv(Y + ' days', ytd.length), kv(Y + ' hours', hrs(sum(ytd, 'hours'))), paid ? kv(Y + ' amount', money(r2(sum(ytd, 'amount')))) : null],
        kv('Average hours a day', ok.length ? hrs(H / ok.length) : '—'), paid ? kv('Average amount a day', ok.length ? money(r2(A / ok.length)) : '—') : null)));
      // employment
      const s = w.now, pay = s.as === 'Paid' ? (s.rate ? money(s.rate).replace('.00', '') + (s.type === 'Hourly' ? ' an hour' : ' a day') : 'Rate not set') : s.as;
      f.append(section('job', 'Employment information', '', h('div', { class: 'kvs' }, kv('Role', w.role || '—'), kv('Status', w.setStatus !== w.status ? 'Active until ' + dm(w.endDate) : w.status), kv('Start date', w.startDate ? dm(w.startDate, 1) : '—'), w.endDate ? kv('Last day', dm(w.endDate, 1)) : null, kv('Time employed', employed(w.startDate, w.endDate)), kv('Pay', pay), kv('Pay period', s.period)),
        h('div', { class: 'line' }, btn('small', () => guard(() => { render(); manageDialog(false); }), ic('gear'), 'Manage worker'))));
      // tools
      f.append(section('tools', 'Tools', '', h('div', { class: 'line' }, btn('small', () => guard(() => { render(); manageDialog(true); }), ic('plus'), 'New worker'), h('a', { class: 'btn small', href: d.cheque, target: '_blank', rel: 'noopener' }, 'Print cheque', ic('out')), h('a', { class: 'btn small', href: d.sheet, target: '_blank', rel: 'noopener' }, 'Google Sheet', ic('out')),
        btn('small', () => guard(async () => { try { await api('logout', {}); } catch (e) { /* already out */ } S.login = true; render(); }), 'Log out')),
      d.undo ? h('div', { class: 'line hint' }, h('span', null, 'Last change: ' + d.undo.label), h('button', { type: 'button', class: 'link', onclick: () => dialog('Undo the last change?', [h('p', null, d.undo.label)], [['ghost', 'Cancel'], ['green', 'Undo', () => { closeDialog(); doUndo(); }]], { who: '' }) }, 'Undo')) : null, h('div', { class: 'hint', id: 'sync' }, S.sync || '')));
    }
    return f;
  }
  /** "Confirm changes" shows only while something has changed. */
  function bar() {
    const old = document.querySelector('.savebar'), on = !S.login && nPend() > 0;
    document.body.classList.toggle('pending', on);
    if (!on) { if (old) old.remove(); return; }
    if (old) { old.firstChild.lastChild.textContent = pendText(); return; }
    document.body.append(h('div', { class: 'savebar', role: 'status' }, h('span', null, h('b', null, W().name.split(' ')[0] + ': '), h('span', null, pendText())), h('button', { type: 'button', class: 'link', onclick: () => { S.pend = {}; S.notes = {}; render(); } }, 'Discard'), h('span', { class: 'grow' }), btn('green big', saveDialog, 'Confirm changes')));
    const b = document.querySelector('.box'); if (b && b.scrollIntoView) b.scrollIntoView({ block: 'nearest' });   // not behind the bar
  }
  function render() {
    if (fin) { const ed = S.ed; fin(true); S.ed = ed; }   // a box still open: what was typed is kept
    clearTimeout(later); bar();
    const old = document.querySelector('.tw.days'), y = old ? old.scrollTop : 0, key = S.w + S.mode + S.from + S.year, wy = window.scrollY;
    app.innerHTML = '';
    if (S.login) return app.append(loginView());
    const c = colorOf(W()), tc = document.querySelector('meta[name=theme-color]'); paintWorker(document.documentElement, c); if (tc) tc.setAttribute('content', c);
    app.append(page());
    const t = document.querySelector('.tw.days'); if (t && render.key === key) t.scrollTop = y;
    render.key = key; window.scrollTo(0, wy);
    if (S.ed) { const i = app.querySelector('input.box'); if (i) { i.focus({ preventScroll: true }); if (i.type === 'text') i.select(); else if (touch() && i.showPicker) try { i.showPicker(); } catch (e) { /* the phone opens it on a tap */ } } else S.ed = null; }
  }
  if (window.matchMedia) window.matchMedia('(max-width: 700px)').addEventListener('change', () => { if (S.d && !S.ed && !document.querySelector('.modal')) render(); });
  window.addEventListener('beforeunload', e => { if (nPend()) { e.preventDefault(); e.returnValue = ''; } });

  async function start() {
    const j = await api('data');
    S.d = j; S.login = false; S.pend = {}; S.notes = {}; S.ed = null;
    if (!W()) S.w = j.workers[0].key;
    S.from = homePeriod(W()); S.year = homeYear(W()); render(); sync();
  }
  (async () => {
    try { const s = await api('status'); if (!s.in) { S.login = true; return render(); } await start(); }
    catch (e) { if (!S.login) app.innerHTML = '', app.append(h('div', { class: 'login' }, logo(), h('h1', null, 'Worker Hours'), h('p', { class: 'err' }, e.message), btn('green', () => location.reload(), 'Try again'))); }
  })();
})();
