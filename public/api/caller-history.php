<?php
// AI receptionist (Dograh) -> "what did this caller tell us before?"
// Dograh's Start Call node (Advanced Settings > Pre-Call Data Fetch) POSTs here when a
// call connects. We answer with the caller's last few calls from the call log, one short
// line each (date, name, address, problem). Nothing from Zoho, no prices, no job status.
//
// URL: https://fatehplumelec.com/api/caller-history.php?k=<secret>
// Same secret as call-alert.php (the key already in the Dograh webhook URL).
// Only its SHA-256 hash is stored here, so this file holds no secret.
// Unknown or hidden numbers get caller_history = "none" and nothing else.

require __DIR__ . '/_aicalls.php';

const CH_KEY_HASH   = 'a44afebf9f718a094593344a8290dc9d9159a40bf51aa885d1e7abd43980b085'; // = CA_KEY_HASH
const CH_MAX_CALLS  = 4;     // how many earlier calls to tell the agent about
const CH_MAX_DAYS   = 365;   // ignore calls older than this
const CH_RATE_LIMIT = 120;   // lookups per hour

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') bk_json(['ok' => false, 'error' => 'POST only'], 405);

$given = (string) ($_GET['k'] ?? '');
if ($given === '' && preg_match('/^Bearer\s+(\S+)$/i', (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''), $m)) $given = $m[1];
if ($given === '') $given = (string) ($_SERVER['HTTP_X_API_KEY'] ?? '');
if (!hash_equals(CH_KEY_HASH, hash('sha256', $given))) bk_json(['ok' => false, 'error' => 'Not allowed'], 403);

/** Max CH_RATE_LIMIT lookups per hour. */
function ch_rate_ok(): bool {
  $rl = sys_get_temp_dir() . '/ch_rate_' . md5(__DIR__) . '.json';
  $hits = array_filter(json_decode((string) @file_get_contents($rl), true) ?: [], fn($x) => $x > time() - 3600);
  if (count($hits) >= CH_RATE_LIMIT) return false;
  $hits[] = time();
  @file_put_contents($rl, json_encode(array_values($hits)));
  return true;
}

/** Plain, short, one line. */
function ch_clean(string $s, int $max): string {
  $s = trim(preg_replace('/\s+/u', ' ', strip_tags($s)));
  if ($s === '-' || strtolower($s) === 'null' || strtolower($s) === 'none') return '';
  return mb_strlen($s) > $max ? rtrim(mb_substr($s, 0, $max - 1)) . '…' : $s;
}

/** Answer Dograh. Always the same shape, so the prompt variables always exist. */
function ch_answer(array $ctx): void {
  $base = ['caller_history' => 'none', 'caller_previous_calls' => 0];
  bk_json(['initial_context' => array_merge($base, $ctx)]);
}

$data = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($data)) $data = $_POST;
$from = (string) ($data['call_inbound']['from_number'] ?? $data['from_number'] ?? $data['caller'] ?? '');
$num  = ac_caller(['caller' => $from]);      // '' if hidden, bad, or one of our own numbers
if ($num === '' || !ch_rate_ok()) ch_answer([]);
$want = substr(preg_replace('/\D+/', '', $num), -10);

$tz = bk_tz();
$cut = time() - CH_MAX_DAYS * 86400;
$lines = [];
$total = 0;
foreach (ac_calls() as $c) {                  // newest first
  // Same caller = the number the call came from; for older calls with no caller number, the number they gave
  $k = preg_replace('/\D+/', '', ac_caller($c) ?: (string) ($c['phone'] ?? ''));
  if (strlen($k) < 10 || substr($k, -10) !== $want) continue;
  $t = strtotime((string) ($c['time'] ?? '')) ?: 0;
  if ($t < $cut) continue;
  $n = ch_clean((string) ($c['name'] ?? ''), 40);
  $a = ch_clean((string) ($c['address'] ?? ''), 80);
  $p = ch_clean((string) ($c['problem'] ?? ''), 140);
  if ($n === '' && $a === '' && $p === '') continue;   // hung up before saying anything useful
  $total++;
  if (count($lines) >= CH_MAX_CALLS) continue;
  $d = (new DateTimeImmutable('@' . $t))->setTimezone($tz)->format('M j, Y');
  $bits = [];
  if ($n !== '') $bits[] = 'name ' . $n;
  if ($a !== '') $bits[] = 'address ' . $a;
  $bits[] = 'problem: ' . ($p !== '' ? $p : 'not given');
  $lines[] = '- ' . $d . ': ' . implode('; ', $bits);
}

if (!$lines) ch_answer([]);
ch_answer([
  'caller_history'        => implode("\n", $lines),   // newest first
  'caller_previous_calls' => $total,
]);
