<?php
// Shared code for the private page /tijori/ (owner only). No secrets and no private data in this file (the repo is public).
// The data stays in the owner's Google Sheet; the booking service account must be an Editor on it.
// Login: 6-digit code by SMS to the owner's phone. Login records live in booking-private/ (outside the website folders).

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }

require_once dirname(__DIR__) . '/api/_booking.php';

const TJ_SHEET_ID = '1bLFGXgzlyhlEK3Om2ypGwbFBp8t3FHh8zpaQ5r7j_9g';
const TJ_COOKIE = 'fpe_tijori', TJ_DEVICE_DAYS = 30, TJ_CODE_MINUTES = 10, TJ_CODES_PER_HOUR = 5, TJ_MAX_FAILS = 5, TJ_FAIL_WINDOW = 900;
const TJ_FAILS_PER_DAY = 15;   // and never more than this many wrong codes in 24 hours
const TJ_STATEMENTS = 'Statements', TJ_REVIEWS = 'Dashboard reviews', TJ_CHANGES = 'Category changes', TJ_RECURRING = 'Recurring status',
      TJ_SETTINGS = 'Dashboard settings', TJ_ADDED = 'Added expenses', TJ_NOTES = 'Transaction notes';
const TJ_HEADS = [
  TJ_REVIEWS   => ['Item', 'Status', 'Marked on'],
  TJ_CHANGES   => ['Changed on', 'Field', 'Applies to', 'Match (payee)', 'Account', 'Date', 'Description', 'Amount ($)', 'New value', 'Was', 'Applies up to (existing only)', 'Transaction key'],
  TJ_RECURRING => ['Changed on', 'Series', 'Payee', 'Status', 'Cancellation date', 'Note'],
  TJ_ADDED     => ['Id', 'Name', 'Category', 'Amount ($)', 'How often', 'First date', 'Card / account', 'Status', 'Ended on', 'Changed on'],
  TJ_NOTES     => ['Transaction key', 'Note', 'Date', 'Card / account', 'Name', 'Amount ($)', 'Changed on'],
  TJ_SETTINGS  => ['Setting', 'Value', 'Changed on'],
];

// ---------------- Private folder ----------------
function tj_dir(): ?string {
  foreach (bk_key_paths() as $p) if (@is_readable($p)) return dirname($p);
  if (bk_mock()) { $d = sys_get_temp_dir() . '/tijori-mock'; @mkdir($d, 0700, true); return $d; }
  return null;
}
function tj_auth(): array {
  $d = tj_dir(); $a = [];
  if ($d && @is_readable("$d/tijori-auth.json")) $a = (array) json_decode((string) file_get_contents("$d/tijori-auth.json"), true);
  return $a + ['devices' => [], 'codes' => [], 'sent' => [], 'fails' => []];
}
function tj_auth_save(array $a): bool {
  $d = tj_dir();
  if (!$d) return false;
  $ok = @file_put_contents("$d/tijori-auth.json", json_encode($a), LOCK_EX) !== false;
  @chmod("$d/tijori-auth.json", 0600);
  return $ok;
}
function tj_log(string $what): void {
  $d = tj_dir();
  if ($d) @file_put_contents("$d/tijori-log.txt", date('Y-m-d H:i:s') . ' ' . bk_client_ip() . ' ' . $what . "\n", FILE_APPEND | LOCK_EX);
}
/** One at a time: a second request waits for the first one. */
function tj_locked(string $name, callable $fn) {
  $d = tj_dir();
  if (!$d) throw new RuntimeException("The server's private folder can't be opened.");
  $f = fopen("$d/tijori-$name.lock", 'c');
  if (!$f || !flock($f, LOCK_EX)) throw new RuntimeException('Busy, try again.');
  try { return $fn(); } finally { flock($f, LOCK_UN); fclose($f); }
}

