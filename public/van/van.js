// Van stock app. Talks to /van/api.php; the Google Sheet is the store.
(function () {
  'use strict';
  const S = { items: [], setups: [], view: 'list', q: '', showOff: false, cat: 'All', order: null, orderTitle: '', setup: null, adminTab: 'products', editSetup: null, photoV: Date.now() };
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
  function toast(msg, undo, err) {
    const t = document.getElementById('toast');
    t.innerHTML = '';
    t.className = err ? 'err' : '';
    t.append(h('span', null, msg));
    if (undo) t.append(h('button', { onclick: () => { t.hidden = true; undo(); } }, 'Undo'));
    t.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { t.hidden = true; }, undo ? 5000 : 3000);
  }
  const fmtN = n => (n === null || n === undefined || n === '') ? '–' : String(n);
  const MATERIALS = ['ABS', 'PVC', 'PEX', 'Copper', 'XFR', 'Push-fit', 'Brass'];
  const label = it => [it.size, MATERIALS.includes(it.cat) ? it.cat : '', it.fit].filter(Boolean).join(' ');
  const byId = id => S.items.find(i => i.id === id);
  const stockOf = it => it.cur === null ? 0 : it.cur;
  const isLow = it => it.on && it.min !== null && stockOf(it) < it.min;
  const photoUrl = (key, s) => '/van/photo.php?k=' + encodeURIComponent(key) + '&s=' + s + '&v=' + S.photoV;
  function matches(it, q) {
    if (!q) return true;
    const hay = (it.size + ' ' + it.cat + ' ' + it.fit + ' ' + it.notes).toLowerCase().replace(/["”]/g, '');
    return q.toLowerCase().replace(/["”]/g, '').split(/\s+/).filter(Boolean).every(w => hay.includes(w));
  }

  // ---------- data ----------
  async function load() {
    const j = await api('data');
    S.items = j.items; S.setups = j.setups;
  }
  const pending = {};
  function saveField(it, field, value, before) {
    const prev = it[field];
    it[field] = value;
    clearTimeout(pending[it.id + field]);
    pending[it.id + field] = setTimeout(async () => {
      try {
        await api('update', { id: it.id, fields: { [field]: value === null ? '' : value } });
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
    if (S.view === 'order') app.append(orderView());
    if (S.view === 'setups') app.append(setupsView());
    if (S.view === 'admin') app.append(adminView());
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

  function top(title, extra) {
    return h('div', { class: 'top' }, h('h1', null, title, extra || ''));
  }

  function listView() {
    const frag = document.createDocumentFragment();
    const cats = ['All', ...new Set(S.items.filter(it => it.on || S.showOff).map(it => it.cat))];
    if (!cats.includes(S.cat)) S.cat = 'All';
    const search = h('input', { class: 'search', type: 'search', placeholder: 'Search: 2 90, pex tee…', value: S.q });
    search.addEventListener('input', () => { S.q = search.value; drawRows(); });
    const off = h('input', { type: 'checkbox', checked: S.showOff, onchange: e => { S.showOff = e.target.checked; render(); } });
    const lowCount = S.items.filter(isLow).length;
    const header = h('div', { class: 'top' },
      h('h1', null, 'Van Stock', h('small', null, lowCount ? lowCount + ' below required' : '')),
      search,
      h('div', { class: 'opts' }, h('label', null, off, 'Include Off products')),
      h('div', { class: 'chips' }, cats.map(c => h('button', { class: 'chip' + (S.cat === c ? ' on' : ''), onclick: () => { S.cat = c; render(); } }, c))));
    const main = h('main');
    function drawRows() {
      main.innerHTML = '';
      const list = S.items.filter(it => (it.on || S.showOff) && matches(it, S.q) && (S.cat === 'All' || it.cat === S.cat));
      if (!list.length) {
        const onCount = S.items.filter(i => i.on).length;
        main.append(h('div', { class: 'empty' }, onCount ? 'Nothing matches.' : 'No products are On yet. Tick "Include Off products" to see all, or turn products On in Admin.'));
        return;
      }
      let last = '';
      for (const it of list) {
        if (it.cat !== last) { main.append(h('div', { class: 'cathead' }, it.cat)); last = it.cat; }
        main.append(itemRow(it));
      }
    }
    drawRows();
    frag.append(header, main);
    return frag;
  }

  function thumbEl(it) {
    const t = h('button', { class: 'thumb', 'aria-label': 'Photo', onclick: () => showPhoto(it) });
    if (it.photo) t.style.backgroundImage = 'url("' + photoUrl(it.photo, 't') + '")';
    else t.textContent = 'Coming soon';
    return t;
  }

  function itemRow(it) {
    const sub = [];
    if (!it.on) sub.push(h('span', { class: 'badge' }, 'Off'));
    sub.push('Need ' + fmtN(it.min));
    if (it.price !== null) sub.push(' · $' + it.price.toFixed(2));
    return h('div', { class: 'row' + (it.on ? '' : ' off') + (isLow(it) ? ' low' : '') },
      thumbEl(it),
      h('div', { class: 'info' }, h('div', { class: 'name' }, label(it)), h('div', { class: 'sub' }, sub)),
      h('button', { class: 'qty', 'data-q': it.id, onclick: () => qtySheet(it) }, fmtN(it.cur), h('small', null, 'in stock')));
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
      h('button', { class: 'btn', onclick: () => ov.remove() }, 'Close'), file);
    document.body.append(ov);
  }

  function resize(img, max) {
    const r = Math.min(1, max / Math.max(img.width, img.height));
    const c = document.createElement('canvas');
    c.width = Math.round(img.width * r); c.height = Math.round(img.height * r);
    c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
    return c.toDataURL('image/jpeg', 0.82);
  }
  async function uploadPhoto(it, f) {
    const url = URL.createObjectURL(f);
    const img = await new Promise((ok, bad) => { const i = new Image(); i.onload = () => ok(i); i.onerror = () => bad(new Error("Couldn't read that photo")); i.src = url; });
    const key = photoKey(it);
    const j = await api('photo', { key, thumb: resize(img, 220), full: resize(img, 1200) });
    URL.revokeObjectURL(url);
    S.photoV = Date.now();
    S.items.forEach(x => { if (photoKey(x) === j.key) x.photo = j.key; });
  }
  function photoKey(it) {
    return (it.cat + '-' + it.fit).toLowerCase().replace(/°/g, 'deg').replace(/"/g, 'in').replace(/×/g, 'x').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
  }

  // ---------- order ----------
  function groupName(it) { return [it.size, it.cat].filter(Boolean).join(' '); }
  function orderFromStock() {
    return S.items.filter(isLow).map(it => ({ id: it.id, qty: it.min - stockOf(it) }));
  }
  // "1-1/2"" -> 1.5, "3" × 2"" -> [3, 2]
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
      if (!grp) { grp = { key: g, name: groupName(it), it, pipe, parts: [] }; groups.push(grp); }
      grp.parts.push(it.fit + ' × ' + l.qty);
    }
    const rank = x => {
      const n = sizeNums(x.it.size);
      const mat = MAT_ORDER.indexOf(x.it.cat);
      return [x.pipe ? 1 : 0, n.length ? 0 : 1, n[0] || 0, n.length > 1 ? 1 : 0, n[1] || 0, mat < 0 ? 99 : mat];
    };
    groups.sort((a, b) => { const ra = rank(a), rb = rank(b); for (let i = 0; i < ra.length; i++) if (ra[i] !== rb[i]) return ra[i] - rb[i]; return 0; });
    const out = ['Plumbing Material List', ''];
    let n = 0, pipeHead = false;
    for (const x of groups) {
      if (x.pipe && !pipeHead) { out.push('', 'Pipe'); pipeHead = true; }
      out.push((++n) + '. ' + x.name + ': ' + x.parts.join(', '));
    }
    return out.join('\n');
  }
  function openOrder(lines, title) { S.order = lines; S.orderTitle = title || ''; go('order'); }

  function orderView() {
    const frag = document.createDocumentFragment();
    if (!S.order) S.order = orderFromStock();
    frag.append(top('Order list', h('small', null, S.orderTitle)));
    const main = h('main', { class: 'pad' });
    const ta = h('textarea');
    const refresh = () => { ta.value = orderText(S.order); };
    if (!S.order.length) main.append(h('div', { class: 'empty' }, 'Nothing is below required right now.'));
    const box = h('div', { class: 'card' });
    S.order.forEach((l, idx) => {
      const it = byId(l.id); if (!it) return;
      const q = h('input', { type: 'number', inputmode: 'numeric', min: '0', value: l.qty });
      q.addEventListener('input', () => { l.qty = Math.max(0, Math.round(+q.value || 0)); refresh(); });
      box.append(h('div', { class: 'oline' }, h('div', { class: 'info' }, h('div', { class: 'name' }, label(it)), h('div', { class: 'sub' }, 'In stock ' + stockOf(it) + (it.min !== null ? ' · Need ' + it.min : '') + ' · Order:')), q,
        h('button', { class: 'x', 'aria-label': 'Remove', onclick: () => { S.order.splice(idx, 1); render(); } }, '×')));
    });
    if (S.order.length) main.append(box);
    refresh();
    main.append(h('p', { class: 'note' }, 'You can also change the text below before sending.'), ta,
      h('button', { class: 'btn green', onclick: () => { window.location.href = 'https://wa.me/?text=' + encodeURIComponent(ta.value); } }, 'Send on WhatsApp'),
      h('button', { class: 'btn light', onclick: async () => {
        try { await navigator.clipboard.writeText(ta.value); toast('Copied'); } catch (e) { ta.select(); document.execCommand('copy'); toast('Copied'); }
      } }, 'Copy text'),
      h('button', { class: 'btn light', onclick: () => { S.order = orderFromStock(); S.orderTitle = ''; render(); } }, 'Start again from stock'));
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
      const st = setupStatus(s);
      frag.append(top(s.name, h('button', { class: 'back', onclick: () => { S.setup = null; render(); } }, '‹ Back')));
      const main = h('main', { class: 'pad' });
      if (s.note) main.append(h('p', { class: 'note' }, s.note));
      if (!st.rows.length) main.append(h('div', { class: 'empty' }, 'No products in this setup yet. Add them in Admin → Setups.'));
      const box = h('div', { class: 'card' });
      for (const r of st.rows) {
        const short = r.need - r.have;
        box.append(h('div', { class: 'oline' }, thumbEl(r.it), h('div', { class: 'info' }, h('div', { class: 'name' }, label(r.it)), h('div', { class: 'sub' }, 'Need ' + r.need + ' · In stock ' + r.have)),
          short > 0 ? h('span', { class: 'short' }, 'Short ' + short) : h('span', { class: 'ok' }, '✓')));
      }
      if (st.rows.length) main.append(box);
      const missing = st.rows.filter(r => r.need > r.have).map(r => ({ id: r.it.id, qty: r.need - r.have }));
      if (missing.length) main.append(h('button', { class: 'btn', onclick: () => openOrder(missing, s.name) }, 'Order what is missing (' + missing.length + ')'));
      frag.append(main);
      return frag;
    }
    frag.append(top('Setups'));
    const main = h('main', { class: 'pad' });
    if (!S.setups.length) main.append(h('div', { class: 'empty' }, 'No setups yet. Make one in Admin → Setups.'));
    for (const s of S.setups) {
      const st = setupStatus(s);
      main.append(h('button', { class: 'card', style: 'width:100%;text-align:left', onclick: () => { S.setup = s.name; render(); } },
        h('h3', null, s.name), h('div', { class: 'sub' }, st.total ? (st.ready === st.total ? h('span', { class: 'ok' }, 'All ' + st.total + ' ready') : h('span', { class: 'short' }, st.ready + ' of ' + st.total + ' ready')) : 'No products yet')));
    }
    frag.append(main);
    return frag;
  }

  // ---------- admin ----------
  function adminView() {
    const frag = document.createDocumentFragment();
    frag.append(top('Admin', h('button', { class: 'back', onclick: async () => { try { await api('logout', {}); } catch (e) {} S.view = 'login'; render(); } }, 'Log out')));
    const main = h('main', { class: 'pad' });
    main.append(h('div', { class: 'tabs' },
      h('button', { class: S.adminTab === 'products' ? 'on' : '', onclick: () => { S.adminTab = 'products'; S.editSetup = null; render(); } }, 'Products'),
      h('button', { class: S.adminTab === 'setups' ? 'on' : '', onclick: () => { S.adminTab = 'setups'; render(); } }, 'Setups')));
    if (S.adminTab === 'products') main.append(adminProducts()); else main.append(adminSetups());
    frag.append(main);
    return frag;
  }

  function adminProducts() {
    const wrap = h('div');
    const search = h('input', { class: 'search', type: 'search', placeholder: 'Search all products', value: S.q, style: 'border:1px solid #c9ced8' });
    const list = h('div');
    const draw = () => {
      list.innerHTML = '';
      const items = S.items.filter(it => matches(it, S.q)).slice(0, 300);
      for (const it of items) {
        const sw = h('label', { class: 'switch' }, h('input', { type: 'checkbox', checked: it.on, onchange: e => { saveField(it, 'on', e.target.checked, !e.target.checked); } }), h('span'));
        const num = (field, step) => {
          const i = h('input', { type: 'number', inputmode: 'decimal', min: '0', step, value: it[field] === null ? '' : it[field] });
          i.addEventListener('change', () => { const v = i.value === '' ? null : (field === 'price' ? Math.round(+i.value * 100) / 100 : Math.round(+i.value)); if (v === null || v >= 0) saveField(it, field, v); });
          return i;
        };
        list.append(h('div', { class: 'arow', 'data-q': it.id }, sw, thumbEl(it),
          h('div', { class: 'info' }, label(it)),
          h('div', null, num('min', '1'), h('div', { class: 'lab' }, 'Need')),
          h('div', null, num('price', '0.01'), h('div', { class: 'lab' }, 'Price $'))));
      }
    };
    search.addEventListener('input', () => { S.q = search.value; draw(); });
    draw();
    wrap.append(addForm(), search, h('p', { class: 'note' }, 'Switch = On (shows in the van list). Tap a picture to add a photo; it is used for every size.'), list);
    return wrap;
  }

  function addForm() {
    const cats = [...new Set(S.items.map(i => i.cat))];
    const cat = h('select', null, cats.map(c => h('option', null, c)), h('option', { value: '__new' }, 'New category…'));
    const newCat = h('input', { placeholder: 'New category name', hidden: true });
    cat.addEventListener('change', () => { newCat.hidden = cat.value !== '__new'; });
    const size = h('input', { placeholder: 'Size, e.g. 2" or 3" × 2" (can be empty)' });
    const fit = h('input', { placeholder: 'Fitting / item, e.g. 90°' });
    const min = h('input', { type: 'number', inputmode: 'numeric', placeholder: 'Required (optional)' });
    const price = h('input', { type: 'number', inputmode: 'decimal', step: '0.01', placeholder: 'Supplier price (optional)' });
    const body = h('div', { class: 'addform', hidden: true }, cat, newCat, size, fit, min, price,
      h('button', { class: 'btn', onclick: async () => {
        const c = cat.value === '__new' ? newCat.value.trim() : cat.value;
        try {
          await api('add', { cat: c, size: size.value.trim(), fit: fit.value.trim(), min: min.value, price: price.value });
          await load(); toast('Product added and turned On'); render();
        } catch (e) { toast(e.message, null, true); }
      } }, 'Add product'));
    return h('div', { class: 'card' }, h('button', { class: 'btn light', style: 'margin-top:0', onclick: () => { body.hidden = !body.hidden; } }, '+ Add a new product'), body);
  }

  function adminSetups() {
    const wrap = h('div');
    if (S.editSetup) return setupEditor();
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
    const box = h('div', { class: 'card', style: 'margin-top:10px' });
    e.items.forEach((x, idx) => {
      const it = byId(x.id); if (!it) return;
      const q = h('input', { type: 'number', inputmode: 'numeric', min: '1', value: x.qty });
      q.addEventListener('input', () => { x.qty = Math.max(1, Math.round(+q.value || 1)); });
      box.append(h('div', { class: 'oline' }, h('div', { class: 'info' }, h('div', { class: 'name' }, label(it)), h('div', { class: 'sub' }, 'In stock ' + stockOf(it) + (it.min !== null ? ' · Need ' + it.min : '') + ' · Order:')), q, h('button', { class: 'x', onclick: () => { e.items.splice(idx, 1); render(); } }, '×')));
    });
    if (!e.items.length) box.append(h('div', { class: 'sub' }, 'No products yet. Tap + Add product.'));
    wrap.append(name, note, box,
      h('button', { class: 'btn light', onclick: () => pickProducts(e.items.map(x => x.id), ids => { ids.forEach(id => { if (!e.items.find(x => x.id === id)) e.items.push({ id, qty: 1 }); }); render(); }) }, '+ Add products'),
      h('button', { class: 'btn', onclick: async () => {
        const nm = (e.name || '').trim();
        if (!nm) return toast('Give the setup a name', null, true);
        if (S.setups.some(s => s.name === nm && s.name !== e.oldName)) return toast('A setup with that name already exists', null, true);
        const one = { name: nm, note: e.note || '', items: e.items };
        const all = e.isNew ? S.setups.concat([one]) : S.setups.map(s => s.name === e.oldName ? one : s);
        try { await api('setups', { setups: all }); S.setups = all; S.editSetup = null; toast('Setup saved'); render(); } catch (err) { toast(err.message, null, true); }
      } }, 'Save setup'),
      h('button', { class: 'btn light', onclick: () => { S.editSetup = null; render(); } }, 'Cancel'));
    return wrap;
  }

  function pickProducts(already, cb) {
    const chosen = new Set();
    const list = h('div');
    const search = h('input', { class: 'search', type: 'search', placeholder: 'Search, then tick as many as you want', style: 'border:1px solid #c9ced8' });
    const addBtn = h('button', { class: 'btn', onclick: () => { shade.remove(); cb([...chosen]); } }, 'Add 0 products');
    const count = () => { addBtn.textContent = 'Add ' + chosen.size + ' product' + (chosen.size === 1 ? '' : 's'); addBtn.disabled = !chosen.size; };
    const draw = () => {
      list.innerHTML = '';
      const found = S.items.filter(it => matches(it, search.value)).slice(0, 120);
      if (!found.length) list.append(h('div', { class: 'sub', style: 'padding:10px 0' }, 'Nothing matches.'));
      found.forEach(it => {
        const have = already.includes(it.id);
        const box = h('input', { type: 'checkbox', checked: have || chosen.has(it.id), disabled: have, style: 'width:22px;height:22px;flex:none' });
        box.addEventListener('change', () => { box.checked ? chosen.add(it.id) : chosen.delete(it.id); count(); });
        list.append(h('label', { class: 'oline', style: 'cursor:pointer' }, box,
          h('div', { class: 'info' }, label(it) + (it.on ? '' : ' (Off)') + (have ? ' · already in setup' : ''))));
      });
    };
    search.addEventListener('input', draw);
    const shade = h('div', { class: 'shade', onclick: ev => { if (ev.target === shade) shade.remove(); } },
      h('div', { class: 'sheet' }, h('h2', null, 'Add products'), h('p', { class: 'note' }, 'Ticks stay when you search again.'), search, list,
        h('div', { style: 'position:sticky;bottom:-18px;background:#fff;padding-bottom:6px' }, addBtn, h('button', { class: 'btn light', onclick: () => shade.remove() }, 'Cancel'))));
    document.body.append(shade);
    draw(); count(); search.focus();
  }

  // ---------- bottom bar ----------
  function bar() {
    const low = S.items.filter(isLow).length;
    return h('nav', { class: 'bar' },
      h('button', { onclick: () => { S.setup = null; go(S.view === 'setups' ? 'list' : 'setups'); } }, S.view === 'setups' ? 'Stock' : 'Setups'),
      h('button', { class: 'main', onclick: () => { if (S.view === 'order') go('list'); else openOrder(orderFromStock()); } }, S.view === 'order' ? 'Back to stock' : 'Order list' + (low ? ' (' + low + ')' : '')),
      h('button', { onclick: () => { S.editSetup = null; go(S.view === 'admin' ? 'list' : 'admin'); } }, S.view === 'admin' ? 'Stock' : 'Admin'));
  }

  // ---------- start ----------
  async function start() {
    try {
      const st = await api('status');
      if (!st.in) { S.view = 'login'; return render(); }
      await load();
      S.view = 'list'; render();
    } catch (e) {
      if (e.message === 'Please log in again.') return;
      S.view = 'error';
      app.innerHTML = '';
      app.append(h('div', { class: 'login' }, h('h1', null, 'Van Stock'), h('p', null, "You're logged in, but the stock list didn't load:"), h('p', { class: 'err' }, e.message), h('button', { class: 'btn', onclick: start }, 'Try again')));
    }
  }
  start();
})();
