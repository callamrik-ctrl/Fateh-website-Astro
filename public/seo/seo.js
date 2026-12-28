/* SEO dashboard. Home shows only up or down and four numbers; everything else opens with a tap. */
let D = null, R = null, P = 'w', find = '', busy = false, picked = {};
const $ = id => document.getElementById(id), app = $('app');
const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
const num = n => Math.round(n).toLocaleString('en-CA'), many = (n, a, b) => num(n) + ' ' + (n === 1 ? a : b);
const MN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'], day = s => s ? MN[+s.slice(5, 7) - 1] + ' ' + +s.slice(8, 10) : '';
const tc = s => s.replace(/(^|\s)(?!(?:in|for|of|and|the|near|to)\s)\p{Ll}/gu, m => m.toUpperCase());
const cap = s => s.charAt(0).toUpperCase() + s.slice(1), before = () => P === 'w' ? 'the week before' : 'the 4 weeks before';
const ICON = {score: 'M9 11l3 3 8-8M20 12v7a1 1 0 01-1 1H5a1 1 0 01-1-1V5a1 1 0 011-1h10', list: 'M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01', star: 'M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z', key: 'M11 4a7 7 0 100 14 7 7 0 000-14zM20 20l-4-4', page: 'M6 3h8l5 5v13H6zM14 3v5h5M9 13h7M9 17h7', check: 'M4 12l5 5L20 6', pen: 'M4 20h4L19 9l-4-4L4 16zM13 7l4 4', bars: 'M5 20V11M12 20V4M19 20v-6', mail: 'M3 6h18v12H3zM3 7l9 7 9-7', heart: 'M12 3a6 6 0 016 6c0 5-6 12-6 12S6 14 6 9a6 6 0 016-6zM12 7a2 2 0 100 4 2 2 0 000-4z', go: 'M9 5l7 7-7 7', back: 'M15 5l-7 7 7 7', up: 'M12 20V5M5 11l7-7 7 7', down: 'M12 4v15M5 13l7 7 7-7', same: 'M4 12h16M14 6l6 6-6 6'};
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
/** The page's own address, as it stands after the name wherever a page is named. */
const addr = u => path(u) === '/' ? 'fatehplumelec.com' : path(u);
const BAD = {
  dead: ['Does not open', 'Visitors see an error.'], moved: ['Moved to another address', 'The site map should list the new address.'], hidden: ['Hidden from Google', 'The page tells Google to stay away.'],
  canon: ['Points to another page', 'It tells Google that another page is the main one.'], notitle: ['No title', 'Google shows the title as the blue line.'], sametitle: ['Same title as another page', 'Each page needs its own title.'],
  longtitle: ['Title is too long', 'Google cuts the end off.'], nodesc: ['No description', 'The grey text under the title on Google.'], samedesc: ['Same description as another page', 'Each page needs its own description.'], longdesc: ['Description is too long', 'Google cuts the end off.'], nomap: ['Not in the site map', 'Google finds it later that way.'],
  noh1: ['No main heading', 'The page needs one big heading.'], thin: ['Very little text', 'Google likes pages that explain the job well.'], noalt: ['Photo without a description', 'Google can not read what the photo shows.'],
  badld: ['Broken info for Google', 'The hidden details for Google have a mistake.'], slow: ['Opened slowly', 'It took more than 3 seconds.'], alone: ['No other page links to it', 'Link to it from a related page.']};
const SMALL = ['longtitle', 'longdesc', 'noalt', 'samedesc', 'moved'];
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
    h += `<div class="hero ${sg > 0 ? 'up' : sg < 0 ? 'down' : ''}"><span class="ar">${ic(sg > 0 ? 'up' : sg < 0 ? 'down' : 'same')}</span><div><h2>${esc(say)}</h2><p>${many(n.c, 'click', 'clicks')} from Google, ${c ? num(Math.abs(c)) + (c > 0 ? ' more' : ' less') + ' than' : 'the same as'} ${before()}.</p>${note ? `<p>${esc(note)}</p>` : ''}<p class="small mut">${range(n)}, all of Canada</p></div></div>
    <div class="tiles">
      <button class="tile" data-go="clicks"><span class="l">Clicks</span><span class="n">${num(n.c)}</span>${diff(n.c, b.c)}<span class="x">Someone saw you on Google and opened your site</span></button>
      <button class="tile" data-go="seen"><span class="l">Seen</span><span class="n">${num(n.i)}</span>${diff(n.i, b.i)}<span class="x">Times your site came up in a search</span></button>
      <button class="tile" data-go="place"><span class="l">Average place</span><span class="n">${n.i ? Math.round(n.p) : '–'}</span>${n.i && b.i ? (Math.round(n.p) === Math.round(b.p) ? '<span class="ch same">Same as before</span>' : move(n.p, b.p).replace(/(\d+)<\/span>$/, (m, x) => x + (Math.round(b.p) > Math.round(n.p) ? ' better' : ' lower') + '</span>')) : '<span></span>'}<span class="x">1 is the top. Places 1 to 10 are page 1</span></button>
      <button class="tile" data-go="check"><span class="l">Pages on Google</span>${on === null ? '<span class="n">–</span><span></span><span class="x">Google has not answered about the pages yet</span>' : `<span class="n">${num(on)} <small>of ${num(S.asked)}</small></span>${was == null ? '<span></span>' : diff(on, was)}<span class="x">Only these can be found in a search</span>`}</button>
    </div>`;
  } else h += setup();
  const kw = has() ? R.kw[P] : [], mine = has() ? mineList() : [], p1 = mine.filter(x => x.v && Math.round(x.v[2]) <= 10).length, big = checkGroups().filter(x => !SMALL.includes(x.b)).length, door = (go, icon, t, s, hot) => `<button class="door ${hot ? 'hot' : ''}" data-go="${go}"><span class="ico">${ic(icon)}</span><span><b>${t}</b><span class="s">${s}</span></span>${ic('go')}</button>`;
  h += '<div class="doors">';
  h += door('do', 'list', 'What to do first', R.todo.length ? many(R.todo.length, 'thing', 'things') + ', most important on top' : 'Nothing right now', R.todo.length > 0);
  if (has()) h += door('mine', 'star', 'My keywords', p1 + ' of ' + mine.length + ' on page 1') + door('all', 'key', 'All keywords', many(kw.length, 'search shows', 'searches show') + ' your site');
  h += door('pages', 'page', 'Pages', has() && S.on !== null ? num(S.on) + ' of ' + num(S.pages) + ' on Google' : num(S.pages) + ' pages');
  h += door('score', 'score', 'Page check', 'Title, description and 12 points for every page');
  const no = S.on === null ? 0 : S.asked - S.on; h += door('check', 'check', 'Problems', [no ? num(no) + ' pages not on Google' : '', big ? many(big, 'other thing', 'other things') : ''].filter(String).join(', ') || 'None found');
  if (CH().length) h += door('changes', 'pen', 'What was changed', many(new Set(CH().map(c => c.page)).size, 'page', 'pages') + ', last on ' + day(CH()[0].day));
  if (has() && R.trend.length > 1) h += door('weeks', 'bars', 'Week by week', 'The last ' + R.trend.length + ' weeks');
  if (R.reviews) h += door('reviews', 'heart', 'Google reviews', R.reviews.stars + ' stars, ' + num(R.reviews.count) + ' reviews');
  h += door('mail', 'mail', 'Monday email', D.mail_on ? 'On, every Monday at 8 AM' : 'Off');
  h += `</div><div class="foot"><p>Checked ${esc(R.at)} <button class="link" data-do="run">Check again</button></p><p id="say"></p><p>Counts searches in all of Canada. Google can not show one city alone.<br>Competitors and your place on Google Maps are not here yet.</p></div>`;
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
/** The rows of a keyword in one period: the exact words first. The same words in another order or with a small "in" stand in when the exact ones were hardly searched. */
const ways = (q, p) => { const w = words(q), l = R.kw[p].filter(k => words(k[0]) === w), x = l.find(k => k[0] === q); return x && (x[1][1] >= 3 || l.length === 1) ? [x, ...l.filter(k => k !== x)] : l; };
const mineList = () => D.keywords.map(q => { const l = ways(q, P), k = l[0]; return {q, v: k ? k[1] : null, b: k ? k[2] : null, pg: k ? k[3] : -1, n: k ? k[4] : 0, as: k && k[0] !== q ? k[0] : ''}; });
/* One list for every place: a line on top to sort by, and chips for what goes up or down.
   A row: {n: name, s: small line, t: tag, v: [clicks, seen, place] now, b: the same before, a: attributes of the button, x: button at the end} */
