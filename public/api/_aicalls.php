<?php
// Shared code for the AI receptionist call log (call-alert.php + ai-calls.php).
// Never served directly. Call data lives OUTSIDE the website folder, so website
// deploys never wipe it: <domain folder>/ai-calls-data/
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }

require_once __DIR__ . '/_booking.php';

const AC_LOGIN_HASH = '$2y$10$7x/wQwwxmnXGHOY2eokWhubVdz695NUrlUDbzWYCAT1pz2zw1pLEO';
const AC_COOKIE     = 'fpe_ai_calls';
const AC_COOKIE_DAYS = 120;
const AC_PAGE       = BK_SITE . '/api/ai-calls.php';

function ac_dir(): string {
  $doc = rtrim($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__), '/');
  $dir = dirname($doc) . '/ai-calls-data';
  if (!is_dir($dir)) @mkdir($dir, 0700, true);
  return $dir;
}

/** All calls, newest first. */
function ac_calls(): array {
  $file = ac_dir() . '/calls.jsonl';
  if (!is_readable($file)) return [];
  $out = [];
  foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $c = json_decode($line, true);
    if (!is_array($c) || empty($c['id'])) continue;
    $k = (string) $c['id'];
    if (isset($out[$k])) {
      // Same call sent again (retry): keep the first time, fill in only what is new
      unset($c['time']);
      $out[$k] = array_merge($out[$k], array_filter($c, fn($v) => $v !== '' && $v !== null && $v !== false));
    } else {
      $out[$k] = $c;
    }
  }
  $out = array_values($out);
  usort($out, fn($a, $b) => strcmp((string) ($b['time'] ?? ''), (string) ($a['time'] ?? '')));
  return $out;
}

function ac_find(string $id): ?array {
  foreach (ac_calls() as $c) if ((string) $c['id'] === $id) return $c;
  return null;
}

function ac_save(array $call): void {
  $fp = fopen(ac_dir() . '/calls.jsonl', 'a');
  if (!$fp) throw new RuntimeException('Call log not writable');
  flock($fp, LOCK_EX);
  fwrite($fp, json_encode($call, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
  flock($fp, LOCK_UN);
  fclose($fp);
}

function ac_seen(): array {
  $s = json_decode((string) @file_get_contents(ac_dir() . '/seen.json'), true);
  return is_array($s) ? $s : [];
}

function ac_mark_seen(string $id): void {
  $s = ac_seen();
  $s[$id] = time();
  @file_put_contents(ac_dir() . '/seen.json', json_encode($s), LOCK_EX);
}

// ---- Login cookie: "<expiry>.<hmac>", signed with the Twilio token (never stored here) ----
function ac_cookie_sig(string $exp): string {
  $key = bk_twilio_token();
  if (!$key) throw new RuntimeException('Twilio key file not found');
  return hash_hmac('sha256', 'ai-calls|' . $exp, $key);
}

function ac_logged_in(): bool {
  $v = (string) ($_COOKIE[AC_COOKIE] ?? '');
  if (!preg_match('/^(\d+)\.([a-f0-9]{64})$/', $v, $m)) return false;
  if ((int) $m[1] < time()) return false;
  try { return hash_equals(ac_cookie_sig($m[1]), $m[2]); } catch (Throwable $e) { return false; }
}

function ac_login_cookie(): void {
  $exp = (string) (time() + AC_COOKIE_DAYS * 86400);
  setcookie(AC_COOKIE, $exp . '.' . ac_cookie_sig($exp), [
    'expires' => (int) $exp, 'path' => '/api/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
  ]);
}

/** 10-digit numbers -> +1XXXXXXXXXX */
function ac_e164(string $p): string {
  $d = preg_replace('/\D+/', '', $p);
  if (strlen($d) === 10) return '+1' . $d;
  if (strlen($d) === 11 && $d[0] === '1') return '+' . $d;
  return $p;
}
