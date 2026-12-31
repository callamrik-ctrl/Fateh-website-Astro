<?php
// Owner page for one online booking: Confirm / Change time / Decline.
// Each of the three has a "Send WhatsApp to customer" tick; where the booking gets confirmed there is a separate "Create invoice" tick.
// Opened from the new-booking email or the WhatsApp alert. The link carries a signed code,
// so only someone with the link can use it. Opening the link changes nothing: every action
// needs a button press (email scanners that "open" links can't confirm a booking by mistake).
// Return visit (same work again), New job (same customer, different work) and Book again (a cancelled one) have the ticks on their
// own form too, and can also just save the new entry in yellow.
// Change time and these three share one day and time picker (booking-form.js / booking-form.css).
require __DIR__ . '/_booking.php';
require __DIR__ . '/_zoho-draft.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

const BA_QUIET = '<p class="small">Nothing is sent to the customer from this page.</p>';
const BA_DAYS_AHEAD = 90; // as on the owner booking page
// Same list as on the owner booking page (src/pages/owner-booking.astro)
const BA_SERVICES = ['Faucet / tap install or repair', 'Clogged drain or toilet', 'Toilet repair or install', 'Water heater', 'Leak diagnosis', 'Sump pump / backwater valve',
  'Water softener / RO system', 'Bidet install', 'Shut-off valve replace', 'Electrical'];

function ba_h($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

/** $form: the friendly page with the day and time picker (its own styles), otherwise the plain card. $sub: HTML under its heading. */
function ba_page(string $title, string $body, string $tone = '', bool $form = false, string $sub = ''): void {
  $colors = ['ok' => '#ecfdf3;border-color:#a7f3d0;color:#065f46', 'warn' => '#fffbeb;border-color:#fde68a;color:#92400e', 'bad' => '#fef2f2;border-color:#fecaca;color:#991b1b'];
  $box = $tone ? '<div class="msg" style="background:' . $colors[$tone] . '">' . ba_h($title) . '</div>' : '<h1>' . ba_h($title) . '</h1>';
  $tick = '.tick{display:flex;align-items:center;gap:12px;padding:12px 14px;border:1px solid #d1d5db;border-radius:10px;font-weight:600;cursor:pointer}.tick input{width:24px;height:24px;margin:0;accent-color:#16a34a;flex:none}'
     . '.pre{margin-top:10px;padding:12px 14px;border-radius:10px;background:#e7fbe3;border:1px solid #b7e4ae;white-space:pre-line;overflow-wrap:anywhere}.pre small{display:block;color:#6b7280;margin-bottom:6px}.pre .pb{display:block;margin-top:8px;color:#0369a1;font-weight:600}.pre.off{background:#f3f4f6;border-color:#e5e7eb;color:#9ca3af}.pre.off small{color:#991b1b;font-weight:700}.pre.off #prebody{text-decoration:line-through}'
     . '.small{color:#6b7280;font-size:.9rem;margin-top:12px}';
  if ($form) {
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>'
       . ba_h($title) . ' – ' . BK_BUSINESS . '</title><style>' . $tick . '.tick{background:#fff}</style><link rel="stylesheet" href="/booking-form.css?v=2"></head><body><main class="ob"><header class="ob-head"><h1>'
       . ba_h($title) . '</h1>' . ($sub !== '' ? '<p>' . $sub . '</p>' : '') . '</header>' . $body . '</main><script src="/booking-form.js?v=2"></script></body></html>';
    exit;
  }
  echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
     . '<meta name="robots" content="noindex,nofollow"><title>' . ba_h($title) . ' – ' . BK_BUSINESS . '</title><style>'
     . 'body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f3f4f6;margin:0;padding:16px;color:#111827}'
     . '.card{max-width:520px;margin:0 auto;background:#fff;border-radius:14px;padding:20px;box-shadow:0 2px 10px rgba(0,0,0,.06)}'
     . 'h1{font-size:1.25rem;margin:0 0 12px}.msg{border:1px solid;border-radius:10px;padding:12px 14px;font-weight:600;margin-bottom:14px}'
     . 'dl{margin:0 0 16px;display:grid;grid-template-columns:90px 1fr;gap:6px 10px}dt{color:#6b7280}dd{margin:0;font-weight:600}'
     . 'button,select{width:100%;font-size:1.05rem;padding:14px;border-radius:10px;border:0;margin-top:10px;cursor:pointer}'
     . 'select{border:1px solid #d1d5db;background:#fff}.g{background:#dcfce7;color:#166534;border:1px solid #86efac}.b{background:#dbeafe;color:#1e40af;border:1px solid #93c5fd}.r{background:#fee2e2;color:#991b1b;border:1px solid #fca5a5}.o{background:#ffedd5;color:#9a3412;border:1px solid #fdba74}.n{background:#f3e8ff;color:#6b21a8;border:1px solid #d8b4fe}button small{font-size:.85rem}'
     . 'a{color:#2563eb}'
     . '.dist{background:#eff6ff;border-radius:10px;padding:12px 14px;margin-bottom:10px}.dist span{color:#6b7280;font-size:.85rem}'
     . $tick . '.map{width:100%;height:220px;border:0;border-radius:10px}.w{background:#ccfbf1;color:#115e59;border:1px solid #5eead4}'
     . '</style></head><body><div class="card">' . $box . $body . '</div></body></html>';
  exit;
}

// ---- Check the link ----
$code = (string) ($_REQUEST['b'] ?? '');
[$id, $sig] = array_pad(explode('.', $code, 2), 2, '');
try {
  if ($id === '' || !preg_match('/^[a-zA-Z0-9_-]{5,200}$/', $id) || !hash_equals(bk_sig($id), $sig)) {
    http_response_code(403);
    ba_page('This link is not valid.', '<p>Open the booking from the latest email or WhatsApp alert.</p>', 'bad');
  }
  $ev = bk_get_event($id);
} catch (Throwable $e) {
  error_log('[booking] action load: ' . $e->getMessage());
  ba_page('This booking could not be found.', '<p>It may have been deleted from the calendar already.</p>', 'bad');
}
if (($_GET['a'] ?? '') === 'day') ba_day($id); // the day and time picker asks for one day (same signed link)
if (($ev['status'] ?? '') === 'cancelled') ba_page('This booking was already declined and removed from the calendar.', BA_QUIET, 'warn');
if (($ev['extendedProperties']['private']['bkStatus'] ?? '') === 'moved') {
  $to = (string) ($ev['extendedProperties']['private']['bkMovedTo'] ?? '');
  $toLink = '';
  try { if ($to !== '') $toLink = bk_action_url($to); } catch (Throwable $e) {}
  ba_page('This booking was moved to a new time. This old entry stays on the calendar in purple for the record.',
    ($toLink ? '<p><a href="' . ba_h($toLink) . '"><button class="g" type="button">Open the new booking</button></a></p>' : '') . BA_QUIET, 'warn');
}
if (($ev['extendedProperties']['private']['bkStatus'] ?? '') === 'declined') {
  // Cancelled: offer "Book again" (same customer details, job box pre-filled and editable, new yellow booking)
  $self = '?b=' . rawurlencode($code);
  $act = (string) ($_REQUEST['a'] ?? '');
  $desc0 = strip_tags((string) ($ev['description'] ?? ''));
  $get0 = fn($label) => preg_match('/^' . $label . ':[ \t]*(.*)$/m', $desc0, $m) ? trim($m[1]) : '';
  $oldService = preg_replace('/^Return visit – /u', '', $get0('Service'));
  $oldDetails = preg_match('/^Details:\s*\n(.*?)(?:\n\s*\nPhotos:|\z)/ms', $desc0, $m) ? trim($m[1]) : '';
  $loc = (string) ($ev['location'] ?? '');
  [, $ph] = bk_event_customer($ev);
  $build = fn(array $more, DateTimeImmutable $s, DateTimeImmutable $e) => ba_same_customer($ev, $more + [
    'service' => $oldService ?: 'Service call', 'source' => 'Owner (book again)', 'props' => bz_same_work($ev['extendedProperties']['private'] ?? []), 'price' => $ev['extendedProperties']['private']['bkPrice'] ?? ''], $s, $e);
  if ($act === 'again' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
      [$ns, $ne] = ba_pick('again');
      $more = ['id' => ba_new_id($id)] + ba_price_in('again');
      if (($v = mb_substr(trim((string) ($_POST['service'] ?? '')), 0, 80)) !== '') $more['service'] = $v;
      if (($v = mb_substr(trim((string) ($_POST['details'] ?? '')), 0, 4000)) !== '') $more['details'] = $v;
      ba_new($build($more, $ns, $ne), 'again');
    } catch (Throwable $e) {
      error_log('[booking] book again: ' . $e->getMessage());
      ba_page('Could not save to the calendar. Nothing was sent to the customer. Try again.', '<p><a href="' . ba_h($self) . '&a=again">Go back</a></p>', 'bad');
    }
  }
  if ($act === 'again') {
    $now = new DateTimeImmutable('now', bk_tz());
    $pv = $build([], $now, $now); // only for the preview: same name, price and service rules as the real one
    [$first] = bk_event_customer($pv);
    ba_page('Book again', ba_form('again', ba_who($get0('Customer'), $ph, $loc, ['Cancelled booking: ' . ba_h(ba_base((string) ($ev['summary'] ?? '')))])
      . ba_when() . '</div><div class="ob-col"><section class="ob-card ob-c-job"><h2>🔧 Job <em class="ob-muted">(not shown to customer)</em></h2>'
      . '<label class="ob-field"><span>Service</span><input name="service" value="' . ba_h($oldService) . '" data-def="' . ba_h($oldService ?: 'Service call') . '" maxlength="80"></label>'
      . ba_price_box($pv) . '<label class="ob-field"><span>Details</span><textarea name="details" rows="3">' . ba_h($oldDetails) . '</textarea></label></section>',
      ba_tick($ph, 'confirmed', [$first, '{D}', '{T}', $loc], BZ_ON ? '{P} for "{S}"' : '', 'ob-act', ba_btns('📅 Confirm new booking'), bz_same_work($ev['extendedProperties']['private'] ?? []))), '', true);
  }
  ba_page('This booking was cancelled. It stays on the calendar in grey for the record.',
    (['1' => '<p>✅ The WhatsApp cancellation was sent to the customer.</p>', '0' => '<p>🔕 No cancellation message was sent to the customer.</p>',
      'failed' => '<p>⚠️ The WhatsApp cancellation could not be sent to the customer.</p>'][(string) ($ev['extendedProperties']['private']['bkCancelMsg'] ?? '')] ?? '')
    . '<p><a href="' . ba_h($self) . '&a=again"><button class="b" type="button">📅 Book again (same customer)</button></a></p>'
    . '<p class="small">This button only opens the next page. There you see the message and choose if it goes out.</p>', 'warn');
}

