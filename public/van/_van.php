<?php
// Shared code for the van stock app (/van/). No secrets in this file.
// Data lives in the Google Sheet "Van Stock - Sprinter" (the booking service account must be an Editor on it).
// Login: 6-digit code by SMS to the owner's phone; the phone is then remembered for VAN_DEVICE_DAYS.
// Login records and photos live in booking-private/ (outside the website folders), next to the service account key.

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }

require_once dirname(__DIR__) . '/api/_booking.php';

const VAN_SHEET_ID     = '1WJDnxyz_Pzzf6_hAvyXb02k3IWaxeTvpyLhrAeoFHBA';
const VAN_TAB          = 'Van Stock';
const VAN_SETUPS_TAB   = 'Job Checklists';
const VAN_SETUP_ITEMS  = 'Setup Items';
const VAN_CHECK_TAB    = 'Van Check';      // his minimum list: Section | Item ID, in his order
const VAN_GROUPS_TAB   = 'Group Order';    // his order of categories / sub-groups, and which side (plumb/elec) a new category is on
const VAN_JOBS_TAB     = 'Jobs Used';      // one row per item used on a job ("Job done")
const VAN_JOBS_HEAD    = ['Date', 'Job', 'Item', 'Item ID', 'Qty used', 'Van stock after', 'Saved at', 'Job ID', 'Status', 'Taken off van'];
const VAN_SMS_TO       = BK_OWNER_SMS;      // login codes go to this phone only
const VAN_COOKIE       = 'fpe_van';
const VAN_DEVICE_DAYS  = 90;                // phone stays logged in this long after its last use
const VAN_CODE_MINUTES = 10;
const VAN_CODES_PER_HOUR = 5;
const VAN_MAX_FAILS    = 5;                 // wrong codes in 15 minutes = locked for 15 minutes
const VAN_FAIL_WINDOW  = 15 * 60;

// Columns in "Van Stock" (A..N)
const VC_CAT = 0, VC_SIZE = 1, VC_FIT = 2, VC_PHOTO = 3, VC_MIN = 4, VC_CUR = 5, VC_BUY = 6,
      VC_MUST = 7, VC_NOTES = 8, VC_ON = 11, VC_PRICE = 12, VC_ID = 13, VC_STO = 14, VC_SUB = 15, VC_SORT = 16;   // O = Storage, P = Sub-group, Q = Sort

// ---------------- Private folder ----------------
function van_dir(): ?string {
  foreach (bk_key_paths() as $p) if (@is_readable($p)) return dirname($p);
  if (bk_mock()) { $d = sys_get_temp_dir() . '/van-mock'; @mkdir($d, 0700, true); return $d; }
  return null;
}
function van_read(string $name): array {
  $d = van_dir();
  if (!$d || !@is_readable("$d/$name")) return [];
  return (array) json_decode((string) file_get_contents("$d/$name"), true);
}
function van_write(string $name, array $data): bool {
  $d = van_dir();
  if (!$d) return false;
  $ok = @file_put_contents("$d/$name", json_encode($data, JSON_PRETTY_PRINT), LOCK_EX) !== false;
  @chmod("$d/$name", 0600);
  return $ok;
}
function van_log(string $what): void {
  $d = van_dir();
  if ($d) @file_put_contents("$d/van-stock-log.txt", date('Y-m-d H:i:s') . ' ' . bk_client_ip() . ' ' . $what . "\n", FILE_APPEND | LOCK_EX);
}
function van_photo_dir(): ?string {
  $d = van_dir();
  if (!$d) return null;
  $p = "$d/van-photos";
  if (!is_dir($p)) @mkdir($p, 0700, true);
  return is_dir($p) ? $p : null;
}

// ---------------- Login ----------------
function van_auth(): array { return van_read('van-stock-auth.json') + ['devices' => [], 'code' => null, 'sent' => [], 'fails' => []]; }

function van_logged_in(): bool {
  $tok = (string) ($_COOKIE[VAN_COOKIE] ?? '');
  if (strlen($tok) < 40) return false;
  $a = van_auth();
  $h = hash('sha256', $tok);
  $now = time();
  $found = false;
  foreach ($a['devices'] as $i => $d) {
    if (($d['seen'] ?? 0) < $now - VAN_DEVICE_DAYS * 86400) { unset($a['devices'][$i]); continue; }
    if (hash_equals((string) $d['hash'], $h)) {
      $found = true;
      if (($d['seen'] ?? 0) < $now - 3600) { $a['devices'][$i]['seen'] = $now; van_set_cookie($tok); }
    }
  }
  $a['devices'] = array_values($a['devices']);
  if ($a !== van_auth()) van_write('van-stock-auth.json', $a);
  return $found;
}
function van_set_cookie(string $tok, bool $clear = false): void {
  setcookie(VAN_COOKIE, $clear ? '' : $tok, [
    'expires' => $clear ? time() - 3600 : time() + VAN_DEVICE_DAYS * 86400,
    'path' => '/van/', 'secure' => !bk_mock(), 'httponly' => true, 'samesite' => 'Strict',
  ]);
}
function van_locked(array $a): bool {
  $now = time();
  return count(array_filter($a['fails'], fn($t) => $t > $now - VAN_FAIL_WINDOW)) >= VAN_MAX_FAILS;
}
/** Sends a new code by SMS. Returns an error message or ''. */
function van_send_code(): string {
  $a = van_auth();
  $now = time();
  if (van_locked($a)) return 'Too many wrong codes. Try again in 15 minutes.';
  $a['sent'] = array_values(array_filter($a['sent'], fn($t) => $t > $now - 3600));
  if (count($a['sent']) >= VAN_CODES_PER_HOUR) return 'Too many codes this hour. Try again later.';
  $code = (string) random_int(100000, 999999);
  $a['code'] = ['hash' => password_hash($code, PASSWORD_DEFAULT), 'exp' => $now + VAN_CODE_MINUTES * 60];
  $a['sent'][] = $now;
  if (!van_write('van-stock-auth.json', $a)) return "The login can't be saved on the server right now.";
  try {
    bk_sms(VAN_SMS_TO, "Van stock login code: $code (valid " . VAN_CODE_MINUTES . " min). If you didn't ask for it, ignore this.");
  } catch (Throwable $e) {
    van_log('SMS failed: ' . $e->getMessage());
    return "Couldn't send the SMS. Try again in a minute.";
  }
  if (bk_mock()) @file_put_contents(sys_get_temp_dir() . '/van_mock_code.txt', $code);
  van_log('code sent');
  return '';
}
/** Checks the code; on success remembers this phone. Returns an error message or ''. */
function van_verify(string $code): string {
  $a = van_auth();
  $now = time();
  if (van_locked($a)) return 'Too many wrong codes. Try again in 15 minutes.';
  $c = $a['code'];
  if (!$c || ($c['exp'] ?? 0) < $now) return 'The code has expired. Ask for a new one.';
  if (!preg_match('/^\d{6}$/', $code) || !password_verify($code, (string) $c['hash'])) {
    $a['fails'] = array_values(array_filter($a['fails'], fn($t) => $t > $now - VAN_FAIL_WINDOW));
    $a['fails'][] = $now;
    if (van_locked($a)) $a['code'] = null;   // a new code is needed after a lockout
    van_write('van-stock-auth.json', $a);
    van_log('wrong code');
    return 'Wrong code.';
  }
  $tok = bin2hex(random_bytes(32));
  $a['devices'][] = ['hash' => hash('sha256', $tok), 'made' => $now, 'seen' => $now,
                     'device' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120)];
  $a['devices'] = array_slice($a['devices'], -10);   // at most 10 phones/computers remembered
  $a['code'] = null;
  $a['fails'] = [];
  van_write('van-stock-auth.json', $a);
  van_set_cookie($tok);
  van_log('logged in');
  return '';
}
function van_logout(): void {
  $tok = (string) ($_COOKIE[VAN_COOKIE] ?? '');
  $a = van_auth();
  $h = hash('sha256', $tok);
  $a['devices'] = array_values(array_filter($a['devices'], fn($d) => !hash_equals((string) $d['hash'], $h)));
  van_write('van-stock-auth.json', $a);
  van_set_cookie('', true);
}

// ---------------- Google Sheet ----------------
function van_url(string $path, array $q = []): string {
  return 'https://sheets.googleapis.com/v4/spreadsheets/' . VAN_SHEET_ID . $path . ($q ? '?' . http_build_query($q) : '');
}
function van_q(string $tab): string { return "'" . str_replace("'", "''", $tab) . "'"; }

/** Mock store for local testing (BOOKING_MOCK=1): a JSON file shaped like the sheet. */
function van_mock_get(): array {
  $f = sys_get_temp_dir() . '/van-mock/sheet.json';
  $d = json_decode((string) @file_get_contents($f), true);
  if (!$d) {
    $d = ['items' => [], 'setups' => [['Basement plumbing', 'Bring the 3" stuff']], 'setupItems' => []];
    $rows = [['ABS', '2"', '90°'], ['ABS', '2"', '45°'], ['PVC', '4"', 'Wye'], ['Supplies', '', 'ABS cement (1 L)'], ['PEX', '1/2"', 'Coupling']];
    foreach ($rows as $i => $r) $d['items'][] = [$r[0], $r[1], $r[2], 'Coming soon', '', '', '', '', '', '', '', $i < 3, '', sprintf('V%03d', $i + 1)];
  }
  return $d;
}
function van_mock_put(array $d): void { @mkdir(sys_get_temp_dir() . '/van-mock', 0700, true); file_put_contents(sys_get_temp_dir() . '/van-mock/sheet.json', json_encode($d)); }

/** Raw rows: [items, setups, setupItems] */
function van_sheet_rows(): array {
  if (bk_mock()) { $d = van_mock_get(); return [$d['items'], $d['setups'], $d['setupItems'], $d['check'] ?? [], $d['groups'] ?? []]; }
  $ranges = [van_q(VAN_TAB) . '!A2:Q', van_q(VAN_SETUPS_TAB) . '!A2:B', van_q(VAN_SETUP_ITEMS) . '!A2:C', van_q(VAN_CHECK_TAB) . '!A2:B', van_q(VAN_GROUPS_TAB) . '!A2:D'];
  $r = bk_api('GET', van_url('/values:batchGet') . '?' . implode('&', array_map(fn($x) => 'ranges=' . rawurlencode($x), $ranges))
    . '&valueRenderOption=UNFORMATTED_VALUE');
  $v = $r['valueRanges'] ?? [];
  return [$v[0]['values'] ?? [], $v[1]['values'] ?? [], $v[2]['values'] ?? [], $v[3]['values'] ?? [], $v[4]['values'] ?? []];
}

/** Writes several ranges at once: [['range' => "'Van Stock'!F5", 'values' => [[3]]], ...] */
function van_write_ranges(array $data): void {
  if (!$data) return;
  // Text like 1/2, 3-4 or 1 1/2 would be turned into a date or a number by the sheet: keep it as typed (Dec 28: "1/2" became 46024)
  foreach ($data as &$d) foreach ($d['values'] as &$row) foreach ($row as &$v) $v = van_keep_text($v);
  unset($d, $row, $v);
  bk_api('POST', van_url('/values:batchUpdate'), ['valueInputOption' => 'USER_ENTERED', 'data' => $data]);
}

function van_num($v): ?float {
  if ($v === '' || $v === null) return null;
  return is_numeric($v) ? (float) $v : null;
}

function van_keep_text($v) {
  if (!is_string($v)) return $v;
  $t = trim($v);
  if ($t === '' || $t[0] === "'") return $v;
  if (preg_match('/^\d{4}-\d{2}-\d{2}( \d{1,2}:\d{2}(:\d{2})?)?$/', $t)) return $v;   // our own dates stay dates
  if (preg_match('/^[\d\s.,\/\-:]+$/', $t) && preg_match('/[\/\-:]|\d\s+\d/', $t)) return "'" . $v;
  return $v;
}
/** Size the way the page writes it: 1/2 -> 1/2", 1 1/2 or 1-1/2 -> 1-1/2", 2 -> 2". Anything else stays as typed. */
function van_size(string $s): string {
  $t = trim(preg_replace('/\s+/', ' ', $s));
  if (preg_match('/^(\d+)(?:[ -](\d+\/\d+))?\s*(?:"|in|inch|inches)?$/i', $t, $m)) return $m[1] . (isset($m[2]) && $m[2] !== '' ? '-' . $m[2] : '') . '"';
  if (preg_match('/^(\d+\/\d+)\s*(?:"|in|inch|inches)?$/i', $t, $m)) return $m[1] . '"';
  return $t;
}

/** Photo key: one photo per fitting type (category + fitting), shared by every size. */
/** iPhone "smart" quotes and inch marks (″ ” “ ’ ‘ ′) become the plain keyboard ones, so 4″ and 4" are the same size. */
function van_norm(string $s): string {
  return str_replace(['″', '”', '“', '„', '‟', '′', '’', '‘', '‚', '‛'], ['"', '"', '"', '"', '"', "'", "'", "'", "'", "'"], $s);
}
function van_photo_key(string $cat, string $fit): string {
  $s = strtolower(trim($cat) . '-' . trim($fit));
  $s = str_replace(['°', '"', '×'], ['deg', 'in', 'x'], $s);
  return trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
}
function van_has_photo(string $key): bool {
  $d = van_photo_dir();
  return $d && (is_readable("$d/$key-t.webp") || is_readable("$d/$key-t.jpg"));
}
/**
 * A product whose row says "Photo added" but whose photo file isn't under its own name (it was moved or
 * renamed outside the page, so the photo didn't follow). If exactly one saved photo has the same fitting
 * name under another category, copy it to this product's name. More than one match = unsure, leave it.
 */
function van_find_lost_photo(string $key, string $fit, string $mark): string {
  static $files = null;
  if (stripos($mark, 'photo added') === false) return '';
  $dir = van_photo_dir();
  if (!$dir) return '';
  if ($files === null) {
    $files = [];
    foreach (array_merge(glob("$dir/*-t.webp") ?: [], glob("$dir/*-t.jpg") ?: []) as $f) $files[preg_replace('/-t\.(webp|jpg)$/', '', basename($f))] = true;
  }
  $fs = van_photo_key('', $fit);
  if ($fs === '') return '';
  $hits = array_values(array_filter(array_keys($files), fn($k) => $k !== $key && str_ends_with($k, '-' . $fs)));
  if (count($hits) !== 1) return '';
  $old = $hits[0];
  foreach (['t', 'f'] as $sx) foreach (['webp', 'jpg'] as $ext) if (is_readable("$dir/$old-$sx.$ext")) { @copy("$dir/$old-$sx.$ext", "$dir/$key-$sx.$ext"); @chmod("$dir/$key-$sx.$ext", 0600); }
  if (!van_has_photo($key)) return '';
  $files[$key] = true;
  van_log("photo brought back: $old -> $key");
  return $key;
}
/** Path of a saved photo (WebP first, older ones are JPG), or '' */
function van_photo_file(string $dir, string $name): string {
  foreach (['webp', 'jpg'] as $ext) if (is_readable("$dir/$name.$ext")) return "$dir/$name.$ext";
  return '';
}
/**
 * Saves a product photo on our own server under our own name (product key), as a small WebP.
 * The picture is decoded and drawn again, so nothing of the source (file name, address, camera or
 * site details in the metadata) is kept. Without GD on the server the (already redrawn) JPEG is kept.
 */
