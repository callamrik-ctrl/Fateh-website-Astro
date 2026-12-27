let D = null;
const $ = id => document.getElementById(id);
const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money = n => (n < -0.004 ? '-' : '') + '$' + Math.abs(n).toLocaleString('en-CA', {minimumFractionDigits: 2, maximumFractionDigits: 2});
const money0 = n => (Math.round(n) < 0 ? '-' : '') + '$' + Math.round(Math.abs(n)).toLocaleString('en-CA');
const MN = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
const ML = ['January','February','March','April','May','June','July','August','September','October','November','December'];
const mLong = k => ML[+k.slice(5, 7) - 1] + ' ' + k.slice(0, 4);
const mName = k => ML[+k.slice(5, 7) - 1];
const mShort = k => MN[+k.slice(5, 7) - 1];
const dLabel = s => s ? MN[+s.slice(5, 7) - 1] + ' ' + (+s.slice(8, 10)) + ', ' + s.slice(0, 4) : '-';
const dShort = s => s ? MN[+s.slice(5, 7) - 1] + ' ' + (+s.slice(8, 10)) : '-';
const norm = s => String(s == null ? '' : s).trim().toLowerCase();
const isInactive = a => !!(D.info[a] && D.info[a].inactive);
const accName = a => { const i = D.info[a]; return i && i.last4 ? a + ' ••' + i.last4 : a; };
// Oldest first: by date, then by sheet row (the sheet is newest at the top, so a higher row is older)
const byOld = (a, b) => a.date < b.date ? -1 : a.date > b.date ? 1 : (a.acc === b.acc ? b.row - a.row : (a.acc < b.acc ? -1 : 1));
const byNew = (a, b) => byOld(b, a);

// ==LOGIC START== (worked out in the browser from the account tabs; nothing here changes the sheet)
let FAM = 'Family Support';                              // shown under your own name for it: setting "Name of Family Support"
const CATS = ['Mortgage & Rent', 'Insurance', 'Utility', 'Phone', 'Grocery', 'Food', 'Gas', FAM, 'Storage', 'Subscription', 'Bank', 'WSIB', 'Business', 'Uncategorized'];
const DEF_FIXED = ['Mortgage & Rent', 'Insurance', 'Utility', 'Phone', FAM, 'Storage', 'Subscription', 'Bank', 'WSIB'];
const ONE = 'One-time';                                  // its own category, never counted
const NEW_FROM = '2026-12-01';                           // from this day a new name in a Fixed category waits in One-time until you check it
const WINS = ['alerts', 'chart', 'cats', 'trend', 'stm'];
const DEF_HIDDEN = ['Business', 'Uncategorized'];        // not counted until you press the eye
const DEF_OPEN = ['chart', 'cats'];                      // windows that are open the first time
const NO_RECUR = ['Food', 'Grocery', 'Gas'];             // everyday spending, never a monthly bill
// Category written in the account tab -> dashboard category
const CAT_MAP = {'food & dining': 'Food', 'groceries & household': 'Grocery', 'vehicle & fuel': 'Gas', 'insurance': 'Insurance', 'storage': 'Storage',
  'subscriptions': 'Subscription', 'utilities': 'Utility', 'phone & internet': 'Phone', 'fees & interest': 'Bank', 'loan payments': 'Bank',
  'family support': FAM, 'mortgage': 'Mortgage & Rent', 'rent': 'Mortgage & Rent', 'transfer': 'Transfer', 'investments': 'Transfer', 'income': 'Income'};
const FREQ = [{n: 'Weekly', d: 7, lo: 5, hi: 9, g: 3}, {n: 'Every 2 weeks', d: 14, lo: 12, hi: 16, g: 4}, {n: 'Monthly', d: 30.44, lo: 25, hi: 36, g: 7},
  {n: 'Every 3 months', d: 91.3, lo: 80, hi: 100, g: 15}, {n: 'Yearly', d: 365, lo: 340, hi: 390, g: 30}];