$start = new DateTimeImmutable($ev['start']['dateTime'] ?? 'now', bk_tz());
$start = $start->setTimezone(bk_tz());
[$first, $phone] = bk_event_customer($ev);
$end = isset($ev['end']['dateTime']) ? (new DateTimeImmutable($ev['end']['dateTime']))->setTimezone(bk_tz()) : null;
[$date, $time] = bk_when_parts($start, $end);
$addr = (string) ($ev['location'] ?? '');
$status = $ev['extendedProperties']['private']['bkStatus'] ?? 'new';
$confirmVars = [$first, $date, $time, $addr]; // what the customer's confirmation message is filled with (sent and shown in the preview)
$name = ba_base((string) ($ev['summary'] ?? ''));
$self = '?b=' . rawurlencode($code);
// Email, job details and photos, read from the calendar entry's description
$descText = (string) ($ev['description'] ?? '');
$email = preg_match('/^Email:\s*(\S+@\S+)/m', $descText, $m) ? $m[1] : '';
$jobDetails = preg_match('/^Details:\s*\n(.*?)(?:\n\s*\nPhotos:|\z)/ms', $descText, $m) ? trim($m[1]) : '';
$photoNote = preg_match('/^Photos:\s*(.+)$/m', $descText, $m) ? trim($m[1]) : '';
if ($photoNote !== '' && $photoNote !== 'none') $photoNote = preg_replace('/ sent to .*/', ' (in the booking email)', $photoNote);

$invState = bz_state($ev); // Zoho draft invoice of this job (see _zoho-draft.php)
$invWhat = bz_money(bz_price($ev)) . ' for "' . bz_item($ev) . '"'; // what a new draft of this booking says

$mkDetails = fn(string $st) => '<dl><dt>Job</dt><dd>' . ba_h($name) . '</dd><dt>When</dt><dd>' . ba_h($date . ', ' . $time) . '</dd>'
         . '<dt>Address</dt><dd>' . ba_h($addr) . '</dd><dt>Phone</dt><dd><a href="' . ba_h(bk_wa_url($phone)) . '">' . ba_h($phone) . '</a> <small>(WhatsApp)</small></dd>'
         . ($email !== '' ? '<dt>Email</dt><dd><a href="mailto:' . ba_h($email) . '">' . ba_h($email) . '</a></dd>' : '')
         . ($jobDetails !== '' ? '<dt>Details</dt><dd style="font-weight:400;white-space:pre-line">' . ba_h($jobDetails) . '</dd>' : '')
         . ($photoNote !== '' ? '<dt>Photos</dt><dd style="font-weight:400">' . ba_h($photoNote) . '</dd>' : '')
         . (in_array($invState['state'], ['made', 'linked'], true) && $invState['number'] !== '' ? '<dt>Invoice</dt><dd>' . ba_h($invState['number']) . '</dd>' : '')
         . '<dt>Status</dt><dd>' . ($st === 'new' ? '🟡 Waiting for you to confirm (no message sent yet)' : (['declined' => '❌ Declined', 'quiet' => '🟢 Confirmed (no message sent)', 'sent' => '🟢 Confirmed (WhatsApp sent to the customer)',
             'failed' => '🟢 Confirmed (⚠️ the WhatsApp could not be sent)'][$st] ?? '🟢 Confirmed')) . '</dd></dl>';
// Confirmed: did the customer get the message? bkNoMsg = 1 (tick off) or failed, bkMsg = 1 (sent). Older bookings have neither.
$msgProps = $ev['extendedProperties']['private'] ?? [];
$details = $mkDetails($status !== 'confirmed' ? $status : (($msgProps['bkNoMsg'] ?? '') === 'failed' ? 'failed' : (!empty($msgProps['bkNoMsg']) ? 'quiet' : (!empty($msgProps['bkMsg']) ? 'sent' : 'confirmed'))));
// Confirmed, but the invoice is missing (or needs a look): say so every time the page opens
$invOpen = $status === 'confirmed' && in_array($invState['state'], ['pending', 'failed', 'none'], true);
$invBox = $invOpen || ($status === 'confirmed' && $invState['check'] !== '') ? ba_inv_box(($invOpen ? ['number' => ''] : []) + $invState + ['old' => true]) : '';

