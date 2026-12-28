/* SEO dashboard. Home shows only up or down and four numbers; everything else opens with a tap. */
let D = null, R = null, P = 'w', lim = 40, find = '', chip = 'all', busy = false, picked = {};
const $ = id => document.getElementById(id), app = $('app');
const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
const num = n => Math.round(n).toLocaleString('en-CA'), many = (n, a, b) => num(n) + ' ' + (n === 1 ? a : b);
const MN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'], day = s => s ? MN[+s.slice(5, 7) - 1] + ' ' + +s.slice(8, 10) : '';
const tc = s => s.replace(/(^|\s)(?!(?:in|for|of|and|the|near|to)\s)\p{Ll}/gu, m => m.toUpperCase());
const cap = s => s.charAt(0).toUpperCase() + s.slice(1), before = () => P === 'w' ? 'the week before' : 'the 4 weeks before';
const ICON = {list: 'M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01', star: 'M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z', key: 'M11 4a7 7 0 100 14 7 7 0 000-14zM20 20l-4-4', page: 'M6 3h8l5 5v13H6zM14 3v5h5M9 13h7M9 17h7', check: 'M4 12l5 5L20 6', bars: 'M5 20V11M12 20V4M19 20v-6', mail: 'M3 6h18v12H3zM3 7l9 7 9-7', heart: 'M12 3a6 6 0 016 6c0 5-6 12-6 12S6 14 6 9a6 6 0 016-6zM12 7a2 2 0 100 4 2 2 0 000-4z', go: 'M9 5l7 7-7 7', back: 'M15 5l-7 7 7 7', up: 'M12 20V5M5 11l7-7 7 7', down: 'M12 4v15M5 13l7 7 7-7', same: 'M4 12h16M14 6l6 6-6 6'};
const ic = n => `<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="${ICON[n]}"/></svg>`;

async function api(a, body) {
  const r = await fetch('/seo/api.php?a=' + a, body === undefined ? {cache: 'no-store'} : {method: 'POST', headers: {'Content-Type': 'application/json', 'X-Seo': '1'}, body: JSON.stringify(body)});
  let j; try { j = await r.json(); } catch (e) { throw new Error('No answer from the website. Try again.'); }
  if (j.login) { D = null; login(); throw new Error(''); }
  if (!j.ok) throw new Error(j.error || 'Something went wrong. Try again.');
  return j;
}
let tt; function toast(t) { if (!t) return; $('toast').textContent = t; $('toast').hidden = false; clearTimeout(tt); tt = setTimeout(() => $('toast').hidden = true, 3500); }

// ---------- Login ----------
function login() {
  shut(); app.innerHTML = `<div class="login"><h1>Website on Google</h1><p>Your private report</p><button class="btn pri" id="ls">Send code to my phone</button>
    <form id="lf" hidden><input id="lc" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="Code" aria-label="6-digit code"><button class="btn pri">Open</button></form><div class="err" id="le" role="alert"></div></div>`;
  $('ls').onclick = async e => { const b = e.target; b.disabled = true; $('le').textContent = ''; try { await api('send_code', {}); $('lf').hidden = false; b.className = 'btn'; b.textContent = 'Send a new code'; $('lc').focus(); } catch (x) { $('le').textContent = x.message; } b.disabled = false; };
  let going = false; const go = async () => { if (going) return; going = true; $('le').textContent = ''; try { await api('verify', {code: $('lc').value.trim()}); await load(); } catch (x) { if ($('le')) { $('le').textContent = x.message; $('lc').value = ''; } } going = false; };
  $('lf').onsubmit = e => { e.preventDefault(); go(); }; $('lc').oninput = () => { if (/^\d{6}$/.test($('lc').value.trim())) go(); };
}