const payeeKey = d => norm(d).replace(/\(.*?\)/g, ' ').replace(/#?\d{3,}/g, ' ').replace(/[#*]/g, ' ').replace(/\s+/g, ' ').trim();
const lastDay = m => m + '-' + String(new Date(+m.slice(0, 4), +m.slice(5, 7), 0).getDate()).padStart(2, '0');
const prevMonth = k => monthAdd(k, -1);
function monthAdd(k, n) { let y = +k.slice(0, 4), m = +k.slice(5, 7) + n; while (m < 1) { m += 12; y--; } while (m > 12) { m -= 12; y++; } return y + '-' + String(m).padStart(2, '0'); }
function ymd(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
function addDays(s, n) { const d = new Date(s + 'T00:00:00'); d.setDate(d.getDate() + n); return ymd(d); }
function daysBetween(a, b) { return Math.round((new Date(b + 'T00:00:00') - new Date(a + 'T00:00:00')) / 864e5); }
function addMonthsDay(s, n, dom) { const m = monthAdd(s.slice(0, 7), n), ld = +lastDay(m).slice(8); return m + '-' + String(Math.min(dom, ld)).padStart(2, '0'); }
const median = a => { const s = a.slice().sort((x, y) => x - y), h = s.length >> 1; return s.length ? (s.length % 2 ? s[h] : (s[h - 1] + s[h]) / 2) : 0; };
const sum = (l, f) => l.reduce((x, t) => x + f(t), 0);

// ---------- What you set (saved in the "Dashboard settings" tab) ----------
function readSettings() {
  const s = {hidden: null, avgN: 3, routine: {}, ctype: {}, own: {}, open: null, order: [], off: [], rain: true};
  (D.settings || []).forEach(r => {
    if (r.name === 'Hidden categories') s.hidden = r.value ? String(r.value).split('|').filter(String) : [];
    else if (r.name === 'Open windows') s.open = String(r.value).split('|').filter(String);
    else if (r.name === 'Window order') s.order = String(r.value).split('|').filter(String);
    else if (r.name === 'Hidden windows') s.off = String(r.value).split('|').filter(String);
    else if (r.name === 'Falling dollars') s.rain = r.value !== 'off';
    else if (r.name === 'Average months') s.avgN = [3, 6, 12].indexOf(+r.value) >= 0 ? +r.value : 3;
    else if (r.name === 'Routine payee') s.routine[r.value] = true;
    else if (r.name.indexOf('Category type: ') === 0) s.ctype[r.name.slice(15)] = r.value;
    else if (r.name.indexOf('Expected: ') === 0) {                    // "Expected: Food @ 2026-12" = your own number from that month on
      const p = r.name.slice(10).split(' @ '); if (p.length === 2) (s.own[p[0]] = s.own[p[0]] || {})[p[1]] = r.value;
    }
  });
  if (!s.hidden) s.hidden = DEF_HIDDEN.slice();
  if (!s.open) s.open = DEF_OPEN.slice();
  const fam = ((D.settings || []).filter(r => r.name === 'Name of Family Support').pop() || {}).value || 'Family Support';
  [CATS, DEF_FIXED].forEach(a => { a[a.indexOf(FAM)] = fam; });
  CAT_MAP['family support'] = FAM = fam;
  D.set = s;
}
const isOn = c => c !== ONE && D.set.hidden.indexOf(c) < 0;
const catType = c => D.set.ctype[c] || (DEF_FIXED.indexOf(c) >= 0 ? 'Fixed' : 'Variable');
// Your own Expected number for a category in month m (null = worked out by itself)
function ownExpected(c, m) {
  const o = D.set.own[c]; if (!o) return null;
  const k = Object.keys(o).filter(x => x <= m).sort().pop();
  return !k || o[k] === 'auto' || o[k] === '' || isNaN(+o[k]) ? null : +o[k];
}

// First names written in brackets in the account tabs ("Personal 2 (Name)")
const ownNames = () => D.names || (D.names = (D.accounts || []).map(a => (a.match(/\(([A-Za-z]{3,})\)/) || [])[1]).filter(Boolean).map(norm));

function autoCat(t) {
  const d = norm(t.desc), oc = norm(t.cat);
  if (t.k === 'transfer') return 'Transfer';
  if (/transfer/.test(d) && ownNames().some(n => d.split(/[^a-z]+/).some(w => w.indexOf(n) === 0))) return 'Transfer';   // money between your own accounts
  if (oc === 'investments') return 'Transfer';                                    // your own money moved to investing
  if (t.type === 'Income') return 'Income';
  if (/\bwsib\b/.test(d)) return 'WSIB';
  if (CAT_MAP[oc]) return CAT_MAP[oc];
  if (norm(t.bp) === 'business') return 'Business';
  return 'Uncategorized';
}

function prep() {
  D.reviews = D.reviews || {}; D.info = D.info || {}; D.cover = D.cover || {}; D.changes = D.changes || []; D.recurring = D.recurring || []; D.added = D.added || []; D.notes = D.notes && !Array.isArray(D.notes) ? D.notes : {};
  readSettings();
  const seen = {};
  D.tx = D.tx.map((r, i) => {
    const dir = r[11] || (/income|refund|credit|return|reversal/i.test(r[5]) ? 'in' : 'out');
    const tr = norm(r[5]).indexOf('transfer') >= 0;
    const t = {i: i, acc: r[0], date: r[1], m: r[1].slice(0, 7), desc: r[2], cat: r[3], amt: r[4], type: r[5], bp: r[6], note: r[7], row: r[8], gid: r[9],
      bal: (r[10] === null || r[10] === undefined || r[10] === '') ? null : r[10], dir: dir, k: tr ? 'transfer' : (dir === 'in' ? 'credit' : 'charge'), org: r[12] || ''};
    t.pk = payeeKey(t.desc);
    const base = t.acc + '|' + t.date + '|' + t.desc + '|' + t.amt;
    seen[base] = (seen[base] || 0) + 1;
    t.key = base + (seen[base] > 1 ? '|' + seen[base] : '');
    return t;
  });
  D.accounts = D.accounts || [];
  D.activeAcc = D.accounts.filter(a => !isInactive(a));
  D.inactiveAcc = D.accounts.filter(a => isInactive(a));
  // Which dates each account covers: from the "From … to …" note in M2, else from the entries
  D.accounts.forEach(a => {
    const ds = D.tx.filter(t => t.acc === a).map(t => t.date).sort();
    const c = D.cover[a] || {};
    D.cover[a] = {from: c.from || ds[0] || '', to: c.to || ds[ds.length - 1] || ''};
  });
  analyze();
}

// Everything that depends on categories, marks and settings. Runs again after every change.
function analyze() {
  const tx = D.tx;
  D.byKey = {}; D.byPk = {};
  tx.forEach(t => { D.byKey[t.key] = t; (D.byPk[t.pk] = D.byPk[t.pk] || []).push(t); t.paired = null; t.series = null; t.plan = null; t.manual = null; t.otManual = ''; t.everyM = false; t.name = t.desc; });

  // 1. Automatic category
  tx.forEach(t => { t.acat = autoCat(t); });
  // 2. A payment out of one of your accounts that lands in another one of your accounts is not spending
  const ins = {};
  tx.forEach(t => { if (t.k === 'transfer' && t.dir === 'in') (ins[t.amt.toFixed(2)] = ins[t.amt.toFixed(2)] || []).push(t); });
  tx.forEach(t => {
    if (t.dir !== 'out' || t.acat === 'Transfer' || t.acat === 'Income') return;
    if (!/payment|transfer|loan|visa|credit card|mastercard/.test(norm(t.desc))) return;
    const c = (ins[t.amt.toFixed(2)] || []).find(x => !x.paired && x.acc !== t.acc && Math.abs(daysBetween(x.date, t.date)) <= 4);
    if (c) { t.acat = 'Transfer'; t.paired = c; c.paired = t; }
  });
  // 3. Your changes, oldest first, so the newest one wins
  tx.forEach(t => { t.ecat = t.acat; });
  D.changes.forEach(c => {
    const sameAmt = t => Math.abs(t.amt - c.amt) < 0.005;
    if (c.field === 'Name') { (D.byPk[c.match] || []).forEach(t => { if (t.acc === c.acct && sameAmt(t)) t.name = c.value; }); return; }   // your own name for this name + amount on this card
    if (c.field === ONE) {                                       // one payment only; "Every month" also covers the same name + amount from now on
      const t = D.byKey[c.key]; if (t) t.otManual = c.value === 'Auto' ? '' : c.value === ONE ? ONE : 'Routine';
      if (c.value === 'Every month') (D.byPk[c.match] || []).forEach(x => { if (sameAmt(x)) x.everyM = true; });
      return;
    }
    const apply = t => { t.ecat = c.value; t.manual = c; };
    if (c.scope === 'This transaction') { const t = D.byKey[c.key]; if (t) apply(t); return; }
    (D.byPk[c.match] || []).forEach(t => {
      if (c.scope === 'Same name + amount' && !sameAmt(t)) return;
      if (c.acct && c.acct !== t.acc) return;
      if (c.scope === 'All existing matching' && c.upTo && t.date > c.upTo) return;
      apply(t);
    });
  });
  // 4. Counted as an expense? (inactive accounts are not counted; refunds take money off their category)
  tx.forEach(t => {
    t.exp = !isInactive(t.acc) && t.ecat !== 'Transfer' && t.ecat !== 'Income' && !(t.dir === 'in' && t.type === 'Income');
    t.val = t.exp ? (t.dir === 'out' ? t.amt : -t.amt) : 0;
  });
  D.catList = CATS.slice();
  const addCat = c => { if (c && c !== 'Transfer' && c !== 'Income' && c !== ONE && D.catList.indexOf(c) < 0) D.catList.splice(D.catList.length - 1, 0, c); };
  tx.forEach(t => { if (t.exp) addCat(t.ecat); });
  D.added.forEach(p => { if (p.status !== 'Removed') addCat(p.cat); });

  detectRecurring();
  matchAdded();
  markOneTime();
  tx.forEach(t => {                                              // One-time payments leave their category (big ones the system finds in a hidden category stay there)
    t.ocat = t.ecat; t.big = false;
    if (t.one && t.otManual !== ONE && !isOn(t.ecat)) { t.one = false; t.big = true; }
    if (t.one) t.ecat = ONE;
  });
  months();
  D.alerts = buildAlerts();
}

// ---------- Which months are complete ----------
function required(a) {
  const i = D.info[a] || {};
  if (i.inactive) return false;
  if (i.required === true || i.required === false) return i.required;
  const cur = D.today.slice(0, 7);                      // by itself: an active account with spending in each of the last 3 months
  for (let n = 1; n <= 3; n++) { const m = monthAdd(cur, -n); if (!D.tx.some(t => t.acc === a && t.m === m && t.dir === 'out')) return false; }
  return true;
}
function monthStatus(m) {
  const req = D.activeAcc.filter(required), miss = [];
  let any = false;
  req.forEach(a => {
    const c = D.cover[a];
    if (c.from && c.to && c.from <= m + '-01' && c.to >= lastDay(m)) any = true;
    else { miss.push(a); if (c.from && c.to && c.to >= m + '-01' && c.from <= lastDay(m)) any = true; }
  });
  return {st: req.length && !miss.length ? 'complete' : any ? 'partial' : 'none', miss: miss};
}
function months() {
  const cur = D.today.slice(0, 7);
  const first = D.tx.reduce((x, t) => !isInactive(t.acc) && (!x || t.m < x) ? t.m : x, '') || cur;
  D.months = []; for (let m = first; m <= cur; m = monthAdd(m, 1)) D.months.push(m);
  D.mstat = {}; D.agg = {};
  D.months.forEach(m => { D.mstat[m] = monthStatus(m); D.agg[m] = {}; });
  D.tx.forEach(t => {
    if (!t.exp || !D.agg[t.m]) return;
    const c = D.agg[t.m][t.ecat] = D.agg[t.m][t.ecat] || {all: 0, loose: 0};
    c.all += t.val;
    if (!t.one && !t.big && !t.series && !t.plan) c.loose += t.val;          // everyday spending: not a monthly bill, not one-time
  });
  D.complete = D.months.filter(m => D.mstat[m].st === 'complete' && m < cur);
}
const catSpent = (c, m) => D.agg[m] && D.agg[m][c] ? D.agg[m][c].all : 0;
// Total of the counted categories in month m · type: '' (all), 'Fixed' or 'Variable'
const monthTotal = (m, type) => sum(D.catList.filter(c => isOn(c) && (!type || catType(c) === type)), c => catSpent(c, m));
// The complete months used for the average, always before month m
const avgMonths = m => D.complete.filter(x => x < m).slice(-D.set.avgN);

// Dates a monthly bill is due in month m (worked out from its earlier payments)
function dueIn(s, m) {
  const start = m + '-01', end = lastDay(m);
  if (s.off && start > s.off) return [];                          // you hid its latest payment
  if (s.status === 'Paused' && m >= D.today.slice(0, 7)) return [];
  const before = s.list.filter(t => t.date < start);
  if (!before.length) return [];
  const out = []; let d = before[before.length - 1].date, k = 0;
  while ((d = nextDate(d, s.f, s.list)) <= end && k++ < 60) {
    if (d < start) continue;
    if (s.status === 'Cancelled' && s.cancel && d > s.cancel) break;
    if (s.status === 'Stopped' && d > addDays(s.last, Math.round(s.period * 1.5) + s.grace)) break;
    out.push(d);
  }
  return out;
}
const lastBefore = (s, m) => s.list.filter(t => t.m < m).pop();

// Expected for month m, from earlier months only.
// Fixed category    = every payment of last month that isn't hidden + bills that come less often and are due now
// Variable category = its monthly bills + the average of the last complete months
// Your own number (double-click) wins over both.
function expected(m) {
  const ms = avgMonths(m), pm = prevMonth(m), cats = {};
  const get = c => cats[c] = cats[c] || {lines: [], bills: 0, usual: 0, usualMonths: []};
  const add = (c, l) => { const x = get(c); x.lines.push(l); if (!l.off) x.bills += l.amt; };
  D.series.forEach(s => {
    const ds = dueIn(s, m), fixed = catType(s.cat) === 'Fixed', last = lastBefore(s, m), had = fixed ? s.list.filter(t => t.m === pm) : [];
    had.forEach((t, i) => { const out = !ds.length || (s.period > 20 && had.length - i > ds.length); add(s.cat, {name: t.name, date: t.date, acc: t.acc, amt: t.amt, t: t, off: out ? (s.status === 'Active' ? 'not due' : 'stopped') : ''}); });
    // Due now but not paid last month: only bills that come less often, or when last month's entries aren't all here yet
    if (fixed && (had.length || (s.period < 40 && s.dataEnd >= lastDay(pm)))) return;
    ds.forEach(d => add(s.cat, {name: s.payee, date: d, acc: s.acc, amt: last.amt, t: last, due: true}));
  });
  D.added.forEach(p => {
    if (p.series) return;
    addedDue(p, m).forEach(d => add(p.cat, {name: p.name, date: d, acc: p.acc, amt: p.amt, p: p, due: true}));
  });
  D.catList.forEach(c => {
    if (catType(c) === 'Fixed') {
      D.tx.forEach(t => { if (t.m === pm && t.exp && t.ocat === c && !t.series && !t.plan) add(c, {name: t.name, date: t.date, acc: t.acc, amt: t.val, t: t, off: t.one ? 'hidden' : ''}); });
    } else {
      const per = ms.map(k => ({m: k, v: D.agg[k][c] ? D.agg[k][c].loose : 0})), v = ms.length ? sum(per, p => p.v) / ms.length : 0;
      if (v >= 0.5) { const x = get(c); x.usual = v; x.usualMonths = per; }
    }
    const o = ownExpected(c, m); if (o !== null) get(c).own = o;
  });
  const r = {cats: cats, Fixed: 0, Variable: 0, value: 0};
  Object.keys(cats).forEach(c => {
    const x = cats[c]; x.auto = Math.max(x.bills + x.usual, 0); x.total = x.own !== undefined ? x.own : x.auto;
    if (isOn(c)) { r[catType(c)] += x.total; r.value += x.total; }
  });
  return r;
}

// ---------- Monthly bills, found by themselves ----------
function detectRecurring() {
  const g = {};
  D.tx.forEach(t => {
    if (!t.exp || t.dir !== 'out' || t.otManual === ONE || NO_RECUR.indexOf(t.ecat) >= 0) return;
    (g[t.pk] = g[t.pk] || []).push(t);
  });
  const manual = {};
  D.recurring.forEach(r => { manual[r.series] = r; });
  D.series = [];
  Object.keys(g).forEach(pk => {
    const list = g[pk].sort(byOld);
    if (list.length < 2) return;
    const pm = {}; list.forEach(t => { pm[t.m] = (pm[t.m] || 0) + 1; });
    const mv = Object.keys(pm).map(k => pm[k]);
    const multi = mv.filter(v => v > 1).length / mv.length > 0.25;
    let groups = [list];
    if (multi) {                                   // several charges a month: split them by amount
      groups = [];
      list.slice().sort((a, b) => a.amt - b.amt).forEach(t => {
        const gr = groups[groups.length - 1];
        if (gr && t.amt <= gr[0].amt * 1.08 + 0.01) gr.push(t); else groups.push([t]);
      });
      groups = groups.map(gr => gr.sort(byOld));
    }
    groups.forEach(L => { const f = classify(L); if (f) addSeries(pk, L, f, multi, manual); });
  });
  // "Every month" chosen by you: a bill from its first payment
  const own = {};
  D.tx.forEach(t => { if (t.everyM && !t.series && t.exp && t.dir === 'out' && t.otManual !== ONE && NO_RECUR.indexOf(t.ecat) < 0) (own[t.pk + '|' + t.amt.toFixed(2)] = own[t.pk + '|' + t.amt.toFixed(2)] || []).push(t); });
  Object.keys(own).forEach(k => { const L = own[k].sort(byOld); addSeries(L[0].pk, L, FREQ[2], true, manual); });
  // A payment you hid: if it was the bill's latest one, the bill isn't expected any more
  D.tx.forEach(t => {
    if (t.otManual !== ONE) return;
    const s = D.series.find(x => x.pk === t.pk && t.date > x.last && (!x.multi || Math.abs(x.amt - t.amt) <= x.amt * 0.08 + 0.01) && !x.list.some(y => y.m === t.m));
    if (s) { s.off = t.date; s.missed = false; }
  });
}
function addSeries(pk, L, f, multi, manual) {
  const last = L[L.length - 1], id = pk + (multi ? '|' + Math.round(median(L.slice(-3).map(t => t.amt))) : '');
  const s = {id: id, pk: pk, multi: multi, payee: last.name, cat: last.ecat, acc: last.acc, amt: last.amt, f: f, freq: f.n, period: f.d, grace: f.g, last: last.date, list: L};
  s.next = nextDate(s.last, f, L);
  // Missed payments are counted only up to the date the account's entries reach
  const end = (D.cover[s.acc] || {}).to || last.date;
  let miss = 0, d = s.next;
  while (addDays(d, f.g) <= end && miss < 12) { miss++; d = nextDate(d, f, L); }
  s.dataEnd = end;
  if (daysBetween(s.last, D.today) > 400) return;           // very old patterns are left out
  const mr = manual[id] || null;
  s.status = miss >= 2 ? 'Stopped' : 'Active'; s.cancel = '';
  if (mr && mr.status === 'Paused') s.status = 'Paused';
  if (mr && mr.status === 'Cancelled') { s.status = 'Cancelled'; s.cancel = mr.cancel || mr.on; }
  if (mr && mr.status === 'Active' && s.status === 'Stopped') s.status = 'Active';
  s.after = s.status === 'Cancelled' ? L.filter(t => t.date > s.cancel) : [];
  L.forEach(t => { t.series = s; });
  s.missed = s.status === 'Active' && addDays(s.next, 3) <= end;
  s.n = D.series.length; D.series.push(s);
}
function nextDate(d, f, L) {
  if (f.n === 'Monthly') return addMonthsDay(d, 1, Math.round(median(L.slice(-3).map(t => +t.date.slice(8)))));
  if (f.n === 'Every 3 months') return addMonthsDay(d, 3, +d.slice(8));
  if (f.n === 'Yearly') return addMonthsDay(d, 12, +d.slice(8));
  return addDays(d, f.d);
}
function classify(L) {
  const tail = L.slice(-8), gaps = [];
  for (let i = 1; i < tail.length; i++) gaps.push(daysBetween(tail[i - 1].date, tail[i].date));
  if (!gaps.length) return null;
  const med = median(gaps), f = FREQ.find(x => med >= x.lo && med <= x.hi);
  if (!f) return null;
  if (L.length < (f.n === 'Yearly' ? 2 : f.d < 20 ? 4 : 3)) return null;
  const last6 = gaps.slice(-6), ok = last6.filter(g => Math.abs(g - f.d) <= f.d * 0.4).length;
  if (ok / last6.length < 0.6) return null;
  // Monthly: the last two gaps are about a month (paid Aug 26, Oct 1, Nov 2 counts too)
  if (f.n === 'Monthly' && gaps.slice(-2).some(g => g < 20 || g > 45)) return null;
  const am = L.slice(-3).map(t => t.amt), hi = Math.max.apply(null, am), lo = Math.min.apply(null, am), cat = L[L.length - 1].ecat;
  // Once a year / every 3 months: only when the amount is about the same (a shop visited once a year is not a bill)
  if (f.d > 60 && hi > lo * (DEF_FIXED.indexOf(cat) < 0 ? 1.02 : 1.6)) return null;
  // Bills can change amount; other names must keep about the same amount
  if (DEF_FIXED.indexOf(cat) < 0 && hi > lo * 1.5) return null;
  return f;
}

// ---------- Expenses you added yourself ----------
function addedDue(p, m) {
  const start = m + '-01', end = lastDay(m), f = FREQ.find(x => x.n === p.freq) || FREQ[2], out = [];
  if (!p.start) return out;
  const stop = p.status === 'Removed' ? (p.end || D.today) : '';
  for (let k = 0, d = p.start; d <= end && k < 2000; k++) {
    if (d >= start && !(stop && d >= stop)) out.push(d);
    d = f.d < 20 ? addDays(p.start, f.d * (k + 1)) : addMonthsDay(p.start, (f.n === 'Yearly' ? 12 : f.n === 'Every 3 months' ? 3 : 1) * (k + 1), +p.start.slice(8));
  }
  return out;
}
// The same payment in the statements is joined to what you added, so it is never counted twice
function matchAdded() {
  D.added.forEach(p => {
    const k = payeeKey(p.name), same = pk => k.length > 2 && (pk === k || (' ' + pk + ' ').indexOf(' ' + k + ' ') >= 0 || (pk.length > 3 && (' ' + k + ' ').indexOf(' ' + pk + ' ') >= 0));
    p.series = null;
    const s = p.status !== 'Removed' && D.series.filter(x => (x.status === 'Active' || x.status === 'Paused') && same(x.pk) && Math.abs(x.amt - p.amt) <= Math.max(p.amt * 0.3, 2)).sort((a, b) => Math.abs(a.amt - p.amt) - Math.abs(b.amt - p.amt))[0];
    if (s) { p.series = s; return; }
    if (!p.start) return;
    for (let m = p.start.slice(0, 7); m <= D.today.slice(0, 7); m = monthAdd(m, 1)) addedDue(p, m).forEach(d => {
      const t = D.tx.filter(x => x.exp && x.dir === 'out' && !x.series && !x.plan && Math.abs(daysBetween(d, x.date)) <= 10 &&
        (same(x.pk) || (x.acc === p.acc && Math.abs(x.amt - p.amt) <= 0.02))).sort((a, b) => Math.abs(daysBetween(d, a.date)) - Math.abs(daysBetween(d, b.date)))[0];
      if (t) t.plan = {p: p, d: d};
    });
  });
}

// ---------- One-time expenses ----------
function markOneTime() {
  const pm = {};
  D.tx.forEach(t => { if (t.exp && t.dir === 'out') (pm[t.pk] = pm[t.pk] || {})[t.m] = 1; });
  const diff = (a, b) => (+a.slice(0, 4) - +b.slice(0, 4)) * 12 + (+a.slice(5, 7) - +b.slice(5, 7));
  D.tx.forEach(t => {
    t.oneAuto = false;
    if (t.exp && t.dir === 'out' && !t.series && !t.plan) {
      const others = Object.keys(pm[t.pk] || {}).filter(m => m !== t.m && Math.abs(diff(m, t.m)) <= 6).length;
      if (t.amt >= 150 && others === 0) t.oneAuto = true;
      if (t.amt >= 1000 && ['Mortgage & Rent', 'Insurance', FAM].indexOf(t.ecat) < 0) t.oneAuto = true;
    }
    t.isNew = false;
    t.one = t.exp && (t.otManual === ONE || (t.otManual !== 'Routine' && !t.everyM && t.oneAuto));
  });
  // A name never counted before, in a Fixed category: it waits in One-time until you say "Every month"
  const known = {};
  D.tx.slice().sort(byOld).forEach(t => {
    if (!t.exp || t.dir !== 'out') return;
    const from = (D.cover[t.acc] || {}).from;
    if (!known[t.pk] && t.date >= NEW_FROM && catType(t.ecat) === 'Fixed' && !t.otManual && !t.everyM && !t.series && !t.plan && !t.manual && !D.set.routine[t.pk] && !(from && daysBetween(from, t.date) < 30)) { t.one = true; t.isNew = true; }
    if (!t.one) known[t.pk] = true;
  });
}

// ---------- Things to check (on the dashboard only, never by email) ----------
function buildAlerts() {
  const A = [], today = D.today, since = addDays(today, -60);
  const firstSeen = {}, fresh = {};
  D.tx.forEach(t => { if (t.exp && t.dir === 'out' && (!firstSeen[t.pk] || t.date < firstSeen[t.pk])) firstSeen[t.pk] = t.date; });
  D.tx.forEach(t => {
    if (!t.exp || t.dir !== 'out' || D.set.routine[t.pk] || firstSeen[t.pk] < addDays(today, -45)) return;
    const from = (D.cover[t.acc] || {}).from;
    if (from && daysBetween(from, firstSeen[t.pk]) < 30) return;             // the account's entries only just start here
    (fresh[t.pk] = fresh[t.pk] || []).push(t);
  });
  Object.keys(fresh).forEach(pk => {
    const l = fresh[pk].sort(byOld), v = sum(l, t => t.amt);
    const nw = l.filter(t => t.isNew).pop();
    if (v >= 25 || nw) A.push({key: 'al|new|' + pk, o: 2, tone: 'blue', tag: nw ? 'New' : 'New place', nw: nw ? nw.i : -1, t: l[0].name, sub: dShort(l[0].date) + ' · ' + accName(l[0].acc), amt: v, pk: pk, tx: l[0].i});
  });
  const pa = {};
  D.tx.forEach(t => { if (t.exp && t.dir === 'out' && t.date >= addDays(today, -90) && t.amt >= (NO_RECUR.indexOf(t.ocat) >= 0 ? 30 : 10)) { const k = t.acc + '|' + t.pk + '|' + t.amt.toFixed(2); (pa[k] = pa[k] || []).push(t); } });
  Object.keys(pa).forEach(k => {
    const l = pa[k].sort(byOld);
    for (let i = 1; i < l.length; i++) if (daysBetween(l[i - 1].date, l[i].date) <= 3) {
      A.push({key: 'al|dup|' + l[i - 1].key + '|' + l[i].key, o: 0, tone: 'red', tag: 'Charged twice?', t: l[i].name, sub: dShort(l[i - 1].date) + ' and ' + dShort(l[i].date) + ' · ' + accName(l[i].acc), amt: l[i].amt, tx: l[i].i});
      i++;
    }
  });
  D.series.forEach(s => {
    if (s.missed) A.push({key: 'al|missed|' + s.id + '|' + s.next, o: 1, tone: 'amber', tag: 'Not paid', t: s.payee, sub: 'usually ' + dShort(s.next) + ' · ' + accName(s.acc), amt: s.amt, tx: s.list[s.list.length - 1].i});
    if (s.status === 'Cancelled' && s.after.length) {
      const l = s.after[s.after.length - 1];
      A.push({key: 'al|cancelled|' + s.id + '|' + l.date, o: 0, tone: 'red', tag: 'Charged after you stopped it', t: s.payee, sub: dShort(l.date) + ' · ' + accName(l.acc), amt: sum(s.after, t => t.amt), tx: l.i});
    }
  });
  D.tx.forEach(t => {
    if (!t.exp || t.dir !== 'out' || t.date < since || (!t.series && !D.set.routine[t.pk])) return;
    const base = (t.series ? t.series.list : (D.byPk[t.pk] || [])).filter(x => x.dir === 'out' && x.date < t.date).sort(byOld).slice(-6);
    if (base.length < 2) return;
    const av = sum(base, y => y.amt) / base.length;
    if (t.amt > av * 1.2 && t.amt - av >= 5) A.push({key: 'al|more|' + t.key, o: 1, tone: 'amber', tag: 'More than usual', t: t.name, sub: dShort(t.date) + ' · usually ' + money0(av), amt: t.amt, tx: t.i});
  });
  D.inactiveAcc.forEach(a => {
    const l = D.tx.filter(t => t.acc === a && daysBetween(t.date, today) <= 60).sort(byOld);
    if (l.length) { const x = l[l.length - 1]; A.push({key: 'al|inactive|' + a + '|' + x.date, o: 3, tone: 'purple', tag: 'Old account was used', t: accName(a), sub: dShort(x.date) + ' · ' + x.name, amt: x.amt, tx: x.i}); }
  });
  return A.sort((a, b) => a.o - b.o);
}

// ---------- Every payment of month m: paid ones + bills still to come ----------
function payments(m) {
  const out = [];
  D.tx.forEach(t => { if (t.exp && t.m === m) out.push({name: t.name, org: t.org, date: t.date, acc: t.acc, cat: t.ecat, amt: t.val, st: 'Paid', t: t, s: t.series, p: t.plan && t.plan.p}); });
  const stFor = (d, a) => d > D.today ? 'Coming' : ((D.cover[a] || {}).to || '') < addDays(d, 3) ? 'Not added yet' : 'Not paid';
  D.series.forEach(s => {
    const ds = dueIn(s, m), paid = s.list.filter(t => t.m === m).length;
    ds.slice(paid).forEach(d => out.push({name: s.payee, date: d, acc: s.acc, cat: s.cat, amt: lastBefore(s, m).amt, st: stFor(d, s.acc), s: s}));
  });
  D.added.forEach(p => {
    if (p.series) return;
    addedDue(p, m).forEach(d => { if (!D.tx.some(t => t.plan && t.plan.p === p && t.plan.d === d)) out.push({name: p.name, date: d, acc: p.acc, cat: p.cat, amt: p.amt, st: stFor(d, p.acc), p: p}); });
  });
  return out.sort((a, b) => a.date < b.date ? -1 : a.date > b.date ? 1 : b.amt - a.amt);
}
// ==LOGIC END==

let page = 'p1', cell = null, boxOpen = null, barOpen = '', allRows = {}, payOpen = -1, stFilter = 'Active', accOpen = '', byType = false, dropOn = false, editing = null;
const F = {type: '', cat: '', acc: '', view: 'date'};
const ICON = {[ONE]: '☝️', 'Mortgage & Rent': '🏠', Insurance: '🛡️', Utility: '💡', Phone: '📱', Grocery: '🛒', Food: '🍽️', Gas: '⛽', Storage: '📦', Subscription: '🔁', Bank: '🏦', WSIB: '🦺', Business: '💼', Uncategorized: '❔', 'Legal Expense': '⚖️'};
const NAME = {'Mortgage & Rent': 'Rent', Bank: 'Bank fees', Uncategorized: 'No category yet', Transfer: 'Between my accounts', Income: 'Income'};
const cName = c => NAME[c] || c, cIcon = c => ICON[c] || (c === FAM ? '👨‍👧' : '🏷️');
const EYE = '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
const EYEOFF = EYE.replace('</svg>', '<path d="M4 4l16 16"/></svg>');
const curM = () => D.today.slice(0, 7);
const mSel = () => $('month').value || curM();
const ci = c => D.catList.indexOf(c);
const amtOf = s => { const n = parseFloat(String(s).replace(/[$,\s]/g, '')); return isNaN(n) ? null : n; };

async function api(a, body) {
  let j;
  try {
    const r = await fetch('/tijori/api.php?a=' + a, body === undefined ? {credentials: 'same-origin'} :
      {method: 'POST', keepalive: true, credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Tijori': '1'}, body: JSON.stringify(body)});
    j = await r.json();
  } catch (e) { throw new Error('No connection. Try again.'); }
  if (j.login) showLogin();
  if (!j.ok) throw new Error(j.error || 'Something went wrong');
  return j;
}
// Saves go one after the other, in the order you made them. "Saved" shows only after the sheet has it.
let saving = Promise.resolve(), waiting = 0, nSaves = 0, lastLoad = 0;
function save(fn, args, msg) {
  waiting++; nSaves++;
  const go = () => api('save', {fn: fn, args: args});
  saving = saving.then(() => go().catch(e => /No connection/.test(e.message) ? new Promise(r => setTimeout(r, 1500)).then(go) : Promise.reject(e)))
    .then(() => { waiting--; if (msg !== null) toast(msg || 'Saved'); }, e => { waiting--; toast('Not saved: ' + e.message, true); if (D && !waiting) setTimeout(() => load(true), 1500); });
  return saving;
}
const setting = (name, value, msg) => save('saveSetting', [name, value, 'set'], msg);
// One click does one thing, two quick clicks (or taps) another
let tapT = 0, tapId = '';
function tap(id, one, two) {
  if (tapT && tapId === id) { clearTimeout(tapT); tapT = 0; two(); return; }
  clearTimeout(tapT); tapId = id; tapT = setTimeout(() => { tapT = 0; one(); }, 260);
}
let toastT = 0;
function toast(s, bad) { const t = $('toast'); t.textContent = s; t.className = 'on' + (bad ? ' bad' : ''); clearTimeout(toastT); toastT = setTimeout(() => { t.className = ''; }, bad ? 7000 : 2500); }

async function load(quiet) {
  $('rf').classList.add('spin');
  try {
    let j, n;
    do { await saving; n = nSaves; j = await api('data'); } while (n !== nSaves);     // a change made while reading: read again
    if (!(quiet && busy())) { showApp(); start(j.data); lastLoad = Date.now(); }
  } catch (e) {
    if ($('login').hidden && !quiet) { if (D) toast('Could not read the sheet: ' + e.message, true); else $('p1').innerHTML = '<div class="load">' + esc(e.message) + '</div>'; }
  }
  $('rf').classList.remove('spin');
}
// Button "Get new statements": the website reads new PDFs from Drive. It works in short steps, so ask until nothing is left.
let getting = false;
async function getStatements() {
  if (getting) return;
  getting = true; const b = $('gs'); b.disabled = true; b.textContent = 'Reading…';
  const press = String(Date.now()); let r = null, err = '', bad = 0;
  try { await saving; } catch (e) { }
  for (let i = 0; i < 60 && !r; i++) {
    try {
      const j = await api('statements', {press: press}); bad = 0;
      if (j.left) b.textContent = 'Reading… ' + j.left + ' left'; else r = j;
    } catch (e) { err = e.message; if (!/No connection/.test(err) || ++bad > 2) break; await new Promise(x => setTimeout(x, 3000)); }
  }
  getting = false; b.disabled = false; b.textContent = 'Get new statements';
  if (!D) return;
  if (!r) { toast('Could not read the statements: ' + (err || 'try again'), true); return; }
  const n = sum(r.lines, x => x.n || 0), open = $('pop').style.display === 'flex';
  if (n && !open) await load(true);
  if (!r.lines.length) toast('No new statement in Drive');
  else if (open || $('pop').style.display === 'flex') toast(n ? n + ' new entries' : 'Nothing new to add');
  else showStatements(r.lines, n);
}
function showStatements(lines, n) {
  const accs = {}, bad = lines.filter(x => x.error);
  lines.filter(x => !x.error).forEach(x => { const a = accs[x.acc] = accs[x.acc] || {n: 0, names: 0, from: '', to: '', gap: ''}; if (x.n) { a.n += x.n; a.names += x.names; a.from = !a.from || x.from < a.from ? x.from : a.from; a.to = x.to > a.to ? x.to : a.to; a.gap = x.gap || a.gap; } });
  const names = Object.values(accs).reduce((s, a) => s + a.names, 0);
  $('pbox').innerHTML = '<div class="ph"><h2>' + (n ? n + ' new entr' + (n === 1 ? 'y' : 'ies') : bad.length ? 'Not added' : 'Nothing new to add') + '</h2><button class="cl" aria-label="Close" onclick="closePop()">×</button></div><div class="gsl">' +
    Object.keys(accs).sort((a, b) => accs[b].n - accs[a].n).map(k => { const a = accs[k]; return '<div><span>' + esc(accName(k)) + '<small>' + (a.n ? dShort(a.from) + (a.to !== a.from ? ' – ' + dShort(a.to) : '') : 'Already in the sheet') + '</small>' + (a.gap ? '<small class="red">' + esc(a.gap) + '</small>' : '') + '</span><b>' + (a.n || '') + '</b></div>'; }).join('') +
    bad.map(x => '<div><span>' + esc(x.file) + '<small class="red">' + esc(x.error) + '</small></span></div>').join('') + '</div>' +
    (names ? '<div class="small muted">' + names + ' new name' + (names === 1 ? '' : 's') + ' to check</div>' : '') + '<div class="acts"><button class="btn pri" onclick="closePop()">OK</button></div>';
  $('pop').style.display = 'flex';
}
// Coming back to the page: read the sheet again by itself, never while you are typing
const busy = () => !D || waiting || editing || drag || $('pop').style.display === 'flex' || /^(INPUT|TEXTAREA|SELECT)$/.test((document.activeElement || {}).tagName || '');
function comeBack() { if (!document.hidden && $('login').hidden && Date.now() - lastLoad > 15000 && !busy()) { lastLoad = Date.now(); load(true); } }

// ---------- Login: a code by SMS ----------
function showApp() { $('login').hidden = true; $('app').hidden = false; }
function showLogin() { D = null; $('rl').innerHTML = $('rr').innerHTML = ''; $('app').hidden = true; $('p1').innerHTML = $('p2').innerHTML = $('p3').innerHTML = $('drop').innerHTML = $('month').innerHTML = $('pbox').innerHTML = ''; closePop(); $('login').hidden = false; }
async function loginStep(b, what, body, done) {
  b.disabled = true; $('lmsg').textContent = 'Wait…'; $('lmsg').className = '';
  try { await api(what, body); $('lmsg').textContent = ''; done(); } catch (e) { $('lmsg').textContent = e.message; $('lmsg').className = 'red'; }
  b.disabled = false;
}
function sendCode(b) { loginStep(b, 'send_code', {}, () => { $('lmsg').textContent = 'Code sent. Type it above.'; $('lsend').textContent = 'Send again'; $('lsend').classList.remove('pri'); $('lgo').classList.add('pri'); $('code').value = ''; $('code').focus(); }); }
function checkCode() {
  const c = $('code').value.replace(/\D/g, ''); if (c.length !== 6) { $('lmsg').textContent = 'The code has 6 numbers.'; $('lmsg').className = 'red'; return; }
  loginStep($('lgo'), 'verify', {code: c}, () => { $('code').value = ''; showApp(); $('p1').innerHTML = '<div class="load">Loading…</div>'; load(); });
}
async function logout() { try { await api('logout', {}); } catch (e) { toast(e.message, true); return; } showLogin(); }

function start(d) { D = d; prep(); fillMonths(); render(); rain(); }

// ---------- Falling dollars: only in the empty space on both sides, only on a wide computer screen ----------
function billPic() {                                                     // our own drawing of a $100 note, flat, seen small
  const c = document.createElement('canvas'), g = c.getContext('2d'), W = c.width = 640, H = c.height = 272, ink = '#2c332c', T = Math.PI * 2;
  const el = (x, y, rx, ry, f, rot) => { g.fillStyle = f; g.beginPath(); g.ellipse(x, y, rx, ry, rot || 0, 0, T); g.fill(); };
  const tx = (t, x, y, font, f, sx) => { g.save(); g.translate(x, y); g.scale(sx || 1, 1); g.font = font; g.fillStyle = f || ink; g.fillText(t, 0, 0); g.restore(); };
  const rnd = n => { const x = Math.sin(n * 127.1) * 43758.5453; return x - Math.floor(x); };
  g.textAlign = 'center'; g.textBaseline = 'middle';
  let q = g.createLinearGradient(0, 0, W, H); q.addColorStop(0, '#dfe0d0'); q.addColorStop(.45, '#eceadb'); q.addColorStop(1, '#d6dac8'); g.fillStyle = q; g.fillRect(0, 0, W, H);
  // engraved frame
  g.fillStyle = '#4a5348'; g.fillRect(12, 12, W - 24, H - 24); g.fillStyle = '#e4e4d5'; g.fillRect(34, 32, W - 68, H - 64);
  g.strokeStyle = 'rgba(228,230,214,.75)'; g.lineWidth = 1.3;
  for (let k = 0; k < 4; k++) { g.beginPath(); for (let x = 14; x <= W - 14; x += 2) g.lineTo(x, 22 + 7 * Math.sin(x / 7 + k * T / 4)); g.stroke(); g.beginPath(); for (let x = 14; x <= W - 14; x += 2) g.lineTo(x, H - 22 + 7 * Math.sin(x / 7 + k * T / 4)); g.stroke();
    g.beginPath(); for (let y = 30; y <= H - 30; y += 2) g.lineTo(23 + 8 * Math.sin(y / 7 + k * T / 4), y); g.stroke(); g.beginPath(); for (let y = 30; y <= H - 30; y += 2) g.lineTo(W - 23 + 8 * Math.sin(y / 7 + k * T / 4), y); g.stroke(); }
  g.strokeStyle = ink; g.lineWidth = 2; g.strokeRect(12, 12, W - 24, H - 24); g.lineWidth = 1.5; g.strokeRect(34, 32, W - 68, H - 64);
  // fine lines in the paper
  g.strokeStyle = 'rgba(70,84,68,.17)'; g.lineWidth = 1; for (let i = 0; i < 40; i++) { g.beginPath(); for (let x = 36; x < W - 36; x += 5) g.lineTo(x, 36 + i * 5.1 + 2.4 * Math.sin(x / 19 + i * .7)); g.stroke(); }
  // portrait
  const px = 300, py = 142; g.save(); g.beginPath(); g.ellipse(px, py, 79, 101, 0, 0, T); g.fillStyle = '#e7e7d9'; g.fill(); g.lineWidth = 4; g.strokeStyle = ink; g.stroke(); g.lineWidth = 1.5; g.beginPath(); g.ellipse(px, py, 73, 95, 0, 0, T); g.stroke(); g.clip();
  q = g.createRadialGradient(px - 20, py - 30, 10, px, py, 100); q.addColorStop(0, '#9aa294'); q.addColorStop(1, '#565f53'); g.fillStyle = q; g.fillRect(px - 80, py - 102, 160, 204);
  g.strokeStyle = 'rgba(30,38,30,.35)'; g.lineWidth = 1; for (let y = py - 100; y < py + 100; y += 4) { g.beginPath(); g.moveTo(px - 80, y); g.lineTo(px + 80, y); g.stroke(); }
  g.fillStyle = '#343b33'; g.beginPath(); g.moveTo(px - 82, py + 104); g.quadraticCurveTo(px - 72, py + 54, px - 26, py + 44); g.lineTo(px + 34, py + 44); g.quadraticCurveTo(px + 72, py + 56, px + 82, py + 104); g.fill();        // coat
  g.fillStyle = '#6b7467'; g.beginPath(); g.moveTo(px - 30, py + 46); g.quadraticCurveTo(px - 44, py + 74, px - 34, py + 104); g.lineTo(px - 18, py + 104); g.fill(); g.beginPath(); g.moveTo(px + 34, py + 46); g.quadraticCurveTo(px + 48, py + 74, px + 38, py + 104); g.lineTo(px + 22, py + 104); g.fill();
  g.fillStyle = '#eceade'; g.beginPath(); g.moveTo(px - 20, py + 38); g.lineTo(px + 26, py + 38); g.lineTo(px + 16, py + 76); g.lineTo(px + 3, py + 104); g.lineTo(px - 10, py + 76); g.fill();                                        // white collar
  g.fillStyle = '#70796c'; g.beginPath(); g.moveTo(px - 34, py - 40); g.bezierCurveTo(px - 60, py - 8, px - 58, py + 34, px - 40, py + 54); g.lineTo(px - 14, py + 44); g.lineTo(px - 20, py - 34); g.fill(); g.beginPath(); g.moveTo(px + 36, py - 40); g.bezierCurveTo(px + 62, py - 8, px + 62, py + 34, px + 46, py + 54); g.lineTo(px + 18, py + 44); g.lineTo(px + 24, py - 34); g.fill();   // long hair
  g.strokeStyle = 'rgba(232,234,220,.6)'; g.lineWidth = 1.4; for (let i = 0; i < 6; i++) { g.beginPath(); g.moveTo(px - 32 - i * 2, py - 34 + i * 5); g.quadraticCurveTo(px - 54 + i * 3, py + 10, px - 42 + i * 4, py + 50); g.stroke(); g.beginPath(); g.moveTo(px + 34 + i * 2, py - 34 + i * 5); g.quadraticCurveTo(px + 58 - i * 3, py + 10, px + 46 - i * 4, py + 50); g.stroke(); }
  q = g.createRadialGradient(px - 9, py - 32, 6, px + 2, py - 8, 62); q.addColorStop(0, '#f6f4e8'); q.addColorStop(.6, '#dcdccc'); q.addColorStop(1, '#8b9486');
  g.fillStyle = q; g.beginPath(); g.moveTo(px - 32, py - 34); g.bezierCurveTo(px - 32, py - 76, px + 36, py - 76, px + 36, py - 34); g.bezierCurveTo(px + 38, py + 8, px + 30, py + 32, px + 3, py + 47); g.bezierCurveTo(px - 24, py + 32, px - 33, py + 8, px - 32, py - 34); g.fill();   // face with a high forehead
  g.strokeStyle = '#3d463c'; g.lineWidth = 2.6; [[-17, -1], [17, 1]].forEach(e => { g.beginPath(); g.moveTo(px + e[0] - 9, py - 22); g.quadraticCurveTo(px + e[0], py - 28, px + e[0] + 10, py - 21); g.stroke(); el(px + e[0], py - 13, 7, 3.6, '#f5f4ea'); el(px + e[0], py - 13, 3.2, 3.4, '#232823'); g.lineWidth = 1.4; g.beginPath(); g.moveTo(px + e[0] - 8, py - 6); g.quadraticCurveTo(px + e[0], py - 2, px + e[0] + 8, py - 6); g.stroke(); g.lineWidth = 2.6; });
  g.lineWidth = 1.8; g.beginPath(); g.moveTo(px + 6, py - 14); g.quadraticCurveTo(px + 11, py + 4, px + 9, py + 8); g.quadraticCurveTo(px + 2, py + 13, px - 5, py + 8); g.stroke();
  g.lineWidth = 2.4; g.beginPath(); g.moveTo(px - 11, py + 22); g.quadraticCurveTo(px + 2, py + 19, px + 15, py + 22); g.stroke(); g.lineWidth = 1.2; g.beginPath(); g.moveTo(px - 6, py + 28); g.quadraticCurveTo(px + 3, py + 31, px + 11, py + 28); g.stroke(); g.beginPath(); g.moveTo(px - 16, py + 7); g.quadraticCurveTo(px - 21, py + 16, px - 17, py + 24); g.stroke(); g.beginPath(); g.moveTo(px + 20, py + 7); g.quadraticCurveTo(px + 25, py + 16, px + 21, py + 24); g.stroke();
  q = g.createLinearGradient(px, 0, px + 38, 0); q.addColorStop(0, 'rgba(60,70,58,0)'); q.addColorStop(1, 'rgba(60,70,58,.42)'); g.fillStyle = q; g.beginPath(); g.ellipse(px + 10, py - 10, 28, 56, 0, 0, T); g.fill();
  g.strokeStyle = 'rgba(50,60,48,.2)'; g.lineWidth = .9; for (let i = -60; i < 50; i += 3) { g.beginPath(); g.moveTo(px - 30, py + i); g.quadraticCurveTo(px, py + i + 6, px + 34, py + i - 2); g.stroke(); }
  g.restore();
  // words, numbers, seals
  tx('FEDERAL RESERVE NOTE', px, 23, 'bold 13px Georgia,serif', '#eff0e2'); tx('THE UNITED STATES OF AMERICA', 460, 50, 'bold 13px Georgia,serif', ink, .7); tx('ONE HUNDRED DOLLARS', px, H - 21, 'bold 16px Georgia,serif', '#f1f2e4');
  tx('LB 24680135 F', 494, 74, 'bold 17px "Courier New",monospace', '#2e7a4d'); tx('LB 24680135 F', 118, 184, 'bold 14px "Courier New",monospace', '#2e7a4d', .9);
  const num = (x, y, h, sx, f) => { g.save(); g.translate(x, y); g.scale(sx, 1); g.font = '900 ' + h + 'px Georgia,serif'; g.lineWidth = 6; g.strokeStyle = '#e8e8da'; g.strokeText('100', 0, 0); g.fillStyle = f; g.fillText('100', 0, 0); g.restore(); };
  num(78, 53, 50, .88, ink); num(70, H - 50, 44, .85, ink); num(W - 62, 52, 40, .8, ink); num(W - 86, H - 55, 66, .84, '#2f6b48');
  const seal = (x, y, r, f) => { g.fillStyle = f; g.beginPath(); for (let i = 0; i < 48; i++) { const a = i / 48 * T, R = i % 2 ? r : r * .9; g.lineTo(x + R * Math.cos(a), y + R * Math.sin(a)); } g.fill(); g.strokeStyle = '#e6e8d8'; g.lineWidth = 2; g.beginPath(); g.arc(x, y, r * .72, 0, T); g.stroke(); g.beginPath(); g.arc(x, y, r * .36, 0, T); g.stroke(); for (let i = 0; i < 20; i++) { const a = i / 20 * T; g.beginPath(); g.moveTo(x + r * .4 * Math.cos(a), y + r * .4 * Math.sin(a)); g.lineTo(x + r * .66 * Math.cos(a), y + r * .66 * Math.sin(a)); g.lineWidth = 1; g.stroke(); } };
  seal(132, 118, 38, '#3a423a'); seal(446, 132, 36, '#2f7d50');
  g.strokeStyle = ink; g.lineWidth = 1.4; [[170, 212], [420, 196]].forEach((o, k) => { g.beginPath(); for (let i = 0; i < 26; i++) g.lineTo(o[0] + i * 2.5, o[1] + 7 * Math.sin(i * 1.3 + k) * rnd(i + k * 9)); g.stroke(); });
  tx('SERIES 1996', 440, 218, '9px Georgia,serif');
  return c;
}
function bent(flat, amp, wave, ph, lean) {                               // the same note, curled like paper in the air
  const c = document.createElement('canvas'), g = c.getContext('2d'), n = 460, H = flat.height * n / flat.width; c.width = n + 20; c.height = H + amp * 2 + Math.abs(lean) + 20;
  const put = d => { for (let x = 0; x < n; x++) {
    const a = x / n * Math.PI * 2 * wave + ph, y = amp + 6 + amp * Math.sin(a) + (lean > 0 ? lean * x / n : -lean * (1 - x / n)), sh = Math.cos(a), sq = 1 - .1 * Math.abs(sh);
    if (d) { g.fillStyle = 'rgba(30,40,45,.05)'; g.fillRect(x + 8, y + 9, 1, H * sq); continue; }
    g.drawImage(flat, x * flat.width / n, 0, flat.width / n, flat.height, x + 3, y, 1.7, H * sq);
    g.fillStyle = sh > 0 ? 'rgba(255,255,250,' + (sh * .34).toFixed(3) + ')' : 'rgba(18,26,18,' + (-sh * .42).toFixed(3) + ')'; g.fillRect(x + 3, y, 1, H * sq);
  } };
  put(true); put(false);
  return c.toDataURL();
}
let rainPics = null;
function rain() {
  const on = D.set.rain; $('rtg').classList.toggle('on', on); $('rtg').setAttribute('aria-checked', on);
  ['rl', 'rr'].forEach((id, k) => {
    const box = $(id); if (!on) { box.innerHTML = ''; return; } if (box.firstChild) return;
    if (!rainPics) { const f = billPic(); rainPics = [bent(f, 34, .9, 0, 30), bent(f, 44, .65, 1.2, -36), bent(f, 26, 1.15, 2.6, 14), bent(f, 50, .55, 4, -20), bent(f, 40, .8, 5.2, 44)]; }
    let h = '';
    for (let i = 0; i < 9; i++) {
      const v = n => { const x = Math.sin((i + 1) * 12.9898 + k * 37.7 + n * 78.233) * 43758.5453; return x - Math.floor(x); }, t = 24 + v(1) * 14;
      h += '<i class="fall" style="left:' + ((i * 37 + k * 20) % 100 * .72 + v(2) * 8).toFixed(1) + '%;animation-duration:' + t.toFixed(1) + 's;animation-delay:-' + (t * (i / 9 + v(3) * .06)).toFixed(1) + 's"><i class="sway" style="animation-duration:' + (5 + v(4) * 4).toFixed(1) + 's"><img alt="" src="' + rainPics[(i + k * 2) % 5] + '" style="width:' + Math.round(104 + v(5) * 40) + 'px;--r:' + Math.round(v(6) * 360) + 'deg;animation-duration:' + (12 + v(7) * 9).toFixed(1) + 's' + (i % 2 ? ';animation-direction:alternate-reverse' : '') + '"></i></i>';
    }
    box.innerHTML = h;
  });
}
function toggleRain() { D.set.rain = !D.set.rain; rain(); setting('Falling dollars', D.set.rain ? 'on' : 'off', D.set.rain ? 'Dollars on' : 'Dollars off'); }
function fillMonths() {
  const was = $('month').value, ms = D.months.slice().reverse().slice(0, 36);
  $('month').innerHTML = ms.map(m => '<option value="' + m + '">' + mLong(m) + '</option>').join('');
  $('month').value = was && ms.indexOf(was) >= 0 ? was : curM();
}
function pickMonth(k) { $('month').value = k; cell = boxOpen = editing = null; barOpen = ''; payOpen = -1; allRows = {}; render(); }
const HASH = {p1: '', p2: '#search', p3: '#payments'};
function showPage(p, stay) {
  const was = page; page = p;
  ['p1', 'p2', 'p3'].forEach(x => { $(x).classList.toggle('on', x === p); $('t' + x.slice(1)).classList.toggle('on', x === p); });
  $('month').style.display = p === 'p2' ? 'none' : '';
  history[stay || was === p ? 'replaceState' : 'pushState'](null, '', location.pathname + HASH[p]);       // the browser's Back goes to the page before
  window.scrollTo(0, 0);
}
window.addEventListener('popstate', () => { closePop(); showPage(Object.keys(HASH).find(k => HASH[k] === location.hash) || 'p1', true); });
// A tab is also its own home button: it opens the way it does the first time
function tabHome(p) {
  if (D) {
    const again = page === p;
    allRows = {};
    if (p === 'p3') { Object.assign(F, {type: '', cat: '', acc: '', view: 'date'}); payOpen = -1; ['pay', 'cards', 'bym', 'gone'].forEach(k => delete SORT[k]); if (again) $('month').value = curM(); }
    if (p === 'p2') { $('q').value = $('fa').value = ''; $('fp').value = '3'; $('sdt').style.display = 'none'; dirF = ''; older = false; delete SORT.res; }
    if (p === 'p1' && again) { cell = boxOpen = editing = null; barOpen = accOpen = ''; $('month').value = curM(); }
    render();
  }
  showPage(p);
  if (p === 'p2' && $('q')) $('q').focus({preventScroll: true});
}

function render() {
  if (!D) return;
  const act = D.tx.filter(t => !isInactive(t.acc)), upTo = act.reduce((x, t) => t.date > x ? t.date : x, '');
  $('upto').textContent = 'Entries up to ' + dShort(upTo);
  $('drop').innerHTML = D.activeAcc.map(a => '<div><span>' + esc(accName(a)) + '</span><b>' + dShort(D.cover[a].to) + '</b></div>').join('') + '<div><button onclick="logout()">Log out</button></div>';
  $('drop').style.display = dropOn ? '' : 'none';
  $('p1').innerHTML = pageMain();
  $('p3').innerHTML = pagePay();
  if (!$('q')) $('p2').innerHTML = pageSearch();
  runSearch();
  const e = document.querySelector('.edit'); if (e) { e.focus(); e.select(); }
}
const redraw = () => render();

// ---------- Windows: open and close, on / off, hold and drag up or down (all remembered in the sheet) ----------
const isOpen = id => D.set.open.indexOf(id) >= 0;
const WNAME = {alerts: '🔔 Things to check', chart: '📊 Expected and spent', cats: '🗂️ Categories', trend: '📅 Spending each month', stm: '💳 Statement dates'};
function toggleWin(id) {
  if (dragged) return;
  const o = D.set.open, i = o.indexOf(id);
  if (i >= 0) o.splice(i, 1); else o.push(id);
  render(); setting('Open windows', o.join('|'), null);
}
function showWin(id, on) {
  D.set.off = D.set.off.filter(x => x !== id); if (!on) D.set.off.push(id);
  render(); setting('Hidden windows', D.set.off.join('|'), on ? 'Shown again' : 'Moved to Hidden windows');
}
function win(id, icon, bg, title, side, body) {
  const o = isOpen(id), mv = WNAME[id];
  return '<section class="win' + (o ? ' open' : '') + '"' + (mv ? ' data-w="' + id + '"' : '') + '><div class="wh"' + (mv ? ' onpointerdown="dragStart(event,\'' + id + '\')"' : '') + '><button class="wt" aria-expanded="' + o + '" onclick="toggleWin(\'' + id + '\')">' + (mv ? '<span class="dots" aria-hidden="true">⋮</span>' : '') + '<span class="wi" style="background:' + bg + '">' + icon + '</span><b>' + title + '</b><span class="ws">' + side + '</span><span class="chev">▼</span></button>' +
    (mv ? '<button class="tg on xs" role="switch" aria-checked="true" title="Hide this window" aria-label="Hide ' + title + '" onclick="showWin(\'' + id + '\',false)"></button>' : '') + '</div>' + (o ? '<div class="wb">' + body() + '</div>' : '') + '</section>';
}
const winOrder = () => WINS.map((w, i) => [D.set.order.indexOf(w) < 0 ? 100 + i : D.set.order.indexOf(w), w]).sort((a, b) => a[0] - b[0]).map(x => x[1]);
let drag = null, dragged = false;
function dragStart(e, id) {
  if (e.button || e.target.closest('.tg')) return;
  drag = {id: id, y: e.clientY, x: e.clientX, on: false, mouse: e.pointerType === 'mouse', pid: e.pointerId, t: setTimeout(dragOn, 350)};
}
function dragOn() {
  if (!drag || drag.on) return;
  clearTimeout(drag.t); drag.on = true;
  document.body.classList.add('moving');
  const el = document.querySelector('[data-w="' + drag.id + '"]'); el.classList.add('held');
  const r = el.getBoundingClientRect(); drag.dy = drag.y - (r.top + r.height / 2);        // the windows close while you move them, so the place under the finger shifts
  if (window.getSelection) getSelection().removeAllRanges();
}
function dragMove(e) {
  if (!drag || e.pointerId !== drag.pid) return;
  if (!drag.on) {
    const d = Math.abs(e.clientY - drag.y) + Math.abs(e.clientX - drag.x);
    if (d > 8) { if (drag.mouse) dragOn(); else { clearTimeout(drag.t); drag = null; } }
    return;
  }
  const el = document.querySelector('[data-w="' + drag.id + '"]'), y = e.clientY - drag.dy, all = Array.prototype.slice.call(document.querySelectorAll('[data-w]'));
  const i = all.indexOf(el), mid = x => { const r = x.getBoundingClientRect(); return r.top + r.height / 2; };
  if (i > 0 && y < mid(all[i - 1])) all[i - 1].before(el);
  else if (i < all.length - 1 && y > mid(all[i + 1])) all[i + 1].after(el);
}
function dragEnd(e) {
  if (!drag || e.pointerId !== drag.pid) return;
  clearTimeout(drag.t); const on = drag.on; drag = null;
  if (!on) return;
  dragged = true; setTimeout(() => { dragged = false; }, 60);
  document.body.classList.remove('moving');
  const seen = Array.prototype.map.call(document.querySelectorAll('[data-w]'), x => x.dataset.w), was = winOrder(), now = [];
  let k = 0; was.forEach(w => now.push(seen.indexOf(w) >= 0 ? seen[k++] : w));                // windows not on the page now keep their place
  D.set.order = now; render();
  if (now.join() !== was.join()) setting('Window order', now.join('|'));
}
document.addEventListener('pointermove', dragMove); document.addEventListener('pointerup', dragEnd); document.addEventListener('pointercancel', dragEnd);
document.addEventListener('touchmove', e => { if (drag && drag.on) e.preventDefault(); }, {passive: false});

// ---------- Sorting: click a heading, click again to turn it around ----------
const SORT = {}, TEXT = {name: 1, acc: 1, day: 1, type: 1, st: 1, tag: 1};
function setSort(id, k) {
  const o = SORT[id];
  SORT[id] = {k: k, up: o && o.k === k ? !o.up : !!TEXT[k]};               // names A to Z first, numbers and dates biggest / newest first
  allRows = {}; render();
}
// keys = {name: row => value, ...}; def = the heading it is sorted by until you click ('' = the list's own order)
function sorted(id, list, keys, def) {
  const o = SORT[id] = SORT[id] && (keys[SORT[id].k] || !SORT[id].k) ? SORT[id] : {k: def, up: !!TEXT[def]}, f = keys[o.k];
  if (!f) return list;
  return list.map((x, i) => [f(x), i, x]).sort((a, b) => ((typeof a[0] === 'string' ? a[0].localeCompare(b[0]) : a[0] - b[0]) * (o.up ? 1 : -1)) || a[1] - b[1]).map(x => x[2]);
}
const sortBtn = (id, k, l) => { const o = SORT[id] || {}, on = o.k === k; return '<button class="so' + (on ? ' on' : '') + '" title="Sort" onclick="event.stopPropagation();setSort(\'' + id + '\',\'' + k + '\')">' + l + '<i>' + (on ? (o.up ? '▲' : '▼') : '⇅') + '</i></button>'; };
const lnHead = (id, st, noDate) => '<div class="lw"><div class="ln hd' + (st ? ' st' : '') + '"><span class="d">' + (noDate ? '' : sortBtn(id, 'date', 'Date')) + '</span><span class="nm">' + sortBtn(id, 'name', 'Name') + '</span><span class="a">' + sortBtn(id, 'acc', 'Card') + '</span>' + (st ? '<span class="sx">' + (st === 1 ? sortBtn(id, 'st', 'Status') : '') + '</span>' : '') + '<span class="m">' + sortBtn(id, 'amt', 'Amount') + '</span></div><span class="eye"></span></div>';
const TXK = {date: t => t.date, name: t => t.name, acc: t => accName(t.acc), amt: t => t.val};
// Entries as lines, with their headings
function txList(id, list, cap, def) { const l = sorted('line' + id, list, TXK, def); return (l.length > 1 ? lnHead('line' + id) : '') + capped(id, l, txLine, cap); }

// ---------- Lines: date, name, card, amount ----------
const nameHtml = (n, org) => esc(n) + (org && norm(org) !== norm(n) ? '<span class="og">' + esc(org) + '</span>' : '');
const chips = t => (t.isNew ? ' <span class="chip c-blue">New</span>' : '') + (D.notes[t.key] ? ' <span class="nt" title="' + esc(D.notes[t.key]) + '">📝</span>' : '');
// The eye next to a payment: hidden = One-time, not counted this month or next
const eyeBtn = t => t && t.exp ? '<button class="eye" title="' + (t.one ? 'Hidden, not counted. Click to count it' : 'Hide: don\'t count it') + '" aria-label="' + (t.one ? 'Count ' : 'Hide ') + esc(t.name) + '" onclick="setWhen(' + t.i + ',' + (t.one ? '\'Every month\',1' : 'ONE') + ')">' + (t.one ? EYEOFF : EYE) + '</button>' : '<span class="eye"></span>';
const lw = (t, h, cls) => '<div class="lw' + (cls || '') + '">' + h + eyeBtn(t) + '</div>';
// One click opens the payment, two quick clicks on its name change the name
function lineTap(e, i) { if (e.target.closest && e.target.closest('.nm')) tap('t' + i, () => showTx(i), () => showTx(i, true)); else showTx(i); }
const txRow = (t, d, v, tag, cls) => '<button class="ln" onclick="lineTap(event,' + t.i + ')"><span class="d">' + d + '</span><span class="nm">' + nameHtml(t.name, t.org) + (tag || '') + chips(t) + '</span><span class="a">' + esc(accName(t.acc)) + '</span><span class="m' + (cls || '') + '">' + v + '</span></button>';
const txLine = t => lw(t, txRow(t, dShort(t.date), money(t.val), t.ecat === ONE ? ' <span class="muted small">' + esc(cName(t.ocat)) + '</span>' : '', t.val < 0 ? ' green' : ''));
const totLine = (l, v) => '<div class="lw"><div class="ln t"><span></span><span>' + l + '</span><span></span><span class="m">' + money(v) + '</span></div><span class="eye"></span></div>';
function capped(id, list, f, cap) {
  const all = allRows[id] || list.length <= cap + 3;
  return (all ? list : list.slice(0, cap)).map(f).join('') + (all ? '' : '<button class="more" onclick="allRows[\'' + id + '\']=1;redraw()">Show all ' + list.length + '</button>');
}
const txIn = (c, m) => D.tx.filter(t => t.exp && t.ecat === c && t.m === m).sort(byNew);
const spentLines = (c, m, id) => { const l = txIn(c, m); return l.length ? txList(id, l, 10, 'date') + totLine('Total', sum(l, t => t.val)) : '<div class="empty">Nothing in ' + mName(m) + '.</div>'; };
// Where an Expected number comes from: every payment of last month (hidden ones in grey), bills due now, or the usual average
function expLines(c, m, E) {
  const x = E.cats[c]; let h = '';
  if (!x) return '<div class="empty">Nothing expected.</div>';
  const line = (d, n, a, v) => '<div class="lw"><div class="ln"><span class="d">' + d + '</span><span class="nm">' + n + '</span><span class="a">' + a + '</span><span class="m">' + money(v) + '</span></div><span class="eye"></span></div>';
  if (!SORT.exp) SORT.exp = {k: 'date', up: false};
  const row = l => { const tag = l.due ? ' <span class="muted small">due</span>' : l.off && l.off !== 'hidden' ? ' <span class="muted small">' + l.off + '</span>' : '';
    return l.t ? lw(l.due ? null : l.t, txRow(Object.assign({}, l.t, {name: l.name}), dShort(l.date), money(l.amt), tag), l.off ? ' off' : '') : line(dShort(l.date), esc(l.name) + tag, esc(accName(l.acc)), l.amt); };
  const ls = sorted('exp', x.lines, {date: r => r.date, name: r => r.name, acc: r => accName(r.acc), amt: r => r.amt}, 'date');
  h += (ls.length > 1 ? lnHead('exp') : '') + ls.filter(l => !l.off).map(row).join('') + ls.filter(l => l.off).map(row).join('');
  if (x.usualMonths.length && x.usual) {
    if (x.lines.length) h += line('', 'Usual spending, average of ' + x.usualMonths.map(p => mShort(p.m)).join(', '), '', x.usual);
    else h += x.usualMonths.map(p => line(mShort(p.m), 'Spent in ' + mName(p.m), '', p.v)).join('');
  }
  if (x.own !== undefined) h += totLine('System', x.auto) + '<div class="lw"><div class="ln t own"><span></span><span>Your own number</span><span></span><span class="m">' + money(x.own) + '</span></div><span class="eye"></span></div>';
  else h += totLine(x.usualMonths.length && x.usual && !x.lines.length ? 'Average of ' + x.usualMonths.length + ' months' : 'Total', x.total);
  return h;
}
const bdx = (title, close, body, extra) => '<div class="bdx"><div class="bdh"><span>' + title + '</span><span>' + (extra || '') + '<button class="cl" aria-label="Close" onclick="' + close + '">×</button></span></div>' + body + '</div>';

// =====================================================================
//  Page 1: Expense Analysis
// =====================================================================
function pageMain() {
  const m = mSel(), cur = m === curM(), pm = prevMonth(m), E = expected(m), spent = monthTotal(m), last = monthTotal(pm);
  const p = E.value ? spent / E.value * 100 : 0;
  const warn = k => { const s = D.mstat[k]; return s && s.miss.length && k < curM() ? '<div class="warn">' + s.miss.length + (s.miss.length > 1 ? ' accounts are' : ' account is') + ' not fully added yet</div>' : ''; };
  const box = (id, cls, l, v, f, vr, extra) => {
    const on = boxOpen && boxOpen.id === id, b = (t, x) => '<button class="' + (on && boxOpen.type === t ? 'on' : '') + '" onclick="event.stopPropagation();tapBox(\'' + id + '\',\'' + t + '\')">' + t + ' <b>' + money0(x) + '</b></button>';
    return '<div class="box ' + cls + (on ? ' on' : '') + '" role="button" tabindex="0" onkeydown="if(event.key===\'Enter\'&&event.target===this)this.click()" onclick="tapBox(\'' + id + '\',\'\')"><div class="l">' + l + '</div><div class="v">' + money0(v) + '</div><div class="fv">' + b('Fixed', f) + b('Variable', vr) + '</div>' + (extra || '') + '</div>';
  };
  let h = '<div class="big">' +
    box('exp', 'b1', 'Expected in ' + mName(m), E.value, E.Fixed, E.Variable) +
    box('last', 'b2', (cur ? 'Last month · ' : 'Month before · ') + mName(pm), last, monthTotal(pm, 'Fixed'), monthTotal(pm, 'Variable'), warn(pm)) +
    box('spent', 'b3', cur ? 'Spent so far in ' + mName(m) : 'Spent in ' + mName(m), spent, monthTotal(m, 'Fixed'), monthTotal(m, 'Variable'),
      '<div class="prog" title="' + Math.round(p) + '% of Expected"><i class="' + (p > 100 ? 'over' : '') + '" style="width:' + Math.min(Math.max(p, 0), 100) + '%"></i></div>' + warn(m)) + '</div>';
  if (boxOpen) h += '<div style="margin-bottom:12px">' + boxPanel(m, E) + '</div>';
  const open = D.alerts.filter(a => !D.reviews[a.key]);
  const ck = cur ? pm : m, W = {
    alerts: () => open.length ? win('alerts', '🔔', '#fdf0d8', 'Things to check', open.length, () => alertsBody(open)) : '',
    chart: () => boxOpen && (boxOpen.id === 'last' ? pm : m) !== ck ? '' : win('chart', '📊', '#e3eefe', 'Expected and spent', mName(ck), () => chartBody(ck, ck === m ? E : expected(ck))),   // the last full month; not under a box of another month
    cats: () => win('cats', '🗂️', '#efe9fd', 'Categories', '', () => catsBody(m, E)),
    trend: () => win('trend', '📅', '#dcf5ef', 'Spending each month', '', () => trendBody(m)),
    stm: () => win('stm', '💳', '#fdf0d8', 'Statement dates', D.activeAcc.length + ' active', stmBody)
  };
  h += winOrder().filter(w => D.set.off.indexOf(w) < 0).map(w => W[w]()).join('');
  const off = winOrder().filter(w => D.set.off.indexOf(w) >= 0);
  if (off.length) h += '<div class="hw"><div class="muted small">Hidden windows</div>' + off.map(w => '<div><span>' + WNAME[w] + '</span><button class="tg xs" role="switch" aria-checked="false" aria-label="Show ' + WNAME[w].slice(3) + '" onclick="showWin(\'' + w + '\',true)"></button></div>').join('') + '</div>';
  return h;
}
function tapBox(id, type) { boxOpen = boxOpen && boxOpen.id === id && boxOpen.type === type ? null : {id: id, type: type, cat: ''}; allRows = {}; render(); }
function boxPanel(m, E) {
  const b = boxOpen, k = b.id === 'last' ? prevMonth(m) : m, val = c => b.id === 'exp' ? (E.cats[c] ? E.cats[c].total : 0) : catSpent(c, k);
  const l = sorted('box', D.catList.filter(c => isOn(c) && (!b.type || catType(c) === b.type) && Math.abs(val(c)) >= 0.005), {name: cName, type: catType, amt: val}, 'amt');
  const t = (b.id === 'exp' ? 'Expected in ' : 'Spent in ') + mName(k) + (b.type ? ' · ' + b.type : '');
  return bdx(t, 'boxOpen=null;redraw()', '<div class="ln hd"><span class="d"></span><span class="nm">' + sortBtn('box', 'name', 'Category') + '</span><span class="a">' + (b.type ? '' : sortBtn('box', 'type', 'Type')) + '</span><span class="m">' + sortBtn('box', 'amt', 'Amount') + '</span></div>' + l.map(c => '<button class="ln" onclick="boxOpen.cat=boxOpen.cat===D.catList[' + ci(c) + ']?\'\':D.catList[' + ci(c) + '];redraw()"><span class="d">' + cIcon(c) + '</span><span class="nm"><b>' + esc(cName(c)) + '</b></span><span class="a">' + (b.type ? '' : catType(c) + ' ') + (b.cat === c ? '▲' : '▼') + '</span><span class="m">' + money(val(c)) + '</span></button>' +
    (b.cat === c ? '<div style="background:#fff;border-radius:12px;padding:4px 12px;margin:4px 0 8px">' + (b.id === 'exp' ? expLines(c, m, E) : spentLines(c, k, 'box')) + '</div>' : '')).join('') + totLine('Total', sum(l, val)));
}

// ---------- Things to check ----------
function alertsBody(open) {
  const l = sorted('alerts', open, {name: x => x.t, tag: x => x.tag, amt: x => x.amt}, '');
  return (l.length > 1 ? '<div class="hdl">' + sortBtn('alerts', 'name', 'Name') + sortBtn('alerts', 'tag', 'Reason') + '<span></span>' + sortBtn('alerts', 'amt', 'Amount') + '</div>' : '') + l.map(x => { const i = D.alerts.indexOf(x);
    return '<div class="al"><button style="text-align:left;min-width:0" onclick="showTx(' + x.tx + ')"><b>' + esc(x.t) + '</b> <span class="chip c-' + x.tone + '">' + esc(x.tag) + '</span><div class="muted small">' + esc(x.sub) + '</div></button><span class="x"><b>' + money(x.amt) + '</b>' + (x.nw >= 0 && D.tx[x.nw].isNew ? '<button class="btn sm" onclick="newName(' + i + ',ONE)">One-time</button><button class="btn sm" onclick="newName(' + i + ',\'Every month\')">Every month</button>' : '<button class="btn sm" onclick="okAlert(' + i + ')">OK</button>') + '</span></div>'; }).join('');
}
function okAlert(i) {
  const x = D.alerts[i]; D.reviews[x.key] = {status: 'Checked', on: D.today};
  if (x.pk) { D.set.routine[x.pk] = true; save('saveSetting', ['Routine payee', x.pk, 'add'], null); }
  analyze(); render(); save('setReview', [x.key, 'Checked']);
}
function newName(i, v) { const x = D.alerts[i]; D.reviews[x.key] = {status: v, on: D.today}; save('setReview', [x.key, v], null); setWhen(x.nw, v); }

// ---------- Expected and spent (bars) ----------
function chartBody(m, E) {
  const v = c => ({c: c, e: E.cats[c] ? Math.max(E.cats[c].total, 0) : 0, s: Math.max(catSpent(c, m), 0)});
  const l = sorted('chart', D.catList.filter(isOn).map(v).filter(x => x.e >= 1 || x.s >= 1).sort((a, b) => Math.max(b.e, b.s) - Math.max(a.e, a.s)), {name: x => cName(x.c), amt: x => x.s, exp: x => x.e, over: x => x.s - x.e}, '');
  const mx = Math.max.apply(null, l.map(x => Math.max(x.e, x.s)).concat([1])), w = n => (n / mx * 100).toFixed(2) + '%';
  const k = (id, col, t) => '<span><i style="background:' + col + '"></i>' + sortBtn('chart', id, t) + '</span>';
  return '<div class="key"><span>' + sortBtn('chart', 'name', 'Category') + '</span>' + k('exp', '#e6ecf5', 'Expected') + k('amt', '#8dbbf8', 'Spent') + k('over', '#f08b80', 'Over') + '</div>' +
    l.map(x => '<button class="br" onclick="barOpen=barOpen===D.catList[' + ci(x.c) + ']?\'\':D.catList[' + ci(x.c) + '];redraw()"><span class="cn"><i>' + cIcon(x.c) + '</i>' + esc(cName(x.c)) + '</span><span class="trk"><i class="e" style="width:' + w(x.e) + '"></i><i class="s' + (x.s > x.e + 0.5 ? ' cut' : '') + '" style="width:' + w(Math.min(x.s, x.e)) + '"></i>' +
      (x.s > x.e + 0.5 ? '<i class="o" style="left:' + w(x.e) + ';width:' + w(x.s - x.e) + '"></i>' : '') + '</span><span class="r"><b class="' + (x.s > x.e + 0.5 ? 'red' : '') + '">' + money0(x.s) + '</b> <span class="muted">of ' + money0(x.e) + '</span></span></button>' +
      (barOpen === x.c ? bdx(cIcon(x.c) + ' ' + esc(cName(x.c)) + ' · ' + mName(m), 'barOpen=\'\';redraw()', '<div class="pt">Expected</div>' + expLines(x.c, m, E) + '<div class="pt">Spent</div>' + spentLines(x.c, m, 'bar')) : '')).join('');
}

// ---------- Categories ----------
function catsBody(m, E) {
  const old = [1, 2, 3].map(n => monthAdd(m, -n)), cur = m === curM();
  const ex = c => E.cats[c] ? E.cats[c].total : 0;
  const has = c => [m].concat(old).some(k => Math.abs(catSpent(c, k)) >= 0.5) || ex(c) >= 0.5 || (E.cats[c] && E.cats[c].own !== undefined);
  const val = (c, k) => k === 'exp' ? ex(c) : catSpent(c, k);
  const keys = {name: cName, type: catType, exp: ex, m: c => catSpent(c, m), o1: c => catSpent(c, old[0]), o2: c => catSpent(c, old[1]), o3: c => catSpent(c, old[2])}, srt = l => sorted('cats', l, keys, 'exp');
  const on = srt(D.catList.filter(c => isOn(c) && has(c))), off = (has(ONE) ? [ONE] : []).concat(srt(D.catList.filter(c => !isOn(c) && has(c))));
  const row = c => {
    const i = c === ONE ? -1 : ci(c), n = (k, cls) => { const v = val(c, k), o = cell && cell.c === c && cell.k === k, own = k === 'exp' && E.cats[c] && E.cats[c].own !== undefined;
      if (k === 'exp' && editing === c) return '<td class="n"><input class="edit" inputmode="decimal" value="' + Math.round(v * 100) / 100 + '" onkeydown="if(event.key===\'Enter\')this.blur();if(event.key===\'Escape\'){editing=cell=null;redraw()}" onblur="saveOwn(' + i + ',this.value)"></td>';
      if (c === ONE && k === 'exp') return '<td class="n"><span class="num zero">-</span></td>';
      return '<td class="n ' + cls + '"><button class="num' + (k === 'exp' ? ' ed' : '') + (o ? ' on' : '') + (own ? ' own' : '') + (Math.abs(v) < 0.5 ? ' zero' : '') + (k === m && ex(c) && v > ex(c) + 0.5 ? ' over' : '') + '"' + ' onclick="tapCell(' + i + ',\'' + k + '\')">' + money0(v) + '</button></td>'; };
    let h = '<tr><td><button class="cn" onclick="tapCell(' + i + ',\'' + (c === ONE ? m : 'exp') + '\')"><i>' + cIcon(c) + '</i>' + esc(cName(c)) + '</button></td><td class="c">' + (c === ONE ? '' : '<button class="tg' + (catType(c) === 'Fixed' ? ' on' : '') + '" role="switch" aria-checked="' + (catType(c) === 'Fixed') + '" aria-label="' + esc(cName(c)) + ' fixed" onclick="setType(' + i + ')"></button>') + '</td>' +
      n('exp', '') + n(m, 'main') + old.map(k => n(k, 'old')).join('') + '<td class="c">' + (c === ONE ? '' : '<button class="eye" title="' + (isOn(c) ? 'Hide' : 'Show') + '" aria-label="' + (isOn(c) ? 'Hide ' : 'Show ') + esc(cName(c)) + '" onclick="toggleHide(' + i + ')">' + (isOn(c) ? EYE : EYEOFF) + '</button>') + '</td></tr>';
    if (cell && cell.c === c) {
      const exp = cell.k === 'exp', x = E.cats[c];
      h += '<tr class="bd"><td colspan="8">' + bdx(cIcon(c) + ' ' + esc(cName(c)) + ' · ' + (exp ? 'Expected in ' + mName(m) : 'Spent in ' + mName(cell.k)), 'cell=null;redraw()', exp ? expLines(c, m, E) : spentLines(c, cell.k, 'cell'),
        exp ? (x && x.own !== undefined ? '<button class="btn sm" onclick="saveOwn(' + i + ',\'\')">Remove my number</button> ' : '') : '') + '</td></tr>';
    }
    return h;
  };
  const tot = (label, l, cls) => '<tr class="' + cls + '"><td>' + label + '</td><td></td>' + ['exp', m].concat(old).map(k => '<td class="n"><span style="padding:0 8px">' + money0(sum(l, c => val(c, k))) + '</span></td>').join('') + '<td></td></tr>';
  const th = (k, l, cls) => '<th class="' + (cls || 'n') + '">' + sortBtn('cats', k, l) + '</th>';
  const head = '<tr>' + th('name', 'Category', ' ') + th('type', 'Fixed', 'c') + th('exp', 'Expected') + th('m', 'Spent in ' + mShort(m)) + old.map((k, i) => th('o' + (i + 1), mShort(k))).join('') + '<th></th></tr>';
  let body;
  if (byType) body = ['Fixed', 'Variable'].map(t => { const l = on.filter(c => catType(c) === t); return l.length ? '<tr class="grp"><td colspan="8">' + t + '</td></tr>' + l.map(row).join('') + tot(t + ' total', l, 'sub') : ''; }).join('');
  else body = on.map(row).join('');
  let h = '<div class="wtools"><span>Group by type</span><button class="tg' + (byType ? ' on' : '') + '" role="switch" aria-checked="' + byType + '" aria-label="Group by type" onclick="byType=!byType;redraw()"></button></div><div class="scroll"><table>' + head + body + tot('Total', on, 'tot') + '</table></div>';
  if (off.length) h += '<button class="more" onclick="allRows.off=!allRows.off;redraw()">' + (allRows.off ? '▲' : '▼') + ' Hidden, not counted (' + off.length + ')</button>' + (allRows.off ? '<div class="scroll"><table>' + head + off.map(row).join('') + '</table></div>' : '');
  return h;
}
const catAt = i => i < 0 ? ONE : D.catList[i];
function tapCell(i, k) {
  const c = catAt(i), go = () => { cell = cell && cell.c === c && cell.k === k ? null : {c: c, k: k}; delete allRows.cell; render(); };
  if (k === 'exp') tap('e' + i, go, () => editExp(i)); else go();
}
// Two quick clicks on an Expected number: it opens for typing, with its breakdown under it
function editExp(i) { editing = D.catList[i]; cell = {c: editing, k: 'exp'}; delete allRows.cell; render(); }
function saveOwn(i, v) {
  const c = D.catList[i], m = mSel(), n = amtOf(v), was = expected(m).cats[c], wasV = was ? was.total : 0, typed = editing === c;
  if (!typed && v !== '') return;                               // closed with Escape
  editing = null;
  if (typed && n !== null && Math.abs(n - Math.round(wasV * 100) / 100) < 0.005) { setTimeout(() => { if (!editing) render(); }, 200); return; }   // nothing changed; wait, so the click that left the box still lands
  const val = n === null || n < 0 ? 'auto' : String(n);
  (D.set.own[c] = D.set.own[c] || {})[m] = val;
  cell = null; render();
  setting('Expected: ' + c + ' @ ' + m, val, val === 'auto' ? 'Saved, the system\'s number again' : 'Saved from ' + mName(m) + ' on');
}
function setType(i) { const c = D.catList[i], v = catType(c) === 'Fixed' ? 'Variable' : 'Fixed'; D.set.ctype[c] = v; analyze(); render(); setting('Category type: ' + c, v); }
function toggleHide(i) {
  const c = D.catList[i], h = D.set.hidden, k = h.indexOf(c);
  if (k >= 0) h.splice(k, 1); else h.push(c);
  if (cell && cell.c === c) cell = null;
  analyze(); render(); setting('Hidden categories', h.join('|'), 'Saved. ' + cName(c) + (k >= 0 ? ' is counted again' : ' is hidden, not counted'));
}

// ---------- Spending each month ----------
function trendBody(m) {
  const ms = D.months.slice(-12), v = ms.map(k => ({k: k, f: Math.max(monthTotal(k, 'Fixed'), 0), v: Math.max(monthTotal(k, 'Variable'), 0)})), mx = Math.max.apply(null, v.map(x => x.f + x.v).concat([1]));
  return '<div class="key"><span><i style="background:#8dbbf8"></i>Fixed</span><span><i style="background:#8fd9c8"></i>Variable</span></div><div class="cols">' + v.map(x => '<button class="' + (x.k === m ? 'now' : '') + '" title="Open ' + mLong(x.k) + '" onclick="pickMonth(\'' + x.k + '\')"><span>' + money0(x.f + x.v) + '</span><div class="st" style="height:' + ((x.f + x.v) / mx * 100).toFixed(1) + '%"><i style="background:#8fd9c8;height:' + (x.f + x.v ? x.v / (x.f + x.v) * 100 : 0) + '%"></i><i style="background:#8dbbf8;height:' + (x.f + x.v ? x.f / (x.f + x.v) * 100 : 0) + '%"></i></div><span>' + mShort(x.k) + '</span></button>').join('') + '</div>';
}

// ---------- Statement dates ----------
function stmBody() {
  const lastBal = a => D.tx.filter(t => t.acc === a && t.bal !== null).sort(byOld).pop();
  const l = sorted('stm', stFilter === 'Active' ? D.activeAcc : stFilter === 'Inactive' ? D.inactiveAcc : D.activeAcc.concat(D.inactiveAcc), {name: accName, date: a => D.cover[a].to, amt: a => (lastBal(a) || {bal: -1e12}).bal}, '');
  return '<div class="seg" style="margin-bottom:8px">' + ['Active', 'Inactive', 'All'].map(x => '<button class="' + (stFilter === x ? 'on' : '') + '" onclick="stFilter=\'' + x + '\';redraw()">' + x + '</button>').join('') + '</div>' +
    '<div class="scroll"><table><tr><th>' + sortBtn('stm', 'name', 'Account') + '</th><th>' + sortBtn('stm', 'date', 'Entries up to') + '</th><th class="n">' + sortBtn('stm', 'amt', 'Balance') + '</th><th class="n"></th></tr>' + l.map(a => {
      const i = D.accounts.indexOf(a), off = isInactive(a), c = D.cover[a], age = c.to ? daysBetween(c.to, D.today) : 999, b = lastBal(a);
      let h = '<tr' + (off ? ' style="opacity:.75"' : '') + '><td><button class="cn" onclick="accOpen=accOpen===D.accounts[' + i + ']?\'\':D.accounts[' + i + '];redraw()">' + esc(accName(a)) + '</button>' + (off ? ' <span class="chip c-purple">Inactive</span>' : '') + '</td><td>' + dLabel(c.to) + '</td><td class="n">' + (b ? money(b.bal) : '<span class="muted">-</span>') + '</td><td class="n">' +
        (off ? '' : age > 31 ? '<span class="chip c-amber">Add new statement</span>' : '<span class="chip c-green">Up to date</span>') + '</td></tr>';
      if (accOpen === a) { const tx = D.tx.filter(t => t.acc === a);
        h += '<tr class="bd"><td colspan="4">' + bdx(esc(accName(a)), 'accOpen=\'\';redraw()', '<div class="kv"><span>Entries</span><b>' + tx.length.toLocaleString('en-CA') + ', from ' + dLabel(c.from) + '</b><span>Money in</span><b class="green">' + money(sum(tx.filter(t => t.dir === 'in'), t => t.amt)) + '</b><span>Money out</span><b>' + money(sum(tx.filter(t => t.dir === 'out'), t => t.amt)) + '</b>' +
          (off ? '' : '<span>Needed every month</span><b><button class="tg' + (required(a) ? ' on' : '') + '" role="switch" aria-checked="' + required(a) + '" aria-label="Needed every month" onclick="toggleReq(' + i + ')"></button></b>') + '</div><button class="btn sm" onclick="searchFor({acc:D.accounts[' + i + ']})">See its entries</button>') + '</td></tr>'; }
      return h; }).join('') + '</table></div>';
}
function toggleReq(i) { const a = D.accounts[i], v = !required(a); D.info[a] = D.info[a] || {}; D.info[a].required = v; analyze(); render(); save('setRequired', [a, v]); }

// =====================================================================
//  Page 2: Fixed and Variable expenses
// =====================================================================
const CHIP = {Usual: 'c-grey', Paid: 'c-green', Coming: 'c-blue', 'Not added yet': 'c-grey', 'Not paid': 'c-amber'};
// A month that is over: only what was really paid. This month: also what is usually still spent, so the total is the same as Expected
function payRows(m) {
  const now = m >= curM(), l = payments(m).filter(r => (now || r.st === 'Paid') && (F.cat ? r.cat === F.cat : isOn(r.cat)) && (!F.type || F.cat === ONE || catType(r.cat) === F.type) && (!F.acc || r.acc === F.acc));
  if (now && !F.acc && F.cat !== ONE) {
    const E = expected(m).cats;
    D.catList.filter(c => E[c] && (F.cat ? c === F.cat : isOn(c)) && (!F.type || catType(c) === F.type)).forEach(c => {
      const rest = E[c].total - sum(l.filter(r => r.cat === c), r => r.amt);
      if (rest > 0.5) l.push({name: cName(c), date: '', acc: '', cat: c, amt: rest, st: 'Usual', usual: true});
    });
  }
  return l;
}
// Why the total is more than Expected, if it is
function overLine(m, rows) {
  if (m < curM() || F.acc || F.cat === ONE) return '';
  const E = expected(m).cats, l = D.catList.filter(c => F.cat ? c === F.cat : isOn(c) && (!F.type || catType(c) === F.type)).map(c => [c, sum(rows.filter(r => r.cat === c), r => r.amt) - (E[c] ? E[c].total : 0)]).filter(x => x[1] > 0.5);
  return l.length ? '<div class="muted r" style="padding:4px 14px 0">More than Expected: ' + l.map(x => esc(cName(x[0])) + ' ' + money(x[1])).join(' · ') + '</div>' : '';
}
function setF(k, v) { F[k] = v; payOpen = -1; allRows = {}; render(); }
let PAY = [];
function pagePay() {
  const m = mSel(), rows = PAY = payRows(m), cnt = l => l.filter(r => r.amt > 0 && !r.usual).length;
  const seg = (k, l) => '<div class="seg">' + l.map(x => '<button class="' + (F[k] === x[0] ? 'on' : '') + '" onclick="setF(\'' + k + '\',\'' + x[0] + '\')">' + x[1] + '</button>').join('') + '</div>';
  let h = '<div class="flt">' + seg('type', [['', 'All'], ['Fixed', 'Fixed'], ['Variable', 'Variable']]) +
    '<select class="sel" aria-label="Category" onchange="setF(\'cat\',this.value)"><option value="">All categories</option>' + D.catList.concat([ONE]).map(c => '<option value="' + esc(c) + '"' + (F.cat === c ? ' selected' : '') + '>' + esc(cName(c)) + '</option>').join('') + '</select>' +
    '<select class="sel" aria-label="Card or account" onchange="setF(\'acc\',this.value)"><option value="">All cards and accounts</option>' + D.activeAcc.map(a => '<option value="' + esc(a) + '"' + (F.acc === a ? ' selected' : '') + '>' + esc(accName(a)) + '</option>').join('') + '</select>' +
    seg('view', [['date', 'By date'], ['month', 'By month']]) + '</div>';

  // Summary: one line per card, then the total
  const g = {}; rows.forEach(r => { const x = g[r.acc] = g[r.acc] || {a: r.acc, n: 0, v: 0}; if (r.amt > 0 && !r.usual) x.n++; x.v += r.amt; });
  const cards = sorted('cards', Object.keys(g).map(k => g[k]), {name: x => accName(x.a), n: x => x.n, amt: x => x.v}, 'amt'), tot = sum(rows, r => r.amt), paid = sum(rows.filter(r => r.st === 'Paid'), r => r.amt);
  const pay = n => n + (n === 1 ? ' payment' : ' payments');
  const summary = '<section class="win open"><div class="wb" style="padding-top:14px">' + (cards.length > 1 ? '<div class="cardln hd"><span>' + sortBtn('cards', 'name', 'Card') + '</span><span>' + sortBtn('cards', 'n', 'Payments') + '</span><span class="m">' + sortBtn('cards', 'amt', 'Amount') + '</span></div>' : '') + cards.map(x => !x.a ? '<div class="cardln"><span>🛒 Usual, still to come</span><span></span><span class="m">' + money(x.v) + '</span></div>' : '<button class="cardln" title="Show only this card" onclick="setF(\'acc\',' + (F.acc ? '\'\'' : 'D.accounts[' + D.accounts.indexOf(x.a) + ']') + ')"><span>💳 ' + esc(accName(x.a)) + '</span><span class="muted">' + pay(x.n) + '</span><span class="m">' + money(x.v) + '</span></button>').join('') +
    '<div class="cardln g"><span>Total · ' + mName(m) + '</span><span>' + pay(cnt(rows)) + '</span><span class="m">' + money(tot) + '</span></div>' +
    (tot - paid > 0.5 ? '<div class="muted r" style="padding:8px 14px 0">Paid ' + money(paid) + ' · Left ' + money(tot - paid) + '</div>' : '') + overLine(m, rows) + '</div></section>';

  if (!SORT.pay) SORT.pay = {k: '', up: false};
  const list = sorted('pay', rows, {date: r => r.date || '9999', name: r => r.name, acc: r => r.acc ? accName(r.acc) : '', st: r => r.st, amt: r => r.amt}, '');
  if (!rows.length && F.view === 'date') h += '<section class="win"><div class="wb"><div class="empty">Nothing in ' + mLong(m) + ' for this choice.</div></div></section>';
  else if (F.view === 'date') h += '<section class="win open"><div class="wb" style="padding-top:8px">' + (rows.length > 1 ? lnHead('pay', 1) : '') + capped('pay', list, payLine, 25) + '<div class="lw"><div class="ln st t"><span></span><span>Total · ' + pay(cnt(rows)) + '</span><span></span><span></span><span class="m">' + money(tot) + '</span></div><span class="eye"></span></div></div></section>' + summary;
  else h += byMonth(m) + summary;

  const gone = D.series.filter(s => s.status !== 'Active' && s.amt > 0 && (F.cat ? s.cat === F.cat : isOn(s.cat)) && (!F.acc || s.acc === F.acc));
  if (gone.length) h += win('gone', '⏸️', '#eef2f7', 'Stopped bills', gone.length, () => { const l = sorted('gone', gone, {date: s => s.last, name: s => s.payee, acc: s => accName(s.acc), amt: s => s.amt}, 'date'); return (l.length > 1 ? lnHead('gone', 2) : '') + l.map(s => '<div class="lw"><div class="ln st"><span class="d">' + dShort(s.last) + '</span><span class="nm">' + esc(s.payee) + '</span><span class="a">' + esc(accName(s.acc)) + '</span><span class="sx"><button class="btn sm" onclick="setBill(' + s.n + ',\'Active\')">Start again</button></span><span class="m">' + money(s.amt) + '</span></div><span class="eye"></span></div>').join(''); });
  return h;
}
function payLine(r) {
  if (r.usual) return '<div class="lw"><div class="ln st"><span class="d"></span><span class="nm">' + cIcon(r.cat) + ' ' + esc(r.name) + '</span><span class="a"></span><span class="sx"><span class="chip c-grey">Usual</span></span><span class="m">' + money(r.amt) + '</span></div><span class="eye"></span></div>';
  const i = PAY.indexOf(r), o = payOpen === i;
  const open = 'payOpen=payOpen===' + i + '?-1:' + i + ';redraw()';
  return lw(r.t, '<button class="ln st" onclick="' + (r.t ? 'payTap(event,' + i + ',' + r.t.i + ')' : open) + '"><span class="d">' + dShort(r.date) + '</span><span class="nm">' + cIcon(r.cat) + ' ' + nameHtml(r.name, r.org) + (r.t ? chips(r.t) : '') + '</span><span class="a">' + esc(accName(r.acc)) + '</span><span class="sx"><span class="chip ' + CHIP[r.st] + '">' + r.st + '</span></span><span class="m' + (r.amt < 0 ? ' green' : '') + '">' + money(r.amt) + '</span></button>') + (o ? payDetail(r) : '');
}
function payTap(e, i, ti) { const go = () => { payOpen = payOpen === i ? -1 : i; redraw(); }; if (e.target.closest('.nm')) tap('p' + i, go, () => showTx(ti, true)); else go(); }
function payDetail(r) {
  const s = r.s, p = r.p || D.added.find(x => x.series && x.series === s && x.status !== 'Removed'), prev = s ? s.list.slice(-4).reverse() : [];
  let h = '';
  if (s) h += '<div class="muted small" style="margin-bottom:4px">' + s.freq + (s.status === 'Active' ? ' · next around ' + dLabel(s.next) : ' · ' + (s.status === 'Cancelled' ? 'Stopped' : s.status)) + '</div>' + prev.map(txLine).join('');
  else if (p) h += '<div class="muted small">' + esc(p.freq) + ' · added by you</div>';
  else h += r.t && r.t.one ? '<div class="muted small">One-time</div>' : '';
  h += '<div class="acts">' + (r.t ? '<button class="btn sm" onclick="showTx(' + r.t.i + ')">Details</button>' : '') + '<button class="btn sm" onclick="searchFor({q:PAY[' + PAY.indexOf(r) + '].name})">See all of them</button>' +
    (p ? '<button class="btn sm" onclick="addForm(\'' + esc(p.id) + '\')">Change</button><button class="btn sm red" onclick="removeAdded(\'' + esc(p.id) + '\')">Remove</button>' : '') +
    (s && s.status === 'Active' ? '<button class="btn sm" onclick="setBill(' + s.n + ',\'Paused\')">Pause</button><button class="btn sm red" onclick="setBill(' + s.n + ',\'Cancelled\')">I stopped this bill</button>' : '') + '</div>';
  return bdx(cIcon(r.cat) + ' ' + esc(cName(r.cat)), 'payOpen=-1;redraw()', h);
}
const nth = n => n + (n % 100 > 10 && n % 100 < 14 ? 'th' : ['th', 'st', 'nd', 'rd'][n % 10] || 'th');
// On which day of the month a payment usually goes out: [what to show, sort number]
function payDay(x) {
  const l = x.d.slice().sort(), per = {}; l.forEach(d => { const k = d.slice(0, 7); per[k] = (per[k] || 0) + 1; });
  const n = Object.keys(per).length;
  if (!l.length) return ['', 99];
  if (x.s && x.s.f.d < 20) return [x.s.freq, 40];
  if (x.s && x.s.f.d > 60) return [dShort(l[l.length - 1]), +l[l.length - 1].slice(8)];
  if (l.length > n && !x.s) return [l.length > n * 2 ? 'Many days' : l.slice(-2).map(dShort).join(', '), 50];
  if (n === 1 && !x.s) return [dShort(l[0]), +l[0].slice(8)];
  const day = Math.round(median(l.slice(-3).map(d => +d.slice(8))));
  return ['Around ' + nth(day), day];
}
function byMonth(m) {
  const ms = [monthAdd(m, -3), monthAdd(m, -2), monthAdd(m, -1), m], g = {};
  ms.forEach(k => payRows(k).forEach(r => { const id = (r.usual ? 'u' + r.cat : r.s ? 's' + r.s.n : r.p ? 'p' + r.p.id : payeeKey(r.name)) + '|' + r.acc, x = g[id] = g[id] || {name: r.name, acc: r.acc, cat: r.cat, v: {}, d: [], s: r.s, usual: r.usual}; x.v[k] = (x.v[k] || 0) + r.amt; if (r.date && r.amt > 0) x.d.push(r.date); x.name = r.name; }));
  Object.keys(g).forEach(k => { g[k].day = payDay(g[k]); });
  const col = i => x => x.v[ms[i]] || 0, l = sorted('bym', Object.keys(g).map(k => g[k]).sort((a, b) => sum(ms, k => b.v[k] || 0) - sum(ms, k => a.v[k] || 0)), {name: x => x.name, acc: x => x.acc ? accName(x.acc) : '', day: x => x.day[1], m0: col(0), m1: col(1), m2: col(2), m3: col(3)}, '');
  return '<section class="win open"><div class="wb scroll" style="padding-top:8px"><table><tr><th>' + sortBtn('bym', 'name', 'Name') + '</th><th>' + sortBtn('bym', 'acc', 'Card') + '</th><th>' + sortBtn('bym', 'day', 'Date') + '</th>' + ms.map((k, i) => '<th class="n">' + sortBtn('bym', 'm' + i, mShort(k)) + '</th>').join('') + '</tr>' +
    capped('bym', l, x => '<tr><td>' + cIcon(x.cat) + ' ' + esc(x.name) + (x.usual ? ' <span class="chip c-grey">Usual</span>' : '') + '</td><td class="muted small">' + (x.acc ? esc(accName(x.acc)) : '') + '</td><td class="day">' + x.day[0] + '</td>' + ms.map(k => '<td class="n">' + (x.v[k] ? money0(x.v[k]) : '<span class="muted">-</span>') + '</td>').join('') + '</tr>', 25).replace(/<button class="more".*?<\/button>/, b => '<tr><td colspan="7">' + b + '</td></tr>') +
    '<tr class="tot"><td>Total</td><td></td><td></td>' + ms.map(k => '<td class="n">' + money0(sum(l, x => x.v[k] || 0)) + '</td>').join('') + '</tr></table></div></section>';
}
function setBill(n, st) {
  const s = D.series[n], r = {series: s.id, payee: s.payee, status: st, cancel: st === 'Cancelled' ? D.today : '', note: 'Set on the dashboard'};
  D.recurring.push({on: D.today, series: s.id, payee: s.payee, status: st, cancel: r.cancel});
  if (st === 'Cancelled') D.added.filter(p => p.series === s).forEach(p => { p.status = 'Removed'; p.end = D.today; const y = Object.assign({}, p); delete y.series; save('saveExpense', [y], null); });
  payOpen = -1; analyze(); render(); save('setRecurringStatus', [r], 'Saved. ' + s.payee + (st === 'Active' ? ' started again' : st === 'Paused' ? ' paused' : ' stopped'));
}

// ---------- + Add expense ----------
function addForm(id) {
  const p = D.added.find(x => x.id === id) || {id: '', name: '', cat: 'Subscription', amt: '', freq: 'Monthly', start: D.today, acc: D.activeAcc[0]};
  const opt = (l, v, f) => l.map(x => '<option value="' + esc(x) + '"' + (x === v ? ' selected' : '') + '>' + esc(f ? f(x) : x) + '</option>').join('');
  $('pbox').innerHTML = '<div class="ph"><h2>' + (id ? 'Change ' + esc(p.name) : 'Add expense') + '</h2><button class="cl" aria-label="Close" onclick="closePop()">×</button></div><div class="frm">' +
    '<label class="w">Name<input class="inp" id="xn" value="' + esc(p.name) + '" placeholder="Car payment"></label>' +
    '<label>Amount<input class="inp" id="xa" inputmode="decimal" value="' + esc(p.amt) + '" placeholder="$"></label><label>How often<select class="sel" id="xf">' + opt(FREQ.map(f => f.n), p.freq) + '</select></label>' +
    '<label>Category<select class="sel" id="xc" onchange="$(\'xnw\').style.display=this.value===\'__new\'?\'\':\'none\'">' + opt(D.catList, p.cat, cName) + '<option value="__new">+ New category</option></select></label><label>First date<input class="inp" type="date" id="xd" value="' + esc(p.start) + '"></label>' +
    '<label class="w" id="xnw" style="display:none">New category name<input class="inp" id="xnc"></label>' +
    '<label class="w">Card or account<select class="sel" id="xac">' + opt(D.activeAcc, p.acc, accName) + '</select></label></div><div class="red small" id="xe" style="margin-top:10px"></div>' +
    '<div class="acts"><button class="btn pri" onclick="saveAdd(\'' + esc(p.id) + '\')">Save</button><button class="btn" onclick="closePop()">Cancel</button></div>';
  $('pop').style.display = 'flex'; $('xn').focus();
}
function saveAdd(id) {
  const c = $('xc').value === '__new' ? $('xnc').value.replace(/[|@]/g, ' ').trim() : $('xc').value, a = amtOf($('xa').value), n = $('xn').value.trim();
  if (!n || !a || a <= 0 || !c || !$('xd').value) { $('xe').textContent = !n ? 'Write a name.' : !a || a <= 0 ? 'Write the amount.' : !c ? 'Write the category name.' : 'Pick a date.'; return; }
  const x = {id: id || 'x' + Date.now(), name: n, cat: c, amt: a, freq: $('xf').value, start: $('xd').value, acc: $('xac').value, status: 'Active', end: ''}, i = D.added.findIndex(p => p.id === x.id);
  if (i >= 0) D.added[i] = x; else D.added.push(x);
  closePop(); payOpen = -1; analyze();
  if (x.series && x.series.status === 'Paused') setBill(x.series.n, 'Active');
  render();
  const y = Object.assign({}, x); delete y.series; save('saveExpense', [y], x.series ? 'Saved. It was already in your monthly bills, so it is counted once' : 'Saved');
}
function removeAdded(id) {
  const x = D.added.find(p => p.id === id); x.status = 'Removed'; x.end = D.today;
  payOpen = -1; analyze(); render(); const y = Object.assign({}, x); delete y.series; save('saveExpense', [y], 'Saved. ' + x.name + ' removed');
}

// =====================================================================
//  Page 3: Search
// =====================================================================
let dirF = '', older = false;
function pageSearch() {
  return '<input class="inp s1" id="q" type="search" placeholder="Name or amount" aria-label="Search" oninput="older=false;allRows={};runSearch()"><div class="flt"><div class="seg" id="sdir"></div>' +
    '<select class="sel" id="fp" aria-label="Dates" onchange="$(\'sdt\').style.display=this.value===\'dates\'?\'\':\'none\';older=false;runSearch()"><option value="1">This month</option><option value="last">Last month</option><option value="3" selected>Last 3 months</option><option value="12">Last 12 months</option><option value="year">This year</option><option value="all">All dates</option><option value="dates">Pick dates</option></select>' +
    '<span id="sdt" style="display:none"><input class="inp" type="date" id="df" aria-label="From" value="' + D.today.slice(0, 8) + '01" onchange="runSearch()"> to <input class="inp" type="date" id="dt" aria-label="To" value="' + D.today + '" onchange="runSearch()"></span>' +
    '<select class="sel" id="fa" aria-label="Card or account" onchange="runSearch()"><option value="">All cards and accounts</option>' + D.activeAcc.map(a => '<option value="' + esc(a) + '">' + esc(accName(a)) + '</option>').join('') + '<optgroup label="Inactive">' + D.inactiveAcc.map(a => '<option value="' + esc(a) + '">' + esc(accName(a)) + '</option>').join('') + '</optgroup></select></div><section class="win open"><div class="wb" id="res" style="padding-top:14px"></div></section>';
}
function sRange() {
  const p = $('fp').value, c = curM();
  if (p === 'all') return ['0000', '9999', 'all dates'];
  if (p === 'dates') { const a = $('df').value || '0000', b = $('dt').value || '9999', x = a <= b ? [a, b] : [b, a]; return [x[0], x[1], (x[0].length > 4 ? dLabel(x[0]) : 'start') + ' to ' + (x[1].length > 4 ? dLabel(x[1]) : 'today')]; }
  if (p === 'last') { const l = prevMonth(c); return [l + '-01', l + '-31', mLong(l)]; }
  if (p === 'year') return [c.slice(0, 4) + '-01-01', c + '-31', c.slice(0, 4)];
  const f = monthAdd(c, 1 - +p); return [f + '-01', c + '-31', p === '1' ? mLong(c) : mName(f) + (f.slice(0, 4) !== c.slice(0, 4) ? ' ' + f.slice(0, 4) : '') + ' to ' + mLong(c)];
}
function runSearch() {
  if (!$('q')) return;
  $('sdir').innerHTML = [['', 'All'], ['out', 'Money out'], ['in', 'Money in']].map(x => '<button class="' + (dirF === x[0] ? 'on' : '') + '" onclick="dirF=\'' + x[0] + '\';older=false;runSearch()">' + x[1] + '</button>').join('');
  const raw = $('q').value.trim(), q = norm(raw), fa = $('fa').value, rg = sRange();
  const clean = !q && !fa && !dirF && $('fp').value === '3';                    // nothing asked yet: a clean page
  $('res').parentNode.style.display = clean ? 'none' : '';
  if (clean) { $('res').innerHTML = ''; return; }
  const n = /^\$?\s*[\d,]+(\.\d*)?$/.test(raw) ? raw.replace(/[$,\s]/g, '') : null;
  const isAmt = t => n !== null && (n.indexOf('.') >= 0 ? t.amt.toFixed(2).indexOf(n) === 0 : String(Math.floor(t.amt + 0.001)) === n);
  const hit = D.tx.filter(t => (fa ? t.acc === fa : !isInactive(t.acc)) && (!dirF || t.dir === dirF) &&
    (!q || isAmt(t) || norm(t.desc).indexOf(q) >= 0 || norm(t.name).indexOf(q) >= 0 || norm(D.notes[t.key]).indexOf(q) >= 0 || norm(t.org).indexOf(q) >= 0 || (n === null && (norm(t.ecat).indexOf(q) >= 0 || norm(cName(t.ecat)).indexOf(q) >= 0 || norm(cName(t.ocat)).indexOf(q) >= 0)))).sort(byNew);
  const l = hit.filter(t => t.date >= rg[0] && t.date <= rg[1]), old = hit.filter(t => t.date < rg[0]);
  const real = l.filter(t => t.ecat !== 'Transfer'), outV = sum(real.filter(t => t.dir === 'out'), t => t.amt), inV = sum(real.filter(t => t.dir === 'in'), t => t.amt), own = sum(l.filter(t => t.ecat === 'Transfer'), t => t.amt);
  const line = t => lw(t, txRow(t, dShort(t.date) + (t.date.slice(0, 4) !== D.today.slice(0, 4) ? '<br>' + t.date.slice(0, 4) : ''), (t.dir === 'in' ? '+' : '') + money(t.amt),
    t.ecat === 'Transfer' ? ' <span class="chip c-grey">my accounts</span>' : t.dir === 'in' && t.exp ? ' <span class="chip c-green">refund</span>' : '', t.dir === 'in' ? ' green' : ''));
  let h = '<div class="res">' + (raw ? '<b>' + esc(raw) + '</b> · ' : '') + (l.length === 1 ? '1 time' : l.length.toLocaleString('en-CA') + ' times') + ' · ' + (outV || (!inV && !own) ? '<b>' + money(outV) + '</b> out' : '') + (outV && inV ? ' · ' : '') + (inV ? '<b class="green">' + money(inV) + '</b> in' : '') + (own ? (outV || inV ? ' · ' : '') + money(own) + ' between my accounts' : '') + ' <span class="muted">· ' + rg[2] + '</span></div>';
  const sk = {date: t => t.date, name: t => t.name, acc: t => accName(t.acc), amt: t => t.amt}, sl = x => sorted('res', x, sk, 'date');
  h += l.length ? (l.length > 1 ? lnHead('res') : '') + capped('s', sl(l), line, 40) : '<div class="empty">Nothing for these dates.' + (old.length ? ' There is some from before, below.' : '') + '</div>';
  if (q && old.length) h += '<button class="more" onclick="older=!older;runSearch()">' + (older ? '▲' : '▼') + ' Before that: ' + old.length + (old.length === 1 ? ' time' : ' times') + ', ' + dirSum(old) + '</button>' + (older ? capped('so', sl(old), line, 40) : '');
  $('res').innerHTML = h;
}
const dirSum = l => { const o = sum(l.filter(t => t.dir === 'out'), t => t.amt), i = sum(l.filter(t => t.dir === 'in'), t => t.amt); return (o ? money(o) + ' out' : '') + (o && i ? ', ' : '') + (i ? money(i) + ' in' : ''); };
function searchFor(o) { closePop(); $('q').value = o.q || ''; $('fa').value = o.acc || ''; $('fp').value = o.acc && isInactive(o.acc) ? 'all' : '12'; $('sdt').style.display = 'none'; dirF = ''; older = false; allRows = {}; showPage('p2'); runSearch(); }

// "Open in search": this one entry, by its date and card
function searchEntry(i) {
  const t = D.tx[i]; searchFor({q: t.name, acc: t.acc});
  $('fp').value = 'dates'; $('df').value = $('dt').value = t.date; $('sdt').style.display = ''; runSearch();
}

// =====================================================================
//  One entry: details, category, one-time
// =====================================================================
let popTx = -1;
function closePop() { if (popTx >= 0) { saveNote(popTx); popTx = -1; } $('pop').style.display = 'none'; }
function showTx(i, rename) {
  const t = D.tx[i]; if (!t) return;
  if (popTx >= 0) saveNote(popTx);
  popTx = i;
  const cats = D.catList.concat(['Transfer']).concat(t.dir === 'in' ? ['Income'] : []), many = sameName(t).length;
  const every = NO_RECUR.indexOf(t.ocat) >= 0 || t.dir === 'in' ? 'Counted' : 'Every month', org = t.org || (t.name !== t.desc ? t.desc : '');
  $('pbox').innerHTML = '<div class="ph">' + (rename ? '<div style="flex:1"><input class="inp" id="nm" aria-label="Name" value="' + esc(t.name) + '" onkeydown="if(event.key===\'Enter\')this.blur();if(event.key===\'Escape\'){event.stopPropagation();this.value=D.tx[' + i + '].name;this.blur()}" onblur="saveName(' + i + ',this.value)">' + (many > 1 ? '<div class="muted small">For all ' + many + ' payments of ' + money(t.amt) + ', and new ones</div>' : '') + '</div>' :
      '<h2 class="rn" title="Double-click to change the name" onclick="tap(\'n' + i + '\',()=>{},()=>showTx(' + i + ',true))">' + esc(t.name) + chips(Object.assign({}, t, {key: ''})) + '</h2>') + '<button class="cl" aria-label="Close" onclick="closePop()">×</button></div>' +
    '<div style="font-size:28px;font-weight:700" class="' + (t.dir === 'in' ? 'green' : '') + '">' + (t.dir === 'in' ? '+' : '') + money(t.amt) + '</div><div class="kv">' +
    '<span>Date</span><b>' + dLabel(t.date) + '</b><span>Card</span><b>' + esc(accName(t.acc)) + '</b>' + (org ? '<span>' + (t.org ? 'On statement' : 'Name in the sheet') + '</span><b style="overflow-wrap:anywhere">' + esc(org) + '</b>' : '') +
    (t.note ? '<span>In the sheet</span><b>' + esc(t.note) + '</b>' : '') +
    '<span>Category</span><select class="sel" onchange="askCat(' + i + ',this.value)">' + cats.map(c => '<option value="' + esc(c) + '"' + (c === t.ocat ? ' selected' : '') + '>' + esc(cName(c)) + '</option>').join('') + '<option value="__new">+ New category</option></select>' +
    (t.exp ? '<span>How often</span><div class="seg" style="justify-self:start"><button class="' + (t.one ? 'on' : '') + '" onclick="setWhen(' + i + ',ONE)">One-time</button><button class="' + (t.one ? '' : 'on') + '" onclick="setWhen(' + i + ',\'Every month\'' + (every === 'Counted' ? ',1' : '') + ')">' + every + '</button></div>' : '') + '</div><div id="ask"></div>' +
    '<label class="muted small" for="note">Note</label><textarea class="inp" id="note" rows="2" maxlength="2000" placeholder="Write anything to remember" onchange="saveNote(' + i + ')">' + esc(D.notes[t.key] || '') + '</textarea>' +
    '<div class="acts"><button class="btn sm" onclick="searchEntry(' + i + ')">Open in search</button></div>';
  $('pop').style.display = 'flex';
  if (rename) { $('nm').focus(); $('nm').select(); }
}
const sameName = t => (D.byPk[t.pk] || []).filter(x => x.acc === t.acc && Math.abs(x.amt - t.amt) < 0.005);
function saveName(i, v) {
  const t = D.tx[i], n = v.trim() || t.desc;
  if (n === t.name) { if (popTx === i && $('nm')) showTx(i); return; }
  const c = {field: 'Name', scope: 'Same name + amount', match: t.pk, acct: t.acc, date: t.date, desc: t.desc, amt: t.amt, value: n, was: t.name, upTo: '', key: t.key};
  D.changes.push(Object.assign({on: D.today}, c)); analyze(); render(); save('saveChange', [c]);
  if (popTx === i) setTimeout(() => { if (popTx === i && $('nm')) showTx(i); }, 200);       // wait, so the click that left the box still lands
}
function saveNote(i) {
  const t = D.tx[i], e = $('note'); if (!t || !e) return;
  const v = e.value.trim(); if (v === (D.notes[t.key] || '')) return;
  if (v) D.notes[t.key] = v; else delete D.notes[t.key];
  render(); save('saveNote', [{key: t.key, note: v, date: t.date, acc: t.acc, desc: t.desc, amt: t.dir === 'in' ? t.amt : -t.amt}], 'Note saved');
}
let newCat = '';
function askCat(i, v) {
  if (v === '__new') { v = (prompt('Name of the new category') || '').replace(/[|@]/g, ' ').trim(); if (!v || v === ONE) { showTx(i); return; } }
  newCat = v; const t = D.tx[i], all = D.byPk[t.pk] || [], n = all.length, k = all.filter(x => Math.abs(x.amt - t.amt) < 0.005).length;
  const b = (s, l, pri) => '<button class="btn sm' + (pri ? ' pri' : '') + '" onclick="saveCat(' + i + ',\'' + s + '\')">' + l + '</button>';
  $('ask').innerHTML = '<div class="bdx"><div class="bdh">Change to ' + esc(cName(newCat)) + '</div><div class="acts" style="margin-top:4px">' + b('Existing + future', n > 1 ? 'All ' + n + ' and new ones' : 'This and new ones', 1) +
    (k < n ? b('Same name + amount', 'Only the ' + money(t.amt) + ' ones') : '') + b('This transaction', 'Only this one') + '</div></div>';
}
function saveCat(i, scope) {
  const t = D.tx[i];
  const c = {field: 'Category', scope: scope, match: t.pk, acct: '', date: t.date, desc: t.desc, amt: t.amt, value: newCat, was: t.ocat, upTo: '', key: t.key};
  closePop(); D.changes.push(Object.assign({on: D.today}, c)); payOpen = -1; analyze(); render(); save('saveChange', [c]);
}
// One-time (hidden, this payment only) or Every month (this name + amount, new ones too). only1 = count just this payment again
function setWhen(i, v, only1) {
  const t = D.tx[i], one = v === ONE; if (one === !!t.one && (one || only1 || t.everyM || t.series)) return;
  const c = {field: ONE, scope: one || only1 ? 'This transaction' : 'Same name + amount', match: t.pk, acct: t.acc, date: t.date, desc: t.desc, amt: t.amt, value: only1 ? 'Routine' : v, was: t.one ? ONE : 'Routine', upTo: '', key: t.key};
  D.changes.push(Object.assign({on: D.today}, c)); analyze(); render();
  if (popTx === i) showTx(i);
  save('saveChange', [c], one ? 'Saved. Moved to One-time, not counted' : 'Saved. Counted');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') { closePop(); if (dropOn) { dropOn = false; $('drop').style.display = 'none'; } } });
document.addEventListener('click', e => { if (dropOn && !e.target.closest('#dropw')) { dropOn = false; $('drop').style.display = 'none'; } });
document.addEventListener('visibilitychange', comeBack); window.addEventListener('focus', comeBack); window.addEventListener('pageshow', e => { if (e.persisted) comeBack(); });
window.addEventListener('beforeunload', e => { if (waiting) e.preventDefault(); });
if (location.hash === '#search') showPage('p2', true);
if (location.hash === '#payments') showPage('p3', true);
load();
