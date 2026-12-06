<?php
// AI receptionist (Dograh) -> owner alert.
// Dograh's Webhook node POSTs here when a call ends; this sends the caller's
// details to the owner by SMS from the Twilio number.
// TEMPORARY: SMS for now. Switch to the "new_call_lead" WhatsApp template once Meta approves it.
//
// URL: https://fatehplumelec.com/api/call-alert.php?k=<secret>
// Only the SHA-256 hash of the secret is stored here, so this file holds no secret.

require __DIR__ . '/_booking.php';

const CA_KEY_HASH   = 'a44afebf9f718a094593344a8290dc9d9159a40bf51aa885d1e7abd43980b085';
const CA_TO         = BK_OWNER_SMS;      // 647-812-1111
const CA_RATE_LIMIT = 30;                // alerts per hour, protects the Twilio balance

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') bk_json(['ok' => false, 'error' => 'POST only'], 405);
if (!hash_equals(CA_KEY_HASH, hash('sha256', (string) ($_GET['k'] ?? '')))) bk_json(['ok' => false, 'error' => 'Not allowed'], 403);

$data = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($data)) $data = $_POST;

// Flatten nested JSON so field names can be found wherever Dograh puts them
function ca_flat(array $a, string $p = ''): array {
  $out = [];
  foreach ($a as $k => $v) {
    $key = strtolower($p === '' ? (string) $k : $p . '.' . $k);
    if (is_array($v)) $out += ca_flat($v, $key);
    elseif (is_scalar($v)) $out[$key] = trim((string) $v);
  }
  return $out;
}
$flat = ca_flat($data);

/** First non-empty value whose key ends with one of the given names. */
function ca_pick(array $flat, array $names): string {
  foreach ($names as $n) foreach ($flat as $k => $v) {
    $last = substr($k, strrpos('.' . $k, '.'));
    if ($v !== '' && ($last === $n || $k === $n)) return $v;
  }
  return '';
}

$name    = ca_pick($flat, ['name', 'caller_name', 'customer_name', 'full_name']);
$phone   = ca_pick($flat, ['phone', 'caller_phone', 'phone_number', 'callback_number', 'customer_phone']);
$address = ca_pick($flat, ['address', 'caller_address', 'service_address', 'customer_address']);
$problem = ca_pick($flat, ['problem', 'issue', 'problem_description', 'description', 'reason']);
$caller  = ca_pick($flat, ['caller', 'caller_number', 'from', 'from_number']);
$run     = ca_pick($flat, ['run_id', 'workflow_run_id']);

// 10-digit numbers -> +1XXXXXXXXXX so they are tappable on the phone
$fmt = function (string $p): string {
  $d = preg_replace('/\D+/', '', $p);
  if (strlen($d) === 10) return '+1' . $d;
  if (strlen($d) === 11 && $d[0] === '1') return '+' . $d;
  return $p;
};

// Send only when the caller left BOTH a name and a full callback number
// (skips hang-ups, wrong numbers, tests). 200 so Dograh does not retry.
$digits = preg_replace('/\D+/', '', $phone);
if (strlen($digits) < 10) bk_json(['ok' => true, 'skipped' => 'no phone number']);
if (mb_strlen(trim($name)) < 2) bk_json(['ok' => true, 'skipped' => 'no name']);

// Simple hourly limit (only real alerts count)
$rl = sys_get_temp_dir() . '/ca_rate_' . md5(__DIR__) . '.json';
$hits = array_filter(json_decode((string) @file_get_contents($rl), true) ?: [], fn($t) => $t > time() - 3600);
if (count($hits) >= CA_RATE_LIMIT) bk_json(['ok' => false, 'error' => 'Rate limit'], 429);
$hits[] = time();
@file_put_contents($rl, json_encode(array_values($hits)));

$lines = ['New call - AI receptionist'];
$lines[] = 'Name: '    . ($name    ?: '-');
$lines[] = 'Phone: '   . ($phone ? $fmt($phone) : '-');
if ($caller && $fmt($caller) !== $fmt($phone)) $lines[] = 'Called from: ' . $fmt($caller);
$lines[] = 'Address: ' . ($address ?: '-');
$lines[] = 'Problem: ' . ($problem ?: '-');
if ($run) $lines[] = 'Dograh run #' . $run;
$text = mb_substr(implode("\n", $lines), 0, 600);

try {
  $sid = bk_sms(CA_TO, $text);
  bk_json(['ok' => true, 'sid' => $sid]);
} catch (Throwable $e) {
  error_log('[call-alert] ' . $e->getMessage());
  bk_json(['ok' => false, 'error' => 'Send failed'], 502);
}