// ---------- Small pieces ----------
const has = () => !!(R && R.google.state === 'ok');
/** Change of a count. */
function diff(now, was) { const d = now - was; return !d ? '<span class="ch same">Same as before</span>' : `<span class="ch ${d > 0 ? 'up' : 'down'}">${d > 0 ? '▲' : '▼'} ${num(Math.abs(d))} ${d > 0 ? 'more' : 'less'}</span>`; }
/** Change of a place on Google: a smaller number is better. */
function move(now, was) { if (!was) return ''; const d = Math.round(was) - Math.round(now); return !d ? '<span class="ch same">same</span>' : `<span class="ch ${d > 0 ? 'up' : 'down'}">${d > 0 ? '▲' : '▼'} ${Math.abs(d)}</span>`; }
const pageNo = p => 'page ' + Math.ceil(Math.max(1, Math.round(p)) / 10);
const seen = v => 'Seen ' + many(v[1], 'time', 'times') + ', ' + many(v[0], 'click', 'clicks');
const path = u => u.replace('https://fatehplumelec.com', '') || '/';
const BAD = {
  dead: ['Does not open', 'Visitors see an error.'], moved: ['Moved to another address', 'The site map should list the new address.'], hidden: ['Hidden from Google', 'The page tells Google to stay away.'],
  canon: ['Points to another page', 'It tells Google that another page is the main one.'], notitle: ['No title', 'Google shows the title as the blue line.'], sametitle: ['Same title as another page', 'Each page needs its own title.'],
  longtitle: ['Title is too long', 'Google cuts the end off.'], nodesc: ['No description', 'The grey text under the title on Google.'], samedesc: ['Same description as another page', 'Each page needs its own description.'],
  noh1: ['No main heading', 'The page needs one big heading.'], thin: ['Very little text', 'Google likes pages that explain the job well.'], noalt: ['Photo without a description', 'Google can not read what the photo shows.'],
  badld: ['Broken info for Google', 'The hidden details for Google have a mistake.'], slow: ['Opened slowly', 'It took more than 3 seconds.'], alone: ['No other page links to it', 'Link to it from a related page.']};
const SMALL = ['longtitle', 'noalt', 'samedesc', 'moved'];
/** Google's own words -> plain words. */
function why(p) {
  const s = p.why.toLowerCase();
  if (/crawled - currently not/.test(s)) return ['Google read it, but left it out', 'Add more useful text and photos, and link to it from other pages.'];
  if (/discovered - currently not/.test(s)) return ['Google knows it, but has not read it yet', 'Link to it from your main pages. It often takes some weeks.'];
  if (/unknown to google/.test(s)) return ['Google has not found it yet', 'Link to it from your main pages. New pages take some weeks.'];
  if (/duplicate|alternate/.test(s)) return ['Google thinks it is a copy of another page', 'Give it its own text.'];
  if (/noindex/.test(s)) return ['The page tells Google to stay away', 'Ask Claude to remove that.'];
  if (/robots/.test(s)) return ['Google is blocked from this page', 'Ask Claude to open it.'];
  if (/redirect/.test(s)) return ['It sends visitors to another page', 'The other page can show instead.'];
  if (/404|soft 404/.test(s)) return ['Google got an error there', 'Ask Claude to look at the page.'];
  if (/5xx|server/.test(s)) return ['The website did not answer Google', 'Usually fixed at the next visit.'];
  return ['Not on Google', p.why];
}