// Distance from home + map + Directions (main page only; never blocks the page)
$where = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' && ($_REQUEST['a'] ?? '') === '') {
  try { $dist = bk_distance($ev); } catch (Throwable $e) { $dist = null; }
  if ($dist) {
    $d = 0.01;
    $where .= '<div class="dist">🚗 <b>' . ba_h($dist['km']) . ' km</b> from home · about <b>' . ba_h($dist['min']) . ' min</b> drive <span>(without traffic)</span></div>'
      . '<iframe class="map" loading="lazy" title="Job location" src="https://www.openstreetmap.org/export/embed.html?bbox='
      . ba_h(sprintf('%F,%F,%F,%F', $dist['lng'] - $d * 2, $dist['lat'] - $d, $dist['lng'] + $d * 2, $dist['lat'] + $d)) . '&layer=mapnik&marker=' . ba_h(sprintf('%F,%F', $dist['lat'], $dist['lng'])) . '"></iframe>';
  }
  if ($addr !== '') $where .= '<a href="' . ba_h(bk_directions_url($addr)) . '" target="_blank" rel="noopener"><button class="w" type="button">🗺️ Directions in Google Maps (live traffic)</button></a>';
}

/** What happened with the Zoho invoice, as a box for the page (with a "Create invoice" button when it was not made). */
function ba_inv_box(array $r): string {
  global $self, $invWhat;
  $n = ba_h($r['number'] ?? ''); $old = !empty($r['old']); $err = (string) ($r['error'] ?? '');
  $what = ba_h($invWhat);
  [$ok, $t] = match ($r['state'] ?? 'off') {
    'made' => [true, $old ? "🧾 Invoice $n" : "🧾 Draft invoice $n was made in Zoho: $what, " . BZ_DEFAULT_TAX . '% tax. It was not emailed.' . (!empty($r['older']) ? ' The older draft for this address (' . ba_h(implode(', ', array_slice($r['older'], 0, 4))) . ') was not changed.' : '')],
    'linked' => [true, $old ? "🧾 Invoice $n" : "🧾 This customer already has an open draft for this address, $n. No new one was made and $n was not changed, so this booking's price and service ($what) are not on it."],
    'none' => [false, '⚠️ This job has no bill. ' . ($old ? 'It was confirmed with the invoice tick off.' : 'The invoice tick was off, so none was made.')
                      . ($err !== '' ? ' Zoho could not be checked for an open draft (' . ba_h($err) . ').' : '')],
    'pending' => [false, '⚠️ The Zoho invoice for this job is not made yet.'],
    'failed' => [false, '⚠️ The Zoho invoice was NOT made' . ($err !== '' ? ': ' . ba_h($err) : '') . '. The booking itself is confirmed.'],
    default => [true, ''],
  };
  if ($t === '') return '';
  $check = (array) ($r['check'] ?? []);
  $notes = ($check && implode('', $check) !== '' ? '<br>👤 ' . BZ_CHECK . ': ' . ba_h(implode('; ', $check)) : '')
         . implode('', array_map(fn($w) => '<br>⚠️ ' . ba_h($w), $r['warn'] ?? []));
  $calm = $ok && $notes === '';
  if (!empty($r['renamed'])) $notes .= '<br>👤 The name of this customer in Zoho is now ' . ba_h($r['renamed']) . ', also on old invoices.';
  return '<div class="msg" style="background:' . ($calm ? '#ecfdf3;border-color:#a7f3d0;color:#065f46' : '#fffbeb;border-color:#fde68a;color:#92400e') . '">' . $t . $notes . '</div>'
    . (in_array($r['state'], ['pending', 'failed'], true)
      ? '<form method="post" action="' . ba_h($r['url'] ?? $self) . '" onsubmit="var b=this.querySelector(\'button\');b.disabled=true;b.textContent=\'Working…\'"><input type="hidden" name="a" value="invoice"><button class="g" type="submit" style="margin:0 0 14px">🧾 Create invoice (no message to the customer)</button></form>' : '');
}

// ---------------- Day and time picker (Change time, Return visit, New job, Book again) ----------------
/** JSON for the picker: the day's standard times and the jobs already on it. Only reachable with a booking's signed link. */
function ba_day(string $id): void {
  $date = (string) ($_GET['date'] ?? '');
  $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, bk_tz());
  if (!$day || $day->format('Y-m-d') !== $date) bk_json(['ok' => false, 'error' => 'Pick a date.'], 422);
  $next = $day->modify('+1 day');
  try {
    $jobs = []; $busy = [];
    foreach (bk_day_events($day) as $e) {
      $p = $e['extendedProperties']['private'] ?? []; $sum = (string) ($e['summary'] ?? '');
      if (in_array($p['bkStatus'] ?? '', ['moved', 'declined'], true) || preg_match('/^(CANCELLED|MOVED)\b/u', $sum)) continue;
      if (!empty($_GET['skip']) && ($e['id'] ?? '') === $id) continue; // Change time: the booking being moved doesn't block itself
      $all = isset($e['start']['date']);
      $s = (new DateTimeImmutable($e['start']['dateTime'] ?? $e['start']['date'], bk_tz()))->setTimezone(bk_tz());
      $n = (new DateTimeImmutable($e['end']['dateTime'] ?? $e['end']['date'], bk_tz()))->setTimezone(bk_tz());
      $from = max($s, $day); $to = min($n, $next);
      if ($to <= $from) continue;
      $name = trim(preg_replace('/^CONFIRMED:?\s*/iu', '', ba_base($sum))) ?: 'Busy';
      if (!empty($p['bkReturnOf'])) $name = 'Return visit: ' . $name;
      if (!str_contains($name, '(') && preg_match('/,\s*([^,\d]+),\s*(?:ON|Ontario)\b/u', (string) ($e['location'] ?? ''), $m)) $name .= ' (' . trim($m[1]) . ')';
      $isBusy = ($e['transparency'] ?? 'opaque') !== 'transparent';
      if ($isBusy) $busy[] = [$s, $n];
      $jobs[] = ['time' => $all || ($s <= $day && $n >= $next) ? 'All day' : bk_when_parts($from, $to)[1], 'name' => $name, 'busy' => $isBusy, 'isNew' => ($p['bkStatus'] ?? '') === 'new',
                 's' => (int) $from->format('G') * 60 + (int) $from->format('i'), 'e' => $to == $next ? 1440 : (int) $to->format('G') * 60 + (int) $to->format('i')];
    }
  } catch (Throwable $e) {
    error_log('[booking] day jobs: ' . $e->getMessage());
    $jobs = null; // the times still work, only the names are missing
    try { $busy = bk_busy($day, $next); } catch (Throwable $x) { bk_json(['ok' => false, 'error' => 'The calendar could not be reached. Try again.'], 503); }
  }
  $now = new DateTimeImmutable('now', bk_tz()); $wins = [];
  foreach (bk_day_windows($day) as [$hm, $label]) {
    [$s, $n] = bk_window($date, $hm);
    $wins[] = ['start' => $hm, 'label' => $label, 'free' => !bk_overlaps($s, $n, $busy), 'past' => $s <= $now];
  }
  bk_json(['ok' => true, 'date' => $date, 'windows' => $wins, 'jobs' => $jobs, 'labels' => BK_WINDOWS]);
}