// ---------------- Login ----------------
function tj_set_cookie(string $tok, bool $clear = false): void {
  setcookie(TJ_COOKIE, $clear ? '' : $tok, [
    'expires' => $clear ? time() - 3600 : time() + TJ_DEVICE_DAYS * 86400,
    'path' => '/tijori/', 'secure' => !bk_mock(), 'httponly' => true, 'samesite' => 'Strict',
  ]);
}
function tj_logged_in(): bool {
  $tok = (string) ($_COOKIE[TJ_COOKIE] ?? '');
  if (strlen($tok) < 40) return false;
  return tj_locked('auth', function () use ($tok) {
    $a = tj_auth(); $was = $a; $h = hash('sha256', $tok); $now = time(); $found = false;
    foreach ($a['devices'] as $i => $d) {
      if (($d['seen'] ?? 0) < $now - TJ_DEVICE_DAYS * 86400) { unset($a['devices'][$i]); continue; }
      if (hash_equals((string) $d['hash'], $h)) {
        $found = true;
        if ($d['seen'] < $now - 3600) { $a['devices'][$i]['seen'] = $now; tj_set_cookie($tok); }
      }
    }
    $a['devices'] = array_values($a['devices']);
    if ($a !== $was) tj_auth_save($a);
    return $found;
  });
}
/** '' = open, otherwise the message to show. */
function tj_lock_message(array $a): string {
  $now = time();
  if (count(array_filter($a['fails'], fn($t) => $t > $now - 86400)) >= TJ_FAILS_PER_DAY) return 'Too many wrong codes today. Locked for 24 hours.';
  if (count(array_filter($a['fails'], fn($t) => $t > $now - TJ_FAIL_WINDOW)) >= TJ_MAX_FAILS) return 'Too many wrong codes. Locked for 15 minutes.';
  return '';
}
function tj_send_code(): string {
  return tj_locked('auth', function () {
    $a = tj_auth(); $now = time();
    if ($m = tj_lock_message($a)) return $m;
    $a['sent'] = array_values(array_filter($a['sent'], fn($t) => $t > $now - 3600));
    if (count($a['sent']) >= TJ_CODES_PER_HOUR) return 'Too many codes this hour. Try again later.';
    $code = (string) random_int(100000, 999999);
    $a['codes'] = array_slice(array_values(array_filter($a['codes'], fn($c) => $c['exp'] > $now)), -1);   // the last two codes work
    $a['codes'][] = ['hash' => password_hash($code, PASSWORD_DEFAULT), 'exp' => $now + TJ_CODE_MINUTES * 60];
    $a['sent'][] = $now;
    if (!tj_auth_save($a)) return "The login can't be saved on the server right now.";
    if (bk_mock()) { @file_put_contents(tj_dir() . '/code.txt', $code); return ''; }
    try { bk_sms(BK_OWNER_SMS, "Tijori login code: $code (valid " . TJ_CODE_MINUTES . " min). If you didn't ask for it, ignore this and don't share it."); }
    catch (Throwable $e) { tj_log('SMS failed: ' . $e->getMessage()); return "Couldn't send the SMS. Try again in a minute."; }
    tj_log('code sent');
    return '';
  });
}
function tj_verify(string $code): string {
  return tj_locked('auth', function () use ($code) {
    $a = tj_auth(); $now = time();
    if ($m = tj_lock_message($a)) return $m;
    $live = array_filter($a['codes'], fn($c) => $c['exp'] > $now);
    if (!$live) return 'The code has expired. Ask for a new one.';
    $good = false;
    if (preg_match('/^\d{6}$/', $code)) foreach ($live as $c) if (password_verify($code, (string) $c['hash'])) $good = true;
    if (!$good) {
      $a['fails'] = array_values(array_filter($a['fails'], fn($t) => $t > $now - 86400));
      $a['fails'][] = $now;
      $m = tj_lock_message($a);
      if ($m) $a['codes'] = [];
      tj_auth_save($a);
      tj_log('wrong code');
      return $m ?: 'Wrong code.';
    }
    $tok = bin2hex(random_bytes(32));
    $a['devices'][] = ['hash' => hash('sha256', $tok), 'made' => $now, 'seen' => $now, 'device' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120)];
    $a['devices'] = array_slice($a['devices'], -5);
    $a['codes'] = []; $a['fails'] = [];
    if (!tj_auth_save($a)) return "The login can't be saved on the server right now.";
    tj_set_cookie($tok);
    tj_log('logged in');
    return '';
  });
}
function tj_logout(): void {
  tj_locked('auth', function () {
    $a = tj_auth(); $h = hash('sha256', (string) ($_COOKIE[TJ_COOKIE] ?? ''));
    $a['devices'] = array_values(array_filter($a['devices'], fn($d) => !hash_equals((string) $d['hash'], $h)));
    tj_auth_save($a);
  });
  tj_set_cookie('', true);
}