// ---------- Home ----------
function range(t) { return day(t.from) + ' to ' + day(t.to); }
function home() {
  let h = `<div class="top"><h1>Your website on Google</h1>${has() ? `<div class="seg" role="group" aria-label="Compare"><button data-p="w" class="${P === 'w' ? 'on' : ''}">Week</button><button data-p="m" class="${P === 'm' ? 'on' : ''}">4 weeks</button></div>` : ''}</div>`;
  if (!R) return app.innerHTML = h + `<div class="box pad"><h2>No report yet</h2><p class="mut" style="margin:6px 0 16px">The first one takes a few minutes.</p><button class="btn pri" data-do="run">Make the first report</button><p class="mut small" id="say" style="margin-top:10px"></p></div>`;
  const S = R.site;
  if (has()) {
    const n = R.total[P], b = R.total['p' + P], [sg, say, note] = D.verdict[P], c = n.c - b.c, on = S.on, was = R.before && R.before.on;
    h += `<div class="hero ${sg > 0 ? 'up' : sg < 0 ? 'down' : ''}"><span class="ar">${ic(sg > 0 ? 'up' : sg < 0 ? 'down' : 'same')}</span><div><h2>${esc(say)}</h2><p>${many(n.c, 'click', 'clicks')} from Google, ${c ? num(Math.abs(c)) + (c > 0 ? ' more' : ' less') + ' than' : 'the same as'} ${before()}.</p>${note ? `<p>${esc(note)}</p>` : ''}<p class="small mut">${range(n)}</p></div></div>
    <div class="tiles">
      <div class="tile"><span class="l">Clicks</span><span class="n">${num(n.c)}</span>${diff(n.c, b.c)}<span class="x">Someone saw you on Google and opened your site</span></div>
      <div class="tile"><span class="l">Seen</span><span class="n">${num(n.i)}</span>${diff(n.i, b.i)}<span class="x">Times your site came up in a search</span></div>
      <div class="tile"><span class="l">Average place</span><span class="n">${n.i ? Math.round(n.p) : '–'}</span>${n.i && b.i ? (Math.round(n.p) === Math.round(b.p) ? '<span class="ch same">Same as before</span>' : move(n.p, b.p).replace(/(\d+)<\/span>$/, (m, x) => x + (Math.round(b.p) > Math.round(n.p) ? ' better' : ' lower') + '</span>')) : '<span></span>'}<span class="x">1 is the top. Places 1 to 10 are page 1</span></div>
      <div class="tile"><span class="l">Pages on Google</span>${on === null ? '<span class="n">–</span><span></span><span class="x">Google has not answered about the pages yet</span>' : `<span class="n">${num(on)} <small>of ${num(S.asked)}</small></span>${was == null ? '<span></span>' : diff(on, was)}<span class="x">Only these can be found in a search</span>`}</div>
    </div>`;
  } else h += setup();
  const kw = has() ? R.kw[P] : [], mine = has() ? mineList() : [], p1 = mine.filter(x => x.v && Math.round(x.v[2]) <= 10).length, big = checkGroups().filter(x => !SMALL.includes(x.b)).length, door = (go, icon, t, s, hot) => `<button class="door ${hot ? 'hot' : ''}" data-go="${go}"><span class="ico">${ic(icon)}</span><span><b>${t}</b><span class="s">${s}</span></span>${ic('go')}</button>`;
  h += '<div class="doors">';
  h += door('do', 'list', 'What to do first', R.todo.length ? many(R.todo.length, 'thing', 'things') + ', most important on top' : 'Nothing right now', R.todo.length > 0);
  if (has()) h += door('mine', 'star', 'My keywords', p1 + ' of ' + mine.length + ' on page 1') + door('all', 'key', 'All keywords', many(kw.length, 'search shows', 'searches show') + ' your site');
  h += door('pages', 'page', 'Pages', has() && S.on !== null ? num(S.on) + ' of ' + num(S.pages) + ' on Google' : num(S.pages) + ' pages');
  h += door('check', 'check', 'Website check', big ? many(big, 'thing', 'things') + ' to repair' : 'All ' + num(S.pages) + ' pages open');
  if (has() && R.trend.length > 1) h += door('weeks', 'bars', 'Week by week', 'The last ' + R.trend.length + ' weeks');
  if (R.reviews) h += door('reviews', 'heart', 'Google reviews', R.reviews.stars + ' stars, ' + num(R.reviews.count) + ' reviews');
  h += door('mail', 'mail', 'Monday email', D.mail_on ? 'On, every Monday at 8 AM' : 'Off');
  h += `</div><div class="foot"><p>Checked ${esc(R.at)} <button class="link" data-do="run">Check again</button></p><p id="say"></p><p>Counts searches made in Canada.<br>Competitors and your place on Google Maps are not here yet.</p></div>`;
  app.innerHTML = h;
}
function setup() {
  const st = R.google.state, copy = (t, l) => `<div class="copy"><span>${esc(t)}</span><button class="btn" data-copy="${esc(t)}">Copy</button></div>`;
  if (st === 'error' || st === 'empty') return `<div class="hero"><div><h2>${st === 'empty' ? 'Google has no search numbers yet' : 'Google did not answer'}</h2><p>${st === 'empty' ? 'They usually show up after two or three days.' : 'The pages were still checked. Try again in a few minutes.'}</p><button class="btn pri" data-do="run" style="margin-top:14px">Check again</button></div></div>`;
  const api = 'https://console.cloud.google.com/apis/library/searchconsole.googleapis.com?project=' + encodeURIComponent(D.project || '');
  const add = `<li>Open <a href="https://search.google.com/search-console" target="_blank" rel="noopener">Search Console</a> with your personal Gmail and choose fatehplumelec.com.</li><li>Tap <b>Settings</b>, then <b>Users and permissions</b>.</li><li>Tap <b>Add user</b> and paste this:${copy(D.robot)}</li><li>Choose <b>Full</b>, then tap <b>Add</b>.</li>`, sw = st === 'api_off' ? `<li><a href="${esc(api)}" target="_blank" rel="noopener">Open this Google page</a> with your business Gmail and tap <b>Enable</b>.</li>` : '';
  return `<div class="box pad"><h2>${sw ? 'Two small steps left at Google' : 'One step left at Google'}</h2><p class="mut" style="margin-top:4px">You do this once. Then your clicks and keywords show up here.</p><ol class="steps">${sw}${add}<li>Come back here and tap <b>Check again</b>.</li></ol><button class="btn pri" data-do="run">Check again</button><p class="mut small" id="say2" style="margin-top:10px"></p></div>`;
}
async function run() {
  if (busy) return; busy = true; let first = true, fails = 0;
  const say = t => ['say', 'say2'].forEach(i => { if ($(i)) $(i).textContent = t; });
  document.querySelectorAll('[data-do=run]').forEach(b => b.disabled = true); say('Checking. You can leave this page open, it takes 2 to 4 minutes.');
  try {
    for (;;) {
      let j; try { j = await api('run', {start: first}); fails = 0; } catch (e) { if (!D || ++fails > 3) throw e; await new Promise(r => setTimeout(r, 4000)); continue; }
      first = false;
      if (j.state === 'more') { say(j.say); continue; }
      if (j.state === 'busy') { await new Promise(r => setTimeout(r, 4000)); continue; }
      if (j.state === 'nothing due') toast('It was checked a few minutes ago.'); break;
    }
    busy = false; await load(); return;
  } catch (e) { toast(e.message); }
  busy = false; draw();
}