/** Day and time picked in the form: a standard time (start) or a custom one (custom_start + custom_end), same rules as the owner booking page. */
function ba_pick(string $back): array {
  global $self;
  $go = '<p><a href="' . ba_h($self) . '&a=' . $back . '">Go back</a></p>';
  $date = (string) ($_POST['date'] ?? ''); $cs = (string) ($_POST['custom_start'] ?? ''); $ce = (string) ($_POST['custom_end'] ?? '');
  $win = null;
  if ($cs . $ce !== '') {
    $t = function (string $hm) use ($date) { $x = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "$date $hm", bk_tz()); return $x && $x->format('Y-m-d H:i') === "$date $hm" ? $x : null; };
    [$s, $e] = [$t($cs), $t($ce)];
    if ($s && $e && $e > $s) $win = [$s, $e];
  } else $win = bk_window($date, (string) ($_POST['start'] ?? ''));
  if (!$win) ba_page('Please pick a day and time. Nothing was saved or sent.', $go, 'bad');
  if ($win[0] <= new DateTimeImmutable('now', bk_tz())) ba_page('That time has already passed. Pick another one. Nothing was saved or sent.', $go, 'bad');
  if ($win[0] > (new DateTimeImmutable('today', bk_tz()))->modify('+' . BA_DAYS_AHEAD . ' days')) ba_page('That is too far ahead (max ' . BA_DAYS_AHEAD . ' days). Nothing was saved or sent.', $go, 'bad');
  return [$win[0], $win[1]];
}

/** ['price' => …] from the form's price box; [] when an older open page has no such box. */
function ba_price_in(string $back): array {
  global $self;
  if (!isset($_POST['price'])) return [];
  $p = bk_price_in(mb_substr(trim((string) $_POST['price']), 0, 12));
  if ($p === null) ba_page('The price must be a number, like 120. Nothing was saved or sent.', '<p><a href="' . ba_h($self) . '&a=' . $back . '">Go back</a></p>', 'bad');
  return $p === '' ? [] : ['price' => $p];
}

/** Event id for a new entry. Pressing twice (same open form, same time) gives the same id, and Google refuses the second one. */
function ba_new_id(string $from): string {
  $n = (string) ($_POST['n'] ?? '');
  if (!preg_match('/^[a-f0-9]{16}$/', $n)) return 'bk' . bin2hex(random_bytes(10));
  $k = array_map(fn($f) => (string) ($_POST[$f] ?? ''), ['a', 'date', 'start', 'custom_start', 'custom_end']);
  return 'bk' . substr(hash('sha256', implode('|', [$from, $n, ...$k])), 0, 20);
}

/** Saves a new calendar entry. Shows a page and stops when an earlier press already saved it. */
function ba_insert(array $newEv): void {
  try { bk_insert_event($newEv); }
  catch (Throwable $e) {
    if ($e->getCode() === 409) ba_page('This was already saved by the first press. Nothing was sent again.',
      '<p><a href="' . ba_h(bk_action_url($newEv['id'])) . '"><button class="g" type="button">Open the new booking</button></a></p><p class="small">The page shows if the customer got the message.</p>', 'ok');
    if ($e->getCode() !== 0) throw $e;
    bk_get_event($newEv['id']); // no answer in time: carry on if Google did save it, otherwise this throws
  }
}

/** A new yellow entry for the customer of $ev: name, phone, email, address and map point. Service, details and price come from $more. */
function ba_same_customer(array $ev, array $more, DateTimeImmutable $s, DateTimeImmutable $e): array {
  $d = (string) ($ev['description'] ?? ''); $loc = (string) ($ev['location'] ?? ''); $p = $ev['extendedProperties']['private'] ?? [];
  [$first, $phone] = bk_event_customer($ev);
  [$fn, $ln] = array_pad(preg_split('/\s+/', bz_desc_get($d, 'Customer') ?: $first, 2), 2, '');
  $city = preg_match('/,\s*([^,]+),\s*ON\b/u', $loc, $m) || preg_match('/\(([^()]+)\)\s*$/u', (string) ($ev['summary'] ?? ''), $m) ? trim($m[1]) : 'Brampton';
  $new = bk_build_event($more + [
    'firstName' => $fn, 'lastName' => $ln, 'phone' => $phone, 'email' => bz_desc_get($d, 'Email'),
    'fullAddress' => $loc, 'address' => $loc, 'unit' => '', 'city' => $city, 'postal' => '',
    'service' => 'Service call', 'details' => '(none given)', 'photoCount' => 0, 'price' => '',
    'lat' => (string) ($p['bkLat'] ?? ''), 'lng' => (string) ($p['bkLng'] ?? ''),
  ], $s, $e);
  $z = $ev['extendedProperties']['private']['bkZohoId'] ?? ''; if ($z !== '') $new['extendedProperties']['private']['bkZohoId'] = $z; // the Zoho customer he picked
  $new['extendedProperties']['private'] += $more['props'] ?? []; // which bill it belongs to, see BZ_PROPS
  return $new;
}

/**
 * Saves the new entry of Return visit ($kind = return), New job (new) and Book again (again).
 * Main button (go = confirm): it is confirmed in the same step, and the two ticks decide about the message and the invoice.
 * Anything else, also an older open page: it is only saved in yellow; nothing is sent and no invoice is made.
 */
function ba_new(array $newEv, string $kind): void {
  global $invWhat;
  $ok = ($_POST['go'] ?? '') === 'confirm';
  $notify = $ok && ($_POST['notify'] ?? '') === '1';
  $makeInv = $ok && ($_POST['invoice'] ?? '') === '1';
  $isRet = $kind === 'return';
  $nid = $newEv['id'];
  [$saved, $done, $what] = ['return' => ['Return visit saved', 'Return visit confirmed', 'return visit'], 'new' => ['New job saved', 'New job confirmed', 'new job'],
    'again' => ['Booked again', 'Booked again and confirmed', 'new booking']][$kind];
  $open = '<p><a href="' . ba_h(bk_action_url($nid)) . '"><button class="g" type="button">Open the ' . $what . '</button></a></p>';
  [$first, $phone] = bk_event_customer($newEv);
  [$nd, $nt] = bk_when_parts(new DateTimeImmutable($newEv['start']['dateTime'], bk_tz()), new DateTimeImmutable($newEv['end']['dateTime'], bk_tz()));
  $invWhat = bz_money(bz_price($newEv)) . ' for "' . bz_item($newEv) . '"';
  if ($ok) {
    $newEv = ba_mark($newEv) + $newEv;
    $props = $newEv['extendedProperties']['private'] + ($notify ? ['bkMsg' => '1'] : ['bkNoMsg' => '1']);
    if (BZ_ON && $makeInv) { $pend = bz_pending($newEv); $newEv['description'] = $pend['description']; $props = $pend['props'] + $props; }
    $newEv['extendedProperties'] = ['private' => $props];
  }
  ba_insert($newEv);
  bk_sheet_log($newEv, ($isRet ? 'Return visit – ' : '') . ($ok ? 'Confirmed' : 'New'));
  if (!$ok) ba_page('🟡 ' . $saved . ' for ' . $nd . ', ' . $nt . ' (yellow). No message was sent to the customer and no invoice was made.',
    '<p>When you are ready, open it and press <b>Confirm</b>. There you see the message and choose if it goes out.</p>' . $open, 'ok');
  $sent = $notify ? ba_send($phone, 'confirmed', [$first, $nd, $nt, (string) $newEv['location']], $nid, ['bkNoMsg' => 'failed']) : '';
  $inv = ba_inv_box(bz_run($nid, $makeInv) + ['url' => '?b=' . rawurlencode(bk_link_code($nid))]); // last, so Zoho can never hold up the calendar or the WhatsApp
  ba_page('✅ ' . $done . ' for ' . $nd . ', ' . $nt . '.'
    . (!$notify ? ' No message was sent to the customer.' : ($sent ? '' : ' The customer got the WhatsApp confirmation.')),
    $sent . $inv . (['return' => '<p>The first visit stays on the calendar as it is.</p>', 'new' => '<p>The earlier job stays on the calendar as it is.</p>'][$kind] ?? '') . $open, 'ok');
}