// ---------------- Google Sheet ----------------
function tj_api(string $method, string $path, ?array $data = null): array {
  if (bk_mock()) return bk_http($method, getenv('TIJORI_MOCK_SHEETS') . $path, $data === null ? null : json_encode($data), ['Content-Type: application/json']);
  return bk_api($method, 'https://sheets.googleapis.com/v4/spreadsheets/' . TJ_SHEET_ID . $path, $data);
}
function tj_q(string $tab): string { return "'" . str_replace("'", "''", $tab) . "'"; }

/** Tab name => ['id', 'cols'] in the order of the sheet. */
function tj_meta(): array {
  $out = [];
  foreach (tj_api('GET', '?fields=sheets.properties')['sheets'] ?? [] as $s) {
    $p = $s['properties'];
    if (($p['sheetType'] ?? 'GRID') === 'GRID') $out[$p['title']] = ['id' => (int) ($p['sheetId'] ?? 0), 'cols' => (int) ($p['gridProperties']['columnCount'] ?? 26)];
  }
  return $out;
}
/** Ranges (A1 without the tab) of several tabs in one call: [tab => 'A1:P'] -> [tab => rows]. Dates come as sheet numbers. */
function tj_values(array $ranges): array {
  if (!$ranges) return [];
  $q = [];
  foreach ($ranges as $tab => $r) $q[] = 'ranges=' . rawurlencode(tj_q((string) $tab) . '!' . $r);
  $v = tj_api('GET', '/values:batchGet?' . implode('&', $q) . '&valueRenderOption=UNFORMATTED_VALUE&dateTimeRenderOption=SERIAL_NUMBER')['valueRanges'] ?? [];
  $out = []; $i = 0;
  foreach ($ranges as $tab => $r) $out[$tab] = $v[$i++]['values'] ?? [];
  return $out;
}
function tj_isnum($v): bool { return is_int($v) || is_float($v); }
function tj_serial_day($n): string { return gmdate('Y-m-d', (int) round((floor((float) $n) - 25569) * 86400)); }
/** A date cell, "Nov 30, 2026" or "2026-11-30" -> "2026-11-30" ('' if it can't be read). */
function tj_day($v): string {
  if (tj_isnum($v)) return $v > 20000 && $v < 90000 ? tj_serial_day($v) : '';
  $s = trim((string) $v);
  if (preg_match('/^\d{4}-\d{2}-\d{2}/', $s, $m)) return $m[0];
  if (preg_match('/^([A-Za-z]{3})[a-z]*\.?\s+(\d{1,2}),?\s+(\d{4})/', $s, $m)) {
    $i = array_search(strtolower($m[1]), ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true);
    if ($i !== false) return sprintf('%04d-%02d-%02d', $m[3], $i + 1, $m[2]);
  }
  return '';
}
function tj_str($v): string { return is_bool($v) ? ($v ? 'TRUE' : 'FALSE') : (string) $v; }