const LISTS = {}, HEADS = [['n', 'Name'], ['c', 'Clicks'], ['i', 'Seen'], ['p', 'Place'], ['d', 'Up / down']];
const step = r => r.v && r.b ? Math.round(r.b[2]) - Math.round(r.v[2]) : null;                       // + = came closer to the top
const KEY = {n: r => r.w === undefined ? r.n.toLowerCase() : -r.w, c: r => r.v ? r.v[0] : null, i: r => r.v ? r.v[1] : null, p: r => r.v && r.v[1] ? r.v[2] : null, d: step, sc: r => r.sc, tl: r => r.tl, dl: r => r.dl};
const DIR = {n: 1, c: -1, i: -1, p: 1, d: -1, sc: 1, tl: -1, dl: -1};                                                        // what the first click shows: A to Z, most, most, top place, went up most, fewest points, longest
const MOVES = {all: ['All', () => 1], up: ['Going up', r => step(r) > 0], down: ['Going down', r => step(r) < 0]};
/** rows, extra chips, and options: sort = first order, lim, empty text, moves = false hides the chips, find = search word. */
function table(id, rows, o = {}) { const was = LISTS[id]; LISTS[id] = {rows, o, sort: was ? was.sort : o.sort || 'i', dir: was ? was.dir : DIR[o.sort || 'i'], chip: was ? was.chip : 'all', lim: was ? was.lim : o.lim || 40}; return `<div data-list="${id}">${tableIn(id)}</div>`; }
function tableIn(id) {
  const L = LISTS[id], H = L.o.heads || HEADS, F = {...(L.o.heads ? {all: MOVES.all} : MOVES), ...(L.o.chips || {})}, k = KEY[L.sort], q = (L.o.find || '').toLowerCase();
  if (!F[L.chip]) L.chip = 'all';
  const rows = L.rows.filter(r => F[L.chip][1](r) && (!q || (r.n + ' ' + (r.f || '')).toLowerCase().includes(q))).sort((a, b) => { const x = k(a), y = k(b); return x === y ? (KEY.i(b) || 0) - (KEY.i(a) || 0) : x === null ? 1 : y === null ? -1 : (x < y ? -1 : 1) * L.dir; });
  const chips = L.o.moves === false || (!L.o.chips && !L.rows.some(r => step(r))) ? '' : `<div class="chips">${Object.keys(F).map(c => { const n = L.rows.filter(F[c][1]).length; return n || c in MOVES ? `<button class="chip ${c} ${c === L.chip ? 'on' : ''}" data-f="${id}:${c}">${c === 'up' ? '▲ ' : c === 'down' ? '▼ ' : ''}${F[c][0]} <span>${num(n)}</span></button>` : ''; }).join('')}</div>`;
  const cols = L.o.heads ? ' flat' : L.o.x ? ' hasx' : '';
  return chips + (rows.length ? `<div class="box"><div class="heads${cols}" role="group" aria-label="Sort by">${H.map(([h, t]) => `<button class="h-${h} ${h === L.sort ? 'on' : ''}" data-sort="${id}:${h}" aria-pressed="${h === L.sort}">${h === 'n' && L.o.name ? L.o.name : t}<i>${h === L.sort ? (L.dir * (h === 'p' || h === 'n' ? 1 : -1) > 0 ? '↓' : '↑') : '<s>↕</s>'}</i></button>`).join('')}</div>${rows.slice(0, L.lim).map(r => (L.o.row || line)(r, cols)).join('')}</div>` : '<p class="empty">Nothing here.</p>') +
    (rows.length > L.lim ? `<button class="btn more" data-more="${id}">Show more</button>` : '');
}
function line(r, cols) {
  const v = r.v && r.v[1] ? r.v : null, d = step(r), ch = !v ? '' : r.b ? move(v[2], r.b[2]) : r.b === null ? '<span class="ch same">new</span>' : '', el = r.a ? 'button' : 'div';
  return `<div class="line${cols}"><${el} class="cells" ${r.a || ''}><span class="t"><b>${esc(r.n)}</b>${r.u ? `<small>${esc(addr(r.u))}</small>` : ''}${v ? `<span class="sub">${seen(v)}</span>` : ''}${r.s ? `<span>${r.s}</span>` : ''}${r.t || ''}</span><span class="c">${v ? num(v[0]) : ''}</span><span class="c">${v ? num(v[1]) : ''}</span><span class="c big">${v ? Math.round(v[2]) : ''}</span><span class="c chg">${ch}</span></${el}>${r.x || ''}</div>`;
}
function relist(id) { const e = document.querySelector(`[data-list="${id}"]`); if (e) e.innerHTML = tableIn(id); }
/** The page of his that stands best for a keyword, and how many more show. The place in the list is the place of this page. */
const onPage = (n, c) => n >= 0 && R.pages[n] ? `<em>${ic('page')}<span>${esc(R.pages[n].n)}${c > 1 ? `, and ${c - 1} more` : ''}<small>${esc(addr(R.pages[n].u))}</small></span></em>` : '';
const kwLine = (k, n) => ({n: k[0], v: k[1], b: k[2], f: k[3] >= 0 && R.pages[k[3]] ? R.pages[k[3]].n : '', s: onPage(k[3], k[4]), a: `data-kw="${n}"`});
function head(t, s) { return `<button class="back" data-go="${location.hash.startsWith('#week-') ? 'weeks' : ''}">${ic('back')} Back</button><div class="head"><h1>${t}</h1><p>${s}</p></div>`; }
const segs = () => `<div class="seg" style="margin-bottom:14px"><button data-p="w" class="${P === 'w' ? 'on' : ''}">Week</button><button data-p="m" class="${P === 'm' ? 'on' : ''}">4 weeks</button></div>${has() ? `<p class="mut small" style="margin:-6px 0 12px">${range(R.total[P])}, searches in all of Canada</p>` : ''}`;
function mine() {
  const l = mineList();
  app.innerHTML = head('My keywords', 'Place 1 is the top of Google. It is the place of your best page, named under each keyword.') + segs() + `<form class="addk" id="addk"><input class="find" id="nk" maxlength="80" placeholder="Add a keyword" aria-label="Add a keyword"><button class="btn pri">Add</button></form>` +
    (l.length ? table('mine', l.map((x, n) => ({n: tc(x.q), v: x.v, b: x.b, s: x.v ? (x.as ? `Searched as “${esc(x.as)}”` : '') + onPage(x.pg, x.n) : '', t: x.v ? '' : '<span class="tag n">Not seen in any search</span>', a: `data-mine="${n}"`, x: `<button class="del" data-del="${n}" aria-label="Remove ${esc(x.q)}">×</button>`})), {x: true, name: 'Keyword'}) : '<div class="box"><p class="empty">Add the searches you want to be found for.</p></div>') +
    `<p class="mut small">“Not seen” means nobody in Canada was shown your site for these words in this time.</p>`;
  $('addk').onsubmit = async e => { e.preventDefault(); const v = $('nk').value.trim(); if (!v) return; await setting('add', v); mine(); $('nk').focus(); };
}
async function setting(what, value) { try { const j = await api('set', {what, value}); D.keywords = j.keywords; D.mail_on = j.mail_on; D.mail_next = j.mail_next; } catch (e) { toast(e.message); } }
function finder(id) { const f = $('find'); f.oninput = () => { find = f.value; LISTS[id].o.find = find; LISTS[id].lim = 40; relist(id); }; }
function keywords() {
  const place = (a, b) => r => r.v && Math.round(r.v[2]) >= a && Math.round(r.v[2]) <= b;
  app.innerHTML = head('All keywords', 'What people typed when your site came up. The place is that of your best page, named under each keyword.') + segs() + `<input class="find" id="find" type="search" placeholder="Search" aria-label="Search" value="${esc(find)}">` +
    table('all', R.kw[P].map(kwLine), {find, name: 'Keyword', chips: {p1: ['Page 1', place(1, 10)], near: ['Page 2', place(11, 20)], click: ['Got clicks', r => r.v[0] > 0], fresh: ['New', r => !r.b]}}) + '<p class="mut small">Google leaves out very rare searches. It counts all of Canada and can not show one city, but a keyword with “Brampton” in it is a search for Brampton.</p>';
  finder('all');
}

