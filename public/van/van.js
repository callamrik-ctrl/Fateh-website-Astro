// Van stock app. Talks to /van/api.php; the Google Sheet is the store.
(function () {
  'use strict';
  const S = { items: [], setups: [], view: 'list', q: '', showOff: false, cat: 'All', order: [], setup: null, openEdit: null, adminTab: 'products', editSetup: null, photoV: Date.now(), billMap: {}, openCats: new Set(), openSizes: new Set(), dom: 'plumb', size: '', sel: null, arr: false, groups: [], lastList: [] };
  const app = document.getElementById('app');

  // ---------- helpers ----------
  function h(tag, attrs, ...kids) {
    const el = document.createElement(tag);
    for (const k in attrs || {}) {
      const v = attrs[k];
      if (v === null || v === undefined || v === false) continue;
      if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
      else if (k === 'class') el.className = v;
      else if (k === 'style') el.style.cssText = v;
      else if (k === 'value') el.value = v;
      else if (k === 'checked') el.checked = !!v;
      else el.setAttribute(k, v === true ? '' : v);
    }
    for (const c of kids.flat()) if (c !== null && c !== undefined && c !== false) el.append(c.nodeType ? c : String(c));
    return el;
  }
  async function api(a, body) {
    const opt = body === undefined ? {} : { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Van': '1' }, body: JSON.stringify(body) };
    let r, j;
    try { r = await fetch('/van/api.php?a=' + a, Object.assign({ credentials: 'same-origin' }, opt)); j = await r.json(); }
    catch (e) { throw new Error('No connection. Try again.'); }
    if (j.login) { S.view = 'login'; render(); throw new Error('Please log in again.'); }
    if (!j.ok) throw new Error(j.error || 'Something went wrong');
    return j;
  }
  let toastTimer;
  // Keyboard (Dec 31): what he types in, and what is found under a search box, stays above the iPhone keyboard
  (function () {
    const vv = window.visualViewport; if (!vv) return;
    const setVh = () => { document.documentElement.style.setProperty('--vvh', vv.height + 'px'); document.documentElement.style.setProperty('--vvt', vv.offsetTop + 'px'); document.documentElement.classList.toggle('kbup', window.innerHeight - vv.height > 120); };
    vv.addEventListener('resize', setVh); vv.addEventListener('scroll', setVh); setVh();
    document.addEventListener('focusin', e => {
      const el = e.target; if (!el || !el.matches || !el.matches('input:not([type=checkbox]):not([type=radio]):not([type=time]), textarea')) return;
      setTimeout(() => {
        if (document.activeElement !== el) return;
        const r = el.getBoundingClientRect(), top = vv.offsetTop, H = vv.height;
        if (el.matches('[type=search], .search')) { if (r.top < top + 4 || r.top > top + H * 0.3) el.scrollIntoView({ block: 'start', behavior: 'smooth' }); }
        else if (r.bottom > top + H - 16 || r.top < top + 4) el.scrollIntoView({ block: 'center', behavior: 'smooth' });
      }, 380);
    });
  })();
  document.addEventListener('focusin', e => {
    const t = e.target;
    if (t && t.tagName === 'INPUT' && (t.type === 'number' || t.classList.contains('oqty'))) setTimeout(() => { try { if (document.activeElement === t) t.select(); } catch (err) {} }, 0);
  });
  function toast(msg, undo, err, btnLabel) {
    const t = document.getElementById('toast');
    t.innerHTML = '';
    t.className = err ? 'err' : '';
    t.append(h('span', null, msg));
    if (undo) t.append(h('button', { onclick: () => { t.hidden = true; undo(); } }, btnLabel || 'Undo'));
    t.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { t.hidden = true; }, undo ? 8000 : 3000);
  }
  const fmtN = n => (n === null || n === undefined || n === '') ? '–' : String(n);
  const MATERIALS = ['ABS', 'PVC', 'PEX', 'Copper', 'XFR', 'Push-fit', 'Brass'];
  const label = it => [it.size, (MATERIALS.includes(it.cat) || (S.groups || []).some(g => g.key === it.cat && g.mat)) ? it.cat : '', it.fit].filter(Boolean).join(' ');
  const byId = id => S.items.find(i => i.id === id);
  // iPhone "smart" quotes and inch marks (″ ” “ ’ ‘ ′) become plain " and ' while typing, so 4″ and 4" stay one size
  // size the way the list writes it: 1/2 -> 1/2", 1 1/2 -> 1-1/2", 2 -> 2"
  const sizeFix = v => { const t = (v || '').trim().replace(/\s+/g, ' '); let m = t.match(/^(\d+)(?:[ -](\d+\/\d+))?\s*(?:"|in|inch|inches)?$/i); if (m) return m[1] + (m[2] ? '-' + m[2] : '') + '"'; m = t.match(/^(\d+\/\d+)\s*(?:"|in|inch|inches)?$/i); return m ? m[1] + '"' : t; };
  const normQ = v => v.replace(/[″”“„‟]/g, '"').replace(/[′’‘‚‛]/g, "'");
  document.addEventListener('input', e => {
    const t = e.target;
    if (!t || !('value' in t) || (t.type !== 'text' && t.type !== 'search' && t.tagName !== 'TEXTAREA')) return;
    const v = normQ(t.value); if (v === t.value) return;
    const p = t.selectionStart; t.value = v; try { t.setSelectionRange(p, p); } catch (err) {}
  }, true);
  const stockOf = it => it.cur === null ? 0 : it.cur;
  const isLow = it => it.on && it.min !== null && stockOf(it) < it.min;
  const photoUrl = (key, s) => '/van/photo.php?k=' + encodeURIComponent(key) + '&s=' + s + '&v=' + S.photoV;
  // Picture for pick lists (Add a product, Add products, bill lines): a real <img>, so it loads like any photo
  const pickThumb = it => {
    const box = h('span', { class: 'thumb pthumb' });
    const none = () => { box.innerHTML = ''; box.append(h('span', { class: 'cam' }, '📷'), 'No photo'); };
    if (!it.photo) { none(); return box; }
    const img = h('img', { src: photoUrl(it.photo, 't'), alt: '', loading: 'lazy', decoding: 'async' });
    img.onerror = none;
    box.append(img);
    return box;
  };
  const whereOf = it => [it.cat, it.sub || it.size].filter(Boolean).join(' › ');
  const pickInfo = (it, extra) => h('div', { class: 'info' }, h('div', { class: 'pname2' }, label(it) + (it.on ? '' : ' (Off)')), h('div', { class: 'sub' }, whereOf(it) + (extra || '')));
  function matches(it, q) {
    if (!q) return true;
    const hay = (it.size + ' ' + it.cat + ' ' + it.fit + ' ' + it.notes).toLowerCase().replace(/["”]/g, '');
    return q.toLowerCase().replace(/["”]/g, '').split(/\s+/).filter(Boolean).every(w => hay.includes(w));
  }

  // ---------- data ----------
  let moved = false;
  // A page left open on the phone keeps the old code; when the site has a newer one, reload by itself
  const MY_V = ((document.querySelector('script[src*="van.js"]') || {}).src || '').replace(/.*[?&]v=/, '');
  function checkVersion(v) {
    if (!v || !MY_V || v === MY_V) return;
    if (document.querySelector('.shade, .bigphoto, .jobflow') || (document.activeElement && /INPUT|TEXTAREA/.test(document.activeElement.tagName))) { toast('A newer version of this page is ready', () => location.reload(), false, 'Refresh'); return; }
    location.reload();
  }
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') api('ver').then(j => checkVersion(j.v)).catch(() => {}); });
  async function load() {
    const j = await api('data');
    checkVersion(j.v);
    S.items = j.items; S.setups = j.setups; S.billMap = j.billMap || {}; S.check = j.check || []; S.groups = j.groups || [];
    S.orderBroken = !Array.isArray(j.order);   // the sheet could not be read just now: show it, change nothing
    S.order = j.order || [];
    S.cust = j.cust || { mat: [], used: [] };
    S.jobs = j.jobs || {}; S.ui = j.ui || {}; S.closed = j.closed || {};
    if (!moved && !S.orderBroken) { moved = true; moveOldOrder(); }
  }
  const pending = {};
  const lastEdit = {};
  function saveField(it, field, value, before) {
    const prev = it[field];
    it[field] = value;
    if ((field === 'cur' || field === 'sto') && value > 0) it.on = true;   // stock in the van or garage turns a product On
    lastEdit[it.id] = Date.now();
    clearTimeout(pending[it.id + field]);
    pending[it.id + field] = setTimeout(async () => {
      try {
        const j = await api('update', { id: it.id, fields: { [field]: value === null ? '' : value } });
        const fresh = (j.checkAdded || []).filter(c => !S.check.some(x => x.id === c.id)); if (fresh.length) { S.check.push(...fresh); toast(label(it) + ' added to Van check'); }
        markSaved(it.id);
        if (before !== undefined) toast('Saved', () => { saveField(it, field, before); render(); });
      } catch (e) { it[field] = prev; toast(e.message, null, true); render(); }
    }, 700);
  }
  function markSaved(id) {
    document.querySelectorAll('[data-q="' + id + '"]').forEach(b => {
      const t = h('span', { class: 'tick' }, '✓'); b.append(t); setTimeout(() => t.remove(), 1500);
    });
  }

  // ---------- views ----------
  function render() {
    app.innerHTML = '';
    if (S.view === 'login') return app.append(loginView());
    if (S.view === 'list') app.append(listView());
    if (S.view === 'garage' && !storageOn()) S.view = 'list';
    if (S.view === 'garage') app.append(listView(true));
    if (S.view === 'order') app.append(orderView());
    if (S.view === 'setups') app.append(setupsView());
    if (S.view === 'jobs') app.append(jobsView());
    if (S.view === 'admin') app.append(adminView());
    if (S.view === 'check') app.append(checkView());
    if (S.view !== 'login') app.append(bar());
  }
  function go(view) { S.view = view; render(); window.scrollTo(0, 0); }

  function loginView() {
    const err = h('div', { class: 'err' });
    const code = h('input', { inputmode: 'numeric', autocomplete: 'one-time-code', maxlength: '6', placeholder: '••••••', hidden: true });
    const send = h('button', { class: 'btn', onclick: async () => {
      send.disabled = true; err.textContent = '';
      try { await api('send_code', {}); code.hidden = false; logBtn.hidden = false; send.textContent = 'Send a new code'; code.focus(); }
      catch (e) { err.textContent = e.message; }
      send.disabled = false;
    } }, 'Send login code to my phone');
    let busy = false;
    const logBtn = h('button', { class: 'btn', hidden: true, onclick: async () => {
      if (busy) return;
      busy = true; logBtn.disabled = true; err.textContent = '';
      try { await api('verify', { code: code.value.trim() }); await start(); }
      catch (e) {
        // A second tap after a good code says "expired": check whether this phone is already logged in
        try { const st = await api('status'); if (st.in) { await start(); return; } } catch (x) {}
        err.textContent = e.message;
      }
      busy = false; logBtn.disabled = false;
    } }, 'Log in');
    code.addEventListener('input', () => { if (/^\d{6}$/.test(code.value.trim())) logBtn.click(); });
    return h('div', { class: 'login' }, logo(), h('h1', null, 'Van Stock'), h('p', null, 'A 6-digit code comes by text message to the business phone. This phone then stays logged in.'), send, code, logBtn, err);
  }

  function logo() {
    return h('img', { class: 'logo', src: '/assets/fateh-logo-clean.webp', alt: 'Fateh Plumbing & Electric', width: '220', height: '120' });
  }

  function gearBtn() { return h('button', { class: 'gear', 'aria-label': 'Settings (Admin)', title: 'Settings', onclick: () => { S.q = ''; S.editSetup = null; go('admin'); } }, '⚙'); }
  function top(title, extra, below) {
    return h('div', { class: 'top' }, h('h1', null, title, h('span', { class: 'hright' }, extra || '', S.view === 'admin' ? '' : gearBtn())), below || '');
  }
  // Search box with an X that clears it
  function searchBox(placeholder, onInput, style) {
    const inp = h('input', { class: 'search', type: 'search', placeholder, value: S.q, style: style || null });
    const x = h('button', { class: 'sx', 'aria-label': 'Clear search', hidden: !S.q, onclick: () => { inp.value = ''; S.q = ''; x.hidden = true; onInput(); inp.focus(); } }, '×');
    inp.addEventListener('input', () => { S.q = inp.value; x.hidden = !inp.value; onInput(); });
    return h('div', { class: 'sbox' }, inp, x);
  }
  // Phone: swipe a row right to turn the product On. Swipe left shows an "Off" button; only pressing it turns the
  // product Off (Dec 31: a swipe by mistake must not make a product vanish from the list)
  let offOpen = null;
  document.addEventListener('touchstart', e => { if (offOpen && !offOpen.contains(e.target)) offOpen.offClose(); }, { passive: true });
  function addSwipe(row, it, after) {
    let x0 = 0, y0 = 0, dx = 0, on = false, btn = null;
    const close = () => { row.style.transform = ''; row.classList.remove('offopen'); if (btn) { btn.remove(); btn = null; } if (offOpen === row) offOpen = null; };
    row.offClose = close;
    row.addEventListener('touchstart', e => { if (btn && e.target === btn) return; const t = e.touches[0]; x0 = t.clientX; y0 = t.clientY; dx = 0; on = true; row.style.transition = 'none'; }, { passive: true });
    row.addEventListener('touchmove', e => {
      if (!on) return;
      if (row.classList.contains('dragging')) { on = false; row.style.transform = ''; return; }
      const t = e.touches[0]; dx = t.clientX - x0;
      if (Math.abs(t.clientY - y0) > Math.abs(dx)) { on = false; if (!btn) row.style.transform = ''; return; }
      if (Math.abs(dx) > 12) { row.style.transform = 'translateX(' + Math.max(-90, Math.min(90, (btn ? -90 : 0) + dx)) + 'px)'; row.classList.toggle('sw-on', dx > 0 && !it.on); row.classList.toggle('sw-off', dx < 0 && it.on); }
    }, { passive: true });
    row.addEventListener('touchend', () => {
      row.style.transition = ''; row.classList.remove('sw-on', 'sw-off');
      if (!on) return; on = false;
      if (dx > 70 && !it.on) { close(); saveField(it, 'on', true, false); toast(label(it) + ' turned On'); after(); return; }
      if (dx < -70 && it.on && !btn) {
        if (offOpen && offOpen !== row) offOpen.offClose();
        row.style.transform = 'translateX(-90px)'; row.classList.add('offopen'); offOpen = row;
        btn = h('button', { type: 'button', class: 'offbtn', onclick: e => { e.stopPropagation(); e.preventDefault(); close(); saveField(it, 'on', false, true); toast(label(it) + ' turned Off'); after(); } }, 'Off');
        row.append(btn); return;
      }
      if (btn && dx > 20) { close(); return; }
      row.style.transform = btn ? 'translateX(-90px)' : '';
    });
    row.addEventListener('click', e => { if (btn && e.target !== btn) { e.stopPropagation(); e.preventDefault(); close(); } }, true);
  }
  // Phone (Dec 31): swipe a row left, a red "Remove" shows behind it (like iPhone Messages); press it to take the
  // product out. Up/down still scrolls, a tap still opens the product, a tap on an open row closes it.
  let swOpen = null;
  document.addEventListener('touchstart', e => { if (swOpen && !swOpen.contains(e.target)) swOpen.swClose(); }, { passive: true });
  function swipeRemove(row, onRemove, text, cls) {
    // onRemove may be a list of buttons [{text, cls, fn}] (customer swipe: Job close and Cancel)
    const acts = Array.isArray(onRemove) ? onRemove : [{ text: text || 'Remove', cls, fn: onRemove }];
    const W = 96 * acts.length;
    const btns = acts.map(a => { const b = h('button', { type: 'button', class: 'swbtn' + (a.cls ? ' ' + a.cls : '') }, a.text); return b; });
    const del = h('div', { class: 'swdel' + (acts.length > 1 ? ' multi' : '') + (acts.length === 1 && acts[0].cls ? ' ' + acts[0].cls : ''), style: 'width:' + W + 'px' }, ...btns);
    const wrap = h('div', { class: 'swwrap' }, del, row);
    let x0 = 0, y0 = 0, dx = 0, base = 0, on = false, moved = false;
    const setX = x => { row.style.transform = x ? 'translateX(' + x + 'px)' : ''; };
    const close = () => { row.style.transition = ''; setX(0); wrap.classList.remove('swopen'); if (swOpen === wrap) swOpen = null; };
    wrap.swClose = close;
    row.addEventListener('touchstart', e => { const t = e.touches[0]; x0 = t.clientX; y0 = t.clientY; dx = 0; on = true; moved = false; base = wrap.classList.contains('swopen') ? -W : 0; }, { passive: true });
    row.addEventListener('touchmove', e => {
      if (!on) return;
      const t = e.touches[0], ddx = t.clientX - x0, ddy = t.clientY - y0;
      if (!moved) {
        if (Math.abs(ddy) > 8 && Math.abs(ddy) >= Math.abs(ddx)) { on = false; return; }   // scrolling
        if (Math.abs(ddx) < 10) return;
        moved = true; row.style.transition = 'none'; wrap.classList.add('swing');
      }
      dx = ddx; setX(Math.min(0, Math.max(-W - 30, base + dx)));
    }, { passive: true });
    const end = () => {
      if (!on) return; on = false; row.style.transition = ''; wrap.classList.remove('swing');
      if (!moved) return;
      if (base + dx < -W / 2) { setX(-W); wrap.classList.add('swopen'); if (swOpen && swOpen !== wrap) swOpen.swClose(); swOpen = wrap; } else close();
    };
    row.addEventListener('touchend', end);
    row.addEventListener('touchcancel', () => { on = false; row.style.transition = ''; wrap.classList.remove('swing'); if (!wrap.classList.contains('swopen')) setX(0); });
    row.addEventListener('click', e => { if (moved || wrap.classList.contains('swopen')) { e.stopPropagation(); e.preventDefault(); if (!moved) close(); moved = false; } }, true);
    btns.forEach((b, i) => b.addEventListener('click', () => { close(); acts[i].fn(); }));
    return wrap;
  }
  // Fold a customer's list by tapping the name; the last open/closed stays (this phone)
  const foldKey = k => 'van-fold-' + k;
  const foldSet = k => { try { return new Set(JSON.parse(localStorage.getItem(foldKey(k)) || '[]')); } catch (e) { return new Set(); } };
  const foldFlip = (k, ck) => { const f = foldSet(k); f.has(ck) ? f.delete(ck) : f.add(ck); try { localStorage.setItem(foldKey(k), JSON.stringify([...f])); } catch (e) {} return f.has(ck); };
  // 12-hour calendar time to minutes, so 9:00 AM comes before 11:00 AM
  const tMin = t => { const m = /^(\d{1,2}):(\d{2})\s*([AP])M/i.exec(t || ''); if (!m) return t === 'All day' ? -1 : 9999; return (+m[1] % 12 + (/p/i.test(m[3]) ? 12 : 0)) * 60 + +m[2]; };
  const evMin = ev => { const x = ev && (calJobs || []).find(y => y.ev === ev); return x ? tMin(x.time) : 9999; };

  // ---------- Plumbing | Electrical, sizes, storage ----------
  const ELEC_CATS = new Set(['Electrical', 'Wire', 'Boxes', 'Devices', 'Breakers', 'Connectors', 'Lighting']);
  const gdom = cat => (S.groups.find(g => g.key === cat) || {}).dom || '';
  const isHid = cat => !!(S.groups.find(g => g.key === cat) || {}).hidden;   // eye button: category kept, shown at the bottom
  const isElec = it => ELEC_CATS.has(it.cat) || gdom(it.cat) === 'elec';
  const subOf = it => it.sub || it.size || '';           // sub-group: his own name, else the size
  const subLabel = sname => sname || 'General';
  const gIndex = k => { const i = S.groups.findIndex(g => g.key === k); return i < 0 ? 1e6 : i; };
  const effSort = it => (it.sort !== null && it.sort !== undefined) ? it.sort : 1000 + it.row;
  function saveGroups() { api('groups', { groups: S.groups }).catch(e => toast(e.message, null, true)); }
  // move a category or sub-group one place up/down among the ones shown next to it
  function moveGroup(siblings, k, dir) {
    const arr = siblings.slice(); const i = arr.indexOf(k), j = i + dir;
    if (i < 0 || j < 0 || j >= arr.length) return;
    [arr[i], arr[j]] = [arr[j], arr[i]];
    const keep = S.groups.filter(g => !arr.includes(g.key));
    S.groups = keep.concat(arr.map(x => ({ key: x, dom: gdom(x) })));
    saveGroups(); render();
  }
  // move a product one place up/down inside its group
  function moveItem(groupItems, it, dir) {
    const arr = groupItems.slice(); const i = arr.indexOf(it), j = i + dir;
    if (i < 0 || j < 0 || j >= arr.length) return;
    [arr[i], arr[j]] = [arr[j], arr[i]];
    arr.forEach((x, n) => { x.sort = n + 1; });
    api('arrange', { ids: arr.map(x => x.id) }).catch(e => toast(e.message, null, true));
    render();
  }
  const arrows = (up, down) => h('span', { class: 'arrbtns' },
    h('button', { class: 'arrb', 'aria-label': 'Move up', onclick: e => { e.stopPropagation(); up(); } }, '▲'),
    h('button', { class: 'arrb', 'aria-label': 'Move down', onclick: e => { e.stopPropagation(); down(); } }, '▼'));
  // small sheet with one text box
  function askText(title, note, value, okText, cb) {
    const inp = h('input', { type: 'text', value: value || '', maxlength: '40', style: 'width:100%;padding:10px;font-size:16px;border:1px solid #c9ced8;border-radius:8px' });
    const shade = h('div', { class: 'shade top2', onclick: e => { if (e.target === shade) shade.remove(); } }, h('div', { class: 'sheet' }, h('h2', null, title), note ? h('p', { class: 'note' }, note) : '', inp,
      h('button', { class: 'btn', onclick: () => { const v = inp.value.trim(); if (!v) return toast('Type a name', null, true); shade.remove(); cb(v); } }, okText || 'Save'),
      h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel')));
    document.body.append(shade); inp.focus(); inp.select();
  }
  async function setGroupOf(ids, cat, sub, msg, undo) {
    try {
      await api('bulk', { ids, fields: { cat, sub } });
      ids.forEach(id => { const it = byId(id); if (it) { it.cat = cat; it.sub = sub; } });
      toast(msg, undo); render();
    } catch (e) { toast(e.message, null, true); }
  }
  function renameSub(cat, oldSub) {
    askText('Rename sub-group', 'In ' + cat + '. The product names stay as they are.', oldSub, 'Save name', async name => {
      const ids = S.items.filter(it => it.cat === cat && subOf(it) === oldSub).map(it => it.id);
      const g = S.groups.find(x => x.key === cat + '|' + oldSub); if (g) g.key = cat + '|' + name;
      if (S.openSizes.has(cat + '|' + oldSub)) { S.openSizes.delete(cat + '|' + oldSub); S.openSizes.add(cat + '|' + name); }
      if (g) saveGroups();
      await setGroupOf(ids, cat, name, 'Sub-group renamed to ' + name);
    });
  }
  function newSub(cat) {
    askText('New sub-group in ' + cat, 'Then tick the products that go in it.', '', 'Next: pick products', name => {
      pickProducts([], ids => { if (!ids.length) return; S.openCats.add(cat); S.openSizes.add(cat + '|' + name); setGroupOf(ids, cat, name, ids.length + ' moved to ' + cat + ' › ' + name); });
    });
  }
  function newCategory() {
    askText('New category', 'It goes on the ' + (S.dom === 'elec' ? 'Electrical' : 'Plumbing') + ' side. Then tick the products that go in it.', '', 'Next: pick products', name => {
      if (!S.groups.some(g => g.key === name)) { S.groups.push({ key: name, dom: S.dom }); saveGroups(); }
      pickProducts([], ids => { if (!ids.length) return; S.openCats.add(name); setGroupOf(ids, name, '', ids.length + ' moved to ' + name); });
    });
  }
  // Group picker in the product popup: category and sub-group
  function groupSheet(it, done) {
    const cats = [...new Set(S.items.map(i => i.cat).concat(S.groups.filter(g => !g.key.includes('|')).map(g => g.key)))];
    const catSel = h('select', { class: 'gsel' }, cats.map(c => h('option', { selected: c === it.cat }, c)), h('option', { value: '__new' }, '+ New category…'));
    const catNew = h('input', { type: 'text', placeholder: 'New category name', maxlength: '40', hidden: true });
    const subSel = h('select', { class: 'gsel' });
    const subNew = h('input', { type: 'text', placeholder: 'New sub-group name', maxlength: '40', hidden: true });
    const fillSubs = () => {
      const c = catSel.value;
      const subs = [...new Set(S.items.filter(i => i.cat === c && i.sub).map(i => i.sub))];
      subSel.innerHTML = '';
      subSel.append(h('option', { value: '' }, 'By size (no sub-group)'), ...subs.map(x => h('option', { value: x, selected: c === it.cat && x === it.sub }, x)), h('option', { value: '__new' }, '+ New sub-group…'));
      if (c !== it.cat || !it.sub) subSel.value = '';
      subNew.hidden = true;
    };
    catSel.addEventListener('change', () => { catNew.hidden = catSel.value !== '__new'; fillSubs(); });
    subSel.addEventListener('change', () => { subNew.hidden = subSel.value !== '__new'; });
    fillSubs();
    const shade = h('div', { class: 'shade top2', onclick: e => { if (e.target === shade) shade.remove(); } }, h('div', { class: 'sheet' },
      h('h2', null, 'Group for ' + label(it)),
      h('label', { class: 'glab' }, 'Category', catSel, catNew), h('label', { class: 'glab' }, 'Sub-group', subSel, subNew),
      h('button', { class: 'btn', onclick: async () => {
        const cat = catSel.value === '__new' ? catNew.value.trim() : catSel.value;
        const sub = subSel.value === '__new' ? subNew.value.trim() : subSel.value;
        if (!cat) return toast('Type the category name', null, true);
        if (subSel.value === '__new' && !sub) return toast('Type the sub-group name', null, true);
        if (catSel.value === '__new' && !S.groups.some(g => g.key === cat)) { S.groups.push({ key: cat, dom: S.dom }); saveGroups(); }
        shade.remove();
        try { await api('update', { id: it.id, fields: { cat, sub } }); it.cat = cat; it.sub = sub; toast(label(it) + ' moved to ' + cat + (sub ? ' › ' + sub : '')); if (done) done(); }
        catch (e) { toast(e.message, null, true); }
      } }, 'Move here'),
      h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel')));
    document.body.append(shade);
  }
  async function deleteItems(ids, after) {
    const names = ids.map(id => byId(id)).filter(Boolean).map(label);
    if (!names.length) return;
    if (!confirm('Delete ' + (names.length === 1 ? '"' + names[0] + '"' : names.length + ' products') + ' for good?\n\nDelete removes ' + (names.length === 1 ? 'the product' : 'them') + ' everywhere, with ' + (names.length === 1 ? 'its' : 'their') + ' van stock' + (storageOn() ? ' and storage' : '') + '. It also comes out of job setups and Van check. Bill and job records stay.\n\nOnly want it somewhere else? Press Cancel and use Change next to Group in the product (or Move group when several are ticked).')) return;
    try {
      await api('delete', { ids });
      const gone = new Set(ids);
      S.items = S.items.filter(i => !gone.has(i.id));
      S.check = S.check.filter(c => !gone.has(c.id));
      S.setups.forEach(st => { st.items = st.items.filter(x => !gone.has(x.id)); });
      orderOps(ids.map(id => ({ op: 'del', id })).concat(ids.map(id => ({ op: 'unorder', id }))));
      await load();
      toast(names.length === 1 ? names[0] + ' deleted' : names.length + ' products deleted');
      if (after) after(); render();
    } catch (e) { toast(e.message, null, true); }
  }
  async function duplicateItem(it, after) {
    try {
      const j = await api('dup', { id: it.id });
      await load();
      const nu = byId(j.id);
      if (after) after();
      render();
      if (nu) { itemSheet(nu); const nb = document.querySelector('.sheet .namebox'); if (nb && nb.edit) nb.edit(); }
      toast('Copy made. Change its name and save.');
    } catch (e) { toast(e.message, null, true); }
  }
  const inDom = it => (S.dom === 'elec') === isElec(it);
  // Dec 31: Storage can be switched off in Settings. Off = the page shows and counts only the van; the storage
  // numbers stay in the sheet untouched and come back as they were when it is switched On again.
  const storageOn = () => !(S.ui && S.ui.storage === false);
  const stoOf = it => (!storageOn() || it.sto === null || it.sto === undefined) ? 0 : it.sto;
  const simpleSize = s => s && !/×|x\d/i.test(s) && sizeNums(s).length === 1;

  function listView(garage) {
    const frag = document.createDocumentFragment();
    const shown = it => inDom(it) && (garage ? stoOf(it) > 0 : (it.on || S.showOff || stoOf(it) > 0));
    const cats = ['All', ...[...new Set(S.items.filter(shown).map(it => it.cat))].filter(c => !isHid(c)).sort((a, b) => gIndex(a) - gIndex(b))];
    if (!cats.includes(S.cat)) S.cat = 'All';
    const sizes = [...new Set(S.items.filter(it => shown(it) && !isHid(it.cat) && simpleSize(it.size)).map(it => it.size))].sort((a, b) => sizeNums(a)[0] - sizeNums(b)[0]);
    if (S.size && !sizes.includes(S.size)) S.size = '';
    const search = searchBox(garage ? 'Search storage…' : 'Search all products: 2 90, pex tee…', () => drawRows());
    const off = h('input', { type: 'checkbox', checked: S.showOff, onchange: e => { S.showOff = e.target.checked; render(); } });
    const lowCount = S.items.filter(it => inDom(it) && isLow(it)).length;
    const domBtn = (d, txt) => h('button', { class: S.dom === d ? 'on' : '', onclick: () => { if (S.dom === d) return; S.dom = d; S.cat = 'All'; S.size = ''; S.sel = null; render(); } }, txt);
    const selBtn = h('button', { class: 'selbtn' + (S.sel ? ' on' : ''), onclick: () => { S.sel = S.sel ? null : new Set(); render(); } }, S.sel ? 'Cancel select' : 'Select');
    const header = h('div', { class: 'top' + (garage ? ' garage' : '') },
      h('h1', null, garage ? 'Storage' : 'Stock list', h('span', { class: 'hright' }, h('small', null, !garage && lowCount ? lowCount + ' below required' : ''), gearBtn())),
      h('div', { class: 'dom' }, domBtn('plumb', 'Plumbing'), domBtn('elec', 'Electrical')),
      search,
      garage ? h('div', { class: 'opts' }, h('span', null, 'Only products with pieces in storage.'), selBtn)
        : h('div', { class: 'opts' }, h('label', null, off, 'Include Off'), selBtn, h('button', { class: 'scanbtn', onclick: scanBill }, '📷 Scan bill')),
      garage ? '' : h('button', { class: 'checkbtn', onclick: () => { S.q = ''; go('check'); } }, '✓ Van stock (minimum list)'),
      h('div', { class: 'chips' }, cats.map(c => h('button', { class: 'chip' + (S.cat === c ? ' on' : ''), onclick: () => { S.cat = c; render(); } }, c))),
      sizes.length ? h('div', { class: 'chips sizes' }, h('button', { class: 'chip' + (!S.size ? ' on' : ''), onclick: () => { S.size = ''; render(); } }, 'All sizes'),
        sizes.map(z => h('button', { class: 'chip' + (S.size === z ? ' on' : ''), onclick: () => { S.size = S.size === z ? '' : z; render(); } }, z.replace('1-1/2"', '1½"').replace('1-1/4"', '1¼"')))) : '');
    const main = h('main');
    function drawRows() {
      main.innerHTML = '';
      let list = S.items.filter(it => shown(it) && matches(it, S.q) && (S.cat === 'All' || it.cat === S.cat) && (!S.size || (bigSize(it.size) === S.size && !isHid(it.cat))));
      if (S.size) {   // one size picked: per category, the plain fittings first, then reducers/bushings (4" × 3") after them
        const catAt = {}; list.forEach((it, i) => { if (!(it.cat in catAt)) catAt[it.cat] = i; });
        list = list.map((it, i) => [it, i]).sort((x, y) => catAt[x[0].cat] - catAt[y[0].cat] || (x[0].size !== S.size) - (y[0].size !== S.size) || x[1] - y[1]).map(x => x[0]);
      }
      S.lastList = list;
      if (S.q.trim() || S.size) {
        // searching or one size picked: plain list by type (fast counting)
        let last = '';
        for (const it of list) { if (it.cat !== last) { main.append(h('div', { class: 'cathead' }, it.cat)); last = it.cat; } main.append(itemRow(it, garage)); }
        if (garage || !S.q.trim()) { if (!list.length) main.append(h('div', { class: 'empty' }, 'Nothing here.')); return; }
        const offHits = S.showOff ? [] : S.items.filter(it => !it.on && stoOf(it) === 0 && matches(it, S.q)).slice(0, 40);
        if (offHits.length) { main.append(h('div', { class: 'cathead' }, 'Off products (tap Turn On, or swipe right)')); offHits.forEach(it => main.append(itemRow(it))); }
        if (!list.length && !offHits.length) main.append(h('div', { class: 'empty' }, 'Not in the list.'));
        main.append(h('div', { style: 'padding:10px 12px' }, h('button', { class: 'btn light', onclick: () => addSheet({ fit: S.q.trim(), cat: S.dom === 'elec' ? 'Electrical' : undefined }) }, '+ Add "' + S.q.trim() + '" as a new product')));
        return;
      }
      if (!list.length) {
        main.append(h('div', { class: 'empty' }, garage ? 'Nothing in storage yet. Open a product and use the Storage − + under the van number.'
          : S.dom === 'elec' ? 'No electrical products are On yet. Search above to find and turn them On.'
          : (S.items.some(i => i.on) ? 'Nothing matches.' : 'No products are On yet. Search above to find and turn products On.')));
        return;
      }
      // folding groups: category, then sub-group (his name, else size), in the order he set
      const cats = [];
      for (const it of list) { let c = cats.find(x => x.name === it.cat); if (!c) cats.push(c = { name: it.cat, items: [], first: cats.length }); c.items.push(it); }
      cats.sort((x, y) => isHid(x.name) - isHid(y.name) || gIndex(x.name) - gIndex(y.name) || x.first - y.first);
      const hidCount = cats.filter(c => isHid(c.name)).length;
      let hidLine = false;
      const lowTxt = arr => { const n = garage ? 0 : arr.filter(isLow).length; return n ? h('span', { class: 'glow' }, n + ' low') : ''; };
      for (const c of cats) {
        const open = S.cat === c.name || S.openCats.has(c.name);
        const hid = isHid(c.name);
        if (hid && !hidLine) { hidLine = true; main.append(h('div', { class: 'hidline' }, 'Hidden categories (' + hidCount + ')  ·  tap 👁 to show one again')); }
        const eye = garage ? '' : h('button', { class: 'eyeb' + (hid ? ' shut' : ''), title: hid ? 'Show ' + c.name + ' again' : 'Hide ' + c.name + ' (moves to the bottom)', 'aria-label': hid ? 'Show category' : 'Hide category',
          onclick: e => { e.stopPropagation(); toggleHidden(c.name); } }, eyeSvg(hid));
        const head = h('div', { class: 'ghead' + (open ? ' open' : '') + (hid ? ' ghid' : ''), role: 'button', 'data-dk': 'cat', 'data-key': c.name },
          h('span', { class: 'arrow' }, open ? '▾' : '▸'), h('span', { class: 'gname' }, c.name), h('span', { class: 'gcount' }, c.items.length), lowTxt(c.items), eye);
        tapOrRename(head, head.querySelector('.gname'), () => { S.openCats.has(c.name) ? S.openCats.delete(c.name) : S.openCats.add(c.name); drawRows(); },
          garage ? null : () => inlineRename(head.querySelector('.gname'), [{ v: c.name, ph: 'Category name' }], v => renameCat(c.name, v[0])));
        if (!garage) holdDrag(head, 'cat');
        main.append(head);
        if (!open) continue;
        c.items.sort((x, y) => effSort(x) - effSort(y));
        const gs = [];
        for (const it of c.items) { const k = subOf(it); let g = gs.find(x => x.name === k); if (!g) gs.push(g = { name: k, items: [], first: gs.length }); g.items.push(it); }
        gs.sort((x, y) => (x.name ? 1 : 0) - (y.name ? 1 : 0) || gIndex(c.name + '|' + x.name) - gIndex(c.name + '|' + y.name) || x.first - y.first);
        const rowOf = (it, grpKey) => { const r = itemRow(it, garage); r.dataset.cat = c.name; r.dataset.grp = grpKey; r.dataset.dk = 'row'; r.dataset.key = it.id; if (!garage) holdDrag(r, 'row'); return r; };
        const tools = withAdd => garage ? '' : h('div', { class: 'gtools', 'data-cat': c.name }, withAdd ? addHereRow(c.name, '') : '', h('button', { class: 'addhere', onclick: () => newSub(c.name) }, '+ New sub-group in ' + c.name),
          h('button', { class: 'addhere', onclick: () => dupCategory(c.name) }, '⧉ Duplicate ' + c.name + ' with all its products'));
        if (gs.length === 1 && !gs[0].name) { c.items.forEach(it => main.append(rowOf(it, c.name + '|'))); main.append(tools(true)); continue; }
        for (const g of gs) {
          const key = c.name + '|' + g.name;
          if (!g.name) { g.items.forEach(it => main.append(rowOf(it, key))); if (!garage) { const a = addHereRow(c.name, '', false); a.dataset.cat = c.name; main.append(a); } continue; }   // no size, no sub-group: straight under the category, no heading
          const sOpen = S.openSizes.has(key);
          const named = g.items.some(it => it.sub);
          const sh = h('div', { class: 'shead' + (sOpen ? ' open' : ''), role: 'button', 'data-dk': 'sub', 'data-key': key, 'data-cat': c.name },
            h('span', { class: 'arrow' }, sOpen ? '▾' : '▸'), h('span', { class: 'sname2' }, subLabel(g.name)),
            h('span', { class: 'gcount' }, g.items.length), lowTxt(g.items));
          tapOrRename(sh, sh.querySelector('.sname2'), () => { S.openSizes.has(key) ? S.openSizes.delete(key) : S.openSizes.add(key); drawRows(); },
            garage ? null : () => inlineRename(sh.querySelector('.sname2'), [{ v: g.name, ph: 'Sub-group name' }], v => renameSubTo(c.name, g.name, v[0])));
          if (!garage) holdDrag(sh, 'sub');
          main.append(sh);
          if (sOpen) { g.items.forEach(it => main.append(rowOf(it, key))); if (!garage) { const a = addHereRow(c.name, g.name, named); a.dataset.cat = c.name; main.append(a); } }
        }
        main.append(tools(false));
      }
      // summary: one line per category (van + storage), on the home list
      const plural = (n, w) => n + ' ' + w + (n === 1 ? '' : 's');
      const sumBox = h('div', { class: 'catsum' }, h('div', { class: 'cshead' }, 'Summary' + (garage ? ' (storage)' : storageOn() ? ' (van + storage)' : ' (van)')));
      let tp = 0, tq = 0, tv = 0, tn = 0;
      for (const c of cats) {
        const q = it => garage ? stoOf(it) : stockOf(it) + stoOf(it);
        const pcs = c.items.reduce((a, it) => a + q(it), 0);
        const val = c.items.reduce((a, it) => a + (it.price !== null ? q(it) * it.price : 0), 0);
        const np = c.items.filter(it => it.price === null && q(it) > 0).length;
        tp += c.items.length; tq += pcs; tv += val; tn += np;
        sumBox.append(h('div', { class: 'csline' }, h('b', null, c.name + ':'), ' ' + plural(c.items.length, 'product') + ', ' + plural(pcs, 'piece') + ', $' + Math.round(val).toLocaleString('en-CA') + (np ? ' ' : ''), np ? h('span', { class: 'cnop' }, '(' + np + ' without price)') : ''));
      }
      sumBox.append(h('div', { class: 'csline cstot' }, h('b', null, 'Total:'), ' ' + plural(tp, 'product') + ', ' + plural(tq, 'piece') + ', $' + Math.round(tv).toLocaleString('en-CA') + (tn ? ' (' + tn + ' without price)' : '')));
      if (!garage) main.append(h('div', { style: 'padding:10px 12px 0' }, h('button', { class: 'smallbtn', onclick: newCategory }, '+ New category')));
      main.append(sumBox);
    }
    drawRows();
    frag.append(header, main);
    if (S.sel) frag.append(bulkBar());
    return frag;
  }

  // Bulk select: tick many products, then change them together
  function bulkBar() {
    const n = S.sel.size;
    const ids = () => [...S.sel];
    const run = async (fields, msg, keepSel) => {
      if (!n) return toast('Tick some products first', null, true);
      try {
        const j = await api('bulk', { ids: ids(), fields });
        ids().forEach(id => { const it = byId(id); if (it) Object.assign(it, fields); });
        (j.checkAdded || []).forEach(c => { if (!S.check.some(x => x.id === c.id)) S.check.push(c); });
        toast(msg);
        const y = window.scrollY;
        S.sel = keepSel ? new Set() : null; render();   // after a move: stay where he was, still selecting, for the next batch
        window.scrollTo(0, y);
      } catch (e) { toast(e.message, null, true); }
    };
    const numAsk = (title, cb) => {
      const inp = h('input', { type: 'number', inputmode: 'numeric', min: '0', placeholder: '0' });
      const shade = h('div', { class: 'shade', onclick: e => { if (e.target === shade) shade.remove(); } }, h('div', { class: 'sheet' }, h('h2', null, title), h('p', { class: 'note' }, n + ' products'), inp,
        h('button', { class: 'btn', onclick: () => { if (inp.value === '' || +inp.value < 0) return; shade.remove(); cb(Math.round(+inp.value)); } }, 'Set for all'), h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel')));
      document.body.append(shade); inp.focus();
    };
    // Move many products at once: category and sub-group, saved in one go
    const catAsk = () => {
      if (!n) return toast('Tick some products first', null, true);
      const first = byId(ids()[0]) || {};
      const cats = [...new Set(S.items.map(i => i.cat).concat(S.groups.filter(g => !g.key.includes('|')).map(g => g.key)))].sort((a, b) => gIndex(a) - gIndex(b));
      const catSel = h('select', { class: 'gsel' }, cats.map(c => h('option', { selected: c === first.cat }, c)), h('option', { value: '__new' }, '+ New category…'));
      const catNew = h('input', { type: 'text', placeholder: 'New category name', maxlength: '40', hidden: true });
      const subSel = h('select', { class: 'gsel' });
      const subNew = h('input', { type: 'text', placeholder: 'New sub-group name', maxlength: '40', hidden: true });
      const fillSubs = () => {
        const c = catSel.value;
        const subs = [...new Set(S.items.filter(i => i.cat === c && i.sub).map(i => i.sub)
          .concat(S.groups.filter(g => g.key.startsWith(c + '|')).map(g => g.key.slice(c.length + 1)).filter(x => x && S.items.some(i => i.cat === c && i.sub === x))))]
          .sort((a, b) => gIndex(c + '|' + a) - gIndex(c + '|' + b));
        subSel.innerHTML = '';
        subSel.append(h('option', { value: '' }, 'By size (no sub-group)'), ...subs.map(x => h('option', { value: x }, x)), h('option', { value: '__new' }, '+ New sub-group…'));
        subNew.hidden = true;
      };
      catSel.addEventListener('change', () => { catNew.hidden = catSel.value !== '__new'; fillSubs(); });
      subSel.addEventListener('change', () => { subNew.hidden = subSel.value !== '__new'; });
      fillSubs();
      const shade = h('div', { class: 'shade', onclick: e => { if (e.target === shade) shade.remove(); } }, h('div', { class: 'sheet' },
        h('h2', null, 'Move ' + n + ' product' + (n === 1 ? '' : 's')),
        h('label', { class: 'glab' }, 'Category', catSel, catNew), h('label', { class: 'glab' }, 'Sub-group', subSel, subNew),
        h('p', { class: 'note' }, 'Van stock, minimum, price, photos and setups stay as they are.'),
        h('button', { class: 'btn', onclick: () => {
          const cat = catSel.value === '__new' ? catNew.value.trim() : catSel.value;
          const sub = subSel.value === '__new' ? subNew.value.trim() : subSel.value;
          if (!cat) return toast('Type the category name', null, true);
          if (subSel.value === '__new' && !sub) return toast('Type the sub-group name', null, true);
          if (catSel.value === '__new' && !S.groups.some(g => g.key === cat)) { S.groups.push({ key: cat, dom: S.dom }); saveGroups(); }
          shade.remove();
          S.openCats.add(cat); if (sub) S.openSizes.add(cat + '|' + sub);
          run({ cat, sub }, n + ' moved to ' + cat + (sub ? ' › ' + sub : ''), true);
        } }, 'Move here'), h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel')));
      document.body.append(shade);
    };
    return h('div', { class: 'bulkbar' }, h('div', { class: 'bcount' }, n + ' selected',
        h('button', { class: 'selall', onclick: () => { (S.lastList || []).forEach(it => S.sel.add(it.id)); render(); } }, 'Select all (' + (S.lastList || []).length + ')'),
        n ? h('button', { class: 'selall', onclick: () => { S.sel.clear(); render(); } }, 'Clear') : ''),
      h('div', { class: 'bbtns' },
        h('button', { onclick: () => run({ on: true }, n + ' turned On') }, 'Turn On'),
        h('button', { onclick: () => run({ on: false }, n + ' turned Off') }, 'Turn Off'),
        h('button', { onclick: () => numAsk('Required (minimum)', v => run({ min: v }, 'Minimum ' + v + ' set for ' + n)) }, 'Minimum'),
        h('button', { onclick: () => { if (!n) return; const c = addToOrder(ids().map(id => { const it = byId(id); const q = minShort(it); return q > 0 ? { id, qty: q, auto: true } : { id, qty: 1 }; })); toast(c + ' added to the order list'); S.sel = null; render(); } }, 'Add to order'),
        h('button', { onclick: () => { if (!n) return toast('Tick some products first', null, true); const list = ids(); pickCustomer(c => { addToJob(c, list); S.sel = null; render(); }); } }, '👤 For a customer'),
        h('button', { onclick: catAsk }, 'Move group'),
        h('button', { class: 'bdel', onclick: () => { if (!n) return toast('Tick some products first', null, true); deleteItems(ids(), () => { S.sel = null; }); } }, 'Delete')));
  }

  function thumbEl(it, size, tap) {
    const t = h('button', { class: 'thumb' + (size ? ' ' + size : ''), 'aria-label': 'Photo', 'data-pid': it.id, onclick: () => (tap ? tap() : itemSheet(it)) });
    if (it.photo) t.style.backgroundImage = 'url("' + photoUrl(it.photo, 't') + '")';
    else t.append(h('span', { class: 'cam' }, '📷'), 'Add photo');
    dropPhoto(t, it);
    return t;
  }
  // Computer: drag a photo file onto a product (its row, its picture or the photo box) to save it
  function dropPhoto(el, it, after, onFile) {
    // A file from the computer, or a picture dragged from another browser window (that comes as its web address)
    const has = e => { const t = [...((e.dataTransfer && e.dataTransfer.types) || [])]; return t.includes('Files') || t.includes('text/uri-list') || t.includes('text/html'); };
    el.addEventListener('dragenter', e => { if (!has(e)) return; e.preventDefault(); e.stopPropagation(); el.classList.add('dropon'); });
    el.addEventListener('dragover', e => { if (!has(e)) return; e.preventDefault(); e.stopPropagation(); e.dataTransfer.dropEffect = 'copy'; el.classList.add('dropon'); });
    el.addEventListener('dragleave', e => { if (!el.contains(e.relatedTarget)) el.classList.remove('dropon'); });
    el.addEventListener('drop', async e => {
      if (!has(e)) return;
      e.preventDefault(); e.stopPropagation(); el.classList.remove('dropon');
      document.querySelectorAll('.dropon').forEach(x => x.classList.remove('dropon'));
      const dt = e.dataTransfer;
      let f = [...(dt.files || [])].find(x => /^image\//.test(x.type) || /\.(jpe?g|jfif|png|webp|gif|bmp|avif)$/i.test(x.name));
      const url = f ? '' : droppedImageUrl(dt);
      if (!f && !url) return toast('Drop a photo (JPG, PNG or WebP)', null, true);
      if (onFile) { try { if (!f) f = await imageFromUrl(url); onFile(f); } catch (err) { toast(err.message, null, true); } return; }
      toast('Saving photo…');
      try {
        if (!f) f = await imageFromUrl(url);
        await uploadPhoto(it, f);
        document.querySelectorAll('.thumb[data-pid="' + it.id + '"]').forEach(x => { x.innerHTML = ''; x.style.backgroundImage = 'url("' + photoUrl(it.photo, 't') + '")'; });
        if (after) after(); else if (!document.querySelector('.shade, .bigphoto')) render();
        toast('Photo saved for ' + label(it));
      } catch (err) { toast(err.message, null, true); }
    });
  }
  // The picture's address from a drag out of a web page
  function droppedImageUrl(dt) {
    const html = dt.getData('text/html') || '';
    const m = html.match(/<img[^>]+src\s*=\s*["']([^"']+)["']/i);
    let u = m ? m[1].replace(/&amp;/g, '&') : '';
    if (!u) u = (dt.getData('text/uri-list') || '').split(/\r?\n/).find(l => l && l[0] !== '#') || '';
    if (!u) u = (dt.getData('text/plain') || '').trim();
    // Google Images and similar wrap the real picture address in their own link
    try { const p = new URL(u, location.href); const inner = p.searchParams.get('imgurl') || p.searchParams.get('mediaurl'); if (inner) u = inner; } catch (e) {}
    return /^(https?:|data:image\/)/i.test(u) ? u : '';
  }
  async function imageFromUrl(u) {
    if (/^data:image\//i.test(u)) return await (await fetch(u)).blob();
    const j = await api('imgfetch', { url: u });   // the website downloads it (the browser is not allowed to)
    return await (await fetch(j.data)).blob();
  }
  window.addEventListener('dragover', e => e.preventDefault());
  window.addEventListener('drop', e => e.preventDefault());
  // ---------- Dec 28: eye button (hide a category), duplicate a whole category ----------
  function eyeSvg(shut) {
    const sp = h('span', { class: 'eyei' });
    sp.innerHTML = shut
      ? '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18"/><path d="M10.6 6.1A10.9 10.9 0 0 1 12 6c6.5 0 10 6 10 6a17.6 17.6 0 0 1-3.2 3.9M6.6 6.6C3.7 8.4 2 12 2 12s3.5 6 10 6a9.7 9.7 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>'
      : '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
    return sp;
  }
  function toggleHidden(cat) {
    let g = S.groups.find(x => x.key === cat);
    if (!g) { g = { key: cat, dom: isElec({ cat }) ? 'elec' : 'plumb' }; S.groups.push(g); }
    g.hidden = !g.hidden;
    if (g.hidden) { S.openCats.delete(cat); if (S.cat === cat) S.cat = 'All'; }
    saveGroups();
    toast(g.hidden ? cat + ' hidden, it is at the bottom now' : cat + ' is back in the list');
    render();
  }
  function dupCategory(cat) {
    const src = S.items.filter(it => it.cat === cat);
    const isMat = MATERIALS.includes(cat) || (S.groups.find(g => g.key === cat) || {}).mat;
    const sample = src.find(it => it.size) || src[0];
    const inp = h('input', { type: 'text', maxlength: '40', placeholder: 'Name on every fitting, e.g. System 15', style: 'width:100%;padding:10px;font-size:16px;border:1px solid #c9ced8;border-radius:8px' });
    const ex = h('p', { class: 'note', style: 'margin:8px 0' });
    const photos = h('input', { type: 'checkbox' });
    const go = h('button', { class: 'btn' }, 'Make the copy (' + src.length + ' products)');
    const esc = t => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const newFit = (fit, to) => { const re = new RegExp('(^|[^A-Za-z0-9])' + esc(cat) + '(?![A-Za-z0-9])', 'i'); return re.test(fit) ? fit.replace(new RegExp('(^|[^A-Za-z0-9])' + esc(cat) + '(?![A-Za-z0-9])', 'gi'), '$1' + to) : (isMat ? fit : to + ' ' + fit); };
    const drawEx = () => {
      const to = inp.value.trim();
      ex.textContent = !sample ? '' : 'Example: ' + label(sample) + '  →  ' + (to ? [sample.size, isMat ? to : '', newFit(sample.fit, to)].filter(Boolean).join(' ') : '…');
      go.disabled = !to;
    };
    inp.addEventListener('input', drawEx);
    go.addEventListener('click', async () => {
      const to = inp.value.trim(); if (!to) return;
      go.disabled = true;
      try {
        const j = await api('dupcat', { from: cat, to, photos: photos.checked });
        shade.remove(); await load(); S.openCats.add(to); S.cat = 'All';
        toast(j.added + ' products copied into ' + to + (j.skipped ? ' (' + j.skipped + ' were already there)' : '')); render();
      } catch (e) { toast(e.message, null, true); go.disabled = false; }
    });
    const shade = h('div', { class: 'shade top2', onclick: e => { if (e.target === shade) shade.remove(); } }, h('div', { class: 'sheet' },
      h('h2', null, 'Duplicate ' + cat),
      h('p', { class: 'note' }, 'Every product in ' + cat + ' is copied with its size and sub-group. The name you type takes the place of "' + cat + '" in each product name. Copies are On, with van stock' + (storageOn() ? ', storage' : '') + ', minimum and price empty. Products already in that category are not added twice.'),
      inp, ex, h('label', { class: 'glab', style: 'display:flex;gap:8px;align-items:center' }, photos, 'Copy the photos too (untick when the colour is different)'),
      go, h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel')));
    document.body.append(shade); drawEx(); inp.focus();
  }

  // ---------- Round 8: tap / double-tap names, rename in place, hold-and-drag ----------
  // one tap = open, two quick taps on the name = rename
  function tapOrRename(el, nameEl, single, dbl) {
    let t = null, last = 0;
    el.addEventListener('click', e => {
      if (e.target.closest('.renbox')) return;
      if (el._noClick && Date.now() - el._noClick < 500) return;
      const onName = dbl && nameEl && nameEl.contains(e.target);
      if (!onName) { single(); return; }
      const now = Date.now();
      if (now - last < 320) { clearTimeout(t); last = 0; dbl(); return; }
      last = now; clearTimeout(t); t = setTimeout(() => { last = 0; single(); }, 300);
    });
  }
  // the name turns into a box right where it is, with "Save name"
  // the name turns into a box right where it is. It saves by itself (Enter, tapping elsewhere, leaving the page); Esc or Cancel puts it back.
  function inlineRename(nameEl, fields, onSave) {
    if (nameEl.querySelector('.renbox')) return;
    const old = [...nameEl.childNodes];
    const stopEv = e => e.stopPropagation();
    const box = h('span', { class: 'renbox', onclick: stopEv });
    const ins = fields.map(f => h('input', { type: 'text', value: f.v || '', placeholder: f.ph, maxlength: '80', class: f.small ? 'rsmall' : '' }));
    let done = false;
    const stopWatch = () => { document.removeEventListener('pointerdown', outside, true); window.removeEventListener('pagehide', onLeave); };
    const restore = () => { done = true; stopWatch(); if (box.isConnected) { nameEl.innerHTML = ''; old.forEach(n => nameEl.append(n)); } };
    const commit = async () => {
      if (done) return;
      const vals = ins.map(i => i.value.trim());
      if (vals.every((v, i) => v === (fields[i].v || ''))) return restore();
      if (!vals[vals.length - 1]) { toast('A name cannot be empty, the old name stays', null, true); return restore(); }
      done = true; stopWatch();
      try { await onSave(vals); }
      catch (err) { done = false; toast('Not saved: ' + err.message + '. What you typed is still there.', null, true); document.addEventListener('pointerdown', outside, true); window.addEventListener('pagehide', onLeave); }
    };
    const outside = e => { if (!box.contains(e.target)) commit(); };
    const onLeave = () => commit();
    const cancel = h('button', { class: 'rcancel', onclick: e => { e.stopPropagation(); restore(); } }, 'Cancel');
    ins.forEach(i => {
      i.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); commit(); } if (e.key === 'Escape') restore(); });
      i.addEventListener('mousedown', stopEv); i.addEventListener('touchstart', stopEv, { passive: true });
      i.addEventListener('blur', () => setTimeout(() => { if (!box.contains(document.activeElement)) commit(); }, 150));
    });
    box.append(...ins, cancel);
    nameEl.innerHTML = ''; nameEl.append(box);
    document.addEventListener('pointerdown', outside, true); window.addEventListener('pagehide', onLeave);
    const f = ins[ins.length - 1]; f.focus(); f.select();
  }
  async function renameCat(old, name) {
    if (name === old) return render();
    const ids = S.items.filter(it => it.cat === old).map(it => it.id);
    await api('bulk', { ids, fields: { cat: name } });
    ids.forEach(id => { const it = byId(id); if (it) it.cat = name; });
    const side = ELEC_CATS.has(old) || gdom(old) === 'elec' ? 'elec' : 'plumb';
    let found = false;
    S.groups.forEach(g => { if (g.key === old) { g.key = name; g.dom = side; found = true; } else if (g.key.startsWith(old + '|')) g.key = name + g.key.slice(old.length); });
    if (!found) S.groups.push({ key: name, dom: side });
    saveGroups();
    if (S.openCats.has(old)) { S.openCats.delete(old); S.openCats.add(name); }
    [...S.openSizes].forEach(k => { if (k.startsWith(old + '|')) { S.openSizes.delete(k); S.openSizes.add(name + k.slice(old.length)); } });
    if (S.cat === old) S.cat = name;
    toast('Category renamed to ' + name, () => renameCat(name, old).catch(e => toast(e.message, null, true))); render();
  }
  async function renameSubTo(cat, oldSub, name) {
    const ids = S.items.filter(it => it.cat === cat && subOf(it) === oldSub).map(it => it.id);
    const g = S.groups.find(x => x.key === cat + '|' + oldSub); if (g) { g.key = cat + '|' + name; saveGroups(); }
    if (S.openSizes.has(cat + '|' + oldSub)) { S.openSizes.delete(cat + '|' + oldSub); S.openSizes.add(cat + '|' + name); }
    await setGroupOf(ids, cat, name, 'Sub-group renamed to ' + name, () => renameSubTo(cat, name, oldSub));
  }
  async function renameItem(it, size, fit) {
    size = sizeFix(size);
    const was = { size: it.size, fit: it.fit };
    const hadPhoto = it.photo;
    await api('update', { id: it.id, fields: { size, fit } });
    it.size = size; it.fit = fit;
    if (hadPhoto) it.photo = photoKey(it);
    toast('Name saved', () => renameItem(it, was.size, was.fit).catch(e => toast(e.message, null, true))); render();
  }

  // Hold a line about half a second, then drag it up or down (phone and computer). Saved on drop.
  function holdDrag(el, kind) {
    let timer = null, sx = 0, sy = 0, active = false, moved = false, hidden = [];
    const isSib = x => x !== el && x.dataset && x.dataset.dk === kind && !x.classList.contains('draghide') &&
      (kind === 'cat' || (kind === 'sub' ? x.dataset.cat === el.dataset.cat : x.dataset.grp === el.dataset.grp));
    const begin = () => {
      if (S.sel || !el.parentNode) return;
      active = true; moved = false;
      if (navigator.vibrate) navigator.vibrate(15);
      const all = [...el.parentNode.children];
      hidden = all.filter(x => x !== el && !(x.dataset && x.dataset.dk === kind) && (kind === 'cat' || (kind === 'sub' && x.dataset && x.dataset.cat === el.dataset.cat)));
      hidden.forEach(x => x.classList.add('draghide'));
      el.classList.add('dragging'); document.body.classList.add('dragmode');
    };
    const start = (x, y) => { sx = x; sy = y; clearTimeout(timer); timer = setTimeout(begin, 500); };
    const move = (x, y, e) => {
      if (!active) { if (Math.abs(x - sx) > 8 || Math.abs(y - sy) > 8) clearTimeout(timer); return; }
      if (e && e.cancelable) e.preventDefault();
      const box = el.parentNode;
      let prev = el.previousElementSibling; while (prev && !isSib(prev)) prev = prev.previousElementSibling;
      let next = el.nextElementSibling; while (next && !isSib(next)) next = next.nextElementSibling;
      if (prev) { const r = prev.getBoundingClientRect(); if (y < r.top + r.height / 2) { box.insertBefore(el, prev); moved = true; } }
      if (next) { const r = next.getBoundingClientRect(); if (y > r.top + r.height / 2) { box.insertBefore(next, el); moved = true; } }
      if (y < 90) window.scrollBy(0, -14); else if (y > window.innerHeight - 100) window.scrollBy(0, 14);
    };
    const end = () => {
      clearTimeout(timer);
      if (!active) return;
      active = false; el._noClick = Date.now();
      el.classList.remove('dragging'); document.body.classList.remove('dragmode');
      hidden.forEach(x => x.classList.remove('draghide'));
      if (!moved) return;
      const keys = [...el.parentNode.children].filter(x => x === el || isSib(x)).map(x => x.dataset.key);
      if (kind === 'row') {
        keys.forEach((id, n) => { const it = byId(id); if (it) it.sort = n + 1; });
        api('arrange', { ids: keys }).then(() => toast('Order saved')).catch(e => toast(e.message, null, true));
      } else {
        const keep = S.groups.filter(g => !keys.includes(g.key));
        S.groups = keep.concat(keys.map(k => S.groups.find(g => g.key === k) || { key: k, dom: gdom(k) }));
        api('groups', { groups: S.groups }).then(() => toast('Order saved')).catch(e => toast(e.message, null, true));
      }
      render();
    };
    el.addEventListener('touchstart', e => { if (e.touches.length === 1 && !e.target.closest('input,.renbox')) start(e.touches[0].clientX, e.touches[0].clientY); }, { passive: true });
    el.addEventListener('touchmove', e => move(e.touches[0].clientX, e.touches[0].clientY, e), { passive: false });
    el.addEventListener('touchend', end); el.addEventListener('touchcancel', end);
    el.addEventListener('contextmenu', e => { if (active || timer) e.preventDefault(); });
    el.addEventListener('mousedown', e => {
      if (e.button !== 0 || e.target.closest('input,.renbox')) return;
      start(e.clientX, e.clientY);
      const mm = ev => move(ev.clientX, ev.clientY, ev);
      const mu = () => { document.removeEventListener('mousemove', mm); document.removeEventListener('mouseup', mu); end(); };
      document.addEventListener('mousemove', mm); document.addEventListener('mouseup', mu);
    });
    el.addEventListener('click', e => { if (el._noClick && Date.now() - el._noClick < 500) { e.stopPropagation(); e.preventDefault(); } }, true);
  }

  function itemRow(it, garage, arr) {
    const sub = [];
    if (!it.on) sub.push(h('span', { class: 'badge' }, 'Off'));
    if (garage) sub.push('Van ' + fmtN(it.cur));
    else sub.push('Need ' + fmtN(it.min));
    if (it.price !== null) sub.push(' · $' + it.price.toFixed(2));
    const inSets = S.setups.filter(s => s.items.some(x => x.id === it.id)).length;
    const stop = fn => e => { e.stopPropagation(); fn(); };
    const selecting = !!S.sel;
    let info;
    const box = selecting ? h('input', { type: 'checkbox', class: 'otick', checked: S.sel.has(it.id), onclick: e => e.stopPropagation(), onchange: e => { e.target.checked ? S.sel.add(it.id) : S.sel.delete(it.id); refreshBulk(); } }) : '';
    const row = h('div', { 'data-id': it.id, class: 'row' + (it.on ? '' : ' off') + (!garage && isLow(it) ? ' low' : '') + (selecting && S.sel.has(it.id) ? ' picked' : ''),
      onclick: selecting ? () => { box.checked = !box.checked; box.dispatchEvent(new Event('change')); row.classList.toggle('picked', box.checked); } : null },
      box, thumbEl(it),
      info = h('div', { class: 'info tap' },
        h('div', { class: 'name' }, h('span', { class: 'pname' }, label(it))), h('div', { class: 'sub' }, sub),
        selecting ? '' : h('div', { class: 'rowbtns' },
          h('button', { class: 'setbtn' + (inSets ? ' has' : ''), onclick: stop(() => setupsFor(it)) }, 'Setups' + (inSets ? ' (' + inSets + ')' : '')),
          it.on ? '' : h('button', { class: 'setbtn onbtn', onclick: stop(() => { saveField(it, 'on', true, false); toast(label(it) + ' turned On'); render(); }) }, 'Turn On'),
          it.on && !garage && stockOf(it) === 0 ? h('button', { class: 'setbtn offbtn', onclick: stop(() => { saveField(it, 'on', false, true); toast(label(it) + ' turned Off'); render(); }) }, 'Turn Off') : '')),
      arr || '',
      h('div', { class: 'qtys' },
        h('button', { class: 'qty' + (garage ? ' sto' : ''), 'data-q': it.id, onclick: selecting ? null : () => garage ? itemSheet(it) : qtySheet(it) }, fmtN(garage ? it.sto : it.cur), h('small', null, garage ? 'in storage' : 'in van')),
        !garage && stoOf(it) > 0 ? h('button', { class: 'qty stoq', onclick: selecting ? null : () => itemSheet(it) }, String(stoOf(it)), h('small', null, 'storage')) : ''));
    if (!selecting) {
      const nameEl = info.querySelector('.pname');
      tapOrRename(info, nameEl, () => itemSheet(it), () => inlineRename(nameEl, [{ v: it.size, ph: 'Size', small: true }, { v: it.fit, ph: 'Name' }], v => renameItem(it, v[0], v[1])));
      addSwipe(row, it, () => setTimeout(render, 0));
    }
    dropPhoto(row, it);
    return row;
  }
  function refreshBulk() {
    const old = document.querySelector('.bulkbar');
    if (old && S.sel) old.replaceWith(bulkBar());
  }

  // "+ Add a product here" at the end of an open group: turn on an Off product of this group, move another one in, or add a new one
  function addHereRow(cat, size, named) {
    return h('button', { class: 'addhere', onclick: () => {
      const inGroup = it => it.cat === cat && (!size || subOf(it) === size);
      pickOne('Add to ' + [size, cat].filter(Boolean).join(' '), async id => {
        const it = byId(id); if (!it) return;
        if (!inGroup(it)) {
          if (!confirm('Move "' + label(it) + '" into ' + cat + (size ? ' › ' + subLabel(size) : '') + '? It will show in that group from now on.')) return;
          saveField(it, 'cat', cat);
          if (named) saveField(it, 'sub', size); else if (it.sub) saveField(it, 'sub', '');
        }
        if (!it.on) saveField(it, 'on', true);
        toast(label(it) + ' is in ' + cat + ' and On'); setTimeout(render, 50);
      }, { first: it => inGroup(it) && !it.on, extra: q => h('button', { class: 'btn light', onclick: () => { document.querySelector('.shade.top2') && document.querySelector('.shade.top2').remove(); addSheet(named ? { cat, sub: size, fit: q } : { cat, size, fit: q }); } }, '+ Not in the list? Add a new product') });
    } }, '+ Add a product here');
  }

  // Tap an item: details, prices (to compare at a store), stock and minimum
  function itemSheet(it, opt) {
    opt = opt || {};
    const startCur = it.cur, startMin = it.min;
    const priceBox = h('div', { class: 'pbig' });
    const hist = h('div', { class: 'sub' }, 'Looking for past bills…');
    const recvBox = h('div', { class: 'lastrecv' }, 'Last received: looking…');
    const cmpOut = h('div', { class: 'cmpout' });
    const store = h('input', { type: 'number', inputmode: 'decimal', step: '0.01', min: '0', placeholder: '0.00' });
    const priceIn = h('input', { type: 'number', inputmode: 'decimal', step: '0.01', min: '0', value: it.price === null ? '' : it.price });
    const drawPrice = () => {
      priceBox.innerHTML = '';
      priceBox.append(it.price !== null ? h('div', null, h('span', null, 'Our supplier price'), h('b', null, '$' + it.price.toFixed(2))) : h('div', null, h('span', null, 'No price saved yet'), h('b', null, '–')));
      const sp = store.value === '' ? null : +store.value;
      cmpOut.textContent = '';
      cmpOut.className = 'cmpout';
      if (sp !== null && it.price !== null) {
        const d = Math.round((sp - it.price) * 100) / 100;
        if (Math.abs(d) < 0.005) cmpOut.textContent = 'Same price as our supplier.';
        else if (d > 0) { cmpOut.textContent = 'Our supplier is $' + d.toFixed(2) + ' cheaper per piece.'; cmpOut.className = 'cmpout good'; }
        else { cmpOut.textContent = 'This store is $' + (-d).toFixed(2) + ' cheaper per piece.'; cmpOut.className = 'cmpout bad'; }
      }
    };
    store.addEventListener('input', drawPrice);
    priceIn.addEventListener('change', () => { const v = priceIn.value === '' ? null : Math.round(+priceIn.value * 100) / 100; if (v === null || v >= 0) { saveField(it, 'price', v); setTimeout(drawPrice, 0); } });
    const inp = h('input', { type: 'number', inputmode: 'numeric', min: '0', value: it.cur === null ? '' : it.cur });
    const minInp = h('input', { type: 'number', inputmode: 'numeric', min: '0', value: it.min === null ? '' : it.min });
    const set = v => { v = Math.max(0, v); inp.value = v; saveField(it, 'cur', v); };
    inp.addEventListener('input', () => { if (inp.value === '' || +inp.value >= 0) saveField(it, 'cur', inp.value === '' ? null : Math.round(+inp.value)); });
    minInp.addEventListener('input', () => { if (minInp.value === '' || +minInp.value >= 0) saveField(it, 'min', minInp.value === '' ? null : Math.round(+minInp.value)); });
    const stoIn = h('input', { type: 'number', inputmode: 'numeric', min: '0', value: it.sto === null || it.sto === undefined ? '' : it.sto });
    const moveN = h('input', { type: 'number', inputmode: 'numeric', min: '1', placeholder: '0' });
    const moveBtn = h('button', { class: 'smallbtn' }, 'Move to van');
    const moveBox = h('div', { class: 'moveline' }, h('span', null, 'From storage to van:'), moveN, moveBtn);
    const drawMove = () => { moveBox.hidden = stoOf(it) < 1; };
    const setSto = v => { v = Math.max(0, Math.round(v)); stoIn.value = v; saveField(it, 'sto', v); drawMove(); };
    stoIn.addEventListener('input', () => { if (stoIn.value === '' || +stoIn.value >= 0) { saveField(it, 'sto', stoIn.value === '' ? null : Math.round(+stoIn.value)); drawMove(); } });
    moveBtn.addEventListener('click', async () => {
      const n = Math.round(+moveN.value || 0);
      if (n < 1) return toast('Type how many to move', null, true);
      if (n > stoOf(it)) return toast('Only ' + stoOf(it) + ' in storage', null, true);
      moveBtn.disabled = true;
      const wait = 1600 - (Date.now() - (lastEdit[it.id] || 0));   // let a number just typed save first
      if (wait > 0) await new Promise(r => setTimeout(r, wait));
      try {
        const r = await api('move', { id: it.id, n });
        it.cur = r.cur; it.sto = r.sto; it.on = true;
        inp.value = r.cur; stoIn.value = r.sto; moveN.value = '';
        toast(n + ' moved from storage to the van');
      } catch (e) { toast(e.message, null, true); }
      moveBtn.disabled = false; drawMove();
    });
    drawMove();
    const startSto = it.sto;
    const close = () => { const nb = shade.querySelector('.namebox'); if (nb && nb.editing && nb.commit) nb.commit(); shade.remove(); if (opt.onClose) opt.onClose(); else render(); if (it.cur !== startCur || it.min !== startMin || it.sto !== startSto) toast('Saved'); };
    // opened from a job setup: the need for this job is in the popup too
    let needRow = '';
    if (opt.need) {
      const needIn = h('input', { type: 'number', inputmode: 'numeric', min: '1', value: opt.need.qty });
      const setNeed = v => { v = Math.max(1, Math.round(v)); needIn.value = v; opt.need.set(v); };
      needIn.addEventListener('input', () => { if (+needIn.value >= 1) opt.need.set(Math.round(+needIn.value)); });
      needRow = h('div', { class: 'cstep needstep' }, h('span', null, 'Need for ' + (opt.need.name || 'this job')), h('div', { class: 'estep' }, h('button', { class: 'stp', onclick: () => setNeed((+needIn.value || 0) - 1) }, '−'), needIn, h('button', { class: 'stp', onclick: () => setNeed((+needIn.value || 0) + 1) }, '+')));
    }
    // Dec 29: a smaller popup (the list stays visible behind it). Order first, then van / storage / minimum,
    // and everything else folded under "More".
    const opanel = h('div', { class: 'opanel' });
    const drawOrder = () => {
      opanel.innerHTML = '';
      const l = lineOf(it.id), o = S.order.find(x => x.id === it.id && x.list === 'ordered' && !x.ck);
      if (l) {
        const q = h('input', { type: 'text', inputmode: 'numeric', pattern: '[0-9]*', class: 'oqty', value: qtyOf(l), 'aria-label': 'Quantity to order' });
        q.addEventListener('focus', () => setTimeout(() => { try { q.select(); } catch (e) {} }, 0));
        let t = null;
        q.addEventListener('input', () => { const d = q.value.replace(/\D/g, ''); if (d !== q.value) q.value = d; const v = Math.round(+d || 0); if (v < 1) return; l.qty = v; l.auto = false; clearTimeout(t); t = setTimeout(() => orderOps([{ op: 'set', id: it.id, qty: v }]), 500); });
        const later = listOf(l) === 'later';
        opanel.append(h('div', { class: 'orowp' }, h('span', null, later ? 'Buy later' : 'On the order'), q,
          h('button', { class: 'smallbtn', onclick: () => { orderOps([later ? { op: 'move', id: it.id, to: 'now' } : toLaterOp(l)]); drawOrder(); } }, later ? 'Move to order' : '🕒 Buy later')),
          h('button', { class: 'pbtn red', onclick: () => {
            const r = removeFromOrder(it.id); drawOrder();
            if (r) toast(label(it) + ' taken off the order list', () => { putBack(r); drawOrder(); render(); });
          } }, 'Remove from order'));
      } else {
        const short = minShort(it);
        opanel.append(h('div', { class: 'orowp' }, h('span', null, 'Not on the order list'),
          h('button', { class: 'smallbtn', onclick: () => { addToOrder([short > 0 ? { id: it.id, qty: short, auto: true } : { id: it.id, qty: 1 }]); drawOrder(); toast('Added to the order list'); } }, '+ Add to order' + (short > 0 ? ' (' + short + ')' : ''))));
      }
      if (o) opanel.append(h('div', { class: 'orowp' }, h('span', null, o.qty + ' ordered' + (o.date ? ' on ' + o.date : '') + ', not received'),
        h('button', { class: 'smallbtn', onclick: () => { close(); receiveAsk(o); } }, 'Received')),
        h('button', { class: 'pbtn red', onclick: () => {
          if (!confirm('Take "' + label(it) + '" off Ordered? Use this only if it is not coming. Van stock does not change.')) return;
          orderOps([{ op: 'unorder', id: it.id }]); setTimeout(drawOrder, 0);
        } }, 'Not coming, take it off Ordered'));
      // the same product for customers (Dec 30): on the order, ordered, kept
      S.order.filter(x => x.id === it.id && x.ck && x.list === 'now').forEach(x => {
        const q = h('input', { type: 'text', inputmode: 'numeric', pattern: '[0-9]*', class: 'oqty', value: x.qty, 'aria-label': 'Quantity for ' + x.cust.name });
        let t = null;
        q.addEventListener('input', () => { const d = q.value.replace(/\D/g, ''); if (d !== q.value) q.value = d; const v = Math.round(+d || 0); if (v < 1) return; x.qty = v; clearTimeout(t); t = setTimeout(() => orderOps([{ op: 'set', id: it.id, qty: v, ck: x.ck }]), 500); });
        opanel.append(h('div', { class: 'orowp' }, h('span', null, '👤 For ' + custTag(x.cust)), q),
          h('button', { class: 'pbtn red', onclick: () => { const keep = Object.assign({}, x); orderOps([{ op: 'del', id: it.id, ck: x.ck }]); setTimeout(drawOrder, 0); toast('Taken off for ' + keep.cust.name, () => { putBack(keep); setTimeout(drawOrder, 0); }); } }, 'Remove for ' + x.cust.name));
      });
      S.order.filter(x => x.id === it.id && x.ck && x.list === 'ordered').forEach(x => opanel.append(h('div', { class: 'orowp' }, h('span', null, x.qty + ' ordered for ' + custTag(x.cust) + ', not received'),
        h('button', { class: 'smallbtn', onclick: () => { close(); receiveAsk(x); } }, 'Received')),
        h('button', { class: 'pbtn red', onclick: () => {
          if (!confirm('Take "' + label(it) + '" for ' + x.cust.name + ' off Ordered? Use this only if it is not coming. Van stock does not change.')) return;
          orderOps([{ op: 'unorder', id: it.id, ck: x.ck }]); setTimeout(drawOrder, 0);
        } }, 'Not coming, take it off Ordered')));
      custMat().filter(m => m.id === it.id).forEach(m => opanel.append(h('div', { class: 'orowp' }, h('span', null, m.q + ' kept for ' + custTag(m.cust) + ' (not van stock)'),
        h('button', { class: 'smallbtn', onclick: () => backToVan(it, m.q, m.cust.name, q => { orderOps([{ op: 'custback', id: it.id, ck: m.cust.ck, qty: q }]); setTimeout(() => { drawOrder(); inp.value = stockOf(it); }, 0); }) }, 'Back to van'))));
      jobAlloc().forEach(j => { const x = j.list.find(y => y.id === it.id); if (x) opanel.append(h('div', { class: 'orowp jobneed' }, h('span', null, '👤 ' + custTag(j.cust) + ': needs ' + x.need), h('span', { class: 'sub' + (x.buy ? ' short' : '') }, lineState(x)))); });
      const fc = S.forCust;
      opanel.append(fc
        ? h('button', { class: 'pbtn', onclick: () => { addToOrder([{ id: it.id, qty: 1, cust: fc }]); if (!it.on) saveField(it, 'on', true); setTimeout(drawOrder, 0); toast(label(it) + ' added for ' + fc.name); } }, '+ Add 1 for ' + fc.name)
        : h('button', { class: 'pbtn', onclick: () => pickCustomer(c => { addToOrder([{ id: it.id, qty: 1, cust: c }]); if (!it.on) saveField(it, 'on', true); setTimeout(drawOrder, 0); toast(label(it) + ' added for ' + c.name); }) }, '👤 Order for a customer…'));
      // buttons next to each other sit in one row with a gap (Dec 31)
      let grp = null;
      [...opanel.children].forEach(el => { if (el.classList.contains('pbtn')) { if (!grp) { grp = h('div', { class: 'pacts' }); opanel.insertBefore(grp, el); } grp.append(el); } else grp = null; });
    };
    drawOrder();
    const stepRow = (lab, input, minus, plus) => h('div', { class: 'cstep' }, h('span', null, lab), h('div', { class: 'estep' }, h('button', { class: 'stp', onclick: minus }, '−'), input, h('button', { class: 'stp', onclick: plus }, '+')));
    const more = h('details', { class: 'more' }, h('summary', null, 'More: price, last bought, group, setups, photo'),
      priceBox, hist,
      h('div', { class: 'field' }, h('span', null, 'Price at this store $'), store), cmpOut,
      h('div', { class: 'field' }, h('span', null, 'Change our supplier price $'), priceIn),
      h('div', { class: 'field' }, h('span', null, 'Group: ', h('b', { class: 'gname' }, it.cat + (subOf(it) ? ' › ' + subOf(it) : ''))), h('button', { class: 'smallbtn', onclick: () => groupSheet(it, () => { const b = document.querySelector('.sheet .gname'); if (b) b.textContent = it.cat + (subOf(it) ? ' › ' + subOf(it) : ''); }) }, 'Change')),
      h('div', { style: 'display:flex;gap:8px' },
        h('button', { class: 'btn light', onclick: () => { shade.remove(); setupsFor(it); } }, 'Setups'),
        h('button', { class: 'btn light', onclick: () => { shade.remove(); showPhoto(it); } }, 'Photo'),
        it.on ? '' : h('button', { class: 'btn light', onclick: () => { saveField(it, 'on', true, false); close(); } }, 'Turn On')),
      h('div', { style: 'display:flex;gap:8px' },
        h('button', { class: 'btn light', onclick: () => { shade.remove(); duplicateItem(it); } }, '⧉ Duplicate'),
        h('button', { class: 'btn red', onclick: () => deleteItems([it.id], () => shade.remove()) }, 'Delete')));
    const shade = h('div', { class: 'shade' + (document.querySelector('.jobflow') ? ' top2' : ''), onclick: e => { if (e.target === shade) close(); } },
      h('div', { class: 'sheet compact' },
        h('div', { class: 'dtop' }, thumbEl(it, '', () => showPhoto(it)), nameBox(it)),
        opt.swap ? h('button', { class: 'btn light swapb', onclick: () => { shade.remove(); if (opt.onClose) opt.onClose(); opt.swap.fn(); } }, opt.swap.label) : '',
        recvBox,
        opanel,
        needRow,
        stepRow('In the van', inp, () => set((+inp.value || 0) - 1), () => set((+inp.value || 0) + 1)),
        keptAll(it.id) ? h('div', { class: 'sub keptnote' }, '+ ' + keptAll(it.id) + ' kept for customers, ' + vanAll(it) + ' in the van in all') : '',
        storageOn() ? stepRow('Storage', stoIn, () => setSto((+stoIn.value || 0) - 1), () => setSto((+stoIn.value || 0) + 1)) : '',
        storageOn() ? moveBox : '',
        h('div', { class: 'field' }, h('span', null, 'Required (minimum)'), minInp),
        more,
        h('button', { class: 'btn', onclick: close }, 'Done')));
    document.body.append(shade);
    drawPrice();
    loadPurchases().then(bills => {
      const got = receivedFor(it.id, bills);
      recvBox.innerHTML = '';
      if (!got.length) recvBox.append(h('span', null, 'Last received: no record yet'));
      else if (got.length === 1) recvBox.append(h('span', null, h('b', null, 'Last received: '), recvText(got[0])));
      else recvBox.append(h('details', null, h('summary', null, h('b', null, 'Last received: '), recvText(got[0])),
        ...got.slice(1, 8).map(r => h('div', { class: 'recvold' }, recvText(r)))));
      const rows = [];
      for (const b of bills) for (const x of b.items) if (x.id === it.id) rows.push({ b, x });
      hist.innerHTML = '';
      if (!rows.length) { hist.textContent = 'No bill for this item yet.'; return; }
      hist.append(h('div', { class: 'hhead' }, 'Last bought'));
      rows.slice(0, 3).forEach(r => hist.append(h('div', null, r.b.date + ' · ' + (r.b.supplier || 'Supplier') + ' · ' + (r.x.price !== null ? '$' + r.x.price.toFixed(2) + ' each' : 'no price') + ' · ' + r.x.qty + ' pcs (' + r.b.bill + ')')));
    }).catch(() => { hist.textContent = "Couldn't load past bills."; recvBox.textContent = "Last received: couldn't load"; });
  }
  // Name with a pencil: tap it to change the size or the name of the product
  function nameBox(it) {
    const box = h('div', { class: 'namebox' });
    const orig = { size: it.size, fit: it.fit };   // as it was when the popup opened, for Undo
    let changed = false;
    const undo = async () => {
      try {
        const hadPhoto = it.photo;
        await api('update', { id: it.id, fields: { size: orig.size, fit: orig.fit } });
        it.size = orig.size; it.fit = orig.fit; if (hadPhoto) it.photo = photoKey(it);
        changed = false; if (box.isConnected) show(); else render();
        toast('Name put back: ' + label(it));
      } catch (e) { toast('Undo did not work: ' + e.message, null, true); }
    };
    const show = () => {
      box.editing = false; box.commit = null;
      box.innerHTML = '';
      const h2 = h('h2', { class: 'dtname', title: 'Double-tap to change the name' }, label(it));
      let last = 0;
      h2.addEventListener('click', () => { const n = Date.now(); if (n - last < 320) { last = 0; edit(); } else last = n; });
      box.append(h2, h('div', { class: 'sub' }, it.cat + (it.on ? '' : ' · Off') + ' · double-tap the name to change it',
        changed ? h('button', { class: 'undob', onclick: undo }, '↩ Undo name change') : ''));
    };
    const edit = () => {
      const size = h('input', { type: 'text', value: it.size, placeholder: 'Size, e.g. 2" (can be empty)', maxlength: '40' });
      const fit = h('input', { type: 'text', value: it.fit, placeholder: 'Name, e.g. Cleanout tee with plug', maxlength: '80' });
      const wrap = h('div', { class: 'nameedit' });
      let busy = false;
      const stopWatch = () => { document.removeEventListener('pointerdown', outside, true); window.removeEventListener('pagehide', onLeave); };
      // saves by itself: Enter, leaving the boxes, tapping anything else, closing the popup, leaving the page
      const commit = async opt => {
        if (busy || !box.editing) return;
        const f = { size: sizeFix(size.value), fit: fit.value.trim() };
        if (f.size === it.size && f.fit === it.fit) { stopWatch(); show(); return; }
        if (!f.fit) { stopWatch(); show(); toast('A name cannot be empty, the old name stays', null, true); return; }
        if (opt && opt.leaving) {   // page is closing: send it anyway
          try { fetch('/van/api.php?a=update', { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Van': '1' }, body: JSON.stringify({ id: it.id, fields: f }) }); } catch (e) {}
          return;
        }
        busy = true;
        try {
          const hadPhoto = it.photo;
          await api('update', { id: it.id, fields: f });
          it.size = f.size; it.fit = f.fit;
          if (hadPhoto) it.photo = photoKey(it);   // the photo moves with the new name
          changed = true; stopWatch();
          if (box.isConnected) show(); else render();
          toast('Name saved: ' + label(it), undo);
        } catch (e) { toast('Name not saved: ' + e.message + '. What you typed is still there.', null, true); }
        busy = false;
      };
      const outside = e => { if (!wrap.contains(e.target)) commit(); };
      const onLeave = () => commit({ leaving: true });
      [size, fit].forEach(i => {
        i.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); commit(); } if (e.key === 'Escape') { stopWatch(); show(); } });
        i.addEventListener('blur', () => setTimeout(() => { if (box.editing && !wrap.contains(document.activeElement)) commit(); }, 150));
      });
      box.editing = true; box.commit = commit;
      box.innerHTML = '';
      wrap.append(h('label', null, 'Size', size), h('label', null, 'Name', fit), h('div', { class: 'sub' }, 'Saves by itself when you leave the box. Esc puts it back.'));
      box.append(wrap);
      document.addEventListener('pointerdown', outside, true); window.addEventListener('pagehide', onLeave);
      fit.focus();
    };
    show();
    box.edit = () => edit();
    return box;
  }

  let purchasesP = null;
  let recvLog = [];   // what came in by Received on the Ordered list (date, how many)
  function loadPurchases() { if (!purchasesP) purchasesP = api('purchases').then(j => { recvLog = j.recv || []; return j.bills; }).catch(e => { purchasesP = null; throw e; }); return purchasesP; }
  // When stock last came in for a product: bills (date, supplier, how many) and Received, newest first
  function receivedFor(id, bills) {
    const out = [];
    for (const b of bills) {
      let q = 0; for (const x of b.items) if (x.id === id) q += x.qty;
      if (!q) continue;
      const m = /^B(\d\d)(\d\d)(\d\d)-(\d\d)(\d\d)/.exec(b.bill);
      out.push({ d: b.date, k: b.date + ' ' + (m ? m[4] + ':' + m[5] : '00:00'), from: b.supplier || 'Supplier bill', q });
    }
    for (const r of recvLog) if (r.id === id) out.push({ d: r.d, k: r.t || r.d, from: '', q: r.q, od: r.od, c: r.c || '' });
    return out.sort((a, b) => a.k < b.k ? 1 : a.k > b.k ? -1 : 0);
  }
  function shortDate(d) {
    const m = /^(\d{4})-(\d\d)-(\d\d)$/.exec(d || ''); if (!m) return d || '';
    const mon = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][+m[2] - 1];
    return mon + ' ' + (+m[3]) + (m[1] !== String(new Date().getFullYear()) ? ', ' + m[1] : '');
  }
  function recvText(r) { return shortDate(r.d) + ' · ' + (r.from || 'marked Received' + (r.od ? ' (ordered ' + shortDate(r.od) + ')' : '')) + ' · ' + r.q + ' pcs' + (r.c ? ' for ' + r.c : ''); }

  // New product (from Stock search or a group), opened in a sheet
  function addSheet(pre) {
    const shade = h('div', { class: 'shade', onclick: e => { if (e.target === shade) shade.remove(); } },
      h('div', { class: 'sheet' }, h('h2', null, 'New product'), h('p', { class: 'note' }, 'It is turned On. Enter the stock count later.'),
        addForm(Object.assign({ open: true, done: () => shade.remove() }, pre || {})),
        h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel')));
    document.body.append(shade);
  }

  // Tick which setups (jobs) this product belongs to. One product can be in many setups.
  function setupsFor(it) {
    const list = h('div');
    const draw = () => {
      list.innerHTML = '';
      if (!S.setups.length) list.append(h('div', { class: 'sub', style: 'padding:10px 0' }, 'No setups yet. Make one in ⚙ Settings → Setups.'));
      for (const s of S.setups) {
        const x = s.items.find(y => y.id === it.id);
        const box = h('input', { type: 'checkbox', class: 'otick', checked: !!x });
        box.addEventListener('change', async () => {
          const before = S.setups.map(z => ({ name: z.name, note: z.note, items: z.items.map(y => ({ id: y.id, qty: y.qty })) }));
          if (box.checked) s.items.push({ id: it.id, qty: 1 }); else s.items = s.items.filter(y => y.id !== it.id);
          draw();
          try {
            await api('setups', { setups: S.setups });
            if (box.checked) { it.on = true; toast('Added to ' + s.name + ' and turned On'); } else toast('Taken out of ' + s.name);
          } catch (e) { S.setups = before; draw(); toast(e.message, null, true); }
        });
        list.append(h('label', { class: 'oline', style: 'cursor:pointer' }, box, h('div', { class: 'info' }, h('div', { class: 'name' }, s.name),
          x ? h('div', { class: 'sub' }, 'Need ' + x.qty + ' (change it on the setup page)') : '')));
      }
    };
    draw();
    const shade = h('div', { class: 'shade', onclick: ev => { if (ev.target === shade) { shade.remove(); render(); } } },
      h('div', { class: 'sheet' }, h('h2', null, label(it)), h('p', { class: 'note' }, 'Tick every job setup this goes in. Untick to take it out.'), list,
        h('button', { class: 'btn', onclick: () => { shade.remove(); render(); } }, 'Done')));
    document.body.append(shade);
  }

  function qtySheet(it) {
    const startCur = it.cur, startMin = it.min;
    const inp = h('input', { type: 'number', inputmode: 'numeric', min: '0', value: it.cur === null ? '' : it.cur });
    const minInp = h('input', { type: 'number', inputmode: 'numeric', min: '0', value: it.min === null ? '' : it.min });
    const set = v => { v = Math.max(0, v); inp.value = v; saveField(it, 'cur', v); };
    inp.addEventListener('input', () => { if (inp.value === '' || +inp.value >= 0) saveField(it, 'cur', inp.value === '' ? null : Math.round(+inp.value)); });
    minInp.addEventListener('input', () => { if (minInp.value === '' || +minInp.value >= 0) saveField(it, 'min', minInp.value === '' ? null : Math.round(+minInp.value)); });
    const close = () => {
      shade.remove(); render();
      if (it.cur !== startCur || it.min !== startMin) toast('Saved', () => {
        if (it.cur !== startCur) saveField(it, 'cur', startCur);
        if (it.min !== startMin) saveField(it, 'min', startMin);
        setTimeout(render, 50);
      });
    };
    const shade = h('div', { class: 'shade', onclick: e => { if (e.target === shade) close(); } },
      h('div', { class: 'sheet' },
        h('h2', null, label(it)),
        h('p', { class: 'note' }, 'How many are in the van now?'),
        h('div', { class: 'stepper' },
          h('button', { onclick: () => set((+inp.value || 0) - 1) }, '−'), inp,
          h('button', { onclick: () => set((+inp.value || 0) + 1) }, '+')),
        h('div', { class: 'field' }, h('span', null, 'Required (minimum)'), minInp),
        h('button', { class: 'btn', onclick: close }, 'Done')));
    document.body.append(shade);
  }

  function showPhoto(it) {
    const file = h('input', { type: 'file', accept: 'image/*', hidden: true, onchange: async e => {
      const f = e.target.files[0]; if (!f) return;
      ov.querySelector('.soon') && (ov.querySelector('.soon').textContent = 'Uploading…');
      try { await uploadPhoto(it, f); ov.remove(); render(); toast('Photo saved for every size'); }
      catch (err) { toast(err.message, null, true); ov.remove(); }
    } });
    const ov = h('div', { class: 'bigphoto', onclick: e => { if (e.target === ov) ov.remove(); } },
      it.photo ? h('img', { src: photoUrl(it.photo, 'f'), alt: label(it) }) : h('div', { class: 'soon' }, 'Photo coming soon'),
      h('p', null, label(it)),
      h('button', { class: 'btn light', onclick: () => file.click() }, it.photo ? 'Change photo' : 'Add photo'),
      h('button', { class: 'btn', onclick: () => ov.remove() }, 'Close'), file,
      h('p', { class: 'ondesk dropnote' }, 'On a computer you can also drag a photo file here.'));
    dropPhoto(ov, it, () => { ov.remove(); render(); });
    document.body.append(ov);
  }

  // Phone photos are shrunk on the phone before upload: small (320 px) for lists, 1000 px for the big view.
  function resize(img, max, quality) {
    const r = Math.min(1, max / Math.max(img.width, img.height));
    const c = document.createElement('canvas');
    c.width = Math.round(img.width * r); c.height = Math.round(img.height * r);
    const g = c.getContext('2d');
    g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
    g.drawImage(img, 0, 0, c.width, c.height);
    return c.toDataURL('image/jpeg', quality || 0.72);
  }
  function fileToImage(f) {
    const url = URL.createObjectURL(f);
    return new Promise((ok, bad) => { const i = new Image(); i.onload = () => { ok(i); URL.revokeObjectURL(url); }; i.onerror = () => bad(new Error("Couldn't read that photo. Use a JPG or PNG.")); i.src = url; });
  }
  async function uploadPhoto(it, f) {
    const img = await fileToImage(f);
    const key = photoKey(it);
    const j = await api('photo', { key, thumb: resize(img, 320, 0.7), full: resize(img, 1000, 0.72) });
    S.photoV = Date.now();
    S.items.forEach(x => { if (photoKey(x) === j.key) x.photo = j.key; });
  }
  function photoKey(it) {
    return (it.cat + '-' + it.fit).toLowerCase().replace(/°/g, 'deg').replace(/"/g, 'in').replace(/×/g, 'x').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
  }

  // ---------- order ----------
  function groupName(it) { return [it.size, it.cat].filter(Boolean).join(' '); }
  // ---------- order list (Dec 29): kept in the sheet, same list on the phone and the computer ----------
  // S.order lines: { id, list: 'now' | 'later' | 'ordered', qty, auto, sto, date }
  // auto = the number follows the van shortage (minimum − van stock − already ordered); a number typed by hand stays.
  const ORDER_KEY = 'fpe-van-order';           // the old list kept on one phone, moved into the sheet once
  // Dec 30: a line can be for a customer's job (ck = its key, cust = {name, day, ev}); those never count for the van
  const onOrder = id => { const l = S.order.find(x => x.id === id && x.list === 'ordered' && !x.ck); return l ? l.qty : 0; };
  const minShort = it => (it.min === null ? 0 : Math.max(0, it.min - stockOf(it) - onOrder(it.id)));
  const lineOf = id => S.order.find(x => x.id === id && x.list !== 'ordered' && !x.ck);
  const qtyOf = l => { if (!l.auto) return l.qty; const it = byId(l.id); return it ? minShort(it) : 0; };
  // A Buy later line that is there only because of storage shows in Order now while storage is Off (nothing saved)
  const listOf = l => (l.list === 'later' && l.sto && !l.ck && !storageOn()) ? 'now' : l.list;
  const toLaterOp = l => Object.assign({ op: 'move', id: l.id, to: 'later' }, l.sto && !storageOn() ? { sto: false } : {});
  const nowLines = () => S.order.filter(l => listOf(l) === 'now' && !l.ck && byId(l.id) && qtyOf(l) > 0);
  const custNow = () => S.order.filter(l => l.list === 'now' && l.ck && byId(l.id) && l.qty > 0);
  const laterLines = () => S.order.filter(l => listOf(l) === 'later' && !l.ck && byId(l.id) && qtyOf(l) > 0);
  const custKey = c => c.ck || (c.ev ? 'e:' + c.ev : 'n:' + c.name.toLowerCase());
  const custOp = c => c ? { ck: custKey(c), cust: { name: c.name, day: c.day || '', ev: c.ev || '', ck: custKey(c) } } : {};
  // Customer jobs (Dec 30): per job and product: need, kept (bought for them, here), ordered, on the order, from the
  // van (pieces an earlier job holds are not free for the next one) and still to buy. Same sums as the server's.
  function jobAlloc() {
    const J = new Map();
    const put = (ck, c) => { if (!J.has(ck)) J.set(ck, { ck, cust: c, t: '', items: new Map() }); return J.get(ck); };
    const row = (j, id) => { if (!j.items.has(id)) j.items.set(id, { id, need: 0, kept: 0, ord: 0, now: 0, van: 0, buy: 0 }); return j.items.get(id); };
    Object.entries(S.jobs || {}).forEach(([ck, jb]) => { const j = put(ck, jb.cust); j.t = jb.t || ''; j.keep = !!jb.keep; Object.entries(jb.items || {}).forEach(([id, q]) => { row(j, id).need = +q; }); });
    S.order.forEach(l => { if (l.ck && l.cust) row(put(l.ck, l.cust), l.id)[l.list === 'ordered' ? 'ord' : 'now'] += l.qty; });
    custMat().forEach(m => { row(put(m.cust.ck, m.cust), m.id).kept += m.q; });
    const list = [...J.values()].sort((a, b) => ((a.cust.day || '9999').localeCompare(b.cust.day || '9999')) || (evMin(a.cust.ev) - evMin(b.cust.ev)) || a.t.localeCompare(b.t));
    const pool = {};
    list.forEach(j => j.items.forEach(x => {
      const it = byId(x.id); if (!it) { j.items.delete(x.id); return; }
      if (!(x.id in pool)) pool[x.id] = stockOf(it);
      x.need = Math.max(x.need, x.kept + x.ord + x.now);
      const rest = x.need - x.kept - x.ord - x.now, take = Math.max(0, Math.min(rest, pool[x.id]));
      pool[x.id] -= take; x.van = take; x.buy = rest - take;
    }));
    list.forEach(j => { j.list = [...j.items.values()]; j.buy = j.list.reduce((a, x) => a + x.buy, 0); });
    return list;
  }
  const todayIso = () => { const t = new Date(); return t.getFullYear() + '-' + String(t.getMonth() + 1).padStart(2, '0') + '-' + String(t.getDate()).padStart(2, '0'); };
  // Dec 31 (his ask): the whole count in the van (van stock + pieces kept there for customers), not the share
  // for this job. When some must be bought, say how many of the van's pieces are for other jobs.
  const keptAll = id => custMat().filter(m => m.id === id).reduce((a, m) => a + m.q, 0);
  const vanAll = it => stockOf(it) + keptAll(it.id);
  const lineState = x => {
    const it = byId(x.id), all = it ? vanAll(it) : x.van + x.kept, others = Math.max(0, all - x.van - x.kept), p = [];
    p.push(all + ' in van' + (x.buy && others ? ', ' + others + ' for other jobs' : ''));
    if (x.kept) p.push(x.kept + ' kept for them'); if (x.ord) p.push(x.ord + ' ordered'); if (x.now) p.push(x.now + ' on the order'); if (x.buy) p.push(x.buy + ' to buy');
    return p.join(' · ');
  };
  const custMat = () => ((S.cust && S.cust.mat) || []).filter(m => m.q > 0 && byId(m.id));
  function dayLabel(d) {
    if (!d) return '';
    const t = new Date(); const iso = x => x.getFullYear() + '-' + String(x.getMonth() + 1).padStart(2, '0') + '-' + String(x.getDate()).padStart(2, '0');
    const tm = new Date(t); tm.setDate(t.getDate() + 1); const ys = new Date(t); ys.setDate(t.getDate() - 1);
    if (d === iso(t)) return 'Today'; if (d === iso(tm)) return 'Tomorrow'; if (d === iso(ys)) return 'Yesterday';
    const [y, m, dd] = d.split('-').map(Number); const w = new Date(y, m - 1, dd);
    const near = Math.abs(w - t) < 120 * 864e5;
    return ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][w.getDay()] + ' ' + ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][m - 1] + ' ' + dd + (near ? '' : ', ' + y);
  }
  const custTag = c => c.name + (c.day ? ' · ' + dayLabel(c.day) : '');
  const orderedLines = () => S.order.filter(l => l.list === 'ordered' && byId(l.id));
  const inOrder = id => !!lineOf(id);
  function lowStockLines() {
    return S.items.filter(isLow).map(it => ({ id: it.id, qty: minShort(it), auto: true })).filter(l => l.qty > 0);
  }
  // the same change on this screen right away, then the server's list (which also has the other device's changes)
  function applyOps(ops, again) {
    for (const op of ops) {
      if (op.op === 'jneed') { const k = op.ck; if (k) { if (!S.jobs[k]) S.jobs[k] = { cust: op.cust || { name: '' }, items: {}, t: new Date().toISOString() }; if (op.qty > 0) S.jobs[k].items[op.id] = op.qty; else delete S.jobs[k].items[op.id]; } continue; }
      if (again && /^(custback|custleft)$/.test(op.op)) continue;
      const ck = op.ck || '';
      const i = S.order.findIndex(x => x.id === op.id && x.list !== 'ordered' && (x.ck || '') === ck);
      const o = S.order.findIndex(x => x.id === op.id && x.list === 'ordered' && (x.ck || '') === ck);
      const L = i >= 0 ? S.order[i] : null;
      const ccust = op.cust || (S.order.find(x => x.ck === ck && x.cust) || {}).cust || null;
      if (op.op === 'add') {
        if (L) { if (op.auto && L.auto) L.qty = op.qty; else if (op.qty > L.qty) { L.qty = op.qty; L.auto = !!(op.auto && L.auto); } }
        else S.order.push({ id: op.id, list: op.sto && !ck ? 'later' : 'now', qty: op.qty, auto: !!op.auto && !ck, sto: !!op.sto && !ck, date: '', ck, cust: ccust });
      } else if (op.op === 'merge') { if (!L) S.order.push({ id: op.id, list: op.list === 'later' && !ck ? 'later' : 'now', qty: op.qty, auto: false, sto: !!op.sto && !ck, date: '', ck, cust: ccust }); }
      else if (op.op === 'set') { if (L) { if (op.qty < 1) S.order.splice(i, 1); else { L.qty = op.qty; L.auto = false; } } }
      else if (op.op === 'sync') { if (L && L.auto) { if (op.qty < 1) S.order.splice(i, 1); else L.qty = op.qty; } }
      else if (op.op === 'move') { if (L) { L.list = op.to === 'later' ? 'later' : 'now'; if ('sto' in op) L.sto = !!op.sto; } }
      else if (op.op === 'moveall') S.order.forEach(x => { if (x.list === 'later') x.list = 'now'; });
      else if (op.op === 'del') { if (L) S.order.splice(i, 1); }
      else if (op.op === 'clear') S.order = S.order.filter(x => x.list !== 'now');
      else if (op.op === 'ordered') {
        if (L && L.list === 'now') { S.order.splice(i, 1); const oo = S.order.find(x => x.id === op.id && x.list === 'ordered' && (x.ck || '') === ck); if (oo) oo.qty += op.qty; else S.order.push({ id: op.id, list: 'ordered', qty: op.qty, auto: false, sto: false, date: new Date().toISOString().slice(0, 10), ck, cust: ccust }); }
      } else if (op.op === 'recv') {
        if (o >= 0) { const q = Math.min(op.qty, S.order[o].qty); S.order[o].qty -= q; if (S.order[o].qty < 1) S.order.splice(o, 1); const it = byId(op.id); if (it && !ck && !again) it.cur = stockOf(it) + q; }
      } else if (op.op === 'unorder') { if (o >= 0) S.order.splice(o, 1); }
      else if (op.op === 'ordtovan') { if (o >= 0) { const x = S.order.splice(o, 1)[0]; const v = S.order.find(y => y.id === op.id && y.list === 'ordered' && !y.ck); if (v) v.qty += x.qty; else S.order.push({ id: op.id, list: 'ordered', qty: x.qty, auto: false, sto: false, date: x.date, ck: '', cust: null }); } }
      else if (op.op === 'custback' || op.op === 'custleft') { const it = byId(op.id); if (it) it.cur = stockOf(it) + op.qty; }
    }
  }
  let orderChain = Promise.resolve();
  const pendingOps = [];
  let orderRenderWaiting = false;
  function orderOps(ops, after) {
    ops = ops.filter(Boolean); if (!ops.length) return Promise.resolve();
    if (S.orderBroken) { toast('The order list could not be read. Refresh the page and try again.', null, true); return Promise.resolve(); }
    applyOps(ops);
    pendingOps.push(ops);
    orderChain = orderChain.then(async () => {
      try {
        const j = await api('order', { ops });
        pendingOps.splice(pendingOps.indexOf(ops), 1);
        S.order = j.order || [];
        if (j.cust) S.cust = j.cust;
        if (j.jobs) S.jobs = j.jobs;
        // Dec 31: a quick second Remove was still on its way: keep it on screen, so nothing comes back for a second
        pendingOps.forEach(b => applyOps(b, true));
        if (ops.some(o => o.op === 'recv' || o.op === 'unrecv')) purchasesP = null;
        if (after) after();
        const a = document.activeElement;
        const typing = a && a.classList && (a.classList.contains('oqty') || a.classList.contains('osearch'));
        if (pendingOps.length) orderRenderWaiting = true;
        else if (S.view === 'order' || S.view === 'jobs') { if (typing || document.querySelector('.shade, .bigphoto, .jobflow, .qpop')) orderRenderWaiting = true; else { const y = window.scrollY; render(); window.scrollTo(0, y); } }
        refreshNavCount();
      } catch (e) { pendingOps.splice(pendingOps.indexOf(ops), 1); toast('Order list not saved: ' + e.message, null, true); }
    });
    return orderChain;
  }
  function refreshNavCount() {
    const b = [...document.querySelectorAll('nav.bar button')].find(x => /^Order list/.test(x.textContent));
    if (b) { const n = nowLines().length + custNow().length; b.textContent = 'Order list' + (n ? ' (' + n + ')' : ''); }
  }
  // Adds lines; a product already on the list is not added twice (its number goes up if the new one is bigger)
  function addToOrder(lines) {
    let n = 0; const ops = [];
    for (const l of lines) {
      if (!(l.qty > 0)) continue;
      const it = byId(l.id);
      if (l.cust) { if (!S.order.some(x => x.id === l.id && x.list === 'now' && x.ck === custKey(l.cust))) n++; ops.push(Object.assign({ op: 'add', id: l.id, qty: l.qty }, custOp(l.cust))); continue; }
      if (!inOrder(l.id)) n++;
      ops.push({ op: 'add', id: l.id, qty: l.qty, auto: !!l.auto, sto: !!(it && stoOf(it) > 0) });
    }
    orderOps(ops);
    return n;
  }
  function removeFromOrder(id) {
    const l = lineOf(id); if (!l) return null;
    const keep = Object.assign({}, l);
    orderOps([{ op: 'del', id }]);
    return keep;
  }
  function putBack(l) { orderOps([Object.assign({ op: l.auto ? 'add' : 'merge', id: l.id, qty: l.qty, auto: l.auto, sto: l.sto, list: l.list }, custOp(l.cust))].concat(l.list === 'later' && l.auto ? [{ op: 'move', id: l.id, to: 'later' }] : [])); }
  // Auto lines follow the van: when van stock or the minimum changes, their number changes in the sheet too
  function syncAuto() {
    if (S.orderBroken) return;
    const ops = [];
    S.order.forEach(l => { if (!l.auto || l.list === 'ordered') return; const it = byId(l.id); if (!it) return; const q = minShort(it); if (q !== l.qty) ops.push({ op: 'sync', id: l.id, qty: q }); });
    if (ops.length) orderOps(ops);
  }
  // The list that was saved on this phone before Dec 29 goes into the sheet once (nothing doubled: only what isn't there)
  function moveOldOrder() {
    let old = [];
    try { old = JSON.parse(localStorage.getItem(ORDER_KEY) || '[]'); } catch (e) { old = []; }
    if (!Array.isArray(old) || !old.length) return;
    const ops = old.filter(l => l && l.id && l.qty > 0 && byId(l.id)).map(l => ({ op: 'merge', id: l.id, qty: Math.round(l.qty), list: l.skip ? 'later' : 'now', sto: !!l.skip }));
    orderOps(ops, () => {
      try { localStorage.setItem(ORDER_KEY + '-old', JSON.stringify(old)); localStorage.removeItem(ORDER_KEY); } catch (e) {}
    });
  }
  // "1-1/2"" -> 1.5, "3" × 2"" -> [3, 2]
  // the bigger size of a reducer/bushing (4" × 3" → 4"), so it shows under the 4" chip only
  function bigSize(size) {
    if (!size) return '';
    const parts = size.split(/\s*×\s*|\s+x\s+/i).map(x => x.trim()).filter(Boolean);
    if (parts.length < 2) return size;
    let best = parts[0], bn = (sizeNums(parts[0])[0] || 0);
    for (const p of parts.slice(1)) { const n = sizeNums(p)[0] || 0; if (n > bn) { best = p; bn = n; } }
    return best;
  }
  function sizeNums(size) {
    return (size.match(/\d+(?:-\d+\/\d+|\/\d+)?/g) || []).map(t => {
      const m = t.match(/^(\d+)-(\d+)\/(\d+)$/); if (m) return +m[1] + m[2] / m[3];
      const f = t.match(/^(\d+)\/(\d+)$/); if (f) return f[1] / f[2];
      return +t;
    });
  }
  const MAT_ORDER = ['ABS', 'PVC', 'XFR', 'PEX', 'Copper', 'Brass', 'Push-fit'];
  function orderText(lines) {
    const groups = [];
    for (const l of lines) {
      const it = byId(l.id); if (!it || !(l.qty > 0)) continue;
      const pipe = /pipe/i.test(it.fit);
      const g = (pipe ? 'Pipe|' : '') + groupName(it);
      let grp = groups.find(x => x.key === g);
      if (!grp) { grp = { key: g, name: groupName(it), it, pipe, parts: [], pcs: 0 }; groups.push(grp); }
      grp.pcs += l.qty;
      grp.parts.push(it.fit.replace(/ (\S+)$/, '\u00a0$1') + '\u00a0×\u00a0' + l.qty);
    }
    const rank = x => {
      const n = sizeNums(x.it.size);
      const mat = MAT_ORDER.indexOf(x.it.cat);
      return [x.pipe ? 1 : 0, n.length ? 0 : 1, n[0] || 0, n.length > 1 ? 1 : 0, n[1] || 0, mat < 0 ? 99 : mat];
    };
    groups.sort((a, b) => { const ra = rank(a), rb = rank(b); for (let i = 0; i < ra.length; i++) if (ra[i] !== rb[i]) return ra[i] - rb[i]; return 0; });
    const nP = groups.reduce((a, x) => a + x.parts.length, 0), nPcs = groups.reduce((a, x) => a + x.pcs, 0);
    const pl = (n, one, many) => n + ' ' + (n === 1 ? one : many);
    // his pick (Dec 29, C): totals under the title, and each size with its own count
    const out = [lines.some(l => { const it = byId(l.id); return it && isElec(it); }) ? 'Material List' : 'Plumbing Material List', pl(nP, 'product', 'products') + ', ' + pl(nPcs, 'piece', 'pieces'), ''];
    // Each group on its own numbered line, each fitting under it on an indented line, a blank line between
    // groups. The quantity is glued to its name (no-break spaces), so a wrapped line never starts with a bare number.
    let n = 0, pipeHead = false;
    for (const x of groups) {
      if (x.pipe && !pipeHead) { out.push('Pipe', ''); pipeHead = true; }
      out.push((++n) + '. ' + x.name + ' (' + pl(x.parts.length, 'product', 'products') + ', ' + pl(x.pcs, 'pc', 'pcs') + ')');
      x.parts.forEach(p => out.push('     - ' + p));
      out.push('');
    }
    while (out.length && out[out.length - 1] === '') out.pop();
    return out.join('\n');
  }

  const clockSvg = () => { const s = document.createElement('span'); s.className = 'clocki'; s.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 7v5l3.5 2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>'; return s; };
  function receiveAsk(l) {
    const it = byId(l.id);
    const inp = h('input', { type: 'text', inputmode: 'numeric', pattern: '[0-9]*', class: 'oqty', value: l.qty, style: 'width:90px;font-size:22px' });
    const shade = h('div', { class: 'shade top2', onclick: e => { if (e.target === shade) shade.remove(); } }, h('div', { class: 'sheet' },
      h('h2', null, 'Received: ' + label(it)),
      h('p', { class: 'note' }, l.qty + ' ordered' + (l.ck ? ' for ' + custTag(l.cust) : '') + '. How many came? ' + (l.ck ? 'They are kept for ' + l.cust.name + ', not van stock.' : 'They go into van stock.') + ' Any not received keep waiting.'),
      h('div', { style: 'display:flex;justify-content:center;margin:8px 0' }, inp),
      h('button', { class: 'btn', onclick: () => {
        const q = Math.round(+inp.value.replace(/\D/g, '') || 0);
        if (q < 1) return toast('Type how many came', null, true);
        shade.remove();
        orderOps([Object.assign({ op: 'recv', id: l.id, qty: Math.min(q, l.qty) }, l.ck ? custOp(l.cust) : {})], () => toast(Math.min(q, l.qty) + (l.ck ? ' kept for ' + l.cust.name + ': ' : ' added to van stock: ') + label(it)));
        render();
      } }, l.ck ? 'Keep for ' + l.cust.name : 'Add to van stock'),
      h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel')));
    document.body.append(shade);
    setTimeout(() => { inp.focus(); inp.select(); }, 50);
  }

  // ---------- for a customer (Dec 30) ----------
  // "For whom?": his coming jobs from the business calendar (today, tomorrow, this week), or a name typed by hand
  function pickCustomer(cb) {
    const list = h('div', null, h('div', { class: 'sub' }, 'Reading your calendar…'));
    const name = h('input', { type: 'text', maxlength: '60', placeholder: 'Customer name (no booking yet)', style: 'width:100%;padding:10px;font-size:16px;border:1px solid #c9ced8;border-radius:8px' });
    const pick = c => { shade.remove(); cb(c); };
    const known = [];
    S.order.concat(custMat().map(m => ({ ck: m.cust.ck, cust: m.cust }))).forEach(l => { if (l.ck && l.cust && !known.some(k => k.ck === l.ck)) known.push(Object.assign({ ck: l.ck }, l.cust)); });
    const shade = h('div', { class: 'shade top2', onclick: e => { if (e.target === shade) shade.remove(); } }, h('div', { class: 'sheet' },
      h('h2', null, 'Order for which customer?'),
      h('p', { class: 'note' }, 'Kept for that job, not counted as van stock.'),
      known.length ? h('div', null, h('div', { class: 'hhead' }, 'Already ordering for'), known.map(c => h('button', { class: 'pickrow jobrow', onclick: () => pick({ name: c.name, day: c.day || '', ev: c.ev || '' }) }, h('span', { class: 'jday' }, c.day ? dayLabel(c.day) : 'No booking'), h('span', { class: 'info' }, h('span', { class: 'pname2' }, c.name))))) : '',
      h('div', { class: 'hhead' }, 'Coming jobs'), list,
      h('div', { class: 'hhead', style: 'margin-top:10px' }, 'No booking yet?'), name,
      h('button', { class: 'btn', onclick: () => { const v = name.value.trim(); if (!v) return toast('Type the customer name', null, true); pick({ name: v, day: '', ev: '' }); } }, 'Use this name'),
      h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel')));
    document.body.append(shade);
    api('jobs&days=14').then(j => {
      list.innerHTML = '';
      if (j.err) list.append(h('div', { class: 'sub short' }, j.err));
      if (!j.jobs.length) { if (!j.err) list.append(h('div', { class: 'sub' }, 'No jobs in the calendar for the next 2 weeks.')); return; }
      let last = '';
      j.jobs.forEach(x => {
        if (x.day !== last) { list.append(h('div', { class: 'jdayhead' }, dayLabel(x.day))); last = x.day; }
        list.append(h('button', { class: 'pickrow jobrow', onclick: () => pick({ name: x.name, day: x.day, ev: x.ev }) },
          h('span', { class: 'jday' }, x.time), h('span', { class: 'info' }, h('span', { class: 'pname2' }, x.name), x.job ? h('span', { class: 'sub' }, ' ' + x.job) : '')));
      });
    }).catch(e => { list.innerHTML = ''; list.append(h('div', { class: 'sub short' }, e.message + ' You can type the name instead.')); });
  }
  // Products onto a customer's job (1 each, a product already on it keeps its number); what the job needs
  function addToJob(c, ids, after, qtys) {
    const ck = custKey(c), have = ((S.jobs[ck] || {}).items) || {};
    const fresh = ids.filter(id => !(have[id] > 0));
    const qOf = id => Math.max(1, Math.round((qtys && qtys[id]) || 1));
    if (!S.jobs[ck]) S.jobs[ck] = { cust: Object.assign({}, c, { ck }), items: {}, t: new Date().toISOString() };
    fresh.forEach(id => { S.jobs[ck].items[id] = qOf(id); const it = byId(id); if (it && !it.on) saveField(it, 'on', true); });
    orderOps(fresh.map(id => Object.assign({ op: 'jneed', id, qty: qOf(id) }, custOp(c))), after);
    toast(fresh.length ? fresh.length + ' added to ' + c.name + '\'s job' : 'Already on ' + c.name + '\'s job');
  }
  const setNeed = (j, id, q) => { if (!S.jobs[j.ck]) S.jobs[j.ck] = { cust: j.cust, items: {}, t: new Date().toISOString() }; if (q > 0) S.jobs[j.ck].items[id] = q; else delete S.jobs[j.ck].items[id]; orderOps([Object.assign({ op: 'jneed', id, qty: q }, custOp(j.cust))]); };

  // ---------- Job close (Dec 31) ----------
  // One small screen: the booked work and price (from the job's own Zoho draft), "+ Add" from his preset works,
  // a discount, tax, how it was paid, Confirm. Confirm completes that job's draft in Zoho; nothing is sent to the customer.
  const closedOf = ck => { const c = (S.closed || {})[ck]; return c && c.state === 'done' ? c : null; };
  const money = v => '$' + (Math.round(v * 100) / 100).toFixed(2).replace(/\.00$/, '');
  const money2 = v => '$' + (Math.round(v * 100) / 100).toLocaleString('en-CA', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).replace(/\.00$/, '');
  const PAY = [['cash', 'Cash'], ['etransfer', 'E-Transfer'], ['card', 'Card'], ['no', 'Not paid yet']];
  const payName = how => how === 'zoho' ? 'in Zoho' : ((PAY.find(p => p[0] === how) || [])[1] || '').toLowerCase();
  const closeText = c => [money(c.total || 0), c.paid ? 'paid ' + payName(c.how) : 'not paid yet', c.inv || ''].filter(Boolean).join(' · ');
  const isDiscLine = l => /^\s*discount\b/i.test(l.desc || '');
  // ed (round 3): Edit of an unpaid bill with this same screen, {bill, ck, after}; only work, discount, tax; Save
  function jobClose(j, ed) {
    const ck = j.ck, cust = j.cust;
    const st = { lines: [], disc: 0, showDisc: false, tax: '0', pay: '', review: false, rtime: '20:00', info: null, used: {} };
    const body = h('div', null, h('div', { class: 'sub' }, 'Reading the bill in Zoho…'));
    const okBtn = h('button', { class: 'btn', disabled: true }, 'Confirm');
    const shade = h('div', { class: 'shade top2', onclick: e => { if (e.target === shade) shade.remove(); } },
      h('div', { class: 'sheet closesheet' }, h('h2', null, (ed ? 'Edit bill: ' : 'Job close: ') + cust.name), h('div', { class: 'sub' }, [cust.day ? dayLabel(cust.day) : '', j.cal ? j.cal.time : ''].filter(Boolean).join(' · ')),
        body, h('div', { class: 'stick' }, okBtn, h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel'))));
    document.body.append(shade);
    const canEdit = () => st.info && ['draft', 'new', 'nobill'].includes(st.info.mode);
    // a line he names "Discount" comes off too, it never adds (Dec 31)
    const sums = () => {
      let sub = 0, dl = 0;
      st.lines.forEach(l => { const v = (+l.rate || 0) * (+l.qty || 0); if (isDiscLine(l)) dl += v; else sub += v; });
      const disc = Math.min(sub, Math.round(((+st.disc || 0) + dl) * 100) / 100), base = sub - disc;
      const tax = st.tax === '13' ? Math.round(base * 13) / 100 : 0;
      return { sub, disc, tax, total: Math.round((base + tax) * 100) / 100 };
    };
    const total = () => sums().total;
    const mat = ed ? [] : (jobAlloc().find(x => x.ck === ck) || { list: [] }).list.filter(x => x.kept + x.van > 0);
    mat.forEach(x => { st.used[x.id] = x.kept + x.van; });
    const totBox = h('div', { class: 'ctotals' });
    const drawTotals = () => {
      totBox.innerHTML = '';
      const inf = st.info;
      if (inf.mode === 'sent' || inf.mode === 'paid') {
        totBox.append(h('div', { class: 'ctotal' }, 'Total ' + money2(inf.total)));
        if (inf.paidSoFar > 0.004 && inf.mode === 'sent') totBox.append(h('div', { class: 'cpart' }, money2(inf.paidSoFar) + ' paid, ' + money2(inf.balance) + ' due'));
        return;
      }
      const s = sums();
      // HST on: Subtotal, HST, Total one under the other. No tax: only the Total.
      if (s.tax || s.disc) {
        totBox.append(h('div', { class: 'csum' }, h('span', null, 'Subtotal'), h('span', null, money2(s.sub))));
        if (s.disc) totBox.append(h('div', { class: 'csum disc' }, h('span', null, 'Discount'), h('span', null, '−' + money2(s.disc))));
        if (st.tax === '13') totBox.append(h('div', { class: 'csum' }, h('span', null, 'HST 13%'), h('span', null, money2(s.tax))));
      }
      totBox.append(h('div', { class: 'ctotal' }, 'Total ' + money2(s.total)));
    };
    const draw = () => {
      body.innerHTML = '';
      const inf = st.info;
      if (inf.why) body.append(h('div', { class: 'closewhy' }, inf.why));
      if (inf.inv) body.append(h('div', { class: 'sub' }, ed ? 'Bill ' + inf.inv + ' in Zoho' + (ed.bill.status === 'draft' ? ' (draft)' : '') : (inf.mode === 'draft' ? 'Draft ' : '') + inf.inv + (inf.mode === 'draft' ? ' in Zoho' : '')));
      // the work on the bill
      if (canEdit() || st.lines.length) {
        const box = h('div', { class: 'closelines' });
        st.lines.forEach((l, i) => {
          const d = h('input', { type: 'text', class: 'cdesc', value: l.desc, placeholder: 'What was done', maxlength: '200', readonly: !canEdit() });
          d.addEventListener('input', () => { l.desc = d.value; drawTotals(); });
          const r = h('input', { type: 'text', inputmode: 'decimal', class: 'crate', value: l.rate === '' ? '' : String(l.rate), 'aria-label': 'Price', readonly: !canEdit() });
          r.addEventListener('focus', () => setTimeout(() => { try { r.select(); } catch (e) {} }, 0));
          r.addEventListener('input', () => { const v = r.value.replace(/[^\d.]/g, ''); if (v !== r.value) r.value = v; l.rate = v === '' ? '' : +v; drawTotals(); });
          const q = l.qty !== 1 || canEdit() ? h('div', { class: 'cqty' }, canEdit() ? h('button', { type: 'button', class: 'stp', onclick: () => { l.qty = Math.max(1, (l.qty || 1) - 1); draw(); } }, '−') : '', h('span', null, '×' + l.qty), canEdit() ? h('button', { type: 'button', class: 'stp', onclick: () => { l.qty = (l.qty || 1) + 1; draw(); } }, '+') : '') : '';
          const take = () => { const gone = st.lines.splice(i, 1)[0]; draw(); toast((gone.desc || 'Line') + ' taken off the bill', () => { st.lines.splice(Math.min(i, st.lines.length), 0, gone); draw(); }); };
          const noPrice = l.mat && (l.rate === '' || +l.rate === 0);
          const row = h('div', { class: 'cline' + (isDiscLine(l) ? ' discline' : '') + (l.mat ? ' matline' : '') }, h('div', { class: 'cltop' }, d, canEdit() && !coarse ? h('button', { type: 'button', class: 'x', 'aria-label': 'Take this line off', onclick: take }, '×') : ''),
            h('div', { class: 'clbot' }, h('span', { class: 'cdollar' }, isDiscLine(l) ? '−$' : '$'), r, q),
            l.mat ? h('div', { class: 'sub matnote' + (noPrice ? ' short' : '') }, noPrice ? 'From van stock · no price, not on the bill (type a price to charge it)' : 'From van stock') : '');
          box.append(canEdit() ? swipeRemove(row, take, 'Delete') : row);
        });
        // the discount: he types 30, the page takes it off (the iPhone number keypad has no minus)
        if (canEdit() && (st.showDisc || st.disc > 0)) {
          const dv = h('input', { type: 'text', inputmode: 'decimal', class: 'crate', value: st.disc ? String(st.disc) : '', placeholder: '0', 'aria-label': 'Discount' });
          dv.addEventListener('focus', () => setTimeout(() => { try { dv.select(); } catch (e) {} }, 0));
          dv.addEventListener('input', () => { const v = dv.value.replace(/[^\d.]/g, ''); if (v !== dv.value) dv.value = v; st.disc = +v || 0; drawTotals(); });
          box.append(h('div', { class: 'cline discline' }, h('div', { class: 'clbot' }, h('span', { class: 'dlabel' }, 'Discount'), h('span', { class: 'cdollar' }, '−$'), dv,
            h('button', { type: 'button', class: 'x', 'aria-label': 'Take the discount off', onclick: () => { st.disc = 0; st.showDisc = false; draw(); } }, '×'))));
          if (st.focusDisc) { st.focusDisc = false; setTimeout(() => dv.focus(), 30); }
        }
        body.append(box);
        if (canEdit()) body.append(h('div', { class: 'cadds' },
          h('button', { class: 'smallbtn caddb', onclick: () => pickWork(w => { st.lines.push({ desc: w.name, rate: w.rate, qty: 1 }); draw(); },
            () => { st.lines.push({ desc: '', rate: '', qty: 1 }); draw(); setTimeout(() => { const all = body.querySelectorAll('.cdesc'); if (all.length) all[all.length - 1].focus(); }, 30); },
            it => { st.lines.push({ desc: label(it), rate: '', qty: 1 }); draw(); setTimeout(() => { const all = body.querySelectorAll('.cline:not(.discline) .crate'); if (all.length) all[all.length - 1].focus(); }, 30); }) }, '+ Add'),
          !(st.showDisc || st.disc > 0) ? h('button', { class: 'smallbtn caddb', onclick: () => { st.showDisc = true; st.focusDisc = true; draw(); } }, '− Discount') : '',
          st.lines.some(l => l.mat) ? h('button', { class: 'smallbtn caddb', onclick: () => { const keep = st.lines.slice(); const n = st.lines.filter(l => l.mat).length; st.lines = st.lines.filter(l => !l.mat); draw(); toast(n + ' stock item' + (n === 1 ? '' : 's') + ' taken off the bill (still counted as used)', () => { st.lines = keep; draw(); }); } }, 'Remove all items') : ''));
        if (canEdit() && coarse && st.lines.length) body.append(h('div', { class: 'sub swhint' }, 'Swipe a line left, then Delete, to take it off the bill.'));
        if (canEdit()) body.append(h('div', { class: 'chips2' }, ...[['0', 'No tax'], ['13', '+13% HST']].map(([v, t]) => h('button', { class: 'chip2' + (st.tax === v ? ' on' : ''), onclick: () => { st.tax = v; draw(); } }, t))));
      }
      body.append(totBox); drawTotals();
      // material set aside for this job: all used unless he says some was left
      if (mat.length) {
        const m = h('details', { class: 'more cmat' }, h('summary', null, 'Material: all used (' + mat.length + ')'));
        mat.forEach(x => { const it = byId(x.id); const had = x.kept + x.van;
          const q = h('input', { type: 'text', inputmode: 'numeric', pattern: '[0-9]*', class: 'oqty', value: st.used[x.id], 'aria-label': 'Used' });
          q.addEventListener('input', () => { const v = q.value.replace(/\D/g, ''); if (v !== q.value) q.value = v; st.used[x.id] = Math.min(had, +v || 0); });
          dblTapEdit(q);
          m.append(h('div', { class: 'oline' }, h('div', { class: 'info' }, h('div', { class: 'name' }, label(it)), h('div', { class: 'sub' }, had + ' there · used:')), q));
        });
        m.append(h('div', { class: 'sub' }, 'What was not used goes back into van stock.'));
        body.append(m);
      }
      // payment: one tap for a job paid in full; part payments he puts in Zoho himself
      if (ed) { okBtn.disabled = false; okBtn.textContent = 'Save bill'; okNote.textContent = 'Changes ' + inf.inv + ' in Zoho, nothing is sent to the customer.'; return; }
      const needPay = !['paid', 'void', 'gone', 'shared'].includes(inf.mode);
      if (needPay) body.append(h('div', { class: 'hhead' }, 'Payment'), h('div', { class: 'chips2' }, ...PAY.map(([v, t]) => h('button', { class: 'chip2' + (st.pay === v ? ' on' : ''), onclick: () => { st.pay = v; draw(); } }, t))));
      // review request: saved now, sent once the WhatsApp message is set up
      const rv = h('input', { type: 'checkbox', checked: st.review });
      rv.addEventListener('change', () => { st.review = rv.checked; draw(); });
      const rt = h('input', { type: 'time', value: st.rtime, class: 'rtime' });
      rt.addEventListener('change', () => { st.rtime = rt.value || '20:00'; });
      body.append(h('div', { class: 'creview' }, h('label', null, rv, ' Ask for a review this evening at '), rt,
        h('div', { class: 'sub' }, st.review ? 'Setup is not ready yet: saved for later, nothing is sent now.' : 'Not set up yet. Your pick on each job.')));
      okBtn.disabled = needPay && !st.pay;
      const what = inf.mode === 'draft' ? 'completes ' + inf.inv + ' in Zoho' : inf.mode === 'new' ? 'makes the Zoho draft' : inf.mode === 'sent' ? 'leaves the lines of ' + inf.inv + ' as they are' : '';
      const payAmt = inf.mode === 'sent' ? inf.balance : total();
      okBtn.textContent = needPay && !st.pay ? 'Pick the payment first' : 'Confirm: close job' + (st.pay && st.pay !== 'no' && needPay ? ', ' + money2(payAmt) + ' paid' : '');
      okNote.textContent = [what, st.pay && st.pay !== 'no' && needPay && inf.mode !== 'nobill' ? 'records the payment' + (inf.mode === 'sent' && inf.paidSoFar > 0.004 ? ' of what is still due' : '') : '', 'nothing is sent to the customer'].filter(Boolean).join(', ').replace(/^./, c => c.toUpperCase()) + '.';
    };
    const okNote = h('div', { class: 'sub oknote' });
    okBtn.after(okNote);
    let busy = false;
    okBtn.addEventListener('click', async () => {
      if (busy || okBtn.disabled) return;
      const unpriced = l => l.mat && (l.rate === '' || !(+l.rate > 0));
      const work = st.lines.filter(l => (l.desc || '').trim() && !isDiscLine(l) && !unpriced(l));
      if (canEdit() && st.info.mode !== 'nobill' && !work.length) return toast('Add at least one line for the bill', null, true);
      if (st.lines.some(l => !unpriced(l) && (l.desc || '').trim() && (l.rate === '' || isNaN(+l.rate)))) return toast('A line has no price', null, true);
      const s = sums();
      if (canEdit() && (+st.disc || 0) + st.lines.filter(isDiscLine).reduce((a, l) => a + (+l.rate || 0) * (+l.qty || 0), 0) > s.sub + 0.001) return toast('The discount is more than the work', null, true);
      busy = true; okBtn.disabled = true; okBtn.textContent = ed ? 'Saving…' : 'Closing…';
      if (ed) {
        try {
          const r = await api('billedit', { id: ed.bill.id, ck: ed.ck || '', lines: work.map(l => ({ desc: l.desc.trim(), rate: +l.rate || 0, qty: +l.qty || 1 })), disc: s.disc, tax: st.tax, modified: ed.bill.modified });
          S.closed = r.closedAll || S.closed; delete invSt[ed.bill.id]; invAt = 0; pastJobs = null;
          shade.remove(); render(); toast(r.bill.num + ' saved in Zoho: ' + money2(r.bill.total)); if (ed.after) ed.after(r.bill);
        } catch (e) { busy = false; okBtn.disabled = false; draw(); toast(e.message, null, true); }
        return;
      }
      try {
        const j2 = await api('jobclose', { ck, name: cust.name, lines: work.map(l => ({ desc: l.desc.trim(), rate: +l.rate || 0, qty: +l.qty || 1 })), disc: canEdit() ? s.disc : 0, tax: st.tax,
          paid: !!st.pay && st.pay !== 'no', how: st.pay, modified: st.info.modified || '', used: st.used, review: st.review ? { want: true, time: st.rtime } : null });
        S.closed = j2.closedAll || S.closed; if (j2.order) S.order = j2.order; if (j2.cust) S.cust = j2.cust; if (j2.jobs) S.jobs = j2.jobs;
        const c = j2.closed || {};
        if (c.invId) delete invSt[c.invId]; invAt = 0;
        shade.remove(); render();
        toast('Closed: ' + cust.name + ' · ' + closeText(c) + ((c.notes || []).length ? '. ' + c.notes.join('. ') : ''));
      } catch (e) { busy = false; okBtn.disabled = false; draw(); toast(e.message, null, true); }
    });
    if (ed) {
      const b = ed.bill;
      st.info = { mode: 'draft', inv: b.num, modified: b.modified, lines: b.lines };
      st.lines = b.lines.map(l => ({ desc: l.desc, rate: l.rate, qty: l.qty || 1 })); st.tax = b.taxPct || '0'; st.disc = +b.disc || 0;
      draw();
      return;
    }
    api('closeinfo&ck=' + encodeURIComponent(ck)).then(r => {
      if (r.info.closed) { shade.remove(); S.closed[ck] = r.info.closed; render(); return toast(cust.name + ' is already closed'); }
      st.info = r.info; st.lines = (r.info.lines || []).map(l => ({ desc: l.desc, rate: l.rate, qty: l.qty || 1 })); st.tax = r.info.tax || '0'; st.disc = +r.info.disc || 0;
      // the items put on the job come onto the bill by themselves, price empty: he types it; no price = not on the bill
      if (canEdit() && r.info.mode !== 'nobill') mat.forEach(x => { const it = byId(x.id); if (!it) return; const nm = label(it); if (st.lines.some(l => (l.desc || '').trim().toLowerCase() === nm.toLowerCase())) return;
        st.lines.push({ desc: nm, rate: '', qty: x.kept + x.van, mat: true, id: x.id }); });
      presetCache = r.presets || presetCache;
      draw();
    }).catch(e => { body.innerHTML = ''; body.append(h('div', { class: 'closewhy' }, e.message)); });
  }
  // Add work: search on top; his usual works; "Include products" adds the van stock list (with photos)
  let presetCache = null;
  function pickWork(onPick, onFree, onProduct) {
    const list = h('div');
    const search = h('input', { class: 'search wsearch', type: 'search', placeholder: 'Search', style: 'border:1px solid #c9ced8' });
    const inc = h('input', { type: 'checkbox' });
    const shade = h('div', { class: 'shade top2', style: 'z-index:27', onclick: e => { if (e.target === shade) shade.remove(); } }, h('div', { class: 'sheet' },
      h('h2', null, 'Add work'), search, h('label', { class: 'inctick' }, inc, ' Include products'), list,
      h('button', { class: 'btn light', onclick: () => { shade.remove(); onFree(); } }, '+ A line of my own'),
      h('button', { class: 'btn light', onclick: () => { shade.remove(); editWorks(); } }, 'Change this list'),
      h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel')));
    document.body.append(shade);
    const drawList = () => {
      list.innerHTML = '';
      const q = search.value.trim().toLowerCase();
      const L = ((presetCache && presetCache.list) || []).filter(w => !q || q.split(/\s+/).every(t => w.name.toLowerCase().includes(t)));
      if (!(presetCache && presetCache.list || []).length) list.append(h('div', { class: 'sub', style: 'padding:6px 0' }, presetCache && presetCache.learned ? 'Your list is empty. Add your usual works with "Change this list".' : 'Your list is not made yet.'),
        presetCache && presetCache.learned ? '' : h('button', { class: 'btn', onclick: () => { shade.remove(); learnWorks(); } }, 'Make it from my past bills'));
      else if (!L.length && !inc.checked) list.append(h('div', { class: 'sub', style: 'padding:8px 0' }, 'No work matches. Tick "Include products" to look in the van stock list too.'));
      if (inc.checked && L.length) list.append(h('div', { class: 'whead' }, 'Services'));
      L.forEach(w => list.append(h('button', { class: 'oline pickrow workrow', onclick: () => { shade.remove(); onPick(w); } }, h('span', { class: 'info' }, h('span', { class: 'pname2' }, w.name)), h('b', null, money(w.rate)))));
      if (inc.checked) {
        const P = S.items.filter(it => it.on !== false && matches(it, search.value)).slice(0, q ? 60 : 30);
        list.append(h('div', { class: 'whead' }, 'Products' + (q ? '' : ' (type to search)')));
        if (!P.length) list.append(h('div', { class: 'sub', style: 'padding:6px 0' }, 'No product matches.'));
        P.forEach(it => list.append(h('button', { class: 'oline pickrow', onclick: () => { shade.remove(); onProduct(it); } }, pickThumb(it), pickInfo(it, ' · ' + vanAll(it) + ' in van'))));
      }
    };
    search.addEventListener('input', drawList);
    inc.addEventListener('change', drawList);
    if (presetCache) drawList(); else api('presets').then(r => { presetCache = r.presets; drawList(); }).catch(e => list.append(h('div', { class: 'sub short' }, e.message)));
  }
  async function learnWorks() {
    toast('Reading your past bills in Zoho…');
    try {
      for (let i = 0; i < 20; i++) {
        const r = (await api('presetlearn', {})).learn;
        if (!r.busy) { presetCache = { list: r.list, learned: true }; toast(r.list.length + ' works found in your last ' + r.total + ' paid bills'); return editWorks(); }
        toast('Reading your past bills: ' + r.done + ' of ' + r.total);
      }
    } catch (e) { toast(e.message, null, true); }
  }
  // his list: change a name or price in place, × takes one off, + New work, Save
  function editWorks() {
    const rows = ((presetCache && presetCache.list) || []).map(w => Object.assign({}, w));
    const list = h('div');
    const draw = () => {
      list.innerHTML = '';
      rows.forEach((w, i) => {
        const n = h('input', { type: 'text', value: w.name, maxlength: '120', class: 'cdesc', placeholder: 'Work' }); n.addEventListener('input', () => { w.name = n.value; });
        const r = h('input', { type: 'text', inputmode: 'decimal', value: w.rate, class: 'crate', 'aria-label': 'Price' }); r.addEventListener('input', () => { const v = r.value.replace(/[^\d.]/g, ''); if (v !== r.value) r.value = v; w.rate = +v || 0; });
        list.append(h('div', { class: 'cline' }, h('div', { class: 'cltop' }, n, h('button', { class: 'x', 'aria-label': 'Take this work off the list', onclick: () => { rows.splice(i, 1); draw(); } }, '×')), h('div', { class: 'clbot' }, h('span', { class: 'cdollar' }, '$'), r)));
      });
    };
    draw();
    const shade = h('div', { class: 'shade top2', style: 'z-index:27' }, h('div', { class: 'sheet' },
      h('h2', null, 'Your works and prices (' + rows.length + ')'), h('p', { class: 'note' }, 'Tap a name or price to change it, × takes one off. These show under + Add on Job close.'), list,
      h('button', { class: 'smallbtn', onclick: () => { rows.push({ name: '', rate: 0 }); draw(); setTimeout(() => { const a = list.querySelectorAll('.cdesc'); a[a.length - 1].focus(); }, 30); } }, '+ New work'),
      h('div', { class: 'stick' }, h('button', { class: 'btn', onclick: async () => {
        try { const r = await api('presets', { list: rows.filter(w => (w.name || '').trim()) }); presetCache = r.presets; shade.remove(); toast('List saved (' + presetCache.list.length + ')'); }
        catch (e) { toast(e.message, null, true); }
      } }, 'Save list'), h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel'))));
    document.body.append(shade);
  }
  // Add payment on a job closed as not paid: one tap records what is still due (part payments: in Zoho)
  function addPayment(ck, name, due) {
    const shade = h('div', { class: 'shade top2', onclick: e => { if (e.target === shade) shade.remove(); } }, h('div', { class: 'sheet' },
      h('h2', null, 'Payment: ' + name), h('p', { class: 'note' }, 'Records ' + (due ? money2(due) + ', what is still due,' : 'what is still due') + ' in Zoho. A part payment or an advance: put it in Zoho, the page reads it from there.'),
      h('div', { class: 'chips2' }, ...PAY.filter(p => p[0] !== 'no').map(([v, t]) => h('button', { class: 'chip2', onclick: async e => {
        e.target.disabled = true;
        try { const r = await api('jobpay', { ck, how: v }); S.closed = r.closedAll || S.closed; if (r.closed && r.closed.invId) delete invSt[r.closed.invId]; invAt = 0; shade.remove(); render(); toast(name + ': paid ' + t.toLowerCase()); }
        catch (er) { e.target.disabled = false; toast(er.message, null, true); }
      } }, t))),
      h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel')));
    document.body.append(shade);
  }
  // Cancel from Customer jobs: asks once, says plainly whether the customer gets a message (his Dec 27 rule)
  function jobCancel(j) {
    const ck = j.ck, cust = j.cust, isBk = /^e:/.test(ck);
    const notify = h('input', { type: 'checkbox', checked: true });
    const msgBox = h('div', { class: 'cmsgprev' }, isBk ? 'Reading the message…' : '');
    const yes = h('button', { class: 'btn red' }, isBk ? 'Yes, cancel and send WhatsApp' : 'Yes, cancel the job');
    const parts = h('ul', { class: 'cparts' });
    let info = null;
    const drawMsg = () => {
      if (!isBk) return;
      yes.textContent = notify.checked && info && info.phone ? 'Yes, cancel and send WhatsApp' : 'Yes, cancel without message';
      msgBox.innerHTML = '';
      if (!info) return msgBox.append('Reading the message…');
      if (!info.phone) return msgBox.append(h('b', null, 'No phone on this booking: no message will be sent.'));
      msgBox.append(notify.checked ? h('div', null, h('b', null, 'The customer gets this WhatsApp:'), h('div', { class: 'wa' }, info.preview || '')) : h('b', null, 'No message will be sent to the customer.'));
    };
    notify.addEventListener('change', drawMsg);
    const matN = (jobAlloc().find(x => x.ck === ck) || { list: [] }).list.length;
    if (isBk) parts.append(h('li', null, 'The calendar entry stays, grey, marked CANCELLED. The time is free again.'));
    parts.append(h('li', null, matN ? 'Material kept for this job goes back into van stock; not ordered yet comes off the order.' : 'No material on this job.'));
    const invLi = h('li', null, j.cal && j.cal.inv ? 'The Zoho draft ' + j.cal.inv + ' stays as it is.' : 'Zoho is not touched.');
    parts.append(invLi);
    const shade = h('div', { class: 'shade top2', onclick: e => { if (e.target === shade) shade.remove(); } }, h('div', { class: 'sheet' },
      h('h2', null, 'Cancel ' + cust.name + '\'s job?'), h('div', { class: 'sub' }, [cust.day ? dayLabel(cust.day) : '', j.cal ? j.cal.time : '', j.cal && j.cal.job ? j.cal.job : ''].filter(Boolean).join(' · ')),
      parts, isBk ? h('label', { class: 'inctick' }, notify, ' Send WhatsApp to customer') : '', msgBox,
      h('div', { class: 'stick' }, yes, h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Keep the job'))));
    document.body.append(shade);
    if (isBk) api('cancelinfo&ck=' + encodeURIComponent(ck)).then(r => { info = r.info; if (info.inv) invLi.textContent = 'The Zoho draft ' + info.inv + ' stays as it is.'; drawMsg(); }).catch(e => { msgBox.innerHTML = ''; msgBox.append(h('span', { class: 'short' }, e.message)); });
    drawMsg();
    let busy = false;
    yes.addEventListener('click', async () => {
      if (busy || (isBk && !info)) return;
      busy = true; yes.disabled = true; yes.textContent = 'Cancelling…';
      try {
        const r = await api('jobcancel', { ck, name: cust.name, notify: isBk && notify.checked && !!info.phone });
        S.closed = r.closedAll || S.closed; if (r.order) S.order = r.order; if (r.cust) S.cust = r.cust; if (r.jobs) S.jobs = r.jobs;
        if (calJobs && j.cal) { const x = calJobs.find(y => y.ev === j.cal.ev); if (x) x.cancelled = true; }
        shade.remove(); render();
        const m = (r.cancel || {}).msg;
        toast(cust.name + ' cancelled. ' + ({ sent: 'The customer got the WhatsApp cancellation.', off: 'No message was sent to the customer.', none: '', nophone: 'No phone on the booking, no message was sent.', failed: 'The WhatsApp could not be sent: message the customer yourself.' }[m] || ''), null, m === 'failed');
      } catch (e) { busy = false; yes.disabled = false; drawMsg(); toast(e.message, null, true); }
    });
  }

  // Swipe Remove on a customer's job (Dec 31): off the job and off the order for them. Pieces already kept for
  // them go into van stock; pieces ordered for them still come, for van stock.
  function removeFromJob(j, x, it) {
    const nowL = S.order.find(l => l.id === x.id && l.ck === j.ck && l.list !== 'ordered');
    const keep = nowL ? Object.assign({}, nowL) : null;
    if (x.kept || x.ord) {
      const parts = []; if (x.kept) parts.push(x.kept + ' kept for them go into van stock'); if (x.ord) parts.push(x.ord + ' ordered for them still come, for van stock');
      if (!confirm('Take ' + label(it) + ' off ' + j.cust.name + '\'s job?\n\n' + parts.join('. ') + '.')) return;
    }
    if (S.jobs[j.ck] && S.jobs[j.ck].items) delete S.jobs[j.ck].items[x.id];
    const ops = [Object.assign({ op: 'jneed', id: x.id, qty: 0 }, custOp(j.cust))];
    if (nowL) ops.push({ op: 'del', id: x.id, ck: j.ck });
    if (x.kept) ops.push({ op: 'custback', id: x.id, ck: j.ck, qty: x.kept });
    if (x.ord) ops.push({ op: 'ordtovan', id: x.id, ck: j.ck });
    orderOps(ops, () => render()); render();
    if (x.kept || x.ord) toast(label(it) + ' taken off ' + j.cust.name + '\'s job');
    else toast(label(it) + ' taken off ' + j.cust.name + '\'s job', () => { if (!S.jobs[j.ck]) S.jobs[j.ck] = { cust: j.cust, items: {}, t: new Date().toISOString() }; S.jobs[j.ck].items[x.id] = x.need; orderOps([Object.assign({ op: 'jneed', id: x.id, qty: x.need }, custOp(j.cust))].concat(keep ? [Object.assign({ op: 'merge', id: keep.id, qty: keep.qty, list: 'now' }, custOp(keep.cust))] : []), () => render()); render(); });
  }

  // ---------- Round 3 (Dec 31): customer details, phone menu, a bill on the page ----------
  const mapUrl = a => 'https://maps.apple.com/?q=' + encodeURIComponent(a);
  // A tap on the number never calls straight away: he calls from his business line app, so Copy is there too
  function phoneMenu(phone) {
    const d = digitsOf(phone).slice(-10);
    const shade = h('div', { class: 'shade top3', onclick: e => { if (e.target === shade) shade.remove(); } });
    const item = (t, fn, href) => href ? h('a', { class: 'pmitem', href, target: href.startsWith('http') ? '_blank' : null, rel: 'noopener', onclick: () => setTimeout(() => shade.remove(), 300) }, t) : h('button', { class: 'pmitem', onclick: fn }, t);
    const copy = async () => {
      try { await navigator.clipboard.writeText(phone); toast(phone + ' copied'); }
      catch (e) { const t = h('textarea', { style: 'position:fixed;opacity:0' }); t.value = phone; document.body.append(t); t.select(); try { document.execCommand('copy'); toast(phone + ' copied'); } catch (x) { toast('Could not copy', null, true); } t.remove(); }
      shade.remove();
    };
    shade.append(h('div', { class: 'sheet pmenu' }, h('div', { class: 'pmhead' }, phone),
      item('Copy', copy), item('Call', null, 'tel:+1' + d), item('Message', null, 'sms:+1' + d), item('WhatsApp', null, 'https://wa.me/1' + d),
      navigator.share ? item('Other apps…', () => { navigator.share({ text: phone }).catch(() => {}); shade.remove(); }) : '',
      h('button', { class: 'pmitem pmcancel', onclick: () => shade.remove() }, 'Cancel')));
    document.body.append(shade);
  }
  const billLines = b => {
    const box = h('div', { class: 'billbox' });
    b.lines.forEach(l => box.append(h('div', { class: 'bline' }, h('span', { class: 'bdesc' }, (l.qty !== 1 ? l.qty + ' × ' : '') + l.desc + (l.qty !== 1 ? ' (' + money2(l.rate) + ' each)' : '')), h('b', null, money2(l.total)))));
    const row = (t, v, cls) => h('div', { class: 'csum' + (cls ? ' ' + cls : '') }, h('span', null, t), h('span', null, v));
    if (b.disc || b.tax) box.append(row('Subtotal', money2(b.sub)));
    if (b.disc) box.append(row('Discount', '−' + money2(b.disc), 'disc'));
    if (b.tax) box.append(row('HST ' + (b.taxPct === '13' ? '13%' : ''), money2(b.tax)));
    box.append(h('div', { class: 'ctotal' }, 'Total ' + money2(b.total)));
    return box;
  };
  // The bill part, one and the same wherever a bill shows (customer details, a closed job's bill)
  function billPart(b, o, closeSheet, reopen) {
    const box = h('div');
    box.append(h('div', { class: 'sub' }, [b.date ? shortDate(b.date) : '', b.num, b.status === 'draft' ? 'draft' : ''].filter(Boolean).join(' · ')));
    box.append(billLines(b));
    const full = b.bal <= 0.004 && b.status !== 'draft';
    box.append(h('div', { class: 'bpaid ' + (full ? 'paid' : 'due') }, full ? '✓ Paid in full' : b.paid > 0.004 ? money2(b.paid) + ' paid, ' + money2(b.bal) + ' due' : b.status === 'draft' ? 'Draft, not paid yet · ' + money2(b.bal) + ' due' : 'Not paid · ' + money2(b.bal) + ' due'));
    (b.payments || []).forEach(p => box.append(h('div', { class: 'sub bpay' }, [p.date ? shortDate(p.date) : '', p.mode, money2(p.amount)].filter(Boolean).join(' · '))));
    const btns = h('div', { class: 'jobbtns' });
    if (b.canEdit) btns.append(h('button', { class: 'smallbtn', onclick: () => { closeSheet(); jobClose({ ck: o.ck || 'bill:' + b.id, cust: { name: o.name || b.name, day: b.date } }, { bill: b, ck: o.ck || '', after: reopen }); } }, 'Edit'));
    else btns.append(h('a', { class: 'smallbtn', href: b.url, target: '_blank', rel: 'noopener' }, 'Open in Zoho'));
    box.append(btns);
    if (b.canEdit) box.append(h('div', { class: 'sub' }, 'Edit changes this bill in Zoho only when you press Save. Nothing goes to the customer.'));
    return box;
  }
  // A closed job's bill right here: works, discount, subtotal, HST, total, paid and due, the payments.
  // Unpaid: Edit (same screen as Job close). Paid or part paid: Open in Zoho, so the payment record isn't touched.
  function billSheet(invId, o) {
    o = o || {};
    const body = h('div', null, h('div', { class: 'sub' }, 'Reading the bill in Zoho…'));
    const shade = h('div', { class: 'shade top2', onclick: e => { if (e.target === shade) shade.remove(); } }, h('div', { class: 'sheet billsheet' }, h('h2', null, o.name || 'Bill'), body));
    document.body.append(shade);
    if (!invId) { body.innerHTML = ''; body.append(h('div', { class: 'closewhy' }, 'This job has no bill in Zoho.')); return; }
    api('billinfo&id=' + encodeURIComponent(invId)).then(r => {
      body.innerHTML = '';
      body.append(billPart(r.bill, o, () => shade.remove(), () => billSheet(invId, o)));
    }).catch(e => { body.innerHTML = ''; body.append(h('div', { class: 'closewhy' }, e.message)); });
  }
  // An address as people read it: street on the first line, city, province and postal code on the second
  function addrEl(line, small) {
    const parts = String(line || '').replace(/,?\s*Canada\s*$/i, '').split(',').map(x => x.trim()).filter(Boolean);
    let n = 1;
    if (parts.length > 2 && /^(unit|apt|apartment|suite|ste|#|basement|bsmt|upper|lower)\b/i.test(parts[0])) n = 2;
    const first = parts.slice(0, n).join(', '), rest = parts.slice(n).join(', ');
    return h('a', { class: 'caddr' + (small ? ' small' : ''), href: mapUrl(line), target: '_blank', rel: 'noopener' }, h('span', { class: 'a1' }, first || line), rest ? h('span', { class: 'a2' }, rest) : '');
  }
  // Tap on a customer's name (Upcoming, Closed, Cancelled, search): job address, the customer's own address when
  // different, phone (menu), the job's bill. A past job from Zoho with no booking: read from its bill.
  function custSheet(j, invId) {
    const isBk = /^e:/.test(j.ck || '');
    const body = h('div', null, h('div', { class: 'sub' }, isBk || invId ? 'Reading…' : ''));
    const shade = h('div', { class: 'shade top2', onclick: e => { if (e.target === shade) shade.remove(); } }, h('div', { class: 'sheet custsheet' }, h('h2', null, j.cust.name),
      h('div', { class: 'sub' }, [j.cust.day ? dayLabel(j.cust.day) : (isBk ? '' : 'No booking'), j.cal ? j.cal.time : '', j.cal && j.cal.job ? j.cal.job : ''].filter(Boolean).join(' · ')), body));
    document.body.append(shade);
    if (!isBk && !invId) { body.innerHTML = ''; body.append(h('div', { class: 'sub' }, 'A customer with no booking: no address or phone saved here.')); return; }
    api('custinfo&ck=' + encodeURIComponent(j.ck || '') + (invId ? '&inv=' + encodeURIComponent(invId) : '')).then(r => {
      const i = r.info; body.innerHTML = '';
      if (i.addr) body.append(addrEl(i.addr));
      if (i.own) body.append(h('div', { class: 'ownlab' }, 'Customer\'s address'), addrEl(i.own, true));
      if (!i.addr && !i.own) body.append(h('div', { class: 'sub' }, 'No address on file.'));
      if (i.phone) body.append(h('button', { class: 'cphone', onclick: () => phoneMenu(i.phone) }, '📞 ' + i.phone));
      if (i.inv) body.append(h('div', { class: 'whead' }, 'Bill'), billPart(i.inv, { ck: j.ck && closedOf(j.ck) ? j.ck : '', name: j.cust.name }, () => shade.remove(), () => custSheet(j, invId)));
      else body.append(h('div', { class: 'sub', style: 'margin-top:6px' }, 'No Zoho bill on this job yet.'));
    }).catch(e => { body.innerHTML = ''; body.append(h('div', { class: 'closewhy' }, e.message)); });
  }

  // ---------- Customer jobs page (Dec 30, filter Dec 31) ----------
  // Upcoming: coming jobs from the calendar (2 weeks) and customers typed by hand, past jobs not closed on top.
  // Closed: jobs closed here, bills paid in Zoho and his last 50 jobs from Zoho. Cancelled: cancelled bookings.
  // Colours: green = closed and paid, orange = closed but money due, white "Job close" = still open.
  let calJobs = null, calJobsAt = 0, calErr = '', invSt = {}, invAt = 0, pastJobs = null, pastErr = '', pastLoading = false, jobsDirty = false;
  let jf = 'up', jq = '', oldFound = {}, oldBusy = '';
  const NC_FROM = window.VAN_NC_FROM || '2026-12-31';   // "Not closed" counts from the day Job close went live; older jobs were done in Zoho
  const jobsRerender = () => {
    if (S.view !== 'jobs') return;
    const a = document.activeElement;
    if (document.querySelector('.shade, .qpop') || (a && a.tagName === 'INPUT')) { jobsDirty = true; return; }
    jobsDirty = false; const y = window.scrollY; render(); window.scrollTo(0, y);
  };
  function loadInvSt(force) {
    const ids = new Set();
    (calJobs || []).forEach(x => { if (x.invId && !x.cancelled) ids.add(x.invId); });
    Object.values(S.closed || {}).forEach(c => { if (c.state === 'done' && c.invId && !(c.paid && c.how !== 'zoho' && c.day < todayIso())) ids.add(c.invId); });
    if (!ids.size || (!force && Date.now() - invAt < 120000)) return;
    invAt = Date.now();
    api('invstatus', { ids: [...ids].slice(0, 25) }).then(r => { invSt = Object.assign({}, invSt, r.st || {}); jobsRerender(); }).catch(() => {});
  }
  function loadPast() {
    if (pastLoading) return; pastLoading = true;
    const step = n => api('pastjobs').then(r => { pastJobs = r.past.list; pastErr = ''; jobsRerender(); if (r.past.busy && n < 12) step(n + 1); else pastLoading = false; })
      .catch(e => { pastErr = e.message; pastLoading = false; jobsRerender(); });
    step(0);
  }
  // where a job stands: open / closed (paid or money due) / cancelled
  function jobState(j) {
    const c = (S.closed || {})[j.ck];
    if ((c && c.state === 'cancelled') || (j.cal && j.cal.cancelled)) return { k: 'cancelled', c };
    const inv = invSt[(c && c.invId) || (j.cal && j.cal.invId) || ''] || null;
    const zPaid = inv && inv.status === 'paid';
    if (c && c.state === 'done') return { k: 'closed', c, inv, paid: !!c.paid || zPaid, due: zPaid ? 0 : inv ? inv.balance : (c.paid ? 0 : c.total || 0) };
    if (zPaid) return { k: 'closed', zoho: true, inv, paid: true, due: 0 };
    return { k: 'open', inv };
  }
  const partText = inv => inv && inv.status !== 'draft' && inv.total - inv.balance > 0.004 && inv.balance > 0.004 ? money2(inv.total - inv.balance) + ' paid, ' + money2(inv.balance) + ' due' : '';
  const digitsOf = s => (s || '').replace(/\D/g, '');
  // one search, all three lists: a name, or the last 4 digits of the phone
  const qHit = (q, name, ph4) => { const d = digitsOf(q); if (d.length >= 4 && d === q.replace(/\s/g, '')) return !!ph4 && d.slice(-4) === ph4; return q.toLowerCase().split(/\s+/).filter(Boolean).every(t => (name || '').toLowerCase().includes(t)); };
  function jobsView() {
    const frag = document.createDocumentFragment();
    if (!calJobs || Date.now() - calJobsAt > 120000) {
      calJobsAt = Date.now();
      api('jobs&days=14&back=7').then(j => { calJobs = j.jobs || []; calErr = j.err || ''; loadInvSt(true); jobsRerender(); }).catch(e => { calJobs = calJobs || []; calErr = e.message; });
    } else loadInvSt();
    if (!pastJobs && !pastLoading && (jf === 'closed' || jq)) loadPast();
    const all = jobAlloc(), today = todayIso();
    const byCk = new Map(all.map(j => [j.ck, j]));
    // calendar jobs with nothing on them yet still show (one short line each)
    (calJobs || []).forEach(x => { const ck = 'e:' + x.ev; const known = [...byCk.values()].find(j => j.cust.ev === x.ev) || byCk.get(ck); if (known) { known.cal = x; return; } byCk.set(ck, { ck, cust: { name: x.name, day: x.day, ev: x.ev, ck }, list: [], buy: 0, cal: x, t: '' }); });
    const jobs = [...byCk.values()].sort((a, b) => ((a.cust.day || '9999').localeCompare(b.cust.day || '9999')) || ((a.cal ? tMin(a.cal.time) : 9999) - (b.cal ? tMin(b.cal.time) : 9999)) || (a.t || '').localeCompare(b.t || ''));
    jobs.forEach(j => { j.st = jobState(j); });
    const live = jobs.filter(j => j.st.k !== 'cancelled');
    const past = live.filter(j => j.cust.day && j.cust.day < today && j.list.length);
    const pastCks = new Set(past.map(j => j.ck));
    const notClosed = live.filter(j => j.cal && j.cust.day && j.cust.day < today && j.cust.day >= NC_FROM && j.st.k === 'open' && !pastCks.has(j.ck) && !j.cust.gone);
    const coming = live.filter(j => !(j.cust.day && j.cust.day < today));
    const toBuy = coming.reduce((a, j) => a + j.buy, 0);
    // ---- Closed rows: closed here, paid in Zoho, his last 50 jobs from Zoho (no bill twice) ----
    const closedRows = [], seen = new Set();
    Object.entries(S.closed || {}).forEach(([ck, c]) => { if (c.state !== 'done') return; const j = byCk.get(ck); const st = j ? j.st : jobState({ ck });
      const inv = st.inv; closedRows.push({ key: ck, ck, date: c.day || (c.at || '').slice(0, 10), name: c.name || (j && j.cust.name) || '', work: (c.lines || []).map(l => l.desc).join(' + ') || (j && j.cal && j.cal.job) || '',
        total: inv ? inv.total : c.total || 0, paid: st.paid, how: st.paid && !c.paid ? 'zoho' : c.how, due: st.due, part: partText(inv), num: c.inv || (inv && inv.number) || '', here: c, ph4: j && j.cal ? j.cal.ph4 : '', invId: c.invId || (j && j.cal && j.cal.invId) || '' });
      if (c.inv) seen.add(c.inv); });
    jobs.forEach(j => { if (j.st.k === 'closed' && j.st.zoho && !(S.closed || {})[j.ck] && (j.cust.day || '') < today) { const inv = j.st.inv;
      closedRows.push({ key: j.ck, ck: j.ck, date: j.cust.day, name: j.cust.name, work: (j.cal && j.cal.job) || '', total: inv.total, paid: true, how: 'zoho', due: 0, num: inv.number, ph4: j.cal ? j.cal.ph4 : '', invId: j.cal.invId }); seen.add(inv.number); } });
    (pastJobs || []).forEach(p => { if (seen.has(p.num)) return; seen.add(p.num);
      closedRows.push({ key: 'z' + p.id, date: p.date, name: p.name, work: p.work === null ? '…' : p.work, total: p.total, paid: p.bal <= 0.004, how: 'zoho', due: p.bal, part: p.bal > 0.004 && p.total - p.bal > 0.004 ? money2(p.total - p.bal) + ' paid, ' + money2(p.bal) + ' due' : '', num: p.num, ph4: p.ph4, zoho: true, invId: p.id }); });
    closedRows.sort((a, b) => (b.date || '').localeCompare(a.date || '') || (b.num || '').localeCompare(a.num || ''));
    // ---- Cancelled rows ----
    const cancRows = [], cseen = new Set();
    Object.entries(S.closed || {}).forEach(([ck, c]) => { if (c.state !== 'cancelled') return; cseen.add(ck); const j = byCk.get(ck);
      cancRows.push({ key: ck, date: c.day || (j && j.cust.day) || (c.at || '').slice(0, 10), name: c.name || (j && j.cust.name) || '', time: j && j.cal ? j.cal.time : '', work: j && j.cal ? j.cal.job : '', msg: c.msg, ph4: j && j.cal ? j.cal.ph4 : '' }); });
    (calJobs || []).forEach(x => { if (!x.cancelled || cseen.has('e:' + x.ev)) return; cancRows.push({ key: 'e:' + x.ev, date: x.day, name: x.name, time: x.time, work: x.job, msg: '', ph4: x.ph4 }); });
    cancRows.sort((a, b) => (b.date || '').localeCompare(a.date || ''));
    const notCnt = notClosed.length;
    // ---- top: filter and search ----
    const chip = (k, t, n) => h('button', { class: 'jfchip' + (jf === k ? ' on' : ''), 'aria-label': t + (n ? ', ' + n + ' not closed' : ''), onclick: () => { jf = k; jq = ''; oldFound = {}; render(); window.scrollTo(0, 0); } }, t, n ? h('span', { class: 'jfn' }, String(n)) : '');
    frag.append(top('Customer jobs', h('small', null, toBuy ? toBuy + ' to buy' : ''),
      h('div', { class: 'opts' }, h('span', null, jf === 'up' ? 'Next 2 weeks' : jf === 'closed' ? 'Closed jobs' : 'Cancelled'), jf === 'up' ? h('button', { class: 'scanbtn', onclick: () => pickProducts([], (ids, q) => { if (ids.length) pickCustomer(c => { addToJob(c, ids, null, q); }); }, { qty: true }) }, 'Tick products first') : '')));
    const main = h('main', { class: 'pad' });
    main.append(h('div', { class: 'jfbar' }, chip('up', 'Upcoming', notCnt), chip('closed', 'Closed'), chip('canc', 'Cancelled')));
    const sq = h('input', { class: 'search csearch', type: 'search', placeholder: 'Customer: name or last 4 digits of phone', value: jq, autocomplete: 'off', style: 'border:1px solid #c9ced8' });
    const sx = h('button', { class: 'sx', 'aria-label': 'Clear search', hidden: !jq, onclick: () => { jq = ''; oldFound = {}; render(); } }, '×');
    main.append(h('div', { class: 'sbox jsbox' }, sq, sx));
    const listBox = h('div');
    main.append(listBox);
    // a row of the Closed or Cancelled list, or a search result
    const closedRowEl = (r, tag) => {
      const cls = r.paid ? 'paid' : 'due';
      const badge = r.paid ? '✓ Paid' + (r.how && r.how !== 'zoho' ? ' ' + payName(r.how) : r.how === 'zoho' ? ' in Zoho' : '') : r.part || 'Not paid' + (r.due ? ' · ' + money2(r.due) + ' due' : '');
      const stop = fn => e => { e.stopPropagation(); fn(); };
      return h('div', { class: 'card crow2 tapbill ' + cls, 'data-key': r.key, onclick: () => billSheet(r.invId, { ck: r.here ? r.ck : '', name: r.name }) },
        h('div', { class: 'crtop' }, h('b', { class: 'crname nametap', onclick: stop(() => custSheet({ ck: /^[en]:/.test(r.key) ? r.key : '', cust: { name: r.name, day: r.date } }, r.invId)) }, r.name || 'No name'), h('b', null, money2(r.total || 0))),
        h('div', { class: 'sub' }, [r.date ? shortDate(r.date) : '', r.work].filter(Boolean).join(' · ')),
        h('div', { class: 'crbot' }, h('span', { class: 'cbadge ' + cls }, badge), h('span', { class: 'sub' }, [tag, r.num].filter(Boolean).join(' · ')),
          r.here && !r.paid ? h('button', { class: 'smallbtn', onclick: stop(() => addPayment(r.ck, r.name, r.due)) }, 'Add payment') : '',
          r.here && !r.paid ? h('button', { class: 'linkbtn', onclick: e => { e.stopPropagation(); if (!confirm('Open ' + r.name + '\'s job again on this page?\n\nZoho stays as it is: the bill and any payment are not changed.')) return; api('reopen', { ck: r.ck }).then(x => { S.closed = x.closedAll; render(); }).catch(e => toast(e.message, null, true)); } }, 'Open again') : ''));
    };
    const cancRowEl = (r, tag) => h('div', { class: 'card crow2 canc', 'data-key': r.key },
      h('div', { class: 'crtop' }, h('b', { class: 'crname nametap', onclick: () => custSheet({ ck: r.key, cust: { name: r.name, day: r.date }, cal: r.time ? { time: r.time, job: r.work } : null }) }, r.name), h('span', { class: 'cbadge canc' }, 'Cancelled')),
      h('div', { class: 'sub' }, [r.date ? dayLabel(r.date) : '', r.time, r.work].filter(Boolean).join(' · ')),
      h('div', { class: 'sub' }, [tag, { sent: 'customer got the WhatsApp', off: 'no message sent', nophone: 'no phone, no message', failed: 'WhatsApp could not be sent' }[r.msg] || ''].filter(Boolean).join(' · ')));
    // ---- the open job card (Upcoming) ----
    const jobCard = (j, ncMark) => {
      const st = j.st;
      const canClose = !j.cust.gone;
      const today1 = (j.cust.day || '') <= today || !j.cust.ev;
      const sub = [j.cal ? j.cal.time : '', j.cal && j.cal.job ? j.cal.job : '', j.cust.gone ? '⚠ not in the calendar any more' : ''].filter(Boolean).join(' · ');
      if (st.k === 'closed') {
        const c = st.c, inv = st.inv;
        const txt = c ? closeText(Object.assign({}, c, st.paid && !c.paid ? { paid: true, how: 'zoho' } : {})) : [money2(inv.total), 'paid in Zoho', inv.number].join(' · ');
        const invId = (c && c.invId) || (j.cal && j.cal.invId) || '';
        return h('div', { class: 'card jobcard closedcard tapbill ' + (st.paid ? 'paid' : 'due'), 'data-key': j.ck, onclick: e => { if (!e.target.closest('button, a')) billSheet(invId, { ck: c ? j.ck : '', name: j.cust.name }); } },
          h('div', { class: 'jobhead' }, h('div', { class: 'info' }, h('div', { class: 'name' }, h('span', { class: 'nametap', onclick: e => { e.stopPropagation(); custSheet(j); } }, j.cust.name)), h('div', { class: 'sub' }, sub)),
          h('span', { class: 'cbadge ' + (st.paid ? 'paid' : 'due') }, st.paid ? '✓ Closed · Paid' : 'Not paid')),
          h('div', { class: 'sub closedline' }, txt + (c && c.review && c.review.want ? ' · review request saved' : '') + (!st.paid && st.inv && partText(st.inv) ? ' · ' + partText(st.inv) : '')),
          j.list.length ? h('div', { class: 'sub' }, 'Material on it counts as used by itself.') : '',
          h('div', { class: 'jobbtns' }, c && !st.paid ? h('button', { class: 'smallbtn', onclick: () => addPayment(j.ck, j.cust.name, st.due) }, 'Add payment') : '',
            c && !st.paid ? h('button', { class: 'linkbtn', onclick: () => { if (!confirm('Open ' + j.cust.name + '\'s job again on this page?\n\nZoho stays as it is: the bill and any payment are not changed.')) return; api('reopen', { ck: j.ck }).then(r => { S.closed = r.closedAll; render(); }).catch(e => toast(e.message, null, true)); } }, 'Open again') : ''));
      }
      const closeB = () => h('button', { class: 'smallbtn closeb', onclick: () => jobClose(j) }, 'Job close');
      const part = partText(st.inv);
      const folded = j.list.length > 0 && foldSet('jobs').has(j.ck);
      const head = h('div', { class: 'jobhead' }, h('div', { class: 'info' + (j.list.length ? ' tap foldtap' : ''), onclick: j.list.length ? () => { const y = window.scrollY; foldFlip('jobs', j.ck); render(); window.scrollTo(0, y); } : null },
        h('div', { class: 'name' }, j.list.length ? h('span', { class: 'farrow' }, folded ? '▸' : '▾') : '', h('span', { class: 'nametap', onclick: e => { e.stopPropagation(); custSheet(j); } }, j.cust.name)),
        h('div', { class: 'sub' }, [ncMark ? '' : '', sub, folded ? j.list.length + ' product' + (j.list.length === 1 ? '' : 's') : ''].filter(Boolean).join(' · ')),
        part ? h('div', { class: 'sub partline' }, part) : ''),
        ncMark ? h('span', { class: 'cbadge nc' }, 'Not closed') : !j.list.length ? h('button', { class: 'smallbtn', onclick: () => pickProducts([], (ids, q) => addToJob(j.cust, ids, null, q), { qty: true, haveText: ' · already on this job' }) }, '+ Add')
          : h('span', { class: 'jstate ' + (j.buy ? 'short' : 'ok') }, j.buy ? j.buy + ' to buy' : '✓ Ready'));
      // swipe on the customer: exactly two buttons, Job close and Cancel
      const headW = canClose ? swipeRemove(head, [{ text: 'Job close', cls: 'green', fn: () => jobClose(j) }, { text: 'Cancel', fn: () => jobCancel(j) }]) : head;
      const cardCls = 'card jobcard' + (ncMark ? ' nccard' : '');
      if (!j.list.length) return h('div', { class: cardCls + ' empty1', 'data-key': j.ck }, headW, canClose && today1 ? h('div', { class: 'jobbtns' }, closeB()) : '');
      const box = h('div', { class: cardCls + (folded ? ' folded' : ''), 'data-key': j.ck }, headW);
      if (folded) { if (canClose && today1) box.append(h('div', { class: 'jobbtns' }, closeB())); return box; }
      j.list.forEach(x => { const it = byId(x.id);
        const q = h('input', { type: 'text', inputmode: 'numeric', pattern: '[0-9]*', class: 'oqty', value: x.need, 'aria-label': 'Needed', 'data-min': '1' });
        dblTapEdit(q);
        let t = null;
        q.addEventListener('input', () => { const dd = q.value.replace(/\D/g, ''); if (dd !== q.value) q.value = dd; const v = Math.round(+dd || 0); if (v < 1) return; clearTimeout(t); t = setTimeout(() => setNeed(j, x.id, v), 600); });
        q.addEventListener('blur', () => { if (!(Math.round(+q.value || 0) > 0)) q.value = x.need; setTimeout(() => { if (orderRenderWaiting && S.view === 'jobs' && !document.querySelector('.shade, .qpop') && !(document.activeElement && document.activeElement.classList.contains('oqty'))) { orderRenderWaiting = false; const y = window.scrollY; render(); window.scrollTo(0, y); } }, 800); });
        box.append(swipeRemove(h('div', { class: 'oline orow' + (x.buy ? ' needbuy' : ''), 'data-id': it.id }, thumbEl(it, '', () => itemSheet(it)),
          h('div', { class: 'info tap', onclick: () => itemSheet(it, { job: j }) }, h('div', { class: 'name' }, label(it)), h('div', { class: 'sub' + (x.buy ? ' short' : '') }, lineState(x))), q),
          () => removeFromJob(j, x, it)));
      });
      const btns = h('div', { class: 'jobbtns' }, canClose && today1 ? closeB() : '', h('button', { class: 'smallbtn', onclick: () => pickProducts(j.list.map(x => x.id), (ids, q) => addToJob(j.cust, ids, null, q), { qty: true, haveText: ' · already on this job' }) }, '+ Add'));
      if (j.buy) btns.append(h('button', { class: 'smallbtn addb', onclick: () => { addToOrder(j.list.filter(x => x.buy > 0).map(x => ({ id: x.id, qty: x.buy, cust: j.cust }))); toast(j.buy + ' piece' + (j.buy === 1 ? '' : 's') + ' for ' + j.cust.name + ' on the order list'); setTimeout(render, 50); } }, 'Add ' + j.buy + ' to the order'));
      box.append(btns);
      return box;
    };
    const goTo = (f, key) => { jf = f; jq = ''; oldFound = {}; render(); setTimeout(() => { const el = document.querySelector('[data-key="' + (window.CSS && CSS.escape ? CSS.escape(key) : key) + '"]'); if (el) { el.scrollIntoView({ block: 'center' }); el.classList.add('flash'); setTimeout(() => el.classList.remove('flash'), 1600); } }, 60); };
    const drawList = () => {
      listBox.innerHTML = '';
      const q = jq.trim();
      if (q) {
        // search: every list at once, each result marked with where it is
        const d = digitsOf(q), digitQ = d.length && d === q.replace(/\s/g, '');
        if (digitQ && d.length < 4) { listBox.append(h('div', { class: 'sub', style: 'padding:8px 2px' }, 'Type 4 digits of the phone, or a name.')); return; }
        const res = [];
        [...notClosed.map(j => ['Not closed', j]), ...coming.map(j => ['Upcoming', j])].forEach(([tag, j]) => { if (qHit(q, j.cust.name, j.cal && j.cal.ph4)) res.push(h('button', { class: 'card srow', onclick: () => goTo('up', j.ck) },
          h('div', { class: 'crtop' }, h('b', { class: 'nametap', onclick: e => { e.stopPropagation(); custSheet(j); } }, j.cust.name), h('span', { class: 'cbadge ' + (j.st.k === 'closed' ? (j.st.paid ? 'paid' : 'due') : 'up') }, j.st.k === 'closed' ? (j.st.paid ? '✓ Closed · Paid' : 'Not paid') : tag)),
          h('div', { class: 'sub' }, [j.cust.day ? dayLabel(j.cust.day) : 'No booking yet', j.cal ? j.cal.time : '', j.cal && j.cal.job ? j.cal.job : ''].filter(Boolean).join(' · ')))); });
        const shownUp = new Set([...notClosed, ...coming].map(j => j.ck));
        closedRows.forEach(r => { if (!shownUp.has(r.key) && qHit(q, r.name, r.ph4)) res.push(closedRowEl(r, 'Closed')); });
        cancRows.forEach(r => { if (qHit(q, r.name, r.ph4)) res.push(cancRowEl(r, '')); });
        // older customers: looked up in Zoho by the phone digits
        const old = digitQ && oldFound[d];
        if (old) old.forEach(c => { const bills = c.bills.filter(b => !seen.has(b.num)); if (!bills.length) { if (!c.bills.length) res.push(h('div', { class: 'whead' }, c.name + ' · no bills in Zoho')); return; }
          res.push(h('div', { class: 'whead' }, c.name + ' · older bills in Zoho'));
          bills.forEach(b => res.push(closedRowEl({ key: 'o' + b.id, date: b.date, name: c.name, work: b.work || '', total: b.total, paid: b.bal <= 0.004 && b.status !== 'draft', how: 'zoho', due: b.bal, invId: b.id, num: b.num + (b.status === 'draft' ? ' (draft)' : ''), part: b.bal > 0.004 && b.total - b.bal > 0.004 ? money2(b.total - b.bal) + ' paid, ' + money2(b.bal) + ' due' : '' }, 'Zoho'))); });
        if (digitQ && !oldFound[d] && oldBusy !== d) { oldBusy = d; api('custsearch&q=' + d).then(r => { oldFound[d] = r.found || []; oldBusy = ''; if (jq.trim() === q) drawList(); }).catch(() => { oldFound[d] = []; oldBusy = ''; }); }
        if (digitQ && !oldFound[d]) res.push(h('div', { class: 'sub', style: 'padding:6px 2px' }, 'Looking in Zoho too…'));
        if (pastLoading && !pastJobs) res.push(h('div', { class: 'sub', style: 'padding:6px 2px' }, 'Loading your past jobs from Zoho…'));
        if (!res.length) listBox.append(h('div', { class: 'empty' }, 'No customer found for "' + q + '".'));
        res.forEach(x => listBox.append(x));
        return;
      }
      if (jf === 'closed') {
        if (!closedRows.length) listBox.append(h('div', { class: 'empty' }, pastLoading ? 'Loading your past jobs from Zoho…' : pastErr || 'No closed jobs yet.'));
        closedRows.forEach(r => listBox.append(closedRowEl(r, r.zoho ? '' : r.here ? '' : '')));
        if (pastLoading && closedRows.length) listBox.append(h('div', { class: 'sub', style: 'padding:6px 2px' }, 'Loading more from Zoho…'));
        if (pastErr && closedRows.length) listBox.append(h('div', { class: 'sub short', style: 'padding:6px 2px' }, pastErr));
        return;
      }
      if (jf === 'canc') {
        if (!cancRows.length) listBox.append(h('div', { class: 'empty' }, 'No cancelled jobs in the last week or the next 2 weeks.'));
        cancRows.forEach(r => listBox.append(cancRowEl(r, '')));
        return;
      }
      // Upcoming. Past jobs not closed stay on top, so no bill is missed.
      if (notClosed.length) {
        listBox.append(h('div', { class: 'jdayhead nchead' }, 'Not closed yet (' + notClosed.length + ')'));
        notClosed.forEach(j => { const c = jobCard(j, true); const s = c.querySelector('.jobhead .sub'); if (s) s.textContent = dayLabel(j.cust.day) + (s.textContent ? ' · ' + s.textContent : ''); listBox.append(c); });
      }
      // after the job: one screen, one button (material)
      if (past.length) {
        const used = {};   // ck -> {id: used}
        const box = h('div', { class: 'card afterjob' }, h('div', { class: 'custhead' }, '✓ After the job (' + past.length + ')'),
          h('div', { class: 'sub' }, 'Change a number only if some was left. Do nothing and it counts as used 7 days after the job.'));
        past.forEach(j => {
          used[j.ck] = {};
          box.append(h('div', { class: 'jobsub' }, h('b', { class: 'nametap', onclick: () => custSheet(j) }, j.cust.name), ' · ' + dayLabel(j.cust.day), j.st.k === 'closed' ? h('span', { class: 'cbadge ' + (j.st.paid ? 'paid' : 'due'), style: 'margin-left:8px' }, j.st.paid ? '✓ Closed · Paid' : 'Not paid') : !j.cust.gone ? h('button', { class: 'smallbtn closeb', style: 'margin-left:8px', onclick: () => jobClose(j) }, 'Job close') : ''));
          j.list.forEach(x => { const it = byId(x.id); const had = x.kept + x.van; used[j.ck][x.id] = had;
            const q = h('input', { type: 'text', inputmode: 'numeric', pattern: '[0-9]*', class: 'oqty', value: had, 'aria-label': 'Used' });
            dblTapEdit(q);
            q.addEventListener('input', () => { const dd = q.value.replace(/\D/g, ''); if (dd !== q.value) q.value = dd; used[j.ck][x.id] = Math.min(had, Math.round(+dd || 0)); });
            box.append(h('div', { class: 'oline orow' }, thumbEl(it, '', () => itemSheet(it)), h('div', { class: 'info tap', onclick: () => itemSheet(it) }, h('div', { class: 'name' }, label(it)),
              h('div', { class: 'sub' }, had ? 'Used' + (x.buy ? ' · ' + x.buy + ' were never bought' : '') : 'Nothing was there' + (x.ord ? ' · ' + x.ord + ' still coming (goes to van stock)' : ''))), had ? q : ''));
          });
        });
        box.append(h('button', { class: 'btn', onclick: () => {
          orderOps(past.map(j => ({ op: 'jdone', ck: j.ck, used: used[j.ck] })), () => { render(); const b = lastBatches(past.length); toast('Done: ' + past.length + ' job' + (past.length === 1 ? '' : 's') + ' counted as used, leftovers in van stock', () => { orderOps(b.map(x => ({ op: 'jundo', batch: x }))); render(); }); });
        } }, 'All used (' + past.length + ' job' + (past.length === 1 ? '' : 's') + ')'));
        listBox.append(box);
      }
      if (calJobs === null) listBox.append(h('div', { class: 'sub', style: 'padding:6px 2px' }, 'Reading your calendar…'));
      if (calErr) listBox.append(h('div', { class: 'sub short', style: 'padding:6px 2px' }, calErr));
      if (!coming.length && calJobs !== null) listBox.append(h('div', { class: 'empty' }, 'No jobs in the next 2 weeks. A customer with no booking yet? Add them below.'));
      let lastDay = null;
      coming.forEach(j => {
        const d = j.cust.day || '';
        if (d !== lastDay) { listBox.append(h('div', { class: 'jdayhead' }, d ? dayLabel(d) : 'No booking yet')); lastDay = d; }
        listBox.append(jobCard(j, false));
      });
      listBox.append(h('button', { class: 'btn light', style: 'margin-top:12px', onclick: () => pickCustomer(c => pickProducts([], (ids, q) => addToJob(c, ids, null, q), { qty: true, haveText: ' · already on this job' })) }, '+ A customer with no booking'));
      // what was counted as used or given back, with Undo
      const recent = jobBatches();
      if (recent.length) {
        const det = h('details', { class: 'more usedbox' }, h('summary', null, 'Done and given back (' + recent.length + ')'));
        recent.forEach(b => det.append(h('div', { class: 'oline' }, h('div', { class: 'info' }, h('div', { class: 'name' }, b.cust.name + (b.how === 'cancel' ? ' · job off' : ' · done')),
          h('div', { class: 'sub' }, shortDate(b.at.slice(0, 10)) + (b.how === 'auto' ? ' (by itself)' : b.how === 'cancel' ? '' : ' (by you)') + (b.text ? ' · ' + b.text : ''))),
          h('button', { class: 'smallbtn', onclick: () => { orderOps([{ op: 'jundo', batch: b.batch }], () => toast('Put back: ' + b.cust.name)); render(); } }, 'Undo'))));
        listBox.append(det);
      }
    };
    let st0 = null;
    sq.addEventListener('input', () => { jq = sq.value; sx.hidden = !jq; if (jq && !pastJobs && !pastLoading) loadPast(); clearTimeout(st0); st0 = setTimeout(drawList, 200); });
    sq.addEventListener('blur', () => setTimeout(() => { if (jobsDirty && !document.querySelector('.shade') && !(document.activeElement && document.activeElement.tagName === 'INPUT')) jobsRerender(); }, 300));
    drawList();
    frag.append(main);
    return frag;
  }
  // job done / off records grouped by batch, newest first (last 14 days)
  function jobBatches() {
    const cut = new Date(Date.now() - 14 * 864e5).toISOString().slice(0, 10), m = new Map();
    ((S.cust && S.cust.used) || []).forEach(u => { if (!u.batch || u.q <= 0 || u.at.slice(0, 10) < cut) return; if (!m.has(u.batch)) m.set(u.batch, { batch: u.batch, cust: u.cust, at: u.at, how: u.how, parts: [] }); const b = m.get(u.batch); const it = u.id && byId(u.id);
      if (it) b.parts.push(u.q + ' × ' + label(it) + (u.kind === 'van' ? ' off van stock' : u.kind === 'back' ? ' back in van stock' : ' used')); });
    return [...m.values()].map(b => Object.assign(b, { text: b.parts.slice(0, 3).join(', ') + (b.parts.length > 3 ? '…' : '') })).reverse();
  }
  const lastBatches = n => { const seen = []; ((S.cust && S.cust.used) || []).slice().reverse().forEach(u => { if (u.batch && u.q > 0 && !seen.includes(u.batch) && seen.length < n) seen.push(u.batch); }); return seen; };

  // How many of a customer's pieces go (back) into van stock
  function backToVan(it, max, who, cb, afterJob) {
    const inp = h('input', { type: 'text', inputmode: 'numeric', pattern: '[0-9]*', class: 'oqty', value: max, style: 'width:90px;font-size:22px' });
    const shade = h('div', { class: 'shade top2', onclick: e => { if (e.target === shade) shade.remove(); } }, h('div', { class: 'sheet' },
      h('h2', null, (afterJob ? 'Left after the job: ' : 'Back to van: ') + label(it)),
      h('p', { class: 'note' }, max + (afterJob ? ' were used for ' : ' are kept for ') + who + '. How many go into van stock?'),
      h('div', { style: 'display:flex;justify-content:center;margin:8px 0' }, inp),
      h('button', { class: 'btn', onclick: () => {
        const q = Math.min(max, Math.round(+inp.value.replace(/\D/g, '') || 0));
        if (q < 1) return toast('Type how many', null, true);
        shade.remove(); cb(q); toast(q + ' back in van stock: ' + label(it));
      } }, 'Put in van stock'),
      h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel')));
    document.body.append(shade);
    setTimeout(() => { inp.focus(); inp.select(); }, 50);
  }
  const usedRecent = () => { const cut = new Date(Date.now() - 14 * 864e5).toISOString().slice(0, 10); return ((S.cust && S.cust.used) || []).filter(u => u.q > 0 && byId(u.id) && u.at.slice(0, 10) >= cut).slice().reverse(); };
  function undoUsedFor(ck) {
    const u = ((S.cust && S.cust.used) || []).filter(x => x.cust.ck === ck && x.how === 'hand' && x.q > 0);
    if (!u.length) return; const at = u[u.length - 1].at;
    orderOps(u.filter(x => x.at === at).map(x => ({ op: 'custundo', uid: x.uid })), () => toast('Back with ' + u[0].cust.name));
  }

  // Quantity boxes in lists (Dec 31): a tap opens a small "− n +" under the row; a tap on the number in the middle
  // opens the iPhone number keypad. Same everywhere a quantity stands in a list. (Replaces the old double tap.)
  const coarse = !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
  let qpop = null;
  const closeQpop = () => { if (!qpop) return; const p = qpop; qpop = null; p.node.remove(); p.el.classList.remove('qopen'); p.el.dispatchEvent(new Event('blur')); };
  document.addEventListener('touchstart', e => { if (qpop && !qpop.node.contains(e.target) && e.target !== qpop.el) closeQpop(); }, { passive: true, capture: true });
  document.addEventListener('mousedown', e => { if (qpop && !qpop.node.contains(e.target) && e.target !== qpop.el) closeQpop(); }, true);
  function openQ(el) {
    if (qpop && qpop.el === el) return;
    closeQpop();
    const min = el.dataset.min !== undefined ? +el.dataset.min : 0;
    const inp = h('input', { type: 'text', inputmode: 'numeric', pattern: '[0-9]*', class: 'oqty qpin', value: el.value, 'aria-label': el.getAttribute('aria-label') || 'Quantity', autocomplete: 'off' });
    const put = v => { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); };
    const step = d => { const v = Math.max(min, Math.round((+el.value || 0) + d)); inp.value = String(v); put(String(v)); };
    inp.addEventListener('focus', () => setTimeout(() => { try { inp.select(); inp.setSelectionRange(0, inp.value.length); } catch (e) {} }, 0));
    inp.addEventListener('input', () => { const d = inp.value.replace(/\D/g, ''); if (d !== inp.value) inp.value = d; put(d); });
    inp.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); closeQpop(); } });
    const node = h('div', { class: 'qpop' }, h('span', { class: 'qplabel' }, el.getAttribute('aria-label') || 'How many'),
      h('button', { type: 'button', class: 'stp', onclick: () => step(-1) }, '−'), inp, h('button', { type: 'button', class: 'stp', onclick: () => step(1) }, '+'),
      h('button', { type: 'button', class: 'qok', onclick: closeQpop }, 'OK'));
    const row = el.closest('.swwrap') || el.closest('.oline') || el.parentElement;
    row.after(node);
    el.classList.add('qopen');
    qpop = { el, node };
    setTimeout(() => { const r = node.getBoundingClientRect(), vv = window.visualViewport, H = vv ? vv.height + vv.offsetTop : innerHeight; if (r.bottom > H - 10) node.scrollIntoView({ block: 'center', behavior: 'smooth' }); }, 30);
  }
  const dblTapEdit = el => {
    el.readOnly = true; el.classList.add('qtap');
    let moved = false, x0 = 0, y0 = 0;
    el.addEventListener('touchstart', e => { const t = e.touches[0]; x0 = t.clientX; y0 = t.clientY; moved = false; }, { passive: true });
    el.addEventListener('touchmove', e => { const t = e.touches[0]; if (Math.abs(t.clientX - x0) > 8 || Math.abs(t.clientY - y0) > 8) moved = true; }, { passive: true });
    el.addEventListener('touchend', e => { if (moved) return; e.preventDefault(); e.stopPropagation(); openQ(el); });
    el.addEventListener('click', e => { e.preventDefault(); e.stopPropagation(); openQ(el); });
  };
  // "Received all" (Dec 29): every ordered product on one screen, filled with what was ordered; lower the
  // short ones, one Save. Van stock goes up, what is short keeps waiting. Undo after Save.
  function receiveAll() {
    const ord = orderedLines().map(l => ({ id: l.id, qty: l.qty, date: l.date, came: l.qty, ck: l.ck || '', cust: l.cust }));
    if (!ord.length) return toast('Nothing is waiting as Ordered');
    const list = h('div');
    const saveBtn = h('button', { class: 'btn' });
    const count = () => { const n = ord.filter(x => x.came > 0).length, pcs = ord.reduce((a, x) => a + x.came, 0), forC = ord.filter(x => x.ck).reduce((a, x) => a + x.came, 0); saveBtn.textContent = 'Save: ' + pcs + ' pieces of ' + n + ' products' + (forC === pcs && pcs ? ', all kept for customers' : forC ? ' (' + forC + ' kept for customers, ' + (pcs - forC) + ' into van stock)' : ' into van stock'); saveBtn.disabled = !pcs; };
    ord.forEach(x => {
      const it = byId(x.id);
      const q = h('input', { type: 'text', inputmode: 'numeric', pattern: '[0-9]*', class: 'oqty', value: x.came, 'aria-label': 'How many came' });
      dblTapEdit(q);
      const note = h('div', { class: 'sub' });
      const draw = () => { note.textContent = x.qty + ' ordered' + (x.ck ? ' for ' + custTag(x.cust) : '') + (x.came < x.qty ? ' · ' + (x.qty - x.came) + ' keep waiting' : '') + (x.ck ? '' : ' · Van ' + stockOf(it)); note.className = 'sub' + (x.came < x.qty ? ' short' : ''); };
      q.addEventListener('input', () => { const d = q.value.replace(/\D/g, ''); if (d !== q.value) q.value = d; x.came = Math.min(x.qty, Math.round(+d || 0)); if (+d > x.qty) toast('More than ordered? Add the extra in the product itself.'); draw(); count(); });
      const zero = h('button', { class: 'smallbtn', onclick: () => { x.came = 0; q.value = '0'; draw(); count(); } }, 'None came');
      draw();
      list.append(h('div', { class: 'oline orow' }, pickThumb(it), h('div', { class: 'info' }, h('div', { class: 'name' }, label(it)), note), q, zero));
    });
    saveBtn.addEventListener('click', async () => {
      const got = ord.filter(x => x.came > 0);
      if (!got.length) return;
      saveBtn.disabled = true; saveBtn.textContent = 'Saving…';
      shade.remove();
      await orderOps(got.map(x => Object.assign({ op: 'recv', id: x.id, qty: x.came }, x.ck ? custOp(x.cust) : {})));
      const waiting = ord.filter(x => x.came < x.qty).length;
      const forC = got.filter(x => x.ck).reduce((a, x) => a + x.came, 0);
      render();
      toast((got.reduce((a, x) => a + x.came, 0) - forC) + ' pieces in van stock' + (forC ? ', ' + forC + ' kept for customers' : '') + (waiting ? ', ' + waiting + ' product(s) still waiting' : ''), async () => {
        await orderOps(got.map(x => Object.assign({ op: 'unrecv', id: x.id, qty: x.came, date: x.date }, x.ck ? custOp(x.cust) : {})));
        render(); toast('Put back: van stock and Ordered as before');
      });
    });
    count();
    const shade = h('div', { class: 'shade full' }, h('div', { class: 'sheet' },
      h('h2', null, 'Received all'),
      h('p', { class: 'note' }, 'Each is filled with the number ordered. Change the ones that came short, then Save. A bill photo also works: use Scan bill.'),
      list,
      h('div', { class: 'stick' }, saveBtn, h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel'))));
    document.body.append(shade);
  }

  function orderView() {
    syncAuto();
    const frag = document.createDocumentFragment();
    const now = nowLines(), later = laterLines(), ordered = orderedLines(), cnow = custNow(), cmat = custMat();
    const nNow = now.length + cnow.length;
    frag.append(top('Order list', h('small', null, nNow ? nNow + ' item' + (nNow === 1 ? '' : 's') : ''),
      h('div', { class: 'opts' }, h('span', null, ordered.length ? ordered.length + ' ordered, not received' : 'Nothing waiting as Ordered'), h('button', { class: 'scanbtn', onclick: scanBill }, '📷 Scan bill'))));
    const main = h('main', { class: 'pad' });
    if (S.orderBroken) { main.append(h('div', { class: 'empty' }, 'The order list could not be read from the sheet just now. Refresh the page in a minute.')); frag.append(main); return frag; }
    const ta = h('textarea');
    const sum = h('div', { class: 'osum' });
    // the supplier gets one count per product (van and customers together), never a customer's name
    const textLines = () => { const m = new Map(); nowLines().map(l => ({ id: l.id, qty: qtyOf(l) })).concat(custNow().map(l => ({ id: l.id, qty: l.qty }))).forEach(x => m.set(x.id, (m.get(x.id) || 0) + x.qty)); return [...m].map(([id, qty]) => ({ id, qty })); };
    const refresh = () => {
      ta.value = orderText(textLines());
      const t = textLines().map(l => ({ l, it: byId(l.id) })).filter(x => x.it && x.l.qty > 0);
      const pcs = t.reduce((a, x) => a + x.l.qty, 0);
      const priced = t.filter(x => x.it.price !== null);
      const cost = priced.reduce((a, x) => a + x.l.qty * x.it.price, 0);
      const noPrice = t.filter(x => x.it.price === null);
      sum.innerHTML = '';
      sum.append(h('div', null, h('b', null, t.length + ' product' + (t.length === 1 ? '' : 's')), ' · ' + pcs + ' pieces · about ', h('b', null, '$' + cost.toFixed(2))));
      if (noPrice.length) sum.append(h('div', { class: 'nop' }, 'Price not available for ' + noPrice.length + ': ' + noPrice.slice(0, 4).map(x => label(x.it)).join(', ') + (noPrice.length > 4 ? '…' : '')));
      if (later.length) sum.append(h('div', { class: 'nop' }, 'Buy later is not counted here.'));
    };
    const low = lowStockLines().filter(l => !inOrder(l.id));
    // Search the order list by name, size or category (only hides rows, the order itself stays whole)
    const osearch = h('input', { class: 'search osearch', type: 'search', placeholder: 'Search all products: 2 90, pex tee…', value: S.orderQ || '', style: 'border:1px solid #c9ced8' });
    // Search finds ALL products (his ask, Dec 29): the ones on the list stay below (others hidden),
    // the rest show here with their numbers, a quantity and Add, so a forgotten product goes on at once.
    const hits = h('div', { class: 'ohits' });
    const drawHits = q => {
      hits.innerHTML = '';
      if (!q.trim()) return;
      const onList = S.items.filter(it => matches(it, q) && (lineOf(it.id) || onOrder(it.id))).length;
      const others = S.items.filter(it => matches(it, q) && !lineOf(it.id)).sort((a, b) => (b.on - a.on) || (minShort(b) - minShort(a)));
      if (onList) hits.append(h('div', { class: 'sub ohitnote' }, onList + ' already on the list, shown below.'));
      if (!others.length) { if (!onList) hits.append(h('div', { class: 'sub ohitnote' }, 'No product matches.')); return; }
      hits.append(h('div', { class: 'ohead' }, h('span', null, 'Other products (' + others.length + ')')));
      const box = h('div', { class: 'card' });
      others.slice(0, 25).forEach(it => {
        const short = minShort(it);
        const q2 = h('input', { type: 'text', inputmode: 'numeric', pattern: '[0-9]*', class: 'oqty', value: short > 0 ? short : 1, 'aria-label': 'Quantity to add' });
        selAll(q2); dblTapEdit(q2);
        const add = h('button', { class: 'smallbtn addb', onclick: () => {
          const v = Math.round(+q2.value.replace(/\D/g, '') || 0);
          if (v < 1) return toast('Type how many', null, true);
          if (!it.on) saveField(it, 'on', true);   // what he adds stays On
          const fc = S.forCust;
          addToOrder([fc ? { id: it.id, qty: v, cust: fc } : { id: it.id, qty: v, auto: short > 0 && v === short }]);
          add.textContent = '✓ Added'; add.disabled = true; q2.disabled = true;
          toast(label(it) + (fc ? ' added for ' + fc.name : ' added to the order' + (stoOf(it) > 0 ? ' (Buy later: some are in storage)' : '')));
        } }, 'Add');
        const sub = 'Van ' + stockOf(it) + (it.min !== null ? ' · Min ' + it.min : '') + (stoOf(it) > 0 ? ' · Storage ' + stoOf(it) : '') + (onOrder(it.id) ? ' · Ordered ' + onOrder(it.id) : '') + (it.on ? '' : ' · Off');
        box.append(h('div', { class: 'oline ohit' }, thumbEl(it, '', () => itemSheet(it)),
          h('div', { class: 'info tap', onclick: () => itemSheet(it) }, h('div', { class: 'name' }, label(it)), h('div', { class: 'sub' }, sub)),
          q2, add));
      });
      if (others.length > 25) box.append(h('div', { class: 'sub', style: 'padding:8px 0' }, 'Type more to see the rest (' + (others.length - 25) + ' more).'));
      hits.append(box);
    };
    const ox = h('button', { class: 'sx', type: 'button', 'aria-label': 'Clear search', hidden: !S.orderQ, onclick: () => { osearch.value = ''; filterRows(); osearch.focus(); } }, '×');
    const nohit = h('div', { class: 'sub', style: 'padding:10px 0', hidden: true }, 'Nothing in the order list matches.');
    const filterRows = () => {
      S.orderQ = osearch.value; ox.hidden = !osearch.value;
      let shown = 0;
      main.querySelectorAll('.orow').forEach(r => { const it = byId(r.dataset.id); const ok = !!it && matches(it, osearch.value); r.hidden = !ok; if (ok) shown++; });
      nohit.hidden = true;
      if (!osearch.value.trim() && orderRenderWaiting) { orderRenderWaiting = false; setTimeout(() => { const y = window.scrollY; render(); window.scrollTo(0, y); const n = document.querySelector('main input.osearch'); if (n && document.activeElement !== n && wasFocused) n.focus(); }, 0); return; }
      drawHits(osearch.value);
    };
    let wasFocused = false;
    osearch.addEventListener('focus', () => { wasFocused = true; });
    osearch.addEventListener('input', filterRows);
    osearch.addEventListener('blur', () => setTimeout(() => { if (orderRenderWaiting && !osearch.value.trim() && S.view === 'order' && !document.querySelector('.shade') && !(document.activeElement && document.activeElement.classList.contains('oqty'))) { orderRenderWaiting = false; const y = window.scrollY; render(); window.scrollTo(0, y); } }, 300));
    // Tapping the box selects the whole number, so a new one can be typed straight away
    // Phone: one tap or a scroll never opens the keyboard (his wish, Dec 29); a double tap does, with the whole
    // number selected. The box opens inside the second tap itself, else iPhone shows no keyboard. Mouse: one click.
    const selAll = el => { const go = () => { try { el.select(); el.setSelectionRange(0, el.value.length); } catch (e) {} }; el.addEventListener('focus', () => setTimeout(go, 0)); el.addEventListener('mouseup', e => { e.preventDefault(); go(); }); el.addEventListener('touchend', () => setTimeout(go, 0)); };
    const qtyBox = l => {
      const q = h('input', { type: 'text', inputmode: 'numeric', pattern: '[0-9]*', class: 'oqty', value: qtyOf(l), 'aria-label': 'Quantity to order' });
      selAll(q); dblTapEdit(q);
      let t = null;
      q.addEventListener('input', () => {
        const d = q.value.replace(/\D/g, ''); if (d !== q.value) q.value = d;
        const v = Math.round(+d || 0); if (v < 1) return;   // empty while typing: nothing saved yet
        l.qty = v; l.auto = false; refresh();
        clearTimeout(t); t = setTimeout(() => orderOps([{ op: 'set', id: l.id, qty: v, ck: l.ck || undefined }]), 600);
      });
      q.addEventListener('blur', () => { if (!(Math.round(+q.value || 0) > 0)) { q.value = qtyOf(l); } });
      return q;
    };
    const subOf = (it, l) => (l && l.ck ? 'For ' + l.cust.name + ' · ' + vanAll(it) + ' in van' : 'Van ' + stockOf(it)) + (it.min !== null ? ' · Need ' + it.min : '') + (stoOf(it) > 0 ? ' · Storage ' + stoOf(it) : '') + (onOrder(it.id) ? ' · Ordered ' + onOrder(it.id) : '') + (it.price !== null ? ' · $' + it.price.toFixed(2) : '');
    // one line, as he liked it (7:18 screenshot): photo, name with Van/Need, quantity, button. No red ×
    // (Remove from order is in the product popup, with Undo).
    const swipeOff = l => () => {
      const it = byId(l.id), keep = Object.assign({}, l);
      orderOps([Object.assign({ op: 'del', id: l.id }, l.ck ? { ck: l.ck } : {})]); render();
      toast(label(it) + (l.ck ? ' taken off for ' + l.cust.name : ' taken off the order list'), () => { putBack(keep); render(); });
    };
    const rowOf = (l, btn) => swipeRemove(rowOf1(l, btn), swipeOff(l));
    const rowOf1 = (l, btn) => {
      const it = byId(l.id);
      return h('div', { class: 'oline orow' + (listOf(l) === 'later' ? ' later' : '') + (l.sto && storageOn() ? ' instore' : '') + (l.ck ? ' forcust' : ''), 'data-id': it.id }, thumbEl(it, '', () => itemSheet(it)),
        h('div', { class: 'info tap', onclick: () => itemSheet(it) }, h('div', { class: 'name' }, label(it)), h('div', { class: 'sub' }, subOf(it, l)),
          l.sto && storageOn() ? h('div', { class: 'stonote' }, 'In storage') : ''),
        qtyBox(l), btn);
    };
    if (!nNow && !later.length && !ordered.length && !cmat.length) main.append(h('div', { class: 'empty' }, 'The order list is empty. Add items from a setup, or add everything that is below required.'));
    // Order for a customer (Dec 30): pick the job once, then everything added goes to that customer, not van stock
    const custBar = S.forCust
      ? h('div', { class: 'custbar' }, h('div', null, 'Adding for ', h('b', null, custTag(S.forCust)), h('div', { class: 'sub' }, 'Search and add below. It is kept for this job, not counted as van stock.')),
          h('button', { class: 'smallbtn', onclick: () => { S.forCust = null; render(); } }, 'Done'))
      : h('button', { class: 'btn light custbtn', onclick: () => pickCustomer(c => { S.forCust = c; render(); setTimeout(() => { const n = document.querySelector('main input.osearch'); if (n) n.focus(); }, 50); }) }, '👤 Order for a customer');
    main.append(custBar, h('div', { class: 'sbox', style: 'margin-bottom:10px' }, osearch, ox), nohit, hits);
    // Order now
    if (now.length) {
      const box = h('div', { class: 'card' });
      now.forEach(l => box.append(rowOf(l,
        h('button', { class: 'laterb', onclick: () => { orderOps([toLaterOp(l)]); render(); toast(label(byId(l.id)) + ' moved to Buy later', () => { orderOps([{ op: 'move', id: l.id, to: 'now' }]); render(); }); } }, h('span', { class: 'blw' }, 'Buy later'), h('span', { class: 'bls' }, 'Later')))));
      main.append(h('p', { class: 'note' }, 'Tap a product to open it. ', h('span', { class: 'onphone' }, 'Swipe it left to remove it. '), 'Same list on phone and computer.'), box);
    }
    // Order now for customers: one group per customer, the same rows
    const byCust = (arr, keyOf) => { const g = []; arr.forEach(x => { const k = keyOf(x); let e = g.find(y => y.k === k); if (!e) g.push(e = { k, list: [] }); e.list.push(x); }); return g; };
    if (cnow.length) {
      byCust(cnow, l => l.ck).forEach(g => {
        const c = g.list[0].cust, folded = foldSet('order').has(g.k);
        const box = h('div', { class: 'card custcard' }, h('div', { class: 'custhead tap foldtap', onclick: () => { const y = window.scrollY; foldFlip('order', g.k); render(); window.scrollTo(0, y); } },
          h('span', { class: 'farrow' }, folded ? '▸' : '▾'), '👤 For ' + custTag(c) + (folded ? ' · ' + g.list.length + ' product' + (g.list.length === 1 ? '' : 's') : '')));
        if (!folded) g.list.forEach(l => box.append(rowOf(l, '')));
        main.append(box);
      });
      if (!now.length) main.append(h('p', { class: 'note' }, 'Tap a product to open it.', h('span', { class: 'onphone' }, ' Swipe it left to remove it.')));
    }
    if (!nNow && (later.length || ordered.length || cmat.length)) main.append(h('div', { class: 'empty', style: 'padding:14px' }, 'Nothing to order now.'));
    refresh();
    if (low.length) main.append(h('button', { class: 'btn light', onclick: () => { const n = addToOrder(low); toast(n + ' added to the order'); render(); } }, 'Add everything below required (' + low.length + ')'));
    if (nNow) main.append(sum, h('p', { class: 'note' }, 'You can also change the text below before sending.' + (cnow.length ? ' Customer names are not in it.' : '')), ta,
      h('button', { class: 'btn green', onclick: () => { window.location.href = 'https://wa.me/?text=' + encodeURIComponent(ta.value); } }, 'Send on WhatsApp'),
      h('button', { class: 'btn light', onclick: async () => {
        try { await navigator.clipboard.writeText(ta.value); toast('Copied'); } catch (e) { ta.select(); document.execCommand('copy'); toast('Copied'); }
      } }, 'Copy text'),
      h('button', { class: 'btn', onclick: () => {
        const lines = textLines();
        if (!confirm('Mark these ' + lines.length + ' products as ordered?\n\nThey move to "Ordered, not received". When they come, tap Received (or scan the bill) and van stock goes up' + (custNow().length ? ' (what is for a customer is kept for them)' : '') + '. Buy later stays as it is.')) return;
        orderOps(nowLines().map(l => ({ op: 'ordered', id: l.id, qty: qtyOf(l) })).concat(custNow().map(l => ({ op: 'ordered', id: l.id, qty: l.qty, ck: l.ck }))), () => toast(lines.length + ' marked as ordered'));
        render();
      } }, 'Mark as ordered'),
      h('button', { class: 'btn red', onclick: () => {
        if (!confirm('Clear the Order now list?\n\nBuy later and Ordered, not received stay.')) return;
        const old = nowLines().concat(custNow()).map(l => Object.assign({}, l));
        orderOps([{ op: 'clear' }]); render();
        toast('Order now list cleared', () => { old.forEach(putBack); render(); });
      } }, 'Clear list'));
    // Buy later
    if (later.length) {
      const box = h('div', { class: 'card laterbox' });
      later.forEach(l => box.append(rowOf(l,
        h('button', { class: 'smallbtn mvbtn', onclick: () => { orderOps([{ op: 'move', id: l.id, to: 'now' }]); render(); toast(label(byId(l.id)) + ' moved to the order'); } }, 'Move to order'))));
      main.append(h('div', { class: 'ohead' }, h('span', null, '🕒 Buy later (' + later.length + ')'),
        h('button', { class: 'smallbtn', onclick: () => { orderOps([{ op: 'moveall' }]); render(); toast(later.length + ' moved to the order'); } }, 'Move all to order')),
        h('p', { class: 'note' }, 'Not in the totals or the message. Kept until you move it back.'), box);
    }
    // Ordered, not received
    if (ordered.length) {
      const box = h('div', { class: 'card' });
      ordered.forEach(l => {
        const it = byId(l.id);
        box.append(swipeRemove(h('div', { class: 'oline orow ordered', 'data-id': it.id }, thumbEl(it, '', () => itemSheet(it)),
          h('div', { class: 'info tap', onclick: () => itemSheet(it) }, h('div', { class: 'name' }, label(it)),
            h('div', { class: 'sub' }, l.qty + ' ordered' + (l.ck ? ' for ' + custTag(l.cust) : '') + (l.date ? ' on ' + l.date : '') + (l.ck ? '' : ' · Van ' + stockOf(it)))),
          h('button', { class: 'smallbtn recvb', onclick: () => receiveAsk(l) }, 'Received')), () => {
            if (!confirm('Take "' + label(it) + '"' + (l.ck ? ' for ' + l.cust.name : '') + ' off Ordered? Use this only if it is not coming. Van stock does not change.')) return;
            orderOps([Object.assign({ op: 'unorder', id: l.id }, l.ck ? { ck: l.ck } : {})]); render(); toast(label(it) + ' taken off Ordered');
          }));
      });
      main.append(h('div', { class: 'ohead' }, h('span', null, '📦 Ordered, not received (' + ordered.length + ')')),
        h('div', { class: 'recvbar' }, h('button', { class: 'btn recvall', onclick: receiveAll }, '✓ Received all'), h('button', { class: 'btn light recvscan', onclick: scanBill }, '📷 Scan bill')),
        h('p', { class: 'note' }, 'Counted as coming, so they are not added to the order again. Received (or a scanned bill) puts them in van stock' + (ordered.some(l => l.ck) ? ' (a customer\'s are kept for them)' : '') + '. Not coming? Open the product.'), box);
    }
    // what is kept for customers lives on Customer jobs (one place, same numbers)
    const jn = jobAlloc().filter(j => j.list.length).length;
    if (jn) main.append(h('button', { class: 'btn light custlink', onclick: () => go('jobs') }, '👤 Customer jobs (' + jn + '): kept, in van, to buy'));
    filterRows();
    frag.append(main);
    return frag;
  }

  // ---------- setups ----------
  function setupStatus(s) {
    let ready = 0;
    const rows = s.items.map(x => { const it = byId(x.id); const have = it && it.cur !== null ? it.cur : 0; if (have >= x.qty) ready++; return { it, need: x.qty, have }; }).filter(r => r.it);
    return { rows, ready, total: rows.length };
  }
  function setupsView() {
    const frag = document.createDocumentFragment();
    if (S.setup) {
      const s = S.setups.find(x => x.name === S.setup);
      if (!s) { S.setup = null; return setupsView(); }
      return setupDetail(s);
    }
    frag.append(top('Job setups'));
    const main = h('main', { class: 'pad' });
    if (!S.setups.length) main.append(h('div', { class: 'empty' }, 'No setups yet. Make one in ⚙ Settings → Setups.'));
    for (const s of S.setups) {
      const st = setupStatus(s);
      main.append(h('button', { class: 'card', style: 'width:100%;text-align:left', onclick: () => { S.setup = s.name; render(); } },
        h('h3', null, s.name), h('div', { class: 'sub' }, st.total ? (st.ready === st.total ? h('span', { class: 'ok' }, 'All ' + st.total + ' ready') : h('span', { class: 'short' }, st.ready + ' of ' + st.total + ' ready')) : 'No products yet')));
    }
    frag.append(main);
    return frag;
  }

  let setupSaveTimer;
  function markSetupItemsOn(setups) { setups.forEach(s => s.items.forEach(x => { const it = byId(x.id); if (it) it.on = true; })); }
  function saveSetupsSoon() {
    clearTimeout(setupSaveTimer);
    setupSaveTimer = setTimeout(async () => {
      try { await api('setups', { setups: S.setups }); toast('Saved'); } catch (e) { toast(e.message, null, true); }
    }, 900);
  }

  function setupDetail(s) {
    const frag = document.createDocumentFragment();
    frag.append(top(s.name, h('span', { class: 'hbtns' }, h('button', { class: 'jobbtn', onclick: () => jobFlow(s) }, '✓ Job done'), h('button', { class: 'back', onclick: () => { S.setup = null; S.openEdit = null; render(); } }, '‹ Back'))));
    const main = h('main', { class: 'pad flush' });
    if (s.note) main.append(h('p', { class: 'note' }, s.note));
    const entries = s.items.filter(x => byId(x.id));
    // + Add products right here on the job page (search with photos, tick many); each comes in with need 1
    const addProd = () => pickProducts(s.items.map(x => x.id), async (ids, q) => {
      if (!ids.length) return;
      const before = S.setups.map(z => ({ name: z.name, note: z.note, items: z.items.map(y => ({ id: y.id, qty: y.qty })) }));
      ids.forEach(id => { if (!s.items.some(x => x.id === id)) s.items.push({ id, qty: q[id] || 1 }); });
      render();
      try {
        await api('setups', { setups: S.setups }); markSetupItemsOn([s]);
        toast(ids.length + ' added to ' + s.name);
        render();
      } catch (e) { S.setups = before; render(); toast(e.message, null, true); }
    }, { qty: true });
    const addBtn = () => h('button', { class: 'btn light setadd', onclick: addProd }, '+ Add products to this job');
    if (!entries.length) main.append(h('div', { class: 'empty' }, 'No products in this setup yet.'), addBtn());
    const summary = h('div', { class: 'ssum' });
    const banner = h('div', { class: 'ready' });
    const addAll = h('button', { class: 'btn' });
    const shortLines = () => entries.map(x => ({ id: x.id, qty: Math.max(0, x.qty - stockOf(byId(x.id))) })).filter(l => l.qty > 0);
    const toOrder = () => shortLines().map(l => ({ id: l.id, qty: Math.max(0, l.qty - onOrder(l.id)) })).filter(l => l.qty > 0);
    const drawSummary = () => {
      const sl = shortLines();
      const ready = entries.length - sl.length;
      summary.textContent = ready + ' of ' + entries.length + ' ready' + (sl.length ? ' · ' + sl.length + ' short' : '');
      // Job call: can he go right now with what is in the van?
      banner.className = 'ready ' + (sl.length ? 'no' : 'yes');
      banner.innerHTML = '';
      if (!sl.length) banner.append(h('b', null, '✓ Ready to go'), h('div', null, 'Everything for this job is in the van.'));
      else banner.append(h('b', null, '✗ ' + sl.length + ' item' + (sl.length === 1 ? '' : 's') + ' short for this job'),
        h('ol', { class: 'shortlist' }, sl.map(l => h('li', null, label(byId(l.id)) + ': need ' + l.qty + ' more'))));
      const notAdded = toOrder().filter(l => !inOrder(l.id));
      addAll.hidden = !notAdded.length;
      addAll.textContent = 'Add all short items to the order (' + notAdded.length + ')';
    };
    addAll.addEventListener('click', () => {
      const n = addToOrder(toOrder().filter(l => !inOrder(l.id)));
      toast(n + ' added to the order list'); render();
    });
    if (entries.length) main.append(banner, summary, h('p', { class: 'note' }, 'Tap a name to change stock or need, double-tap it to rename. Red Order box = add to the order list.'));
    const list = h('div', { class: 'slist' });
    for (const x of entries) list.append(setupRow(s, x, drawSummary));
    main.append(list);
    if (entries.length) main.append(addBtn());
    main.append(addAll);
    if (nowLines().length) main.append(h('button', { class: 'btn light', onclick: () => go('order') }, 'Open the order list (' + nowLines().length + ')'));
    drawSummary();
    frag.append(main);
    return frag;
  }

  function setupRow(s, x, onChange, opt) {
    opt = opt || {};
    const it = byId(x.id);
    const haveN = h('b'), needN = h('b'), ordN = h('b'), ordLab = h('span');
    const ordBox = h('button', { class: 'nbox ord' }, ordLab, ordN);
    const nums = h('div', { class: 'nums' },
      h('div', { class: 'nbox' }, h('span', null, 'In stock'), haveN),
      ordBox);
    const needSmall = h('div', { class: 'sub' });
    const row = h('div', { class: 'srow' });
    const draw = () => {
      const have = stockOf(it), short = Math.max(0, x.qty - have), added = inOrder(it.id);
      haveN.textContent = have; needN.textContent = x.qty; ordN.textContent = short;
      ordLab.textContent = short ? (added ? '✓ Added' : 'Order') : 'Order';
      ordBox.className = 'nbox ord' + (short ? (added ? ' added' : ' short') : ' zero');
      ordBox.disabled = !short && !added;
      needSmall.textContent = 'Need ' + x.qty + (it.min !== null ? ' · Van minimum ' + it.min : '');
      row.classList.toggle('isshort', short > 0);
      if (onChange) onChange();
    };
    ordBox.addEventListener('click', () => {
      if (inOrder(it.id)) { removeFromOrder(it.id); toast('Taken off the order'); }
      else { const short = Math.max(0, x.qty - stockOf(it) - onOrder(it.id)); if (!short) return toast(onOrder(it.id) ? 'Already ordered: ' + onOrder(it.id) + ' coming' : 'Nothing short'); addToOrder([{ id: it.id, qty: short }]); toast('Added to the order list'); }
      draw();
    });
    const nameBtn = h('div', { class: 'sname', role: 'button' }, h('span', { class: 'pname' }, label(it)));
    const nameEl = nameBtn.querySelector('.pname');
    const openSheet = () => itemSheet(it, { need: { qty: x.qty, name: (s && s.name) || 'this setup', set: v => { x.qty = v; needSaved(); draw(); } }, onClose: draw });
    tapOrRename(nameBtn, nameEl, openSheet,
      () => inlineRename(nameEl, [{ v: it.size, ph: 'Size', small: true }, { v: it.fit, ph: 'Name' }], v => renameItem(it, v[0], v[1])));
    // Small edit box that opens right inside the row
    const stockIn = h('input', { type: 'number', inputmode: 'numeric', min: '0', value: it.cur === null ? '' : it.cur });
    const needIn = h('input', { type: 'number', inputmode: 'numeric', min: '1', value: x.qty });
    const setStock = v => { v = Math.max(0, Math.round(v)); stockIn.value = v; saveField(it, 'cur', v); draw(); };
    const needSaved = () => { if (!opt.draft) saveSetupsSoon(); };
    const setNeed = v => { v = Math.max(1, Math.round(v)); needIn.value = v; x.qty = v; needSaved(); draw(); };
    stockIn.addEventListener('input', () => { if (stockIn.value === '') { saveField(it, 'cur', null); draw(); } else if (+stockIn.value >= 0) { saveField(it, 'cur', Math.round(+stockIn.value)); draw(); } });
    needIn.addEventListener('input', () => { if (+needIn.value >= 1) { x.qty = Math.round(+needIn.value); needSaved(); draw(); } });
    const step = (inp, fn, d) => h('button', { class: 'stp', onclick: () => fn((+inp.value || 0) + d) }, d > 0 ? '+' : '−');
    const editor = h('div', { class: 'sedit', hidden: S.openEdit !== it.id },
      h('div', { class: 'erow' }, h('span', null, 'In the van now'), h('div', { class: 'estep' }, step(stockIn, setStock, -1), stockIn, step(stockIn, setStock, 1))),
      h('div', { class: 'erow' }, h('span', null, 'Need for this setup'), h('div', { class: 'estep' }, step(needIn, setNeed, -1), needIn, step(needIn, setNeed, 1))),
      h('button', { class: 'smallbtn done', onclick: () => { S.openEdit = null; editor.hidden = true; } }, 'Done'));
    row.append(h('div', { class: 'stop' }, thumbEl(it, 'big', openSheet), h('div', { class: 'info' }, nameBtn, needSmall), nums,
      opt.onRemove ? h('button', { class: 'x', 'aria-label': 'Take out of the setup', onclick: opt.onRemove }, '×') : ''));
    draw();
    return row;
  }

  // ---------- van check (his minimum list, counted at the van) ----------
  const CHECK_KEY = 'fpe-van-check';
  function checkView() {
    const frag = document.createDocumentFragment();
    let ticks;
    try { ticks = new Set(JSON.parse(localStorage.getItem(CHECK_KEY) || '[]')); } catch (e) { ticks = new Set(); }
    const saveTicks = () => { try { localStorage.setItem(CHECK_KEY, JSON.stringify([...ticks])); } catch (e) {} };
    frag.append(top('Van stock (minimum list)', h('button', { class: 'back', onclick: () => go('list') }, '‹ Back')));
    const main = h('main', { class: 'pad flush' });
    const secOrder = [];
    (S.check || []).forEach(c => { if (!secOrder.includes(c.section)) secOrder.push(c.section); });
    const entries = (S.check || []).map(c => ({ sec: c.section, it: byId(c.id) })).filter(e => e.it).sort((a, b) => secOrder.indexOf(a.sec) - secOrder.indexOf(b.sec));
    if (!entries.length) { main.append(h('div', { class: 'empty' }, 'The van check list is empty. Give a product a minimum and it shows here.')); frag.append(main); return frag; }
    const pieces = entries.reduce((a, e) => a + (e.it.min || 0), 0);
    const sum = h('div', { class: 'ssum' });
    const ta = h('textarea');
    const addBtn = h('button', { class: 'btn' });
    const below = () => entries.filter(e => e.it.min !== null && stockOf(e.it) < e.it.min).map(e => ({ id: e.it.id, qty: e.it.min - stockOf(e.it) }));
    const toOrder = () => entries.map(e => ({ id: e.it.id, qty: minShort(e.it), auto: true })).filter(l => l.qty > 0);
    const drawSum = () => {
      const b = below(), done = entries.filter(e => ticks.has(e.it.id)).length;
      sum.textContent = done + ' of ' + entries.length + ' checked · ' + b.length + ' below minimum';
      ta.value = b.length ? orderText(b).replace('Plumbing Material List', 'Van stock: below minimum') : 'Everything is at minimum or more.';
      const notIn = toOrder().filter(l => !inOrder(l.id));
      addBtn.hidden = !notIn.length;
      addBtn.textContent = 'Add the ' + notIn.length + ' short item' + (notIn.length === 1 ? '' : 's') + ' to the order list';
    };
    addBtn.addEventListener('click', () => { const n = addToOrder(toOrder().filter(l => !inOrder(l.id))); toast(n + ' added to the order list'); drawSum(); });
    main.append(h('p', { class: 'note' }, entries.length + ' items · minimum ' + pieces + ' pieces. Count each one in the van, fix the number with − +, then tick it.'), sum);
    let lastSec = null, box = null;
    for (const e of entries) {
      if (e.sec !== lastSec) { main.append(h('div', { class: 'chead' }, e.sec)); box = h('div', { class: 'slist' }); main.append(box); lastSec = e.sec; }
      const it = e.it;
      const inp = h('input', { type: 'number', inputmode: 'numeric', min: '0', value: it.cur === null ? '' : it.cur });
      const state = h('span', { class: 'cstate' });
      const row = h('div', { class: 'crow' });
      const tick = h('input', { type: 'checkbox', class: 'otick', checked: ticks.has(it.id) });
      const draw = () => {
        const short = it.min !== null ? Math.max(0, it.min - stockOf(it)) : 0;
        state.textContent = short ? 'Short ' + short : '✓';
        state.className = 'cstate ' + (short ? 'short' : 'ok');
        row.classList.toggle('done', tick.checked);
        row.classList.toggle('isshort', short > 0);
      };
      const set = v => { v = Math.max(0, Math.round(v)); inp.value = v; saveField(it, 'cur', v); draw(); drawSum(); };
      inp.addEventListener('input', () => { if (inp.value !== '' && +inp.value >= 0) { saveField(it, 'cur', Math.round(+inp.value)); draw(); drawSum(); } });
      tick.addEventListener('change', () => { tick.checked ? ticks.add(it.id) : ticks.delete(it.id); saveTicks(); draw(); drawSum(); });
      // compact: name on top, then "Minimum N", − count + and Short on one line under it
      row.append(tick, thumbEl(it), h('div', { class: 'cbody' },
        h('div', { class: 'info tap', onclick: () => itemSheet(it) }, h('div', { class: 'name' }, label(it))),
        h('div', { class: 'cctl' }, h('span', { class: 'sub' }, 'Min ' + fmtN(it.min)),
          h('div', { class: 'estep' }, h('button', { class: 'stp', onclick: () => set((+inp.value || 0) - 1) }, '−'), inp, h('button', { class: 'stp', onclick: () => set((+inp.value || 0) + 1) }, '+')), state)));
      draw();
      box.append(row);
    }
    main.append(h('div', { class: 'chead' }, 'Below minimum'), h('div', { style: 'padding:0 12px' }, ta,
      h('button', { class: 'btn green', onclick: () => { window.location.href = 'https://wa.me/?text=' + encodeURIComponent(ta.value); } }, 'Send on WhatsApp'),
      h('button', { class: 'btn light', onclick: async () => { try { await navigator.clipboard.writeText(ta.value); toast('Copied'); } catch (e) { ta.select(); document.execCommand('copy'); toast('Copied'); } } }, 'Copy text'),
      addBtn,
      h('button', { class: 'btn light', onclick: () => { if (!confirm('Untick everything and start a new check?')) return; ticks.clear(); saveTicks(); render(); } }, 'Start a new check (clear ticks)')));
    drawSum();
    frag.append(main);
    return frag;
  }

  // ---------- admin ----------
  function adminView() {
    const frag = document.createDocumentFragment();
    frag.append(top('⚙ Settings', h('button', { class: 'back', onclick: async () => { try { await api('logout', {}); } catch (e) {} S.view = 'login'; render(); } }, 'Log out')));
    const main = h('main', { class: 'pad' });
    main.append(h('div', { class: 'tabs' },
      h('button', { class: S.adminTab === 'products' ? 'on' : '', onclick: () => { S.adminTab = 'products'; S.editSetup = null; S.q = ''; render(); } }, 'Products'),
      h('button', { class: S.adminTab === 'setups' ? 'on' : '', onclick: () => { S.adminTab = 'setups'; render(); } }, 'Setups'),
      h('button', { class: S.adminTab === 'bills' ? 'on' : '', onclick: () => { S.adminTab = 'bills'; S.editSetup = null; render(); } }, 'Bills'),
      h('button', { class: S.adminTab === 'jobs' ? 'on' : '', onclick: () => { S.adminTab = 'jobs'; S.editSetup = null; render(); } }, 'Jobs')));
    if (S.adminTab === 'products') main.append(adminProducts()); else if (S.adminTab === 'bills') main.append(adminBills()); else if (S.adminTab === 'jobs') main.append(adminJobs()); else main.append(adminSetups());
    frag.append(main);
    return frag;
  }

  // Storage on/off (Dec 31): same on every phone and computer
  function storageSwitch() {
    const sw = h('input', { type: 'checkbox', checked: storageOn() });
    sw.addEventListener('change', async () => {
      try { const j = await api('ui', { storage: sw.checked }); S.ui = j.ui; render(); toast(sw.checked ? 'Storage is back everywhere' : 'Storage hidden everywhere (the numbers are kept)'); }
      catch (e) { toast(e.message, null, true); sw.checked = !sw.checked; }
    });
    return h('label', { class: 'card', style: 'display:flex;align-items:center;justify-content:space-between;gap:10px' },
      h('span', null, h('b', null, 'Storage'), h('div', { class: 'sub' }, sw.checked ? 'On: storage shows next to van stock.' : 'Off: only the van shows and counts. Storage numbers are kept for when you turn it On.')),
      h('span', { class: 'switch' }, sw, h('span')));
  }
  function adminProducts() {
    const wrap = h('div');
    wrap.append(storageSwitch());
    const list = h('div');
    const head = h('div', { class: 'asort' });
    const search = searchBox('Search all products', () => draw(), 'border:1px solid #c9ced8');
    if (!S.asort) S.asort = { k: '', dir: 1 };
    const cmp = (a, b) => {
      const k = S.asort.k, d = S.asort.dir;
      if (!k) return 0;
      if (k === 'name') return d * label(a).localeCompare(label(b), undefined, { numeric: true });
      const x = a[k], y = b[k];
      if (x === null && y === null) return 0; if (x === null) return 1; if (y === null) return -1;
      return d * (x - y);
    };
    const drawHead = () => {
      head.innerHTML = '';
      const sb = (k, t) => h('button', { class: 'sbtn' + (S.asort.k === k ? ' on' : ''), onclick: () => { S.asort = S.asort.k === k ? { k, dir: -S.asort.dir } : { k, dir: 1 }; drawHead(); draw(); } }, t + (S.asort.k === k ? (S.asort.dir > 0 ? ' ▲' : ' ▼') : ''));
      head.append(h('span', { class: 'slab' }, 'Sort:'), sb('name', 'Name'), sb('min', 'Need'), sb('price', 'Price'),
        h('label', { class: 'onfirst' }, h('input', { type: 'checkbox', checked: !!S.onFirst, onchange: e => { S.onFirst = e.target.checked; draw(); } }), 'On on top, Off at the bottom'));
    };
    const draw = () => {
      list.innerHTML = '';
      const items = S.items.filter(it => matches(it, S.q));
      items.sort((a, b) => (S.onFirst ? (b.on ? 1 : 0) - (a.on ? 1 : 0) : 0) || cmp(a, b));
      for (const it of items.slice(0, 300)) {
        const sw = h('label', { class: 'switch' }, h('input', { type: 'checkbox', checked: it.on, onchange: e => { saveField(it, 'on', e.target.checked, !e.target.checked); r.classList.toggle('ison', e.target.checked); r.querySelector('.onstate').textContent = e.target.checked ? 'On' : 'Off'; } }), h('span'));
        const num = (field, step) => {
          const i = h('input', { type: 'number', inputmode: 'decimal', min: '0', step, value: it[field] === null ? '' : it[field] });
          i.addEventListener('change', () => { const v = i.value === '' ? null : (field === 'price' ? Math.round(+i.value * 100) / 100 : Math.round(+i.value)); if (v === null || v >= 0) saveField(it, field, v); });
          return i;
        };
        const r = h('div', { class: 'arow' + (it.on ? ' ison' : ''), 'data-q': it.id }, sw, thumbEl(it),
          h('div', { class: 'info tap', title: 'Open the product', onclick: () => itemSheet(it) }, label(it), h('div', { class: 'onstate' }, it.on ? 'On' : 'Off')),
          h('div', null, num('min', '1'), h('div', { class: 'lab' }, 'Need')),
          h('div', null, num('price', '0.01'), h('div', { class: 'lab' }, 'Price $')));
        addSwipe(r, it, draw);
        list.append(r);
      }
    };
    drawHead(); draw();
    wrap.append(addForm(), search, head, h('p', { class: 'note' }, h('span', { class: 'onphone' }, 'Swipe a row right to turn it On, left to turn it Off. '), h('span', { class: 'ondesk' }, 'Switch = On (shows in the van list). '), 'Tap a product to open it. Tap a picture to add a photo.'), list);
    return wrap;
  }
  function addForm(o) {
    o = o || {};
    const cats = [...new Set(S.items.map(i => i.cat))];
    const cat = h('select', null, cats.map(c => h('option', { selected: c === o.cat }, c)), h('option', { value: '__new' }, 'New category…'));
    const newCat = h('input', { placeholder: 'New category name', hidden: true });
    cat.addEventListener('change', () => { newCat.hidden = cat.value !== '__new'; });
    const size = h('input', { placeholder: 'Size, e.g. 2" or 3" × 2" (can be empty)', value: o.size || '' });
    const fit = h('input', { placeholder: 'Fitting / item, e.g. 90°', value: o.fit || '' });
    const min = h('input', { type: 'number', inputmode: 'numeric', placeholder: 'Required (optional)' });
    const price = h('input', { type: 'number', inputmode: 'decimal', step: '0.01', placeholder: 'Supplier price (optional)' });
    // Photo for the new product (optional), with a preview
    let photoFile = null;
    const pv = h('span', { class: 'thumb pthumb' }, h('span', { class: 'cam' }, '📷'), 'No photo');
    const file = h('input', { type: 'file', accept: 'image/*', hidden: true });
    file.addEventListener('change', () => {
      const f = file.files[0]; if (!f) return;
      photoFile = f; pv.innerHTML = ''; pv.append(h('img', { src: URL.createObjectURL(f), alt: '' }));
      pbtn.textContent = 'Change photo';
    });
    const pbtn = h('button', { class: 'smallbtn', type: 'button', onclick: () => file.click() }, 'Add a photo');
    const photoRow = h('div', { class: 'addphoto' }, pv, h('div', null, pbtn, h('div', { class: 'sub' }, 'Optional. You can add it later too.')), file);
    dropPhoto(photoRow, null, null, f => { photoFile = f; pv.innerHTML = ''; pv.append(h('img', { src: URL.createObjectURL(f), alt: '' })); pbtn.textContent = 'Change photo'; });
    // Products already in the list with a similar name, with their photos (so nothing is added twice)
    const sim = h('div', { class: 'simlist' });
    const drawSim = () => {
      sim.innerHTML = '';
      const words = (fit.value + ' ' + size.value).toLowerCase().replace(/["”]/g, '').split(/[^a-z0-9/.-]+/).filter(w => w.length > 1);
      if (!words.length) return;
      const c = cat.value === '__new' ? '' : cat.value;
      const score = it => { const hay = (it.size + ' ' + it.fit).toLowerCase().replace(/["”]/g, ''); return words.filter(w => hay.includes(w)).length + (it.cat === c ? 0.5 : 0); };
      const found = S.items.map(it => ({ it, n: score(it) })).filter(x => x.n >= Math.min(2, words.length)).sort((a, b) => b.n - a.n).slice(0, 6);
      if (!found.length) return;
      sim.append(h('div', { class: 'simhead' }, 'Already in the list (tap to open):'));
      found.forEach(({ it }) => sim.append(h('button', { class: 'oline pickrow', type: 'button', onclick: () => itemSheet(it) }, pickThumb(it), pickInfo(it))));
    };
    let simT = null;
    [fit, size].forEach(x => x.addEventListener('input', () => { clearTimeout(simT); simT = setTimeout(drawSim, 250); }));
    cat.addEventListener('change', drawSim);
    const body = h('div', { class: 'addform', hidden: !o.open }, cat, newCat, size, fit, sim, min, price, photoRow,
      h('button', { class: 'btn', onclick: async () => {
        const c = cat.value === '__new' ? newCat.value.trim() : cat.value;
        try {
          const j = await api('add', { cat: c, size: size.value.trim(), fit: fit.value.trim(), min: min.value, price: price.value, sub: o.sub || '' });
          await load();
          const added = (j && j.id && byId(j.id)) || S.items.find(it => it.cat === c && it.fit === fit.value.trim() && it.size === sizeFix(size.value));
          if (photoFile && added) {
            try { await uploadPhoto(added, photoFile); toast('Product added with its photo, turned On'); }
            catch (e) { toast('Product added, but the photo did not save: ' + e.message, null, true); }
          } else toast('Product added and turned On');
          if (o.done) o.done(); render();
        } catch (e) { toast(e.message, null, true); }
      } }, 'Add product'));
    if (o.fit || o.size) setTimeout(drawSim, 0);
    if (o.open) return body;
    return h('div', { class: 'card' }, h('button', { class: 'btn light', style: 'margin-top:0', onclick: () => { body.hidden = !body.hidden; } }, '+ Add a new product'), body);
  }

  function adminSetups() {
    const wrap = h('div');
    if (S.editSetup) return setupEditor();
    const sw = h('input', { type: 'checkbox', checked: !!(S.ui && S.ui.setupsBtn) });
    sw.addEventListener('change', async () => { try { const j = await api('ui', { setupsBtn: sw.checked }); S.ui = j.ui; render(); toast(sw.checked ? 'Job setups button is back at the bottom' : 'Job setups button hidden (nothing deleted)'); } catch (e) { toast(e.message, null, true); sw.checked = !sw.checked; } });
    wrap.append(h('label', { class: 'card', style: 'display:flex;align-items:center;justify-content:space-between;gap:10px' }, h('span', null, h('b', null, 'Job setups button at the bottom'), h('div', { class: 'sub' }, 'Off: Customer jobs is there instead. Your setups stay here.')), h('span', { class: 'switch' }, sw, h('span'))));
    wrap.append(h('button', { class: 'btn', style: 'margin:0 0 10px', onclick: () => { S.editSetup = { name: '', note: '', items: [], isNew: true }; render(); } }, '+ New setup'));
    for (const s of S.setups) {
      wrap.append(h('div', { class: 'card' }, h('h3', null, s.name), h('div', { class: 'sub' }, s.items.length + ' product(s)'),
        h('div', { style: 'display:flex;gap:8px;margin-top:8px' },
          h('button', { class: 'smallbtn', onclick: () => { S.editSetup = { name: s.name, oldName: s.name, note: s.note, items: s.items.map(x => ({ id: x.id, qty: x.qty })) }; render(); } }, 'Edit'),
          h('button', { class: 'smallbtn', style: 'color:#c62828', onclick: async () => {
            if (!confirm('Delete the setup "' + s.name + '"? Products stay in the list.')) return;
            const all = S.setups.filter(x => x !== s);
            try { await api('setups', { setups: all }); S.setups = all; toast('Setup deleted'); render(); } catch (e) { toast(e.message, null, true); }
          } }, 'Delete'))));
    }
    return wrap;
  }

  function setupEditor() {
    const e = S.editSetup;
    const wrap = h('div');
    const name = h('input', { class: 'search', style: 'border:1px solid #c9ced8', placeholder: 'Setup name, e.g. Bathroom rough-in', value: e.name });
    name.addEventListener('input', () => { e.name = name.value; });
    const note = h('textarea', { placeholder: 'Note (optional)', style: 'min-height:70px;margin-top:8px' }); note.value = e.note || '';
    note.addEventListener('input', () => { e.note = note.value; });
    const box = h('div', { class: 'slist', style: 'margin:10px -12px 0' });
    e.items.forEach((x, idx) => {
      if (!byId(x.id)) return;
      box.append(setupRow(null, x, null, { draft: true, onRemove: () => { e.items.splice(idx, 1); render(); } }));
    });
    if (!e.items.length) box.append(h('div', { class: 'sub', style: 'padding:10px 12px' }, 'No products yet. Tap + Add products.'));
    else box.prepend(h('p', { class: 'note', style: 'margin:8px 12px' }, 'Tap a name to set van stock and need. Stock saves right away; need saves when you tap Save setup.'));
    wrap.append(name, note, box,
      h('button', { class: 'btn light', onclick: () => pickProducts(e.items.map(x => x.id), (ids, q) => { ids.forEach(id => { if (!e.items.find(x => x.id === id)) e.items.push({ id, qty: q[id] || 1 }); }); render(); }, { qty: true }) }, '+ Add products'),
      h('button', { class: 'btn', onclick: async () => {
        const nm = (e.name || '').trim();
        if (!nm) return toast('Give the setup a name', null, true);
        if (S.setups.some(s => s.name === nm && s.name !== e.oldName)) return toast('A setup with that name already exists', null, true);
        const one = { name: nm, note: e.note || '', items: e.items };
        const all = e.isNew ? S.setups.concat([one]) : S.setups.map(s => s.name === e.oldName ? one : s);
        try { await api('setups', { setups: all }); S.setups = all; markSetupItemsOn(all); S.editSetup = null; toast('Setup saved'); render(); } catch (err) { toast(err.message, null, true); }
      } }, 'Save setup'),
      h('button', { class: 'btn light', onclick: () => { S.editSetup = null; render(); } }, 'Cancel'));
    return wrap;
  }

  // opt.qty (Dec 31): a ticked row asks how many right there (− 1 +); cb gets the ids and {id: how many}
  function pickProducts(already, cb, opt) {
    opt = opt || {};
    const chosen = new Set(), qty = {};
    const list = h('div');
    const search = h('input', { class: 'search', type: 'search', placeholder: 'Search, then tick as many as you want', style: 'border:1px solid #c9ced8' });
    const addBtn = h('button', { class: 'btn', onclick: () => { shade.remove(); const ids = [...chosen]; const q = {}; ids.forEach(id => { q[id] = qty[id] || 1; }); cb(ids, q); } }, 'Add 0 products');
    const count = () => { const pcs = [...chosen].reduce((a, id) => a + (qty[id] || 1), 0); addBtn.textContent = 'Add ' + chosen.size + ' product' + (chosen.size === 1 ? '' : 's') + (opt.qty && pcs > chosen.size ? ' (' + pcs + ' pieces)' : ''); addBtn.disabled = !chosen.size; };
    const qtyStep = id => {
      const q = h('input', { type: 'text', inputmode: 'numeric', pattern: '[0-9]*', class: 'oqty', value: qty[id] || 1, 'aria-label': 'How many' });
      const setQ = v => { v = Math.max(1, Math.min(999, Math.round(v) || 1)); qty[id] = v; q.value = v; count(); };
      q.addEventListener('input', () => { const d = q.value.replace(/\D/g, ''); if (d !== q.value) q.value = d; if (+d >= 1) { qty[id] = Math.min(999, Math.round(+d)); count(); } });
      q.addEventListener('blur', () => setQ(+q.value || 1));
      q.addEventListener('focus', () => setTimeout(() => { try { q.select(); } catch (e) {} }, 0));
      const btn = (t, d) => h('button', { type: 'button', class: 'stp', onclick: e => { e.preventDefault(); e.stopPropagation(); setQ((qty[id] || 1) + d); } }, t);
      const w = h('div', { class: 'estep pickqty', onclick: e => e.stopPropagation() }, btn('−', -1), q, btn('+', 1));
      return w;
    };
    const draw = () => {
      list.innerHTML = '';
      const found = S.items.filter(it => matches(it, search.value)).slice(0, 120);
      if (!found.length) list.append(h('div', { class: 'sub', style: 'padding:10px 0' }, 'Nothing matches.'));
      found.forEach(it => {
        const have = already.includes(it.id);
        const box = h('input', { type: 'checkbox', checked: have || chosen.has(it.id), disabled: have, style: 'width:22px;height:22px;flex:none' });
        const slot = h('span', { class: 'qslot' });
        const showQ = () => { slot.innerHTML = ''; if (opt.qty && chosen.has(it.id)) slot.append(qtyStep(it.id)); };
        box.addEventListener('change', () => { box.checked ? chosen.add(it.id) : chosen.delete(it.id); showQ(); count(); });
        const row = h('label', { class: 'oline pickrow' + (opt.qty ? ' withq' : ''), style: 'cursor:pointer' }, box, pickThumb(it), pickInfo(it, (opt.qty ? ' · ' + vanAll(it) + ' in van' : '') + (have ? (opt.haveText || ' · already in setup') : '')), slot);
        // a tap on the − / + / number never ticks or unticks the row
        row.addEventListener('click', e => { if (e.target.closest && e.target.closest('.pickqty')) e.preventDefault(); });
        showQ();
        list.append(row);
      });
    };
    search.addEventListener('input', draw);
    const shade = h('div', { class: 'shade', onclick: ev => { if (ev.target === shade) shade.remove(); } },
      h('div', { class: 'sheet' }, h('h2', null, opt.title || 'Add products'), h('p', { class: 'note' }, opt.qty ? 'Tick a product, then set how many on its row. Ticks stay when you search again.' : 'Ticks stay when you search again.'), search, list,
        h('div', { style: 'position:sticky;bottom:-18px;background:#fff;padding-bottom:6px' }, addBtn, h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel'))));
    document.body.append(shade);
    draw(); count(); search.focus();
  }

  // ---------- supplier bill (photo -> stock) ----------
  // Text reading runs on the phone with Tesseract (free, open source, no account or key). Nothing is added until he confirms.
  const OCR = window.VAN_OCR || {
    script: 'https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist/tesseract.min.js',
    workerPath: 'https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist/worker.min.js',
    corePath: 'https://cdn.jsdelivr.net/npm/tesseract.js-core@5.1.1',
    langPath: 'https://cdn.jsdelivr.net/npm/@tesseract.js-data/eng@1.0.0/4.0.0_best_int',
  };
  function loadScript(src) {
    if (window.Tesseract) return Promise.resolve();
    return new Promise((ok, bad) => { const sc = document.createElement('script'); sc.src = src; sc.onload = ok; sc.onerror = () => bad(new Error("Couldn't load the bill reader. Check the internet and try again.")); document.head.append(sc); });
  }
  function billCanvas(img) {
    const w = Math.min(img.width, 1600), r = w / img.width;
    const c = document.createElement('canvas');
    c.width = Math.round(img.width * r); c.height = Math.round(img.height * r);
    const g = c.getContext('2d');
    g.drawImage(img, 0, 0, c.width, c.height);
    const d = g.getImageData(0, 0, c.width, c.height), p = d.data;
    let lo = 255, hi = 0;
    for (let i = 0; i < p.length; i += 4) { const v = p[i] * 0.3 + p[i + 1] * 0.59 + p[i + 2] * 0.11; p[i] = v; if (v < lo) lo = v; if (v > hi) hi = v; }
    const span = Math.max(1, hi - lo);
    for (let i = 0; i < p.length; i += 4) { const v = Math.max(0, Math.min(255, (p[i] - lo) * 255 / span)); p[i] = p[i + 1] = p[i + 2] = v; }
    g.putImageData(d, 0, 0);
    return c;
  }
  async function readBillText(img, progress) {
    await loadScript(OCR.script);
    const worker = await window.Tesseract.createWorker('eng', 1, {
      workerPath: OCR.workerPath, corePath: OCR.corePath, langPath: OCR.langPath,
      logger: m => { if (m.status === 'recognizing text') progress(Math.round(m.progress * 100)); },
    });
    try {
      await worker.setParameters({ tessedit_pageseg_mode: '6', preserve_interword_spaces: '1' });
      const r = await worker.recognize(billCanvas(img));
      return r.data.text || '';
    } finally { worker.terminate(); }
  }

  const round2 = n => Math.round(n * 100) / 100;
  const MONEY = /-?\$?\s?(\d{1,5}[.,]\d{2})(?![\d])/g;
  function parseBill(text) {
    const res = { lines: [], subtotal: null, tax: 0, total: null, date: '', supplier: '', ref: '', count: null };
    const taxSeen = [];   // amounts on lines like "RECEIPT + $39.99": the tax when nothing else names it
    const known = [['home depot', 'Home Depot'], ['lowe', "Lowe's"], ['aar', 'AAR Plumbing'], ['rona', 'RONA'], ['emco', 'EMCO'], ['wolseley', 'Wolseley'], ['ferguson', 'Ferguson'], ['noble', 'Noble'], ['canadian tire', 'Canadian Tire'], ['home hardware', 'Home Hardware']];
    const low = text.toLowerCase();
    for (const [k, v] of known) if (low.includes(k)) { res.supplier = v; break; }
    let prevItem = false, ended = false;
    for (const raw of text.split(/\n/)) {
      const l = raw.replace(/[|]/g, ' ').replace(/\s+/g, ' ').trim();
      if (!l) continue;
      const wasItem = prevItem; prevItem = false;
      if (!res.ref) {   // the bill's own number, so the same paper bill is never added twice
        const rm = l.match(/(?:invoice|inv|receipt|trans(?:action)?|ticket|bill|slip)\s*(?:no\.?|num(?:ber)?|#)?\s*[:#]?\s*#?\s*([A-Z]?\d{4,10})\b/i) || l.match(/^#\s?(\d{5,10})\b/);
        if (rm) res.ref = rm[1];
      }
      if (!res.supplier && /[a-z]{3}/i.test(l) && !/\d{3}/.test(l)) res.supplier = l.slice(0, 40);
      // the bill's own count of items, when it prints one ("Total items: 25", "Items sold 25")
      if (res.count === null && !/\$|\d[.,]\d{2}/.test(l)) { const cm = l.match(/\b(?:total\s+|no\.?\s*of\s+|#\s*of\s+)?(?:items?|units?|pieces|pcs)(?:\s+(?:sold|count|purchased))?\s*[:#=]?\s*(\d{1,4})\s*$/i); if (cm) res.count = +cm[1]; }
      if (!res.date) {
        let m = l.match(/\b(20\d\d)[-\/.](\d{1,2})[-\/.](\d{1,2})\b/);
        if (m) res.date = m[1] + '-' + m[2].padStart(2, '0') + '-' + m[3].padStart(2, '0');
        else if ((m = l.match(/\b(\d{1,2})[\/-](\d{1,2})[\/-](\d{2,4})\b/))) {
          const y = m[3].length === 2 ? '20' + m[3] : m[3];
          let a = +m[1], b = +m[2];             // Canada: usually MM/DD; if the first number is over 12 it is the day
          if (a > 12) [a, b] = [b, a];
          if (a >= 1 && a <= 12 && b >= 1 && b <= 31) res.date = y + '-' + String(a).padStart(2, '0') + '-' + String(b).padStart(2, '0');
        }
      }
      // a percent (AAR's "11.47%Customer" discount note) is never a price
      const money = [...l.replace(/\d+(?:[.,]\d+)?\s*%/g, ' ').matchAll(MONEY)].map(m => +m[1].replace(',', '.'));
      // AAR prints a second line under each item (more of the name, "PER PC", "11.5%Customer"): add the name part to the item above
      if (!money.length && wasItem && !ended && res.lines.length) {
        const more = l.replace(/\d+(?:[.,]\d+)?\s*%\s*customer/ig, ' ').replace(/\bper\s*pc\b/ig, ' ').replace(/\s+/g, ' ').trim();
        if (/[a-z]{2}/i.test(more)) res.lines[res.lines.length - 1].text = (res.lines[res.lines.length - 1].text + ' ' + more).trim().slice(0, 80);
        continue;
      }
      if (/sub\s*-?\s*tot/i.test(l)) { ended = true; if (money.length) res.subtotal = money[money.length - 1]; continue; }
      if (/\b(hst|gst|pst|qst|tax)\b/i.test(l)) { ended = true; if (money.length) res.tax = round2(res.tax + money[money.length - 1]); continue; }
      if (/discount/i.test(l)) continue;
      if ((/\btotal\b/i.test(l) && money.length === 1) || /amount due|balance due/i.test(l)) { ended = true; if (money.length && res.total === null) res.total = money[money.length - 1]; continue; }
      if (/change\s*(?:due|given)|amount\s*tendered|tendered|sales\s*discount|past\s*due/i.test(l)) continue;
      if (/\bvisa\b|master\s*card|\bdebit\b|interac|change due|\bcash\b|tender|approv|auth|\bcard\b|you saved|savings|points|rewards|account #/i.test(l)) continue;
      const firstMoney = l.search(/-?\$?\s?\d{1,5}[.,]\d{2}(?!\d)/);
      let desc = firstMoney > 0 ? l.slice(0, firstMoney).trim() : '';
      // a receipt or tax word with an amount ("RECEIPT + $39.99") is never a product
      if (/receipt|sales\s*ta|\+\s*$/i.test(desc) && money.length) { taxSeen.push(money[money.length - 1]); continue; }
      // the column heading ("Item Name Qty Price") can run into the first item's line: take its words out
      let hdr = false;
      const noHead = desc.replace(/\b(?:item\s*name|item|name|description|qty|quantity|ext\.?\s*price|extprice|price|pri|ext|amount|unit|each)\b/ig, ' ').replace(/\s+/g, ' ').trim();
      if (noHead !== desc && !/[a-z]{3}/i.test(noHead)) { hdr = true; desc = noHead; }
      // "2 @ 1.24" on its own line belongs to the line above
      const at = l.match(/^(\d{1,4})\s*[@x×]\s*\$?(\d{1,5}[.,]\d{2})/i);
      if (at && (!desc || /^\d{1,4}\s*[@x×]$/i.test(desc)) && res.lines.length) {
        const prev = res.lines[res.lines.length - 1];
        prev.qty = +at[1]; prev.price = +at[2].replace(',', '.');
        continue;
      }
      if (!money.length || (!hdr && desc.replace(/[^a-z]/gi, '').length < 2)) continue;
      const lineTotal = money[money.length - 1];
      if (lineTotal <= 0) continue;
      let unit = money.length > 1 ? money[money.length - 2] : null, qty = null;
      const qm = desc.match(/(?:^|\s)(\d{1,4})\s*(?:@|x\b|×|ea\b|pcs?\b)/i);
      if (qm) qty = +qm[1];
      const tq = desc.match(/\s(\d{1,4})$/);
      if (!qty && tq && unit && Math.abs(+tq[1] * unit - lineTotal) <= 0.03 + +tq[1] * 0.006) { qty = +tq[1]; unit = lineTotal / qty; desc = desc.slice(0, -tq[0].length); }
      else if (!qty && tq && !unit && +tq[1] === 1) desc = desc.slice(0, -tq[0].length);
      if (!qty && unit) { const q = lineTotal / unit; if (q >= 1 && q < 10000 && Math.abs(q - Math.round(q)) < 0.02) qty = Math.round(q); }
      if (!qty) qty = 1;
      if (!unit || Math.abs(unit * qty - lineTotal) > 0.05) unit = lineTotal / qty;
      // wholesale bills start lines with "ordered shipped": drop those numbers when they equal the qty
      desc = desc.replace(new RegExp('^(?:' + qty + '\\s+){1,2}'), '');
      const sku = (desc.match(/\b\d{6,}\b/) || [''])[0];
      desc = desc.replace(/\s+\d{1,4}$/, (m) => (+m.trim() === qty ? '' : m));
      prevItem = true;
      res.lines.push({ text: desc.replace(/\s*<[a-z]>\s*$/i, '').replace(/^s(?=\d)/i, '').slice(0, 80).trim(), sku, qty, price: round2(unit), total: lineTotal, hdr });
    }
    // a heading line with an amount and the item line next to it with the same amount are one item
    for (let i = res.lines.length - 1; i >= 0; i--) {
      const l = res.lines[i]; if (!l.hdr) continue;
      const nb = [res.lines[i - 1], res.lines[i + 1], res.lines[i + 2]].find(x => x && !x.hdr && Math.abs(x.total - l.total) < 0.01);
      if (nb) { if (!nb.text && l.text) nb.text = l.text; res.lines.splice(i, 1); }
    }
    // the tax, when only a "RECEIPT +" line carried it
    if (!res.tax && res.subtotal) { const t = taxSeen.find(a => [0.13, 0.05, 0.15, 0.14975, 0.12, 0.11].some(r => Math.abs(a - res.subtotal * r) <= 0.05)); if (t) res.tax = t; }
    if (!res.tax && res.subtotal && res.total && res.total > res.subtotal) res.tax = round2(res.total - res.subtotal);
    return res;
  }

  // ---- matching a bill line to a product ----
  const FEAT = [
    ['90', /\b90\b|1\/4 ?bend|qtr ?bend|\bell\b|\bells\b|elbow/], ['45', /\b45\b|1\/8 ?bend/], ['22', /\b22\b|1\/16 ?bend/],
    ['santee', /san(itary)?\.? ?tee|\bst ?tee/], ['tee', /\btee\b/], ['wye', /\bwye\b|\by\b/], ['combo', /combo|comb\b/],
    ['coupling', /coup|cplg|\bcpl\b/], ['adapter', /adapt|adpt|\bad\b/], ['mip', /\bmip\b|\bmale\b|\bmpt\b|mnpt|\bm\b/], ['fip', /\bfip\b|female|\bfpt\b|fnpt/],
    ['cap', /\bcap\b/], ['plug', /\bplug\b/], ['cleanout', /clean ?out|\bc\/?o\b/], ['trap', /\btrap\b/], ['flange', /flange|\bflg\b/],
    ['bushing', /bush/], ['reducer', /reduc|\bred\b|\brdcr\b/], ['union', /union/], ['valve', /valve|\bvlv\b/], ['nipple', /nipple|\bnip\b/],
    ['street', /street|\bst\b|\bstr\b/], ['longsweep', /long ?sweep|\bls\b|long ?turn/], ['pipe', /\bpipe\b|\bft\b/],
    ['cement', /cement|glue/], ['primer', /primer/], ['stub', /stub/], ['crimp', /crimp|ring/], ['clamp', /clamp/], ['fernco', /fernco|flex ?coup|rubber/],
    ['double', /\bdbl\b|double/], ['bleeder', /bleed|w\/? ?drain|with drain/], ['jclamp', /\bj ?clamp|j-?hook/],
    ['abs', /\babs\b/], ['pvc', /\bpvc\b/], ['pex', /\bpex\b/], ['copper', /copper|\bcu\b|\bcop\b|\bcopr\b/], ['brass', /brass|\bbr\b/], ['xfr', /\bxfr\b/],
  ];
  function featsOf(t) {
    t = ' ' + t.toLowerCase().replace(/["”°]/g, ' ') + ' ';
    const f = new Set(FEAT.filter(([, re]) => re.test(t)).map(([k]) => k));
    if ((f.has('45') || f.has('22')) && !/\b90\b/.test(t)) f.delete('90');   // "45 ELL" is a 45, not a 90
    if (f.has('santee')) f.delete('tee');
    return f;
  }
  function billSizes(t) {
    const out = new Set(); t = t.toLowerCase().replace(/(\d)\s*["”]?\s*[x×]\s*(\d)/g, '$1 $2');   // AAR writes 4X3, 2X1.5
    t = t.replace(/(\d)\s*-\s*(\d)\/(\d)/g, (m, a, b, c) => { out.add(+a + b / c); return ' '; });
    t = t.replace(/\b(\d) (\d)\/(\d)\b/g, (m, a, b, c) => { out.add(+a + b / c); return ' '; });
    t = t.replace(/\b11\/2\b/g, () => { out.add(1.5); return ' '; });
    t = t.replace(/\b(\d)\/(\d)\b/g, (m, a, b) => { if (+b > +a) out.add(a / b); return ' '; });
    t.replace(/\b(\d(?:\.\d+)?)(?![\d\/.])/g, (m, a) => { if (+a > 0 && +a <= 8) out.add(+a); return ''; });
    return out;
  }
  const billKey = l => (l.sku || l.text.toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim()).slice(0, 60);
  // Short names AAR Plumbing prints on its receipts, matched by hand from bill #729440 (Dec 21).
  const AAR_NAMES = [['BALL VALVE COP 3/4', 'V154'], ['BALL VALVE COP 3/ COP 3/4', 'V154'], ['COP 3/4" WITH DRAIN', 'V154'], ['COP CPLG 3/4', 'V149'], ['SPOUT BATH TUB', 'V187'], ['PVC Y 4"', 'V089'], ['PVC BUSH 4X3', 'V095'],
    ['PVC GLUE 473ML', 'V193'], ['ABS GLUE 946ML', 'V192'], ['ABS 45 1.5"', 'V002'], ['ABS 90 1.5"', 'V001'], ['ABS Y 3X2', 'V063'], ['ABS FLANGE ADJ', 'V259'],
    ['ABS 45 2"', 'V018'], ['ABS 90 2"', 'V017'], ['ABS BUSH 2X1.5', 'V058'], ['ABS DBL Y 2"', 'V025'], ['SPRINKLER HEAD', 'V191'], ['PEX FIP 3/4"X1/2"', 'V256'],
    ['ABS 45 3"', 'V035'], ['ABS 90 3"', 'V034'], ['J CLAMP 3/4"', 'V257'], ['BALL VALVE PEX 3/4', 'V121'], ['TOTAL ZIP TIES', 'V202'], ['GLOVES ORANGE', 'V258'],
    ['PASTE BRUSH', 'V423'], ['MASTERS TINNING', 'V197'], ['R14 PEX VALVE FRIDGE', 'V399'], ['PLASTIC ROUND BO', 'V422'], ['LAV SUPPLY 16"', 'V182'], ['EXTENSION SUPPLY 20"', 'V421']];
  const AAR_MAP = {}; AAR_NAMES.forEach(([t, id]) => { AAR_MAP[billKey({ text: t, sku: '' })] = id; });
  function aarMatch(text) {
    const k = billKey({ text, sku: '' });
    if (AAR_MAP[k]) return AAR_MAP[k];
    if (/^pex pipe 1 2/.test(k)) return /red/.test(k) ? 'V098' : (/white|blue/.test(k) ? 'V099' : '');
    for (const key in AAR_MAP) if (k.startsWith(key + ' ') && key.length >= 6) return AAR_MAP[key];
    // the Google reader can run AAR's words together ("BALLVALVECOP 3/"): compare without spaces too
    const ks = k.replace(/ /g, '');
    let best = '';
    for (const key in AAR_MAP) { const kk = key.replace(/ /g, ''); if (kk.length >= 5 && ks.startsWith(kk) && kk.length > best.length) best = kk; }
    if (best) for (const key in AAR_MAP) if (key.replace(/ /g, '') === best) return AAR_MAP[key];
    return '';
  }
  function matchLine(l) {
    const remembered = S.billMap[billKey(l)];
    if (remembered && byId(remembered)) return { id: remembered, sure: true };
    const aar = aarMatch(l.text);
    if (aar && byId(aar)) return { id: aar, sure: true };
    if (aar) return { id: '', sure: false };   // the bill's product is no longer in the list: never a weak guess
    const bf = featsOf(l.text), bs = billSizes(l.text);
    let best = null, bestScore = 0, second = 0, secondIt = null; const cands = [];
    for (const it of S.items) {
      const f = featsOf(label(it) + ' ' + it.cat), sz = sizeNums(it.size);
      let sc = 0;
      if (sz.length) { if (sz.every(n => bs.has(n))) sc += 4 + (sz.length === bs.size ? 2 : 0); else if (bs.size) continue; }
      for (const k of f) if (bf.has(k)) sc += ['abs', 'pvc', 'pex', 'copper', 'brass', 'xfr'].includes(k) ? 3 : 2; else sc -= 1;
      if (sc > bestScore) { second = bestScore; bestScore = sc; best = it; secondIt = null; } else if (sc > second) { second = sc; secondIt = it; }
      if (sc >= 5) cands.push({ it, sc });
    }
    if (bestScore < 5) return { id: '', sure: false };
    // the price only helps: between products the name fits equally, the one at the bill's price wins
    const near = it => it.price !== null && l.price > 0 && Math.abs(it.price - l.price) <= Math.max(0.03, l.price * 0.05);
    const top = cands.filter(c => c.sc >= bestScore - 1);
    if (top.length > 1) { const byPrice = top.filter(c => near(c.it)); if (byPrice.length === 1) return { id: byPrice[0].it.id, sure: true }; }
    let sure = bestScore - second >= 2;
    if (sure && best.price !== null && l.price > 0 && Math.abs(best.price - l.price) > l.price * 0.5) sure = false;   // a very different price: ask
    return { id: best.id, sure };
  }

  function pickOne(title, cb, opt) {
    opt = opt || {};
    const list = h('div');
    const search = h('input', { class: 'search', type: 'search', placeholder: 'Search a product (Off ones too)', style: 'border:1px solid #c9ced8' });
    const extraBox = h('div');
    const draw = () => {
      list.innerHTML = '';
      let found = S.items.filter(it => matches(it, search.value));
      if (opt.first) found = found.filter(opt.first).concat(found.filter(it => !opt.first(it)));
      found = found.slice(0, 80);
      if (opt.extra) { extraBox.innerHTML = ''; extraBox.append(opt.extra(search.value.trim())); }
      if (!found.length) list.append(h('div', { class: 'sub', style: 'padding:10px 0' }, 'Nothing matches.'));
      found.forEach(it => {
        list.append(h('button', { class: 'oline pickrow', onclick: () => { shade.remove(); cb(it.id); } }, pickThumb(it), pickInfo(it)));
      });
    };
    search.addEventListener('input', draw);
    const shade = h('div', { class: 'shade top2', onclick: ev => { if (ev.target === shade) shade.remove(); } },
      h('div', { class: 'sheet' }, h('h2', null, title), search, extraBox, list, h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel')));
    document.body.append(shade);
    draw(); search.focus();
  }

  function scanBill() {
    const file = h('input', { type: 'file', accept: 'image/*', hidden: true });
    file.addEventListener('change', async () => {
      const f = file.files[0]; file.remove(); if (!f) return;
      const msg = h('p', null, 'Reading the bill… 0%');
      const wait = h('div', { class: 'bigphoto' }, h('div', { class: 'soon' }, '🧾'), msg, h('p', { class: 'note', style: 'color:#ccc' }, 'This can take up to a minute the first time.'));
      document.body.append(wait);
      try {
        const img = await fileToImage(f);
        let text = '', how = '';
        msg.textContent = 'Reading the bill with Google…';
        try {
          const r = (await api('ocr', { image: resize(img, 1800, 0.8) })).read;
          if (r.ok && r.text.trim()) { text = r.text; how = 'Read by Google (' + r.used + ' of ' + r.cap + ' free reads this month).'; }
          else how = r.ok ? 'Google found no writing on this photo. The phone read the bill.' : (r.msg || 'The Google reader did not answer. The phone read the bill.');
        } catch (e) { how = 'The Google reader did not answer (' + (e.message || 'no answer') + '). The phone read the bill.'; }
        if (!text) text = await readBillText(img, p => { msg.textContent = 'Reading the bill on the phone… ' + p + '%'; });
        wait.remove();
        billReview(parseBill(text), resize(img, 1400, 0.6), text, how);
      } catch (e) { wait.remove(); toast(e.message || 'Could not read the bill', null, true); }
    });
    document.body.append(file);
    file.click();
  }

  function billReview(bill, photo, rawText, how) {
    const today = new Date(); const iso = today.getFullYear() + '-' + String(today.getMonth() + 1).padStart(2, '0') + '-' + String(today.getDate()).padStart(2, '0');
    let lines = bill.lines.map((l, i) => { const m = matchLine(l); return Object.assign({}, l, { n: i + 1, id: m.id, sure: m.sure, use: !!m.id }); });
    const billItems = lines.length;
    // Compared with what is waiting as Ordered (Dec 29): products not ordered, and pieces above the ordered
    // number, come apart and unticked; they are added only when he ticks them.
    // one entry per product (van and customers together); custs = what is for whom (kept for them on Save)
    const ordered = []; orderedLines().forEach(l => { let o = ordered.find(x => x.id === l.id); if (!o) ordered.push(o = { id: l.id, qty: 0, custs: [] }); o.qty += l.qty; if (l.ck) o.custs.push({ cust: l.cust, qty: l.qty }); });
    const words = t => new Set(t.toLowerCase().replace(/[^a-z0-9]+/g, ' ').split(' ').filter(w => w.length > 1 || /\d/.test(w)));
    lines.forEach(l => {
      if (l.id || !ordered.length) return;
      const bw = words(l.text), bs = billSizes(l.text);
      let best = null, bsc = 0, second = 0;
      ordered.forEach(o => { const it = byId(o.id); if (!it) return;
        const sz = sizeNums(it.size); if (sz.length && bs.size && !sz.every(n => bs.has(n))) return;
        const iw = words(label(it)); let hit = 0; iw.forEach(w => { if (bw.has(w)) hit++; });
        let sc = iw.size ? hit / iw.size : 0;
        if (it.price !== null && l.price > 0 && Math.abs(it.price - l.price) <= Math.max(0.05, l.price * 0.05)) sc += 0.3;
        if (sc > bsc) { second = bsc; bsc = sc; best = it; } else if (sc > second) second = sc; });
      if (best && bsc >= 0.5 && bsc - second >= 0.2) { l.id = best.id; l.sure = false; l.use = true; }
    });
    const ordQty = id => { const o = ordered.find(x => x.id === id); return o ? o.qty : 0; };
    const notOnBill = {};   // id -> 'wait' | 'again' | 'remove'
    if (ordered.length) {
      const left = {}; ordered.forEach(o => { left[o.id] = o.qty; });
      const out = [];
      lines.forEach(l => {
        if (!l.id) { out.push(l); return; }
        if (!(l.id in left)) { out.push(Object.assign(l, { use: false, extra: 'new' })); return; }
        const take = Math.min(l.qty, left[l.id]);
        left[l.id] -= take;
        const split = l.qty > take && take > 0;
        if (take > 0) out.push(Object.assign({}, l, { qty: take }, split ? { total: null } : {}));
        if (l.qty > take) out.push(Object.assign({}, l, { qty: l.qty - take, use: false, extra: 'more' }, take > 0 ? { total: null } : {}));
      });
      lines = out;
    }
    const cmp = h('div', { class: 'bcmp' });
    const countBox = h('div', { class: 'bcount' });
    const dupBox = h('div', { class: 'bdup', hidden: true });
    let dupOf = null, pastBills = [];
    const checkDup = () => {
      const ref = refIn.value.replace(/[^A-Za-z0-9-]/g, '');
      dupOf = ref.length >= 4 ? pastBills.find(b => new RegExp('(^|\\D)' + ref.replace(/-/g, '\\-') + '(\\D|$)').test(b.bill + ' ' + b.supplier)) : null;
      dupBox.hidden = !dupOf;
      dupBox.textContent = dupOf ? '⛔ Bill #' + ref + ' was already added on ' + dupOf.date + ' (' + (dupOf.supplier || dupOf.bill) + '). Saving is off so nothing is counted twice. If this is a different bill, fix the bill number.' : '';
      if (typeof drawSum === 'function' && saveBtn.textContent) drawSum();
    };
    const drawCount = () => {
      const real = lines.filter(l => !l.byHand);
      const nums = new Set(real.map(l => l.n));
      const matched = new Set(real.filter(l => l.id).map(l => l.n));
      const parts = [nums.size + ' item' + (nums.size === 1 ? '' : 's') + ' read on this bill', matched.size + ' matched to your products'];
      if (nums.size - matched.size) parts.push((nums.size - matched.size) + ' to pick');
      countBox.innerHTML = '';
      countBox.append(h('b', null, parts.join(' · ')));
      if (bill.count !== null) countBox.append(h('div', { class: bill.count === billItems ? 'ok' : 'warn' }, bill.count === billItems ? '✓ The bill says ' + bill.count + ' items too' : '⚠ The bill says ' + bill.count + ' items, ' + billItems + ' were read. A line may be missing.'));
    };
    const refIn = h('input', { type: 'text', value: bill.ref || '', placeholder: 'e.g. 729440', maxlength: '20' });
    const drawCmp = () => {
      cmp.innerHTML = '';
      if (!ordered.length) return;
      const got = id => lines.filter(l => l.use && l.id === id).reduce((a, l) => a + l.qty, 0);
      const full = [], short = [], none = [];
      ordered.forEach(o => { const g = got(o.id); (g >= o.qty ? full : g > 0 ? short : none).push({ o, g }); });
      const extra = lines.filter(l => l.extra && !l.use).length;
      if (!full.length && !short.length) {
        cmp.append(h('div', { class: 'cmphead warnh' }, 'None of your ' + ordered.length + ' ordered products are on this bill. Is it an older bill?'),
          h('div', { class: 'sub' }, 'They keep waiting as Ordered. Nothing changes there unless you pick something below.'));
        const det = h('details', null, h('summary', { class: 'sub' }, 'Show the ' + ordered.length + ' ordered products'));
        none.forEach(({ o }) => {
          const sel = h('select', { class: 'nsel' }, h('option', { value: 'wait' }, 'Keep waiting'), h('option', { value: 'again' }, 'Order again'), h('option', { value: 'remove' }, 'Remove'));
          sel.value = notOnBill[o.id] || 'wait';
          sel.addEventListener('change', () => { notOnBill[o.id] = sel.value; });
          det.append(h('div', { class: 'cmpline nob' }, pickThumb(byId(o.id)), h('span', { class: 'nobn' }, label(byId(o.id)) + ' (' + o.qty + ')'), sel));
        });
        cmp.append(det);
        return;
      }
      cmp.append(h('div', { class: 'cmphead' }, 'Compared with your order (' + ordered.length + ' products waiting)'),
        h('div', { class: 'ok' }, '✓ ' + full.length + ' came in full'));
      if (short.length) cmp.append(h('div', { class: 'cmpsec' }, h('b', { class: 'short' }, short.length + ' came short (the rest keeps waiting)'),
        short.map(({ o, g }) => h('div', { class: 'cmpline short' }, pickThumb(byId(o.id)), h('span', null, label(byId(o.id)) + ': ' + o.qty + ' ordered, ' + g + ' on the bill')))));
      if (none.length) cmp.append(h('div', { class: 'cmpsec' }, h('b', null, 'Not on this bill (' + none.length + ')'),
        none.map(({ o }) => {
          const sel = h('select', { class: 'nsel' }, h('option', { value: 'wait' }, 'Keep waiting'), h('option', { value: 'again' }, 'Order again'), h('option', { value: 'remove' }, 'Remove'));
          sel.value = notOnBill[o.id] || 'wait';
          sel.addEventListener('change', () => { notOnBill[o.id] = sel.value; });
          return h('div', { class: 'cmpline nob' }, pickThumb(byId(o.id)), h('span', { class: 'nobn' }, label(byId(o.id)) + ' (' + o.qty + ')'), sel);
        })));
      if (extra) cmp.append(h('div', { class: 'cmpsec warn' }, extra + ' line(s) not ordered or more than ordered, shown unticked below. Tick them to add them too.'));
      const forC = ordered.filter(o => o.custs.length && got(o.id) > 0);
      if (forC.length) cmp.append(h('div', { class: 'cmpsec' }, h('b', null, '👤 Kept for customers on Save (not van stock)'),
        forC.flatMap(o => { let g = got(o.id); return o.custs.map(c => { const t = Math.min(g, c.qty); g -= t; return t > 0 ? h('div', { class: 'cmpline' }, pickThumb(byId(o.id)), h('span', null, label(byId(o.id)) + ': ' + t + ' for ' + custTag(c.cust))) : ''; }); })));
    };
    const billAmt = bill.subtotal !== null ? bill.subtotal : (bill.total !== null ? round2(bill.total - bill.tax) : null);
    const date = h('input', { type: 'date', value: bill.date || iso });
    const supplier = h('input', { type: 'text', value: bill.supplier, placeholder: 'Supplier, e.g. Home Depot' });
    const billIn = h('input', { type: 'number', inputmode: 'decimal', step: '0.01', value: billAmt === null ? '' : billAmt.toFixed(2) });
    const sum = h('div', { class: 'billsum' });
    const box = h('div');
    const saveBtn = h('button', { class: 'btn' });
    const nonce = Math.random().toString(36).slice(2) + Date.now().toString(36);
    // each piece price is the line total split by the quantity, so a cent of rounding per line is normal
    const billTol = () => Math.max(0.05, 0.01 * lines.length);
    // each line: quantity x price must give the amount printed on that bill line
    const lineOff = l => typeof l.total === 'number' && l.total > 0 && Math.abs(l.qty * l.price - l.total) > Math.max(0.05, l.total * 0.02);
    const totals = () => {
      const used = lines.filter(l => l.use && l.id && l.qty > 0);
      const t = round2(used.reduce((a, l) => a + l.qty * l.price, 0));
      const pcs = used.reduce((a, l) => a + l.qty, 0);
      return { used, t, pcs };
    };
    const drawSum = () => {
      const { used, t, pcs } = totals();
      const b = billIn.value === '' ? null : +billIn.value;
      const allBill = round2(lines.reduce((a, l) => a + l.qty * l.price, 0));
      const skipped = lines.filter(l => !(l.use && l.id)).length;
      sum.innerHTML = '';
      sum.append(h('div', null, 'Adding ', h('b', null, used.length + ' items'), ' (' + pcs + ' pieces) worth ', h('b', null, '$' + t.toFixed(2))));
      if (skipped) sum.append(h('div', { class: 'sub' }, skipped + ' line(s) not added (no product picked or unticked): $' + round2(allBill - t).toFixed(2)));
      const left = lines.filter(l => !(l.use && l.id && l.qty > 0));
      if (left.length) sum.append(h('div', { class: 'warn notadded' }, '⚠ Not added: ' + left.map(l => (l.byHand ? 'line' : 'Item ' + l.n) + (l.text ? ' ' + l.text.slice(0, 28) : '')).join(' · ') + '. Pick a product and tick them to add them.'));
      const off = lines.filter(lineOff).length;
      if (off) sum.append(h('div', { class: 'warn' }, '⚠ ' + off + ' line' + (off === 1 ? '' : 's') + ': quantity × price is not the amount on the bill line (marked red below). Check the quantity.'));
      else if (lines.some(l => typeof l.total === 'number')) sum.append(h('div', { class: 'ok' }, '✓ Every line: quantity × price matches the bill line'));
      if (b === null) sum.append(h('div', { class: 'warn' }, 'The bill total was not read. Type the bill subtotal (before tax) above to check.'));
      else if (Math.abs(allBill - b) <= billTol()) sum.append(h('div', { class: 'ok' }, '✓ All lines add up to the bill: $' + allBill.toFixed(2)));
      else sum.append(h('div', { class: 'warn' }, '⚠ Lines add up to $' + allBill.toFixed(2) + ' but the bill says $' + b.toFixed(2) + '. Check the quantities and prices.'));
      // HST on its own line, never a product
      if (bill.tax) sum.append(h('div', { class: 'taxline' }, h('span', null, 'Subtotal $' + (b === null ? '–' : b.toFixed(2))), h('span', null, 'HST $' + bill.tax.toFixed(2)), h('span', null, 'Total $' + (bill.total !== null ? bill.total.toFixed(2) : '–'))));
      // subtotal + tax = the bill total
      if (b !== null && bill.total !== null && bill.tax) {
        const t2 = round2(b + bill.tax);
        sum.append(Math.abs(t2 - bill.total) <= 0.05 ? h('div', { class: 'ok' }, '✓ Subtotal + tax $' + bill.tax.toFixed(2) + ' = $' + t2.toFixed(2) + ', the bill total')
          : h('div', { class: 'warn' }, '⚠ Subtotal + tax $' + bill.tax.toFixed(2) + ' = $' + t2.toFixed(2) + ', but the bill total says $' + bill.total.toFixed(2) + '. Check the subtotal.'));
      }
      saveBtn.textContent = dupOf ? 'Already added: not saved again' : 'Add ' + used.length + ' item' + (used.length === 1 ? '' : 's') + ' to stock';
      saveBtn.disabled = !used.length || !!dupOf;
      drawCmp(); drawCount();
    };
    const drawLines = () => {
      box.innerHTML = '';
      if (!lines.length) box.append(h('div', { class: 'empty' }, "No item lines could be read. Add them by hand below, or take a clearer, straight photo."));
      lines.forEach((l, i) => {
        const it = l.id ? byId(l.id) : null;
        const use = h('input', { type: 'checkbox', class: 'otick', checked: l.use, onchange: e => { l.use = e.target.checked; drawSum(); } });
        const pick = () => pickOne('Which product is this?', id => { l.id = id; l.sure = true; l.use = true; drawLines(); drawSum(); });
        const prod = h('button', { class: 'bprod' + (it ? (l.sure ? '' : ' guess') : ' none'), onclick: () => it
          ? itemSheet(it, { onClose: () => { drawLines(); drawSum(); }, swap: { label: 'Not this product? Pick another', fn: pick } })
          : pick() },
          it ? label(it) + (l.sure ? '' : '  (check)') : 'Pick product…');
        const qty = h('input', { type: 'number', inputmode: 'numeric', min: '0', value: l.qty });
        const price = h('input', { type: 'number', inputmode: 'decimal', step: '0.01', min: '0', value: l.price.toFixed(2) });
        const lt = h('span', { class: 'lt' });
        const drawLt = () => { lt.textContent = '$' + (l.qty * l.price).toFixed(2) + (lineOff(l) ? ' (bill line $' + l.total.toFixed(2) + ')' : ''); lt.classList.toggle('bad', lineOff(l)); };
        drawLt();
        qty.addEventListener('input', () => { l.qty = Math.max(0, Math.round(+qty.value || 0)); drawLt(); drawSum(); });
        price.addEventListener('input', () => { l.price = Math.max(0, round2(+price.value || 0)); drawLt(); drawSum(); });
        const tag = l.extra === 'new' ? h('div', { class: 'xtag' }, 'Not in your order: tick to add it') : l.extra === 'more' ? h('div', { class: 'xtag' }, 'More than ordered (' + ordQty(l.id) + '): tick to add these too') : '';
        box.append(h('div', { class: 'bline' + (l.extra ? ' bextra' : '') },
          h('div', { class: 'btop' }, use, it ? pickThumb(it) : '', h('div', { class: 'info' }, h('div', { class: 'itemno' }, l.byHand ? 'Added by hand' : 'Item ' + l.n), tag, l.text ? h('div', { class: 'sub' }, 'Bill: ' + l.text) : '', prod),
            h('button', { class: 'x', 'aria-label': 'Remove line', onclick: () => { lines.splice(i, 1); drawLines(); drawSum(); } }, '×')),
          h('div', { class: 'bnums' }, h('label', null, 'Qty', qty), h('label', null, 'Price each $', price), lt)));
      });
    };
    saveBtn.addEventListener('click', async () => {
      const { used, t } = totals();
      const b = billIn.value === '' ? null : +billIn.value;
      const allBill = round2(lines.reduce((a, l) => a + l.qty * l.price, 0));
      if ((b === null || Math.abs(allBill - b) > billTol()) && !confirm('The lines do not match the bill total. Add them to stock anyway?')) return;
      const left = lines.filter(l => !(l.use && l.id && l.qty > 0));
      if (left.length && !confirm(left.length + ' bill item' + (left.length === 1 ? ' is' : 's are') + ' NOT being added:\n\n' + left.map(l => (l.byHand ? 'Line' : 'Item ' + l.n) + ': ' + (l.text || '(no name)') + ' × ' + l.qty).join('\n') + '\n\nThey stay on the bill record as "not added". Save without them?')) return;
      saveBtn.disabled = true; saveBtn.textContent = 'Adding…';
      try {
        const skipped = lines.filter(l => !(l.use && l.id && l.qty > 0) && !l.byHand);
        const j = await api('bill', { nonce, ref: refIn.value.trim(), date: date.value, supplier: supplier.value.trim(), billTotal: b, linesTotal: t, photo,
          tax: bill.tax || null, total: bill.total,
          lines: used.map(l => ({ id: l.id, qty: l.qty, price: l.price, text: l.text, key: billKey(l) })),
          skipped: skipped.map(l => ({ n: l.n, text: l.text, qty: l.qty, price: l.price })) });
        purchasesP = null;
        shade.remove();
        await load();
        // what he chose for the ordered products that were not on the bill
        const ops = []; Object.entries(notOnBill).filter(([id, v]) => v !== 'wait').forEach(([id, v]) => orderedLines().filter(l => l.id === id).forEach(l => ops.push({ op: v === 'again' ? 'reorder' : 'unorder', id, ck: l.ck || undefined })));
        if (ops.length) await orderOps(ops);
        render();
        toast(j.added + ' items added to stock and saved in Purchases' + (j.forCust ? ' · ' + j.forCust + ' pieces kept for customers' : '') + (skipped.length ? ' · ' + skipped.length + ' not added (listed with the bill in Settings › Bills)' : '') + (ops.length ? ' · ' + ops.length + ' not-on-bill product(s) changed' : ''));
      } catch (e) { toast(e.message, null, true); drawSum(); }
    });
    billIn.addEventListener('input', drawSum);
    const shade = h('div', { class: 'shade full' },
      h('div', { class: 'sheet billsheet' },
        h('h2', null, 'Check the bill'),
        h('p', { class: 'note' }, 'Nothing changes until you tap Add. Fix any line that was read wrong. The bill shows what was written; count the box to be sure.'),
        how ? h('p', { class: 'note readhow' + (/^Read by Google/.test(how) ? '' : ' notgoogle') }, (/^Read by Google/.test(how) ? '✓ ' : '⚠ ') + how + (/^Read by Google/.test(how) ? '' : ' Lines may be read wrong, check each one.')) : '',
        dupBox, countBox,
        cmp,
        h('div', { class: 'field' }, h('span', null, 'Date'), date),
        h('div', { class: 'field' }, h('span', null, 'Bill number'), refIn),
        h('div', { class: 'field' }, h('span', null, 'Supplier'), supplier),
        h('div', { class: 'field' }, h('span', null, 'Bill subtotal (before tax) $'), billIn),
        sum, box,
        h('button', { class: 'btn light', onclick: () => pickOne('Add a line', id => { const it = byId(id); lines.push({ text: '', sku: '', qty: 1, price: it.price || 0, id, sure: true, use: true, byHand: true }); drawLines(); drawSum(); }) }, '+ Add a line by hand'),
        h('details', { class: 'raw' }, h('summary', null, 'Show the text that was read'), h('pre', null, rawText)),
        h('div', { class: 'stick' }, saveBtn, h('button', { class: 'btn light', onclick: () => { if (confirm('Close without adding anything?')) shade.remove(); } }, 'Cancel'))));
    document.body.append(shade);
    drawLines(); drawSum();
    refIn.addEventListener('input', checkDup);
    loadPurchases().then(b => { pastBills = b; checkDup(); }).catch(() => {});
  }

  function adminBills() {
    const wrap = h('div');
    wrap.append(h('button', { class: 'btn', style: 'margin:0 0 10px', onclick: scanBill }, '📷 Scan a supplier bill'),
      h('p', { class: 'note' }, 'Take a straight, well-lit photo. You check every line before anything is added. Each bill is kept in the sheet tab "Purchases".'));
    const list = h('div', null, h('div', { class: 'sub' }, 'Loading past bills…'));
    wrap.append(list);
    api('purchases').then(j => {
      list.innerHTML = '';
      if (!j.bills.length) { list.append(h('div', { class: 'empty' }, 'No bills added yet.')); return; }
      for (const b of j.bills) {
        const miss = b.items.filter(x => !x.id && /^not added/i.test(x.name));
        const got = b.items.length - miss.length;
        const no = (b.bill.match(/#\s*([A-Za-z0-9-]+)/) || [])[1];
        list.append(h('div', { class: 'card' }, h('h3', null, b.date + ' · ' + (b.supplier || 'Supplier') + (no ? ' · Bill #' + no : '')),
          h('div', { class: 'sub' }, got + ' item' + (got === 1 ? '' : 's') + ' added · $' + b.total.toFixed(2)),
          miss.length ? h('div', { class: 'short' }, miss.length + ' bill item' + (miss.length === 1 ? '' : 's') + ' not added: ' + miss.map(x => x.name.replace(/^not added:\s*/i, '')).join(' · ')) : '',
          h('details', null, h('summary', { class: 'sub' }, 'Show items'), h('div', { class: 'sub' }, b.items.map(x => h('div', !x.id && /^not added/i.test(x.name) ? { class: 'short' } : null, x.name + ' × ' + x.qty + (x.price !== null ? ' @ $' + x.price.toFixed(2) : ''))))),
          b.photo ? h('a', { class: 'smallbtn', href: '/van/photo.php?b=' + encodeURIComponent(b.photo), target: '_blank', style: 'display:inline-block;margin-top:6px;text-decoration:none' }, 'View bill photo') : ''));
      }
    }).catch(e => { list.innerHTML = ''; list.append(h('div', { class: 'err' }, e.message)); });
    return wrap;
  }

  // ---------- Job done: what was used on a job, one item at a time ----------
  function jobFlow(s) {
    const lines = s.items.filter(x => byId(x.id)).map(x => ({ id: x.id, qty: x.qty, extra: false }));
    let idx = 0;
    const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
    const st = { job: '', date: today };
    const ov = h('div', { class: 'jobflow' });
    const close = () => { if (!confirm('Leave Job done? Nothing is saved yet.')) return; ov.remove(); };
    ov.closeAsk = close;
    const head = () => h('div', { class: 'jhead' }, h('button', { class: 'jx', 'aria-label': 'Close', onclick: close }, '×'), h('div', null, h('b', null, 'Job done'), h('div', { class: 'sub' }, s.name)));
    const addExtra = () => pickOne('Add an item used on this job', id => {
      const have = lines.findIndex(l => l.id === id);
      if (have >= 0) idx = have; else { lines.push({ id, qty: 1, extra: true }); idx = lines.length - 1; }
      draw();
    });
    function card() {
      const l = lines[idx], it = byId(l.id);
      const inp = h('input', { type: 'number', inputmode: 'numeric', min: '0', value: l.qty });
      const warn = h('div', { class: 'jwarn' });
      const drawWarn = () => { warn.textContent = l.qty > stockOf(it) ? 'The van shows only ' + stockOf(it) + '. Van stock will go to 0.' : ''; };
      const set = v => { l.qty = Math.max(0, Math.round(v)); inp.value = l.qty; drawWarn(); };
      inp.addEventListener('input', () => { if (inp.value !== '' && +inp.value >= 0) l.qty = Math.round(+inp.value); drawWarn(); });
      drawWarn();
      const c = h('div', { class: 'jcard' },
        h('div', { class: 'jprog' }, (idx + 1) + ' of ' + lines.length + (l.extra ? ' · added' : '')),
        thumbEl(it, 'jbig'),
        h('div', { class: 'jname' }, label(it)),
        h('div', { class: 'sub' }, 'In the van now: ' + stockOf(it) + (l.extra ? '' : ' · Setup says ' + (s.items.find(x => x.id === l.id) || { qty: l.qty }).qty)),
        warn,
        h('p', { class: 'jq' }, 'How many used?'),
        h('div', { class: 'stepper' }, h('button', { onclick: () => set((+inp.value || 0) - 1) }, '−'), inp, h('button', { onclick: () => set((+inp.value || 0) + 1) }, '+')),
        h('div', { class: 'jnav' },
          h('button', { class: 'btn light', disabled: idx === 0, onclick: () => { idx--; draw(); } }, '‹ Back'),
          h('button', { class: 'btn', onclick: () => { idx++; draw(); } }, idx === lines.length - 1 ? 'Finish ›' : 'Next ›')),
        h('button', { class: 'smallbtn jadd', onclick: addExtra }, '+ Add an item not in this setup'),
        h('p', { class: 'sub', style: 'text-align:center' }, 'Swipe left for next, right to go back.'));
      // swipe left = next, right = back
      let x0 = 0, y0 = 0;
      c.addEventListener('touchstart', e => { x0 = e.touches[0].clientX; y0 = e.touches[0].clientY; }, { passive: true });
      c.addEventListener('touchend', e => {
        const t = e.changedTouches[0], dx = t.clientX - x0, dy = t.clientY - y0;
        if (Math.abs(dx) < 60 || Math.abs(dy) > Math.abs(dx)) return;
        if (document.activeElement === inp && inp.value !== '') l.qty = Math.max(0, Math.round(+inp.value));
        if (dx < 0) { idx++; draw(); } else if (idx > 0) { idx--; draw(); }
      });
      return c;
    }
    function summary() {
      const used = lines.filter(l => l.qty > 0);
      const name = h('input', { type: 'text', placeholder: 'Job name or number, e.g. 12 Oak St basement', value: st.job, maxlength: '80' });
      name.addEventListener('input', () => { st.job = name.value; });
      const date = h('input', { type: 'date', value: st.date });
      date.addEventListener('change', () => { st.date = date.value; });
      const pcs = used.reduce((a, l) => a + l.qty, 0);
      const save = h('button', { class: 'btn', onclick: async () => {
        if (!st.job.trim()) { toast('Type the job name or number', null, true); name.focus(); return; }
        if (!used.length) { toast('Nothing used. Go back and enter the numbers.', null, true); return; }
        if (!confirm('Save this job? It takes ' + pcs + ' pieces off van stock.')) return;
        save.disabled = true;
        try {
          const r = await api('jobdone', { nonce: Math.random().toString(36).slice(2) + Date.now().toString(36), job: st.job.trim(), date: st.date, lines: used.map(l => ({ id: l.id, qty: l.qty })) });
          for (const id in r.after) { const it = byId(id); if (it) it.cur = r.after[id]; }
          ov.remove(); render();
          toast('Job saved. ' + pcs + ' pieces taken off van stock.', () => undoJob(r.job));
        } catch (e) { save.disabled = false; toast(e.message, null, true); }
      } }, 'Save job');
      return h('div', { class: 'jcard jsum' },
        h('h2', null, 'Check and save'),
        h('label', { class: 'jfield' }, h('span', null, 'Job'), name),
        h('label', { class: 'jfield' }, h('span', null, 'Date'), date),
        h('div', { class: 'jbill' },
          used.length ? used.map(l => h('div', { class: 'jline' }, h('span', null, label(byId(l.id))), h('b', null, '× ' + l.qty))) : h('div', { class: 'sub' }, 'Nothing used yet.'),
          h('div', { class: 'jline jtot' }, h('span', null, used.length + ' items'), h('b', null, pcs + ' pieces'))),
        lines.length > used.length ? h('div', { class: 'sub' }, (lines.length - used.length) + ' setup items not used (0).') : '',
        h('div', { class: 'jnav' }, h('button', { class: 'btn light', onclick: () => { idx = Math.max(0, lines.length - 1); draw(); } }, '‹ Back to fix'), save),
        h('button', { class: 'smallbtn jadd', onclick: addExtra }, '+ Add an item not in this setup'));
    }
    function draw() {
      ov.innerHTML = '';
      ov.append(head(), idx >= lines.length ? summary() : card());
    }
    if (!lines.length) idx = 0;
    document.body.append(ov);
    draw();
  }
  async function undoJob(job) {
    try {
      const r = await api('jobundo', { job });
      for (const id in r.after) { const it = byId(id); if (it) it.cur = r.after[id]; }
      render(); toast('Job undone. The pieces are back in van stock.');
    } catch (e) { toast(e.message, null, true); }
  }
  function adminJobs() {
    const wrap = h('div', null, h('p', { class: 'note' }, 'Every "Job done" is kept in the sheet tab "Jobs Used". Undo puts the pieces back in van stock.'));
    const list = h('div', null, h('div', { class: 'sub' }, 'Loading jobs…'));
    wrap.append(list);
    api('jobs').then(j => {
      list.innerHTML = '';
      if (!j.jobs.length) { list.append(h('div', { class: 'empty' }, 'No jobs saved yet. Use "Job done" on a job setup.')); return; }
      for (const b of j.jobs) {
        const pcs = b.items.reduce((a, x) => a + x.qty, 0);
        list.append(h('div', { class: 'card' + (b.undone ? ' undone' : '') }, h('h3', null, b.date + ' · ' + b.name),
          h('div', { class: 'sub' }, b.items.length + ' items · ' + pcs + ' pieces' + (b.undone ? ' · Undone' : '')),
          h('details', null, h('summary', { class: 'sub' }, 'Show items'), h('div', { class: 'sub' }, b.items.map(x => h('div', null, x.name + ' × ' + x.qty)))),
          b.undone ? '' : h('button', { class: 'smallbtn', style: 'margin-top:6px', onclick: async () => { if (!confirm('Undo this job? ' + pcs + ' pieces go back into van stock.')) return; await undoJob(b.job); } }, 'Undo')));
      }
    }).catch(e => { list.innerHTML = ''; list.append(h('div', { class: 'err' }, e.message)); });
    return wrap;
  }

  // ---------- phone Back button stays inside the app ----------
  // Every popup: a fixed top (name, search, ✕) that never scrolls away; only the part under it scrolls (iPhone)
  function addSheetBar(shade) {
    const sheet = shade.querySelector(':scope > .sheet');
    if (!sheet || sheet.querySelector(':scope > .sbar')) return;
    const h2 = sheet.querySelector('h2');
    const close = () => {
      const btns = [...sheet.querySelectorAll('button')].filter(b => !b.closest('.sbar'));
      const done = btns.reverse().find(b => /^(Done|Cancel|Close)$/i.test(b.textContent.trim()));
      if (done) { done.click(); if (!shade.isConnected) return; }
      if (shade.isConnected) { shade.remove(); if (!shade.classList.contains('top2')) render(); }
    };
    const bar = h('div', { class: 'sbar' }, h('div', { class: 'sbrow' }, h('span', { class: 'sbtitle' }, h2 ? h2.textContent.replace('✎', '').trim() : ''),
      h('button', { class: 'sbx', 'aria-label': 'Close', onclick: close }, '✕')));
    const body = h('div', { class: 'sbody' });
    [...sheet.childNodes].forEach(n => {
      if (n.nodeType === 1 && (n.classList.contains('search') || n.classList.contains('sbox'))) bar.append(n);   // search box stays on top
      else body.append(n);
    });
    sheet.classList.add('hasbar');
    sheet.append(bar, body);
    // anything added to the popup later goes in the scrolling part
    new MutationObserver(ms => ms.forEach(m => m.addedNodes.forEach(n => { if (n !== bar && n !== body && n.parentNode === sheet) body.append(n); })))
      .observe(sheet, { childList: true });
  }
  const lockPage = () => document.documentElement.classList.toggle('modal', !!document.querySelector('.shade'));
  new MutationObserver(ms => { ms.forEach(m => m.addedNodes.forEach(n => { if (n.nodeType === 1 && n.classList.contains('shade')) addSheetBar(n); })); lockPage(); })
    .observe(document.body, { childList: true });

  function handleBack() {
    const layers = [...document.querySelectorAll('.shade, .bigphoto, .jobflow')];
    const top = layers[layers.length - 1];
    if (top) {
      if (top.classList.contains('jobflow')) { top.closeAsk(); return; }
      top.remove();
      if (top.classList.contains('shade') && !top.classList.contains('top2')) render();
      return;
    }
    if (S.view === 'login' || S.view === 'error') return;
    if (S.sel) { S.sel = null; render(); return; }
    if (S.view === 'setups' && S.setup) { S.setup = null; S.openEdit = null; render(); return; }
    if (S.view === 'admin' && S.editSetup) { S.editSetup = null; render(); return; }
    if (S.view !== 'list') { S.q = ''; go('list'); }
  }
  let backTrap = false;
  function trapBack() {
    if (backTrap) return;
    backTrap = true;
    try {
      history.replaceState({ van: 0 }, '');
      history.pushState({ van: 1 }, '');
      window.addEventListener('popstate', () => { handleBack(); history.pushState({ van: 1 }, ''); });
    } catch (e) {}
  }

  // ---------- bottom bar ----------
  let lastTap = { v: '', t: 0 };
  function navTap(view) {
    const now = Date.now();
    const again = lastTap.v === view && now - lastTap.t < 450;   // double tap
    lastTap = { v: view, t: now };
    S.q = ''; S.orderQ = ''; S.editSetup = null; S.openEdit = null; S.sel = null;
    if (again || S.view === view) { S.openCats.clear(); S.openSizes.clear(); S.cat = 'All'; S.size = ''; S.setup = null; }   // start the list over, groups closed
    if (view === 'setups' && S.view !== 'setups') S.setup = null;
    go(view);
  }
  function bar() {
    const act = v => S.view === v || (v === 'list' && (S.view === 'check' || S.view === 'garage'));
    const b = (v, txt) => h('button', { class: act(v) ? 'on' : '', onclick: () => navTap(v) }, txt);
    const vs = b('list', 'Stock list');
    // long press "Van stock" = Storage
    let t = null, fired = false;
    const startLP = () => { fired = false; clearTimeout(t); if (!storageOn()) return; t = setTimeout(() => { fired = true; if (navigator.vibrate) navigator.vibrate(20); S.q = ''; S.sel = null; S.size = ''; go('garage'); }, 550); };
    const stopLP = () => clearTimeout(t);
    vs.addEventListener('touchstart', startLP, { passive: true });
    vs.addEventListener('mousedown', startLP);
    ['touchend', 'touchmove', 'touchcancel', 'mouseup', 'mouseleave'].forEach(ev => vs.addEventListener(ev, stopLP));
    vs.addEventListener('click', e => { if (fired) { fired = false; e.stopImmediatePropagation(); } }, true);
    vs.addEventListener('contextmenu', e => e.preventDefault());
    vs.innerHTML = '<svg class="homei" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>';
    vs.append(S.view === 'garage' ? 'Storage' : 'Stock list');
    const n = nowLines().length + custNow().length;
    // Dec 30: Customer jobs in the third place; Job setups only when switched on in Settings › Setups
    return h('nav', { class: 'bar' }, vs, b('order', 'Order list' + (n ? ' (' + n + ')' : '')), b('jobs', 'Customer jobs'), S.ui && S.ui.setupsBtn ? b('setups', 'Job setups') : '');
  }

  // ---------- start ----------
  async function start() {
    try {
      const st = await api('status');
      if (!st.in) { S.view = 'login'; return render(); }
      await load();
      S.view = 'list'; render(); trapBack();
    } catch (e) {
      if (e.message === 'Please log in again.') return;
      S.view = 'error';
      app.innerHTML = '';
      app.append(h('div', { class: 'login' }, h('h1', null, 'Van Stock'), h('p', null, "You're logged in, but the stock list didn't load:"), h('p', { class: 'err' }, e.message), h('button', { class: 'btn', onclick: start }, 'Try again')));
    }
  }
  start();
})();