/** Everything the page needs, read fresh from the sheet. */
function tj_data(): array {
  $meta = tj_meta();
  $want = [];
  foreach ($meta as $tab => $m) $want[$tab] = 'A1:' . chr(64 + min(16, max(1, $m['cols'])));
  $all = tj_values($want);
  $c = fn($r, $i) => $r[$i] ?? '';
  $now = new DateTimeImmutable('now', bk_tz());
  $out = ['accounts' => [], 'tx' => [], 'cover' => [], 'today' => $now->format('Y-m-d'), 'sheetId' => TJ_SHEET_ID, 'info' => []];

  // Statements tab: A:D = account tab, last 4 digits, type, bank; E = tick box "must have".
  // Rows below the "Inactive accounts" line are inactive accounts.
  $inactive = false;
  foreach (array_slice($all[TJ_STATEMENTS] ?? [], 2, null, true) as $i => $r) {
    $a = trim(tj_str($c($r, 0)));
    if (preg_match('/^Inactive accounts/i', $a)) { $inactive = true; continue; }
    if ($a === '' || $a === 'Account tab') continue;
    $out['info'][$a] = ['last4' => substr(preg_replace('/\D/', '', tj_str($c($r, 1))), -4), 'type' => preg_replace('/\s*\(Inactive\)\s*$/i', '', tj_str($c($r, 2))),
      'bank' => trim(tj_str($c($r, 3))), 'inactive' => $inactive, 'row' => $i + 1, 'required' => is_bool($c($r, 4)) ? $r[4] : null];
  }

  // Which way the money moved for a Transfer row (Expense = out, Income/Refund = in).
  $dirOf = function (string $acct, string $desc) use (&$out): string {
    $d = strtolower($desc);
    if (preg_match('/visa|credit/i', $acct . ' ' . ($out['info'][$acct]['type'] ?? ''))) return preg_match('/reversed|refund/', $d) ? 'out' : 'in';
    return preg_match('/reversed|\bin\b|from|deposit|received|returned/', $d) ? 'in' : 'out';
  };

  // Every tab that looks like an account tab (Date ... Amount) is read, so new account tabs show up by themselves.
  foreach ($all as $name => $rows) {
    $name = (string) $name;
    $head = array_map(fn($h) => trim(tj_str($h)), $rows[0] ?? []);
    if (($head[0] ?? '') !== 'Date' || !str_starts_with($head[5] ?? '', 'Amount')) continue;
    $bal = $org = -1;
    foreach ($head as $i => $h) { if ($bal < 0 && str_starts_with($h, 'Balance')) $bal = $i; if ($org < 0 && preg_match('/^Name on statement/i', $h)) $org = $i; }
    $out['accounts'][] = $name;
    if (preg_match('/from\s+(.+?)\s+to\s+(.+)$/i', tj_str($c($rows[1] ?? [], 12)), $m)) $out['cover'][$name] = ['from' => tj_day($m[1]), 'to' => tj_day($m[2])];
    $v = array_slice($rows, 1); $n = count($v);
    $b = fn($i) => $bal >= 0 && isset($v[$i]) && tj_isnum($c($v[$i], $bal)) ? (float) $v[$i][$bal] : null;
    // On a line of credit the balance is what is owed, so it goes UP when money is spent. The Expense rows show which way this tab works.
    $up = $down = 0;
    for ($i = 0; $i < $n; $i++) {
      $amt = $c($v[$i], 5); $x = $b($i); $y = $b($i + 1);
      if ($c($v[$i], 6) !== 'Expense' || !tj_isnum($amt) || $amt <= 0 || $x === null || $y === null || abs(abs($x - $y) - $amt) >= 0.005) continue;
      if ($x > $y) $up++; else $down++;
    }
    $owed = $up > $down;
    foreach ($v as $i => $r) {
      if (!tj_isnum($c($r, 0)) || !tj_isnum($c($r, 5))) continue;
      $type = tj_str($c($r, 6)); $amt = $r[5]; $x = $b($i); $y = $b($i + 1);
      if ($x !== null && $y !== null && $amt > 0 && abs(abs($x - $y) - $amt) < 0.005) $dir = (($x > $y) !== $owed) ? 'in' : 'out';
      elseif ($type === 'Expense') $dir = 'out';
      elseif ($type === 'Income' || $type === 'Refund') $dir = 'in';
      else $dir = $dirOf($name, tj_str($c($r, 3)));
      // account, date, name, category, amount, type, B/P, check note, row, tab id, balance, in/out, name on statement
      $out['tx'][] = [$name, tj_serial_day($r[0]), tj_str($c($r, 3)), tj_str($c($r, 4)), $amt, $type, tj_str($c($r, 7)), tj_str($c($r, 8)), $i + 2, $meta[$name]['id'], $x, $dir, $org >= 0 ? trim(tj_str($c($r, $org))) : ''];
    }
  }

  $rowsOf = fn($t) => array_slice($all[$t] ?? [], 1);
  $S = fn($r, $i) => tj_str($c($r, $i)); $D = fn($r, $i) => tj_day($c($r, $i));
  $out['settings'] = $out['changes'] = $out['recurring'] = $out['added'] = []; $rev = [];
  foreach ($rowsOf(TJ_SETTINGS) as $r) if ($S($r, 0) !== '') $out['settings'][] = ['name' => $S($r, 0), 'value' => $S($r, 1)];
  foreach ($rowsOf(TJ_REVIEWS) as $r) if ($S($r, 0) !== '') $rev[$S($r, 0)] = ['status' => $S($r, 1), 'on' => $D($r, 2)];
  $out['reviews'] = (object) $rev; $notes = [];
  foreach ($rowsOf(TJ_NOTES) as $r) if ($S($r, 0) !== '' && $S($r, 1) !== '') $notes[$S($r, 0)] = $S($r, 1);
  $out['notes'] = (object) $notes;
  foreach ($rowsOf(TJ_CHANGES) as $r) if ($S($r, 1) !== '' && $S($r, 8) !== '') $out['changes'][] = ['on' => $D($r, 0), 'field' => $S($r, 1), 'scope' => $S($r, 2), 'match' => $S($r, 3),
    'acct' => $S($r, 4), 'date' => $D($r, 5), 'desc' => $S($r, 6), 'amt' => (float) $S($r, 7), 'value' => $S($r, 8), 'was' => $S($r, 9), 'upTo' => $D($r, 10), 'key' => $S($r, 11)];
  foreach ($rowsOf(TJ_RECURRING) as $r) if ($S($r, 1) !== '' && $S($r, 3) !== '') $out['recurring'][] = ['on' => $D($r, 0), 'series' => $S($r, 1), 'payee' => $S($r, 2), 'status' => $S($r, 3), 'cancel' => $D($r, 4), 'note' => $S($r, 5)];
  foreach ($rowsOf(TJ_ADDED) as $r) if ($S($r, 0) !== '' && $S($r, 1) !== '') $out['added'][] = ['id' => $S($r, 0), 'name' => $S($r, 1), 'cat' => $S($r, 2), 'amt' => (float) $S($r, 3), 'freq' => $S($r, 4),
    'start' => $D($r, 5), 'acc' => $S($r, 6), 'status' => $S($r, 7) ?: 'Active', 'end' => $D($r, 8)];
  $out['cover'] = (object) $out['cover']; $out['info'] = (object) $out['info'];
  $out['checked'] = $now->format('M j, g:i A');
  return $out;
}