// ---- Parts of the form ----
function ba_who(string $name, string $phone, string $addr, array $lines, string $notes = ''): string {
  return '<section class="ob-card"><h2>👤 Customer</h2><p class="ob-who">' . ba_h($name) . '</p><ul class="ob-lines">'
    . ($phone !== '' ? '<li>📞 <a href="' . ba_h(bk_wa_url($phone)) . '">' . ba_h($phone) . '</a> <span class="ob-muted">(WhatsApp)</span></li>' : '')
    . ($addr !== '' ? '<li>📍 <a href="' . ba_h(bk_directions_url($addr)) . '" target="_blank" rel="noopener">' . ba_h($addr) . '</a></li>' : '')
    . implode('', array_map(fn($l) => '<li>' . $l . '</li>', $lines)) . '</ul>'
    . ($notes !== '' ? '<details class="ob-more"><summary>Details and notes</summary><div>' . ba_h($notes) . '</div></details>' : '') . '</section>';
}
function ba_when(): string {
  return '<section class="ob-card ob-c-when"><h2>📅 New day and time</h2><label class="ob-field"><span>Date</span><input type="date" id="ob-date"></label>'
    . '<div class="ob-cal" id="ob-cal" hidden></div><div class="ob-slots" id="ob-slots"></div>'
    . '<p class="ob-note" id="ob-note" role="status">Pick a date to see the times and the jobs on that day.</p><div class="ob-jobs" id="ob-jobs" hidden></div></section>';
}
function ba_price_box(array $ev): string {
  $p = bz_price($ev); $p = floor($p) === $p ? (string) (int) $p : number_format($p, 2, '.', '');
  return '<label class="ob-field"><span>Price for the invoice</span><span class="ob-price"><b>$</b><input name="price" type="text" inputmode="decimal" value="' . $p . '" data-def="' . $p . '" maxlength="9" autocomplete="off"></span></label>';
}
/** $cards: the cards above the message; they close the first column themselves. Change time has no "save in yellow" button. */
function ba_form(string $action, string $cards, string $tick): string {
  global $self;
  $hidden = implode('', array_map(fn($k) => '<input type="hidden" name="' . $k . '">', ['date', 'start', 'custom_start', 'custom_end', 'go']));
  return '<form id="bf" method="post" action="' . ba_h($self) . '" autocomplete="off" novalidate data-day="' . ba_h($self . '&a=day' . ($action === 'reschedule' ? '&skip=1' : '')) . '">'
    . '<input type="hidden" name="a" value="' . $action . '"><input type="hidden" name="n" value="' . bin2hex(random_bytes(8)) . '">' . $hidden
    . '<div class="ob-cols"><div class="ob-col">' . $cards . '<section class="ob-card ob-c-msg"><h2>💬 Message to the customer</h2>' . $tick . '<p class="ob-error" id="ob-error" role="alert"></p>'
    . ($action !== 'reschedule' ? '<button class="ob-act2" type="submit" onclick="this.form.go.value=\'yellow\'">🟡 Save as yellow, decide later<br>(no message, no invoice)</button>' : '')
    . '</section></div></div></form><p><a href="' . ba_h($self) . '">← Back</a></p>'
    . '<div class="ob-pop" id="ob-pop" hidden><div class="ob-pop-box" role="dialog" aria-modal="true" aria-label="Pick a custom time"><h3>Custom time</h3><div class="ob-wheels">'
    . '<div class="ob-wcol"><span>Start</span><div class="ob-wheel" id="ob-w-start"></div></div><div class="ob-wcol"><span>End</span><div class="ob-wheel" id="ob-w-end"></div></div></div>'
    . '<p class="ob-dur" id="ob-dur"></p><div class="ob-pop-btns"><button type="button" class="ob-pop-cancel" id="ob-pop-cancel">Cancel</button><button type="button" class="ob-pop-ok" id="ob-pop-ok">Done</button></div></div></div>';
}

/** Button texts for a step that confirms. Key = invoice tick, then message tick ("10" = invoice, no message). */
function ba_btns(string $do): array {
  if (!BZ_ON) return ['01' => "$do and send WhatsApp", '00' => "$do without message"];
  return ['11' => "$do, create invoice and send WhatsApp", '10' => "$do and create invoice (no message)",
          '01' => "$do and send WhatsApp (no invoice)", '00' => "$do only (no invoice, no message)"];
}

/**
 * The ticks (all on by default), a preview of the customer's message and the form's button.
 * Used wherever a customer can get a message: Confirm, Change time, Return visit, New job, Book again and Decline.
 * "Create invoice" and "Send WhatsApp to customer" work on their own, so all four combinations are possible.
 * $invoice: what the invoice will say; '' = no invoice is made at this step, so there is no invoice tick.
 * $btn: button texts, see ba_btns() (without the invoice tick only "01" and "00" are used).
 * $bill: the booking's bz_same_work() (a New job is billed on its own, so the words under the invoice tick differ).
 * {D} and {T} in $vars follow the day and time picked in the form; {P} and {S} in $invoice its price and service boxes.
 */
function ba_tick(string $phone, string $template, array $vars, string $invoice, string $cls, array $btn, array $bill = []): string {
  $m = bk_wa_preview($template, $vars);
  $newJob = !empty($bill['bkNewJob']); $own = isset($bill['bkInvOf']);
  $invOn = 'Invoice draft in Zoho: ' . $invoice . ', ' . BZ_DEFAULT_TAX . '% tax, not emailed. ' . (!$newJob
    ? 'If this customer already has an open draft for this address, no new one is made and that one stays as it is.'
    : ($own ? "If this job's own draft is still open, no new one is made and that one stays as it is." : 'This job gets its own draft. An older open draft for this customer stays as it is.'));
  $invOff = !$newJob ? 'No new invoice will be made. If this customer already has an open draft for this address, its number still goes on the calendar.'
    : ($own ? "No new invoice will be made. If this job's own draft is still open, its number still goes on the calendar." : 'No invoice will be made for this job.');
  $js = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
  $tick = fn(string $name, string $label) => '<input type="hidden" name="' . $name . '" value="0">'
    . '<label class="tick" style="margin-top:14px"><input type="checkbox" name="' . $name . '" value="1" id="' . $name . '" checked autocomplete="off"> ' . $label . '</label>';
  return ($invoice !== '' ? $tick('invoice', 'Create invoice') . '<p class="small" id="invn" style="margin:8px 2px 0">' . ba_h($invOn) . '</p>' : '')
    . $tick('notify', 'Send WhatsApp to customer')
    . '<div class="pre" id="pre"><small id="prehead">The customer will get this message (' . ba_h($phone) . '):</small><span id="prebody">' . ba_h($m['body']) . '</span>'
    . implode('', array_map(fn($b) => '<span class="pb">↗ ' . ba_h($b) . '</span>', $m['buttons'])) . '</div>'
    . '<button class="' . $cls . '" type="submit" id="cbtn" onclick="if(this.form.go)this.form.go.value=\'confirm\'">' . $btn[$invoice !== '' ? '11' : '01'] . '</button>'
    . '<script>(function(){var g=function(x){return document.getElementById(x)},n=g("notify"),v=g("invoice"),b=g("cbtn"),p=g("pre"),i=g("invn"),h=g("prehead"),y=g("prebody"),on=h.textContent,F=n.form,E=F.elements,'
    . 'body=' . $js($m['body']) . ',inv=' . $js($invOn) . ',t=' . $js((object) $btn) . ';'
    // Price and service are read the same way as on the server (bk_price_in, bz_money, bz_item)
    . 'function P(){var x=E.price;if(!x)return"";var r=(x.value.trim()||x.dataset.def).replace(/[$\s]/g,"").replace(/,(\d{1,2})$/,".$1").replace(/,(?=\d{3})/g,""),ok=/^\d{1,5}(\.\d{1,2})?$/.test(r)&&Number(r)>0;F.dataset.badprice=ok?"":"1";'
    . 'if(!ok)return"(check the price)";var k=Number(r),z=(k%1?k.toFixed(2):String(k)).split(".");z[0]=z[0].replace(/\B(?=(\d{3})+$)/g,",");return"$"+z.join(".")}'
    . 'function S(){var x=E.service;if(!x)return"";if(x.value==="other")x=E.service_other;if(!x.value.trim()&&!x.dataset.def)return"(choose a service)";var r=(x.value.trim().slice(0,80)||x.dataset.def).replace(/[<>]/g,"").replace(/\s+/g," ").trim();return/^Other…?$/.test(r)||!r?' . $js(BZ_ITEM) . ':r}'
    . 'function f(){b.textContent=t[(v&&v.checked?"1":"0")+(n.checked?"1":"0")];p.className=n.checked?"pre":"pre off";h.textContent=n.checked?on:"🔕 No message. The customer will NOT get this:";'
    . 'if(v)i.textContent=v.checked?inv.split("{P}").join(P()).split("{S}").join(S()):' . $js($invOff) . ';else P();'
    . 'y.textContent=body.split("{D}").join(F.dataset.d||"(pick a day)").split("{T}").join(F.dataset.t||"(pick a time)")}'
    . '["change","input","when"].forEach(function(k){F.addEventListener(k,f)});window.addEventListener("pageshow",function(){b.disabled=false;f()});f()})()</script>';
}