// ---------- Keywords ----------
const words = s => s.toLowerCase().replace(/[^\p{L}\p{N} ]/gu, ' ').split(/\s+/).filter(w => w && !['in', 'the', 'a', 'for', 'of', 'and', 'on', 'ontario'].includes(w)).map(w => w.length > 3 ? w.replace(/s$/, '') : w).sort().join(' ');
/** My own keywords: the same words in another order count as the same search. */
function mineList() {
  const by = {}; R.kw[P].forEach(k => (by[words(k[0])] = by[words(k[0])] || []).push(k));
  return D.keywords.map(q => {
    const l = by[words(q)] || [], add = n => { const x = l.map(k => k[n]).filter(Boolean); if (!x.length) return null; const i = x.reduce((s, v) => s + v[1], 0); return [x.reduce((s, v) => s + v[0], 0), i, i ? x.reduce((s, v) => s + v[2] * v[1], 0) / i : 0]; };
    return {q, v: add(1), b: add(2), pg: l.length ? l[0][3] : -1, l};
  });
}
const place = (v, b) => `<span class="place"><b>${Math.round(v[2])}</b>${b ? move(v[2], b[2]) : '<span class="ch same">new</span>'}</span>`;
const kwRow = (k, n) => `<button class="row" data-kw="${n}"><span class="t"><b>${esc(k[0])}</b><span>${seen(k[1])}</span></span>${place(k[1], k[2])}</button>`;
function head(t, s) { return `<button class="back" data-go="">${ic('back')} Back</button><div class="head"><h1>${t}</h1><p>${s}</p></div>`; }
const when = () => (P === 'w' ? 'Last 7 days' : 'Last 4 weeks') + ', ' + range(R.total[P]);
const segs = () => `<div class="seg" style="margin-bottom:14px"><button data-p="w" class="${P === 'w' ? 'on' : ''}">Week</button><button data-p="m" class="${P === 'm' ? 'on' : ''}">4 weeks</button></div>`;
function mine() {
  const l = mineList();
  app.innerHTML = head('My keywords', 'The big number is your place on Google. 1 is the top.') + segs() + `<form class="addk" id="addk"><input class="find" id="nk" maxlength="80" placeholder="Add a keyword" aria-label="Add a keyword"><button class="btn pri">Add</button></form><div class="box">` +
    (l.map((x, n) => `<div class="row"><button class="t" data-mine="${n}" style="background:none;border:0;text-align:left;padding:0"><b>${esc(tc(x.q))}</b>${x.v ? `<span>${cap(pageNo(x.v[2]))} on Google. ${seen(x.v)}</span>` : '<span class="tag n">Not seen in any search</span>'}</button>${x.v ? place(x.v, x.b) : ''}<button class="del" data-del="${n}" aria-label="Remove ${esc(x.q)}">×</button></div>`).join('') || '<p class="empty">Add the searches you want to be found for.</p>') +
    `</div><p class="mut small">“Not seen” means nobody in Canada was shown your site for these words in this time.</p>`;
  $('addk').onsubmit = async e => { e.preventDefault(); const v = $('nk').value.trim(); if (!v) return; await setting('add', v); mine(); $('nk').focus(); };
}
async function setting(what, value) { try { const j = await api('set', {what, value}); D.keywords = j.keywords; D.mail_on = j.mail_on; D.mail_next = j.mail_next; } catch (e) { toast(e.message); } }
function keywords() {
  const K = R.kw[P], F = {all: ['All', () => 1], up: ['Went up', k => k[2] && Math.round(k[2][2]) > Math.round(k[1][2])], down: ['Went down', k => k[2] && Math.round(k[2][2]) < Math.round(k[1][2])], p1: ['Page 1', k => Math.round(k[1][2]) <= 10], near: ['Almost page 1', k => Math.round(k[1][2]) > 10 && Math.round(k[1][2]) <= 20], fresh: ['New', k => !k[2]]};
  list('All keywords', 'What people typed when your site came up. The big number is your place.', K, F, k => k[0].includes(find.toLowerCase()), kwRow, 'Google leaves out some very rare searches.', true);
}
function list(title, sub, all, F, match, row, note, seg) {
  if (!F[chip]) chip = 'all';
  const rows = all.map((x, n) => [x, n]).filter(([x]) => F[chip][1](x) && (!find || match(x)));
  app.innerHTML = head(title, sub) + (seg && has() ? segs() : '') + `<input class="find" id="find" type="search" placeholder="Search" aria-label="Search" value="${esc(find)}"><div class="chips">` + Object.keys(F).map(k => { const n = all.filter(F[k][1]).length; return n || k === 'all' ? `<button class="chip ${k === chip ? 'on' : ''}" data-chip="${k}">${F[k][0]} <span>${num(n)}</span></button>` : ''; }).join('') +
    `</div>${rows.length ? `<div class="box">${rows.slice(0, lim).map(([x, n]) => row(x, n)).join('')}</div>` : '<p class="empty">Nothing here.</p>'}${rows.length > lim ? '<button class="btn more" data-do="more">Show more</button>' : ''}${note ? `<p class="mut small">${note}</p>` : ''}`;
  $('find').oninput = e => { find = e.target.value; lim = 40; draw(); const f = $('find'); f.focus(); f.setSelectionRange(find.length, find.length); };
}

