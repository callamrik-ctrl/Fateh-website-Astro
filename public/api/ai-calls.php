<?php
// "AI Calls" - phone-friendly log of calls answered by the AI receptionist.
// Password protected. Add it to the phone's home screen to use it like an app.
require __DIR__ . '/_aicalls.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

// ---------- App manifest (home screen icon) ----------
if (isset($_GET['manifest'])) {
  header('Content-Type: application/manifest+json');
  echo json_encode([
    'name' => 'AI Calls - Fateh', 'short_name' => 'AI Calls',
    'start_url' => '/api/ai-calls.php', 'scope' => '/api/', 'display' => 'standalone',
    'background_color' => '#0f172a', 'theme_color' => '#0f172a',
    'icons' => [['src' => '/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png']],
  ], JSON_UNESCAPED_SLASHES);
  exit;
}

// ---------- Login ----------
$loginError = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['pw'])) {
  usleep(400000); // slow down guessing
  if (password_verify((string) $_POST['pw'], AC_LOGIN_HASH)) {
    ac_login_cookie();
    header('Location: ' . AC_PAGE);
    exit;
  }
  $loginError = 'Wrong password';
}

if (!ac_logged_in()) { ac_page_login($loginError); exit; }

// ---------- Small JSON actions ----------
if (isset($_GET['seen'])) {
  ac_mark_seen(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $_GET['seen']));
  bk_json(['ok' => true]);
}

if (isset($_GET['t'])) {
  // Transcript: saved copy, or download it once from our own Dograh
  $c = ac_find(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $_GET['t']));
  $raw = $c ? ac_get_transcript($c) : '';
  bk_json(['ok' => $raw !== '', 'lines' => $raw !== '' ? ac_parse_transcript($raw) : []]);
}

if (isset($_GET['a'])) {
  // Recording: served from this server (https), with seeking support for phones
  $c = ac_find(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $_GET['a']));
  $f = $c ? ac_get_recording($c) : '';
  if ($f === '' || !is_file($f)) { http_response_code(404); exit; }
  ac_stream($f);
  exit;
}

ac_page_list();
exit;

// =====================================================================

/** Turns a transcript (JSON or plain text) into [['who' => 'ai'|'caller', 'text' => ...]] */
function ac_parse_transcript(string $raw): array {
  $out = [];
  $j = json_decode($raw, true);
  if (is_array($j)) {
    $items = $j['transcript'] ?? $j['messages'] ?? $j['turns'] ?? $j;
    if (is_array($items)) foreach ($items as $m) {
      if (!is_array($m)) continue;
      $role = strtolower((string) ($m['role'] ?? $m['speaker'] ?? $m['from'] ?? ''));
      $text = trim((string) ($m['content'] ?? $m['text'] ?? $m['message'] ?? ''));
      if ($text === '' || $role === 'system' || $role === 'tool') continue;
      $out[] = ['who' => in_array($role, ['assistant', 'agent', 'bot', 'ai'], true) ? 'ai' : 'caller', 'text' => $text];
    }
    if ($out) return $out;
  }
  foreach (preg_split('/\r?\n/', $raw) as $line) {
    $line = trim($line);
    if ($line === '') continue;
    if (preg_match('/^\[?[^\]]*\]?\s*(assistant|agent|bot|ai|user|caller|customer|human)\s*:\s*(.+)$/i', $line, $m)) {
      $out[] = ['who' => in_array(strtolower($m[1]), ['assistant', 'agent', 'bot', 'ai'], true) ? 'ai' : 'caller', 'text' => $m[2]];
    } else {
      $out[] = ['who' => 'caller', 'text' => $line];
    }
  }
  return $out;
}

function ac_e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

