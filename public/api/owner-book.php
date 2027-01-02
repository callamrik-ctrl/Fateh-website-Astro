<?php
// Owner-only booking: Fateh (or Claude, for him) books a customer he talked to by phone/WhatsApp.
// Creates the same yellow "NEW" calendar entry as a website booking, with the
// Open booking (Confirm / Change time / Decline) link. Nothing goes to the customer
// until he presses Confirm on that page.
//
// Protected by a login: a code by SMS, then the device is remembered (_owner-login.php).
// The secret key kept OUTSIDE the website folder works too (Claude's bookings, devices that saved it, and the spare way in when no SMS comes):
//   booking-private/owner-key.txt   (one line, at least 20 characters)
// (or the OWNER_BOOK_KEY environment variable).
//
// GET  /api/owner-book.php?old=1                 → small form page
// POST /api/owner-book.php  mode=status|send_code|verify|logout → the login (JSON, only from our own page)
// POST /api/owner-book.php  mode=day&date=...    → real free/busy windows for that date (JSON)
// POST /api/owner-book.php  mode=route&day=today|tomorrow → that day's jobs for the route list (JSON, only reads the calendar)
// POST /api/owner-book.php  mode=find&digits=...  → old customers from Zoho whose phone ends with these digits (JSON, only reads Zoho)
// POST /api/owner-book.php  (booking fields)     → creates the booking (JSON)
require __DIR__ . '/_booking.php';
require __DIR__ . '/_owner-login.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

const OB_DAYS_AHEAD = 90;
const OB_MAX_BAD_KEYS = 10; // wrong keys per IP per hour
const OB_MAX_FINDS = 40;    // customer searches per hour, all devices together

function ob_key(): string {
  if (getenv('OWNER_BOOK_KEY')) return trim((string) getenv('OWNER_BOOK_KEY'));
  foreach (bk_key_paths() as $path) {
    $path = dirname($path) . '/owner-key.txt';
    if (@is_readable($path)) return trim((string) file_get_contents($path));
  }
  return bk_mock() ? 'mock-owner-key-123456789' : '';
}

function ob_bad_key_count(bool $add): int {
  $file = sys_get_temp_dir() . '/bk_ownerbad_' . md5(bk_ip_key()) . '.json';
  $now = time();
  $hits = array_values(array_filter((array) json_decode((string) @file_get_contents($file), true), fn($t) => $t > $now - 3600));
  if ($add) { $hits[] = $now; @file_put_contents($file, json_encode($hits)); }
  return count($hits);
}

/** Counts a customer search; false = too many this hour. If it can't be counted, there is no search. */
function ob_find_allowed(): bool {
  $h = @fopen(sys_get_temp_dir() . '/bk_ownerfind_' . md5(__DIR__) . '.json', 'c+');
  if (!$h || !flock($h, LOCK_EX)) return false;
  $now = time();
  $hits = array_values(array_filter((array) json_decode((string) stream_get_contents($h), true), fn($t) => $t > $now - 3600));
  $ok = count($hits) < OB_MAX_FINDS;
  if ($ok) { $hits[] = $now; rewind($h); ftruncate($h, 0); $ok = fwrite($h, json_encode($hits)) !== false; }
  fclose($h);
  return $ok;
}

/** Calls from our own page carry this header; another website can't send it along. */
function ob_own_page(): bool { return ($_SERVER['HTTP_X_OWNER_PAGE'] ?? '') === '1' && bk_origin_ok(); }

/** Lets the owner in: a logged-in device on our own page, or the owner key. Anyone else stops here ("login" tells the page to ask for the code). */
function ob_check_login(): void {
  if (ob_own_page() && ol_logged_in()) return;
  if (trim((string) ($_SERVER['HTTP_X_OWNER_KEY'] ?? ($_POST['key'] ?? ''))) === '') bk_json(['ok' => false, 'login' => true, 'error' => 'Log in first.'], 401);
  ob_check_key();
}