// ---------------- Saving (bank rows are never changed; every change goes into its own tab) ----------------
/** A text or number cell. Text is stored as text, so nothing typed on the page can become a formula. */
function tj_cell($v, int $max = 500): array {
  if ($v === null || $v === '') return [];
  if (is_bool($v)) return ['userEnteredValue' => ['boolValue' => $v]];
  if (tj_isnum($v)) return ['userEnteredValue' => ['numberValue' => $v]];
  return ['userEnteredValue' => ['stringValue' => mb_substr((string) $v, 0, $max)]];
}
function tj_date_cell(string $day): array {
  $day = tj_day($day);
  if ($day === '') return [];
  $n = (int) round(strtotime($day . ' 00:00:00 UTC') / 86400) + 25569;
  return ['userEnteredValue' => ['numberValue' => $n], 'userEnteredFormat' => ['numberFormat' => ['type' => 'DATE', 'pattern' => 'yyyy-mm-dd']]];
}
function tj_now_cell(): array {
  $t = new DateTimeImmutable('now', bk_tz());
  return ['userEnteredValue' => ['numberValue' => round(($t->getTimestamp() + $t->getOffset()) / 86400 + 25569, 6)],
          'userEnteredFormat' => ['numberFormat' => ['type' => 'DATE_TIME', 'pattern' => 'yyyy-mm-dd h:mm']]];
}
/** Sheet id of a tab; makes the tab with its header the first time. */
function tj_tab(string $name): int {
  $meta = tj_meta();
  if (isset($meta[$name])) return $meta[$name]['id'];
  $r = tj_api('POST', ':batchUpdate', ['requests' => [['addSheet' => ['properties' => ['title' => $name, 'gridProperties' => ['rowCount' => 200, 'columnCount' => max(12, count(TJ_HEADS[$name])), 'frozenRowCount' => 1]]]]]]);
  $id = (int) $r['replies'][0]['addSheet']['properties']['sheetId'];
  $head = array_map(fn($h) => tj_cell($h) + ['userEnteredFormat' => ['textFormat' => ['bold' => true], 'backgroundColor' => ['red' => 0.914, 'green' => 0.937, 'blue' => 0.98]]], TJ_HEADS[$name]);
  tj_put($id, 1, $head);
  return $id;
}
/** Writes cells into one row (1 = first row), starting at a column (0 = A). */
function tj_put(int $id, int $row, array $cells, int $col = 0): void {
  tj_api('POST', ':batchUpdate', ['requests' => [['updateCells' => ['start' => ['sheetId' => $id, 'rowIndex' => $row - 1, 'columnIndex' => $col],
    'rows' => [['values' => array_map(fn($c) => $c ?: new stdClass, $cells)]], 'fields' => 'userEnteredValue,userEnteredFormat.numberFormat,userEnteredFormat.textFormat,userEnteredFormat.backgroundColor']]]]);
}
function tj_append(int $id, array $cells): void {
  tj_api('POST', ':batchUpdate', ['requests' => [['appendCells' => ['sheetId' => $id, 'rows' => [['values' => array_map(fn($c) => $c ?: new stdClass, $cells)]], 'fields' => 'userEnteredValue,userEnteredFormat.numberFormat']]]]);
}
function tj_delete_rows(int $id, array $rows): void {
  rsort($rows);
  $req = array_map(fn($r) => ['deleteDimension' => ['range' => ['sheetId' => $id, 'dimension' => 'ROWS', 'startIndex' => $r - 1, 'endIndex' => $r]]], $rows);
  if ($req) tj_api('POST', ':batchUpdate', ['requests' => $req]);
}
/** Row number (0 = none) of the first row whose column A is $key. */
function tj_find(string $tab, string $key): int {
  foreach (tj_values([$tab => 'A1:A'])[$tab] as $i => $r) if ($i && tj_str($r[0] ?? '') === $key) return $i + 1;
  return 0;
}
function tj_put_or_append(string $tab, string $key, array $cells): void {
  $id = tj_tab($tab); $row = tj_find($tab, $key);
  if ($row) tj_put($id, $row, $cells); else tj_append($id, $cells);
}