/** Send an audio file with HTTP Range support (iPhone needs it to play). */
function ac_stream(string $f): void {
  $types = ['wav' => 'audio/wav', 'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'webm' => 'audio/webm', 'm4a' => 'audio/mp4'];
  $size = filesize($f);
  $start = 0; $end = $size - 1;
  header('Content-Type: ' . ($types[pathinfo($f, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
  header('Accept-Ranges: bytes');
  header('Cache-Control: private, max-age=86400');
  if (preg_match('/bytes=(\d*)-(\d*)/', (string) ($_SERVER['HTTP_RANGE'] ?? ''), $m)) {
    if ($m[1] === '' && $m[2] !== '') { $start = max(0, $size - (int) $m[2]); }
    else { $start = (int) $m[1]; if ($m[2] !== '') $end = min((int) $m[2], $size - 1); }
    if ($start > $end || $start >= $size) { http_response_code(416); header("Content-Range: bytes */$size"); return; }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
  }
  header('Content-Length: ' . ($end - $start + 1));
  $fp = fopen($f, 'rb'); fseek($fp, $start);
  $left = $end - $start + 1;
  while ($left > 0 && !feof($fp)) { $chunk = fread($fp, min(65536, $left)); echo $chunk; $left -= strlen($chunk); }
  fclose($fp);
}

function ac_head(string $title): void { ?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#0f172a">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="AI Calls">
<link rel="manifest" href="/api/ai-calls.php?manifest=1">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<title><?= ac_e($title) ?></title>
<style>
:root{--bg:#f1f5f9;--card:#fff;--ink:#0f172a;--mute:#64748b;--line:#e2e8f0;--blue:#2563eb;--green:#16a34a;--wa:#25d366;--red:#dc2626}
@media (prefers-color-scheme:dark){:root{--bg:#0b1220;--card:#131c2e;--ink:#e2e8f0;--mute:#94a3b8;--line:#22304a}}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;-webkit-tap-highlight-color:transparent}
header{position:sticky;top:0;z-index:5;background:#0f172a;color:#fff;padding:calc(12px + env(safe-area-inset-top)) 12px 10px}
header h1{margin:0 4px;font-size:20px}
.stats{display:grid;grid-template-columns:repeat(5,1fr);gap:6px;margin-top:10px}
.stat{background:#1e293b;border:2px solid transparent;border-radius:12px;padding:6px 2px;color:#fff;text-align:center;font:inherit;cursor:pointer}
.stat b{display:block;font-size:19px;line-height:1.2}.stat span{display:block;font-size:11px;color:#94a3b8;white-space:nowrap}
.stat.new b{color:#60a5fa}.stat.on{border-color:#3b82f6;background:#1e3a8a}
.tools{max-width:680px;margin:0 auto;padding:10px 12px 0}
#q{width:100%;font-size:16px;padding:10px 14px;border:1px solid var(--line);border-radius:12px;background:var(--card);color:var(--ink)}
.tabs{display:flex;gap:6px;margin-top:8px;overflow-x:auto;scrollbar-width:none}.tabs::-webkit-scrollbar{display:none}
.tab{flex:none;border:1px solid var(--line);background:var(--card);color:var(--ink);border-radius:999px;padding:6px 14px;font-size:14px;font-weight:600;font-family:inherit}
.tab.on{background:var(--blue);border-color:var(--blue);color:#fff}
.showing{color:var(--mute);font-size:13px;margin:8px 4px 0}
main{padding:4px 12px 40px;max-width:680px;margin:0 auto}
.day{color:var(--mute);font-size:13px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;margin:16px 4px 6px}
.call{background:var(--card);border:1px solid var(--line);border-radius:16px;margin-bottom:10px;overflow:hidden}
.top{display:flex;align-items:center;gap:12px;padding:14px;cursor:pointer}
.av{flex:none;width:44px;height:44px;border-radius:50%;display:grid;place-items:center;font-weight:700;color:#fff;background:#94a3b8}
.lead .av{background:var(--blue)}
.who{flex:1;min-width:0}.who b{display:block;font-size:16px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.who small{display:block;color:var(--mute);font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.who small.num{color:var(--ink);font-weight:600}
.rep{font-style:normal;background:#fef3c7;color:#92400e;border-radius:999px;padding:1px 7px;font-size:11px;font-weight:700;margin-left:4px}
.meta{text-align:right;font-size:12px;color:var(--mute);flex:none}
.dot{display:inline-block;background:var(--blue);color:#fff;font-size:10px;font-weight:800;border-radius:999px;padding:2px 7px;margin-bottom:4px}
.body{display:none;border-top:1px solid var(--line);padding:14px}
.open .body{display:block}
.row{font-size:14px;margin:0 0 6px}.row span{color:var(--mute)}.row a{color:var(--blue)}
audio{width:100%;margin:10px 0 4px}
.norec{color:var(--mute);font-size:13px;margin:8px 0}
.btns{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:12px 0 4px}
.btn{height:48px;display:flex;align-items:center;justify-content:center;gap:6px;border-radius:12px;padding:0 6px;font-weight:700;font-size:14px;line-height:1;font-family:inherit;text-decoration:none;color:#fff;border:0;white-space:nowrap;cursor:pointer}
.btn svg{width:18px;height:18px;flex:none;fill:currentColor}
.btn.btn-call{background:var(--green)}.btn.btn-wa{background:var(--wa);color:#063}.btn.tr{background:var(--line);color:var(--ink)}
.btn.off{opacity:.35;pointer-events:none;background:var(--line);color:var(--ink)}
.tx{margin-top:10px;display:none}.tx.on{display:block}
.b{max-width:85%;padding:8px 12px;border-radius:14px;margin:6px 0;font-size:14px}
.b.ai{background:var(--line);border-bottom-left-radius:4px}
.b.caller{background:var(--blue);color:#fff;margin-left:auto;border-bottom-right-radius:4px}
.empty{text-align:center;color:var(--mute);padding:50px 20px}
.login{max-width:360px;margin:16vh auto;padding:24px;background:var(--card);border:1px solid var(--line);border-radius:18px;text-align:center}
.login input{width:100%;font-size:17px;padding:12px;border:1px solid var(--line);border-radius:12px;margin:14px 0;background:var(--bg);color:var(--ink)}
.login button{width:100%;font-size:17px;padding:12px;border:0;border-radius:12px;background:var(--blue);color:#fff;font-weight:700}
.err{color:var(--red);font-size:14px}
</style></head><body>
<?php }

function ac_page_login(string $err): void {
  ac_head('AI Calls - Sign in'); ?>
<div class="login">
  <div style="font-size:40px">📞</div>
  <h2 style="margin:6px 0 0">AI Calls</h2>
  <p style="color:var(--mute);margin:4px 0 0">Fateh Plumbing &amp; Electric</p>
  <form method="post" action="/api/ai-calls.php">
    <input type="password" name="pw" placeholder="Password" autocomplete="current-password" autofocus required>
    <?php if ($err) echo '<div class="err">' . ac_e($err) . '</div>'; ?>
    <button type="submit">Open</button>
  </form>
</div></body></html>
<?php }

function ac_page_list(): void {
  $tz = bk_tz();
  $calls = ac_calls();
  $seen = ac_seen();
  $now = new DateTimeImmutable('now', $tz);
  $today = $now->format('Y-m-d');
  $yday = $now->modify('-1 day')->format('Y-m-d');

  // How many times each number has called (by the number the call came from, else the number given)
  $count = [];
  foreach ($calls as $c) {
    $k = preg_replace('/\D+/', '', ac_caller($c) ?: (string) ($c['phone'] ?? ''));
    if (strlen($k) >= 10) $count[$k] = ($count[$k] ?? 0) + 1;
  }
  $phoneIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1z"/></svg>';
  $waIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm5.3 14.1c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.3-.7-2.8-1.1-4.5-4-4.7-4.2-.1-.2-1.1-1.5-1.1-2.9s.7-2.1 1-2.4c.3-.3.6-.3.8-.3h.6c.2 0 .4 0 .6.5l.9 2.1c.1.2.1.4 0 .5l-.3.5-.4.5c-.1.1-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1 2.1 1.3 2.4 1.5.3.1.5.1.6-.1l.9-1.1c.2-.3.4-.2.6-.1l2 1c.3.1.5.2.5.3.1.1.1.7-.1 1.3z"/></svg>';
  $txIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v12H7l-3 3zm3 4v2h10V8zm0 4v2h7v-2z"/></svg>';
  ac_head('AI Calls'); ?>
<header>
  <h1>📞 AI Calls</h1>
  <div class="stats" id="stats">
    <button class="stat new" data-d="new"><b id="sNew">0</b><span>New</span></button>
    <button class="stat on" data-d="today"><b id="sToday">0</b><span>Today</span></button>
    <button class="stat" data-d="yday"><b id="sYday">0</b><span>Yesterday</span></button>
    <button class="stat" data-d="7"><b id="s7">0</b><span>7 days</span></button>
    <button class="stat" data-d="30"><b id="s30">0</b><span>30 days</span></button>
  </div>
</header>
<div class="tools">
  <input id="q" type="search" placeholder="Search name, number or problem" autocomplete="off">
  <div class="tabs">
    <button class="tab" data-d="all">All dates</button>
    <button class="tab on" data-f="all">All</button>
    <button class="tab" data-f="lead">Leads</button>
    <button class="tab" data-f="repeat">Called again</button>
  </div>
  <div class="showing" id="showing"></div>
</div>
<main>
<?php if (!$calls): ?>
  <div class="empty">No calls yet.<br>New AI calls will show up here.</div>
<?php endif;
  $lastDay = '';
  foreach ($calls as $c):
    $d = (new DateTimeImmutable($c['time']))->setTimezone($tz);
    $dayKey = $d->format('Y-m-d');
    $dayLabel = $dayKey === $today ? 'Today' : ($dayKey === $yday ? 'Yesterday' : $d->format('D, M j'));
    if ($dayLabel !== $lastDay) { echo '<div class="day" data-day="' . ac_e($dayKey) . '">' . ac_e($dayLabel) . '</div>'; $lastDay = $dayLabel; }
    $isNew = !isset($seen[$c['id']]);
    $name = trim((string) ($c['name'] ?? ''));
    $given = (string) ($c['phone'] ?? '');
    $from = ac_caller($c);                       // number the call came from
    $dial = $from !== '' ? $from : ac_e164($given); // Call / WhatsApp use this
    $canDial = strlen(preg_replace('/\D+/', '', $dial)) >= 10;
    $key = preg_replace('/\D+/', '', $dial);
    $times = $count[$key] ?? 1;
    $first = $name !== '' ? explode(' ', $name)[0] : '';
    $problem = trim((string) ($c['problem'] ?? ''));
    $secs = $c['seconds'] ?? null;
    $dur = $secs !== null ? (intdiv((int) $secs, 60) . ':' . str_pad((string) ((int) $secs % 60), 2, '0', STR_PAD_LEFT)) : '';
    $waText = 'Hi' . ($first ? ' ' . $first : '') . ', this is Fateh Plumbing & Electric following up on your call'
            . ($problem ? ' about: ' . $problem : '') . '. Please send a short video of the issue here, and our technician will review it and get back to you with a quote.';
    $hasRec = ac_rec_file((string) $c['id']) !== '' || !empty($c['recording']);
    $hasTr = ac_tr_file((string) $c['id']) !== '' || !empty($c['transcript']);
    $q = mb_strtolower($name . ' ' . $problem . ' ' . ($c['address'] ?? '') . ' ' . $from . ' ' . $given . ' '
         . preg_replace('/\D+/', '', $from) . ' ' . preg_replace('/\D+/', '', $given) . ' ' . substr($key, -10));
    $cls = 'call' . (!empty($c['lead']) ? ' lead' : '') . ($isNew ? ' isnew' : '') . ($times > 1 ? ' repeat' : '');
?>
  <div class="<?= $cls ?>" id="c<?= ac_e($c['id']) ?>" data-id="<?= ac_e($c['id']) ?>" data-ts="<?= $d->getTimestamp() ?>" data-day="<?= ac_e($dayKey) ?>" data-q="<?= ac_e($q) ?>" data-hastr="<?= $hasTr ? 1 : 0 ?>">
    <div class="top">
      <div class="av"><?= ac_e($name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) : '?') ?></div>
      <div class="who">
        <b><?= ac_e($name !== '' ? $name : ($from ?: ($given ?: 'Unknown caller'))) ?></b>
        <small class="num"><?= $from !== '' ? '📲 ' . ac_e($from) : ($given !== '' ? ac_e($given) : 'Number not known') ?><?php if ($times > 1) echo ' <em class="rep">' . $times . ' calls</em>'; ?></small>
        <small><?= ac_e($problem !== '' ? $problem : 'No details given') ?></small>
      </div>
      <div class="meta">
        <?php if ($isNew) echo '<div class="dot">NEW</div>'; ?>
        <div><?= ac_e($d->format('g:i A')) ?></div>
        <?php if ($dur) echo '<div>' . ac_e($dur) . '</div>'; ?>
      </div>
    </div>
    <div class="body">
      <?php if ($from !== '') echo '<p class="row"><span>Called from:</span> <b>' . ac_e($from) . '</b></p>'; ?>
      <?php if ($given !== '' && ac_e164($given) !== $from) echo '<p class="row"><span>Number given:</span> <a href="tel:' . ac_e(ac_e164($given)) . '">' . ac_e($given) . '</a></p>'; ?>
      <?php if (!empty($c['address'])) echo '<p class="row"><span>Address:</span> ' . ac_e($c['address']) . '</p>'; ?>
      <?php if ($problem) echo '<p class="row"><span>Problem:</span> ' . ac_e($problem) . '</p>'; ?>
      <?php if ($times > 1) echo '<p class="row"><a href="#" class="same" data-k="' . ac_e(substr($key, -10)) . '">See all ' . $times . ' calls from this number →</a></p>'; ?>
      <?php if ($hasRec): ?>
        <audio controls preload="none" data-src="?a=<?= ac_e(rawurlencode($c['id'])) ?>"></audio>
      <?php else: ?>
        <p class="norec">🎙️ No recording for this call</p>
      <?php endif; ?>
      <div class="btns">
        <?php if ($canDial): ?>
          <a class="btn btn-call" href="tel:<?= ac_e($dial) ?>"><?= $phoneIcon ?><span>Call</span></a>
          <a class="btn btn-wa" href="https://wa.me/<?= ac_e(ltrim($dial, '+')) ?>?text=<?= rawurlencode($waText) ?>"><?= $waIcon ?><span>WhatsApp</span></a>
        <?php else: ?>
          <span class="btn off"><?= $phoneIcon ?><span>Call</span></span>
          <span class="btn off"><?= $waIcon ?><span>WhatsApp</span></span>
        <?php endif; ?>
        <button class="btn tr<?= $hasTr ? '' : ' off' ?>" type="button"><?= $txIcon ?><span>Transcript</span></button>
      </div>
      <div class="tx"></div>
    </div>
  </div>
<?php endforeach; ?>
</main>
<script>
(function () {
  var cards = [].slice.call(document.querySelectorAll('.call'));
  var dateF = 'today', typeF = 'all', q = '';
  function midnight(daysAgo) { var d = new Date(); d.setHours(0, 0, 0, 0); d.setDate(d.getDate() - daysAgo); return d.getTime() / 1000; }
  function inDate(c, f) {
    var t = +c.dataset.ts;
    if (f === 'all') return true;
    if (f === 'new') return c.classList.contains('isnew');
    if (f === 'today') return t >= midnight(0);
    if (f === 'yday') return t >= midnight(1) && t < midnight(0);
    return t >= midnight(+f - 1);
  }
  function counts() {
    var n = {new: 0, today: 0, yday: 0, '7': 0, '30': 0};
    cards.forEach(function (c) { Object.keys(n).forEach(function (k) { if (inDate(c, k)) n[k]++; }); });
    document.getElementById('sNew').textContent = n.new;
    document.getElementById('sToday').textContent = n.today;
    document.getElementById('sYday').textContent = n.yday;
    document.getElementById('s7').textContent = n['7'];
    document.getElementById('s30').textContent = n['30'];
  }
  function apply() {
    var shown = 0, qd = q.replace(/\D+/g, '');
    cards.forEach(function (c) {
      var ok = inDate(c, dateF)
        && (typeF === 'all' || c.classList.contains(typeF))
        && (!q || c.dataset.q.indexOf(q) >= 0 || (qd.length >= 3 && c.dataset.q.indexOf(qd) >= 0));
      c.style.display = ok ? '' : 'none';
      if (ok) shown++;
    });
    document.querySelectorAll('.day').forEach(function (h) {
      var any = cards.some(function (c) { return c.dataset.day === h.dataset.day && c.style.display !== 'none'; });
      h.style.display = any ? '' : 'none';
    });
    var labels = {all: 'all dates', new: 'new', today: 'today', yday: 'yesterday', '7': 'last 7 days', '30': 'last 30 days'};
    document.getElementById('showing').textContent = shown + (shown === 1 ? ' call' : ' calls') + ' · ' + labels[dateF];
  }
  function setDate(f) {
    dateF = f;
    document.querySelectorAll('[data-d]').forEach(function (b) { b.classList.toggle('on', b.dataset.d === f); });
    apply();
  }
  document.querySelectorAll('[data-d]').forEach(function (b) { b.addEventListener('click', function () { setDate(b.dataset.d); }); });
  document.querySelectorAll('[data-f]').forEach(function (b) {
    b.addEventListener('click', function () {
      typeF = b.dataset.f;
      document.querySelectorAll('[data-f]').forEach(function (x) { x.classList.toggle('on', x === b); });
      apply();
    });
  });
  var qEl = document.getElementById('q');
  qEl.addEventListener('input', function () { q = qEl.value.trim().toLowerCase(); if (q && dateF !== 'all') setDate('all'); else apply(); });
  document.querySelectorAll('.same').forEach(function (a) {
    a.addEventListener('click', function (e) { e.preventDefault(); qEl.value = a.dataset.k; q = a.dataset.k; setDate('all'); window.scrollTo(0, 0); });
  });

  function markSeen(card) {
    if (!card.classList.contains('isnew')) return;
    card.classList.remove('isnew');
    var d = card.querySelector('.dot'); if (d) d.remove();
    counts();
    fetch('?seen=' + encodeURIComponent(card.dataset.id), {credentials: 'same-origin'});
  }
  function loadTranscript(card) {
    var box = card.querySelector('.tx');
    if (box.dataset.loaded || card.dataset.hastr !== '1') return;
    box.dataset.loaded = 1;
    box.classList.add('on');
    box.textContent = 'Loading transcript…';
    fetch('?t=' + encodeURIComponent(card.dataset.id), {credentials: 'same-origin'})
      .then(function (r) { return r.json(); })
      .then(function (j) {
        box.textContent = '';
        if (!j.lines || !j.lines.length) { box.textContent = 'Transcript not available yet.'; delete box.dataset.loaded; return; }
        j.lines.forEach(function (l) {
          var p = document.createElement('div'); p.className = 'b ' + l.who; p.textContent = l.text; box.appendChild(p);
        });
      })
      .catch(function () { box.textContent = 'Could not load the transcript.'; delete box.dataset.loaded; });
  }
  function open(card) {
    card.classList.toggle('open');
    if (!card.classList.contains('open')) return;
    markSeen(card);
    var a = card.querySelector('audio');
    if (a && !a.getAttribute('src')) {
      a.src = a.dataset.src;
      a.addEventListener('error', function () {
        var p = document.createElement('p'); p.className = 'norec'; p.textContent = '🎙️ Recording not available for this call';
        a.replaceWith(p);
      }, {once: true});
    }
    loadTranscript(card);   // transcript opens by itself below
  }
  cards.forEach(function (c) { c.querySelector('.top').addEventListener('click', function () { open(c); }); });
  document.querySelectorAll('.btn.tr').forEach(function (b) {
    b.addEventListener('click', function () {
      var card = b.closest('.call'), box = card.querySelector('.tx');
      if (!box.dataset.loaded) loadTranscript(card); else box.classList.toggle('on');
    });
  });

  counts();
  // Opened from the SMS link (#c<id>): show that call
  var target = location.hash.length > 2 ? document.getElementById(location.hash.slice(1)) : null;
  if (target) { setDate(inDate(target, 'today') ? 'today' : 'all'); open(target); target.scrollIntoView({block: 'center'}); }
  else apply();
})();
</script>
</body></html>
<?php }
