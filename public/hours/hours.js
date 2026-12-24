// Worker hours dashboard. Talks to /hours/api.php; the Google Sheet is the store.
(function () {
  'use strict';
  const S = { d: null, w: '', year: 0, mode: 'period', from: '', pend: {}, login: false, busy: false, noteDraft: null };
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
  const day = (s, y) => { const d = D(s); return DN[d.getUTCDay()] + ' ' + d.getUTCDate() + ' ' + MN[d.getUTCMonth()] + (y ? ' ' + d.getUTCFullYear() : ''); };
  const dm = (s, y) => { const d = D(s); return d.getUTCDate() + ' ' + MN[d.getUTCMonth()] + (y ? ' ' + d.getUTCFullYear() : ''); };
  function range(a, b) {
    const x = D(a), y = D(b);
    if (x.getUTCFullYear() !== y.getUTCFullYear()) return dm(a, 1) + ' – ' + dm(b, 1);
    return (x.getUTCMonth() === y.getUTCMonth() ? x.getUTCDate() : dm(a)) + '–' + dm(b, 1);
  }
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
      o.need = good ? '' : !o.start ? 'Check in missing' : !o.end ? 'Check out missing' : 'Check the times';
    }
    if ('amount' in p) o.ovr = p.amount === '' ? null : Number(p.amount);
    if (o.ovr !== null) { if (o.need !== 'Working now') o.need = ''; }
    else if (o.hours === null && !o.need) o.need = 'Enter the amount or times';
    o.amount = o.ovr !== null ? o.ovr : o.calc;
    return o;
  }
  function allDays(w) {
    const out = w.days.map(x => shown(w, x)), have = new Set(w.days.map(x => x.date));
    for (const d in S.pend) if (!have.has(d) && !S.pend[d].skip) out.push(shown(w, { date: d, start: '', end: '', s: null, e: null, mins: null, inLog: false, multi: false, break: 0, hours: null, calc: null, ovr: null, amount: null, need: '', note: '', logNote: '', added: true }));
    return out.sort((a, b) => a.date < b.date ? -1 : 1);
  }
  const counts = l => l.filter(x => !x.need && !x.skip);
  const nPend = () => Object.keys(S.pend).length;

  // ---------- period ----------
  const periods = w => w.periods;
  const P = w => periods(w).find(p => p.from === S.from);
  function homePeriod(w) {   // the last finished pay period; the running one if there is no other
    const t = S.d.today, done = periods(w).filter(p => p.to < t);
    if (!w.days.length) return periods(w)[periods(w).length - 1].from;
    const last = done[done.length - 1], worked = done.filter(p => p.days);
    if (last && !last.days && w.status !== 'Active' && worked.length) return worked[worked.length - 1].from;
    return (last || periods(w)[periods(w).length - 1]).from;
  }
  const isPeriodOf = p => p.to < S.d.today ? 'done' : p.from <= S.d.today ? 'running' : 'future';
  function years(w) { const y = new Set([Number(S.d.today.slice(0, 4))]); w.days.forEach(d => y.add(Number(d.date.slice(0, 4)))); return [...y].sort((a, b) => b - a); }

  function guard(go) {   // nothing is lost by a wrong click
    if (!nPend()) return go();
    dialog('Changes not saved', [h('p', null, plural(nPend(), 'changed day') + ' of ' + W().name + ' not saved yet.')],
      [['ghost', 'Stay here'], ['ghost', 'Discard', () => { S.pend = {}; go(); }], ['green', 'Save…', () => { setTimeout(saveDialog, 0); }]]);
    render();
  }

  // ---------- dialogs ----------
  function closeDialog() { const m = document.querySelector('.modal'); if (m) m.remove(); }
  /** buttons: [class, text, action]; the action may return a promise, an error keeps the window open. */
  function dialog(title, body, buttons, wide) {
    closeDialog();
    const err = h('div', { class: 'err', role: 'alert' });
    const row = h('div', { class: 'dlg-btns' });
    const box = h('div', { class: 'dlg' + (wide ? ' wide' : ''), role: 'dialog', 'aria-modal': 'true', 'aria-label': title }, h('div', { class: 'dlg-head' }, h('h2', null, title), h('button', { type: 'button', class: 'iconbtn', 'aria-label': 'Close', onclick: closeDialog }, ic('x'))), h('div', { class: 'dlg-body' }, body), err, row);
    for (const [cls, text, act] of buttons) row.append(btn(cls, async e => {
      if (!act) return closeDialog();
      const b = e.currentTarget; err.textContent = '';
      [...row.children].forEach(x => { x.disabled = true; }); b.classList.add('wait');
      try { const keep = await act(); if (keep !== 'keep') { if (box.isConnected) closeDialog(); return; } } catch (x) { err.textContent = x.message; }
      [...row.children].forEach(x => { x.disabled = false; }); b.classList.remove('wait');
    }, text));
    const m = h('div', { class: 'modal', onkeydown: e => { if (e.key === 'Escape') closeDialog(); } }, box);
    document.body.append(m);
    const f = box.querySelector('.dlg-body input, .dlg-body select') || row.lastChild; if (f) f.focus();
    return { box, err };
  }
  function took(j, msg) { S.d = Object.assign(S.d, j); if (!P(W())) S.from = homePeriod(W()); render(); toast(msg, true); sync(); }
  let syncing = false, again = false;
  async function sync() {   // brings the clean tabs of the sheet up to date, in the background
    if (syncing) { again = true; return; }
    syncing = true; mark('Updating the sheet…');
    try { await api('sync', {}); mark('Sheet up to date'); } catch (e) { mark('Sheet not updated: ' + e.message); }
    syncing = false; if (again) { again = false; sync(); }
  }
  function mark(t) { S.sync = t; const e = document.getElementById('sync'); if (e) e.textContent = t; }

  // ---------- saving days ----------
  function edit(d, f, v) {
    const w = W(), x = w.days.find(y => y.date === d), p = Object.assign({}, S.pend[d]);
    p[f] = v;
    if (x) {   // back to what is saved = no change
      if (f === 'start' && v === x.start) delete p.start;
      if (f === 'end' && v === x.end) delete p.end;
      if (f === 'amount' && (v === '' ? x.ovr === null : x.ovr !== null && Number(v) === x.ovr)) delete p.amount;
      if (f === 'note' && v === x.note) delete p.note;
      if (f === 'skip' && !v) delete p.skip;
      if (!Object.keys(p).length) { delete S.pend[d]; return render(); }
    }
    S.pend[d] = p; render();
  }
  function changeList(w) {
    const rows = [];
    for (const d of Object.keys(S.pend).sort()) {
      const p = S.pend[d], x = w.days.find(y => y.date === d), n = shown(w, x || { date: d, start: '', end: '', s: null, e: null, mins: null, hours: null, calc: null, ovr: null, amount: null, need: '', note: '' });
      const line = (what, a, b) => rows.push(h('tr', null, h('td', null, day(d, 1)), h('td', null, what), h('td', { class: 'old' }, a || '—'), h('td', { class: 'new' }, b || '—')));
      if (p.skip) { line('Remove day', x ? money(x.amount) : '', 'Not worked'); continue; }
      if (!x) line('New day', '', [n.start && n.end ? t12(n.start) + ' – ' + t12(n.end) : '', n.amount !== null ? money(n.amount) : ''].filter(Boolean).join(', '));
      else {
        if ('start' in p) line('Start', t12(x.start), p.start ? t12(p.start) : 'back to the check in');
        if ('end' in p) line('End', t12(x.end), p.end ? t12(p.end) : 'back to the check out');
        if ('amount' in p) line('Override amount', x.ovr === null ? '' : money(x.ovr), p.amount === '' ? 'removed' : money(Number(p.amount)));
        if (n.amount !== x.amount) line('Day amount', money(x.amount), money(n.amount));
      }
      if ('note' in p) line('Note', x ? x.note : '', p.note);
    }
    return rows;
  }
  function saveDialog() {
    const w = W(), a = sum(w.days, 'amount'), n = shownTotal(w);
    const paid = Object.keys(S.pend).filter(d => w.paidTo && d <= w.paidTo).length;
    const conf = w.periods.filter(p => p.confirmed && Object.keys(S.pend).some(d => d >= p.from && d <= p.to && ['start', 'end', 'amount', 'skip'].some(k => k in S.pend[d])));
    dialog('Save these changes?', [h('p', null, w.name), h('div', { class: 'tw' }, h('table', { class: 'chg' }, h('thead', null, h('tr', null, h('th', null, 'Day'), h('th', null, 'Change'), h('th', null, 'Old'), h('th', null, 'New'))), h('tbody', null, changeList(w)))),
      a !== n && w.now.as === 'Paid' ? h('p', { class: 'strong' }, 'Total of all days: ' + money(a) + ' → ' + money(n)) : null,
      paid ? h('p', { class: 'hint' }, plural(paid, 'day') + ' here is already marked paid.') : null,
      conf.length ? h('p', { class: 'hint' }, 'Confirmed ' + (conf.length === 1 ? 'period goes' : 'periods go') + ' back to Estimated: ' + conf.map(p => range(p.from, p.to)).join(', ')) : null],
      [['ghost', 'Cancel'], ['green', 'Yes, save', async () => {
        const j = await api('days', { worker: w.key, days: Object.keys(S.pend).map(d => Object.assign({ date: d }, S.pend[d])) });
        S.pend = {}; closeDialog(); took(j, 'Saved');
      }]], true);
  }
  const shownTotal = w => r2(sum(allDays(w).filter(x => !x.skip), 'amount'));
  async function doUndo() {
    if (nPend()) return toast('Save or discard your open changes first.', false, true);
    try { const j = await api('undo', {}); S.d = Object.assign(S.d, j); if (!W()) S.w = S.d.workers[0].key; if (!P(W())) S.from = homePeriod(W()); render(); toast('Undone'); sync(); } catch (e) { toast(e.message, false, true); }
  }

  // ---------- small windows ----------
  function addDayDialog() {
    const w = W(), p = S.mode === 'period' ? P(w) : null, t = S.d.today, paid = w.now.as === 'Paid';
    const date = h('input', { type: 'date', max: t, min: p ? p.from : null, value: p && p.to < t ? p.to : t }), a = h('input', { type: 'time' }), b = h('input', { type: 'time' }), amt = h('input', { type: 'number', min: '0', step: '0.01', placeholder: 'Optional' }), note = h('input', { type: 'text', maxlength: '300', placeholder: 'Optional' });
    if (p) date.max = p.to < t ? p.to : t;
    dialog('Add a day', [h('p', { class: 'hint' }, 'For a day with no check in at all. Nothing is saved until you press Save.'), h('div', { class: 'form' }, field('Date', date), h('span'), field('Start', a), field('End', b), paid ? field('Override amount ($)', amt) : null, field('Note', note))],
      [['ghost', 'Cancel'], ['green', 'Add day', () => {
        const d = date.value;
        if (!d || d > t) throw new Error('Choose a day up to today.');
        if (w.days.some(x => x.date === d) || S.pend[d]) throw new Error('This day is already in the list. Change it there.');
        if (!!a.value !== !!b.value) throw new Error('Enter both the start and the end time.');
        if (a.value && mins(b.value) - mins(a.value) < 15) throw new Error('End time must be after the start time.');
        if (!a.value && amt.value === '') throw new Error(paid ? 'Enter the times or an amount.' : 'Enter the times.');
        const q = {}; if (a.value) { q.start = a.value; q.end = b.value; } if (amt.value !== '') q.amount = amt.value; if (note.value.trim()) q.note = note.value.trim();
        if (w.skipped.includes(d)) q.skip = false;
        S.pend[d] = q; closeDialog(); render();
      }]]);
  }
  function field(label, el, hint) { return h('label', { class: 'fld' }, h('span', null, label), el, hint ? h('small', null, hint) : null); }
  function noteDialog(x) {
    const i = h('input', { type: 'text', maxlength: '300', value: x.note });
    dialog('Note for ' + day(x.date), [x.logNote ? h('p', { class: 'hint' }, 'From check in: ' + x.logNote) : null, field('Note', i)], [['ghost', 'Cancel'], ['green', 'OK', () => { closeDialog(); edit(x.date, 'note', i.value.trim()); }]]);
  }
  function resetDialog(list) {
    const l = list.filter(x => x.ovr !== null), keep = l.filter(x => x.hours === null && x.calc === null), go = l.filter(x => !keep.includes(x));
    if (!go.length) return toast(l.length ? 'These days have only an amount and no times, so there is nothing to go back to.' : 'No overrides here.');
    dialog('Reset overrides?', [h('p', null, plural(go.length, 'override') + ' will be cleared and the calculated amount used again:'), h('ul', null, go.map(x => h('li', null, day(x.date) + ': ' + money(x.ovr) + ' → ' + money(x.calc)))),
      keep.length ? h('p', { class: 'hint' }, plural(keep.length, 'day') + ' with an amount but no times stays as it is.') : null], [['ghost', 'Cancel'], ['green', 'Reset', () => { closeDialog(); go.forEach(x => { const p = Object.assign({}, S.pend[x.date], { amount: '' }); S.pend[x.date] = p; const o = W().days.find(y => y.date === x.date); if (o && o.ovr === null) { delete p.amount; if (!Object.keys(p).length) delete S.pend[x.date]; } }); render(); }]]);
  }
  function confirmDialog(p, on) {
    const w = W();
    dialog(on ? 'Confirm this period?' : 'Reopen this period?', [h('p', null, w.name + ', ' + range(p.from, p.to)), h('p', { class: 'strong' }, plural(p.days, 'day') + ' · ' + hrs(p.hours) + ' hrs' + (w.now.as === 'Paid' ? ' · ' + money(p.amount) : ''))],
      [['ghost', 'Cancel'], ['green', on ? 'Yes, confirm' : 'Yes, reopen', async () => { const j = await api('period', { worker: w.key, from: p.from, to: p.to, confirm: on }); closeDialog(); took(j, on ? 'Period confirmed' : 'Period reopened'); }]]);
  }
  function paidDialog(p) {
    const w = W(), to = p.to < S.d.today ? p.to : S.d.today, l = w.days.filter(x => x.date > w.paidTo && x.date <= to), red = l.filter(x => x.need).length;
    const missed = w.payments.filter(x => x.status === 'Missed' && x.to <= to), mk = h('input', { type: 'checkbox' }), note = h('input', { type: 'text', maxlength: '300', placeholder: 'Cheque no., cash…  (optional)' });
    dialog('Mark paid up to ' + day(to, 1) + '?', [h('p', null, w.name), h('p', { class: 'strong' }, l.length ? range(l[0].date, to) + ': ' + plural(counts(l).length, 'day') + ', ' + money(sum(l, 'amount')) : 'No days since the last mark'),
      red ? h('p', { class: 'hint' }, plural(red, 'red day') + ' in it is not counted yet.') : null,
      missed.map(m => h('label', { class: 'tick' }, mk, 'Also mark the missed payment of ' + dm(m.from, 1) + ' (' + money(m.amount) + ') as paid')), field('Note', note)],
      [['ghost', 'Cancel'], ['green', 'Yes, mark paid', async () => { const j = await api('paid', { worker: w.key, to, note: note.value, missed: mk.checked }); closeDialog(); took(j, 'Paid up to ' + dm(to, 1)); }]]);
  }
  function paymentsDialog() {
    const w = W(), l = w.payments.slice().reverse();
    dialog('Payments: ' + w.name, [l.length ? h('div', { class: 'tw' }, h('table', { class: 'chg' }, h('thead', null, h('tr', null, ['Days', 'Amount', 'Status', 'Paid on', 'Note'].map(x => h('th', null, x)))), h('tbody', null, l.map(p => h('tr', { class: p.status === 'Missed' ? 'miss' : '' }, h('td', null, p.from === p.to ? dm(p.to, 1) : range(p.from, p.to)), h('td', null, money(p.amount)), h('td', null, p.status), h('td', null, p.on ? dm(p.on, 1) : '—'), h('td', null, p.note)))))) : h('p', null, 'Nothing marked paid yet.')],
      [w.paidTo ? ['ghost', 'Remove the last paid mark', async () => { const j = await api('paid', { worker: w.key, remove: true }); closeDialog(); took(j, 'Paid mark removed'); }] : null, ['green', 'Close']].filter(Boolean), true);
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
  async function manageDialog(isNew) {
    const w = isNew ? null : W(), last = isNew ? { as: 'Paid', type: 'Flat day', rate: null, period: 'Biweekly' } : w.settings[w.settings.length - 1], t = S.d.today;
    const f = {
      name: h('input', { type: 'text', maxlength: '60', value: isNew ? '' : w.name, readonly: !isNew }), role: h('input', { type: 'text', maxlength: '60', list: 'roles', value: isNew ? '' : w.role, placeholder: 'Helper, plumber…' }),
      status: sel(['Active', 'Not active'], isNew ? 'Active' : w.status), start: h('input', { type: 'date', value: isNew ? t : w.startDate }), end: h('input', { type: 'date', value: isNew ? '' : w.endDate }),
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
      applyBox.append(h('b', null, 'Where should the new pay setting apply?'), opt('new', 'Only from this day on:', newDate), opt('old', 'Existing days too (' + (last.from ? 'since ' + dm(last.from, 1) : 'all days') + ')'),
        h('p', { class: 'hint' }, hit.length ? 'This changes ' + plural(hit.length, 'existing day') + ': ' + money(a) + ' → ' + money(b) + '.' + (pd ? ' ' + pd + ' of them already marked paid.' : '') : 'No existing day changes.'));
    }
    [f.as, f.type, f.rate, f.period].forEach(x => x.addEventListener('input', paint));
    const dates = h('p', { class: 'hint' });
    const paintDates = () => { dates.textContent = 'Time employed: ' + employed(f.start.value, f.end.value) + (f.status.value === 'Not active' ? '. This worker cannot check in.' : ''); };
    [f.start, f.end, f.status].forEach(x => x.addEventListener('input', paintDates));
    const { box } = dialog(isNew ? 'New worker' : 'Manage worker', [h('datalist', { id: 'roles' }, ['Plumber', 'Plumber Helper', 'Electrician', 'Electrician Helper', 'Apprentice', 'Co-worker', 'Co-op Student'].map(x => h('option', { value: x }))),
      h('div', { class: 'form' }, field('Name', f.name), field('Role', f.role), field('Status', f.status), field('Check-in PIN', h('span', { class: 'pin' }, f.pin, newPin), S.d.copy ? 'Works on the real check-in page once the live sheet is connected.' : 'For the check-in page on the website.'), field('Start date', f.start), field('End date', f.end)), dates,
      h('h3', null, 'Pay'), h('div', { class: 'form' }, field('Paid as', f.as), field('Pay period', f.period), typeF, rateF), applyBox],
      [['ghost', 'Cancel'], ['green', isNew ? 'Add worker' : 'Save', async () => {
        const q = { new: isNew, name: f.name.value, role: f.role.value, status: f.status.value, start: f.start.value, end: f.end.value, as: f.as.value, type: f.type.value, rate: f.as.value === 'Paid' ? f.rate.value : '', period: f.period.value };
        if (isNew || f.pin.value !== oldPin) q.pin = f.pin.value;
        if (changed()) q.applyFrom = from();
        const j = await api('worker', q); closeDialog();
        if (isNew) { S.d = Object.assign(S.d, j); S.w = f.name.value.trim().replace(/\s+/g, ' ').toLowerCase(); S.mode = 'period'; S.from = homePeriod(W()); }
        took(j, isNew ? 'Worker added' : 'Saved');
      }]], true);
    paint(); paintDates();
    if (!isNew && w.hasPin) { f.pin.placeholder = 'Loading…'; try { oldPin = (await api('pin', { worker: w.key })).pin; if (box.isConnected) f.pin.value = oldPin; } catch (e) { f.pin.placeholder = 'PIN not loaded'; } }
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

  function timeCell(x, f) {
    const v = x[f], open = !!x.need && x.need !== 'Working now' || (x.dirty && f in (S.pend[x.date] || {}));
    const input = val => h('input', { type: 'time', class: 'time', value: val, 'aria-label': (f === 'start' ? 'Start' : 'End') + ' ' + day(x.date), onchange: e => edit(x.date, f, e.target.value) });
    if (open) return h('td', null, input(v));
    const td = h('td', null, h('button', { type: 'button', class: 'tbtn', title: 'Change the time', onclick: () => { const i = input(v); td.innerHTML = ''; td.append(i); i.focus(); i.addEventListener('blur', () => { if (i.value === v) render(); }); } }, v ? t12(v) : '—'));
    return td;
  }
  function dayRow(w, x, paid) {
    const o = h('input', { type: 'number', min: '0', step: '0.01', placeholder: 'Optional', value: x.ovr === null ? '' : x.ovr, 'aria-label': 'Override amount ' + day(x.date), onchange: e => edit(x.date, 'amount', e.target.value), onwheel: e => e.target.blur() });
    const note = [x.note, x.logNote].filter(Boolean).join(' · ');
    return h('tr', { class: (x.need && x.need !== 'Working now' ? 'red ' : '') + (x.dirty ? 'dirty ' : '') + (x.skip ? 'gone' : '') },
      h('td', { class: 'date' }, h('span', { class: 'dd' }, day(x.date), x.paid ? h('span', { class: 'pd', title: 'Paid' }, 'Paid') : null), x.need ? h('span', { class: 'need' }, x.need) : null, note ? h('span', { class: 'nt', title: note }, note) : null),
      timeCell(x, 'start'), timeCell(x, 'end'), h('td', null, x.break ? '30 min' : '—'), h('td', { class: 'num' }, hrs(x.hours)),
      paid ? h('td', { class: 'num' + (x.ovr !== null ? ' off' : '') }, money(x.calc)) : null, paid ? h('td', { class: 'ov' }, h('span', { class: 'usd' + (x.ovr !== null ? ' on' : '') }, '$', o)) : null,
      h('td', { class: 'act' }, x.skip ? btn('ghost small', () => edit(x.date, 'skip', false), 'Keep') : [h('button', { type: 'button', class: 'iconbtn', title: 'Note', 'aria-label': 'Note ' + day(x.date), onclick: () => noteDialog(x) }, ic('pen')),
        h('button', { type: 'button', class: 'iconbtn', title: 'Remove this day', 'aria-label': 'Remove ' + day(x.date), onclick: () => { if (x.added) { delete S.pend[x.date]; render(); } else edit(x.date, 'skip', true); } }, ic('x'))]));
  }

  function page() {
    const w = W(), d = S.d, paid = w.settings.some(s => s.as === 'Paid'), yr = S.mode === 'year', fix = S.mode === 'fix', p = P(w), all = allDays(w), live = all.filter(x => !x.skip);
    const pLabel = w.now.period;
    const a = yr ? S.year + '-01-01' : p.from, b = yr ? S.year + '-12-31' : p.to;
    const list = fix ? all.filter(x => (x.need && x.need !== 'Working now') || x.dirty) : all.filter(x => x.date >= a && x.date <= b);
    const inR = list.filter(x => !x.skip), ok = counts(inR), H = r2(sum(ok, 'hours')), A = r2(sum(ok, 'amount'));
    const ytdEnd = yr ? b : (p.to < S.year + '-12-31' ? p.to : S.year + '-12-31'), ytd = counts(live.filter(x => x.date >= S.year + '-01-01' && x.date <= ytdEnd));
    const reds = live.filter(x => x.need && x.need !== 'Working now').length, state = isPeriodOf(p);
    const yp = periods(w).filter(x => x.days && x.to >= a && x.from <= b);
    const i = periods(w).indexOf(p), prev = yr ? years(w).includes(S.year - 1) : i > 0, next = yr ? years(w).includes(S.year + 1) : i < periods(w).length - 1;
    const step = n => guard(() => { if (yr) S.year += n; else { S.from = periods(w)[i + n].from; S.year = Number(periods(w)[i + n].to.slice(0, 4)) > Number(d.today.slice(0, 4)) ? Number(d.today.slice(0, 4)) : Number(periods(w)[i + n].to.slice(0, 4)); } render(); });
    const f = document.createDocumentFragment();
    // header
    f.append(h('header', { class: 'top' }, h('span', { class: 'mark' }, ic('user')), h('h1', null, 'Worker Hours Dashboard'), d.copy ? h('span', { class: 'copy', title: 'The live sheet is not connected yet' }, 'Test copy') : null, h('span', { class: 'grow' }), logo()));
    // controls
    const ws = h('select', { onchange: e => { const v = e.target.value; e.target.value = S.w; guard(() => { S.w = v; S.mode = S.mode === 'fix' ? 'period' : S.mode; S.from = homePeriod(W()); S.year = Number(S.from.slice(0, 4)); S.noteDraft = null; render(); }); } });
    for (const [t, st] of [['Active', true], ['Not active', false]]) { const l = d.workers.filter(x => (x.status === 'Active') === st); if (l.length) ws.append(h('optgroup', { label: t }, l.map(x => h('option', { value: x.key }, x.name)))); }
    ws.value = S.w;
    const ys = h('select', { onchange: e => { const v = Number(e.target.value); guard(() => { S.year = v; if (S.mode !== 'year') { const l = periods(w).filter(x => x.from <= v + '-12-31' && x.to < d.today); S.from = (l[l.length - 1] || p).from; } render(); }); } }, years(w).map(y => h('option', { value: y }, y))); ys.value = S.year;
    const seg = (m, t) => h('button', { type: 'button', class: S.mode === m ? 'on' : '', 'aria-pressed': S.mode === m ? 'true' : 'false', onclick: () => { S.mode = m; render(); } }, t);
    f.append(h('div', { class: 'ctl' }, h('label', null, 'Worker', ws), btn('ghost', () => guard(() => { render(); manageDialog(true); }), ic('plus'), 'New worker'), h('label', null, 'Year', ys), h('div', { class: 'seg', role: 'group', 'aria-label': 'View' }, seg('period', pLabel), seg('year', 'Yearly')), h('span', { class: 'grow' }), h('a', { class: 'btn ghost', href: d.cheque, target: '_blank', rel: 'noopener' }, 'Print cheque', ic('out'))));
    // period bar
    f.append(h('section', { class: 'bar' }, ic('cal'), h('span', null, h('b', null, 'Today: '), day(d.today, 1)), h('i'), h('span', null, h('b', null, yr ? 'Selected year: ' : 'Selected period: '), yr ? range(a, S.year === Number(d.today.slice(0, 4)) ? d.today : b) : range(a, b), !yr && state === 'running' ? h('span', { class: 'chip' }, 'Running now') : null),
      h('i'), h('span', null, h('b', null, 'Paid up to: '), w.paidTo ? day(w.paidTo, 1) : 'Not marked', ' ', h('button', { type: 'button', class: 'link', onclick: paymentsDialog }, 'Payments')), h('span', { class: 'grow' }),
      h('button', { type: 'button', class: 'btn ghost', disabled: !prev, onclick: () => step(-1) }, ic('left'), 'Previous'), h('button', { type: 'button', class: 'btn ghost', disabled: !next, onclick: () => step(1) }, 'Next', ic('right'))));
    // employment
    const s = w.now, pay = s.as === 'Paid' ? (s.rate ? s.type + ' ' + money(s.rate).replace('.00', '') + (s.type === 'Hourly' ? '/hr' : '/day') : 'Rate not set') : s.as;
    f.append(h('section', { class: 'bar' }, ic('bag'), h('b', null, 'Employment info:'), h('span', null, h('b', null, 'Start date: '), w.startDate ? dm(w.startDate, 1) : 'Not entered'), h('i'), h('span', null, h('b', null, 'End date: '), w.endDate ? dm(w.endDate, 1) : 'Not entered'), h('i'), h('span', null, h('b', null, 'Time employed: '), employed(w.startDate, w.endDate)), h('i'), h('span', null, h('b', null, 'Status: '), w.status), h('i'), h('span', null, h('b', null, 'Pay: '), pay), h('span', { class: 'grow' }), btn('ghost', () => guard(() => { render(); manageDialog(false); }), 'Manage worker')));
    if (reds && !fix) f.append(h('section', { class: 'bar alert' }, ic('warn'), h('span', null, h('b', null, plural(reds, 'day')), (reds === 1 ? ' needs' : ' need') + ' a time or amount. Not counted until you enter it.'), h('span', { class: 'grow' }), btn('red small', () => { S.mode = 'fix'; render(); }, 'Show ' + (reds === 1 ? 'it' : 'them'))));
    if (fix) f.append(h('section', { class: 'bar alert' }, ic('warn'), h('span', null, h('b', null, 'Days to fix. '), 'Type the right time or an amount, or press × if it was not a work day. Then Save.'), h('span', { class: 'grow' }), btn('ghost small', () => { S.mode = 'period'; render(); }, 'Back to ' + pLabel.toLowerCase())));
    // cards
    const est = yr ? (yp.length && yp.every(x => x.confirmed) ? 'Confirmed' : 'Estimated') : p.confirmed && !list.some(x => x.dirty) ? 'Confirmed' : 'Estimated';
    const tag = t => h('span', { class: 'tag' + (t === 'Confirmed' ? ' ok' : '') }, t);
    const card = (icon, label, val, unit, extra) => h('div', { class: 'card' }, h('span', { class: 'ci' }, ic(icon)), h('div', null, h('div', { class: 'cl' }, label), h('div', { class: 'cv' }, val, h('small', null, ' ' + unit)), extra ? h('div', { class: 'cx' }, extra) : null));
    if (!fix) f.append(h('section', { class: 'cards' }, card('clock', 'Total hours', hrs(H), 'hrs'),
      paid ? card('cash', ['Total actual amount ', tag(est)], money(A), '') : card('user', 'Pay', s.as, ''),
      card('cal', 'Days worked · ' + (yr ? 'selected year' : 'selected period'), ok.length, ok.length === 1 ? 'day' : 'days'),
      yr ? card('doc', pLabel + ' periods worked', yp.length, '', yp.filter(x => x.confirmed).length + ' confirmed') : card('clock', 'Year-to-date actual hours', hrs(sum(ytd, 'hours')), 'hrs', [plural(ytd.length, 'day'), paid ? money(sum(ytd, 'amount')) : ''].filter(Boolean).join(' · '))));
    // table
    const body = [];
    if (yr) for (const q of periods(w).filter(x => x.to >= a && x.from <= b)) {
      const l = list.filter(x => x.date >= q.from && x.date <= q.to); if (!l.length) continue;
      const g = counts(l); body.push(h('tr', { class: 'gap' }, h('td', { colspan: paid ? 8 : 6 }, h('button', { type: 'button', class: 'link', onclick: () => { S.mode = 'period'; S.from = q.from; render(); } }, range(q.from, q.to)), h('span', null, plural(g.length, 'day') + ' · ' + hrs(sum(g, 'hours')) + ' hrs' + (paid ? ' · ' + money(sum(g, 'amount')) : '')), q.confirmed ? tag('Confirmed') : null)));
      l.forEach(x => body.push(dayRow(w, x, paid)));
    } else list.forEach(x => body.push(dayRow(w, x, paid)));
    if (!body.length) body.push(h('tr', null, h('td', { class: 'none', colspan: paid ? 8 : 6 }, fix ? 'Nothing left to fix.' : 'No work days in this ' + (yr ? 'year.' : 'period.'))));
    const running = state !== 'done', redHere = inR.some(x => x.need && x.need !== 'Working now');
    f.append(h('section', { class: 'panel' }, h('div', { class: 'ph' }, ic('doc'), h('h2', null, fix ? 'Days to fix' : 'Daily work & amounts'), fix ? null : [h('i'), h('span', null, 'From ', h('b', null, day(a)), ' To ', h('b', null, day(b)))], h('span', { class: 'grow' }), h('a', { class: 'link', href: d.sheet, target: '_blank', rel: 'noopener' }, 'View source sheet')),
      h('div', { class: 'tw days' + (yr || fix ? ' tall' : '') }, h('table', { class: 'days' }, h('thead', null, h('tr', null, h('th', null, 'Day / Date'), h('th', null, 'Start'), h('th', null, 'End'), h('th', null, 'Break'), h('th', { class: 'num' }, 'Hours'), paid ? h('th', { class: 'num' }, 'Calculated amount') : null, paid ? h('th', null, 'Override amount') : null, h('th', null, h('span', { class: 'sr' }, 'Actions')))), h('tbody', null, body))),
      h('div', { class: 'tot' }, h('em', null, paid ? 'Daily amount = override when entered; otherwise calculated amount.' : ''), h('span', { class: 'grow' }), h('span', null, 'Total hours ', h('b', null, hrs(H))), paid ? [h('i'), h('span', null, 'Total actual amount ', h('b', null, money(A)))] : null),
      h('div', { class: 'foot' }, btn('ghost', addDayDialog, ic('plus'), 'Add day'), paid ? btn('ghost', () => resetDialog(list), ic('reset'), 'Reset overrides') : null, h('span', { class: 'grow' }),
        S.mode === 'period' ? [paid ? (w.paidTo >= p.to ? h('span', { class: 'tag ok big' }, ic('check'), 'Paid') : h('button', { type: 'button', class: 'btn ghost', disabled: !ok.length || nPend() > 0, onclick: () => paidDialog(p) }, 'Mark paid up to ' + dm(p.to < d.today ? p.to : d.today))) : null,
          p.confirmed ? btn('ghost', () => guard(() => { render(); confirmDialog(p, false); }), ic('check'), 'Confirmed ' + dm(p.on), h('small', null, 'Reopen')) :
            h('button', { type: 'button', class: 'btn green big', disabled: running || redHere || !ok.length || nPend() > 0, title: running ? 'The period is not finished yet' : redHere ? 'Fix the red days first' : nPend() ? 'Save your changes first' : '', onclick: () => confirmDialog(p, true) }, 'Confirm period', h('span', { class: 'tag' }, p.changed ? 'Changed' : 'Estimated'))] : null)));
    if (!fix) f.append(h('section', { class: 'bar' }, ic('bars'), h('span', null, h('b', null, 'Average hours / working day: '), ok.length ? hrs(H / ok.length) : '—'), paid ? [h('i'), h('span', null, h('b', null, 'Average amount / worked day: '), ok.length ? money(r2(A / ok.length)) : '—')] : null));
    if (S.mode === 'period') {
      const key = w.key + p.from, cur = S.noteDraft && S.noteDraft.key === key ? S.noteDraft.v : p.note;
      const sb = btn('green small', async () => { sb.disabled = true; try { const j = await api('period', { worker: w.key, from: p.from, to: p.to, note: ni.value }); S.noteDraft = null; took(j, 'Note saved'); } catch (e) { toast(e.message, false, true); sb.disabled = false; } }, 'Save note');
      const ni = h('input', { type: 'text', maxlength: '500', placeholder: 'Period note (optional)', 'aria-label': 'Period note', value: cur, oninput: () => { S.noteDraft = { key, v: ni.value }; sb.hidden = ni.value === p.note; }, onkeydown: e => { if (e.key === 'Enter' && !sb.hidden) sb.click(); } });
      sb.hidden = cur === p.note;
      f.append(h('section', { class: 'bar note' }, ic('pen'), ni, sb));
    }
    f.append(h('footer', null, h('div', null, h('p', null, 'Hours are from start to end. ' + (s.as === 'Paid' && s.type === 'Hourly' ? 'Hourly pay takes off the 30 min break.' : 'A flat day does not lose the break.')), h('p', null, 'Only completed days count. Click a time to change it; nothing changes until you press Save.')), h('span', { class: 'grow' }),
      h('div', { class: 'fr' }, h('span', { id: 'sync' }, S.sync || ''), d.undo ? h('span', null, 'Last change: ' + d.undo.label + ' ', h('button', { type: 'button', class: 'link', onclick: () => dialog('Undo the last change?', [h('p', null, d.undo.label + ' (' + d.undo.at + ')')], [['ghost', 'Cancel'], ['green', 'Yes, undo', () => { closeDialog(); doUndo(); }]]) }, 'Undo')) : null, h('button', { type: 'button', class: 'link', onclick: () => guard(async () => { try { await api('logout', {}); } catch (e) { /* already out */ } S.login = true; render(); }) }, 'Log out'))));
    if (nPend()) f.append(h('div', { class: 'savebar', role: 'status' }, h('b', null, plural(nPend(), 'day') + ' changed, not saved'), h('span', { class: 'grow' }), btn('ghost', () => { S.pend = {}; render(); }, 'Discard'), btn('green', saveDialog, 'Save changes')));
    return f;
  }
  function render() {
    const old = document.querySelector('.tw.days'), y = old ? old.scrollTop : 0, key = S.w + S.mode + S.from + S.year, wy = window.scrollY;
    app.innerHTML = '';
    if (S.login) return app.append(loginView());
    app.append(page());
    const t = document.querySelector('.tw.days'); if (t && render.key === key) t.scrollTop = y;
    render.key = key; window.scrollTo(0, wy);
  }
  window.addEventListener('beforeunload', e => { if (nPend() || S.noteDraft) { e.preventDefault(); e.returnValue = ''; } });

  async function start() {
    const j = await api('data');
    S.d = j; S.login = false; S.pend = {};
    if (!W()) S.w = j.workers[0].key;
    S.from = homePeriod(W()); S.year = Number(S.from.slice(0, 4)); render(); sync();
  }
  (async () => {
    try { const s = await api('status'); if (!s.in) { S.login = true; return render(); } await start(); }
    catch (e) { if (!S.login) app.innerHTML = '', app.append(h('div', { class: 'login' }, logo(), h('h1', null, 'Worker Hours'), h('p', { class: 'err' }, e.message), btn('green', () => location.reload(), 'Try again'))); }
  })();
})();
