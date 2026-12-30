<?php
// POST /api/calc-email.php → "Email me this result" on the calculator pages.
// Makes a PDF of the result (logo at the top, disclaimer at the bottom), emails it to the person,
// sends a copy to info@ with the lead details, and keeps a lead record outside the public website folder.
require __DIR__ . '/_booking.php';
require __DIR__ . '/_calc-pdf.php';

const CE_CALCS = [
  'load' => 'Electrical Load Calculator',
  'vd' => 'Voltage Drop Calculator',
  'box' => 'Box Fill Calculator',
  'conduit' => 'Conduit Fill Calculator',
  'fixtures' => 'Plumbing Fixture Unit Calculator',
  'drain' => 'Drain Pipe Size Calculator',
  'heater' => 'Water Heater Size Calculator',
];
const CE_PER_IP_HOUR = 8;      // emails per connection per hour
const CE_PER_EMAIL_DAY = 5;    // emails to one address per day
const CE_ALL_DAY = 150;        // emails a day in total, so nobody can use the form to send bulk mail in the company's name
const CE_DISCLAIMER_ELEC = 'Estimate only. This calculator helps you plan. It does not replace a calculation or design by a licensed electrical contractor. Final sizing is decided by your electrical contractor, the permit and the ESA inspection. Fateh Plumbing & Electric gives no guarantee and accepts no liability for how these results are used.';
const CE_DISCLAIMER_PLUMB = 'Estimate only. This calculator helps you plan. It does not replace a design by a licensed plumber. Final sizing is decided by your plumber, the building permit and the inspector. Fateh Plumbing & Electric gives no guarantee and accepts no liability for how these results are used.';
const CE_OPTIN_TEXT = 'Yes, send me occasional plumbing and electrical tips and offers from Fateh Plumbing & Electric. I can unsubscribe at any time.';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') bk_json(['ok' => false, 'error' => 'Method not allowed'], 405);
if (!bk_origin_ok()) bk_json(['ok' => false, 'error' => 'Not allowed'], 403);

$in = json_decode((string) file_get_contents('php://input', false, null, 0, 60000), true);
if (!is_array($in)) bk_json(['ok' => false, 'error' => 'Please try again.'], 400);
// Bot trap + too fast: pretend it worked
if (!empty($in['website'])) bk_json(['ok' => true]);
if ((int) ($in['elapsed'] ?? 99) < 2) bk_json(['ok' => true]);

// Plain text only, one line, no web addresses (stops the form being used to send links)
$clean = function ($v, int $max): string {
  $s = is_scalar($v) ? (string) $v : '';
  $s = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s);
  $s = preg_replace('~(https?://|www\.)\S*~i', '', $s);
  $s = trim(preg_replace('/\s+/u', ' ', $s));
  return mb_substr($s, 0, $max);
};
$calc = (string) ($in['calc'] ?? '');
if (!isset(CE_CALCS[$calc])) bk_json(['ok' => false, 'error' => 'Unknown calculator.'], 422);
$name = $clean($in['name'] ?? '', 80);
$email = strtolower($clean($in['email'] ?? '', 120));
$optin = !empty($in['optin']);
if (mb_strlen($name) < 2) bk_json(['ok' => false, 'error' => 'Please enter your name.'], 422);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) bk_json(['ok' => false, 'error' => 'Please enter a valid email.'], 422);

$rep = is_array($in['report'] ?? null) ? $in['report'] : [];
$pairs = function ($list, int $max) use ($clean): array {
  $out = [];
  foreach (is_array($list) ? array_slice($list, 0, $max) : [] as $row) {
    if (!is_array($row) || count($row) < 2) continue;
    $l = $clean($row[0], 140); $v = $clean($row[1], 140);
    if ($l !== '' || $v !== '') $out[] = [$l, $v];
  }
  return $out;
};
$inputs = $pairs($rep['inputs'] ?? [], 40);
$results = $pairs($rep['results'] ?? [], 40);
$notes = [];
foreach (is_array($rep['notes'] ?? null) ? array_slice($rep['notes'], 0, 10) : [] as $n) { $n = $clean($n, 400); if ($n !== '') $notes[] = $n; }
if (!$results) bk_json(['ok' => false, 'error' => 'Please calculate a result first.'], 422);

