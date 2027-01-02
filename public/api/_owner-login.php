<?php
// Login for the owner booking page (/owner-booking.html): a 6-digit code by SMS to the owner's phone, same kind as /van/, /hours/, /tijori/ and /seo/.
// The device is then remembered for OL_DEVICE_DAYS after its last use. No secrets in this file (the repo is public):
// login records live in booking-private/owner-book-auth.json, outside the website folders.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }

const OL_COOKIE = 'fpe_owner', OL_DEVICE_DAYS = 90, OL_CODE_MINUTES = 10;
const OL_TRIES = 5;                                                   // wrong codes, then that code is dead
const OL_SENDS_IP = 4, OL_SENDS_HOUR = 8, OL_SENDS_DAY = 20;          // SMS codes: one connection an hour, everybody an hour, everybody a day

function ol_dir(): ?string {
  foreach (bk_key_paths() as $p) if (@is_readable($p)) return dirname($p);
  if (bk_mock()) { $d = sys_get_temp_dir() . '/owner-mock'; @mkdir($d, 0700, true); return $d; }
  return null;
}
function ol_read(): array {
  $f = ol_dir() . '/owner-book-auth.json';
  return (@is_readable($f) ? (array) json_decode((string) file_get_contents($f), true) : []) + ['devices' => [], 'codes' => [], 'sent' => []];
}
function ol_write(array $a): bool {
  $f = ol_dir() . '/owner-book-auth.json';
  if (@file_put_contents("$f.new", json_encode($a), LOCK_EX) === false) return false;
  @chmod("$f.new", 0600);
  return @rename("$f.new", $f);
}
function ol_log(string $what): void {
  if ($d = ol_dir()) @file_put_contents("$d/owner-book-log.txt", date('Y-m-d H:i:s') . ' ' . bk_client_ip() . ' ' . $what . "\n", FILE_APPEND | LOCK_EX);
}
function ol_cookie(string $tok, bool $clear = false): void {
  setcookie(OL_COOKIE, $clear ? '' : $tok, [
    'expires' => $clear ? time() - 3600 : time() + OL_DEVICE_DAYS * 86400,
    'path' => '/api/owner-book.php', 'secure' => !bk_mock(), 'httponly' => true, 'samesite' => 'Strict',
  ]);
}

/** Is this phone or computer logged in? */
function ol_logged_in(): bool {
  static $known = null;
  if ($known !== null) return $known;
  $tok = (string) ($_COOKIE[OL_COOKIE] ?? '');
  if (strlen($tok) < 40 || !ol_dir()) return $known = false;
  return $known = bk_one_by_one('owner-login', function () use ($tok) {
    $a = ol_read(); $h = hash('sha256', $tok); $now = time(); $in = false;
    foreach ($a['devices'] as $i => $d) {
      if (!hash_equals((string) $d['hash'], $h) || $d['seen'] < $now - OL_DEVICE_DAYS * 86400) continue;
      $in = true;
      if ($d['seen'] < $now - 3600) { $a['devices'][$i]['seen'] = $now; if (ol_write($a)) ol_cookie($tok); }
    }
    return $in;
  });
}

/**
 * Sends a code. The answer holds a ticket: the code only works together with it, in the browser that asked,
 * so wrong tries from somewhere else never use up the owner's code.
 */
