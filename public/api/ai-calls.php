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
  // Transcript: only fetch the URL saved for this call (never an arbitrary URL)
  $c = ac_find(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $_GET['t']));
  if (!$c || empty($c['transcript'])) bk_json(['ok' => false, 'lines' => []]);
  $ch = curl_init($c['transcript']);
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3]);
  $raw = curl_exec($ch);
  $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  if ($raw === false || $code >= 400) bk_json(['ok' => false, 'lines' => []]);
  bk_json(['ok' => true, 'lines' => ac_parse_transcript((string) $raw)]);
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
header{position:sticky;top:0;z-index:5;background:#0f172a;color:#fff;padding:calc(14px + env(safe-area-inset-top)) 16px 12px}
header h1{margin:0;font-size:20px}header p{margin:2px 0 0;color:#94a3b8;font-size:13px}
.stats{display:flex;gap:8px;margin-top:10px}.stat{flex:1;background:#1e293b;border-radius:12px;padding:8px 10px}.stat b{display:block;font-size:20px}.stat span{font-size:12px;color:#94a3b8}
.stat.new b{color:#60a5fa}
.tabs{display:flex;gap:6px;padding:10px 12px 0}.tab{border:1px solid var(--line);background:var(--card);color:var(--ink);border-radius:999px;padding:6px 14px;font-size:14px;font-weight:600}
.tab.on{background:var(--blue);border-color:var(--blue);color:#fff}
main{padding:10px 12px 40px;max-width:680px;margin:0 auto}
.day{color:var(--mute);font-size:13px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;margin:16px 4px 6px}
.call{background:var(--card);border:1px solid var(--line);border-radius:16px;margin-bottom:10px;overflow:hidden}
.top{display:flex;align-items:center;gap:12px;padding:14px;cursor:pointer}
.av{flex:none;width:44px;height:44px;border-radius:50%;display:grid;place-items:center;font-weight:700;color:#fff;background:#94a3b8}
.lead .av{background:var(--blue)}
.who{flex:1;min-width:0}.who b{display:block;font-size:16px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.who small{display:block;color:var(--mute);font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.meta{text-align:right;font-size:12px;color:var(--mute);flex:none}
.dot{display:inline-block;background:var(--blue);color:#fff;font-size:10px;font-weight:800;border-radius:999px;padding:2px 7px;margin-bottom:4px}
.body{display:none;border-top:1px solid var(--line);padding:14px}
.open .body{display:block}
.row{font-size:14px;margin:0 0 6px}.row span{color:var(--mute)}
audio{width:100%;margin:10px 0 4px}
.norec{color:var(--mute);font-size:13px;margin:8px 0}
.btns{display:flex;gap:8px;margin:12px 0 4px}.btn{flex:1;display:flex;align-items:center;justify-content:center;gap:6px;border-radius:12px;padding:12px 8px;font-weight:700;font-size:15px;text-decoration:none;color:#fff;border:0}
.btn.call{background:var(--green)}.btn.wa{background:var(--wa);color:#063}.btn.tr{background:var(--line);color:var(--ink)}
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
  $weekAgo = $now->modify('-7 days');
  $nToday = $nWeek = $nNew = 0;
  foreach ($calls as $c) {
    $d = (new DateTimeImmutable($c['time']))->setTimezone($tz);
    if ($d->format('Y-m-d') === $today) $nToday++;
    if ($d >= $weekAgo) $nWeek++;
    if (!isset($seen[$c['id']])) $nNew++;
  }
  ac_head('AI Calls'); ?>
<header>
  <h1>📞 AI Calls</h1>
  <p>Calls answered by your AI receptionist</p>
  <div class="stats">
    <div class="stat new"><b id="nNew"><?= $nNew ?></b><span>New</span></div>
    <div class="stat"><b><?= $nToday ?></b><span>Today</span></div>
    <div class="stat"><b><?= $nWeek ?></b><span>Last 7 days</span></div>
  </div>
</header>
<div class="tabs">
  <button class="tab on" data-f="all">All</button>
  <button class="tab" data-f="lead">Leads</button>
  <button class="tab" data-f="new">New</button>
</div>
<main>
<?php if (!$calls): ?>
  <div class="empty">No calls yet.<br>New AI calls will show up here.</div>
<?php endif;
  $lastDay = '';
  foreach ($calls as $c):
    $d = (new DateTimeImmutable($c['time']))->setTimezone($tz);
    $dayKey = $d->format('Y-m-d');
    $dayLabel = $dayKey === $today ? 'Today' : ($dayKey === $now->modify('-1 day')->format('Y-m-d') ? 'Yesterday' : $d->format('D, M j'));
    if ($dayLabel !== $lastDay) { echo '<div class="day">' . ac_e($dayLabel) . '</div>'; $lastDay = $dayLabel; }
    $isNew = !isset($seen[$c['id']]);
    $name = trim((string) ($c['name'] ?? ''));
    $phone = (string) ($c['phone'] ?? '');
    $digits = preg_replace('/\D+/', '', $phone);
    $first = $name !== '' ? explode(' ', $name)[0] : '';
    $problem = trim((string) ($c['problem'] ?? ''));
    $secs = $c['seconds'] ?? null;
    $dur = $secs !== null ? (intdiv((int) $secs, 60) . ':' . str_pad((string) ((int) $secs % 60), 2, '0', STR_PAD_LEFT)) : '';
    $waText = 'Hi' . ($first ? ' ' . $first : '') . ', this is Fateh Plumbing & Electric following up on your call'
            . ($problem ? ' about: ' . $problem : '') . '. Please send a short video of the issue here, and our technician will review it and get back to you with a quote.';
    $cls = 'call' . (!empty($c['lead']) ? ' lead' : '') . ($isNew ? ' isnew' : '');
?>
  <div class="<?= $cls ?>" id="c<?= ac_e($c['id']) ?>" data-id="<?= ac_e($c['id']) ?>">
    <div class="top">
      <div class="av"><?= ac_e($name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) : '?') ?></div>
      <div class="who">
        <b><?= ac_e($name !== '' ? $name : ($phone !== '' ? $phone : 'Unknown caller')) ?></b>
        <small><?= ac_e($problem !== '' ? $problem : 'No details given') ?></small>
      </div>
      <div class="meta">
        <?php if ($isNew) echo '<div class="dot">NEW</div>'; ?>
        <div><?= ac_e($d->format('g:i A')) ?></div>
        <?php if ($dur) echo '<div>' . ac_e($dur) . '</div>'; ?>
      </div>
    </div>
    <div class="body">
      <?php if ($phone) echo '<p class="row"><span>Phone:</span> ' . ac_e($phone) . '</p>'; ?>
      <?php if (!empty($c['address'])) echo '<p class="row"><span>Address:</span> ' . ac_e($c['address']) . '</p>'; ?>
      <?php if ($problem) echo '<p class="row"><span>Problem:</span> ' . ac_e($problem) . '</p>'; ?>
      <?php if (!empty($c['recording'])): ?>
        <audio controls preload="none" src="<?= ac_e($c['recording']) ?>"></audio>
      <?php else: ?>
        <p class="norec">🎙️ No recording for this call</p>
      <?php endif; ?>
      <div class="btns">
        <?php if (strlen($digits) >= 10): ?>
          <a class="btn call" href="tel:<?= ac_e($phone) ?>">📞 Call</a>
          <a class="btn wa" href="https://wa.me/<?= ac_e(ltrim(ac_e164($phone), '+')) ?>?text=<?= rawurlencode($waText) ?>">💬 WhatsApp</a>
        <?php endif; ?>
        <?php if (!empty($c['transcript'])): ?>
          <button class="btn tr" type="button">📝 Transcript</button>
        <?php endif; ?>
      </div>
      <div class="tx"></div>
    </div>
  </div>
<?php endforeach; ?>
</main>
<script>
(function () {
  var newEl = document.getElementById('nNew');
  function markSeen(card) {
    if (!card.classList.contains('isnew')) return;
    card.classList.remove('isnew');
    var d = card.querySelector('.dot'); if (d) d.remove();
    newEl.textContent = Math.max(0, (+newEl.textContent || 0) - 1);
    fetch('?seen=' + encodeURIComponent(card.dataset.id), {credentials: 'same-origin'});
  }
  function open(card) {
    card.classList.toggle('open');
    if (card.classList.contains('open')) markSeen(card);
  }
  document.querySelectorAll('.call .top').forEach(function (t) {
    t.addEventListener('click', function () { open(t.parentNode); });
  });
  document.querySelectorAll('.btn.tr').forEach(function (b) {
    b.addEventListener('click', function () {
      var card = b.closest('.call'), box = card.querySelector('.tx');
      if (box.classList.toggle('on') && !box.dataset.loaded) {
        box.textContent = 'Loading…';
        fetch('?t=' + encodeURIComponent(card.dataset.id), {credentials: 'same-origin'})
          .then(function (r) { return r.json(); })
          .then(function (j) {
            box.dataset.loaded = 1; box.textContent = '';
            if (!j.lines || !j.lines.length) { box.textContent = 'Transcript not available.'; return; }
            j.lines.forEach(function (l) {
              var p = document.createElement('div'); p.className = 'b ' + l.who; p.textContent = l.text; box.appendChild(p);
            });
          })
          .catch(function () { box.textContent = 'Could not load the transcript.'; });
      }
    });
  });
  document.querySelectorAll('.tab').forEach(function (tab) {
    tab.addEventListener('click', function () {
      document.querySelectorAll('.tab').forEach(function (x) { x.classList.remove('on'); });
      tab.classList.add('on');
      var f = tab.dataset.f;
      document.querySelectorAll('.call').forEach(function (c) {
        var show = f === 'all' || (f === 'lead' && c.classList.contains('lead')) || (f === 'new' && c.classList.contains('isnew'));
        c.style.display = show ? '' : 'none';
      });
    });
  });
  // Opened from the SMS link (#c<id>): open that call
  if (location.hash.length > 2) {
    var c = document.getElementById(location.hash.slice(1));
    if (c) { open(c); c.scrollIntoView({block: 'center'}); }
  }
})();
</script>
</body></html>
<?php }