function tj_save(string $fn, array $a): void {
  $o = is_array($a[0] ?? null) ? $a[0] : [];
  $g = fn($k, $d = '') => is_scalar($o[$k] ?? null) && $o[$k] !== '' ? $o[$k] : $d;
  $txt = fn($i) => is_scalar($a[$i] ?? null) ? tj_str($a[$i]) : '';
  $money = fn($v) => is_numeric($v) ? round((float) $v, 2) : '';
  switch ($fn) {
    case 'setReview':
      $key = $txt(0); if ($key === '') throw new RuntimeException('Nothing to save');
      if ($txt(1) === '') { $id = tj_tab(TJ_REVIEWS); $row = tj_find(TJ_REVIEWS, $key); if ($row) tj_delete_rows($id, [$row]); return; }
      tj_put_or_append(TJ_REVIEWS, $key, [tj_cell($key), tj_cell($txt(1)), tj_now_cell()]); return;
    case 'saveChange':
      if ((string) $g('value') === '') throw new RuntimeException('Nothing to save');
      tj_append(tj_tab(TJ_CHANGES), [tj_now_cell(), tj_cell($g('field', 'Category')), tj_cell($g('scope', 'This transaction')), tj_cell((string) $g('match')), tj_cell($g('acct')), tj_date_cell((string) $g('date')),
        tj_cell((string) $g('desc')), tj_cell($money($g('amt')) ?: ''), tj_cell((string) $g('value')), tj_cell((string) $g('was')), tj_date_cell((string) $g('upTo')), tj_cell((string) $g('key'))]); return;
    case 'saveNote':
      $key = (string) $g('key'); if ($key === '') throw new RuntimeException('Nothing to save');
      tj_put_or_append(TJ_NOTES, $key, [tj_cell($key), tj_cell((string) $g('note'), 2000), tj_date_cell((string) $g('date')), tj_cell($g('acc')), tj_cell((string) $g('desc')), tj_cell($money($g('amt'))), tj_now_cell()]); return;
    case 'setRecurringStatus':
      if ($g('series') === '' || $g('status') === '') throw new RuntimeException('Nothing to save');
      tj_append(tj_tab(TJ_RECURRING), [tj_now_cell(), tj_cell((string) $g('series')), tj_cell((string) $g('payee')), tj_cell($g('status')), tj_date_cell((string) $g('cancel')), tj_cell((string) $g('note'))]); return;
    case 'saveExpense':
      $id = (string) $g('id'); if ($id === '' || $g('name') === '') throw new RuntimeException('Name is missing');
      tj_put_or_append(TJ_ADDED, $id, [tj_cell($id), tj_cell((string) $g('name')), tj_cell($g('cat')), tj_cell((float) $money($g('amt', 0))), tj_cell($g('freq')), tj_date_cell((string) $g('start')),
        tj_cell($g('acc')), tj_cell($g('status', 'Active')), tj_date_cell((string) $g('end')), tj_now_cell()]); return;
    case 'setRequired':
      $row = 0;
      foreach (tj_values([TJ_STATEMENTS => 'A1:A'])[TJ_STATEMENTS] as $i => $r) if ($i > 1 && trim(tj_str($r[0] ?? '')) === $txt(0) && $txt(0) !== '') { $row = $i + 1; break; }
      if (!$row) throw new RuntimeException('Account not found in the Statements tab');
      tj_api('POST', ':batchUpdate', ['requests' => [['updateCells' => ['start' => ['sheetId' => tj_tab(TJ_STATEMENTS), 'rowIndex' => $row - 1, 'columnIndex' => 4],
        'rows' => [['values' => [['userEnteredValue' => ['boolValue' => (bool) ($a[1] ?? false)], 'dataValidation' => ['condition' => ['type' => 'BOOLEAN']]]]]], 'fields' => 'userEnteredValue,dataValidation']]]]); return;
    case 'saveSetting':   // mode 'set' = one row per setting, 'add' = one more value, 'remove' = delete that value
      $name = $txt(0); $value = $txt(1); $mode = $txt(2); if ($name === '') throw new RuntimeException('Nothing to save');
      $cells = [tj_cell($name), tj_cell($value), tj_now_cell()];
      if ($mode !== 'add' && $mode !== 'remove') { tj_put_or_append(TJ_SETTINGS, $name, $cells); return; }
      $id = tj_tab(TJ_SETTINGS); $hit = [];
      foreach (tj_values([TJ_SETTINGS => 'A1:B'])[TJ_SETTINGS] as $i => $r) if ($i && tj_str($r[0] ?? '') === $name && tj_str($r[1] ?? '') === $value) $hit[] = $i + 1;
      if ($mode === 'remove') tj_delete_rows($id, $hit); elseif (!$hit) tj_append($id, $cells);
      return;
  }
  throw new RuntimeException('Unknown action');
}