// ---------- Pages ----------
const pageTag = p => p.extra ? '<span class="tag n">Old address</span>' : p.on === 0 ? '<span class="tag a">Not on Google</span>' : p.bad.includes('dead') ? '<span class="tag r">Does not open</span>' : '';
const pageRow = (p, n) => `<button class="row" data-page="${n}"><span class="t"><b>${esc(p.n)}</b><span>${p[P] ? seen(p[P]) : has() ? 'Not seen in a search' : esc(path(p.u))}</span> ${pageTag(p)}</span>${p[P] ? place(p[P], p['p' + P]) : ''}</button>`;
function pages() {
  const F = {all: ['All', () => 1], off: ['Not on Google', p => p.on === 0], down: ['Went down', p => p[P] && p['p' + P] && Math.round(p['p' + P][2]) < Math.round(p[P][2])], bad: ['Has a problem', p => p.bad.some(b => !SMALL.includes(b))], shop: ['Shop', p => p.shop], main: ['Services and blog', p => !p.shop && !p.extra]};
  const o = R.pages.map((p, n) => n).sort((a, b) => { const x = R.pages[a][P], y = R.pages[b][P]; return (y ? y[1] : -1) - (x ? x[1] : -1); });
  if (!F[chip]) chip = 'all';
  list('Pages', has() ? 'Tap a page to see its keywords. The big number is its place on Google.' : 'Tap a page to see what was found.', o.map(n => R.pages[n]), F, p => (p.n + ' ' + path(p.u)).toLowerCase().includes(find.toLowerCase()), p => pageRow(p, R.pages.indexOf(p)), '', true);
}
function open(html) { $('sheet').innerHTML = `<div class="in" role="dialog" aria-modal="true"><button class="close" data-do="shut" aria-label="Close">×</button>${html}</div>`; $('sheet').hidden = false; document.body.style.overflow = 'hidden'; $('sheet').querySelector('.close').focus({preventScroll: true}); }
function shut() { $('sheet').hidden = true; document.body.style.overflow = ''; }
const three = v => v ? `<div class="facts"><div><b>${Math.round(v[2])}</b>Place</div><div><b>${num(v[1])}</b>Times seen</div><div><b>${num(v[0])}</b>Clicks</div></div>` : '';
function pageSheet(n) {
  const p = R.pages[n], k = has() ? R.on.filter(x => x[0] === n) : [], w = p.on === 0 ? why(p) : null;
  open(`<h2>${esc(p.n)}</h2><p><a class="link" style="padding-left:0" href="${esc(p.u)}" target="_blank" rel="noopener">Open the page</a></p>${p.on === 1 ? `<span class="tag g">On Google</span> <span class="mut small">${p.seen ? 'Google last read it on ' + day(p.seen) : ''}</span>` : ''}` + three(p.m) + (p.m ? '<p class="mut small" style="margin-top:6px">Last 4 weeks</p>' : '') +
    (w ? `<div class="why"><b>${esc(w[0])}</b>${esc(w[1])}</div>` : '') + (p.extra ? '<div class="why"><b>This address is not in your site map</b>It is an old address, or a page you do not list. It still shows on Google.</div>' : '') + p.bad.map(b => `<div class="why"><b>${BAD[b][0]}</b>${BAD[b][1]}</div>`).join('') +
    (has() ? `<h3>Keywords this page shows for</h3>${k.length ? `<div class="box">${k.slice(0, 60).map(x => `<div class="row"><span class="t"><b>${esc(x[1])}</b><span>${seen([x[2], x[3]])}</span></span><span class="place"><b>${Math.round(x[4])}</b></span></div>`).join('')}</div>` : '<p class="mut">None in the last 4 weeks.</p>'}` : ''));
}
function kwSheet(q, l) {
  const names = l.map(k => k[0]), on = R.on.filter(x => names.includes(x[1])), get = p => { const k = R.kw[p].filter(x => names.includes(x[0])); const i = k.reduce((s, x) => s + x[1][1], 0); return i ? [k.reduce((s, x) => s + x[1][0], 0), i, k.reduce((s, x) => s + x[1][2] * x[1][1], 0) / i] : null; };
  const blk = (t, v) => `<h3>${t}</h3>${v ? three(v) : '<p class="mut">Not seen.</p>'}`;
  open(`<h2>${esc(tc(q))}</h2>` + blk('Last 7 days', get('w')) + blk('Last 4 weeks', get('m')) + (names.length > 1 ? `<p class="mut small" style="margin-top:10px">Together: ${names.map(esc).join(', ')}</p>` : '') +
    `<h3>${on.length === 1 ? 'Page that shows' : 'Pages that show'}</h3>${on.length ? `<div class="box">${on.slice(0, 20).map(x => x[0] >= 0 ? `<button class="row" data-page="${x[0]}"><span class="t"><b>${esc(R.pages[x[0]].n)}</b><span>${seen([x[2], x[3]])}</span></span><span class="place"><b>${Math.round(x[4])}</b></span></button>` : '').join('')}</div>` : '<p class="mut">None in the last 4 weeks.</p>'}`);
}