function van_save_photo(string $dir, string $name, string $bytes): void {
  $out = ''; $ext = 'jpg';
  if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
    $im = @imagecreatefromstring($bytes);
    if ($im) {
      $w = imagesx($im); $h = imagesy($im);
      $c = imagecreatetruecolor($w, $h);
      imagefill($c, 0, 0, imagecolorallocate($c, 255, 255, 255));
      imagecopy($c, $im, 0, 0, 0, 0, $w, $h);
      ob_start(); imagewebp($c, null, 78); $out = (string) ob_get_clean();
      imagedestroy($im); imagedestroy($c);
      if ($out !== '') $ext = 'webp';
    }
  }
  if ($out === '') $out = $bytes;
  file_put_contents("$dir/$name.$ext", $out, LOCK_EX);
  @chmod("$dir/$name.$ext", 0600);
  $other = $ext === 'webp' ? 'jpg' : 'webp';
  if (is_file("$dir/$name.$other")) @unlink("$dir/$name.$other");   // the newest photo wins
}

/** Everything the app needs, read fresh from the sheet. Rows with no ID get one. */
function van_load(): array {
  [$rows, $setRows, $siRows, $checkRows, $groupRows] = van_sheet_rows();
  $items = []; $ids = []; $missing = []; $fixRows = [];
  $maxId = van_last_id();   // never give out an ID again after its product was deleted
  foreach ($rows as $r) if (preg_match('/^V(\d+)$/', (string) ($r[VC_ID] ?? ''), $m)) $maxId = max($maxId, (int) $m[1]);
  foreach ($rows as $i => $r) {
    $fit = trim((string) ($r[VC_FIT] ?? ''));
    if ($fit === '') continue;
    $rawCat = trim((string) ($r[VC_CAT] ?? '')); $rawSize = trim((string) ($r[VC_SIZE] ?? '')); $rawSub = trim((string) ($r[VC_SUB] ?? ''));
    $nFit = van_norm($fit); $nCat = van_norm($rawCat); $nSize = van_norm($rawSize); $nSub = van_norm($rawSub);
    if ($nFit !== $fit || $nCat !== $rawCat || $nSize !== $rawSize || $nSub !== $rawSub) {
      $fixRows[] = ['row' => $i + 2, 'abc' => [$nCat, $nSize, $nFit], 'sub' => $nSub, 'oldKey' => van_photo_key($rawCat, $fit), 'newKey' => van_photo_key($nCat, $nFit)];
      $r[VC_CAT] = $nCat; $r[VC_SIZE] = $nSize; $r[VC_SUB] = $nSub; $fit = $nFit;
    }
    $row = $i + 2;
    $id = trim((string) ($r[VC_ID] ?? ''));
    if ($id === '' || isset($ids[$id])) { $id = sprintf('V%03d', ++$maxId); $missing[] = ['range' => van_q(VAN_TAB) . "!N$row", 'values' => [[$id]]]; }
    $ids[$id] = true;
    $cat = trim((string) ($r[VC_CAT] ?? ''));
    $key = van_photo_key($cat, $fit);
    $on = $r[VC_ON] ?? false;
    $items[] = [
      'id' => $id, 'row' => $row, 'cat' => $cat, 'size' => trim((string) ($r[VC_SIZE] ?? '')), 'fit' => $fit,
      'min' => van_num($r[VC_MIN] ?? ''), 'cur' => van_num($r[VC_CUR] ?? ''), 'sto' => van_num($r[VC_STO] ?? ''),
      'sub' => trim((string) ($r[VC_SUB] ?? '')), 'sort' => van_num($r[VC_SORT] ?? ''),
      'on' => $on === true || strtoupper((string) $on) === 'TRUE',
      'price' => van_num($r[VC_PRICE] ?? ''), 'notes' => trim((string) ($r[VC_NOTES] ?? '')),
      'photo' => van_has_photo($key) ? $key : van_find_lost_photo($key, $fit, (string) ($r[VC_PHOTO] ?? '')),
    ];
  }
  if ($missing) {
    if (bk_mock()) { $d = van_mock_get(); foreach ($items as $it) $d['items'][$it['row'] - 2][VC_ID] = $it['id']; van_mock_put($d); }
    else { try { van_write_ranges($missing); } catch (Throwable $e) { van_log('ID write failed: ' . $e->getMessage()); } }
  }
  if ($fixRows) van_fix_quotes($fixRows);
  $setups = [];
  foreach ($setRows as $r) {
    $n = trim((string) ($r[0] ?? ''));
    if ($n !== '') $setups[$n] = ['name' => $n, 'note' => trim((string) ($r[1] ?? '')), 'items' => []];
  }
  foreach ($siRows as $r) {
    $n = trim((string) ($r[0] ?? '')); $id = trim((string) ($r[1] ?? ''));
    $q = van_num($r[2] ?? '');
    if ($n === '' || $id === '' || !isset($ids[$id])) continue;
    if (!isset($setups[$n])) $setups[$n] = ['name' => $n, 'note' => '', 'items' => []];
    $setups[$n]['items'][] = ['id' => $id, 'qty' => $q ?? 1];
  }
  $check = [];
  foreach ($checkRows as $r) {
    $sec = trim((string) ($r[0] ?? '')); $id = trim((string) ($r[1] ?? ''));
    if ($sec !== '' && isset($ids[$id])) $check[] = ['section' => $sec, 'id' => $id];
  }
  // His rule (Dec 23): every product with a van minimum shows in Van check, in its own group.
  $inCheck = array_flip(array_column($check, 'id'));
  $byId = []; foreach ($items as $it) $byId[$it['id']] = $it;
  $add = [];
  foreach ($items as $it) {
    if (isset($inCheck[$it['id']]) || !($it['min'] > 0)) continue;
    $n = ['section' => van_check_section($it, $check, $byId), 'id' => $it['id']];
    $check[] = $n; $add[] = $n; $inCheck[$it['id']] = true;
  }
  if ($add) van_check_write($add);
  $groups = [];
  $gFix = false; $gSeen = [];
  foreach ($groupRows as $r) {
    $k0 = trim((string) ($r[0] ?? '')); $k = van_norm($k0); if ($k !== $k0) $gFix = true;
    if ($k === '' || isset($gSeen[$k])) { if ($k !== '') $gFix = true; continue; }
    $gSeen[$k] = true;
    $flag = fn($v) => $v === true || in_array(strtoupper(trim((string) $v)), ['TRUE', 'YES', '1', 'HIDDEN', 'MAT'], true);
    $groups[] = ['key' => $k, 'dom' => trim((string) ($r[1] ?? '')), 'hidden' => $flag($r[2] ?? ''), 'mat' => $flag($r[3] ?? '')];
  }
  if ($gFix) { try { van_save_groups($groups); } catch (Throwable $e) { van_log('group quote fix failed: ' . $e->getMessage()); } }
  return ['items' => $items, 'setups' => array_values($setups), 'check' => $check, 'groups' => $groups];
}

/** Writes the plain-quote names back to the sheet and moves photos to the fixed name. */
function van_fix_quotes(array $fix): void {
  $dir = van_photo_dir();
  foreach ($fix as $f) {
    $old = $f['oldKey']; $new = $f['newKey'];
    if ($dir && $old !== $new && van_has_photo($old) && !van_has_photo($new)) foreach (['t', 'f'] as $sx) foreach (['webp', 'jpg'] as $ext) if (is_readable("$dir/$old-$sx.$ext")) { @copy("$dir/$old-$sx.$ext", "$dir/$new-$sx.$ext"); @chmod("$dir/$new-$sx.$ext", 0600); }
  }
  if (bk_mock()) {
    $d = van_mock_get();
    foreach ($fix as $f) { $i = $f['row'] - 2; $d['items'][$i] = array_pad($d['items'][$i], 17, ''); [$d['items'][$i][VC_CAT], $d['items'][$i][VC_SIZE], $d['items'][$i][VC_FIT]] = $f['abc']; $d['items'][$i][VC_SUB] = $f['sub']; }
    van_mock_put($d); return;
  }
  $data = [];
  foreach ($fix as $f) {
    $data[] = ['range' => van_q(VAN_TAB) . '!A' . $f['row'] . ':C' . $f['row'], 'values' => [$f['abc']]];
    $data[] = ['range' => van_q(VAN_TAB) . '!P' . $f['row'], 'values' => [[$f['sub']]]];
  }
  try { van_write_ranges($data); van_log('quote fix: ' . count($fix) . ' rows'); } catch (Throwable $e) { van_log('quote fix failed: ' . $e->getMessage()); }
}

/** Row number of an item ID (checks the sheet right now, so rows moved by hand are still found). */
function van_row_of(string $id): int {
  foreach (van_load()['items'] as $it) if ($it['id'] === $id) return $it['row'];
  return 0;
}

/** Changes allowed fields of one item: cur, min, on, price, cat, sto. Returns Van check rows it added. */
/**
 * Renames he asked for in chat, done once through the page's own rename so the photo follows the product.
 * Only while the product still has the old name (if he renamed it himself, nothing happens).
 */
const VAN_ONE_TIME_RENAMES = ['2026-12-29-flux' => ['id' => 'V197', 'from' => 'Flux & Brush', 'to' => 'Flux']];
function van_one_time_renames(): void {
  $done = van_read('van-renames-done.json'); $todo = array_diff_key(VAN_ONE_TIME_RENAMES, $done);
  if (!$todo) return;
  $items = []; foreach (van_load()['items'] as $it) $items[$it['id']] = $it;
  foreach ($todo as $k => $r) {
    if (isset($items[$r['id']]) && $items[$r['id']]['fit'] === $r['from']) van_update_item($r['id'], ['fit' => $r['to']]);
    $done[$k] = date('Y-m-d H:i');
  }
  van_write('van-renames-done.json', $done);
}
function van_update_item(string $id, array $f): array { return van_update_items([$id], $f); }

/** Same change for many items at once (bulk select). */
function van_update_items(array $ids, array $f): array {
  $byId = [];
  foreach (van_load()['items'] as $it) $byId[$it['id']] = $it;
  $col = ['min' => [VC_MIN, 'E'], 'cur' => [VC_CUR, 'F'], 'on' => [VC_ON, 'L'], 'price' => [VC_PRICE, 'M'], 'cat' => [VC_CAT, 'A'], 'sto' => [VC_STO, 'O'], 'size' => [VC_SIZE, 'B'], 'fit' => [VC_FIT, 'C'], 'sub' => [VC_SUB, 'P'], 'sort' => [VC_SORT, 'Q']];
  // His rule (Dec 22): putting stock on a product (van or storage) turns it On.
  foreach (['cur', 'sto'] as $k) if (isset($f[$k]) && is_numeric($f[$k]) && $f[$k] > 0 && !isset($f['on'])) $f['on'] = true;
  $clean = [];
  foreach ($f as $k => $v) {
    if (!isset($col[$k])) continue;
    if (in_array($k, ['cat', 'sub', 'fit', 'size'], true)) $v = van_norm((string) $v);
    if ($k === 'size') $v = van_size($v);
    if ($k === 'on') $v = $v ? true : false;
    elseif ($k === 'cat') {   // move a product into another group (category)
      $v = mb_substr(trim((string) $v), 0, 40);
      if ($v === '' || preg_match('/^[=+\-@]/', $v)) throw new RuntimeException('Bad category');
    }
    elseif ($k === 'sub') {   // sub-group inside a category ('' = by size)
      $v = mb_substr(trim(preg_replace('/\s+/', ' ', (string) $v)), 0, 40);
      if (preg_match('/^[=+\-@]/', $v)) throw new RuntimeException('Bad sub-group name');
    }
    elseif ($k === 'sort') { $v = ($v === '' || $v === null) ? '' : (is_numeric($v) ? round((float) $v, 2) : ''); }
    elseif ($k === 'fit' || $k === 'size') {   // product name (edited with the pencil)
      $v = mb_substr(trim(preg_replace('/\s+/', ' ', (string) $v)), 0, $k === 'fit' ? 80 : 40);
      if (($k === 'fit' && $v === '') || preg_match('/^[=+\-@]/', $v)) throw new RuntimeException($k === 'fit' ? 'The name cannot be empty' : 'Bad size');
    }
    elseif ($v === '' || $v === null) $v = '';
    else { if (!is_numeric($v) || $v < 0 || $v > 100000) throw new RuntimeException('Bad number'); $v = $k === 'price' ? round((float) $v, 2) : (int) round((float) $v); }
    $clean[$k] = $v;
  }
  $data = []; $found = [];
  foreach (array_slice($ids, 0, 400) as $id) {
    if (!isset($byId[$id])) continue;
    $row = $byId[$id]['row']; $found[] = $id;
    foreach ($clean as $k => $v) {
      if (bk_mock()) { $d = van_mock_get(); $d['items'][$row - 2][$col[$k][0]] = $v; van_mock_put($d); continue; }
      $data[] = ['range' => van_q(VAN_TAB) . '!' . $col[$k][1] . $row, 'values' => [[$v]]];
    }
  }
  if (!$found) throw new RuntimeException('Item not found in the sheet');
  van_write_ranges($data);
  // Renamed: the photo follows the product (photos are kept per type + name)
  if (isset($clean['fit']) || isset($clean['cat'])) foreach ($found as $id) {
    $it = $byId[$id];
    $old = van_photo_key($it['cat'], $it['fit']); $new = van_photo_key($clean['cat'] ?? $it['cat'], $clean['fit'] ?? $it['fit']);
    $dir = van_photo_dir();
    if ($dir && $old !== $new && van_has_photo($old) && !van_has_photo($new)) foreach (['t', 'f'] as $sx) foreach (['webp', 'jpg'] as $ext) if (is_readable("$dir/$old-$sx.$ext")) { @copy("$dir/$old-$sx.$ext", "$dir/$new-$sx.$ext"); @chmod("$dir/$new-$sx.$ext", 0600); }
  }
  // His wish (Dec 23): giving a product a minimum puts it on the Van check list.
  if (isset($clean['min']) && is_int($clean['min']) && $clean['min'] > 0) return van_check_add($found);
  return [];
}

/** Adds products to the "Van check" tab (in the section where the same type/size already is). Returns [{section,id}]. */
function van_check_add(array $ids): array {
  $load = van_load();
  $byId = []; foreach ($load['items'] as $it) $byId[$it['id']] = $it;
  $have = []; foreach ($load['check'] as $c) $have[$c['id']] = $c['section'];
  $new = [];
  foreach ($ids as $id) {
    if (isset($have[$id]) || !isset($byId[$id])) continue;
    $sec = van_check_section($byId[$id], $load['check'], $byId);
    $new[] = ['section' => $sec, 'id' => $id];
    $have[$id] = $sec;
  }
  if ($new) van_check_write($new);
  // Return the Van check rows of these products (also ones the load above just filled in), so the phone can show them
  $want = array_flip($ids); $out = [];
  foreach (array_merge($load['check'], $new) as $c) if (isset($want[$c['id']])) $out[$c['id']] = $c;
  return array_values($out);
}

