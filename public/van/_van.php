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
const VAN_SMS_TO       = BK_OWNER_SMS;      // login codes go to this phone only
const VAN_COOKIE       = 'fpe_van';
const VAN_DEVICE_DAYS  = 90;                // phone stays logged in this long after its last use
const VAN_CODE_MINUTES = 10;
const VAN_CODES_PER_HOUR = 5;
const VAN_MAX_FAILS    = 5;                 // wrong codes in 15 minutes = locked for 15 minutes
const VAN_FAIL_WINDOW  = 15 * 60;

// Columns in "Van Stock" (A..N)
const VC_CAT = 0, VC_SIZE = 1, VC_FIT = 2, VC_PHOTO = 3, VC_MIN = 4, VC_CUR = 5, VC_BUY = 6,
      VC_MUST = 7, VC_NOTES = 8, VC_ON = 11, VC_PRICE = 12, VC_ID = 13;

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
  if (bk_mock()) { $d = van_mock_get(); return [$d['items'], $d['setups'], $d['setupItems']]; }
  $ranges = [van_q(VAN_TAB) . '!A2:N', van_q(VAN_SETUPS_TAB) . '!A2:B', van_q(VAN_SETUP_ITEMS) . '!A2:C'];
  $r = bk_api('GET', van_url('/values:batchGet') . '?' . implode('&', array_map(fn($x) => 'ranges=' . rawurlencode($x), $ranges))
    . '&valueRenderOption=UNFORMATTED_VALUE');
  $v = $r['valueRanges'] ?? [];
  return [$v[0]['values'] ?? [], $v[1]['values'] ?? [], $v[2]['values'] ?? []];
}

/** Writes several ranges at once: [['range' => "'Van Stock'!F5", 'values' => [[3]]], ...] */
function van_write_ranges(array $data): void {
  if (!$data) return;
  bk_api('POST', van_url('/values:batchUpdate'), ['valueInputOption' => 'USER_ENTERED', 'data' => $data]);
}

function van_num($v): ?float {
  if ($v === '' || $v === null) return null;
  return is_numeric($v) ? (float) $v : null;
}

/** Photo key: one photo per fitting type (category + fitting), shared by every size. */
function van_photo_key(string $cat, string $fit): string {
  $s = strtolower(trim($cat) . '-' . trim($fit));
  $s = str_replace(['°', '"', '×'], ['deg', 'in', 'x'], $s);
  return trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
}
function van_has_photo(string $key): bool {
  $d = van_photo_dir();
  return $d && is_readable("$d/$key-t.jpg");
}

/** Everything the app needs, read fresh from the sheet. Rows with no ID get one. */
function van_load(): array {
  [$rows, $setRows, $siRows] = van_sheet_rows();
  $items = []; $ids = []; $missing = [];
  $maxId = 0;
  foreach ($rows as $r) if (preg_match('/^V(\d+)$/', (string) ($r[VC_ID] ?? ''), $m)) $maxId = max($maxId, (int) $m[1]);
  foreach ($rows as $i => $r) {
    $fit = trim((string) ($r[VC_FIT] ?? ''));
    if ($fit === '') continue;
    $row = $i + 2;
    $id = trim((string) ($r[VC_ID] ?? ''));
    if ($id === '' || isset($ids[$id])) { $id = sprintf('V%03d', ++$maxId); $missing[] = ['range' => van_q(VAN_TAB) . "!N$row", 'values' => [[$id]]]; }
    $ids[$id] = true;
    $cat = trim((string) ($r[VC_CAT] ?? ''));
    $key = van_photo_key($cat, $fit);
    $on = $r[VC_ON] ?? false;
    $items[] = [
      'id' => $id, 'row' => $row, 'cat' => $cat, 'size' => trim((string) ($r[VC_SIZE] ?? '')), 'fit' => $fit,
      'min' => van_num($r[VC_MIN] ?? ''), 'cur' => van_num($r[VC_CUR] ?? ''),
      'on' => $on === true || strtoupper((string) $on) === 'TRUE',
      'price' => van_num($r[VC_PRICE] ?? ''), 'notes' => trim((string) ($r[VC_NOTES] ?? '')),
      'photo' => van_has_photo($key) ? $key : '',
    ];
  }
  if ($missing) {
    if (bk_mock()) { $d = van_mock_get(); foreach ($items as $it) $d['items'][$it['row'] - 2][VC_ID] = $it['id']; van_mock_put($d); }
    else { try { van_write_ranges($missing); } catch (Throwable $e) { van_log('ID write failed: ' . $e->getMessage()); } }
  }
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
  return ['items' => $items, 'setups' => array_values($setups)];
}