function ob_check_key(): void {
  $real = ob_key();
  if (strlen($real) < 20) bk_json(['ok' => false, 'error' => 'Owner key is not set up on the server (booking-private/owner-key.txt, 20+ characters).'], 503);
  if (ob_bad_key_count(false) >= OB_MAX_BAD_KEYS) bk_json(['ok' => false, 'login' => true, 'error' => 'Too many wrong keys. Try again in an hour.'], 429);
  $given = (string) ($_SERVER['HTTP_X_OWNER_KEY'] ?? ($_POST['key'] ?? ''));
  if (!hash_equals($real, trim($given))) { ob_bad_key_count(true); bk_json(['ok' => false, 'login' => true, 'error' => 'Wrong owner key.'], 403); }
}

/** "9-11", "9–11 AM", "5 pm", "17:00", "evening" → "HH:MM" window start, or '' */
function ob_window_start(string $v): string {
  $v = strtolower(trim($v));
  $words = ['morning' => '09:00', 'late morning' => '11:00', 'noon' => '11:00', 'afternoon' => '13:00', 'late afternoon' => '15:00', 'evening' => '17:00'];
  if (isset($words[$v])) return $words[$v];
  if (!preg_match('/^(\d{1,2})(?::(\d{2}))?/', $v, $m)) return '';
  $h = (int) $m[1];
  if ($h >= 1 && $h <= 7) $h += 12;           // 1, 3, 5 → afternoon/evening windows
  $hm = sprintf('%02d:%s', $h, $m[2] ?? '00');
  return in_array($hm, array_column(BK_WINDOWS, 0), true) ? $hm : '';
}

/** Real windows for one date (owner view: no 12-hour notice, no hidden slots). */
function ob_day(string $date): array {
  $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, bk_tz());
  if (!$day || $day->format('Y-m-d') !== $date) return [];
  $busy = bk_busy($day, $day->modify('+1 day'));
  $now = new DateTimeImmutable('now', bk_tz());
  $out = [];
  foreach (bk_day_windows($day) as [$hm, $label]) {
    [$s, $e] = bk_window($date, $hm);
    $taken = bk_overlaps($s, $e, $busy);
    $out[] = ['start' => $hm, 'label' => $label, 'free' => !$taken && $s > $now, 'booked' => $taken, 'past' => $s <= $now];
  }
  return $out;
}

/**
 * One day's jobs in driving order (by time) for the route list, read from the calendar. Cancelled and moved entries are left out.
 * Entries typed by hand in the calendar have no customer details: their title is shown as the name.
 */
function ob_route_jobs(DateTimeImmutable $day): array {
  $next = $day->modify('+1 day'); $now = new DateTimeImmutable('now', bk_tz()); $jobs = [];
  foreach (bk_day_events($day) as $e) {
    $p = $e['extendedProperties']['private'] ?? []; $sum = trim((string) ($e['summary'] ?? '')); $st = $p['bkStatus'] ?? '';
    if (in_array($st, ['moved', 'declined'], true) || preg_match('/^(CANCELL?ED\b|MOVED\s*(→|:))/iu', $sum)) continue;
    if (in_array($e['eventType'] ?? 'default', ['birthday', 'workingLocation'], true)) continue;
    $s = (new DateTimeImmutable($e['start']['dateTime'] ?? $e['start']['date'], bk_tz()))->setTimezone(bk_tz());
    $n = (new DateTimeImmutable($e['end']['dateTime'] ?? $e['end']['date'], bk_tz()))->setTimezone(bk_tz());
    $from = max($s, $day); $to = min($n, $next);
    if ($to < $from || $s >= $next || ($n <= $day && $s < $day)) continue;
    // The calendar app saves notes as HTML once they are edited by hand
    $desc = html_entity_decode(strip_tags(preg_replace('#<br\s*/?>|</(p|div|li)>#i', "\n", (string) ($e['description'] ?? ''))), ENT_QUOTES, 'UTF-8');
    $get = fn($label) => preg_match('/^\s*' . $label . ':[ \t]*(.*)$/mu', $desc, $m) ? trim($m[1]) : '';
    $title = $sum;
    do { $was = $title; $title = preg_replace('/^(NEW:|(RETURN VISIT\s*–\s*)?(NEW|CONFIRMED):|CONFIRMED\b|RESCHEDULED:|RETURN VISIT\s*–)[\s:–-]*/iu', '', $title); } while ($title !== $was);
    $addr = trim((string) ($e['location'] ?? '')) ?: $get('Address');
    if (preg_match('#https?://#i', $addr)) $addr = ''; // a video call link, not a place
    $name = $get('Customer'); $id = (string) ($e['id'] ?? ''); $link = '';
    // Bookings made by this system open their own page (Change time is there); hand-made entries have none
    if ($st !== '') try { $link = bk_action_url($id); } catch (Throwable $x) { /* no key file: no link */ }
    $all = isset($e['start']['date']) || ($s <= $day && $n >= $next);
    $jobs[] = [
      'id' => $id, 'time' => $all ? 'All day' : bk_when_parts($from, $to)[1], 'name' => $name ?: ($title ?: ($sum ?: 'No title')),
      'job' => $name !== '' ? preg_replace('/^Return visit – /u', '', $get('Service')) : '', 'address' => $addr, 'link' => $link,
      'isNew' => $st === 'new' || ($st === '' && preg_match('/^NEW:/u', $sum) === 1), 'isReturn' => !empty($p['bkReturnOf']) || stripos($sum, 'return visit') !== false,
      'past' => $n <= $now, 'sort' => ($all ? '1' : '0') . $from->format('Hi') . $to->format('dHi'),
    ];
  }
  usort($jobs, fn($a, $b) => strcmp($a['sort'], $b['sort'])); // all-day entries last
  return array_map(function ($j) { unset($j['sort']); return $j; }, $jobs);
}