function ol_send(string $ticket): array {
  if (!ol_dir()) return ['ok' => false, 'error' => "The login can't be saved on the server right now."];
  return bk_one_by_one('owner-login', function () use ($ticket) {
    $a = ol_read(); $now = time(); $ip = hash('sha256', bk_ip_key());
    $a['sent'] = array_values(array_filter($a['sent'], fn($s) => $s['t'] > $now - 86400));
    $hour = array_filter($a['sent'], fn($s) => $s['t'] > $now - 3600);
    if (count(array_filter($hour, fn($s) => $s['ip'] === $ip)) >= OL_SENDS_IP || count($hour) >= OL_SENDS_HOUR) return ['ok' => false, 'error' => 'Too many codes this hour. Try again later.'];
    if (count($a['sent']) >= OL_SENDS_DAY) return ['ok' => false, 'error' => 'Too many codes today. Try again tomorrow.'];
    $a['codes'] = array_values(array_filter($a['codes'], fn($c) => $c['exp'] > $now && $c['tries'] < OL_TRIES));
    // "Send a new code" keeps the ticket, so a first SMS that comes late still works
    $th = preg_match('/^[0-9a-f]{48}$/', $ticket) ? hash('sha256', $ticket) : '';
    if (!array_filter($a['codes'], fn($c) => $c['ticket'] === $th)) { $ticket = bin2hex(random_bytes(24)); $th = hash('sha256', $ticket); }
    $code = (string) random_int(100000, 999999);
    $a['codes'][] = ['ticket' => $th, 'hash' => password_hash($code, PASSWORD_DEFAULT), 'exp' => $now + OL_CODE_MINUTES * 60, 'tries' => 0];
    $a['sent'][] = ['t' => $now, 'ip' => $ip];
    if (!ol_write($a)) return ['ok' => false, 'error' => "The login can't be saved on the server right now."];
    if (bk_mock()) { @file_put_contents(ol_dir() . '/code.txt', $code); return ['ok' => true, 'ticket' => $ticket]; }
    try { bk_sms(BK_OWNER_SMS, "Owner booking login code: $code (valid " . OL_CODE_MINUTES . " min). If you didn't ask for it, ignore this and don't share it."); }
    catch (Throwable $e) { ol_log('SMS failed: ' . $e->getMessage()); return ['ok' => false, 'error' => "Couldn't send the text message. Try again in a minute."]; }
    ol_log('code sent');
    return ['ok' => true, 'ticket' => $ticket];
  });
}

/** Checks the code. Right: this device is remembered. Returns an error message or ''. */
function ol_verify(string $ticket, string $code): string {
  if (!ol_dir()) return "The login can't be saved on the server right now.";
  return bk_one_by_one('owner-login', function () use ($ticket, $code) {
    $a = ol_read(); $now = time(); $th = hash('sha256', $ticket); $live = 0; $good = false; $left = 0;
    foreach ($a['codes'] as $i => $c) {
      if ($c['ticket'] !== $th || $c['exp'] <= $now || $c['tries'] >= OL_TRIES) continue;
      $live++;
      if (preg_match('/^\d{6}$/', $code) && password_verify($code, (string) $c['hash'])) $good = true;
      else $left = max($left, OL_TRIES - ++$a['codes'][$i]['tries']);
    }
    if (!$live) return 'This code has expired. Ask for a new one.';
    if (!$good) {
      if (!ol_write($a)) return "The login can't be saved on the server right now.";   // a try that can't be counted is not checked again
      ol_log('wrong code');
      return $left ? 'Wrong code.' : 'Too many wrong codes. Ask for a new one.';
    }
    $tok = bin2hex(random_bytes(32));
    $a['codes'] = array_values(array_filter($a['codes'], fn($c) => $c['ticket'] !== $th));
    $a['devices'] = array_values(array_filter($a['devices'], fn($d) => $d['seen'] >= $now - OL_DEVICE_DAYS * 86400));
    $a['devices'][] = ['hash' => hash('sha256', $tok), 'made' => $now, 'seen' => $now, 'device' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120)];
    usort($a['devices'], fn($x, $y) => $x['seen'] <=> $y['seen']);
    $a['devices'] = array_slice($a['devices'], -10);                   // at most 10 phones and computers
    if (!ol_write($a)) return "The login can't be saved on the server right now.";
    ol_cookie($tok); ol_log('logged in');
    return '';
  });
}

function ol_logout(): void {
  if (!ol_dir()) return;
  bk_one_by_one('owner-login', function () {
    $a = ol_read(); $h = hash('sha256', (string) ($_COOKIE[OL_COOKIE] ?? ''));
    $a['devices'] = array_values(array_filter($a['devices'], fn($d) => !hash_equals((string) $d['hash'], $h)));
    ol_write($a);
  });
  ol_cookie('', true);
}