// ---------- To do, check, weeks, reviews, email ----------
function todo() {
  app.innerHTML = head('What to do first', 'Start at the top.') + (R.todo.length ? `<div class="box">${R.todo.map((t, n) => `<div class="todo"><span class="no">${n + 1}</span><div><h3>${esc(t.title)}</h3><p>${esc(t.do)}</p>${t.pages.length ? `<button class="link" data-todo="${n}">${t.pages.length === 1 ? 'See the page' : 'See the ' + t.pages.length + ' pages'}</button>` : ''}</div></div>`).join('')}</div>` : '<p class="empty">Nothing to do right now.</p>');
}
function pageList(title, sub, ns) { open(`<h2>${esc(title)}</h2><p class="mut" style="margin:6px 0 14px">${esc(sub)}</p><div class="box">${ns.map(n => { const p = R.pages[n], w = p.on === 0 ? why(p)[0] : path(p.u); return `<button class="row" data-page="${n}"><span class="t"><b>${esc(p.n)}</b><span>${esc(w)}</span></span>${ic('go')}</button>`; }).join('')}</div>`); }
function checkGroups() { const g = {}; R.pages.forEach((p, n) => p.bad.forEach(b => (g[b] = g[b] || []).push(n))); const l = Object.keys(BAD).filter(b => g[b]).map(b => ({b, ns: g[b]})); if (R.broken.length) l.unshift({b: 'broken', ns: []}); return l.sort((x, y) => SMALL.includes(x.b) - SMALL.includes(y.b)); }
function check() {
  const g = checkGroups(), S = R.site;
  app.innerHTML = head('Website check', 'Every page is opened and looked at once a week.') + `<div class="box"><div class="row"><span class="t"><b>Pages that open</b><span>${S.open === S.pages ? 'All of them' : num(S.pages - S.open) + ' do not open'}</span></span><span class="place"><b>${num(S.open)}</b></span></div>${S.on !== null ? `<button class="row" data-go="pages"><span class="t"><b>Pages on Google</b><span>${num(S.pages - S.on)} not there yet</span></span><span class="place"><b>${num(S.on)}</b></span></button>` : ''}</div>` +
    (g.length ? `<div class="head"><h1 style="font-size:21px">Can be better</h1></div><div class="box">${g.map(x => x.b === 'broken' ? `<button class="row" data-do="broken"><span class="t"><b>Links that go nowhere</b><span>A visitor who taps it sees an error.</span></span><span class="tag r">${R.broken.length}</span>${ic('go')}</button>` : `<button class="row" data-bad="${x.b}"><span class="t"><b>${BAD[x.b][0]}</b><span>${BAD[x.b][1]}</span></span><span class="tag ${SMALL.includes(x.b) ? 'n' : 'a'}">${many(x.ns.length, 'page', 'pages')}</span>${ic('go')}</button>`).join('')}</div>` : '<p class="empty">No problems found.</p>');
}
function weeks() {
  const T = R.trend, one = (k, t, w) => { const max = Math.max(1, ...T.map(x => x[k])), s = picked[k] == null ? T.length - 1 : picked[k]; return `<div class="box chart"><h3>${t}</h3><p class="pick"><b>${num(T[s][k])}</b> ${w}, ${range(T[s])}</p><div class="bars">${T.map((x, n) => `<button class="${n === s ? 'on' : ''}" data-bar="${k},${n}" aria-label="${range(x)}: ${num(x[k])}" title="${range(x)}: ${num(x[k])}"><i style="height:${x[k] / max * 100}%"></i></button>`).join('')}</div><div class="axis"><span>${day(T[0].from)}</span><span>${day(T[T.length - 1].to)}</span></div></div>`; };
  app.innerHTML = head('Week by week', 'Tap a bar to see that week.') + one('c', 'Clicks', 'clicks') + one('i', 'Times seen', 'times') + `<div class="box">${T.slice().reverse().map(x => `<div class="row"><span class="t"><b>${range(x)}</b><span>${seen([x.c, x.i])}</span></span><span class="place"><b>${x.i ? Math.round(x.p) : '–'}</b><span class="ch same">place</span></span></div>`).join('')}</div><p class="mut small">The average place can drop when your site starts to show for new searches. That is fine if clicks and times seen go up.</p>`;
}
function reviews() { const v = R.reviews; app.innerHTML = head('Google reviews', 'From your own daily review tracker.') + `<div class="tiles"><div class="tile"><span class="l">Stars</span><span class="n">${v.stars}</span><span class="x">Average of all reviews</span></div><div class="tile"><span class="l">Reviews</span><span class="n">${num(v.count)}</span><span class="x">On Google now</span></div><div class="tile"><span class="l">New</span><span class="n">${num(v.week)}</span><span class="x">In the 7 days before the last check</span></div><div class="tile"><span class="l">To answer</span><span class="n">${num(v.pending)}</span><span class="x">Low-star reviews still marked Pending in your tracker</span></div></div><p class="mut">Your place on Google Maps around Brampton is not here yet. Google does not give it out for free.</p>`; }
function mail() {
  app.innerHTML = head('Monday email', 'Goes to info@fatehplumelec.com, every Monday at 8 AM.') + `<div class="box pad sw"><span><b>Send it every Monday</b><br><span class="mut small" id="ms">${D.mail_on ? 'On. The next one goes out on ' + esc(D.mail_next) + '.' : 'Off. Nothing is sent.'}</span></span><button role="switch" aria-checked="${D.mail_on}" aria-label="Send it every Monday" data-do="mail"></button></div>` +
    (has() ? `<p class="mut small" style="margin:0 0 8px">This is how it looks:<br><b>${esc(D.mail.subject)}</b></p><div class="mail" id="sample"></div>` : '<p class="mut">The sample shows here once Google gives the numbers.</p>');
  const f = $('sample'); if (f) f.attachShadow({mode: 'open'}).innerHTML = '<div style="all:initial;display:block;pointer-events:none;line-height:1.4">' + D.mail.html + '</div>';   // built by our own server, every text in it escaped
}

