<?php
// Owner page for one online booking: Confirm / Change time / Decline.
// Each of the three has a "Send WhatsApp to customer" tick; where the booking gets confirmed there is a separate "Create invoice" tick.
// Opened from the new-booking email or the WhatsApp alert. The link carries a signed code,
// so only someone with the link can use it. Opening the link changes nothing: every action
// needs a button press (email scanners that "open" links can't confirm a booking by mistake).
require __DIR__ . '/_booking.php';
require __DIR__ . '/_zoho-draft.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

function ba_h($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

function ba_page(string $title, string $body, string $tone = ''): void {
  $colors = ['ok' => '#ecfdf3;border-color:#a7f3d0;color:#065f46', 'warn' => '#fffbeb;border-color:#fde68a;color:#92400e', 'bad' => '#fef2f2;border-color:#fecaca;color:#991b1b'];
  $box = $tone ? '<div class="msg" style="background:' . $colors[$tone] . '">' . ba_h($title) . '</div>' : '<h1>' . ba_h($title) . '</h1>';
  echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
     . '<meta name="robots" content="noindex,nofollow"><title>' . ba_h($title) . ' – ' . BK_BUSINESS . '</title><style>'
     . 'body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f3f4f6;margin:0;padding:16px;color:#111827}'
     . '.card{max-width:520px;margin:0 auto;background:#fff;border-radius:14px;padding:20px;box-shadow:0 2px 10px rgba(0,0,0,.06)}'
     . 'h1{font-size:1.25rem;margin:0 0 12px}.msg{border:1px solid;border-radius:10px;padding:12px 14px;font-weight:600;margin-bottom:14px}'
     . 'dl{margin:0 0 16px;display:grid;grid-template-columns:90px 1fr;gap:6px 10px}dt{color:#6b7280}dd{margin:0;font-weight:600}'
     . 'button,select{width:100%;font-size:1.05rem;padding:14px;border-radius:10px;border:0;margin-top:10px;cursor:pointer}'
     . 'select{border:1px solid #d1d5db;background:#fff}.g{background:#dcfce7;color:#166534;border:1px solid #86efac}.b{background:#dbeafe;color:#1e40af;border:1px solid #93c5fd}.r{background:#fee2e2;color:#991b1b;border:1px solid #fca5a5}.o{background:#ffedd5;color:#9a3412;border:1px solid #fdba74}'
     . 'a{color:#2563eb}.small{color:#6b7280;font-size:.9rem;margin-top:12px}'
     . '.dist{background:#eff6ff;border-radius:10px;padding:12px 14px;margin-bottom:10px}.dist span{color:#6b7280;font-size:.85rem}'
     . '.tick{display:flex;align-items:center;gap:12px;padding:12px 14px;border:1px solid #d1d5db;border-radius:10px;font-weight:600;cursor:pointer}.tick input{width:24px;height:24px;margin:0;accent-color:#16a34a;flex:none}'
     . '.pre{margin-top:10px;padding:12px 14px;border-radius:10px;background:#e7fbe3;border:1px solid #b7e4ae;white-space:pre-line;overflow-wrap:anywhere}.pre small{display:block;color:#6b7280;margin-bottom:6px}.pre .pb{display:block;margin-top:8px;color:#0369a1;font-weight:600}.pre.off{background:#f3f4f6;border-color:#e5e7eb;color:#9ca3af}'
     . '.map{width:100%;height:220px;border:0;border-radius:10px}.w{background:#ccfbf1;color:#115e59;border:1px solid #5eead4}'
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
if (($ev['status'] ?? '') === 'cancelled') ba_page('This booking was already declined and removed from the calendar.', '', 'warn');
if (($ev['extendedProperties']['private']['bkStatus'] ?? '') === 'moved') {
  $to = (string) ($ev['extendedProperties']['private']['bkMovedTo'] ?? '');
  $toLink = '';
  try { if ($to !== '') $toLink = bk_action_url($to); } catch (Throwable $e) {}
  ba_page('This booking was moved to a new time. This old entry stays on the calendar in purple for the record.',
    $toLink ? '<p><a href="' . ba_h($toLink) . '"><button class="g" type="button">Open the new booking</button></a></p>' : '', 'warn');
}
if (($ev['extendedProperties']['private']['bkStatus'] ?? '') === 'declined') {
  // Cancelled: offer "Book again" (same customer details, job box pre-filled and editable, new yellow booking)
  $self = '?b=' . rawurlencode($code);
  $act = (string) ($_REQUEST['a'] ?? '');
  $desc0 = strip_tags((string) ($ev['description'] ?? ''));
  $get0 = fn($label) => preg_match('/^' . $label . ':[ \t]*(.*)$/m', $desc0, $m) ? trim($m[1]) : '';
  $oldService = preg_replace('/^Return visit – /u', '', $get0('Service'));
  $oldDetails = preg_match('/^Details:\s*\n(.*?)(?:\n\s*\nPhotos:|\z)/ms', $desc0, $m) ? trim($m[1]) : '';
  if ($act === 'again' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $win = bk_window((string) ($_POST['date'] ?? ''), (string) ($_POST['start'] ?? ''));
    if (!$win || !bk_window_bookable($win[0], true)) ba_page('Please pick a day and time that has not passed.', '<p><a href="' . ba_h($self) . '&a=again">Go back</a></p>', 'bad');
    $loc = (string) ($ev['location'] ?? '');
    [$fn, $ln] = array_pad(preg_split('/\s+/', $get0('Customer'), 2), 2, '');
    [, $ph] = bk_event_customer($ev);
    $city = preg_match('/,\s*([^,]+),\s*ON\b/u', $loc, $m) ? trim($m[1]) : 'Brampton';
    $svc = mb_substr(trim((string) ($_POST['service'] ?? '')), 0, 80) ?: ($oldService ?: 'Service call');
    $b = [
      'firstName' => $fn, 'lastName' => $ln, 'phone' => $ph, 'email' => $get0('Email'),
      'fullAddress' => $loc, 'address' => $loc, 'unit' => '', 'city' => $city, 'postal' => '',
      'service' => $svc, 'details' => mb_substr(trim((string) ($_POST['details'] ?? '')), 0, 4000) ?: '(none given)',
      'lat' => '', 'lng' => '', 'photoCount' => 0, 'source' => 'Owner (book again)',
      'price' => $ev['extendedProperties']['private']['bkPrice'] ?? '',
    ];
    try { $newEv = bk_create_event($b, $win[0], $win[1]); }
    catch (Throwable $e) { error_log('[booking] book again: ' . $e->getMessage()); ba_page('Could not save to the calendar. Try again.', '', 'bad'); }
    bk_sheet_log($newEv, 'New');
    $newLink = bk_action_url((string) $newEv['id']);
    [$nd, $nt] = bk_when_parts($win[0], $win[1]);
    ba_page('📅 Booked again for ' . $nd . ', ' . $nt . ' (yellow). Nothing was sent to the customer yet.',
      '<p>Open the new booking and press <b>Confirm</b> to send the customer the WhatsApp.</p>'
      . '<p><a href="' . ba_h($newLink) . '"><button class="g" type="button">Open the new booking</button></a></p>', 'ok');
  }
  if ($act === 'again') {
    $opts = ba_slot_opts();
    if ($opts === '') ba_page('No open times in the next 2 weeks.', '<p><a href="' . ba_h($self) . '">← Back</a></p>', 'warn');
    $ta = 'width:100%;box-sizing:border-box;margin-top:4px;padding:12px;border:1px solid #d1d5db;border-radius:10px;font-size:1rem';
    ba_page('Book again: same customer, new day and time',
      '<p class="small">Name, phone and address are copied from the cancelled booking. Change the job below if it is new work.</p>'
      . '<form method="post" action="' . ba_h($self) . '" onsubmit="var v=this.slot.value.split(\'|\');this.date.value=v[0];this.start.value=v[1];this.querySelector(\'button\').disabled=true">'
      . '<input type="hidden" name="a" value="again"><input type="hidden" name="date"><input type="hidden" name="start">'
      . '<select name="slot" required>' . $opts . '</select>'
      . '<p style="margin:12px 0 0;font-weight:600">Job <span style="font-weight:400;color:#9ca3af">(not shown to customer)</span></p>'
      . '<input name="service" value="' . ba_h($oldService) . '" style="' . $ta . '">'
      . '<textarea name="details" style="' . $ta . ';min-height:80px">' . ba_h($oldDetails) . '</textarea>'
      . '<button class="b" type="submit">📅 Make the new booking</button></form>'
      . '<p class="small"><a href="' . ba_h($self) . '">← Back</a></p>');
  }
  ba_page('This booking was cancelled. It stays on the calendar in grey for the record.',
    '<p><a href="' . ba_h($self) . '&a=again"><button class="b" type="button">📅 Book again (same customer)</button></a></p>', 'warn');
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
         . '<dt>Status</dt><dd>' . ($st === 'new' ? '🟡 Waiting for you to confirm' : ($st === 'declined' ? '❌ Declined' : ($st === 'quiet' ? '🟢 Confirmed (no message sent)' : '🟢 Confirmed'))) . '</dd></dl>';
$quiet = $status === 'confirmed' && !empty($ev['extendedProperties']['private']['bkNoMsg']); // confirmed with the message tick off
$details = $mkDetails($quiet ? 'quiet' : $status);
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
    'made' => [true, $old ? "🧾 Invoice $n" : "🧾 Draft invoice $n was made in Zoho: $what, " . BZ_DEFAULT_TAX . '% tax. It was not emailed.'],
    'linked' => [true, $old ? "🧾 Invoice $n" : "🧾 This job already has an open draft, $n. No new one was made and $n was not changed, so this booking's price and service ($what) are not on it."],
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
  return '<div class="msg" style="background:' . ($calm ? '#ecfdf3;border-color:#a7f3d0;color:#065f46' : '#fffbeb;border-color:#fde68a;color:#92400e') . '">' . $t . $notes . '</div>'
    . (in_array($r['state'], ['pending', 'failed'], true)
      ? '<form method="post" action="' . ba_h($r['url'] ?? $self) . '" onsubmit="var b=this.querySelector(\'button\');b.disabled=true;b.textContent=\'Working…\'"><input type="hidden" name="a" value="invoice"><button class="g" type="submit" style="margin:0 0 14px">🧾 Create invoice</button></form>' : '');
}

/** <option>s for the owner time picker: open times plus busy ones (marked), next 2 weeks, owner view. */
function ba_slot_opts(): string {
  try { $days = bk_slots(true); } catch (Throwable $e) { $days = []; }
  $opts = '';
  foreach ($days as $d) {
    $label = (new DateTimeImmutable($d['date'], bk_tz()))->format('D, M j');
    foreach ($d['windows'] as $w) {
      // Owner can also pick a time that overlaps another job (shown as busy); times already started are left out
      $free = $w['available'];
      if (!$free && !($w['booked'] && bk_window_bookable(bk_window($d['date'], $w['start'])[0], true))) continue;
      [$md, $mt] = bk_when_parts(...array_slice(bk_window($d['date'], $w['start']), 0, 2)); // as written in the customer's message
      $opts .= '<option value="' . ba_h($d['date'] . '|' . $w['start']) . '" data-d="' . ba_h($md) . '" data-t="' . ba_h($mt) . '">' . ba_h($label . ', ' . $w['label'] . ($free ? '' : '  ⚠️ busy – overlaps another job')) . '</option>';
    }
  }
  return $opts;
}

/** Button texts for a page with both ticks. Key = invoice tick, then message tick ("10" = invoice, no message). */
function ba_btn4(string $do): array {
  return ['11' => "$do, create invoice and send WhatsApp", '10' => "$do and create invoice (no message)",
          '01' => "$do and send WhatsApp (no invoice)", '00' => "$do only (no invoice, no message)"];
}

/**
 * The ticks (all on by default), a preview of the customer's message and the form's button.
 * Used wherever this page messages the customer: Confirm, Change time and Decline.
 * "Create invoice" and "Send WhatsApp to customer" work on their own, so all four combinations are possible.
 * $invoice: what the invoice will say; '' = no invoice is made at this step, so there is no invoice tick.
 * $btn: button texts, see ba_btn4() (without the invoice tick only "01" and "00" are used). {D} and {T} in $vars follow the time picked in the form.
 */
function ba_tick(string $phone, string $template, array $vars, string $invoice, string $cls, array $btn): string {
  $m = bk_wa_preview($template, $vars);
  $invOn = 'Invoice draft in Zoho: ' . $invoice . ', ' . BZ_DEFAULT_TAX . '% tax, not emailed. If this job already has an open draft, that one is used.';
  $invOff = 'No new invoice will be made. If this job already has an open draft, its number still goes on the calendar.';
  $js = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
  $tick = fn(string $name, string $label) => '<input type="hidden" name="' . $name . '" value="0">'
    . '<label class="tick" style="margin-top:14px"><input type="checkbox" name="' . $name . '" value="1" id="' . $name . '" checked autocomplete="off"> ' . $label . '</label>';
  return ($invoice !== '' ? $tick('invoice', 'Create invoice') . '<p class="small" id="invn" style="margin:8px 2px 0">' . ba_h($invOn) . '</p>' : '')
    . $tick('notify', 'Send WhatsApp to customer')
    . '<div class="pre" id="pre"><small id="prehead">The customer will get this message (' . ba_h($phone) . '):</small><span id="prebody">' . ba_h($m['body']) . '</span>'
    . implode('', array_map(fn($b) => '<span class="pb">↗ ' . ba_h($b) . '</span>', $m['buttons'])) . '</div>'
    . '<button class="' . $cls . '" type="submit" id="cbtn">' . $btn[$invoice !== '' ? '11' : '01'] . '</button>'
    . '<script>(function(){var g=function(x){return document.getElementById(x)},n=g("notify"),v=g("invoice"),b=g("cbtn"),p=g("pre"),i=g("invn"),h=g("prehead"),y=g("prebody"),on=h.textContent,body=' . $js($m['body']) . ',t=' . $js((object) $btn) . ',s=n.form.elements.slot;'
    . 'function f(){b.textContent=t[(v&&v.checked?"1":"0")+(n.checked?"1":"0")];p.className=n.checked?"pre":"pre off";h.textContent=n.checked?on:"This message will not be sent:";if(v)i.textContent=v.checked?' . $js($invOn) . ':' . $js($invOff)
    . ';if(s){var o=s.options[s.selectedIndex];y.textContent=body.split("{D}").join(o.getAttribute("data-d")).split("{T}").join(o.getAttribute("data-t"))}}'
    . 'n.addEventListener("change",f);if(v)v.addEventListener("change",f);if(s)s.addEventListener("change",f);window.addEventListener("pageshow",function(){b.disabled=false;f()});f()})()</script>';
}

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

function ba_send(string $phone, string $template, array $vars): string {
  try { bk_whatsapp($phone, $template, $vars); return ''; }
  catch (Throwable $e) {
    error_log('[booking] whatsapp ' . $template . ': ' . $e->getMessage());
    return '<div class="msg" style="background:#fffbeb;border-color:#fde68a;color:#92400e">⚠️ The WhatsApp message could not be sent (' . ba_h($e->getMessage()) . '). Please message the customer yourself.</div>';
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
      if (!$notify) $chg['extendedProperties']['private']['bkNoMsg'] = '1';
      if ($isRet) $chg['colorId'] = BK_COLOR_RETURN;
      if (BZ_ON && $makeInv) {
        $pend = bz_pending($ev);
        $chg['description'] = $pend['description'];
        $chg['extendedProperties']['private'] = $pend['props'] + $chg['extendedProperties']['private'];
      }
      bk_sheet_log(array_replace_recursive($ev, bk_patch_event($id, $chg)), $isRet ? 'Return visit – Confirmed' : 'Confirmed');
      $warn = $sent = $notify ? ba_send($phone, 'confirmed', $confirmVars) : ''; // '' = sent, or nothing to send
      $warn .= ba_inv_box(bz_run($id, $makeInv)); // last, so Zoho can never hold up the calendar or the WhatsApp; tick off = only looks for an open draft
      ba_page('✅ Confirmed. The calendar entry is now green' . (!$notify ? '. No message was sent to the customer.' : ($sent ? '.' : ' and the customer got the WhatsApp confirmation.')),
        $warn . $mkDetails($notify ? 'confirmed' : 'quiet'), 'ok');
    }
    if ($action === 'invoice') {
      // Only for a confirmed booking whose invoice could not be made at Confirm
      if ($status !== 'confirmed' || !in_array($invState['state'], ['pending', 'failed'], true)) ba_page('Nothing to do. No new invoice was made.', $invBox . $details, 'ok');
      $res = bz_run($id, true, true);
      $ok = in_array($res['state'], ['made', 'linked'], true);
      ba_page($ok ? '✅ The invoice is ready.' : 'The invoice could not be made this time.', ba_inv_box($res) . $details, $ok ? 'ok' : 'warn');
    }
    if ($action === 'decline') {
      // Second step required: the first Decline press only opens the "Are you sure?" page
      if (($_POST['sure'] ?? '') !== 'yes') { header('Location: ' . $self . '&a=decline', true, 303); exit; }
      // Kept on the calendar in grey (marked "free", so the time opens up again for bookings)
      $priv = $ev['extendedProperties']['private'] ?? [];
      $priv['bkStatus'] = 'declined';
      $summary = ba_base((string) ($ev['summary'] ?? ''));
      bk_patch_event($id, ['colorId' => BK_COLOR_CANCELLED, 'summary' => 'CANCELLED: ' . $summary, 'transparency' => 'transparent',
                           'extendedProperties' => ['private' => $priv]]);
      bk_sheet_log($ev, 'Cancelled');
      $warn = $notify ? ba_send($phone, 'cancelled', [$first, $date, $time]) : '';
      ba_page('❌ Cancelled. The entry stays on the calendar in grey and the time is free again' . (!$notify ? '. No message was sent to the customer.' : ($warn ? '.' : '. The customer got the WhatsApp cancellation.')), $warn
        . ($invState['number'] !== '' ? '<div class="msg" style="background:#fffbeb;border-color:#fde68a;color:#92400e">🧾 Invoice ' . ba_h($invState['number']) . ' stays in Zoho as it is.</div>' : '')
        . $mkDetails('declined'), 'warn');
    }
    if ($action === 'return') {
      // This visit stays as it is; a new yellow "Return visit" entry is made (customer gets WhatsApp only on Confirm)
      $win = bk_window((string) ($_POST['date'] ?? ''), (string) ($_POST['start'] ?? ''));
      if (!$win) ba_page('Please pick a day and time.', '<p><a href="' . ba_h($self) . '&a=return">Go back</a></p>', 'bad');
      [$ns, $ne] = $win;
      if (!bk_window_bookable($ns, true)) ba_page('That time has already passed. Pick another one.', '<p><a href="' . ba_h($self) . '&a=return">Go back</a></p>', 'bad');
      $newId = 'bk' . bin2hex(random_bytes(10));
      $newLink = bk_action_url($newId);
      $base = ba_base((string) ($ev['summary'] ?? ''));
      $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 1000);
      $desc = str_replace(bk_action_url($id), $newLink, (string) ($ev['description'] ?? ''));
      $desc = preg_replace('/^(Customer:)/m', 'RETURN VISIT – first visit: ' . $date . ', ' . $time . "\n\n$1", $desc, 1);
      $desc = preg_replace('/^Service:[ \t]*(?!Return visit)/m', 'Service: Return visit – ', $desc, 1);
      if ($note !== '') {
        $pos = strpos($desc, "Details:\n");
        if ($pos !== false) $desc = substr_replace($desc, "Details:\nReturn visit: " . $note . "\n\nFirst visit notes:\n", $pos, strlen("Details:\n"));
      }
      $priv = $ev['extendedProperties']['private'] ?? [];
      unset($priv['bkNoMsg']); // belongs to the first visit's confirmation only
      foreach (BZ_PROPS as $k) unset($priv[$k]); // the bill is worked out again when this visit is confirmed
      $desc = bz_desc($desc, []);
      $newEv = [
        'id' => $newId, 'summary' => 'RETURN VISIT – NEW: ' . $base, 'location' => $addr, 'description' => $desc,
        'start' => ['dateTime' => $ns->format(DATE_RFC3339), 'timeZone' => BK_TZ],
        'end' => ['dateTime' => $ne->format(DATE_RFC3339), 'timeZone' => BK_TZ],
        'colorId' => BK_COLOR_NEW,
        'extendedProperties' => ['private' => ['bkStatus' => 'new', 'bkReturnOf' => $id] + $priv],
      ];
      bk_insert_event($newEv);
      bk_sheet_log($newEv, 'Return visit – New');
      [$nd, $nt] = bk_when_parts($ns, $ne);
      ba_page('↩️ Return visit made for ' . $nd . ', ' . $nt . ' (yellow). Nothing was sent to the customer yet.',
        '<p>This visit stays green. Open the new entry and press <b>Confirm</b> to send the customer the WhatsApp.</p>'
        . '<p><a href="' . ba_h($newLink) . '"><button class="g" type="button">Open the return visit</button></a></p>', 'ok');
    }
    if ($action === 'reschedule') {
      $win = bk_window((string) ($_POST['date'] ?? ''), (string) ($_POST['start'] ?? ''));
      if (!$win) ba_page('Please pick a new time.', '<p><a href="' . ba_h($self) . '&a=reschedule">Go back</a></p>', 'bad');
      [$ns, $ne] = $win;
      if (!bk_window_bookable($ns, true)) ba_page('That time has already passed. Pick another one.', '<p><a href="' . ba_h($self) . '&a=reschedule">Go back</a></p>', 'bad');
      // Overlapping another job is allowed here: the owner picked it on purpose (busy times are marked in the list)
      // The old entry stays (purple, free) as a record; a new green entry is made at the new time with its own link.
      [$nd, $nt] = bk_when_parts($ns, $ne);
      $newId = 'bk' . bin2hex(random_bytes(10));
      $oldLink = bk_action_url($id); $newLink = bk_action_url($newId);
      $base = ba_base((string) ($ev['summary'] ?? ''));
      $priv = $ev['extendedProperties']['private'] ?? [];
      unset($priv['bkNoMsg']); // a move has its own tick
      if (!$notify) $priv['bkNoMsg'] = '1';
      $desc = str_replace($oldLink, $newLink, (string) ($ev['description'] ?? ''));
      $desc = preg_replace('/^(Customer:)/m', 'Rescheduled from: ' . $date . ', ' . $time . "\n\n$1", $desc, 1);
      // Moving a yellow booking confirms it, so it gets its invoice here; a confirmed one keeps the number it has
      $bill = BZ_ON && $status === 'new';
      if ($bill && $makeInv) { $pend = bz_pending(['description' => $desc]); $desc = $pend['description']; }
      $newEv = bk_insert_event([
        'id' => $newId, 'summary' => 'RESCHEDULED: ' . $base, 'location' => $addr, 'description' => $desc,
        'start' => ['dateTime' => $ns->format(DATE_RFC3339), 'timeZone' => BK_TZ],
        'end' => ['dateTime' => $ne->format(DATE_RFC3339), 'timeZone' => BK_TZ],
        'colorId' => BK_COLOR_CONFIRMED,
        'extendedProperties' => ['private' => ['bkStatus' => 'confirmed', 'bkMovedFrom' => $id] + ($bill && $makeInv ? $pend['props'] : []) + $priv],
      ]);
      $newEv += ['id' => $newId, 'description' => $desc, 'location' => $addr, 'start' => ['dateTime' => $ns->format(DATE_RFC3339)], 'end' => ['dateTime' => $ne->format(DATE_RFC3339)]];
      $newEv['extendedProperties']['private']['bkStatus'] = 'confirmed';
      $priv['bkStatus'] = 'moved'; $priv['bkMovedTo'] = $newId;
      bk_patch_event($id, ['colorId' => BK_COLOR_MOVED, 'summary' => 'MOVED → ' . $nd . ', ' . $nt . ': ' . $base,
                           'transparency' => 'transparent', 'extendedProperties' => ['private' => $priv]]);
      bk_sheet_log($ev, 'Moved → ' . $nd . ', ' . $nt . '');
      bk_sheet_log($newEv, 'Rescheduled');
      $warn = $sent = $notify ? ba_send($phone, 'rescheduled', [$first, $nd, $nt, $addr]) : '';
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

// ---- Pick a new time ----
if ($action === 'reschedule' || $action === 'return') {
  $isReturn = $action === 'return';
  // Owner view: also shows short-notice open times (e.g. later today), not only 12+ hours ahead
  $opts = ba_slot_opts();
  if ($opts === '') ba_page('No open times in the next 2 weeks.', '<p>Call the customer to set a time: <a href="tel:' . ba_h(bk_e164($phone)) . '">' . ba_h($phone) . '</a></p>', 'warn');
  ba_page($isReturn ? 'Return visit: pick the day and time' : 'Change the time', $details
    . ($isReturn ? '<p class="small">This visit stays as it is (green). A new <b>yellow</b> "Return visit" entry is made with the same customer details. The customer gets a WhatsApp only when you press Confirm on it.</p>' : '')
    . '<form method="post" action="' . ba_h($self) . '" autocomplete="off" onsubmit="var v=this.slot.value.split(\'|\');this.date.value=v[0];this.start.value=v[1];this.querySelector(\'button\').disabled=true">'
    . '<input type="hidden" name="a" value="' . ($isReturn ? 'return' : 'reschedule') . '"><input type="hidden" name="date"><input type="hidden" name="start">'
    . '<select name="slot" required>' . $opts . '</select>'
    . ($isReturn ? '<p style="margin:12px 0 0;font-weight:600">Note <span style="font-weight:400;color:#9ca3af">(not shown to customer)</span></p>'
                 . '<textarea name="note" placeholder="What is left to do / parts to bring (optional)" style="width:100%;box-sizing:border-box;margin-top:10px;padding:12px;border:1px solid #d1d5db;border-radius:10px;font-size:1rem;min-height:70px"></textarea>'
                 . '<button class="b" type="submit">↩️ Make return visit</button>'
                 // Moving a yellow booking also confirms it, so there it has the invoice tick too, as on Confirm
                 : ba_tick($phone, 'rescheduled', [$first, '{D}', '{T}', $addr], BZ_ON && $status === 'new' ? $invWhat : '', 'b',
                     BZ_ON && $status === 'new' ? ba_btn4('🔁 Move') : ['01' => '🔁 Move booking and send WhatsApp', '00' => '🔁 Move booking without message'])) . '</form>'
    . '<p class="small"><a href="' . ba_h($self) . '">← Back</a></p>');
}

// ---- Main page ----
/** Confirm button with the two ticks (on by default) and a preview of the message. */
function ba_confirm_form(string $self, string $phone, array $vars, string $invWhat): string {
  return '<form method="post" action="' . ba_h($self) . '" autocomplete="off" onsubmit="this.querySelector(\'button\').disabled=true">'
    . '<input type="hidden" name="a" value="confirm">'
    . ba_tick($phone, 'confirmed', $vars, BZ_ON ? $invWhat : '', 'g',
        BZ_ON ? ba_btn4('✅ Confirm') : ['01' => '✅ Confirm and send WhatsApp', '00' => '✅ Confirm without message']) . '</form>';
}
$btn = fn($a, $cls, $label, $confirm = '') => '<form method="post" action="' . ba_h($self) . '"' . ($confirm ? ' onsubmit="return confirm(\'' . $confirm . '\')"' : '')
  . '><input type="hidden" name="a" value="' . $a . '"><button class="' . $cls . '" type="submit">' . $label . '</button></form>';
ba_page('Online booking', $invBox . $details . $where . '<hr style="border:0;border-top:1px solid #e5e7eb;margin:16px 0 6px">'
  . ($status === 'new' ? ba_confirm_form($self, $phone, $confirmVars, $invWhat) : '')
  . '<a href="' . ba_h($self) . '&a=reschedule"><button class="b" type="button">🔁 Change time</button></a>'
  // Return visit only on confirmed bookings (a new/yellow one hasn't been visited yet)
  . ($status === 'new' ? '' : '<a href="' . ba_h($self) . '&a=return"><button class="o" type="button">↩️ Return visit (went, need to come back)</button></a>')
  . '<a href="' . ba_h($self) . '&a=decline"><button class="r" type="button">❌ Decline / cancel</button></a>'
  . '<p class="small">The customer gets the WhatsApp message from ' . ba_h(BK_TWILIO_FROM) . '.</p>');