/** Group for a product on the Van check list: where the same type and size already are, else the same type, else its category. */
function van_check_section(array $it, array $check, array $byId): string {
  foreach ([true, false] as $sameSize) {
    foreach ($check as $c) {
      $o = $byId[$c['id']] ?? null;
      if ($o && $o['id'] !== $it['id'] && $o['cat'] === $it['cat'] && (!$sameSize || $o['size'] === $it['size'])) return $c['section'];
    }
  }
  return $it['cat'] !== '' ? $it['cat'] : 'Other';
}
function van_check_write(array $new): void {
  $rows = array_map(fn($n) => [van_text($n['section'], 60), $n['id'], 'Added because it has a minimum'], $new);
  try {
    if (bk_mock()) { $d = van_mock_get(); $d['check'] = array_merge($d['check'] ?? [], array_map(fn($r) => [$r[0], $r[1]], $rows)); van_mock_put($d); }
    else bk_api('POST', van_url('/values/' . rawurlencode(van_q(VAN_CHECK_TAB) . '!A1:C1') . ':append', ['valueInputOption' => 'RAW', 'insertDataOption' => 'INSERT_ROWS']), ['values' => $rows]);
  } catch (Throwable $e) { van_log('Van check write failed: ' . $e->getMessage()); }
}

/** Moves N pieces from garage storage into the van. */
function van_move_to_van(string $id, $n): array {
  $n = (int) $n;
  if ($n < 1 || $n > 10000) throw new RuntimeException('Bad number');
  foreach (van_load()['items'] as $it) if ($it['id'] === $id) {
    $sto = (int) ($it['sto'] ?? 0);
    if ($n > $sto) throw new RuntimeException('Only ' . $sto . ' in storage');
    $cur = (int) ($it['cur'] ?? 0) + $n; $sto -= $n;
    if (bk_mock()) { $d = van_mock_get(); $d['items'][$it['row'] - 2][VC_CUR] = $cur; $d['items'][$it['row'] - 2][VC_STO] = $sto; $d['items'][$it['row'] - 2][VC_ON] = true; van_mock_put($d); }
    else van_write_ranges([
      ['range' => van_q(VAN_TAB) . '!F' . $it['row'], 'values' => [[$cur]]],
      ['range' => van_q(VAN_TAB) . '!O' . $it['row'], 'values' => [[$sto]]],
      ['range' => van_q(VAN_TAB) . '!L' . $it['row'], 'values' => [[true]]],
    ]);
    return ['cur' => $cur, 'sto' => $sto];
  }
  throw new RuntimeException('Item not found in the sheet');
}

/** Adds a product at the bottom of the list. Returns its new ID. */
function van_add_item(string $cat, string $size, string $fit, $min, $price, string $sub = '', $sort = ''): string {
  $cat = van_norm($cat); $size = van_size(van_norm($size)); $fit = van_norm($fit); $sub = van_norm($sub);
  $sub = mb_substr(trim($sub), 0, 40);
  if (preg_match('/^[=+\-@]/', $sub)) throw new RuntimeException('Text cannot start with = + - or @');
  $sort = is_numeric($sort) ? round((float) $sort, 2) : '';
  $cat = mb_substr(trim($cat), 0, 40); $size = mb_substr(trim($size), 0, 40); $fit = mb_substr(trim($fit), 0, 80);
  if ($cat === '' || $fit === '') throw new RuntimeException('Category and fitting are needed');
  foreach ([$cat, $size, $fit] as $t) if (preg_match('/^[=+\-@]/', $t)) throw new RuntimeException('Text cannot start with = + - or @');
  $min = ($min === '' || $min === null) ? '' : (int) $min;
  $price = ($price === '' || $price === null) ? '' : round((float) $price, 2);
  $rows = van_sheet_rows()[0];
  $max = van_last_id(); $last = 1;
  foreach ($rows as $i => $r) {
    if (trim((string) ($r[VC_FIT] ?? '')) !== '' || trim((string) ($r[VC_CAT] ?? '')) !== '') $last = $i + 2;
    if (preg_match('/^V(\d+)$/', (string) ($r[VC_ID] ?? ''), $m)) $max = max($max, (int) $m[1]);
  }
  $id = sprintf('V%03d', $max + 1);
  $row = $last + 1;
  if (bk_mock()) { $d = van_mock_get(); $d['items'][$row - 2] = [$cat, $size, $fit, 'Coming soon', $min, '', '', '', '', '', '', true, $price, $id, '', $sub, $sort]; $d['items'] = array_values($d['items']); van_mock_put($d); return $id; }
  van_write_ranges([
    ['range' => van_q(VAN_TAB) . "!A$row:F$row", 'values' => [[$cat, $size, $fit, 'Coming soon', $min, '']]],
    ['range' => van_q(VAN_TAB) . "!L$row:N$row", 'values' => [[true, $price, $id]]],
    ['range' => van_q(VAN_TAB) . "!P$row:Q$row", 'values' => [[$sub, $sort]]],
  ]);
  return $id;
}

/** Saves all setups (name, note, items) over the two setup tabs. */
function van_save_setups(array $setups): void {
  $names = []; $items = [];
  foreach (array_slice($setups, 0, 60) as $s) {
    $n = mb_substr(trim((string) ($s['name'] ?? '')), 0, 60);
    if ($n === '' || isset($names[$n]) || preg_match('/^[=+\-@]/', $n)) continue;
    $note = mb_substr(trim((string) ($s['note'] ?? '')), 0, 300);
    if (preg_match('/^[=+\-@]/', $note)) $note = "'" . $note;
    $names[$n] = [$n, $note];
    foreach (array_slice((array) ($s['items'] ?? []), 0, 150) as $it) {
      $id = (string) ($it['id'] ?? '');
      if (!preg_match('/^V\d+$/', $id)) continue;
      $items[] = [$n, $id, max(1, min(9999, (int) ($it['qty'] ?? 1)))];
    }
  }
  if (count($names) > 98 || count($items) > 498) throw new RuntimeException('Too many setups or items');
  if (bk_mock()) {
    $d = van_mock_get(); $d['setups'] = array_values($names); $d['setupItems'] = $items;
    $inSetup = array_flip(array_column($items, 1));
    foreach ($d['items'] as $i => $r) if (isset($inSetup[$r[VC_ID] ?? ''])) $d['items'][$i][VC_ON] = true;
    van_mock_put($d); return;
  }
  bk_api('POST', van_url('/values:batchClear'), ['ranges' => [van_q(VAN_SETUPS_TAB) . '!A2:B100', van_q(VAN_SETUP_ITEMS) . '!A2:C500']]);
  $data = [];
  if ($names) $data[] = ['range' => van_q(VAN_SETUPS_TAB) . '!A2:B' . (count($names) + 1), 'values' => array_values($names)];
  if ($items) $data[] = ['range' => van_q(VAN_SETUP_ITEMS) . '!A2:C' . (count($items) + 1), 'values' => $items];
  // His rule (Dec 22): a product put in any setup is turned On (its stock is left as it is).
  $inSetup = array_flip(array_column($items, 1));
  foreach (van_load()['items'] as $it) if (!$it['on'] && isset($inSetup[$it['id']])) $data[] = ['range' => van_q(VAN_TAB) . '!L' . $it['row'], 'values' => [[true]]];
  van_write_ranges($data);
}

/** Marks the sheet's Photo column for every size of a fitting type. */
function van_mark_photo(string $key): void {
  if (bk_mock()) return;
  $data = [];
  foreach (van_load()['items'] as $it) if (van_photo_key($it['cat'], $it['fit']) === $key) $data[] = ['range' => van_q(VAN_TAB) . '!D' . $it['row'], 'values' => [['Photo added']]];
  van_write_ranges($data);
}

// ---------------- Supplier bills ----------------
const VAN_PURCHASES = 'Purchases';
const VAN_PURCHASE_HEAD = ['Date', 'Supplier', 'Bill', 'Item', 'Item ID', 'Qty', 'Price each', 'Line total', 'As read on the bill', 'Added at', 'Photo', 'Bill subtotal', 'Tax', 'Bill total'];

function van_bill_dir(): ?string {
  $d = van_dir();
  if (!$d) return null;
  $p = "$d/van-bills";
  if (!is_dir($p)) @mkdir($p, 0700, true);
  return is_dir($p) ? $p : null;
}
function van_text(string $t, int $max): string {
  $t = mb_substr(trim(preg_replace('/\s+/', ' ', $t)), 0, $max);
  return preg_match('/^[=+\-@]/', $t) ? "'" . $t : $t;
}

/** Makes the "Purchases" tab the first time a bill is added. */
function van_ensure_purchases_tab(): void {
  $r = bk_api('GET', van_url('', ['fields' => 'sheets.properties.title']));
  foreach ($r['sheets'] ?? [] as $s) if (($s['properties']['title'] ?? '') === VAN_PURCHASES) return;
  bk_api('POST', van_url(':batchUpdate'), ['requests' => [['addSheet' => ['properties' => ['title' => VAN_PURCHASES, 'gridProperties' => ['frozenRowCount' => 1]]]]]]);
  van_write_ranges([['range' => van_q(VAN_PURCHASES) . '!A1:N1', 'values' => [VAN_PURCHASE_HEAD]]]);
}

/**
 * Adds a confirmed bill: stock goes up by each qty, price is set to the bill's price, the item is turned On,
 * and every line is written to the "Purchases" tab. A bill (nonce) is only ever added once.
 */
function van_add_bill(array $in): array {
  $nonce = preg_replace('/[^a-z0-9]/', '', (string) ($in['nonce'] ?? ''));
  if (strlen($nonce) < 8) throw new RuntimeException('Bad request');
  $done = van_read('van-bill-done.json');
  if (isset($done[$nonce])) throw new RuntimeException('This bill was already added.');
  // the same paper bill scanned again (his receipt number, per supplier) is never added twice
  $ref = preg_replace('/[^A-Za-z0-9-]/', '', (string) ($in['ref'] ?? ''));
  $refs = van_read('van-bill-refs.json');
  $refKey = strtolower(trim((string) ($in['supplier'] ?? ''))) . '|' . strtolower($ref);
  if ($ref !== '' && isset($refs[$refKey])) throw new RuntimeException('Bill #' . $ref . ' was already added on ' . $refs[$refKey] . '. Nothing was added again.');
  if ($ref !== '' && strlen($ref) >= 4) foreach (van_purchases() as $pb) {
    if (preg_match('/(^|\D)' . preg_quote($ref, '/') . '(\D|$)/', $pb['bill'] . ' ' . $pb['supplier'])) throw new RuntimeException('Bill #' . $ref . ' is already in Purchases (' . $pb['date'] . ', ' . $pb['bill'] . '). Nothing was added again.');
  }

  $date = (string) ($in['date'] ?? '');
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
  $supplier = van_text((string) ($in['supplier'] ?? ''), 60);

  $items = [];
  foreach (van_load()['items'] as $it) $items[$it['id']] = $it;
  $add = [];   // id => [qty, price, texts]
  foreach (array_slice((array) ($in['lines'] ?? []), 0, 200) as $l) {
    $id = (string) ($l['id'] ?? '');
    if (!isset($items[$id])) continue;
    $q = (int) round((float) ($l['qty'] ?? 0));
    if ($q < 1 || $q > 10000) continue;
    $p = $l['price'] ?? null;
    $p = ($p === null || $p === '' || !is_numeric($p) || $p < 0 || $p > 100000) ? null : round((float) $p, 2);
    if (!isset($add[$id])) $add[$id] = ['qty' => 0, 'price' => null, 'lines' => []];
    $add[$id]['qty'] += $q;
    if ($p !== null) $add[$id]['price'] = $p;
    $add[$id]['lines'][] = ['qty' => $q, 'price' => $p, 'text' => van_text((string) ($l['text'] ?? ''), 100), 'key' => mb_substr(trim((string) ($l['key'] ?? '')), 0, 60)];
  }
  if (!$add) throw new RuntimeException('No items to add');

  $bill = 'B' . date('ymd-His');
  $billName = $bill . ($ref !== '' ? ' #' . $ref : '');   // the bill's own number stays with it in Purchases
  $photo = '';
  $raw = (string) ($in['photo'] ?? '');
  if (preg_match('#^data:image/jpeg;base64,#', $raw) && ($dir = van_bill_dir())) {
    $bytes = base64_decode(substr($raw, 23), true);
    $info = $bytes !== false && strlen($bytes) <= 4 * 1024 * 1024 ? @getimagesizefromstring($bytes) : false;
    if ($info && $info[2] === IMAGETYPE_JPEG) { file_put_contents("$dir/$bill.jpg", $bytes, LOCK_EX); @chmod("$dir/$bill.jpg", 0600); $photo = $bill; }
  }

  // what waits as Ordered for a customer is kept under their name, the rest goes into van stock
  $forCust = [];
  try { $forCust = van_order_bill_received(array_map(fn($a) => $a['qty'], $add)); } catch (Throwable $e) { van_log('order after bill: ' . $e->getMessage()); }
  $data = []; $log = []; $now = date('Y-m-d H:i');
  foreach ($add as $id => $a) {
    $it = $items[$id];
    $row = $it['row'];
    $newCur = (int) ($it['cur'] ?? 0) + $a['qty'] - ($forCust[$id] ?? 0);
    if (bk_mock()) {
      $d = van_mock_get(); $d['items'][$row - 2][VC_CUR] = $newCur; $d['items'][$row - 2][VC_ON] = true;
      if ($a['price'] !== null) $d['items'][$row - 2][VC_PRICE] = $a['price'];
      van_mock_put($d);
    } else {
      $data[] = ['range' => van_q(VAN_TAB) . "!F$row", 'values' => [[$newCur]]];
      $data[] = ['range' => van_q(VAN_TAB) . "!L$row", 'values' => [[true]]];
      if ($a['price'] !== null) $data[] = ['range' => van_q(VAN_TAB) . "!M$row", 'values' => [[$a['price']]]];
    }
    $mat = in_array($it['cat'], ['ABS', 'PVC', 'PEX', 'Copper', 'XFR', 'Push-fit', 'Brass'], true) ? $it['cat'] : '';
    $name = trim(implode(' ', array_filter([$it['size'], $mat, $it['fit']])));
    foreach ($a['lines'] as $l) $log[] = [$date, $supplier, $billName, $name, $id, $l['qty'], $l['price'] ?? '', $l['price'] === null ? '' : round($l['qty'] * $l['price'], 2), $l['text'], $now, $photo, '', '', ''];
  }
  // bill lines he did not add stay on the record too, so they can be found later (no stock change)
  foreach (array_slice((array) ($in['skipped'] ?? []), 0, 100) as $l) {
    $q = (int) round((float) ($l['qty'] ?? 0)); $p = $l['price'] ?? null;
    $p = ($p === null || $p === '' || !is_numeric($p) || $p < 0 || $p > 100000) ? '' : round((float) $p, 2);
    $txt = van_text((string) ($l['text'] ?? ''), 100);
    $log[] = [$date, $supplier, $billName, 'NOT ADDED: item ' . (int) ($l['n'] ?? 0) . ($txt !== '' ? ' ' . $txt : ''), '', $q, $p, '', $txt, $now, $photo, '', '', ''];
  }
  $sub = $in['billTotal'] ?? null; $tax = $in['tax'] ?? null; $tot = $in['total'] ?? null;
  if ($log && is_numeric($sub)) $log[0][11] = round((float) $sub, 2);   // the bill's subtotal, tax and total go on the bill's first line
  if ($log && is_numeric($tax) && $tax > 0) $log[0][12] = round((float) $tax, 2);
  if ($log && is_numeric($tot) && $tot > 0) $log[0][13] = round((float) $tot, 2);
  if (bk_mock()) { $d = van_mock_get(); $d['purchases'] = array_merge($d['purchases'] ?? [], $log); van_mock_put($d); }
  else {
    van_write_ranges($data);
    van_ensure_purchases_tab();
    bk_api('POST', van_url('/values/' . rawurlencode(van_q(VAN_PURCHASES) . '!A1:N1') . ':append', ['valueInputOption' => 'RAW', 'insertDataOption' => 'INSERT_ROWS']), ['values' => $log]);
  }

  // Remember which product each bill line was, so the next bill from the same supplier matches by itself.
  $map = van_read('van-bill-map.json');
  foreach ($add as $id => $a) foreach ($a['lines'] as $l) if ($l['key'] !== '') $map[$l['key']] = $id;
  if (count($map) > 3000) $map = array_slice($map, -3000, null, true);
  van_write('van-bill-map.json', $map);
  if ($ref !== '') { $refs[$refKey] = date('Y-m-d'); van_write('van-bill-refs.json', $refs); }
  $done[$nonce] = time();
  $done = array_filter($done, fn($t) => $t > time() - 30 * 86400);
  van_write('van-bill-done.json', $done);
  return ['added' => count($add), 'bill' => $bill, 'forCust' => array_sum($forCust)];
}

