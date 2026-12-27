<?php
// Every night: new bank statement PDFs in the owner's Drive folders -> new rows in the account tabs of the sheet.
// The account is recognised by its last 4 digits (Statements tab, column B). A statement goes in whole or not at all.
// Learned names and the list of read files live in the server's private folder, never in the (public) repo.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }
require_once __DIR__ . '/_tijori.php';
require_once __DIR__ . '/_readers.php';
require_once __DIR__ . '/_fill.php';
const NS_FILE = 'tijori-statements.json', NS_HOUR = 2, NS_READ = 25, NS_STOP = 42;   // seconds: the server cuts a call after a minute, so one call reads for a while and the next goes on

const NS_VERSION = 2;   // raise it when names are learned in another way: all files are read again (nothing is added twice)
function ns_state(): array {
  $f = tj_dir() . '/' . NS_FILE; $s = @is_readable($f) ? (array) json_decode((string) file_get_contents($f), true) : [];
  if (($s['v'] ?? 1) < NS_VERSION) $s = ['v' => NS_VERSION, 'start' => $s['start'] ?? '', 'mail' => $s['mail'] ?? []];
  return $s + ['start' => '', 'files' => [], 'known' => [], 'last' => 0, 'mail' => [], 'more' => false, 'seen' => [], 'page' => []];
}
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