/** Where a number comes from. src = {t: total, kw: rows, pg: rows, label} */
let tab = 'kw';
const WHAT = {clicks: ['Clicks', 'c', 0], seen: ['Seen', 'i', 1], place: ['Average place', 'p', 2]};
function breakdown(what, src) {
  const [name, k, n] = WHAT[what], T = src.t, big = what === 'clicks' ? num(T.c) : what === 'seen' ? num(T.i) : T.i ? Math.round(T.p) : '–', rows = tab === 'kw' ? src.kw : src.pg, sum = n < 2 ? rows.reduce((s, r) => s + (r.v ? r.v[n] : 0), 0) : 0, left = n < 2 ? T[k] - sum : 0;
  const note = tab === 'kw' && left > 0 ? `This list holds ${num(sum)} of the ${num(T[k])}. Google hides the words of rare searches to protect people, so ${num(left)} ${what === 'clicks' ? (left === 1 ? 'click has' : 'clicks have') : 'have'} no keyword here.`
    : what === 'place' ? 'This is the average of every search together. Look at one keyword or page to see its real place.' : tab === 'pg' && left > 0 ? `This list holds ${num(sum)} of the ${num(T[k])}. Google did not say which page got the other ${num(left)}.` : tab === 'pg' && left < -1 ? 'Pages add up to a little more, because two of your pages can show in one search.' : '';
  return `<div class="top big1"><span><b>${big}</b> ${what === 'place' ? 'average place' : what === 'seen' ? 'times seen' : 'clicks'}<br><span class="mut small">${src.label}</span></span><div class="seg"><button data-tab="kw" class="${tab === 'kw' ? 'on' : ''}">Keywords</button><button data-tab="pg" class="${tab === 'pg' ? 'on' : ''}">Pages</button></div></div>${note ? `<p class="note">${note}</p>` : ''}` +
    table('from-' + tab, rows, {sort: k, name: tab === 'kw' ? 'Keyword' : 'Page', chips: {click: ['Got clicks', r => r.v && r.v[0] > 0]}});
}
const from = what => () => { app.innerHTML = head(WHAT[what][0], what === 'clicks' ? 'Which searches and pages brought them.' : what === 'seen' ? 'In which searches your site came up, and with which page.' : 'Where each keyword and page stands.') + segs() + breakdown(what, {t: R.total[P], kw: R.kw[P].map(kwLine), pg: R.pages.map((p, n) => pageLine(n)).filter(r => r.v), label: P === 'w' ? 'Last 7 days' : 'Last 4 weeks'}); };
let WK = {};
async function week() {
  const f = location.hash.slice(6), t = R.trend.find(x => x.from === f); if (!t) return weeks();
  const top = head('Week of ' + day(t.from), range(t));
  if (!WK[f]) { app.innerHTML = top + '<p class="loading">Asking Google about this week…</p>'; try { WK[f] = (await api('week&from=' + f)).week; } catch (e) { if (e.message) app.innerHTML = top + `<p class="empty">${esc(e.message)}</p>`; return; } if (location.hash !== '#week-' + f) return; }
  const W = WK[f], no = {}; R.pages.forEach((p, n) => no[p.u] = n);
  app.innerHTML = top + breakdown('clicks', {t: W.total, label: num(W.total.i) + ' times seen, average place ' + Math.round(W.total.p), kw: W.kw.map(k => ({n: k[0], v: k[1], b: k[2], s: onPage(k[3], k[4])})), pg: W.pages.map(p => { const n = no[p[0]]; return {n: n === undefined ? 'Old address' : R.pages[n].n, u: p[0], f: path(p[0]), v: p[1], b: p[2], a: n === undefined ? '' : `data-page="${n}"`}; })}) + '<p class="mut small">Up and down is against the week before it.</p>';
}