// Rate limits: per connection and per email address
$limit = function (string $key, int $max, int $window): bool {
  $file = sys_get_temp_dir() . '/ce_rate_' . md5($key) . '.json';
  $now = time();
  $hits = array_filter((array) json_decode((string) @file_get_contents($file), true), fn($t) => $t > $now - $window);
  if (count($hits) >= $max) return true;
  $hits[] = $now;
  @file_put_contents($file, json_encode(array_values($hits)));
  return false;
};
if ($limit('ip:' . bk_ip_key(), CE_PER_IP_HOUR, 3600) || $limit('to:' . $email, CE_PER_EMAIL_DAY, 86400) || $limit('all', CE_ALL_DAY, 86400)) {
  bk_json(['ok' => false, 'error' => 'Too many emails sent. Please try again later.'], 429);
}

$calcName = CE_CALCS[$calc];
$now = new DateTimeImmutable('now', bk_tz());
$id = 'CALC-' . $now->format('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
$pdf = (new CalcPdf(dirname(__DIR__) . '/assets/fateh-logo-pdf.jpg'))->build([
  'title' => $calcName . ' result',
  'subtitle' => 'Prepared for ' . $name . ' on ' . $now->format('F j, Y') . '  ·  Reference ' . $id,
  'contact' => 'fatehplumelec.com  ·  ' . BK_PHONE . '  ·  info@fatehplumelec.com',
  'inputs' => $inputs, 'results' => $results, 'notes' => $notes,
  'disclaimer' => in_array($calc, ['fixtures', 'drain', 'heater'], true) ? CE_DISCLAIMER_PLUMB : CE_DISCLAIMER_ELEC,
]);
$fileName = 'Fateh-' . preg_replace('/[^A-Za-z]+/', '-', $calcName) . '-' . $now->format('Y-m-d') . '.pdf';
$fileName = str_replace('--', '-', $fileName);

// Lead record (kept outside the public website folder, never served)
$doc = rtrim($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__), '/');
$dir = dirname($doc) . '/calculator-leads';
if (!is_dir($dir)) @mkdir($dir, 0700, true);
$row = [$now->format('Y-m-d H:i:s'), $id, $name, $email, $optin ? 'Yes' : 'No', $optin ? CE_OPTIN_TEXT : '', $calcName, $clean($in['page'] ?? '', 80), bk_client_ip()];
$row = array_map(fn($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : $v, $row);
$saved = false;
if (bk_mock()) { $saved = (bool) @file_put_contents(sys_get_temp_dir() . '/ce_mock_leads.csv', implode(',', array_map(fn($v) => '"' . str_replace('"', '""', (string) $v) . '"', $row)) . "\n", FILE_APPEND); @file_put_contents(sys_get_temp_dir() . '/ce_mock_last.pdf', $pdf); }
elseif (is_dir($dir)) {
  $f = $dir . '/leads.csv';
  $new = !is_file($f);
  if ($h = @fopen($f, 'a')) {
    if ($new) fputcsv($h, ['Date (Toronto)', 'Reference', 'Name', 'Email', 'Newsletter opt-in', 'Consent wording', 'Calculator', 'Page', 'IP']);
    $saved = fputcsv($h, $row) !== false;
    fclose($h);
  }
}

// Email to the person
$first = explode(' ', $name)[0];
$sentToPerson = bk_mail($email, 'Your ' . $calcName . ' result – ' . BK_BUSINESS, implode("\n", [
  "Hi $first,", '',
  'Thank you for using our ' . $calcName . '. Your result is attached as a PDF.', '',
  'Please remember it is an estimate only. Final sizing must be confirmed by a licensed contractor, the permit and the inspector.', '',
  'If you need the work done, call or WhatsApp us at ' . BK_PHONE . ' or reply to this email.', '',
  'Thank you,', BK_BUSINESS, BK_PHONE . ' · ' . BK_SITE,
]), [[$fileName, 'application/pdf', $pdf]], BK_NOTIFY_TO);

// Copy to the office with the lead details
bk_mail(BK_NOTIFY_TO, 'Calculator lead – ' . $calcName . ' – ' . $name, implode("\n", [
  'Someone emailed themselves a calculator result (' . $id . ').' . ($saved ? '' : ' NOT saved to the lead list, please note it by hand.'), '',
  'Name: ' . $name,
  'Email: ' . $email,
  'Newsletter opt-in: ' . ($optin ? 'Yes (ticked the box: "' . CE_OPTIN_TEXT . '")' : 'No'),
  'Calculator: ' . $calcName,
  'Time: ' . $now->format('M j, Y g:i A'),
  'Sent to them: ' . ($sentToPerson ? 'Yes' : 'NO, the email failed'), '',
  'Their PDF is attached.',
]), [[$fileName, 'application/pdf', $pdf]], $email);

if (!$sentToPerson) bk_json(['ok' => false, 'error' => 'We could not send the email right now. Please try again later.'], 502);
bk_json(['ok' => true, 'id' => $id]);