// ---------- Moving around ----------
const V = {'': home, do: todo, mine, all: keywords, pages, check, weeks, reviews, mail}, NEED = ['mine', 'all', 'weeks'];
let at = null;
function draw() { if (!D) return; let v = location.hash.slice(1); if (!V[v] || !R || (NEED.includes(v) && !has()) || (v === 'reviews' && !R.reviews)) v = ''; if (v !== at) { at = v; lim = 40; find = ''; chip = 'all'; scrollTo(0, 0); } V[v](); }
addEventListener('hashchange', () => { shut(); draw(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') shut(); });
document.addEventListener('click', async e => {
  if (e.target === $('sheet')) return shut();
  const b = e.target.closest('button'); if (!b) return; const d = b.dataset;
  if ('go' in d) { if (d.go) location.hash = d.go; else if (history.length > 1 && at) { history.replaceState(null, '', '/seo/'); draw(); } }
  else if (d.p) { P = d.p; draw(); } else if (d.chip) { chip = d.chip; lim = 40; draw(); }
  else if (d.kw) { const k = R.kw[P][+d.kw]; kwSheet(k[0], [k]); } else if (d.mine) { const x = mineList()[+d.mine]; kwSheet(x.q, x.l); }
  else if (d.del) { const q = D.keywords[+d.del]; await setting('remove', q); mine(); toast('Removed “' + q + '”'); }
  else if (d.page) pageSheet(+d.page); else if (d.todo) { const t = R.todo[+d.todo]; t.pages.length === 1 ? pageSheet(t.pages[0]) : pageList(t.title, t.do, t.pages); }
  else if (d.bad) pageList(BAD[d.bad][0], BAD[d.bad][1], checkGroups().find(x => x.b === d.bad).ns);
  else if (d.bar) { const [k, n] = d.bar.split(','); picked[k] = +n; weeks(); }
  else if (d.copy) { try { await navigator.clipboard.writeText(d.copy); toast('Copied'); } catch (x) { toast('Hold the text to copy it.'); } }
  else if (d.do === 'shut') shut(); else if (d.do === 'more') { lim += 100; draw(); } else if (d.do === 'run') run();
  else if (d.do === 'mail') { b.disabled = true; await setting('mail', !D.mail_on); mail(); }
  else if (d.do === 'broken') open(`<h2>Links that go nowhere</h2><p class="mut" style="margin:6px 0 14px">Each line is a dead address and the pages that link to it.</p><div class="box">${R.broken.map(x => `<div class="row"><span class="t"><b>${esc(path(x.to))}</b><span>On ${x.on.length === 1 ? esc(path(x.on[0])) : many(x.on.length, 'page', 'pages') + ', for example ' + esc(path(x.on[0] || ''))}</span></span></div>`).join('')}</div>`);
});
async function load() { D = await api('data'); R = D.report; at = null; draw(); if (D.running && !busy) run(); }
load().catch(e => { if (e.message) app.innerHTML = `<p class="empty">${esc(e.message)}</p>`; });