// ---------- Pages ----------
const pageTag = p => p.fresh ? '<span class="tag">New</span>' : p.extra ? '<span class="tag n">Old address</span>' : p.on === 0 ? '<span class="tag a">Not on Google</span>' : p.bad.includes('dead') ? '<span class="tag r">Does not open</span>' : '';
const pageLine = n => { const p = R.pages[n]; return {n: p.n, u: p.u, f: path(p.u) + ' ' + p.main[0], v: p[P], b: p['p' + P], s: p[P] ? '' : has() ? 'Not seen in a search' : '', t: pageTag(p), a: `data-page="${n}"`, p}; };
function pages() {
  app.innerHTML = head('Pages', has() ? 'Tap a page to see its keywords. Tap a heading to sort.' : 'Tap a page to see what was found.') + (has() ? segs() : '') + `<input class="find" id="find" type="search" placeholder="Search" aria-label="Search" value="${esc(find)}">` +
    table('pages', R.pages.map((p, n) => pageLine(n)), {find, name: 'Page', chips: {off: ['Not on Google', r => r.p.on === 0], bad: ['Has a problem', r => r.p.bad.some(b => !SMALL.includes(b))], main: ['Services and blog', r => !r.p.shop && !r.p.extra], shop: ['Shop', r => r.p.shop]}});
  finder('pages');
}
// ---------- The 12 points, title and description of every page (read from the website itself each time, so a new page is here at once) ----------
let PT = null, NAMES = [], cur = null;
const COVER = ['notitle', 'sametitle', 'longtitle', 'nodesc', 'samedesc', 'longdesc', 'noh1', 'thin', 'noalt', 'badld', 'slow', 'alone', 'nomap'];   // said by the 12 points already
async function points() {
  let j; try { j = await api('points'); } catch (e) { j = {pages: {}, names: []}; }
  if (!R) return; PT = j.pages; NAMES = j.names; const no = {}; R.pages.forEach((p, n) => no[path(p.u)] = n);
  for (const u in PT) { const t = PT[u], p = R.pages[no[u]]; if (p) { p.main = t.main; p.n = t.n; p.extra = false; } else R.pages.push({u: 'https://fatehplumelec.com' + u, n: t.n, shop: u.startsWith('/shop/'), extra: false, fresh: true, main: t.main, on: null, why: '', seen: '', bad: t.map ? [] : ['nomap'], w: null, pw: null, m: null, pm: null}); }
  if (['#score', '#pages'].includes(location.hash)) draw(); if (cur !== null && !$('sheet').hidden) pageSheet(cur);
}
const tally = t => { const c = s => t.st.filter(x => x === s).length; return {ok: c('ok'), bad: c('bad'), look: c('look'), of: 12 - c('na')}; };
const POINT_LINK = {10: u => `<a class="link" href="https://pagespeed.web.dev/analysis?url=${encodeURIComponent(u)}" target="_blank" rel="noopener">Test this page at Google</a>`, 12: () => R.google.site ? `<a class="link" href="https://search.google.com/search-console/links?resource_id=${encodeURIComponent(R.google.site)}" target="_blank" rel="noopener">Open Search Console</a>` : ''};
const MARK = {ok: ['✓', 'Right'], bad: ['✕', 'Missing'], look: ['?', 'Can not be measured'], na: ['–', 'Not needed']};
function score(p) {
  const t = PT && PT[path(p.u)]; if (!PT) return '<p class="mut small" style="margin-top:14px">Checking the 12 points…</p>'; if (!t) return '';
  const c = tally(t), w = p.on === 0 ? why(p) : null, bar = (k, n) => n ? `<i class="${k}" style="flex:${n}"></i>` : '';
  return `<div class="score"><p class="big2"><b>${c.ok}</b> of ${c.of} points right</p><div class="bar3">${bar('ok', c.ok)}${bar('bad', c.bad)}${bar('look', c.look)}</div><p class="small mut">${[c.bad ? c.bad + ' missing' : 'Nothing missing', c.look ? c.look + ' can not be measured, so not counted as right' : '', c.of < 12 ? 12 - c.of + ' not needed on this page' : ''].filter(String).join('. ')}.</p>
    ${t.st.map((s, i) => { const l = t.li[i], out = (s === 'bad' ? l.filter(x => x[0] === 'bad') : s === 'look' ? l.filter(x => x[0] === 'look') : []).map(x => esc(x[1])).join('<br>') + (i === 3 && s === 'bad' ? l.filter(x => x[0] === 'look').map(x => `<span class="mut">${esc(x[1])}</span>`).join('') : ''), extra = (i === 10 && w ? `<li class="tip">${esc(w[0])}. ${esc(w[1])}</li>` : '') + (POINT_LINK[i + 1] && s === 'look' ? `<li class="tip">${POINT_LINK[i + 1](p.u)}</li>` : ''), h = `<i class="m">${MARK[s][0]}</i><span><b>${i + 1}. ${esc(NAMES[i])}</b><small>${s === 'na' ? 'Not needed on this page' : out}</small></span>`; return s === 'na' ? `<div class="pt na">${h}</div>` : `<details class="pt ${s}"><summary aria-label="${esc(NAMES[i])}: ${MARK[s][1]}">${h}</summary><ul>${l.map(x => `<li class="${x[0]}">${MARK[x[0]][0]} ${esc(x[1])}</li>`).join('')}${extra}</ul></details>`; }).join('')}
    <details class="pt meta"><summary><span><b>Title and description</b></span></summary><p><span class="len ${t.t.length > 60 || !t.t ? 'bad' : 'ok'}">${[...t.t].length}</span> ${esc(t.t || 'No title')}</p><p><span class="len ${[...t.d].length > 155 || !t.d ? 'bad' : 'ok'}">${[...t.d].length}</span> ${esc(t.d || 'No description')}</p></details></div>`;
}
function checked() {
  const top = head('Page check', 'Title, description and 12 points for every page. A new page joins by itself.'); if (!PT) return app.innerHTML = top + '<p class="loading">Reading all pages…</p>';
  const rows = R.pages.map((p, n) => { const t = PT[path(p.u)]; if (!t) return null; const c = tally(t), tl = [...t.t].length, dl = [...t.d].length; return {n: p.n, u: p.u, f: path(p.u) + ' ' + t.t + ' ' + t.d, sc: c.ok / c.of, c, tl, dl, t, p, k: n, tb: !tl || tl > 60 || t.twt, db: !dl || dl > 155 || t.twd}; }).filter(Boolean);
  const cut = (txt, l, bad, twin, what) => `<span class="mt ${bad ? 'bad' : ''}"><i class="len ${bad ? 'bad' : 'ok'}">${l}</i><span>${esc(txt || 'No ' + what)}${twin ? '<em>Another page has the same one</em>' : ''}</span></span>`;
  app.innerHTML = top + `<input class="find" id="find" type="search" placeholder="Search" aria-label="Search" value="${esc(find)}">` +
    table('score', rows, {find, name: 'Page', sort: 'sc', heads: [['sc', 'Points'], ['n', 'Page'], ['tl', 'Title'], ['dl', 'Description']], chips: {main: ['Services and blog', r => !r.p.shop], shop: ['Shop', r => r.p.shop], tl: ['Title too long', r => r.tl > 60], dl: ['Description too long', r => r.dl > 155], twin: ['Same as another page', r => r.t.twt || r.t.twd], gone: ['Title or description missing', r => !r.tl || !r.dl], nomap: ['Not in the site map', r => !r.t.map], fresh: ['New', r => r.p.fresh]},
      row: r => `<div class="line flat"><button class="cells" data-page="${r.k}"><span class="t"><b>${esc(r.n)}</b><small>${esc(addr(r.u))}</small>${pageTag(r.p)}</span><span class="pts"><b>${r.c.ok}</b> of ${r.c.of}<small>${r.c.bad ? r.c.bad + ' missing' : 'none missing'}</small></span>${cut(r.t.t, r.tl, r.tb, r.t.twt, 'title')}${cut(r.t.d, r.dl, r.db, r.t.twd, 'description')}</button></div>`}) +
    '<p class="mut small">The number is how many letters and spaces it has. Google has room for about 60 in a title and 155 in a description. Google sometimes shows its own words instead, and does not tell when.</p>';
  finder('score');
}
function open(html) { cur = null; $('sheet').innerHTML = `<div class="in" role="dialog" aria-modal="true"><button class="close" data-do="shut" aria-label="Close">×</button>${html}</div>`; $('sheet').hidden = false; document.body.style.overflow = 'hidden'; $('sheet').querySelector('.close').focus({preventScroll: true}); }
function shut() { cur = null; $('sheet').hidden = true; document.body.style.overflow = ''; }
const three = (v, id) => v ? `<div class="facts">${[['p', Math.round(v[2]), 'Place'], ['i', num(v[1]), 'Times seen'], ['c', num(v[0]), 'Clicks']].map(([k, n, t]) => id ? `<button data-sort="${id}:${k}" data-top="1"><b>${n}</b>${t}</button>` : `<div><b>${n}</b>${t}</div>`).join('')}</div>` : '';
/** The search this page was made for, and where it stands. */
function made(n) {
  const [k, st] = R.pages[n].main; if (R.pages[n].extra) return '';
  if (st !== 'ok') return `<div class="made"><span>Made for</span><b>${st === 'none' ? 'No keyword' : 'Not clear'}</b><span>${st === 'none' ? 'This page is not made for a search.' : 'The title does not say one clear keyword.'}</span></div>`;
  if (!has()) return `<div class="made"><span>Made for</span><b>${esc(tc(k))}</b></div>`;
  const pick = (q, l) => l.find(x => x[1] === q && x[3] >= 3) || l.sort((a, b) => b[3] - a[3])[0], find = q => { const w = words(q), l = R.on.filter(x => words(x[1]) === w), own = pick(q, l.filter(x => x[0] === n)); return {own: own ? Math.round(own[4]) : 0, as: own && own[1] !== q ? own[1] : '', other: pick(q, l.filter(x => x[0] !== n && x[0] >= 0))}; };
  const f = find(k), short = k.replace(/ brampton$/, ''), g = short !== k ? find(short) : null;
  const say = f.own ? `Place ${f.own}, ${pageNo(f.own)} on Google${f.as ? `, searched as “${esc(f.as)}”` : ''}` : f.other ? `Another page of yours shows for it: ${esc(R.pages[f.other[0]].n)} (${esc(addr(R.pages[f.other[0]].u))}), place ${Math.round(f.other[4])}` : 'Does not show on Google for it yet';
  return `<div class="made"><span>Made for</span><b>${esc(tc(k))}</b><span class="${f.own && f.own <= 10 ? 'ok' : ''}">${say}</span>${!f.own && g && g.own ? `<span>Without “Brampton”: place ${g.own}</span>` : ''}</div>`;
}
function pageSheet(n) {
  const p = R.pages[n], k = has() ? R.on.filter(x => x[0] === n) : [], w = p.on === 0 ? why(p) : null, known = k.reduce((s, x) => s + x[2], 0), all = p.m ? p.m[0] : 0, hid = all - known; delete LISTS.pagekw;
  const t = PT && PT[path(p.u)], bad = t ? p.bad.filter(b => !COVER.includes(b)) : p.bad, y = $('sheet').hidden || cur !== n ? 0 : $('sheet').firstChild.scrollTop;
  open(`<h2>${esc(p.n)}</h2><p><a class="link" style="padding-left:0" href="${esc(p.u)}" target="_blank" rel="noopener">Open the page</a> <span class="mut small">${esc(addr(p.u))}</span></p>${p.on === 1 ? `<span class="tag g">On Google</span> <span class="mut small">${p.seen ? 'Google last read it on ' + day(p.seen) : ''}</span>` : ''}` + made(n) + three(p.m, k.length ? 'pagekw' : '') + (p.m ? '<p class="mut small" style="margin-top:6px">Last 4 weeks</p>' : '') +
    (p.fresh ? '<p class="note" style="margin:12px 0 0">New page. Google is asked about it with the next check.</p>' : '') + (p.extra ? '' : score(p)) + (w && !t ? `<div class="why"><b>${esc(w[0])}</b>${esc(w[1])}</div>` : '') + (p.extra ? '<div class="why"><b>This address is not in your site map</b>It is an old address, or a page you do not list. It still shows on Google.</div>' : '') + bad.map(b => `<div class="why"><b>${BAD[b][0]}</b>${BAD[b][1]}</div>`).join('') +
    (has() ? `<h3 id="pk">Keywords this page shows for</h3>${hid > 0 ? `<p class="note">${known ? `${num(known)} of the ${num(all)} clicks are in this list.` : `None of the ${many(all, 'click', 'clicks')} is in this list.`} Google hides the words of rare searches to protect people, so ${many(hid, 'click has', 'clicks have')} no keyword here.</p>` : ''}${k.length ? table('pagekw', k.map(x => ({n: x[1], v: [x[2], x[3], x[4]], b: x[5] || null})), {name: 'Keyword', chips: known ? {click: ['Got clicks', r => r.v[0] > 0]} : {}}) : '<p class="mut">None in the last 4 weeks.</p>'}` : ''));  cur = n; $('sheet').firstChild.scrollTop = y;
}
function kwSheet(q) {
  const row = p => R.kw[p].find(k => k[0] === q), on = R.on.filter(x => x[1] === q && x[0] >= 0), m = row('m'), also = ways(q, 'm').filter(k => k[0] !== q); delete LISTS.kwpages; delete LISTS.also;
  const blk = (t, k) => `<h3>${t}</h3>${k ? three(k[1]) + (k[4] > 1 && Math.abs(Math.round(k[5]) - Math.round(k[1][2])) >= 2 ? `<p class="mut small" style="margin-top:6px">Place ${Math.round(k[1][2])} is your best page. All your pages together average ${Math.round(k[5])}.</p>` : '') : '<p class="mut">Not seen.</p>'}`;
  open(`<h2>${esc(tc(q))}</h2>` + blk('Last 7 days', row('w')) + blk('Last 4 weeks', m) +
    `<h3>${on.length === 1 ? 'Page that shows' : 'Pages that show'}, last 4 weeks</h3>${m && m[6] > 1 ? `<p class="note">${m[6] === 2 ? 'Two' : m[6]} of your own pages show for this search, so they compete with each other.</p>` : ''}${on.length ? table('kwpages', on.map(x => ({n: R.pages[x[0]].n, u: R.pages[x[0]].u, x: `<a class="openp" href="${esc(R.pages[x[0]].u)}" target="_blank" rel="noopener" aria-label="Open this page">Open</a>`, v: [x[2], x[3], x[4]], b: x[5] || null, t: on.length > 1 && m && x[0] === m[3] ? '<span class="tag g">Best page</span>' : '', a: `data-page="${x[0]}"`})), {name: 'Page', sort: 'p', moves: on.length > 4, x: true}) : '<p class="mut">None in the last 4 weeks.</p>'}` +
    (also.length ? `<h3>The same words, typed another way</h3>${table('also', also.map(k => ({n: k[0], v: k[1], b: k[2], s: onPage(k[3], k[4]), a: `data-q="${esc(k[0])}"`})), {name: 'Keyword', moves: also.length > 4})}` : ''));
}

