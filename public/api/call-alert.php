<?php
// AI receptionist (Dograh) -> call log + owner alert.
// Dograh's Webhook node POSTs here when a call ends. Every call is saved to the
// call log (see ai-calls.php). The owner gets an SMS when the caller left a name
// AND a full callback number, OR the call lasted more than CA_MIN_SECONDS
// (caller hung up early: the SMS then shows the number they called from).
//
// URL: https://fatehplumelec.com/api/call-alert.php?k=<secret>
// Only the SHA-256 hash of the secret is stored here, so this file holds no secret.

require __DIR__ . '/_aicalls.php';

const CA_KEY_HASH   = 'a44afebf9f718a094593344a8290dc9d9159a40bf51aa885d1e7abd43980b085';
const CA_TO         = BK_OWNER_SMS;      // 647-812-1111
const CA_RATE_LIMIT = 30;                // SMS per hour, protects the Twilio balance
const CA_MIN_SECONDS = 15;               // a call longer than this always gets an SMS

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
@file_put_contents(ac_dir() . '/last-webhook.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);

/** First non-empty value whose key ends with one of the given names. */
function ca_pick(array $flat, array $names): string {
  foreach ($names as $n) foreach ($flat as $k => $v) {
    $last = substr($k, strrpos('.' . $k, '.'));
    if ($v !== '' && strtolower($v) !== 'null' && ($last === $n || $k === $n)) return $v;
  }
  return '';
}

$name    = ca_pick($flat, ['name', 'caller_name', 'customer_name', 'full_name']);
$phone   = ca_pick($flat, ['phone', 'caller_phone', 'phone_number', 'callback_number', 'customer_phone']);
$address = ca_pick($flat, ['address', 'caller_address', 'service_address', 'customer_address']);
$problem = ca_pick($flat, ['problem', 'issue', 'problem_description', 'description']);
$run     = ca_pick($flat, ['run_id', 'workflow_run_id']);
$rec     = ca_pick($flat, ['recording_url']);
$trans   = ca_pick($flat, ['transcript_url']);
$secs    = ca_pick($flat, ['duration', 'call_duration_seconds']);
$status  = ca_pick($flat, ['status', 'call_disposition', 'call_status']);
$when    = ca_pick($flat, ['call_time']);
$caller  = ca_pick($flat, ['caller', 'caller_number', 'from_number']);   // number the call came from

$t = strtotime($when ?: 'now') ?: time();
$id = $run !== '' ? preg_replace('/[^A-Za-z0-9_-]/', '', $run) : 'x' . $t . bin2hex(random_bytes(3));
$okUrl = fn(string $u) => preg_match('#^https?://#i', $u) ? $u : '';

$digits  = preg_replace('/\D+/', '', $phone);
$isLead  = strlen($digits) >= 10 && mb_strlen(trim($name)) >= 2;
$already = ac_find($id);   // Dograh retry: don't text twice

// 1) Save every call to the log
try {
  ac_save([
    'id' => $id, 'time' => gmdate('c', $t), 'name' => $name, 'phone' => $phone ? ac_e164($phone) : '',
    'caller' => $caller ? ac_e164($caller) : '',
    'address' => $address, 'problem' => $problem, 'recording' => $okUrl($rec), 'transcript' => $okUrl($trans),
    'seconds' => is_numeric($secs) ? (int) round((float) $secs) : null, 'status' => $status, 'lead' => $isLead,
  ]);
} catch (Throwable $e) {
  error_log('[call-alert] log: ' . $e->getMessage());
}

/** SMS rule: name + full number, or a call longer than CA_MIN_SECONDS. */
function ca_should_sms(array $c): bool {
  return !empty($c['lead']) || (isset($c['seconds']) && is_numeric($c['seconds']) && (int) $c['seconds'] > CA_MIN_SECONDS);
}

/** Owner SMS text for a call. */
function ca_sms_text(array $c, string $note = ''): string {
  if (empty($c['lead'])) $note .= ' (no full details - call back)';
  $phone = trim((string) ($c['phone'] ?? ''));
  $lines = ['New call - AI receptionist' . $note];
  $lines[] = 'Name: ' . (trim((string) ($c['name'] ?? '')) ?: '-');
  $lines[] = 'Phone: ' . ($phone !== '' ? ac_e164($phone) : '-');
  $from = ac_caller($c);
  if ($from !== '' && $from !== ac_e164($phone)) $lines[] = 'Called from: ' . $from;
  if (isset($c['seconds']) && is_numeric($c['seconds'])) $lines[] = 'Length: ' . (int) $c['seconds'] . ' sec';
  $lines[] = 'Address: ' . (($c['address'] ?? '') ?: '-');
  $lines[] = 'Problem: ' . (($c['problem'] ?? '') ?: '-');
  $lines[] = 'Listen: ' . AC_PAGE . '#c' . $c['id'];
  return mb_substr(implode("\n", $lines), 0, 600);
}

/** Max CA_RATE_LIMIT texts per hour. */
function ca_rate_ok(): bool {
  $rl = sys_get_temp_dir() . '/ca_rate_' . md5(__DIR__) . '.json';
  $hits = array_filter(json_decode((string) @file_get_contents($rl), true) ?: [], fn($x) => $x > time() - 3600);
  if (count($hits) >= CA_RATE_LIMIT) return false;
  $hits[] = time();
  @file_put_contents($rl, json_encode(array_values($hits)));
  return true;
}

/**
 * Answer Dograh right away, then save a copy of the recording + transcript on this server.
 * If the caller hung up before Dograh collected name/phone, read them from the transcript
 * and send the SMS then (also when the call was longer than CA_MIN_SECONDS).
 */
function ca_done(array $out, string $id, int $code = 200): void {
  http_response_code($code);
  header('Content-Type: application/json');
  echo json_encode($out);
  if (function_exists('litespeed_finish_request')) litespeed_finish_request();
  elseif (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
  else { @ob_end_flush(); @flush(); }
  ignore_user_abort(true);
  @set_time_limit(120);
  sleep(5);   // give Dograh a moment to finish uploading the recording
  try {
    $c = ac_find($id);
    if (!$c) exit;
    ac_get_recording($c);
    if (ac_get_transcript($c) === '') { sleep(15); ac_get_transcript($c); }
    $c = ac_fill_from_transcript($c);
    if (ca_should_sms($c) && empty($c['sms']) && ca_rate_ok()) {
      bk_sms(CA_TO, ca_sms_text($c, !empty($c['guessed']) ? ' (from transcript)' : ''));
      ac_save(['id' => $id, 'sms' => 1]);
    }
  } catch (Throwable $e) {
    error_log('[call-alert] media: ' . $e->getMessage());
  }
  exit;
}

// 2) Name + full number: SMS now, once per call.
//    No name/number yet? ca_done() reads the transcript after answering Dograh, then texts
//    if it found them or the call lasted more than CA_MIN_SECONDS.
if (!$isLead) ca_done(['ok' => true, 'skipped' => 'no name or phone yet', 'logged' => $id], $id);
if ($already && !empty($already['sms'])) ca_done(['ok' => true, 'skipped' => 'already sent', 'logged' => $id], $id);
if (!ca_rate_ok()) ca_done(['ok' => false, 'error' => 'Rate limit'], $id, 429);

try {
  $sid = bk_sms(CA_TO, ca_sms_text(ac_find($id) ?? ['id' => $id, 'name' => $name, 'phone' => $phone, 'caller' => $caller, 'address' => $address, 'problem' => $problem]));
  ac_save(['id' => $id, 'sms' => 1]);
  ca_done(['ok' => true, 'sid' => $sid, 'logged' => $id], $id);
} catch (Throwable $e) {
  error_log('[call-alert] ' . $e->getMessage());
  ca_done(['ok' => false, 'error' => 'Send failed'], $id, 502);
}