// ---------------- Form page ----------------
// The main owner form is now the site-styled page /owner-booking.html (address autocomplete, day picker).
// This simple form stays as a fallback at /api/owner-book.php?old=1.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' && empty($_GET['old'])) {
  header('Location: /owner-booking.html', true, 302);
  exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
  $services = implode('', array_map(fn($s) => '<option>' . htmlspecialchars($s) . '</option>', BK_SERVICES));
  $windows = implode('', array_map(fn($w) => '<option value="' . $w[0] . '">' . htmlspecialchars($w[1]) . '</option>', BK_WINDOWS));
  ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Owner booking – <?= BK_BUSINESS ?></title>
<style>
body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f3f4f6;margin:0;padding:16px;color:#111827}
.card{max-width:560px;margin:0 auto;background:#fff;border-radius:14px;padding:20px;box-shadow:0 2px 10px rgba(0,0,0,.06)}
h1{font-size:1.25rem;margin:0 0 4px}p.sub{color:#6b7280;margin:0 0 14px;font-size:.9rem}
label{display:block;font-weight:600;font-size:.9rem;margin:12px 0 4px}
input,select,textarea{width:100%;box-sizing:border-box;font-size:1rem;padding:11px;border:1px solid #d1d5db;border-radius:9px;background:#fff}
textarea{min-height:80px}.row{display:grid;grid-template-columns:1fr 1fr;gap:10px}
button{width:100%;font-size:1.05rem;padding:14px;border-radius:10px;border:0;margin-top:16px;cursor:pointer;background:#ca8a04;color:#fff;font-weight:700}
#slots{font-size:.9rem;margin-top:6px}#slots span{display:inline-block;margin:3px 4px 0 0;padding:4px 8px;border-radius:7px}
.f{background:#dcfce7;color:#166534}.t{background:#fee2e2;color:#991b1b;text-decoration:line-through}
#msg{margin-top:14px;padding:12px;border-radius:10px;display:none;white-space:pre-line}
.ok{background:#ecfdf3;color:#065f46;border:1px solid #a7f3d0}.bad{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}
a{color:#2563eb;word-break:break-all}
</style></head><body><div class="card">
<h1>🟡 Owner booking</h1>
<p class="sub">Adds a yellow NEW booking to the company calendar. The customer gets no message now. You choose that when you press Confirm.</p>
<form id="f" autocomplete="off">
<?php if (ol_logged_in()): ?><input id="key" type="hidden"><?php else: ?><p class="sub"><a href="/owner-booking.html">Log in with a code</a> on the booking page, or type the owner key here.</p>
<label>Owner key <small>(saved on this device)</small></label><input name="key" id="key" type="password" required><?php endif ?>
<label>Customer name</label><input name="name" required>
<label>Phone</label><input name="phone" inputmode="tel" required>
<label>Email (optional)</label><input name="email" type="email">
<label>Street address (with unit if any)</label><input name="address" required>
<div class="row"><div><label>City</label><input name="city" required></div><div><label>Postal code</label><input name="postal" required></div></div>
<label>Service</label><input name="service" list="svc" required><datalist id="svc"><?= $services ?></datalist>
<label>Price for the invoice ($, only you see it)</label><input name="price" inputmode="decimal" value="120" onfocus="this.select()">
<label>Details</label><textarea name="details"></textarea>
<div class="row"><div><label>Date</label><input name="date" id="date" type="date" required></div>
<div><label>Time window</label><select name="window" id="win" required><?= $windows ?></select></div></div>
<div id="slots"></div>
<label style="font-weight:400"><input type="checkbox" name="alert" value="1" checked style="width:auto"> Send me the WhatsApp "Open booking" alert</label>
<button type="submit" id="go">Book it (yellow, not confirmed)</button>
</form><div id="msg"></div></div>
<script>
const f=document.getElementById('f'),k=document.getElementById('key'),msg=document.getElementById('msg'),slots=document.getElementById('slots');
try{k.value=localStorage.getItem('ownerBookKey')||''}catch(e){}
const show=(t,ok)=>{msg.className=ok?'ok':'bad';msg.style.display='block';msg.innerHTML=t};
const esc=t=>String(t==null?'':t).replace(/[&<>"']/g,c=>'&#'+c.charCodeAt(0)+';');
async function post(fd){fd.set('key',k.value);try{if(k.value)localStorage.setItem('ownerBookKey',k.value)}catch(e){}
  const r=await fetch(location.pathname,{method:'POST',body:fd,headers:{'X-Owner-Page':'1'}});return r.json();}
document.getElementById('date').addEventListener('change',async e=>{
  slots.textContent='Checking calendar…';const fd=new FormData();fd.set('mode','day');fd.set('date',e.target.value);
  const j=await post(fd);if(!j.ok){slots.textContent=j.error;return}
  slots.innerHTML=j.windows.length?j.windows.map(w=>'<span class="'+(w.free?'f':'t')+'">'+w.label+'</span>').join(''):'Closed that day.';});
f.addEventListener('submit',async e=>{e.preventDefault();const b=document.getElementById('go');b.disabled=true;b.textContent='Booking…';
  try{const j=await post(new FormData(f));
    if(j.ok)show('✅ Booked (yellow, waiting for you). No message was sent to the customer.\n'+esc(j.when)+'\n'+esc(j.customer)+'\n<a href="'+esc(j.link)+'">Open booking: Confirm / Change time / Decline</a>',true);
    else show('❌ '+esc(j.error)+(j.fields?'\n'+esc(Object.values(j.fields).join('\n')):''),false);
  }catch(err){show('❌ Network error',false)}b.disabled=false;b.textContent='Book it (yellow, not confirmed)';});
</script></body></html><?php
  exit;
}

// ---------------- API ----------------
$mode = is_string($_POST['mode'] ?? null) ? $_POST['mode'] : '';
if (in_array($mode, ['send_code', 'verify', 'logout'], true)) {
  if (!ob_own_page()) bk_json(['ok' => false, 'error' => 'Not allowed'], 403);
  $ticket = is_string($_POST['ticket'] ?? null) ? $_POST['ticket'] : '';
  if ($mode === 'send_code') bk_json(ol_send($ticket));
  if ($mode === 'logout') { ol_logout(); bk_json(['ok' => true]); }
  $e = ol_verify($ticket, is_string($_POST['code'] ?? null) ? trim($_POST['code']) : '');
  bk_json($e === '' ? ['ok' => true] : ['ok' => false, 'error' => $e]);
}
ob_check_login();
if ($mode === 'status') bk_json(['ok' => true]);

// Sheet check: tries to read the bookings sheet and reports the exact error (changes nothing)
if (($_POST['mode'] ?? '') === 'sheetcheck') {
  try { $r = bk_api('GET', bk_sheet_url(BK_SHEET_TAB . '!A1:A2')); bk_json(['ok' => true, 'sheet' => 'readable', 'a1' => $r['values'][0][0] ?? '']); }
  catch (Throwable $e) { bk_json(['ok' => false, 'sheet_error' => $e->getMessage()]); }
}

if (($_POST['mode'] ?? '') === 'day') {
  try { bk_json(['ok' => true, 'date' => (string) ($_POST['date'] ?? ''), 'windows' => ob_day((string) ($_POST['date'] ?? ''))]); }
  catch (Throwable $e) { bk_json(['ok' => false, 'error' => 'Calendar not reachable: ' . $e->getMessage()], 503); }
}

// Route list at the top of the owner page. Today starts from where the phone is (no start given), tomorrow from home.
if (($_POST['mode'] ?? '') === 'route') {
  $tomorrow = ($_POST['day'] ?? '') === 'tomorrow';
  $day = new DateTimeImmutable($tomorrow ? 'tomorrow' : 'today', bk_tz());
  try { bk_json(['ok' => true, 'date' => $day->format('l, M j'), 'start' => $tomorrow ? BK_HOME_ADDRESS : '', 'jobs' => ob_route_jobs($day)]); }
  catch (Throwable $e) { error_log('[booking] route: ' . $e->getMessage()); bk_json(['ok' => false, 'error' => 'The calendar could not be reached. Try again.'], 503); }
}

// Old customers from Zoho by the last digits of the phone. Customer details: only behind the login, never logged
if (($_POST['mode'] ?? '') === 'find') {
  $d = bk_clean_phone((string) ($_POST['digits'] ?? ''));
  if (strlen($d) < 4 || strlen($d) > 10) bk_json(['ok' => false, 'error' => 'Type the last 4 digits of the phone, or the full number.'], 422);
  if (!ob_find_allowed()) bk_json(['ok' => false, 'error' => 'Too many searches. Try again in an hour.'], 429);
  require_once __DIR__ . '/_zoho-draft.php';
  try { bz_left(true); bk_json(['ok' => true] + bz_find($d)); }
  catch (Throwable $e) { error_log('[booking] find customer: ' . $e->getMessage()); bk_json(['ok' => false, 'error' => 'Zoho did not answer. Try again.'], 503); }
}

// Fields: name, phone, email (optional), address (+ unit), city, postal, service, details, date, window
$t = fn($k, $max = 200) => mb_substr(trim((string) ($_POST[$k] ?? '')), 0, $max);
$nameParts = preg_split('/\s+/', $t('name', 120), 2);
$phone = bk_clean_phone($t('phone', 30));
$postal = strtoupper(preg_replace('/\s/', '', $t('postal', 10)));
$b = [
  'firstName' => $nameParts[0] ?? '', 'lastName' => $nameParts[1] ?? '',
  'phone' => $phone, 'email' => $t('email', 120),
  'address' => $t('address', 160), 'unit' => $t('unit', 60), 'city' => $t('city', 40), 'postal' => $postal,
  'service' => $t('service', 80), 'details' => $t('details', 4000) ?: '(none given)',
  'lat' => '', 'lng' => '', 'photoCount' => 0,
  // Price for the Zoho draft (made on Confirm). Empty = the usual price, see BZ_AMOUNT in _zoho-draft.php
  'price' => bk_price_in($t('price', 12)),
  // Set when the customer was picked from Zoho with the search on the page
  'zohoId' => preg_match('/^\w{1,30}$/', $t('zoho_id', 31)) ? $t('zoho_id', 31) : '',
  // Who made it: Claude passes by=claude; the form page used by hand = owner
  'source' => (($_POST['by'] ?? '') === 'claude') ? 'Claude' : 'Owner (owner page)',
];
if ($b['zohoId'] !== '' && !empty($_POST['zoho_rename']) && $t('zoho_was', 120) !== '' && $t('zoho_was', 120) !== $t('name', 120)) $b += ['zohoName' => $t('name', 120), 'zohoWas' => $t('zoho_was', 120)];
$date = $t('date', 10);
$startHm = ob_window_start($t('window', 20) ?: $t('start', 5));

$err = [];
// A company from Zoho can start with a number ("1234567 Ontario Inc."), so numbers are fine next to letters
if (mb_strlen($t('name', 120)) < 2 || !preg_match("/^(?=.*\p{L})[\p{L}\p{M}\p{N}'’ .,&\/()-]+$/u", $t('name', 120))) $err['name'] = 'Enter the customer name.';
if (strlen($phone) !== 10) $err['phone'] = 'Phone must have 10 digits.';
if ($b['email'] !== '' && !filter_var($b['email'], FILTER_VALIDATE_EMAIL)) $err['email'] = 'Email is not valid (leave it blank if none).';
if (mb_strlen($b['address']) < 5) $err['address'] = 'Enter the street address.';
if (!preg_match("/^[\p{L}' .-]{2,40}$/u", $b['city'])) $err['city'] = 'Enter the city.';
if (!preg_match('/^[A-Z]\d[A-Z]\d[A-Z]\d$/', $postal)) $err['postal'] = 'Postal code looks wrong (like L6X 1A1).';
if ($b['service'] === '') $err['service'] = 'Enter the service.';
if ($b['price'] === null) $err['price'] = 'Price must be a number, like 120.';
// Owner override: force=1 books even if the time is busy or already started.
// Custom time: custom_start + custom_end (HH:MM) for any time on any day, outside the normal windows.
$force = !empty($_POST['force']);
$cs = $t('custom_start', 5); $ce = $t('custom_end', 5);
if ($cs !== '' && $ce !== '') {
  $s0 = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $cs, bk_tz());
  $e0 = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $ce, bk_tz());
  $win = ($s0 && $e0 && $e0 > $s0) ? [$s0, $e0, $s0->format('g:i A') . '–' . $e0->format('g:i A')] : null;
  if (!$win) $err['window'] = 'Custom time: end must be after start.';
} else {
  $win = $startHm !== '' ? bk_window($date, $startHm) : null;
  if (!$win) $err['window'] = 'Pick a window, or use a custom time (Sunday and other times need a custom time).';
}
if (!$win) {}
elseif (!$force && $win[0] <= new DateTimeImmutable('now', bk_tz())) $err['window'] = 'That time has already started (tick "Override" to book it anyway).';
elseif ($win[0] > (new DateTimeImmutable('today', bk_tz()))->modify('+' . OB_DAYS_AHEAD . ' days')) $err['window'] = 'Too far ahead (max ' . OB_DAYS_AHEAD . ' days).';
if ($err) bk_json(['ok' => false, 'error' => 'Please fix these:', 'fields' => $err], 422);

$b['phone'] = substr($phone, 0, 3) . '-' . substr($phone, 3, 3) . '-' . substr($phone, 6);
$b['postal'] = substr($postal, 0, 3) . ' ' . substr($postal, 3);
[$start, $end, $label] = $win;

try {
  $day = $start->setTime(0, 0);
  if (!$force && bk_overlaps($start, $end, bk_busy($day, $day->modify('+1 day')))) {
    $free = array_column(array_filter(ob_day($date), fn($w) => $w['free']), 'label');
    bk_json(['ok' => false, 'error' => 'That window is already taken in the calendar.', 'fields' => ['free' => 'Free that day: ' . ($free ? implode(', ', $free) : 'none')]], 409);
  }
  $event = bk_create_event($b, $start, $end);
  bk_sheet_log($event, 'New');
} catch (Throwable $e) {
  error_log('[booking] owner-book: ' . $e->getMessage());
  bk_json(['ok' => false, 'error' => 'Could not save to the calendar: ' . $e->getMessage()], 503);
}

$id = (string) ($event['id'] ?? '');
$name = trim($b['firstName'] . ' ' . $b['lastName']);
$when = $start->format('l, F j') . ', ' . $label;
$addr = $b['address'] . ($b['unit'] ? ', ' . $b['unit'] : '') . ', ' . $b['city'] . ', ON ' . $b['postal'];
$link = '';
try { $link = bk_action_url($id); } catch (Throwable $e) { /* no key file: link missing */ }

// Owner WhatsApp alert (same as a website booking), so Confirm can be pressed from WhatsApp.
// Nothing is sent to the customer here.
$alert = 'off';
if ($link && !empty($_POST['alert'])) {
  try { bk_whatsapp(BK_OWNER_WHATSAPP, 'owner_alert', [$name, $b['phone'], $when, $addr, $b['service'], bk_link_code($id)]); $alert = 'sent'; }
  catch (Throwable $e) { $alert = 'failed: ' . $e->getMessage(); error_log('[booking] owner-book alert: ' . $e->getMessage()); }
}

bk_json(['ok' => true, 'when' => $when, 'customer' => $name . ' · ' . $b['phone'] . ' · ' . $addr, 'service' => $b['service'], 'link' => $link, 'alert' => $alert]);