/** Past bills from the "Purchases" tab, newest first. */
function van_purchases(): array {
  if (bk_mock()) $rows = van_mock_get()['purchases'] ?? [];
  else {
    try {
      $r = bk_api('GET', van_url('/values/' . rawurlencode(van_q(VAN_PURCHASES) . '!A2:K'), ['valueRenderOption' => 'UNFORMATTED_VALUE']));
      $rows = $r['values'] ?? [];
    } catch (Throwable $e) { if (stripos($e->getMessage(), 'Unable to parse range') !== false) return []; throw $e; }
  }
  $bills = [];
  foreach ($rows as $r) {
    $b = (string) ($r[2] ?? '');
    if ($b === '') continue;
    $dt = $r[0] ?? '';
    if (is_numeric($dt)) $dt = gmdate('Y-m-d', (int) round(((float) $dt - 25569) * 86400));   // a date the sheet stored as a number
    if (!isset($bills[$b])) $bills[$b] = ['bill' => $b, 'date' => (string) $dt, 'supplier' => (string) ($r[1] ?? ''), 'total' => 0.0, 'items' => [], 'photo' => (string) ($r[10] ?? '')];
    $price = is_numeric($r[6] ?? '') ? (float) $r[6] : null;
    $bills[$b]['items'][] = ['name' => (string) ($r[3] ?? ''), 'id' => (string) ($r[4] ?? ''), 'qty' => (int) ($r[5] ?? 0), 'price' => $price];
    $bills[$b]['total'] += is_numeric($r[7] ?? '') ? (float) $r[7] : 0;
  }
  $bills = array_values($bills);
  foreach ($bills as &$b) $b['total'] = round($b['total'], 2);
  usort($bills, fn($a, $b) => strcmp($b['bill'], $a['bill']));
  return array_slice($bills, 0, 200);
}

// ---------------- Job done (items used on a job) ----------------
/** Makes a tab with a header row the first time it is needed. */
function van_ensure_tab(string $title, array $head): void {
  $r = bk_api('GET', van_url('', ['fields' => 'sheets.properties.title']));
  foreach ($r['sheets'] ?? [] as $s) if (($s['properties']['title'] ?? '') === $title) return;
  bk_api('POST', van_url(':batchUpdate'), ['requests' => [['addSheet' => ['properties' => ['title' => $title, 'gridProperties' => ['frozenRowCount' => 1]]]]]]);
  $last = chr(ord('A') + count($head) - 1);
  van_write_ranges([['range' => van_q($title) . "!A1:{$last}1", 'values' => [$head]]]);
}

/** Saves a finished job: takes the used pieces off van stock and writes one dated line per item to "Jobs Used". */
function van_job_done(array $in): array {
  $nonce = preg_replace('/[^a-z0-9]/', '', (string) ($in['nonce'] ?? ''));
  if (strlen($nonce) < 8) throw new RuntimeException('Bad request');
  $done = van_read('van-job-done.json');
  if (isset($done[$nonce])) throw new RuntimeException('This job was already saved.');
  $job = van_text((string) ($in['job'] ?? ''), 80);
  if ($job === '') throw new RuntimeException('Type the job name or number');
  $date = (string) ($in['date'] ?? '');
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');

  $items = []; foreach (van_load()['items'] as $it) $items[$it['id']] = $it;
  $use = [];
  foreach (array_slice((array) ($in['lines'] ?? []), 0, 200) as $l) {
    $id = (string) ($l['id'] ?? ''); $q = (int) round((float) ($l['qty'] ?? 0));
    if (!isset($items[$id]) || $q < 1 || $q > 10000) continue;
    $use[$id] = ($use[$id] ?? 0) + $q;
  }
  if (!$use) throw new RuntimeException('No items used');
  $jobId = 'J' . date('ymd-His');
  $now = date('Y-m-d H:i');
  $data = []; $log = []; $after = [];
  foreach ($use as $id => $q) {
    $it = $items[$id];
    $before = (int) ($it['cur'] ?? 0);
    $cur = max(0, $before - $q);
    $after[$id] = $cur;
    if (bk_mock()) { $d = van_mock_get(); $d['items'][$it['row'] - 2][VC_CUR] = $cur; van_mock_put($d); }
    else $data[] = ['range' => van_q(VAN_TAB) . '!F' . $it['row'], 'values' => [[$cur]]];
    $mat = in_array($it['cat'], ['ABS', 'PVC', 'PEX', 'Copper', 'XFR', 'Push-fit', 'Brass'], true) ? $it['cat'] : '';
    $log[] = [$date, $job, trim(implode(' ', array_filter([$it['size'], $mat, $it['fit']]))), $id, $q, $cur, $now, $jobId, 'Saved', $before - $cur];
  }
  if (bk_mock()) { $d = van_mock_get(); $d['jobs'] = array_merge($d['jobs'] ?? [], $log); van_mock_put($d); }
  else {
    van_write_ranges($data);
    van_ensure_tab(VAN_JOBS_TAB, VAN_JOBS_HEAD);
    bk_api('POST', van_url('/values/' . rawurlencode(van_q(VAN_JOBS_TAB) . '!A1:J1') . ':append', ['valueInputOption' => 'RAW', 'insertDataOption' => 'INSERT_ROWS']), ['values' => $log]);
  }
  if ($ref !== '') { $refs[$refKey] = date('Y-m-d'); van_write('van-bill-refs.json', $refs); }
  $done[$nonce] = time();
  $done = array_filter($done, fn($t) => $t > time() - 30 * 86400);
  van_write('van-job-done.json', $done);
  return ['job' => $jobId, 'after' => $after];
}

function van_job_rows(): array {
  if (bk_mock()) return van_mock_get()['jobs'] ?? [];
  try {
    $r = bk_api('GET', van_url('/values/' . rawurlencode(van_q(VAN_JOBS_TAB) . '!A2:J'), ['valueRenderOption' => 'UNFORMATTED_VALUE']));
    return $r['values'] ?? [];
  } catch (Throwable $e) { if (stripos($e->getMessage(), 'Unable to parse range') !== false) return []; throw $e; }
}

/** Undo a saved job: puts the pieces back in van stock and marks its lines "Undone". */
function van_job_undo(string $jobId): array {
  if (!preg_match('/^J\d{6}-\d{6}$/', $jobId)) throw new RuntimeException('Bad job');
  $rows = van_job_rows();
  $back = []; $mark = [];
  foreach ($rows as $i => $r) {
    if ((string) ($r[7] ?? '') !== $jobId || (string) ($r[8] ?? '') === 'Undone') continue;
    $took = is_numeric($r[9] ?? '') ? (int) $r[9] : (int) $r[4];   // only what was really taken off the van
    $back[(string) $r[3]] = ($back[(string) $r[3]] ?? 0) + $took;
    $mark[] = $i;
  }
  if (!$back) throw new RuntimeException('Nothing to undo for this job');
  $data = []; $after = [];
  foreach (van_load()['items'] as $it) if (isset($back[$it['id']])) {
    $cur = (int) ($it['cur'] ?? 0) + $back[$it['id']];
    $after[$it['id']] = $cur;
    if (bk_mock()) { $d = van_mock_get(); $d['items'][$it['row'] - 2][VC_CUR] = $cur; van_mock_put($d); }
    else $data[] = ['range' => van_q(VAN_TAB) . '!F' . $it['row'], 'values' => [[$cur]]];
  }
  if (bk_mock()) { $d = van_mock_get(); foreach ($mark as $i) $d['jobs'][$i][8] = 'Undone'; van_mock_put($d); }
  else {
    foreach ($mark as $i) $data[] = ['range' => van_q(VAN_JOBS_TAB) . '!I' . ($i + 2), 'values' => [['Undone']]];
    van_write_ranges($data);
  }
  return ['after' => $after];
}

/** Past jobs, newest first. */
function van_jobs(): array {
  $jobs = [];
  foreach (van_job_rows() as $r) {
    $j = (string) ($r[7] ?? '');
    if ($j === '') continue;
    $dt = $r[0] ?? '';
    if (is_numeric($dt)) $dt = gmdate('Y-m-d', (int) round(((float) $dt - 25569) * 86400));
    if (!isset($jobs[$j])) $jobs[$j] = ['job' => $j, 'name' => (string) ($r[1] ?? ''), 'date' => (string) $dt, 'undone' => false, 'items' => []];
    if ((string) ($r[8] ?? '') === 'Undone') $jobs[$j]['undone'] = true;
    $jobs[$j]['items'][] = ['name' => (string) ($r[2] ?? ''), 'id' => (string) ($r[3] ?? ''), 'qty' => (int) ($r[4] ?? 0)];
  }
  $jobs = array_values($jobs);
  usort($jobs, fn($a, $b) => strcmp($b['job'], $a['job']));
  return array_slice($jobs, 0, 100);
}

// ---------------- Photo dragged from a web page (Chrome sends its address, not a file) ----------------
/** True when every address the host name points to is a public internet address. */
function van_public_host(string $host): bool {
  if (bk_mock() && $host === '127.0.0.1') return true;   // local testing only (BOOKING_MOCK is never set on the live site)
  if ($host === '' || preg_match('/^(localhost|.*\.local|.*\.internal)$/i', $host)) return false;
  $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
  if (!$ips) return false;
  foreach ($ips as $ip) if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
  return true;
}

/** Downloads one picture (up to 8 MB) from a public web address and returns it as a data URL. */
function van_fetch_image(string $url): string {
  $max = 8 * 1024 * 1024;
  for ($hop = 0; $hop < 4; $hop++) {
    $p = parse_url($url);
    if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || !van_public_host((string) ($p['host'] ?? ''))) throw new RuntimeException("That picture's address can't be used. Save the photo to the computer and drag the file.");
    $body = ''; $too = false;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
      CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HEADER => false,
      CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
      CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120 Safari/537.36',
      CURLOPT_HTTPHEADER => ['Accept: image/avif,image/webp,image/png,image/jpeg,image/*;q=0.8'],
      CURLOPT_WRITEFUNCTION => function ($c, $chunk) use (&$body, &$too, $max) { $body .= $chunk; if (strlen($body) > $max) { $too = true; return 0; } return strlen($chunk); },
    ]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    if ($too) throw new RuntimeException('That picture is too big (over 8 MB).');
    if ($code >= 300 && $code < 400 && $next !== '') { $url = $next; continue; }
    if ($code !== 200 || $body === '') throw new RuntimeException("The picture didn't download from that site. Save it to the computer and drag the file.");
    $info = @getimagesizefromstring($body);
    $mime = $info['mime'] ?? '';
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/bmp'], true)) throw new RuntimeException("That isn't a photo the page can read (JPG, PNG or WebP).");
    return 'data:' . $mime . ';base64,' . base64_encode($body);
  }
  throw new RuntimeException('Too many redirects for that picture.');
}


// ---------------- Round 7: groups, order, delete, duplicate ----------------
/** Highest product ID ever given out (so a deleted product's ID is never used again). */
function van_last_id(): int { return (int) (van_read('van-ids.json')['last'] ?? 0); }
function van_set_last_id(int $n): void { if ($n > van_last_id()) van_write('van-ids.json', ['last' => $n]); }

/** Saves his order of categories and sub-groups: [{key, dom}] in order. key = "Category" or "Category|Sub-group". */
function van_save_groups(array $groups): void {
  $rows = []; $seen = [];
  foreach (array_slice($groups, 0, 290) as $g) {
    $k = mb_substr(trim(van_norm((string) ($g['key'] ?? ''))), 0, 90);
    $dom = in_array($g['dom'] ?? '', ['plumb', 'elec'], true) ? $g['dom'] : '';
    if ($k === '' || isset($seen[$k]) || preg_match('/^[=+\-@]/', $k)) continue;
    // C = hidden (eye button: category kept, shown at the bottom), D = material (its name shows in product names, like ABS)
    $seen[$k] = true; $rows[] = [$k, $dom, !empty($g['hidden']) ? 'hidden' : '', !empty($g['mat']) ? 'mat' : ''];
  }
  if (bk_mock()) { $d = van_mock_get(); $d['groups'] = $rows; van_mock_put($d); return; }
  bk_api('POST', van_url('/values:batchClear'), ['ranges' => [van_q(VAN_GROUPS_TAB) . '!A2:D300']]);
  if ($rows) van_write_ranges([['range' => van_q(VAN_GROUPS_TAB) . '!A2:D' . (count($rows) + 1), 'values' => $rows]]);
}

const VAN_MATERIALS = ['ABS', 'PVC', 'PEX', 'Copper', 'XFR', 'Push-fit', 'Brass'];

/** New product name in a copied category: the old category word is replaced by the new name (1-1/2" ABS 45° -> 1-1/2" System 15 45°). */
function van_dup_fit(string $fit, string $from, string $to, bool $catShown): string {
  $n = preg_replace('/(?<![A-Za-z0-9])' . preg_quote($from, '/') . '(?![A-Za-z0-9])/i', $to, $fit, -1, $c);
  if ($c) return $n;
  return $catShown ? $fit : trim($to . ' ' . $fit);   // name doesn't show the category: put the new name in front
}

/** Copies a whole category (every product with size, sub-group and order) under a new name. Products already there are not added twice.
 *  Copies are On, with no van stock, storage, minimum, price or setups. Photos only when asked. */
