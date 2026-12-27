<?php
// Every night: new bank statement PDFs in the owner's Drive folders -> new rows in the account tabs of the sheet.
// The account is recognised by its last 4 digits (Statements tab, column B). A statement goes in whole or not at all.
// Learned names and the list of read files live in the server's private folder, never in the (public) repo.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }
require_once __DIR__ . '/_tijori.php';
require_once __DIR__ . '/_readers.php';
require_once __DIR__ . '/_fill.php';
const NS_FILE = 'tijori-statements.json', NS_HOUR = 2, NS_MAX = 60;   // at most so many files in one run

function ns_state(): array { $f = tj_dir() . '/' . NS_FILE; return (@is_readable($f) ? (array) json_decode((string) file_get_contents($f), true) : []) + ['start' => '', 'files' => [], 'known' => [], 'last' => 0, 'mail' => []]; }
function ns_save(array $s): void {
  $f = tj_dir() . '/' . NS_FILE;
  if (@file_put_contents("$f.new", json_encode($s, JSON_UNESCAPED_UNICODE), LOCK_EX) === false || !@rename("$f.new", $f)) throw new RuntimeException('The private folder can not be written.');
  @chmod($f, 0600);
}
/** A Google key that can only read Drive files; the key for the calendar and the sheet stays as it is. */
function ns_token(): string {
  static $t = null; if ($t) return $t;
  $k = bk_load_key(); if (!$k) throw new RuntimeException('Service account key file not found');
  $now = time(); $aud = $k['token_uri'] ?? 'https://oauth2.googleapis.com/token';
  $jwt = bk_b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . bk_b64url(json_encode(['iss' => $k['client_email'], 'scope' => 'https://www.googleapis.com/auth/drive.readonly', 'aud' => $aud, 'iat' => $now, 'exp' => $now + 3600]));
  if (!openssl_sign($jwt, $sig, $k['private_key'], 'sha256WithRSAEncryption')) throw new RuntimeException('Could not sign token');
  $r = bk_http('POST', $aud, http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt . '.' . bk_b64url($sig)]), ['Content-Type: application/x-www-form-urlencoded']);
  if (empty($r['access_token'])) throw new RuntimeException('Google did not return a token');
  return $t = $r['access_token'];
}
function ns_drive(string $path, bool $raw = false) {
  $url = (bk_mock() ? getenv('TIJORI_MOCK_DRIVE') : 'https://www.googleapis.com/drive/v3') . $path;
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => bk_mock() ? [] : ['Authorization: Bearer ' . ns_token()]]);
  $b = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  if ($b === false || $code !== 200) throw new RuntimeException($code === 403 && preg_match('/accessNotConfigured|SERVICE_DISABLED/', (string) $b) ? 'Google Drive API is off' : "Google Drive did not answer ($code)");
  return $raw ? $b : json_decode($b, true);
}
/** Every PDF shared with the robot account that belongs to the owner of the sheet (a file from anyone else is never read). */
function ns_list(): array {
  $me = ns_drive('/files/' . TJ_SHEET_ID . '?fields=owners(emailAddress)')['owners'][0]['emailAddress'] ?? '';
  if ($me === '') throw new RuntimeException('The owner of the sheet is not known');
  $out = []; $page = '';
  do {
    $r = ns_drive('/files?' . http_build_query(['q' => "mimeType='application/pdf' and trashed=false and '" . addslashes($me) . "' in owners", 'fields' => 'nextPageToken,files(id,name,createdTime,md5Checksum,size)', 'pageSize' => 200, 'orderBy' => 'createdTime'] + ($page ? ['pageToken' => $page] : [])));
    foreach ($r['files'] ?? [] as $f) if ((int) ($f['size'] ?? 0) < 8e6) $out[] = $f;
    $page = $r['nextPageToken'] ?? '';
  } while ($page);
  return $out;
}
/** [last 4 digits => [tab, business, inactive]] and all tab rows needed. */
function ns_sheet(): array {
  $meta = tj_meta(); $acc = []; $off = false;
  foreach (array_slice(tj_values([TJ_STATEMENTS => 'A1:C'])[TJ_STATEMENTS], 1) as $r) {
    $a = trim(tj_str($r[0] ?? '')); if (preg_match('/^Inactive accounts/i', $a)) $off = true;
    $d = substr(preg_replace('/\D/', '', tj_str($r[1] ?? '')), -4);
    if (isset($meta[$a]) && strlen($d) === 4) $acc[$d] = ['tab' => $a, 'id' => $meta[$a]['id'], 'business' => (bool) preg_match('/business/i', tj_str($r[2] ?? '')), 'card' => (bool) preg_match('/credit card/i', tj_str($r[2] ?? '')), 'off' => $off];
  }
  return $acc;
}
function ns_rows(string $tab): array { return st_tab(tj_values([$tab => 'A1:L'])[$tab]); }