/** What his "Change the name in Zoho too" tick on the owner page will do when this booking is confirmed. */
function ba_rename_line(array $ev): string {
  $p = $ev['extendedProperties']['private'] ?? [];
  return BZ_ON && ($p['bkStatus'] ?? '') === 'new' && ($p['bkZohoName'] ?? '') !== '' ? '<p class="small" style="margin:12px 2px 0">👤 The name in Zoho will change from ' . ba_h($p['bkZohoWas'] ?? '') . ' to ' . ba_h(bz_name((string) $p['bkZohoName'])) . ', also on old invoices.</p>' : '';
}

/** "Service: Leak" → "Service: Return visit – Leak" */
function ba_ret_service(string $desc): string { return preg_replace('/^Service:[ \t]*(?!Return visit)/m', 'Service: Return visit – ', $desc, 1); }

/** Mark the event confirmed (green) and remember the status. */
function ba_base(string $summary): string {
  // Strip status prefixes: "NEW:", "CONFIRMED:", "RETURN VISIT – CONFIRMED:", "MOVED → …:" etc., and an old "Return visit – " label
  $s = preg_replace('/^(RETURN VISIT – (NEW|CONFIRMED)|NEW|CONFIRMED|RESCHEDULED|CANCELLED|MOVED[^:]*):\s*/u', '', $summary);
  return preg_replace('/^Return visit – /u', '', $s);
}

function ba_mark(array $ev, array $extra = []): array {
  $priv = $ev['extendedProperties']['private'] ?? [];
  $priv['bkStatus'] = 'confirmed';
  $raw = (string) ($ev['summary'] ?? '');
  $isRet = !empty($priv['bkReturnOf']) || stripos($raw, 'return visit') !== false;
  $title = ($isRet ? 'RETURN VISIT – CONFIRMED: ' : 'CONFIRMED: ') . ba_base($raw);
  return ['colorId' => $isRet ? BK_COLOR_RETURN : BK_COLOR_CONFIRMED, 'summary' => $title, 'extendedProperties' => ['private' => $priv]] + $extra;
}

/** Sends the customer's WhatsApp. '' = sent, otherwise a box for the page; then $onFail is noted on calendar entry $evId, so its page says so later too. */
function ba_send(string $phone, string $template, array $vars, string $evId, array $onFail): string {
  try { bk_whatsapp($phone, $template, $vars); return ''; }
  catch (Throwable $e) {
    error_log('[booking] whatsapp ' . $template . ': ' . $e->getMessage());
    try { bk_patch_event($evId, ['extendedProperties' => ['private' => $onFail]]); } catch (Throwable $x) {}
    return '<div class="msg" style="background:#fffbeb;border-color:#fde68a;color:#92400e">⚠️ The WhatsApp message could not be sent (' . ba_h($e->getMessage()) . '). The customer got no message. Please message them yourself.</div>';
  }
}

$action = (string) ($_REQUEST['a'] ?? '');