function van_dup_category(string $from, string $to, bool $photos): array {
  $to = mb_substr(trim(preg_replace('/\s+/', ' ', van_norm($to))), 0, 40);
  if ($to === '' || preg_match('/^[=+\-@]/', $to) || mb_strtolower($to) === mb_strtolower($from)) throw new RuntimeException('Type a new name');
  $d = van_load();
  $src = array_values(array_filter($d['items'], fn($it) => $it['cat'] === $from));
  if (!$src) throw new RuntimeException('No products in ' . $from);
  $gFrom = null; foreach ($d['groups'] as $g) if ($g['key'] === $from) $gFrom = $g;
  $catShown = in_array($from, VAN_MATERIALS, true) || !empty($gFrom['mat']);
  $have = [];
  foreach ($d['items'] as $it) if ($it['cat'] === $to) $have[mb_strtolower($it['size'] . '|' . $it['fit'])] = true;
  usort($src, fn($a, $b) => $a['row'] <=> $b['row']);
  $new = []; $skipped = 0;
  foreach ($src as $it) {
    $fit = mb_substr(van_dup_fit($it['fit'], $from, $to, $catShown), 0, 80);
    $k = mb_strtolower($it['size'] . '|' . $fit);
    if (isset($have[$k])) { $skipped++; continue; }
    $have[$k] = true;
    $new[] = ['size' => $it['size'], 'fit' => $fit, 'sub' => van_dup_fit($it['sub'] ?? '', $from, $to, true), 'sort' => $it['sort'], 'oldFit' => $it['fit']];
  }
  if ($new) {
    $rows = van_sheet_rows()[0];
    $max = van_last_id(); $last = 1;
    foreach ($rows as $i => $r) {
      if (trim((string) ($r[VC_FIT] ?? '')) !== '' || trim((string) ($r[VC_CAT] ?? '')) !== '') $last = $i + 2;
      if (preg_match('/^V(\d+)$/', (string) ($r[VC_ID] ?? ''), $m)) $max = max($max, (int) $m[1]);
    }
    $first = $last + 1; $af = []; $ln = []; $pq = [];
    foreach ($new as $i => $n) {
      $id = sprintf('V%03d', $max + 1 + $i);
      $af[] = [$to, $n['size'], $n['fit'], 'Coming soon', '', ''];
      $ln[] = [true, '', $id];
      $pq[] = [$n['sub'], $n['sort'] === null ? '' : $n['sort']];
    }
    $end = $first + count($new) - 1;
    if (bk_mock()) {
      $md = van_mock_get();
      foreach ($new as $i => $n) $md['items'][] = [$to, $n['size'], $n['fit'], 'Coming soon', '', '', '', '', '', '', '', true, '', $ln[$i][2], '', $pq[$i][0], $pq[$i][1]];
      van_mock_put($md);
    } else {
      van_write_ranges([
        ['range' => van_q(VAN_TAB) . "!A$first:F$end", 'values' => $af],
        ['range' => van_q(VAN_TAB) . "!L$first:N$end", 'values' => $ln],
        ['range' => van_q(VAN_TAB) . "!P$first:Q$end", 'values' => $pq],
      ]);
    }
    van_set_last_id($max + count($new));
    if ($photos && ($dir = van_photo_dir())) foreach ($new as $n) {
      $old = van_photo_key($from, $n['oldFit']); $nk = van_photo_key($to, $n['fit']);
      if (van_has_photo($old) && !van_has_photo($nk)) foreach (['t', 'f'] as $sx) foreach (['webp', 'jpg'] as $ext) if (is_readable("$dir/$old-$sx.$ext")) { @copy("$dir/$old-$sx.$ext", "$dir/$nk-$sx.$ext"); @chmod("$dir/$nk-$sx.$ext", 0600); }
    }
  }
  // group order: the new category right after the old one, its sub-groups in the same order, same side
  $groups = $d['groups']; $keys = array_column($groups, 'key');
  if (!in_array($to, $keys, true)) {
    $add = [['key' => $to, 'dom' => $gFrom['dom'] ?? '', 'hidden' => false, 'mat' => $catShown]];
    foreach ($groups as $g) if (str_starts_with($g['key'], $from . '|')) {
      $nk = $to . '|' . van_dup_fit(substr($g['key'], strlen($from) + 1), $from, $to, true);
      if (!in_array($nk, $keys, true)) $add[] = ['key' => $nk, 'dom' => $g['dom'], 'hidden' => false, 'mat' => false];
    }
    $pos = array_search($from, $keys, true);
    if ($pos === false) $groups = array_merge($groups, $add); else array_splice($groups, $pos + 1, 0, $add);
    van_save_groups($groups);
  }
  return ['added' => count($new), 'skipped' => $skipped];
}

/** Order of products inside a group: the IDs in the order he set. */
function van_arrange(array $ids): void {
  $byId = []; foreach (van_load()['items'] as $it) $byId[$it['id']] = $it;
  $data = [];
  foreach (array_values(array_slice($ids, 0, 300)) as $i => $id) {
    if (!isset($byId[$id])) continue;
    $row = $byId[$id]['row'];
    if (bk_mock()) { $d = van_mock_get(); $d['items'][$row - 2][VC_SORT] = $i + 1; van_mock_put($d); continue; }
    $data[] = ['range' => van_q(VAN_TAB) . '!Q' . $row, 'values' => [[$i + 1]]];
  }
  van_write_ranges($data);
}

/** Copy of a product right under it (name gets " copy"), with its photo; stock and minimum start empty. */
function van_duplicate(string $id): string {
  foreach (van_load()['items'] as $it) if ($it['id'] === $id) {
    $fit = mb_substr($it['fit'] . ' copy', 0, 80);
    $sort = ($it['sort'] ?? null) !== null ? $it['sort'] + 0.5 : $it['row'] + 0.5;
    $new = van_add_item($it['cat'], $it['size'], $fit, '', $it['price'] ?? '', $it['sub'] ?? '', $sort);
    $dir = van_photo_dir();
    $old = van_photo_key($it['cat'], $it['fit']); $nk = van_photo_key($it['cat'], $fit);
    if ($dir && van_has_photo($old)) foreach (['t', 'f'] as $sx) foreach (['webp', 'jpg'] as $ext) if (is_readable("$dir/$old-$sx.$ext")) { @copy("$dir/$old-$sx.$ext", "$dir/$nk-$sx.$ext"); @chmod("$dir/$nk-$sx.$ext", 0600); }
    return $new;
  }
  throw new RuntimeException('Item not found in the sheet');
}

/** Deletes products for good: their sheet rows, and their lines in setups and Van check. Bill and job records stay. */
function van_delete_items(array $ids): int {
  $want = array_flip(array_filter(array_map('strval', $ids), fn($x) => preg_match('/^V\d+$/', $x)));
  $load = van_load();
  $rows = [];
  $maxSeen = 0;
  foreach ($load['items'] as $it) {
    if (preg_match('/^V(\d+)$/', $it['id'], $m)) $maxSeen = max($maxSeen, (int) $m[1]);
    if (isset($want[$it['id']])) $rows[] = $it['row'];
  }
  if (!$rows) throw new RuntimeException('Nothing to delete');
  van_set_last_id($maxSeen);
  rsort($rows);
  // setups and Van check without these products
  $setups = $load['setups'];
  foreach ($setups as &$st) $st['items'] = array_values(array_filter($st['items'], fn($x) => !isset($want[$x['id']])));
  unset($st);
  $check = array_values(array_filter($load['check'], fn($c) => !isset($want[$c['id']])));
  if (bk_mock()) {
    $d = van_mock_get();
    foreach ($rows as $r) array_splice($d['items'], $r - 2, 1);
    $d['setupItems'] = array_values(array_filter($d['setupItems'], fn($x) => !isset($want[$x[1]])));
    $d['check'] = array_values(array_filter($d['check'] ?? [], fn($x) => !isset($want[$x[1]])));
    van_mock_put($d);
    return count($rows);
  }
  $sid = null;
  $r = bk_api('GET', van_url('', ['fields' => 'sheets.properties']));
  foreach ($r['sheets'] ?? [] as $sh) if (($sh['properties']['title'] ?? '') === VAN_TAB) $sid = $sh['properties']['sheetId'];
  if ($sid === null) throw new RuntimeException('Van Stock tab not found');
  $req = [];
  foreach ($rows as $row) {
    if ($row === 2) continue;   // row 2 holds the sheet's To buy / Order formulas: that row is emptied, not removed
    $req[] = ['deleteDimension' => ['range' => ['sheetId' => $sid, 'dimension' => 'ROWS', 'startIndex' => $row - 1, 'endIndex' => $row]]];
  }
  if (in_array(2, $rows, true)) bk_api('POST', van_url('/values:batchClear'), ['ranges' => [van_q(VAN_TAB) . '!A2:F2', van_q(VAN_TAB) . '!H2:I2', van_q(VAN_TAB) . '!L2:Q2']]);
  if ($req) bk_api('POST', van_url(':batchUpdate'), ['requests' => $req]);
  van_save_setups($setups);
  bk_api('POST', van_url('/values:batchClear'), ['ranges' => [van_q(VAN_CHECK_TAB) . '!A2:C400']]);
  if ($check) van_write_ranges([['range' => van_q(VAN_CHECK_TAB) . '!A2:B' . (count($check) + 1), 'values' => array_map(fn($c) => [$c['section'], $c['id']], $check)]]);
  return count($rows);
}

// ---------- Order list (Dec 29): kept in the sheet, so the phone and the computer show the same list ----------
// One row per product per list. List: "Order now", "Buy later" or "Ordered" (ordered, not received yet).
// Auto = the quantity follows the van shortage (minimum - van stock - already ordered); a number typed by hand stays.
const VAN_ORDER_TAB  = 'App Order List';   // the old 'Order List' tab (a written list from before) is left as it is
const VAN_ORDER_HEAD = ['Item ID', 'Item', 'List', 'Qty', 'Auto', 'In storage', 'Ordered on', 'Changed at', 'For customer', 'Job day', 'Calendar entry', 'Customer key'];
const VAN_ORDER_LISTS = ['now' => 'Order now', 'later' => 'Buy later', 'ordered' => 'Ordered'];

function van_order_rows(): array {
  if (bk_mock()) return van_mock_get()['order'] ?? [];
  try {
    $r = bk_api('GET', van_url('/values/' . rawurlencode(van_q(VAN_ORDER_TAB) . '!A2:L')) . '?valueRenderOption=UNFORMATTED_VALUE');
    return $r['values'] ?? [];
  } catch (Throwable $e) {
    if (stripos($e->getMessage(), 'Unable to parse range') !== false || stripos($e->getMessage(), 'not found') !== false) return [];
    throw $e;
  }
}
function van_order_get(): array {
  $byList = array_flip(VAN_ORDER_LISTS);
  $out = []; $seen = [];
  foreach (van_order_rows() as $r) {
    $id = trim((string) ($r[0] ?? ''));
    $list = $byList[trim((string) ($r[2] ?? ''))] ?? '';
    $q = (int) round((float) ($r[3] ?? 0));
    if (!preg_match('/^V\d+$/', $id) || $list === '' || $q < 1) continue;
    $cust = van_cust_of(['name' => (string) ($r[8] ?? ''), 'day' => (string) ($r[9] ?? ''), 'ev' => (string) ($r[10] ?? ''), 'ck' => (string) ($r[11] ?? '')]);
    $ck = $cust ? $cust['ck'] : '';
    $k = ($list === 'ordered' ? 'o' : 'a') . $id . '|' . $ck;   // one Order now / Buy later line and one Ordered line per product (and per customer)
    if (isset($seen[$k])) { if ($list === 'ordered') $out[$seen[$k]]['qty'] += $q; continue; }
    $seen[$k] = count($out);
    $auto = $r[4] ?? false; $sto = $r[5] ?? false;
    $out[] = ['id' => $id, 'list' => $list, 'qty' => $q, 'auto' => $auto === true || strtoupper((string) $auto) === 'TRUE',
      'sto' => $sto === true || strtoupper((string) $sto) === 'TRUE', 'date' => (string) ($r[6] ?? ''), 'ck' => $ck, 'cust' => $cust];
  }
  return $out;
}