/** One short run. Returns how many files are left for the next one. $press = number of the press of the button on the page. */
function ns_run(string $press = ''): int {
  return tj_locked('statements', function () use ($press) {
    $t0 = microtime(true); $s = ns_state(); if ($s['start'] === '') $s['start'] = gmdate('Y-m-d\TH:i:s\Z');
    $click = $press !== '' && $press !== ($s['press'] ?? ''); if ($click) { $s['press'] = $press; $s['page'] = []; }   // first call of a new press
    $acc = ns_sheet(); $done = []; $list = []; $later = []; $left = 0; $rest = 0; $todo = [];
    foreach ($s['files'] as $f) if (!empty($f['md5'])) $done[$f['md5']] = true;
    foreach (ns_list() as $f) {
      $k = $s['files'][$f['id']] ?? null; $md5 = $f['md5Checksum'] ?? '';
      if ($k && ($k['md5'] ?? '') === $md5) {
        if ($k['r'] === 'later') { $later[] = [$k['order'], $f]; continue; }
        $again = $click && strtotime($f['createdTime']) >= strtotime($s['start']);                  // the button tries a failed new file once more
        if ($k['r'] !== 'wait' || (!$again && ($k['tries'] >= 3 || ($k['at'] ?? 0) > time() - 43200))) continue;   // the night tries it on three nights
      } elseif (!$k && $md5 !== '' && isset($done[$md5])) { $s['files'][$f['id']] = ['md5' => $md5, 'r' => 'copy', 'tries' => 0]; continue; }   // the same file twice
      if ($md5 !== '') $done[$md5] = true;
      $list[] = $f;
    }
    // First everything not seen yet (old files teach the names), then the files with new entries: cards before the bank accounts that pay them, oldest first.
    usort($later, fn($a, $b) => $a[0] <=> $b[0]);
    foreach (array_merge($list, array_column($later, 1)) as $n => $f) {
      if (microtime(true) - $t0 > NS_READ) { if ($n < count($list)) $left++; else $rest++; continue; }
      try { $st = read_statement(ns_drive('/files/' . rawurlencode($f['id']) . '?alt=media', true)); $todo[] = [$f, $st, '', (empty($st['owed']) ? '1 ' : '0 ') . $st['to']]; }
      catch (Throwable $e) {
        if (str_contains($e->getMessage(), 'Google Drive')) throw $e;                             // Google's trouble, not the file's
        $todo[] = [$f, null, $e->getMessage(), '2'];
      }
    }
    usort($todo, fn($a, $b) => $a[3] <=> $b[3]);
    $names = array_values(array_unique(array_column(array_filter($acc, fn($a) => !$a['off']), 'tab')));
    $rows = []; if ($todo) foreach (tj_values(array_fill_keys($names, 'A1:L')) as $t => $v) $rows[$t] = st_tab($v);   // read once, kept up to date below
    if ($rows) st_relearn($s['known'], $s['seen'], $rows);              // his corrections since the last time
    foreach ($todo as $n => [$f, $st, $err, $order]) {
      if (microtime(true) - $t0 > NS_STOP) { $rest += count($todo) - $n; break; }
      $new = strtotime($f['createdTime']) >= strtotime($s['start']);
      $r = 'ok'; $say = ''; $name = $f['name']; $line = null;
      try {
        if (!$st) throw new RuntimeException($err);
        $a = $acc[substr($st['account'], -4)] ?? null;
        if (!$a) throw new RuntimeException('This account is not in the Statements tab.');
        if (!$a['off']) {
          $tab = $rows[$a['tab']]; $cards = [];
          foreach ($acc as $c) if ($c['card'] && !$c['off'] && empty($st['owed'])) $cards[$c['tab']] = [$rows[$c['tab']], $c['business']];
          $p = st_plan($st, $a['tab'], $a['business'], $tab, $s['known'], $cards);
          if (!$new && $st['to'] <= $tab[0]['date']) $p['new'] = [];      // an old file of a time the tab already covers is only learned from
          if ($p['new'] && $left) { $s['files'][$f['id']] = ['md5' => $f['md5Checksum'] ?? '', 'r' => 'later', 'tries' => 0, 'order' => $order]; $rest++; ns_save($s); continue; }
          if ($p['new']) [$p, $tab, $now] = tj_locked('save', function () use ($st, $a, $s, $cards) {   // nothing you save on the page can come in between
            $tab = ns_rows($a['tab']);                                  // fresh, right before writing
            $p = st_plan($st, $a['tab'], $a['business'], $tab, $s['known'], $cards);
            if (!$p['new']) return [$p, $tab, $tab];
            tj_api('POST', ':batchUpdate', ['requests' => st_requests($a['id'], $tab, $p['new'])]);
            // Read back: every entry of the statement must now be there, and nothing that was there may be gone.
            $now = ns_rows($a['tab']);
            return [$p, $tab, $now];
          });
          if ($p['new']) {
            if (count($now) !== count($tab) + count($p['new']) || count(st_pair($st, $now, 4)) !== count($st['rows'])) throw new RuntimeException('Written, but the check afterwards failed. Please look at the tab.');
            $tab = $rows[$a['tab']] = $now;
            foreach ($p['new'] as $x) $s['seen'][] = [$a['tab'], $x['key'], $x['date'], $x['cents'], $x['name'], $x['cat']];
            $s['seen'] = array_slice($s['seen'], -800);
            $q = count(array_filter($p['new'], fn($n) => $n['note'] !== ''));
            $line = ['acc' => $a['tab'], 'n' => count($p['new']), 'from' => min(array_column($p['new'], 'date')), 'to' => max(array_column($p['new'], 'date')), 'names' => $q, 'gap' => $p['gap']];
            $say = $a['tab'] . ': ' . count($p['new']) . ' new entries, ' . date('M j', strtotime($st['from'])) . ' to ' . date('M j, Y', strtotime($st['to'])) . '. Balance matches.' . ($q ? " $q new names to check." : '') . ($p['gap'] ? ' ' . $p['gap'] : '');
          } elseif ($new) { $say = $a['tab'] . ': ' . $name . ' was already in the sheet, nothing added.'; $line = ['acc' => $a['tab'], 'n' => 0]; }
          st_learn($s['known'], $a['tab'], $st, $tab);
        }
      } catch (Throwable $e) {
        $r = 'wait'; if ($new) { $say = 'NOT added: ' . $name . '. ' . $e->getMessage(); $line = ['file' => $name, 'error' => $e->getMessage()]; }
      }
      $t = ($s['files'][$f['id']]['tries'] ?? 0) + 1;
      if ($r === 'wait' && $t > 1) $say = '';                          // said once
      $s['files'][$f['id']] = ['md5' => $f['md5Checksum'] ?? '', 'r' => $r, 'tries' => $t, 'at' => time()];
      if ($line) $s['page'] = array_slice(array_merge($s['page'], [$line]), -40);
      if ($say !== '') { $s['mail'][] = $say; tj_log("statements: $say"); }
      ns_save($s);                                                     // after each file, so a stop in the middle loses nothing
    }
    $s['more'] = $left + $rest > 0; if (!$s['more']) $s['last'] = time();
    ns_save($s);
    return $left + $rest;
  });
}
/** The button on the page: one short run. The page asks again while something is left, and shows the lines at the end. */
function ns_click(string $press): array {
  @set_time_limit(0); ignore_user_abort(true);
  if ($left = ns_run($press)) return ['left' => $left, 'lines' => []];
  $lines = ns_state()['page'];
  try { ns_mail(); } catch (Throwable $e) { tj_log('ERROR statements: ' . $e->getMessage()); }   // the night sends it then
  return ['left' => 0, 'lines' => $lines];
}
/** Night job: safe to call by anyone at any time; the answer holds no names or figures. */
function ns_night(): string {
  $s = ns_state(); $now = new DateTimeImmutable('now', bk_tz());
  if (!$s['more'] && (time() - $s['last'] < 3000 || (int) $now->format('G') < NS_HOUR)) return 'nothing due';
  @set_time_limit(0);
  if (ns_run()) return 'more to read';
  return ns_mail();
}
function ns_mail(): string {
  return tj_locked('statements', function () {   // the lines wait in the private folder until the email is really sent
    $s = ns_state();
    if (!$s['files']) return 'no files shared';
    if (!$s['mail']) return 'nothing new';
    if (!bk_mail(BK_NOTIFY_TO, 'Bank statements: ' . count($s['mail']) . ' read', implode("\n", $s['mail']) . "\n\nhttps://fatehplumelec.com/tijori/\n")) throw new RuntimeException('The email could not be sent');
    $s['mail'] = []; ns_save($s);
    return 'mailed';
  });
}
