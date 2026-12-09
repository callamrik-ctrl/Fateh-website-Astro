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

/** Folder for saved recordings / transcripts (outside the website folder). */
function ac_media_dir(): string {
  $d = ac_dir() . '/media';
  if (!is_dir($d)) @mkdir($d, 0700, true);
  return $d;
}

/** Saved recording file for a call, or '' */
function ac_rec_file(string $id): string {
  foreach (glob(ac_media_dir() . '/' . $id . '.rec.*') ?: [] as $f) return $f;
  return '';
}

function ac_tr_file(string $id): string {
  $f = ac_media_dir() . '/' . $id . '.transcript';
  return is_file($f) ? $f : '';
}

/** Our own numbers: never show these as the caller (calls forwarded by TELUS can carry them). */
const AC_OWN_NUMBERS = ['+16479809211', '+13435120411'];   // TELUS main line + Twilio AI line

/** Only files from our own Dograh (through the ngrok link) are ever downloaded. */
const AC_DOGRAH_HOST = 'overblown-jogger-enforced.ngrok-free.dev';
const AC_MAX_MEDIA   = 40 * 1024 * 1024;

/** Download a Dograh file. Returns ['body' => ..., 'type' => ...] or null. */
function ac_fetch(string $url): ?array {
  $host = strtolower((string) parse_url($url, PHP_URL_HOST));
  if ($host !== AC_DOGRAH_HOST || strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') return null;
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
    CURLOPT_HTTPHEADER => ['ngrok-skip-browser-warning: 1'], CURLOPT_USERAGENT => 'fpe-ai-calls/1',
  ]);
  $body = curl_exec($ch);
  $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $type = strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
  $final = strtolower((string) parse_url((string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), PHP_URL_HOST));
  curl_close($ch);
  if ($body === false || $code !== 200 || $body === '' || strlen($body) > AC_MAX_MEDIA) return null;
  if ($final !== AC_DOGRAH_HOST) return null;
  if (str_contains($type, 'text/html')) return null;   // ngrok / error page, not the file
  return ['body' => $body, 'type' => $type];
}

/** Recording saved on this server for the call (downloads it the first time). */
function ac_get_recording(array $c): string {
  $id = (string) $c['id'];
  if ($f = ac_rec_file($id)) return $f;
  if (empty($c['recording'])) return '';
  $r = ac_fetch((string) $c['recording']);
  if (!$r) return '';
  $path = strtolower((string) parse_url((string) $c['recording'], PHP_URL_PATH));
  $ext = 'wav';
  if (str_contains($r['type'], 'mpeg') || str_ends_with($path, '.mp3')) $ext = 'mp3';
  elseif (str_contains($r['type'], 'ogg') || str_ends_with($path, '.ogg')) $ext = 'ogg';
  elseif (str_contains($r['type'], 'webm') || str_ends_with($path, '.webm')) $ext = 'webm';
  elseif (str_contains($r['type'], 'mp4') || str_ends_with($path, '.m4a')) $ext = 'm4a';
  $f = ac_media_dir() . '/' . $id . '.rec.' . $ext;
  return @file_put_contents($f, $r['body'], LOCK_EX) ? $f : '';
}

/** Transcript text saved on this server for the call (downloads it the first time). */
function ac_get_transcript(array $c): string {
  $id = (string) $c['id'];
  if ($f = ac_tr_file($id)) return (string) file_get_contents($f);
  if (empty($c['transcript'])) return '';
  $r = ac_fetch((string) $c['transcript']);
  if (!$r) return '';
  @file_put_contents(ac_media_dir() . '/' . $id . '.transcript', $r['body'], LOCK_EX);
  return $r['body'];
}

/** Real caller number (E.164) if known and not one of our own numbers. */
function ac_caller(array $c): string {
  $n = ac_e164((string) ($c['caller'] ?? ''));
  return (preg_match('/^\+\d{10,15}$/', $n) && !in_array($n, AC_OWN_NUMBERS, true)) ? $n : '';
}

/** 10-digit numbers -> +1XXXXXXXXXX */
function ac_e164(string $p): string {
  $d = preg_replace('/\D+/', '', $p);
  if (strlen($d) === 10) return '+1' . $d;
  if (strlen($d) === 11 && $d[0] === '1') return '+' . $d;
  return $p;
}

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

/**
 * Backup when the call ended before Dograh finished collecting details:
 * read name / phone / address / problem from the transcript.
 */
function ac_guess(array $lines): array {
  $g = ['name' => '', 'phone' => '', 'address' => '', 'problem' => ''];
  $ask = '';
  foreach ($lines as $l) {
    $t = trim((string) $l['text']);
    if ($l['who'] === 'ai') {
      $low = strtolower($t);
      if (preg_match('/\byour (full )?name\b/', $low)) $ask = 'name';
      elseif (preg_match('/address|city|postal/', $low)) $ask = 'address';
      elseif (preg_match('/phone|number|reach you/', $low)) $ask = 'phone';
      elseif ($g['problem'] === '' && preg_match('/help/', $low)) $ask = 'problem';
      else $ask = '';
      continue;
    }
    // caller line
    $d = preg_replace('/\D+/', '', $t);
    if (strlen($d) === 10 || (strlen($d) === 11 && $d[0] === '1')) $g['phone'] = ac_e164($d);  // last number said wins
    if ($ask === 'name' && $g['name'] === '') {
      $n = preg_replace('/^(it\'?s|it is|this is|my name is|name is|i am|i\'m)\s+/iu', '', $t);
      $n = trim(preg_replace('/[.,!?]+$/u', '', $n));
      if (mb_strlen($n) >= 2 && mb_strlen($n) <= 40 && !preg_match('/\d/', $n)) $g['name'] = $n;
    } elseif ($ask === 'address' && !preg_match('/^(actually|no|sorry)\b/i', $t) && strlen($d) < 10) {
      $a = trim(preg_replace('/^(it\'?s|it is|my address is|address is)\s+/i', '', $t));
      $a = trim(preg_replace('/\s*\b(right|okay|ok)\s*\?*\s*$/i', '', $a), " .,?");
      if ($a !== '') $g['address'] = $g['address'] === '' ? $a : $g['address'] . ', ' . $a;
    } elseif ($ask === 'problem' && $g['problem'] === '' && str_word_count(preg_replace('/[^\x20-\x7e]/', ' x ', $t)) >= 3) {
      $g['problem'] = mb_substr($t, 0, 160);
    }
  }
  return $g;
}

/** Fill empty fields of a call from its transcript (saved to the log). Returns the updated call. */
function ac_fill_from_transcript(array $c): array {
  if (trim((string) ($c['name'] ?? '')) !== '' && trim((string) ($c['phone'] ?? '')) !== '') return $c;
  $raw = ac_get_transcript($c);
  if ($raw === '') return $c;
  $g = ac_guess(ac_parse_transcript($raw));
  $upd = [];
  foreach ($g as $k => $v) if ($v !== '' && trim((string) ($c[$k] ?? '')) === '') $upd[$k] = $v;
  if (!$upd) return $c;
  $c = array_merge($c, $upd);
  $c['lead'] = strlen(preg_replace('/\D+/', '', (string) ($c['phone'] ?? ''))) >= 10 && mb_strlen(trim((string) ($c['name'] ?? ''))) >= 2;
  ac_save(['id' => $c['id']] + $upd + ['lead' => $c['lead'], 'guessed' => true]);
  return $c;
}