// ---------- Material for a customer (Dec 30) ----------
// An order line can be for a customer's job (picked from the calendar, or a name typed by hand). That
// material is never van stock: when it comes it is kept under the customer's name, and once the job's day
// has passed it counts as used by itself (with Undo). Leftovers go to van stock with one tap.
/** Cleans a customer tag {name, day, ev}; ck = its key (calendar entry id, else the name). null = for the van. */
function van_cust_of($c): ?array {
  if (!is_array($c)) return null;
  $name = van_text((string) ($c['name'] ?? ''), 60); $ev = preg_replace('/[^A-Za-z0-9_@.-]/', '', (string) ($c['ev'] ?? ''));
  $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($c['day'] ?? '')) ? (string) $c['day'] : '';
  if ($name === '' && $ev === '') return null;
  $ck = preg_match('/^[en]:/', (string) ($c['ck'] ?? '')) ? mb_substr((string) $c['ck'], 0, 130) : ($ev !== '' ? 'e:' . substr($ev, 0, 120) : 'n:' . mb_strtolower($name));
  return ['name' => $name !== '' ? $name : 'Customer', 'day' => $ev !== '' ? $day : '', 'ev' => substr($ev, 0, 120), 'ck' => $ck];
}
/** Kept material and its used record: {mat: [{id,q,cust,got}], used: [{uid,id,q,cust,at,how}]} */
function van_cust_get(): array { $d = van_read('van-cust.json'); return ['mat' => array_values((array) ($d['mat'] ?? [])), 'used' => array_values((array) ($d['used'] ?? []))]; }
function van_cust_put(array $d): void {
  $d['mat'] = array_values(array_filter($d['mat'], fn($m) => ($m['q'] ?? 0) > 0));
  $cut = date('Y-m-d', strtotime('-60 days'));
  $d['used'] = array_slice(array_values(array_filter($d['used'], fn($u) => ($u['q'] ?? 0) > 0 && substr((string) ($u['at'] ?? ''), 0, 10) >= $cut)), -400);
  van_write('van-cust.json', $d);
}
function van_cust_add(array &$cd, string $id, int $q, array $cust): void {
  foreach ($cd['mat'] as &$m) if ($m['id'] === $id && $m['cust']['ck'] === $cust['ck']) { $m['q'] += $q; $m['got'] = date('Y-m-d'); return; }
  unset($m);
  $cd['mat'][] = ['id' => $id, 'q' => $q, 'cust' => $cust, 'got' => date('Y-m-d')];
}
/** Takes up to $q of a customer's kept material off (for Undo of Received); returns how many came off. */
function van_cust_take(array &$cd, string $id, int $q, string $ck): int {
  foreach ($cd['mat'] as &$m) if ($m['id'] === $id && $m['cust']['ck'] === $ck) { $t = min($q, (int) $m['q']); $m['q'] -= $t; return $t; }
  return 0;
}
/** A calendar entry as the job: its day now, or gone when deleted, cancelled or moved away. Cached 10 minutes. */
function van_cust_event(string $ev): array {
  static $cache = null;
  if ($cache === null) { $cache = van_read('van-cust-ev.json'); }
  if (isset($cache[$ev]) && ($cache[$ev]['t'] ?? 0) > time() - 600) return $cache[$ev];
  if (bk_mock()) { $mk = van_read('van-mock-events.json'); $id = $ev; $r = ['day' => '', 'gone' => true];
    for ($hop = 0; $hop < 4; $hop++) { $e = null; foreach ((array) ($mk['events'] ?? []) as $x) if (($x['id'] ?? '') === $id) $e = $x;
      if ($e && !empty($e['movedTo'])) { $id = $e['movedTo']; continue; }
      $r = $e ? ['day' => $e['day'], 'gone' => !empty($e['gone']), 'ev' => $id] : ['day' => '', 'gone' => true]; break; } }
  else {
    try {
      $id = $ev;
      for ($hop = 0; $hop < 4; $hop++) {   // a rescheduled booking: the old entry points to the new one
        $e = bk_api('GET', 'https://www.googleapis.com/calendar/v3/calendars/' . rawurlencode(BK_CALENDAR_ID) . '/events/' . rawurlencode($id) . '?timeZone=' . rawurlencode(BK_TZ));
        $p = $e['extendedProperties']['private'] ?? [];
        if (($p['bkStatus'] ?? '') === 'moved' && !empty($p['bkMovedTo'])) { $id = (string) $p['bkMovedTo']; continue; }
        break;
      }
      $sum = (string) ($e['summary'] ?? '');
      $gone = ($e['status'] ?? '') === 'cancelled' || in_array($p['bkStatus'] ?? '', ['moved', 'declined'], true) || preg_match('/^(CANCELL?ED\b|MOVED\s*(→|:))/iu', $sum);
      $st = $e['start']['dateTime'] ?? $e['start']['date'] ?? '';
      $r = ['day' => $st !== '' ? (new DateTimeImmutable($st, bk_tz()))->setTimezone(bk_tz())->format('Y-m-d') : '', 'gone' => (bool) $gone, 'ev' => $id];
    } catch (Throwable $x) {
      if (preg_match('/\b(404|410)\b|not ?found|deleted/i', $x->getMessage())) $r = ['day' => '', 'gone' => true];
      else return ['day' => '', 'gone' => false, 'err' => true];   // calendar not reachable now: change nothing
    }
  }
  $r['t'] = time(); $cache[$ev] = $r;
  if (count($cache) > 300) $cache = array_slice($cache, -300, null, true);
  van_write('van-cust-ev.json', $cache);
  return $r;
}
// ---------- Customer jobs (Dec 30) ----------
// A job = a customer (from the calendar, or a typed name) and what the job needs. The page works out what is
// kept for them, on order, in the van (pieces another earlier job holds are not free) and what is still to buy.
/** {ck: {cust, items: {id: qty}, t, keep}} */
function van_jobs_get(): array { return (array) (van_read('van-jobs.json')['jobs'] ?? []); }
function van_jobs_put(array $jobs): void { van_write('van-jobs.json', ['jobs' => $jobs]); }
/** Every customer with a job, order lines or kept material, and per product: need, kept, ordered, on the order, from the van, to buy. */
function van_job_alloc(array $jobs, array $lines, array $mat, array $cur): array {
  $j = [];
  $put = function (string $ck, array $cust) use (&$j) { if (!isset($j[$ck])) $j[$ck] = ['cust' => $cust, 't' => '', 'items' => []]; };
  $row = function (string $ck, string $id) use (&$j) { if (!isset($j[$ck]['items'][$id])) $j[$ck]['items'][$id] = ['need' => 0, 'kept' => 0, 'ord' => 0, 'now' => 0, 'van' => 0, 'buy' => 0]; };
  foreach ($jobs as $ck => $jb) { $put($ck, $jb['cust']); $j[$ck]['t'] = (string) ($jb['t'] ?? ''); foreach ((array) $jb['items'] as $id => $q) { $row($ck, $id); $j[$ck]['items'][$id]['need'] = (int) $q; } }
  foreach ($lines as $l) if (($l['ck'] ?? '') !== '' && $l['cust']) { $put($l['ck'], $l['cust']); $row($l['ck'], $l['id']); $j[$l['ck']]['items'][$l['id']][$l['list'] === 'ordered' ? 'ord' : 'now'] += (int) $l['qty']; }
  foreach ($mat as $m) if (($m['q'] ?? 0) > 0) { $ck = $m['cust']['ck']; $put($ck, $m['cust']); $row($ck, $m['id']); $j[$ck]['items'][$m['id']]['kept'] += (int) $m['q']; }
  uksort($j, function ($a, $b) use ($j) { $da = $j[$a]['cust']['day'] ?: '9999'; $db = $j[$b]['cust']['day'] ?: '9999'; return strcmp($da, $db) ?: strcmp($j[$a]['t'], $j[$b]['t']); });
  $pool = $cur;
  foreach ($j as $ck => &$jb) foreach ($jb['items'] as $id => &$x) {
    $x['need'] = max($x['need'], $x['kept'] + $x['ord'] + $x['now']);
    $rest = $x['need'] - $x['kept'] - $x['ord'] - $x['now'];
    $take = max(0, min($rest, (int) ($pool[$id] ?? 0)));
    $pool[$id] = (int) ($pool[$id] ?? 0) - $take; $x['van'] = $take; $x['buy'] = $rest - $take;
  }
  unset($jb, $x);
  return $j;
}
/**
 * Follows each customer's job in the calendar: a rescheduled booking takes its new entry and day, a cancelled
 * one gives its material back to van stock, and 7 days after the job day what was there counts as used.
 */
function van_cust_tick(): array {
  $cd = van_cust_get(); $lines = van_order_get(); $jobs = van_jobs_get();
  $custs = [];
  foreach ($jobs as $ck => $jb) $custs[$ck] = $jb['cust'] + ['keep' => !empty($jb['keep'])];
  foreach ($lines as $l) if (($l['ck'] ?? '') !== '' && $l['cust'] && !isset($custs[$l['ck']])) $custs[$l['ck']] = $l['cust'];
  foreach ($cd['mat'] as $m) if (($m['q'] ?? 0) > 0 && !isset($custs[$m['cust']['ck']])) $custs[$m['cust']['ck']] = $m['cust'];
  $ops = []; $cut = date('Y-m-d', strtotime('-7 days'));
  foreach (array_slice($custs, 0, 60, true) as $ck => $c) {
    $day = $c['day'] ?? '';
    if (($c['ev'] ?? '') !== '') {
      $e = van_cust_event((string) $c['ev']);
      if (!empty($e['err'])) continue;
      if (!empty($e['gone'])) { $ops[] = ['op' => 'jcancel', 'ck' => $ck, 'how' => 'auto']; continue; }
      if (($e['ev'] ?? $c['ev']) !== $c['ev'] || ($e['day'] !== '' && $e['day'] !== $day)) { $ops[] = ['op' => 'jmove', 'ck' => $ck, 'ev' => $e['ev'] ?? $c['ev'], 'day' => $e['day'] ?: $day]; $day = $e['day'] ?: $day; }
    }
    if ($day !== '' && $day < $cut && empty($c['keep'])) $ops[] = ['op' => 'jdone', 'ck' => $ck, 'how' => 'auto'];
  }
  if ($ops) { van_order_ops($ops); $GLOBALS['van_tick_ran'] = true; }
  return van_cust_get();
}
/** Coming jobs from the business calendar, today and the next two weeks, for Customer jobs and "Order for a customer". */
function van_cust_jobs(int $days = 14, int $back = 0): array {
  // $back > 0 (Customer jobs page): also earlier days, cancelled bookings (flagged) and each booking's Zoho draft id
  $tz = bk_tz(); $today = new DateTimeImmutable('today', $tz); $day = $today->modify('-' . max(0, min(31, $back)) . ' days'); $end = $today->modify('+' . max(1, min(31, $days)) . ' days'); $out = [];
  if (bk_mock()) $items = array_filter((array) (van_read('van-mock-events.json')['events'] ?? []), fn($x) => empty($x['movedTo']) && ($x['day'] ?? '') >= $day->format('Y-m-d') && ($x['day'] ?? '') < $end->format('Y-m-d'));
  else {
    $r = bk_api('GET', 'https://www.googleapis.com/calendar/v3/calendars/' . rawurlencode(BK_CALENDAR_ID) . '/events?' . http_build_query([
      'timeMin' => $day->format(DATE_RFC3339), 'timeMax' => $end->format(DATE_RFC3339), 'singleEvents' => 'true', 'orderBy' => 'startTime', 'maxResults' => 250, 'timeZone' => BK_TZ]));
    $items = [];
    foreach ($r['items'] ?? [] as $e) {
      if (($e['status'] ?? '') === 'cancelled' || in_array($e['eventType'] ?? 'default', ['birthday', 'workingLocation', 'outOfOffice', 'focusTime'], true)) continue;
      $p = $e['extendedProperties']['private'] ?? []; $sum = trim((string) ($e['summary'] ?? ''));
      if (($p['bkStatus'] ?? '') === 'moved' || preg_match('/^MOVED\s*(→|:)/iu', $sum)) continue;
      $cancelled = ($p['bkStatus'] ?? '') === 'declined' || preg_match('/^CANCELL?ED\b/iu', $sum);
      if ($cancelled && $back === 0) continue;
      $desc = html_entity_decode(strip_tags(preg_replace('#<br\s*/?>|</(p|div|li)>#i', "\n", (string) ($e['description'] ?? ''))), ENT_QUOTES, 'UTF-8');
      $get = fn($label) => preg_match('/^\s*' . $label . ':[ \t]*(.*)$/mu', $desc, $m) ? trim($m[1]) : '';
      $title = $sum;
      do { $was = $title; $title = preg_replace('/^(CANCELL?ED:|NEW:|(RETURN VISIT\s*–\s*)?(NEW|CONFIRMED):|CONFIRMED\b|RESCHEDULED:|RETURN VISIT\s*–)[\s:–-]*/iu', '', $title); } while ($title !== $was);
      $s = new DateTimeImmutable($e['start']['dateTime'] ?? $e['start']['date'], $tz); $s = $s->setTimezone($tz);
      $items[] = ['id' => (string) ($e['id'] ?? ''), 'name' => $get('Customer') ?: ($title ?: 'No title'), 'job' => $get('Customer') !== '' ? $get('Service') : '',
        'day' => $s->format('Y-m-d'), 'time' => isset($e['start']['date']) ? 'All day' : $s->format('g:i A'), 'cancelled' => $cancelled, 'invId' => (string) ($p['bkInvId'] ?? ''), 'inv' => (string) ($p['bkInv'] ?? ''),
        'ph4' => $back > 0 ? substr(preg_replace('/\D/', '', (string) (bk_event_customer($e)[1] ?? '')), -4) : ''];
    }
  }
  foreach ($items as $x) {
    if (empty($x['id']) || !empty($x['gone'])) continue;
    if (!empty($x['cancelled']) && $back === 0) continue;
    $o = ['ev' => $x['id'], 'name' => van_text((string) ($x['name'] ?? ''), 60), 'job' => van_text((string) ($x['job'] ?? ''), 60), 'day' => (string) $x['day'], 'time' => (string) ($x['time'] ?? '')];
    if ($back > 0) $o += ['cancelled' => !empty($x['cancelled']), 'invId' => (string) ($x['invId'] ?? ''), 'inv' => (string) ($x['inv'] ?? ''), 'ph4' => (string) ($x['ph4'] ?? '')];
    $out[] = $o;
  }
  return $out;
}
function van_order_put(array $lines, array $names): void {
  $now = date('Y-m-d H:i');
  $rows = [];
  foreach (array_slice($lines, 0, 600) as $l) { $c = $l['cust'] ?? null; $rows[] = [$l['id'], $names[$l['id']] ?? '', VAN_ORDER_LISTS[$l['list']], (int) $l['qty'], (bool) $l['auto'], (bool) $l['sto'], (string) ($l['date'] ?? ''), $now, $c ? $c['name'] : '', $c ? $c['day'] : '', $c ? $c['ev'] : '', $c ? $c['ck'] : '']; }
  if (bk_mock()) { $d = van_mock_get(); $d['order'] = $rows; van_mock_put($d); return; }
  $have = false;
  $r = bk_api('GET', van_url('', ['fields' => 'sheets.properties.title']));
  foreach ($r['sheets'] ?? [] as $s) if (($s['properties']['title'] ?? '') === VAN_ORDER_TAB) $have = true;
  if (!$have) {
    bk_api('POST', van_url(':batchUpdate'), ['requests' => [['addSheet' => ['properties' => ['title' => VAN_ORDER_TAB, 'gridProperties' => ['frozenRowCount' => 1]]]]]]);
  }
  if (!$have || (van_read('van-order-head.json')['v'] ?? 0) < 3) { van_write_ranges([['range' => van_q(VAN_ORDER_TAB) . '!A1:L1', 'values' => [VAN_ORDER_HEAD]]]); van_write('van-order-head.json', ['v' => 3]); }   // the heading, with the customer columns
  bk_api('POST', van_url('/values:batchClear'), ['ranges' => [van_q(VAN_ORDER_TAB) . '!A2:L1000']]);
  if ($rows) bk_api('POST', van_url('/values:batchUpdate'), ['valueInputOption' => 'RAW', 'data' => [['range' => van_q(VAN_ORDER_TAB) . '!A2:L' . (count($rows) + 1), 'values' => $rows]]]);
}

/**
 * Applies changes one product at a time (not the whole list), under a lock, so a change on the phone
 * never wipes a change made on the computer at the same time. Returns the whole list after the changes.
 */