/** One run. $write = false only says what it would do. Returns [lines for the mail, files left for the next run]. */
function ns_run(bool $write = true): array {
  return tj_locked('statements', function () use ($write) {
    $s = ns_state(); $first = $s['start'] === ''; if ($first) $s['start'] = gmdate('Y-m-d\TH:i:s\Z');
    $acc = ns_sheet(); $todo = []; $left = 0; $done = [];
    foreach ($s['files'] as $f) if (!empty($f['md5'])) $done[$f['md5']] = true;
    foreach (ns_list() as $f) {
      $k = $s['files'][$f['id']] ?? null;
      if ($k && ($k['md5'] ?? '') === ($f['md5Checksum'] ?? '') && ($k['r'] !== 'wait' || $k['tries'] >= 3)) continue;
      if (isset($done[$f['md5Checksum'] ?? '-']) && !$k) { $s['files'][$f['id']] = ['md5' => $f['md5Checksum'], 'r' => 'copy', 'tries' => 0]; continue; }   // the same file twice
      if (count($todo) >= NS_MAX) { $left++; continue; }
      $new = strtotime($f['createdTime']) >= strtotime($s['start']);
      try { $todo[] = [$f, $new, read_statement(ns_drive('/files/' . rawurlencode($f['id']) . '?alt=media', true)), '']; }
      catch (Throwable $e) { $todo[] = [$f, $new, null, $e->getMessage()]; }
    }
    // Oldest first, and cards before the bank accounts that pay them.
    usort($todo, fn($a, $b) => [empty($a[2]['owed']), $a[2]['to'] ?? ''] <=> [empty($b[2]['owed']), $b[2]['to'] ?? '']);
    $msg = [];
    foreach ($todo as [$f, $new, $st, $err]) {
      $r = 'ok'; $say = ''; $name = $f['name'];
      try {
        if (!$st) throw new RuntimeException($err);
        $a = $acc[substr($st['account'], -4)] ?? null;
        if (!$a) throw new RuntimeException('This account is not in the Statements tab.');
        if (!$a['off']) {
          $tab = ns_rows($a['tab']); $cards = [];
          foreach ($acc as $c) if ($c['card'] && !$c['off'] && empty($st['owed'])) $cards[$c['tab']] = [ns_rows($c['tab']), $c['business']];
          $p = st_plan($st, $a['tab'], $a['business'], $tab, $s['known'], $cards);
          if (!$new && $st['to'] <= $tab[0]['date']) $p['new'] = [];      // an old file of a time the tab already covers is only learned from
          if ($p['new'] && $left) continue;              // first learn from all the old files, then add
          if ($p['new'] && $write) {
            tj_api('POST', ':batchUpdate', ['requests' => st_requests($a['id'], $tab, $p['new'])]);
            // Read back: every entry of the statement must now be there, and nothing that was there may be gone.
            $now = ns_rows($a['tab']);
            if (count($now) !== count($tab) + count($p['new']) || count(st_pair($st, $now, 4)) !== count($st['rows'])) throw new RuntimeException('Written, but the check afterwards failed. Please look at the tab.');
            $tab = $now;
          }
          if ($p['new']) {
            $q = count(array_filter($p['new'], fn($n) => $n['note'] !== ''));
            $say = $a['tab'] . ': ' . count($p['new']) . ' new entries, ' . date('M j', strtotime($st['from'])) . ' to ' . date('M j, Y', strtotime($st['to'])) . '. Balance matches.' . ($q ? " $q new names to check." : '') . ($p['gap'] ? ' ' . $p['gap'] : '');
          } elseif ($new) $say = $a['tab'] . ': ' . $name . ' was already in the sheet, nothing added.';
          st_learn($s['known'], $a['tab'], $st, $tab);
        }
      } catch (Throwable $e) {
        $r = 'wait'; if ($new) $say = 'NOT added: ' . $name . '. ' . $e->getMessage();
      }
      $t = ($s['files'][$f['id']]['tries'] ?? 0) + 1;
      if ($r === 'wait' && $t > 1) $say = '';                        // said once
      $s['files'][$f['id']] = ['md5' => $f['md5Checksum'] ?? '', 'r' => $r, 'tries' => $t];
      if ($say !== '') { $msg[] = $say; $s['mail'][] = $say; tj_log("statements: $say"); }
      if ($write) ns_save($s);                                       // after each file, so a stop in the middle loses nothing
    }
    $s['last'] = time(); if ($write) ns_save($s);
    return [$msg, $left];
  });
}
/** Night job: safe to call by anyone at any time; the answer holds no names or figures. */
function ns_night(): string {
  $s = ns_state(); $now = new DateTimeImmutable('now', bk_tz());
  if (time() - $s['last'] < 3000 || (int) $now->format('G') < NS_HOUR) return 'nothing due';
  @set_time_limit(0);
  for ($i = 0, $left = 1; $i < 8 && $left; $i++) [, $left] = ns_run();
  return tj_locked('statements', function () use ($left) {   // the lines wait in the private folder until the email is really sent
    $s = ns_state();
    if (!$s['files']) return 'no files shared';
    if (!$s['mail']) return $left ? 'more to read' : 'nothing new';
    if (!bk_mail(BK_NOTIFY_TO, 'Bank statements: ' . count($s['mail']) . ' read', implode("\n", $s['mail']) . "\n\nhttps://fatehplumelec.com/tijori/\n")) throw new RuntimeException('The email could not be sent');
    $s['mail'] = []; ns_save($s);
    return 'mailed';
  });
}