// ---- Actions (button presses only) ----
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  // No Origin check here: the page sends no referrer, so browsers send "Origin: null".
  // The signed link code (checked above) is what protects these actions.
  // The ticks: notify 0 = the customer gets nothing; invoice 0 = no new draft. An older open page without any tick counts as on,
  // and one with the single old tick ("Create invoice & send customer message") still means both.
  $notify = (string) ($_POST['notify'] ?? '1') !== '0';
  $makeInv = (string) ($_POST['invoice'] ?? ($notify ? '1' : '0')) !== '0';
  try {
    if ($action === 'confirm') {
      if ($status !== 'new') ba_page('Already confirmed. No new message was sent.', $invBox . $details, 'ok');
      $isRet = !empty($ev['extendedProperties']['private']['bkReturnOf']) || stripos((string) ($ev['summary'] ?? ''), 'Return visit') !== false;
      $chg = ba_mark($ev);
      $chg['extendedProperties']['private'][$notify ? 'bkMsg' : 'bkNoMsg'] = '1';
      if ($isRet) $chg['colorId'] = BK_COLOR_RETURN;
      if (BZ_ON && $makeInv) {
        $pend = bz_pending($ev);
        $chg['description'] = $pend['description'];
        $chg['extendedProperties']['private'] = $pend['props'] + $chg['extendedProperties']['private'];
      }
      bk_sheet_log(array_replace_recursive($ev, bk_patch_event($id, $chg)), $isRet ? 'Return visit – Confirmed' : 'Confirmed');
      $warn = $sent = $notify ? ba_send($phone, 'confirmed', $confirmVars, $id, ['bkNoMsg' => 'failed']) : ''; // '' = sent, or nothing to send
      $warn .= ba_inv_box(bz_run($id, $makeInv)); // last, so Zoho can never hold up the calendar or the WhatsApp; tick off = only looks for an open draft
      ba_page('✅ Confirmed. The calendar entry is now green' . (!$notify ? '. No message was sent to the customer.' : ($sent ? '.' : ' and the customer got the WhatsApp confirmation.')),
        $warn . $mkDetails(!$notify ? 'quiet' : ($sent ? 'failed' : 'sent')), 'ok');
    }
    if ($action === 'invoice') {
      // Only for a confirmed booking whose invoice could not be made at Confirm
      if ($status !== 'confirmed' || !in_array($invState['state'], ['pending', 'failed'], true)) ba_page('Nothing to do. No new invoice was made and nothing was sent.', $invBox . $details, 'ok');
      $res = bz_run($id, true, true);
      $ok = in_array($res['state'], ['made', 'linked'], true);
      ba_page($ok ? '✅ The invoice is ready. Nothing was sent to the customer.' : 'The invoice could not be made this time. Nothing was sent to the customer.', ba_inv_box($res) . $details, $ok ? 'ok' : 'warn');
    }
    if ($action === 'decline') {
      // Second step required: the first Decline press only opens the "Are you sure?" page
      if (($_POST['sure'] ?? '') !== 'yes') { header('Location: ' . $self . '&a=decline', true, 303); exit; }
      // Kept on the calendar in grey (marked "free", so the time opens up again for bookings)
      $priv = $ev['extendedProperties']['private'] ?? [];
      $priv['bkStatus'] = 'declined'; $priv['bkCancelMsg'] = $notify ? '1' : '0';
      $summary = ba_base((string) ($ev['summary'] ?? ''));
      bk_patch_event($id, ['colorId' => BK_COLOR_CANCELLED, 'summary' => 'CANCELLED: ' . $summary, 'transparency' => 'transparent',
                           'extendedProperties' => ['private' => $priv]]);
      bk_sheet_log($ev, 'Cancelled');
      $warn = $notify ? ba_send($phone, 'cancelled', [$first, $date, $time], $id, ['bkCancelMsg' => 'failed']) : '';
      ba_page('❌ Cancelled. The entry stays on the calendar in grey and the time is free again' . (!$notify ? '. No message was sent to the customer.' : ($warn ? '.' : '. The customer got the WhatsApp cancellation.')), $warn
        . ($invState['number'] !== '' ? '<div class="msg" style="background:#fffbeb;border-color:#fde68a;color:#92400e">🧾 Invoice ' . ba_h($invState['number']) . ' stays in Zoho as it is.</div>' : '')
        . $mkDetails('declined'), 'warn');
    }
    if ($action === 'return') {
      // This visit stays as it is; a new "Return visit" entry is made (see ba_new for what the two buttons do)
      [$ns, $ne] = ba_pick('return');
      $price = ba_price_in('return');
      $newId = ba_new_id($id);
      $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 1000);
      $desc = str_replace(bk_action_url($id), bk_action_url($newId), (string) ($ev['description'] ?? ''));
      $desc = preg_replace('/^(Customer:)/m', 'RETURN VISIT – first visit: ' . $date . ', ' . $time . "\n\n$1", $desc, 1);
      $desc = ba_ret_service($desc);
      if ($note !== '') {
        $pos = strpos($desc, "Details:\n");
        if ($pos !== false) $desc = substr_replace($desc, "Details:\nReturn visit: " . $note . "\n\nFirst visit notes:\n", $pos, strlen("Details:\n"));
      }
      $priv = $ev['extendedProperties']['private'] ?? [];
      $bill = bz_same_work($priv); // this visit follows the first visit's own bill while that is still a draft
      foreach (['bkNoMsg', 'bkMsg', 'bkZohoName', 'bkZohoWas', ...BZ_PROPS] as $k) unset($priv[$k]); // they belong to the first visit; the bill is worked out again for this one
      $priv = $bill + $priv;
      if ($price) $priv['bkPrice'] = $price['price'];
      ba_new([
        'id' => $newId, 'summary' => 'RETURN VISIT – NEW: ' . ba_base((string) ($ev['summary'] ?? '')), 'location' => $addr, 'description' => bz_desc($desc, []),
        'start' => ['dateTime' => $ns->format(DATE_RFC3339), 'timeZone' => BK_TZ],
        'end' => ['dateTime' => $ne->format(DATE_RFC3339), 'timeZone' => BK_TZ],
        'colorId' => BK_COLOR_NEW,
        'extendedProperties' => ['private' => ['bkStatus' => 'new', 'bkReturnOf' => $id] + $priv],
      ], 'return');
    }
    if ($action === 'new') {
      // This job stays as it is; a normal new booking is made with only the customer copied
      if ($status !== 'confirmed') ba_page('New job is for confirmed bookings. Nothing was saved or sent.', '<p><a href="' . ba_h($self) . '">Go back</a></p>', 'bad');
      $service = (string) ($_POST['service'] ?? '');
      $service = mb_substr(trim($service === 'other' ? (string) ($_POST['service_other'] ?? '') : $service), 0, 80);
      if ($service === '') ba_page('Please choose a service. Nothing was saved or sent.', '<p><a href="' . ba_h($self) . '&a=new">Go back</a></p>', 'bad');
      [$ns, $ne] = ba_pick('new');
      ba_new(ba_same_customer($ev, ['id' => ba_new_id($id), 'service' => $service, 'source' => 'Owner (new job, same customer)',
        'details' => mb_substr(trim((string) ($_POST['details'] ?? '')), 0, 4000) ?: '(none given)', 'props' => ['bkNewJob' => '1']] + ba_price_in('new'), $ns, $ne), 'new');
    }
    if ($action === 'reschedule') {
      [$ns, $ne] = ba_pick('reschedule');
      // Overlapping another job is allowed here: the owner picked it on purpose (busy times are marked in the picker)
      // The old entry stays (purple, free) as a record; a new green entry is made at the new time with its own link.
      [$nd, $nt] = bk_when_parts($ns, $ne);
      $newId = ba_new_id($id);
      $oldLink = bk_action_url($id); $newLink = bk_action_url($newId);
      $base = ba_base((string) ($ev['summary'] ?? ''));
      $priv = $ev['extendedProperties']['private'] ?? [];
      unset($priv['bkNoMsg'], $priv['bkMsg']); // a move has its own tick
      $priv[$notify ? 'bkMsg' : 'bkNoMsg'] = '1';
      $desc = str_replace($oldLink, $newLink, (string) ($ev['description'] ?? ''));
      $desc = preg_replace('/^(Customer:)/m', 'Rescheduled from: ' . $date . ', ' . $time . "\n\n$1", $desc, 1);
      // Moving a yellow booking confirms it, so it gets its invoice here; a confirmed one keeps the number it has
      $bill = BZ_ON && $status === 'new';
      if ($bill && $makeInv) { $pend = bz_pending(['description' => $desc]); $desc = $pend['description']; }
      $newEv = [
        'id' => $newId, 'summary' => 'RESCHEDULED: ' . $base, 'location' => $addr, 'description' => $desc,
        'start' => ['dateTime' => $ns->format(DATE_RFC3339), 'timeZone' => BK_TZ],
        'end' => ['dateTime' => $ne->format(DATE_RFC3339), 'timeZone' => BK_TZ],
        'colorId' => BK_COLOR_CONFIRMED,
        'extendedProperties' => ['private' => ['bkStatus' => 'confirmed', 'bkMovedFrom' => $id] + ($bill && $makeInv ? $pend['props'] : []) + $priv],
      ];
      ba_insert($newEv);
      $priv['bkStatus'] = 'moved'; $priv['bkMovedTo'] = $newId;
      bk_patch_event($id, ['colorId' => BK_COLOR_MOVED, 'summary' => 'MOVED → ' . $nd . ', ' . $nt . ': ' . $base,
                           'transparency' => 'transparent', 'extendedProperties' => ['private' => $priv]]);
      bk_sheet_log($ev, 'Moved → ' . $nd . ', ' . $nt . '');
      bk_sheet_log($newEv, 'Rescheduled');
      $warn = $sent = $notify ? ba_send($phone, 'rescheduled', [$first, $nd, $nt, $addr], $newId, ['bkNoMsg' => 'failed']) : '';
      if ($bill) $warn .= ba_inv_box(bz_run($newId, $makeInv) + ['url' => '?b=' . rawurlencode(bk_link_code($newId))]);
      ba_page('🔁 Moved to ' . $nd . ', ' . $nt . '. New green entry made; the old time stays in purple (free)' . (!$notify ? '. No message was sent to the customer.' : ($sent ? '.' : ' and the customer got the WhatsApp message.')),
        $warn . '<p><a href="' . ba_h($newLink) . '"><button class="g" type="button">Open the new booking</button></a></p>', 'ok');
    }
  } catch (Throwable $e) {
    error_log('[booking] action ' . $action . ': ' . $e->getMessage());
    ba_page('Something went wrong. Nothing was sent to the customer.', '<p>' . ba_h($e->getMessage()) . '</p><p><a href="' . ba_h($self) . '">Try again</a></p>', 'bad');
  }
  ba_page('Unknown action.', '', 'bad');
}