function van_order_ops(array $ops): array {
  $lockFile = (van_dir() ?: sys_get_temp_dir()) . '/van-order.lock';
  $fh = @fopen($lockFile, 'c'); if ($fh) flock($fh, LOCK_EX);
  try {
    $load = van_load();
    $items = []; $names = [];
    foreach ($load['items'] as $it) {
      $items[$it['id']] = $it;
      $mat = in_array($it['cat'], VAN_MATERIALS, true) ? $it['cat'] : '';
      $names[$it['id']] = trim(implode(' ', array_filter([$it['size'], $mat, $it['fit']])));
    }
    $lines = van_order_get();
    $find = function (string $id, bool $ordered, string $ck = '') use (&$lines): int {
      foreach ($lines as $i => $l) if ($l['id'] === $id && (($l['list'] === 'ordered') === $ordered) && ($l['ck'] ?? '') === $ck) return $i;
      return -1;
    };
    $cd = null; $cdChanged = false;   // material kept for customers (loaded when an op needs it)
    $cdGet = function () use (&$cd) { if ($cd === null) $cd = van_cust_get(); };
    $jobs = null; $jbChanged = false; // Customer jobs: what each job needs
    $jbGet = function () use (&$jobs) { if ($jobs === null) $jobs = van_jobs_get(); };
    $stock = [];   // Received: van stock goes up
    $today = date('Y-m-d');
    $rlog = null;  // dated record of what came in by Received, shown in the product popup (no supplier is known there)
    foreach (array_slice($ops, 0, 300) as $op) {
      $id = (string) ($op['id'] ?? '');
      $q = (int) round((float) ($op['qty'] ?? 0));
      $k = (string) ($op['op'] ?? '');
      if ($id !== '' && (!preg_match('/^V\d+$/', $id) || ($k !== 'del' && $k !== 'unorder' && !isset($items[$id])))) continue;
      if ($q < 0 || $q > 100000) continue;
      // for whom: '' = the van; else a customer (picked from the calendar or typed)
      $cust = van_cust_of($op['cust'] ?? null);
      $ck = $cust ? $cust['ck'] : (preg_match('/^[en]:/', (string) ($op['ck'] ?? '')) ? mb_substr((string) $op['ck'], 0, 130) : '');
      if ($ck !== '' && !$cust) foreach ($lines as $l) if (($l['ck'] ?? '') === $ck && $l['cust']) { $cust = $l['cust']; break; }
      if ($ck !== '' && !$cust) { $jbGet(); if (isset($jobs[$ck])) $cust = $jobs[$ck]['cust']; }
      if ($ck !== '' && !$cust) { $cdGet(); foreach (array_merge($cd['mat'], $cd['used']) as $m) if ($m['cust']['ck'] === $ck) { $cust = $m['cust']; break; } }
      if ($ck !== '' && !$cust && !in_array($k, ['del', 'unorder', 'set', 'custused'], true)) continue;
      $i = $id !== '' ? $find($id, false, $ck) : -1;
      switch ($k) {
        case 'add':      // from "below required", a job setup, Van check or Add to order
          if ($q < 1) break;
          $auto = !empty($op['auto']);
          if ($i >= 0) {
            if ($auto && $lines[$i]['auto']) $lines[$i]['qty'] = $q;
            elseif ($q > $lines[$i]['qty']) { $lines[$i]['qty'] = $q; $lines[$i]['auto'] = $auto && $lines[$i]['auto']; }
          } else {
            $sto = !empty($op['sto']) && $ck === '';
            $lines[] = ['id' => $id, 'list' => $sto ? 'later' : 'now', 'qty' => $q, 'auto' => $auto && $ck === '', 'sto' => $sto, 'date' => '', 'ck' => $ck, 'cust' => $cust];
          }
          break;
        case 'merge':    // the list that was kept on one phone before: only what isn't there yet
          if ($q < 1 || $i >= 0) break;
          $later = ($op['list'] ?? '') === 'later';
          $lines[] = ['id' => $id, 'list' => $later && $ck === '' ? 'later' : 'now', 'qty' => $q, 'auto' => false, 'sto' => !empty($op['sto']) && $ck === '', 'date' => '', 'ck' => $ck, 'cust' => $cust];
          break;
        case 'set':      // typed by hand
          if ($i < 0) break;
          if ($q < 1) { array_splice($lines, $i, 1); break; }
          $lines[$i]['qty'] = $q; $lines[$i]['auto'] = false;
          break;
        case 'sync':     // an Auto line follows the shortage; 0 = back at minimum, the line goes
          if ($i < 0 || !$lines[$i]['auto']) break;
          if ($q < 1) array_splice($lines, $i, 1); else $lines[$i]['qty'] = $q;
          break;
        case 'move':     // clock = Buy later, Move to order = back
          if ($i < 0) break;
          $lines[$i]['list'] = ($op['to'] ?? '') === 'later' ? 'later' : 'now';
          if (array_key_exists('sto', $op)) $lines[$i]['sto'] = !empty($op['sto']) && $ck === '';   // Buy later by hand while storage is switched off
          break;
        case 'moveall':
          foreach ($lines as &$l) if ($l['list'] === 'later') $l['list'] = 'now';
          unset($l);
          break;
        case 'del':
          if ($i >= 0) array_splice($lines, $i, 1);
          break;
        case 'clear':    // Clear list: only Order now; Buy later and Ordered stay
          $lines = array_values(array_filter($lines, fn($l) => $l['list'] !== 'now'));
          break;
        case 'ordered':  // Mark as ordered: the Order now lines (with the numbers that were in the message) wait for the goods
          if ($i < 0 || $lines[$i]['list'] !== 'now' || $q < 1) break;
          array_splice($lines, $i, 1);
          $o = $find($id, true, $ck);
          if ($o >= 0) { $lines[$o]['qty'] += $q; $lines[$o]['date'] = $today; }
          else $lines[] = ['id' => $id, 'list' => 'ordered', 'qty' => $q, 'auto' => false, 'sto' => false, 'date' => $today, 'ck' => $ck, 'cust' => $cust];
          break;
        case 'recv':     // Received (all or part): van stock goes up (a customer's: kept under their name), the rest keeps waiting
          $o = $find($id, true, $ck);
          if ($o < 0 || $q < 1) break;
          $q = min($q, $lines[$o]['qty']);
          if ($rlog === null) $rlog = van_read('van-recv-log.json');
          $rlog[] = ['d' => $today, 't' => date('Y-m-d H:i'), 'id' => $id, 'q' => $q, 'od' => (string) ($lines[$o]['date'] ?? '')] + ($ck !== '' ? ['c' => $cust['name']] : []);
          $lines[$o]['qty'] -= $q;
          if ($lines[$o]['qty'] < 1) array_splice($lines, $o, 1);
          if ($ck !== '') { $cdGet(); van_cust_add($cd, $id, $q, $cust); $cdChanged = true; }
          else $stock[$id] = ($stock[$id] ?? 0) + $q;
          break;
        case 'unorder':  // not coming after all
          $o = $find($id, true, $ck);
          if ($o >= 0) array_splice($lines, $o, 1);
          break;
        case 'ordtovan': // taken off a customer's job (Dec 31): what was ordered for them still comes, now for van stock
          if ($ck === '') break;
          $o = $find($id, true, $ck);
          if ($o < 0) break;
          $oq = (int) $lines[$o]['qty']; $od = (string) ($lines[$o]['date'] ?? '');
          array_splice($lines, $o, 1);
          $v = $find($id, true, '');
          if ($v >= 0) $lines[$v]['qty'] += $oq;
          else $lines[] = ['id' => $id, 'list' => 'ordered', 'qty' => $oq, 'auto' => false, 'sto' => false, 'date' => $od, 'ck' => '', 'cust' => null];
          break;
        case 'unrecv':   // Undo of Received: van stock back down, the pieces wait as Ordered again
          if ($q < 1) break;
          if ($rlog === null) $rlog = van_read('van-recv-log.json');
          for ($r = count($rlog) - 1; $r >= 0; $r--) if (($rlog[$r]['id'] ?? '') === $id && (int) ($rlog[$r]['q'] ?? 0) === $q) { array_splice($rlog, $r, 1); break; }
          if ($ck !== '') { $cdGet(); $q = van_cust_take($cd, $id, $q, $ck); $cdChanged = true; if ($q < 1) break; }
          $o = $find($id, true, $ck);
          if ($o >= 0) $lines[$o]['qty'] += $q;
          else $lines[] = ['id' => $id, 'list' => 'ordered', 'qty' => $q, 'auto' => false, 'sto' => false, 'date' => (string) ($op['date'] ?? $today), 'ck' => $ck, 'cust' => $cust];
          if ($ck === '') $stock[$id] = ($stock[$id] ?? 0) - $q;
          break;
        case 'reorder':  // not on the bill: put it back on Order now (same number), off Ordered
          $o = $find($id, true, $ck);
          if ($o < 0) break;
          $oq = $lines[$o]['qty'];
          array_splice($lines, $o, 1);
          $i = $find($id, false, $ck);
          if ($i >= 0) { $lines[$i]['list'] = 'now'; if ($oq > $lines[$i]['qty']) { $lines[$i]['qty'] = $oq; $lines[$i]['auto'] = false; } }
          else $lines[] = ['id' => $id, 'list' => 'now', 'qty' => $oq, 'auto' => false, 'sto' => false, 'date' => '', 'ck' => $ck, 'cust' => $cust];
          break;
        case 'jneed':    // Customer jobs: how many of a product this job needs (0 = off the job)
          if ($ck === '' || !$cust || $id === '') break;
          $jbGet();
          if (!isset($jobs[$ck])) $jobs[$ck] = ['cust' => $cust, 'items' => [], 't' => date('Y-m-d H:i:s')];
          if (!empty($op['cust'])) $jobs[$ck]['cust'] = $cust;
          if ($q > 0) $jobs[$ck]['items'][$id] = $q; else unset($jobs[$ck]['items'][$id]);
          $jbChanged = true;
          break;
        case 'jmove':    // the booking moved: new calendar entry and day, same job
          if ($ck === '') break;
          $nev = preg_replace('/[^A-Za-z0-9_@.-]/', '', (string) ($op['ev'] ?? '')); $nday = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($op['day'] ?? '')) ? (string) $op['day'] : '';
          $mv = function (array $c) use ($nev, $nday) { if ($nev !== '') $c['ev'] = $nev; if ($nday !== '') $c['day'] = $nday; return $c; };
          $jbGet(); $cdGet();
          if (isset($jobs[$ck])) { $jobs[$ck]['cust'] = $mv($jobs[$ck]['cust']); $jbChanged = true; }
          foreach ($lines as &$l) if (($l['ck'] ?? '') === $ck && $l['cust']) $l['cust'] = $mv($l['cust']);
          unset($l);
          foreach ($cd['mat'] as &$m) if ($m['cust']['ck'] === $ck) { $m['cust'] = $mv($m['cust']); $cdChanged = true; }
          unset($m);
          break;
        case 'jdone':    // the job is done: what was there is used (kept first, then van pieces); leftovers go into van stock
        case 'jcancel':  // the job is off: everything kept for it goes into van stock
          if ($ck === '') break;
          $cdGet(); $jbGet();
          $curNow = []; foreach ($items as $iid => $it) $curNow[$iid] = (int) ($it['cur'] ?? 0) + ($stock[$iid] ?? 0);
          $al = van_job_alloc($jobs, $lines, $cd['mat'], $curNow);
          $J = $al[$ck] ?? null;
          if (!$J && !isset($jobs[$ck])) break;
          $batch = bin2hex(random_bytes(4)); $at = date('Y-m-d H:i');
          $how = $k === 'jcancel' ? 'cancel' : (($op['how'] ?? '') === 'auto' ? 'auto' : 'hand');
          $cust0 = $J ? $J['cust'] : $jobs[$ck]['cust'];
          $usedIn = (array) ($op['used'] ?? []);
          $cd['used'][] = ['uid' => bin2hex(random_bytes(4)), 'batch' => $batch, 'kind' => 'job', 'id' => '', 'q' => 1, 'cust' => $cust0, 'at' => $at, 'how' => $how, 'job' => $jobs[$ck] ?? null];
          $rec = function (string $kind, string $iid, int $n) use (&$cd, $batch, $cust0, $at, $how) { $cd['used'][] = ['uid' => bin2hex(random_bytes(4)), 'batch' => $batch, 'kind' => $kind, 'id' => $iid, 'q' => $n, 'cust' => $cust0, 'at' => $at, 'how' => $how]; };
          if ($J) foreach ($J['items'] as $iid => $x) {
            if (!isset($items[$iid])) continue;
            $u = $k === 'jcancel' ? 0 : (isset($usedIn[$iid]) ? max(0, (int) $usedIn[$iid]) : $x['kept'] + $x['van']);
            $fromMat = min($u, $x['kept']); $fromVan = min($u - $fromMat, $x['van']); $back = $x['kept'] - $fromMat;
            if ($fromMat > 0) { van_cust_take($cd, $iid, $fromMat, $ck); $rec('mat', $iid, $fromMat); }
            if ($fromVan > 0) { $stock[$iid] = ($stock[$iid] ?? 0) - $fromVan; $rec('van', $iid, $fromVan); }
            if ($back > 0) { van_cust_take($cd, $iid, $back, $ck); $stock[$iid] = ($stock[$iid] ?? 0) + $back; $rec('back', $iid, $back); }
          }
          // its order lines: not ordered yet = not needed any more; ordered and coming = for the van
          $keepLines = [];
          foreach ($lines as $l) {
            if (($l['ck'] ?? '') !== $ck) { $keepLines[] = $l; continue; }
            if ($l['list'] !== 'ordered') continue;
            $merged = false;
            foreach ($keepLines as &$kl) if ($kl['id'] === $l['id'] && $kl['list'] === 'ordered' && ($kl['ck'] ?? '') === '') { $kl['qty'] += $l['qty']; $merged = true; break; }
            unset($kl);
            if (!$merged) $keepLines[] = ['id' => $l['id'], 'list' => 'ordered', 'qty' => $l['qty'], 'auto' => false, 'sto' => false, 'date' => $l['date'], 'ck' => '', 'cust' => null];
          }
          $lines = $keepLines;
          unset($jobs[$ck]); $jbChanged = true; $cdChanged = true;
          break;
        case 'jundo':    // Undo of a job done / cancelled: material, van stock and the job's list back as they were
          $b = preg_replace('/[^a-f0-9]/', '', (string) ($op['batch'] ?? ''));
          if ($b === '') break;
          $cdGet(); $jbGet();
          foreach ($cd['used'] as &$u) if (($u['batch'] ?? '') === $b && $u['q'] > 0) {
            $c = $u['cust']; $uck = $c['ck'];
            if ($u['kind'] === 'job') { $jobs[$uck] = ($u['job'] ?: ['cust' => $c, 'items' => [], 't' => date('Y-m-d H:i:s')]); $jobs[$uck]['cust'] = $c; $jobs[$uck]['keep'] = 1; $jbChanged = true; }
            elseif ($u['kind'] === 'mat') van_cust_add($cd, $u['id'], (int) $u['q'], $c);
            elseif ($u['kind'] === 'van') $stock[$u['id']] = ($stock[$u['id']] ?? 0) + (int) $u['q'];
            elseif ($u['kind'] === 'back') { van_cust_add($cd, $u['id'], (int) $u['q'], $c); $stock[$u['id']] = ($stock[$u['id']] ?? 0) - (int) $u['q']; }
            $u['q'] = 0; $cdChanged = true;
          }
          unset($u);
          break;
        case 'custback': // a customer's leftover goes into van stock
          if ($ck === '' || $q < 1) break;
          $cdGet(); $t = van_cust_take($cd, $id, $q, $ck);
          if ($t > 0) { $stock[$id] = ($stock[$id] ?? 0) + $t; $cdChanged = true; }
          break;
        case 'custused': // marked used by hand (a job with no booking, or done early)
          if ($ck === '') break;
          $cdGet();
          foreach ($cd['mat'] as &$m) if ($m['cust']['ck'] === $ck && ($id === '' || $m['id'] === $id) && $m['q'] > 0) {
            $cd['used'][] = ['uid' => bin2hex(random_bytes(4)), 'id' => $m['id'], 'q' => (int) $m['q'], 'cust' => $m['cust'], 'at' => date('Y-m-d H:i'), 'how' => 'hand'];
            $m['q'] = 0; $cdChanged = true;
          }
          unset($m);
          break;
        case 'custundo': // Undo of "used": back to the customer's kept material
        case 'custleft': // some was left after the job: that many go into van stock
          $uid = preg_replace('/[^a-f0-9]/', '', (string) ($op['uid'] ?? ''));
          if ($uid === '') break;
          $cdGet();
          foreach ($cd['used'] as &$u) if ($u['uid'] === $uid && $u['q'] > 0) {
            $t = $k === 'custundo' ? (int) $u['q'] : min($q, (int) $u['q']);
            if ($t < 1) break;
            $u['q'] -= $t; $cdChanged = true;
            if ($k === 'custundo') { $c = $u['cust']; if ($c['ev'] !== '' && $c['day'] !== '' && $c['day'] < $today) $c['keep'] = 1; van_cust_add($cd, $u['id'], $t, $c); }
            else $stock[$u['id']] = ($stock[$u['id']] ?? 0) + $t;
          }
          unset($u);
          break;
      }
    }
    $lines = array_values(array_filter($lines, fn($l) => isset($items[$l['id']])));
    van_order_put($lines, $names);
    if ($rlog !== null) van_write('van-recv-log.json', array_slice(array_values($rlog), -3000));
    if ($cdChanged) van_cust_put($cd);
    if ($jbChanged) van_jobs_put($jobs);
    // van stock for Received / Undo, all products in one write
    $data = [];
    foreach ($stock as $id => $q) {
      if (!$q) continue;
      $it = $items[$id]; $new = max(0, (int) ($it['cur'] ?? 0) + $q);
      if (bk_mock()) { $d = van_mock_get(); $d['items'][$it['row'] - 2][VC_CUR] = $new; if ($new > 0) $d['items'][$it['row'] - 2][VC_ON] = true; van_mock_put($d); continue; }
      $data[] = ['range' => van_q(VAN_TAB) . '!F' . $it['row'], 'values' => [[$new]]];
      if ($new > 0) $data[] = ['range' => van_q(VAN_TAB) . '!L' . $it['row'], 'values' => [[true]]];
    }
    if ($data) van_write_ranges($data);
    return $lines;
  } finally { if ($fh) { flock($fh, LOCK_UN); fclose($fh); } }
}