// ---------- To do, check, weeks, reviews, email ----------
function todo() {
  app.innerHTML = head('What to do first', 'Start at the top.') + (R.todo.length ? `<div class="box">${R.todo.map((t, n) => `<div class="todo"><span class="no">${n + 1}</span><div><h3>${esc(t.title)}</h3><p>${esc(t.do)}</p>${t.pages.length ? `<button class="link" data-todo="${n}">${t.pages.length === 1 ? 'See the page' : 'See the ' + t.pages.length + ' pages'}</button>` : ''}</div></div>`).join('')}</div>` : '<p class="empty">Nothing to do right now.</p>');
}
function pageList(title, sub, ns) { delete LISTS.some; open(`<h2>${esc(title)}</h2><p class="mut" style="margin:6px 0 14px">${esc(sub)}</p>${table('some', ns.map(n => { const p = R.pages[n], r = pageLine(n); return {...r, s: p.on === 0 ? esc(why(p)[0]) : '', t: ''}; }), {name: 'Page', moves: ns.length > 4})}`); }
function checkGroups() { const g = {}; R.pages.forEach((p, n) => p.bad.forEach(b => (g[b] = g[b] || []).push(n))); const l = Object.keys(BAD).filter(b => g[b]).map(b => ({b, ns: g[b]})); if (R.broken.length) l.unshift({b: 'broken', ns: []}); return l.sort((x, y) => SMALL.includes(x.b) - SMALL.includes(y.b)); }
const REASON = {};
function check() {
  const g = checkGroups(), S = R.site, off = R.pages.map((p, n) => n).filter(n => R.pages[n].on === 0), by = {}; for (const k in REASON) delete REASON[k];
  off.forEach(n => { const p = R.pages[n], k = why(p)[0] + '|' + (p.shop ? 1 : 0); (by[k] = by[k] || []).push(n); });
  const grp = shop => Object.keys(by).filter(k => k.endsWith('|' + shop)).sort((a, b) => by[b].length - by[a].length).map(k => { REASON[k] = by[k]; return `<button class="row" data-why="${esc(k)}"><span class="t"><b>${esc(why(R.pages[by[k][0]])[0])}</b><span>${esc(why(R.pages[by[k][0]])[1])}</span></span><span class="tag a">${many(by[k].length, 'page', 'pages')}</span>${ic('go')}</button>`; }).join('');
  const sec = (t, x, sub) => x ? `<div class="head sec"><h2>${t}</h2>${sub ? `<p>${sub}</p>` : ''}</div><div class="box">${x}</div>` : '';
  app.innerHTML = head('Problems', 'Everything that holds the website back, checked once a week.') +
    (S.on !== null ? `<div class="box"><button class="row" data-on="1"><span class="t"><b>On Google</b><span>People can find these pages</span></span><span class="place"><b>${num(S.on)}</b></span>${ic('go')}</button><button class="row" data-on="0"><span class="t"><b>Not on Google</b><span>Nobody can find these in a search</span></span><span class="place"><b>${num(off.length)}</b></span>${ic('go')}</button>${S.asked < S.pages ? `<div class="row"><span class="t"><b>No answer from Google yet</b></span><span class="place"><b>${num(S.pages - S.asked)}</b></span></div>` : ''}</div>` : '') +
    sec('Why not on Google: services and blog', grp(0)) + sec('Why not on Google: shop', grp(1)) +
    sec('On the pages', g.map(x => x.b === 'broken' ? `<button class="row" data-do="broken"><span class="t"><b>Links that go nowhere</b><span>A visitor who taps it sees an error.</span></span><span class="tag r">${R.broken.length}</span>${ic('go')}</button>` : `<button class="row" data-bad="${x.b}"><span class="t"><b>${BAD[x.b][0]}</b><span>${BAD[x.b][1]}</span></span><span class="tag ${SMALL.includes(x.b) ? 'n' : 'a'}">${many(x.ns.length, 'page', 'pages')}</span>${ic('go')}</button>`).join('') || `<div class="row"><span class="t"><b>Nothing found</b><span>All ${num(S.pages)} pages open, no broken links.</span></span></div>`, S.open === S.pages ? `All ${num(S.pages)} pages open${R.broken.length ? '' : ', and no link is broken'}.` : '') + record();
}
/** One line a week: what was on Google, and what was open. */
function record() {
  const H = (D.record || []).filter(x => x.on !== null && x.why).slice().reverse(); if (!H.length) return '';
  return `<div class="head sec"><h2>Record</h2><p>${H.length === 1 ? 'Starts today. One line is added every week.' : 'One line for every week.'}</p></div><div class="box">${H.map((x, n) => { const b = H[n + 1], d = b ? x.on - b.on : 0, o = Object.keys(x.bad).filter(k => !SMALL.includes(k)).length; return `<button class="row" data-rec="${n}"><span class="t"><b>${day(x.day)}</b><span>${num(x.pages - x.on)} not on Google, ${o ? many(o, 'other problem', 'other problems') : 'no other problems'}</span></span><span class="place"><b>${num(x.on)}</b>${b ? (d ? `<span class="ch ${d > 0 ? 'up' : 'down'}">${d > 0 ? '▲' : '▼'} ${Math.abs(d)}</span>` : '<span class="ch same">same</span>') : '<span class="ch same">on Google</span>'}</span>${ic('go')}</button>`; }).join('')}</div>`;
}
function recSheet(n) {
  const x = (D.record || []).filter(x => x.on !== null && x.why).slice().reverse()[n], no = {}; R.pages.forEach((p, i) => no[path(p.u)] = i);
  const l = (t, a) => a.length ? `<h3>${t} (${num(a.length)})</h3><div class="box">${a.map(u => no[u] === undefined ? `<div class="row"><span class="t"><b>${esc(u)}</b></span></div>` : `<button class="row" data-page="${no[u]}"><span class="t"><b>${esc(R.pages[no[u]].n)}</b><span>${esc(u)}</span></span>${ic('go')}</button>`).join('')}</div>` : '';
  const c = (a, f) => Object.keys(a).sort((p, q) => a[q] - a[p]).map(k => `<div class="row"><span class="t"><b>${esc(f(k))}</b></span><span class="place"><b>${num(a[k])}</b></span></div>`).join('');
  open(`<h2>${day(x.day)}, ${x.day.slice(0, 4)}</h2><div class="facts"><div><b>${num(x.on)}</b>On Google</div><div><b>${num(x.pages - x.on)}</b>Not on Google</div><div><b>${num(x.pages)}</b>All pages</div></div>` + l('New on Google', x.in) + l('Fell off Google', x.out) + (Object.keys(x.why).length ? `<h3>Why not on Google</h3><div class="box">${c(x.why, k => why({why: k})[0])}</div>` : '') + (Object.keys(x.bad).length ? `<h3>On the pages</h3><div class="box">${c(x.bad, k => k === 'broken' ? 'Links that go nowhere' : BAD[k] ? BAD[k][0] : k)}</div>` : ''));
}
function weeks() {
  const T = R.trend, one = (k, t, w) => { const max = Math.max(1, ...T.map(x => x[k])), s = picked[k] == null ? T.length - 1 : picked[k]; return `<div class="box chart"><h3>${t}</h3><p class="pick"><b>${num(T[s][k])}</b> ${w}, ${range(T[s])} <button class="link" data-week="${T[s].from}">See where from</button></p><div class="bars">${T.map((x, n) => `<button class="${n === s ? 'on' : ''}" data-bar="${k},${n}" aria-label="${range(x)}: ${num(x[k])}" title="${range(x)}: ${num(x[k])}"><i style="height:${x[k] / max * 100}%"></i></button>`).join('')}</div><div class="axis"><span>${day(T[0].from)}</span><span>${day(T[T.length - 1].to)}</span></div></div>`; };
  app.innerHTML = head('Week by week', 'Tap a week to see where its clicks came from.') + one('c', 'Clicks', 'clicks') + one('i', 'Times seen', 'times') + table('weeks', T.map((x, n) => ({n: range(x), v: [x.c, x.i, x.p], b: n ? [T[n - 1].c, T[n - 1].i, T[n - 1].p] : undefined, w: n, a: `data-week="${x.from}"`})), {name: 'Week', sort: 'n', moves: false}) + `<p class="mut small">The average place can drop when your site starts to show for new searches. That is fine if clicks and times seen go up.</p>`;
}
// ---------- What was changed on the pages, and whether it helped ----------
const CH = () => (D.changes && D.changes.list) || [], pageAt = u => R.pages.findIndex(p => path(p.u) === u), nameAt = u => { const n = pageAt(u); return n < 0 ? u : R.pages[n].n; };
/** The place of one page for exactly these words in the last 4 weeks. */
const placeOf = (u, q) => { const n = pageAt(u), x = has() ? R.on.find(x => x[0] === n && x[1] === q) : null; return x ? x[4] : null; };
const nth = p => p === null || p === undefined ? 'not seen' : 'place ' + Math.round(p);
function changes() {
  const C = CH(), days = [...new Set(C.map(c => c.day))], to = has() ? R.total.m.to : '';
  const card = c => {
    const w = c.was, now = placeOf(c.page, c.key), late = to > c.day, n = pageAt(c.page);
    return `<div class="chg2"><h3>${esc(nameAt(c.page))}</h3><p class="mut small">${esc(addr('https://fatehplumelec.com' + c.page))}</p>
      <div class="ba"><div><span>Before</span><b>${w ? cap(nth(w.own)) : 'Not kept'}</b></div><div><span>Now, last 4 weeks</span><b>${late ? cap(nth(now)) + (w && w.own && now ? ' ' + move(now, w.own) : '') : 'Too early'}</b></div></div>
      <p class="small mut">For “${esc(c.key)}”.${w && w.first ? ` Before, ${esc(nameAt(w.first[0]))} stood higher, at place ${Math.round(w.first[1])}.` : ''}</p>
      <ul class="did">${c.did.map(x => `<li>${esc(x)}</li>`).join('')}</ul>${c.left.length ? `<p class="left"><b>Still needed from you:</b> ${c.left.map(esc).join('. ')}.</p>` : ''}${n >= 0 ? `<button class="link" data-page="${n}">See this page</button>` : ''}</div>`; };
  app.innerHTML = head('What was changed', 'Each change, with your place on Google before it.') + days.map(d => { const fair = new Date(d + 'T12:00:00Z'); fair.setUTCDate(fair.getUTCDate() + 30); const f = fair.toISOString().slice(0, 10);
    return `<div class="head sec"><h2>${day(d)}, ${d.slice(0, 4)}</h2>${to < f ? `<p>Google needs some weeks. Judge it after ${day(f)}, when all 4 weeks are after the change.</p>` : ''}</div><div class="chgs">${C.filter(c => c.day === d).map(card).join('')}</div>`; }).join('') +
    (D.changes.left.length ? `<div class="head sec"><h2>Still open</h2></div><div class="box">${D.changes.left.map(x => `<div class="row"><span class="t"><b>${esc(x)}</b></span></div>`).join('')}</div>` : '');
}
function reviews() { const v = R.reviews; app.innerHTML = head('Google reviews', 'From your own daily review tracker.') + `<div class="tiles"><div class="tile"><span class="l">Stars</span><span class="n">${v.stars}</span><span class="x">Average of all reviews</span></div><div class="tile"><span class="l">Reviews</span><span class="n">${num(v.count)}</span><span class="x">On Google now</span></div><div class="tile"><span class="l">New</span><span class="n">${num(v.week)}</span><span class="x">In the 7 days before the last check</span></div><div class="tile"><span class="l">To answer</span><span class="n">${num(v.pending)}</span><span class="x">Low-star reviews still marked Pending in your tracker</span></div></div><p class="mut">Your place on Google Maps around Brampton is not here yet. Google does not give it out for free.</p>`; }
function mail() {
  app.innerHTML = head('Monday email', 'Goes to info@fatehplumelec.com, every Monday at 8 AM.') + `<div class="box pad sw"><span><b>Send it every Monday</b><br><span class="mut small" id="ms">${D.mail_on ? 'On. The next one goes out on ' + esc(D.mail_next) + '.' : 'Off. Nothing is sent.'}</span></span><button role="switch" aria-checked="${D.mail_on}" aria-label="Send it every Monday" data-do="mail"></button></div>` +
    (has() ? `<p class="mut small" style="margin:0 0 8px">This is how it looks:<br><b>${esc(D.mail.subject)}</b></p><div class="mail" id="sample"></div>` : '<p class="mut">The sample shows here once Google gives the numbers.</p>');
  const f = $('sample'); if (f) f.attachShadow({mode: 'open'}).innerHTML = '<div style="all:initial;display:block;pointer-events:none;line-height:1.4">' + D.mail.html + '</div>';   // built by our own server, every text in it escaped
}