/** Row number of an item ID (checks the sheet right now, so rows moved by hand are still found). */
function van_row_of(string $id): int {
  foreach (van_load()['items'] as $it) if ($it['id'] === $id) return $it['row'];
  return 0;
}

/** Changes allowed fields of one item: cur, min, on, price. */
function van_update_item(string $id, array $f): void {
  $row = van_row_of($id);
  if (!$row) throw new RuntimeException('Item not found in the sheet');
  $col = ['min' => [VC_MIN, 'E'], 'cur' => [VC_CUR, 'F'], 'on' => [VC_ON, 'L'], 'price' => [VC_PRICE, 'M']];
  $data = [];
  foreach ($f as $k => $v) {
    if (!isset($col[$k])) continue;
    if ($k === 'on') $v = $v ? true : false;
    elseif ($v === '' || $v === null) $v = '';
    else { if (!is_numeric($v) || $v < 0 || $v > 100000) throw new RuntimeException('Bad number'); $v = $k === 'price' ? round((float) $v, 2) : (int) round((float) $v); }
    if (bk_mock()) { $d = van_mock_get(); $d['items'][$row - 2][$col[$k][0]] = $v; van_mock_put($d); continue; }
    $data[] = ['range' => van_q(VAN_TAB) . '!' . $col[$k][1] . $row, 'values' => [[$v]]];
  }
  van_write_ranges($data);
}

/** Adds a product at the bottom of the list. Returns its new ID. */
function van_add_item(string $cat, string $size, string $fit, $min, $price): string {
  $cat = mb_substr(trim($cat), 0, 40); $size = mb_substr(trim($size), 0, 40); $fit = mb_substr(trim($fit), 0, 80);
  if ($cat === '' || $fit === '') throw new RuntimeException('Category and fitting are needed');
  foreach ([$cat, $size, $fit] as $t) if (preg_match('/^[=+\-@]/', $t)) throw new RuntimeException('Text cannot start with = + - or @');
  $min = ($min === '' || $min === null) ? '' : (int) $min;
  $price = ($price === '' || $price === null) ? '' : round((float) $price, 2);
  $rows = van_sheet_rows()[0];
  $max = 0; $last = 1;
  foreach ($rows as $i => $r) {
    if (trim((string) ($r[VC_FIT] ?? '')) !== '' || trim((string) ($r[VC_CAT] ?? '')) !== '') $last = $i + 2;
    if (preg_match('/^V(\d+)$/', (string) ($r[VC_ID] ?? ''), $m)) $max = max($max, (int) $m[1]);
  }
  $id = sprintf('V%03d', $max + 1);
  $row = $last + 1;
  if (bk_mock()) { $d = van_mock_get(); $d['items'][$row - 2] = [$cat, $size, $fit, 'Coming soon', $min, '', '', '', '', '', '', true, $price, $id]; van_mock_put($d); return $id; }
  van_write_ranges([
    ['range' => van_q(VAN_TAB) . "!A$row:F$row", 'values' => [[$cat, $size, $fit, 'Coming soon', $min, '']]],
    ['range' => van_q(VAN_TAB) . "!L$row:N$row", 'values' => [[true, $price, $id]]],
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
  if (bk_mock()) { $d = van_mock_get(); $d['setups'] = array_values($names); $d['setupItems'] = $items; van_mock_put($d); return; }
  bk_api('POST', van_url('/values:batchClear'), ['ranges' => [van_q(VAN_SETUPS_TAB) . '!A2:B100', van_q(VAN_SETUP_ITEMS) . '!A2:C500']]);
  $data = [];
  if ($names) $data[] = ['range' => van_q(VAN_SETUPS_TAB) . '!A2:B' . (count($names) + 1), 'values' => array_values($names)];
  if ($items) $data[] = ['range' => van_q(VAN_SETUP_ITEMS) . '!A2:C' . (count($items) + 1), 'values' => $items];
  van_write_ranges($data);
}

/** Marks the sheet's Photo column for every size of a fitting type. */
function van_mark_photo(string $key): void {
  if (bk_mock()) return;
  $data = [];
  foreach (van_load()['items'] as $it) if (van_photo_key($it['cat'], $it['fit']) === $key) $data[] = ['range' => van_q(VAN_TAB) . '!D' . $it['row'], 'values' => [['Photo added']]];
  van_write_ranges($data);
}