/** A bill added to the van: what was waiting as "Ordered" for those products is now here (no stock added twice). */
/**
 * A bill's pieces against what waits as Ordered: a customer's ordered pieces come first (earliest job first) and
 * are kept under that customer's name, never van stock; then the van's own. Returns id => pieces kept for customers.
 */
function van_order_bill_received(array $qtyById): array {
  $lockFile = (van_dir() ?: sys_get_temp_dir()) . '/van-order.lock';
  $fh = @fopen($lockFile, 'c'); if ($fh) flock($fh, LOCK_EX);
  try {
    $lines = van_order_get(); $changed = false; $left = $qtyById; $forCust = []; $cd = null;
    $idx = array_keys($lines);
    usort($idx, function ($a, $b) use ($lines) {   // customers first, the earliest job first
      $ca = $lines[$a]['ck'] !== '' ? 0 : 1; $cb = $lines[$b]['ck'] !== '' ? 0 : 1;
      if ($ca !== $cb) return $ca - $cb;
      return strcmp(($lines[$a]['cust']['day'] ?? '') ?: '9999', ($lines[$b]['cust']['day'] ?? '') ?: '9999');
    });
    foreach ($idx as $i) {
      $l = &$lines[$i];
      if ($l['list'] !== 'ordered' || empty($left[$l['id']])) { unset($l); continue; }
      $take = min($l['qty'], $left[$l['id']]);
      $l['qty'] -= $take; $left[$l['id']] -= $take; $changed = true;
      if ($l['ck'] !== '') {
        if ($cd === null) $cd = van_cust_get();
        van_cust_add($cd, $l['id'], $take, $l['cust']);
        $forCust[$l['id']] = ($forCust[$l['id']] ?? 0) + $take;
      }
      unset($l);
    }
    if ($cd !== null) van_cust_put($cd);
    if (!$changed) return [];
    $lines = array_values(array_filter($lines, fn($l) => $l['qty'] > 0));
    $names = [];
    foreach (van_load()['items'] as $it) { $mat = in_array($it['cat'], VAN_MATERIALS, true) ? $it['cat'] : ''; $names[$it['id']] = trim(implode(' ', array_filter([$it['size'], $mat, $it['fit']]))); }
    van_order_put($lines, $names);
    return $forCust;
  } finally { if ($fh) { flock($fh, LOCK_UN); fclose($fh); } }
}


// ---------- Reading a bill photo with Google Cloud Vision (Dec 29) ----------
// Same robot account as the sheet, its own token for Vision only. Asked only when he scans a bill,
// at most VAN_VISION_CAP times a month (Google gives 1,000 a month free). When Vision is not on yet,
// the page reads the bill on the phone as before.
const VAN_VISION_CAP = 900;
function van_vision_token(): string {
  static $t = null; if ($t) return $t;
  $k = bk_load_key(); if (!$k) throw new RuntimeException('Service account key file not found');
  $now = time(); $aud = $k['token_uri'] ?? 'https://oauth2.googleapis.com/token';
  $jwt = bk_b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . bk_b64url(json_encode(['iss' => $k['client_email'], 'scope' => 'https://www.googleapis.com/auth/cloud-vision', 'aud' => $aud, 'iat' => $now, 'exp' => $now + 3600]));
  if (!openssl_sign($jwt, $sig, $k['private_key'], 'sha256WithRSAEncryption')) throw new RuntimeException('Could not sign token');
  $r = bk_http('POST', $aud, http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt . '.' . bk_b64url($sig)]), ['Content-Type: application/x-www-form-urlencoded']);
  if (empty($r['access_token'])) throw new RuntimeException('Google did not return a token');
  return $t = $r['access_token'];
}
/** Lines of the receipt, left to right, built from where each letter sits (Vision gives the columns apart,
 *  and on a receipt it can join or split words wrongly, so spaces come from the real gaps). */
function van_vision_lines(array $resp): string {
  // A photo taken sideways or upside down: turn every point so the text reads left to right.
  // The way each word reads (its first to second corner) gives the turn.
  $sx = 0.0; $sy = 0.0;
  foreach (($resp['fullTextAnnotation']['pages'] ?? []) as $pg) foreach (($pg['blocks'] ?? []) as $bl) foreach (($bl['paragraphs'] ?? []) as $pa) foreach (($pa['words'] ?? []) as $w) {
    $v = $w['boundingBox']['vertices'] ?? [];
    if (count($v) < 2) continue;
    $dx = (float) ($v[1]['x'] ?? 0) - (float) ($v[0]['x'] ?? 0); $dy = (float) ($v[1]['y'] ?? 0) - (float) ($v[0]['y'] ?? 0);
    $l = sqrt($dx * $dx + $dy * $dy); if ($l < 1) continue;
    $sx += $dx / $l; $sy += $dy / $l;
  }
  $l = sqrt($sx * $sx + $sy * $sy);
  [$cx, $cy] = $l > 0 ? [$sx / $l, $sy / $l] : [1.0, 0.0];   // reading direction
  $turn = fn(array $p) => [((float) ($p['x'] ?? 0)) * $cx + ((float) ($p['y'] ?? 0)) * $cy, -((float) ($p['x'] ?? 0)) * $cy + ((float) ($p['y'] ?? 0)) * $cx];
  $ch = []; $seen = []; $wn = 0;
  foreach (($resp['fullTextAnnotation']['pages'] ?? []) as $pg) foreach (($pg['blocks'] ?? []) as $bl) foreach (($bl['paragraphs'] ?? []) as $pa) foreach (($pa['words'] ?? []) as $w) {
    $syms = $w['symbols'] ?? []; $wv = $w['boundingBox']['vertices'] ?? [];
    $wt = implode('', array_map(fn($sy) => (string) ($sy['text'] ?? ''), $syms));
    if (count($wv) >= 4) {
      $tp = array_map($turn, $wv); $bx = [min(array_column($tp, 0)), max(array_column($tp, 0)), min(array_column($tp, 1)), max(array_column($tp, 1))];
      foreach ($seen as $o) {
        if ($o[0] !== $wt) continue;
        $ix = min($bx[1], $o[1][1]) - max($bx[0], $o[1][0]); $iy = min($bx[3], $o[1][3]) - max($bx[2], $o[1][2]);
        if ($ix > 0 && $iy > 0 && $ix * $iy > 0.5 * min(($bx[1] - $bx[0]) * ($bx[3] - $bx[2]), ($o[1][1] - $o[1][0]) * ($o[1][3] - $o[1][2]))) continue 2;   // the same word read twice
      }
      $seen[] = [$wt, $bx];
    }
    $wn++;
    foreach ($syms as $k => $sy) {
      $t = (string) ($sy['text'] ?? ''); if ($t === '') continue;
      $v = $sy['boundingBox']['vertices'] ?? [];
      if (count($v) < 4) {   // no box for the letter: share out the word's box
        if (count($wv) < 4) continue;
        $tp = array_map($turn, $wv); $xs = array_column($tp, 0); $ys = array_column($tp, 1);
        $n = max(1, count($syms)); $wd = (max($xs) - min($xs)) / $n;
        $ch[] = ['w' => $wn, 'end' => $k === count($syms) - 1, 't' => $t, 'x0' => min($xs) + $k * $wd, 'x1' => min($xs) + ($k + 1) * $wd, 'y' => (min($ys) + max($ys)) / 2, 'h' => max(1, max($ys) - min($ys))];
        continue;
      }
      $tp = array_map($turn, $v);
      $xs = array_column($tp, 0); $ys = array_column($tp, 1);
      $ch[] = ['w' => $wn, 'end' => $k === count($syms) - 1, 't' => $t, 'x0' => min($xs), 'x1' => max($xs), 'y' => (min($ys) + max($ys)) / 2, 'h' => max(1, max($ys) - min($ys))];
    }
  }
  if (!$ch) return (string) ($resp['fullTextAnnotation']['text'] ?? '');
  $hs = array_column($ch, 'h'); sort($hs); $mh = $hs[intdiv(count($hs), 2)];
  // Lines are followed from left to right, each letter joining the line whose last letter sits at its
  // height. A photo taken at an angle makes a line run a little up or down across the page; following
  // it letter by letter keeps the price at the right end on its own line, not on the line above.
  usort($ch, fn($a, $b) => $a['x0'] <=> $b['x0']);
  $rows = [];
  foreach ($ch as $c) {
    $best = -1; $bd = $mh * 0.5;
    foreach ($rows as $i => $r) {
      $d = abs($c['y'] - $r['ly']);
      if ($r['lx'] > $c['x0'] + $mh * 0.3) $d = abs($c['y'] - $r['y']);   // letters over each other (a word read twice): compare with the line
      if ($d < $bd) { $bd = $d; $best = $i; }
    }
    if ($best < 0) { $rows[] = ['y' => $c['y'], 'ly' => $c['y'], 'lx' => $c['x1'], 'n' => 1, 'c' => [$c]]; continue; }
    $r = &$rows[$best];
    $r['c'][] = $c; $r['n']++; $r['y'] = ($r['y'] * ($r['n'] - 1) + $c['y']) / $r['n']; $r['ly'] = $c['y']; $r['lx'] = max($r['lx'], $c['x1']);
    unset($r);
  }
  usort($rows, fn($a, $b) => $a['c'][0]['y'] <=> $b['c'][0]['y']);
  $out = [];
  foreach ($rows as $r) {
    usort($r['c'], fn($a, $b) => $a['x0'] <=> $b['x0']);
    $line = ''; $prev = null; $pw = null;
    foreach ($r['c'] as $c) {
      // a space where Vision ends a word and there is a gap, or anywhere there is a wide gap
      if ($prev !== null && ($c['x0'] - $prev > $mh * 0.33 || ($pw !== $c['w'] && $c['x0'] - $prev > $mh * 0.1))) $line .= ' ';
      $line .= $c['t']; $prev = $prev === null ? $c['x1'] : max($prev, $c['x1']); $pw = $c['w'];
    }
    $out[] = $line;
  }
  return implode("\n", $out);
}
/** ['ok' => true, 'text' => ...] or ['ok' => false, 'why' => 'off'|'billing'|'cap'|'error', 'msg' => plain words] */
function van_vision_read(string $dataUrl): array {
  if (!preg_match('#^data:image/jpeg;base64,#', $dataUrl)) return ['ok' => false, 'why' => 'error', 'msg' => 'Not a photo'];
  $b64 = substr($dataUrl, 23);
  if (strlen($b64) > 6 * 1024 * 1024) return ['ok' => false, 'why' => 'error', 'msg' => 'Photo too big'];
  $cnt = van_read('van-vision-count.json'); $m = date('Y-m');
  if (($cnt[$m] ?? 0) >= VAN_VISION_CAP) return ['ok' => false, 'why' => 'cap', 'msg' => 'The Google reader was used ' . VAN_VISION_CAP . ' times this month (free limit kept). The phone reads this bill instead.'];
  if (bk_mock()) {
    $f = getenv('VAN_MOCK_VISION');
    if (!$f || !is_readable($f)) return ['ok' => false, 'why' => 'off', 'msg' => 'The Google reader is not switched on yet. The phone reads the bill instead.'];
    if (str_ends_with($f, '.txt')) { $txt = (string) file_get_contents($f); $cnt[$m] = ($cnt[$m] ?? 0) + 1; return ['ok' => true, 'text' => $txt, 'used' => $cnt[$m], 'cap' => VAN_VISION_CAP]; }
    $resp = json_decode((string) file_get_contents($f), true)['responses'][0] ?? [];
  } else {
    try {
      $r = bk_http('POST', 'https://vision.googleapis.com/v1/images:annotate', json_encode(['requests' => [['image' => ['content' => $b64], 'features' => [['type' => 'DOCUMENT_TEXT_DETECTION']], 'imageContext' => ['languageHints' => ['en']]]]]), ['Content-Type: application/json', 'Authorization: Bearer ' . van_vision_token()]);
    } catch (Throwable $e) {
      $msg = $e->getMessage(); van_log('vision: ' . $msg);
      if (preg_match('/has not been used|is disabled|SERVICE_DISABLED|accessNotConfigured/i', $msg)) return ['ok' => false, 'why' => 'off', 'msg' => 'The Google reader is not switched on yet. The phone reads the bill instead.'];
      if (preg_match('/billing/i', $msg)) return ['ok' => false, 'why' => 'billing', 'msg' => 'The Google reader needs billing turned on in Google Cloud. The phone reads the bill instead.'];
      return ['ok' => false, 'why' => 'error', 'msg' => 'The Google reader did not answer. The phone reads the bill instead.'];
    }
    $resp = $r['responses'][0] ?? [];
    if (!empty($resp['error']['message'])) { van_log('vision: ' . $resp['error']['message']); return ['ok' => false, 'why' => 'error', 'msg' => 'The Google reader could not read this photo. The phone reads it instead.']; }
  }
  $cnt[$m] = ($cnt[$m] ?? 0) + 1;
  $cnt = array_slice($cnt, -6, null, true); van_write('van-vision-count.json', $cnt);
  return ['ok' => true, 'text' => van_vision_lines($resp), 'used' => $cnt[$m], 'cap' => VAN_VISION_CAP];
}