// ---------- Moving around ----------
const V = {'': home, clicks: from('clicks'), seen: from('seen'), place: from('place'), week, do: todo, mine, all: keywords, pages, check, weeks, reviews, mail, score: checked, changes}, NEED = ['mine', 'all', 'weeks', 'clicks', 'seen', 'place', 'week'];
let at = null;
function draw() { if (!D) return; let h = location.hash.slice(1), v = h.startsWith('week-') ? 'week' : h; if (!V[v] || !R || (NEED.includes(v) && !has()) || (v === 'reviews' && !R.reviews)) v = ''; if (h !== at) { at = h; find = ''; for (const k in LISTS) delete LISTS[k]; scrollTo(0, 0); } V[v](); }
addEventListener('hashchange', () => { shut(); draw(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') shut(); });
document.addEventListener('click', async e => {
  if (e.target === $('sheet')) return shut();
  const b = e.target.closest('button'); if (!b) return; const d = b.dataset;
  if ('go' in d) { if (d.go) location.hash = d.go; else if (history.length > 1 && at) { history.replaceState(null, '', '/seo/'); draw(); } }
  else if (d.p) { P = d.p; draw(); }
  else if (d.sort) { const [id, k] = d.sort.split(':'), L = LISTS[id]; if (d.top) { L.sort = k; L.dir = DIR[k]; L.chip = 'all'; } else if (L.sort === k) L.dir = -L.dir; else { L.sort = k; L.dir = DIR[k]; } relist(id); if (d.top) $('pk').scrollIntoView({behavior: 'smooth', block: 'start'}); else { const h = document.querySelector(`[data-sort="${id}:${k}"]:not([data-top])`); if (h) h.focus({preventScroll: true}); } }
  else if (d.tab) { tab = d.tab; draw(); } else if (d.week) location.hash = 'week-' + d.week;
  else if (d.why) { const n = REASON[d.why], w = why(R.pages[n[0]]); pageList(w[0], w[1], n); } else if (d.on) { const n = R.pages.map((p, i) => i).filter(i => R.pages[i].on === +d.on); pageList(d.on === '1' ? 'On Google' : 'Not on Google', d.on === '1' ? 'People can find these pages.' : 'Tap a page to see why.', n); }
  else if (d.rec) recSheet(+d.rec);
  else if (d.f) { const [id, c] = d.f.split(':'); LISTS[id].chip = c; LISTS[id].lim = LISTS[id].o.lim || 40; if (c === 'up' || c === 'down') { LISTS[id].sort = 'd'; LISTS[id].dir = c === 'up' ? -1 : 1; } relist(id); }
  else if (d.more) { LISTS[d.more].lim += 100; relist(d.more); }
  else if (d.kw) { const k = R.kw[P][+d.kw]; kwSheet(k[0]); } else if (d.mine) { const x = mineList()[+d.mine]; kwSheet(x.as || x.q); }
  else if (d.del) { const q = D.keywords[+d.del]; await setting('remove', q); mine(); toast('Removed “' + q + '”'); }
  else if (d.q) kwSheet(d.q); else if (d.page) pageSheet(+d.page); else if (d.todo) { const t = R.todo[+d.todo]; t.pages.length === 1 ? pageSheet(t.pages[0]) : pageList(t.title, t.do, t.pages); }
  else if (d.bad) pageList(BAD[d.bad][0], BAD[d.bad][1], checkGroups().find(x => x.b === d.bad).ns);
  else if (d.bar) { const [k, n] = d.bar.split(','); picked[k] = +n; weeks(); }
  else if (d.copy) { try { await navigator.clipboard.writeText(d.copy); toast('Copied'); } catch (x) { toast('Hold the text to copy it.'); } }
  else if (d.do === 'shut') shut(); else if (d.do === 'run') run();
  else if (d.do === 'mail') { b.disabled = true; await setting('mail', !D.mail_on); mail(); }
  else if (d.do === 'broken') open(`<h2>Links that go nowhere</h2><p class="mut" style="margin:6px 0 14px">Each line is a dead address and the pages that link to it.</p><div class="box">${R.broken.map(x => `<div class="row"><span class="t"><b>${esc(path(x.to))}</b><span>On ${x.on.length === 1 ? esc(path(x.on[0])) : many(x.on.length, 'page', 'pages') + ', for example ' + esc(path(x.on[0] || ''))}</span></span></div>`).join('')}</div>`);
});
async function load() { D = await api('data'); R = D.report; at = null; PT = null; draw(); if (R) points(); if (D.running && !busy) run(); }
load().catch(e => { if (e.message) app.innerHTML = `<p class="empty">${esc(e.message)}</p>`; });