// ---- Decline: ask "Are you sure?" first ----
if ($action === 'decline') {
  ba_page('Are you sure you want to decline this appointment?', $details
    . '<p style="color:#991b1b;font-weight:600">The entry will turn grey on the calendar (kept for the record, time freed up). This cannot be undone.</p>'
    . '<a href="' . ba_h($self) . '"><button class="g" type="button">↩️ No, keep this booking</button></a>'
    . '<form method="post" action="' . ba_h($self) . '" autocomplete="off" onsubmit="this.querySelector(\'button\').disabled=true">'
    . '<input type="hidden" name="a" value="decline"><input type="hidden" name="sure" value="yes">'
    . ba_tick($phone, 'cancelled', [$first, $date, $time], '', 'r', ['01' => '❌ Yes, cancel and send WhatsApp', '00' => '❌ Yes, cancel without message']) . '</form>', 'warn');
}

// ---- New job: same customer, different work (only the customer is filled in, nothing of this job) ----
if ($action === 'new') {
  if ($status !== 'confirmed') { header('Location: ' . $self, true, 303); exit; }
  $lines = [($email !== '' ? '✉️ ' . ba_h($email) : ''), '🗓 Earlier job: ' . ba_h($name . ', ' . $date . ', ' . $time), ($invState['number'] !== '' ? '🧾 Earlier invoice: ' . ba_h($invState['number']) : '')];
  ba_page('New job: same customer', ba_form('new', ba_who(bz_desc_get($descText, 'Customer') ?: $first, $phone, $addr, array_values(array_filter($lines)))
    . ba_when() . '</div><div class="ob-col"><section class="ob-card ob-c-job"><h2>🔧 New job <em class="ob-muted">(not shown to customer)</em></h2>'
    . '<label class="ob-field"><span>Service</span><select name="service" id="ob-service"><option value="">Choose a service…</option>'
    . implode('', array_map(fn($o) => '<option>' . ba_h($o) . '</option>', BA_SERVICES)) . '<option value="other">Other…</option></select></label>'
    . '<label class="ob-field" id="ob-service-other" hidden><span>Type the service</span><input name="service_other" maxlength="80" placeholder="e.g. Toilet seat replace"></label>'
    . ba_price_box([]) . '<label class="ob-field"><span>Details</span><textarea name="details" rows="3" placeholder="What to do, parts, price quoted…"></textarea></label></section>',
    ba_tick($phone, 'confirmed', [$first, '{D}', '{T}', $addr], BZ_ON ? '{P} for "{S}"' : '', 'ob-act', ba_btns('🆕 Confirm new job'), ['bkNewJob' => '1'])), '', true,
    'Different work for this customer. Going back for the same work? Use <a href="' . ba_h($self) . '&a=return">Return visit</a>.');
}

// ---- Pick a new time ----
if ($action === 'reschedule' || $action === 'return') {
  $isRet = $action === 'return';
  $custName = bz_desc_get($descText, 'Customer') ?: $name;
  $job = bz_desc_get($descText, 'Service') ?: $name;
  $lines = ['🔧 ' . ba_h($job), '🗓 ' . ($isRet ? 'First visit' : 'Now') . ': ' . ba_h($date . ', ' . $time)];
  if ($invState['number'] !== '') $lines[] = '🧾 Invoice: ' . ba_h($invState['number']);
  $who = ba_who($custName, $phone, $addr, $lines, $jobDetails === '(none given)' ? '' : $jobDetails);
  if ($isRet) {
    // Service line exactly as the new entry will have it
    $item = bz_item(['description' => ba_ret_service($descText)]);
    ba_page('Return visit: same work', ba_form('return', $who . ba_when() . '</div><div class="ob-col"><section class="ob-card ob-c-job"><h2>🔧 Job <em class="ob-muted">(not shown to customer)</em></h2>'
      . ba_price_box($ev) . '<label class="ob-field"><span>Note</span><textarea name="note" rows="3" placeholder="What is left to do / parts to bring (optional)"></textarea></label></section>',
      ba_tick($phone, 'confirmed', [$first, '{D}', '{T}', $addr], BZ_ON ? '{P} for "' . $item . '"' : '', 'ob-act', ba_btns('↩️ Confirm return visit'), bz_same_work($ev['extendedProperties']['private'] ?? []))), '', true,
      'Going back to finish or fix the same work. Different work? Use <a href="' . ba_h($self) . '&a=new">New job</a>.');
  }
  // Moving a yellow booking also confirms it, so there it has the invoice tick too, as on Confirm
  $new = BZ_ON && $status === 'new';
  ba_page('Change time', ba_form('reschedule', $who . ba_when() . '</div><div class="ob-col">',
    ba_rename_line($ev) . ba_tick($phone, 'rescheduled', [$first, '{D}', '{T}', $addr], $new ? $invWhat : '', 'ob-act',
      $new ? ba_btns('🔁 Move') : ['01' => '🔁 Move booking and send WhatsApp', '00' => '🔁 Move booking without message'], bz_same_work($ev['extendedProperties']['private'] ?? []))), '', true);
}

// ---- Main page ----
/** Confirm button with the two ticks (on by default) and a preview of the message. */
function ba_confirm_form(string $self, string $phone, array $vars, string $invWhat, array $bill): string {
  return '<form method="post" action="' . ba_h($self) . '" autocomplete="off" onsubmit="this.querySelector(\'button\').disabled=true">'
    . '<input type="hidden" name="a" value="confirm">'
    . ba_tick($phone, 'confirmed', $vars, BZ_ON ? $invWhat : '', 'g',
        ba_btns('✅ Confirm'), $bill) . '</form>';
}
$btn = fn($a, $cls, $label, $confirm = '') => '<form method="post" action="' . ba_h($self) . '"' . ($confirm ? ' onsubmit="return confirm(\'' . $confirm . '\')"' : '')
  . '><input type="hidden" name="a" value="' . $a . '"><button class="' . $cls . '" type="submit">' . $label . '</button></form>';
ba_page('Online booking', $invBox . $details . $where . '<hr style="border:0;border-top:1px solid #e5e7eb;margin:16px 0 6px">'
  . ba_rename_line($ev) . ($status === 'new' ? ba_confirm_form($self, $phone, $confirmVars, $invWhat, bz_same_work($ev['extendedProperties']['private'] ?? [])) : '')
  . '<a href="' . ba_h($self) . '&a=reschedule"><button class="b" type="button">🔁 Change time</button></a>'
  // Return visit and New job only on confirmed bookings (a new/yellow one hasn't been visited yet)
  . ($status === 'new' ? '' : '<a href="' . ba_h($self) . '&a=return"><button class="o" type="button">↩️ Return visit<br><small>Same work, going back</small></button></a>'
    . '<a href="' . ba_h($self) . '&a=new"><button class="n" type="button">🆕 New job<br><small>Same customer, different work</small></button></a>')
  . '<a href="' . ba_h($self) . '&a=decline"><button class="r" type="button">❌ Decline / cancel</button></a>'
  . '<p class="small">' . ($status === 'new' ? 'The other buttons' : 'These buttons') . ' only open the next page, nothing is sent by pressing them. There you see the exact message and a tick to turn it off. Messages go out from ' . ba_h(BK_TWILIO_FROM) . '.</p>');
