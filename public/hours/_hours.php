<?php
// Shared code for the worker hours dashboard (/hours/). No secrets in this file.
// Data lives in the worker hours Google Sheet (the booking service account must be an Editor on it).
//   Time Log        what workers check in / out (written by /hours/checkin.php). The dashboard only READS it.
//   Workers         name, PIN, active, role, pay type, rate (the check-in page uses it).
//   Worker Settings pay settings with the date they start from, start / end date, status.
//   Day Changes     corrected times, changed amounts, added days, notes, "time is right".
//   Pay Periods     totals per pay period, what was paid for it, period note.
//   Payments        every payment as it was made; a later change of a day does not change it.
//   Days - <name>   clean list per worker, rebuilt by this page, one blank line after each pay period.
//   Start Here      what every tab is for. Grey tabs are the old ones, nothing here uses them.
// Login: 6-digit code by SMS to the owner's phone, same kind as /van/.

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }

require_once dirname(__DIR__) . '/api/_booking.php';

const WH_SHEET_ID   = '1Oolw86C8ec4pepcb0ns19nAJro1F1YVztRnz2kSA0GE';   // the new sheet; the old one stays as it was, for reference
const WH_IS_COPY    = false;                                             // true shows "Test copy" on the page
const WH_CHEQUE_URL = 'https://docs.google.com/spreadsheets/d/1zwT_-4AbID59H-wsLWtmJ-xjPn8KOb4g9BDRwqgvtgA/edit';
const WH_LOG_TAB = 'Time Log', WH_WORKERS_TAB = 'Workers', WH_SET_TAB = 'Worker Settings', WH_DAY_TAB = 'Day Changes',
      WH_PER_TAB = 'Pay Periods', WH_PAY_TAB = 'Payments', WH_VIEW_PREFIX = 'Days - ';
const WH_ANCHOR      = '2026-12-07';   // a Monday that starts a biweekly pay period
const WH_FULL_DAY    = 8;              // flat day: hourly = rate / 8
const WH_HALF_UNDER  = 4;              // under this: half day
const WH_FULL_OVER   = 6.5;            // over this: full day
const WH_BREAK_AFTER = 6;              // 30 min break only when the day is longer than this
const WH_SHORT_MIN   = 15;             // a day shorter than this is a wrong entry: shown red until fixed
const WH_COOKIE = 'fpe_hours', WH_DEVICE_DAYS = 90, WH_CODE_MINUTES = 10, WH_CODES_PER_HOUR = 5, WH_MAX_FAILS = 5, WH_FAIL_WINDOW = 900;

const WH_NOTE_NEAR = 15;               // minutes: a time in a worker's note closer than this to the check in / out is the same time

// Our own tabs: column => type
const WH_COLS = [
  WH_SET_TAB => ['Worker' => 'TEXT', 'Starts from' => 'DATE', 'Paid as' => 'TEXT', 'Pay type' => 'TEXT', 'Rate' => 'CURRENCY', 'Pay period' => 'TEXT',
                 'Role' => 'TEXT', 'First day' => 'DATE', 'Last day' => 'DATE', 'Status' => 'TEXT'],
  WH_DAY_TAB => ['Worker' => 'TEXT', 'Day' => 'DATE', 'New check in' => 'TIME', 'New check out' => 'TIME', 'New amount' => 'CURRENCY', 'Not a work day' => 'TEXT',
                 'Worker note checked' => 'TEXT', 'Your note' => 'TEXT', 'Changed on' => 'TEXT'],
  WH_PER_TAB => ['Worker' => 'TEXT', 'Period from' => 'DATE', 'Period to' => 'DATE', 'Days worked' => 'INT', 'Total hours' => 'DOUBLE', 'Total amount' => 'CURRENCY',
                 'Paid' => 'TEXT', 'Paid amount' => 'CURRENCY', 'Left to pay' => 'CURRENCY', 'Your note' => 'TEXT'],
  WH_PAY_TAB => ['Worker' => 'TEXT', 'Paid from' => 'DATE', 'Paid up to' => 'DATE', 'Amount' => 'CURRENCY', 'Status' => 'TEXT', 'Paid on' => 'DATE', 'Your note' => 'TEXT', 'Marked on' => 'DATE', 'Split by pay period' => 'TEXT'],
];
// Names these columns had before; a tab is read by its headings, so both are understood
const WH_OLD_NAMES = ['Starts from' => 'From', 'First day' => 'Start date', 'Last day' => 'End date', 'Day' => 'Date', 'New check in' => 'Start', 'New check out' => 'End', 'New amount' => 'Override amount',
                      'Not a work day' => 'Not worked', 'Your note' => 'Note', 'Changed on' => 'Saved on', 'Period from' => 'From', 'Period to' => 'To', 'Paid from' => 'From', 'Paid up to' => 'To'];
const WH_VIEW_COLS = ['Day' => 'DATE', 'Check in' => 'TIME', 'Check out' => 'TIME', 'Break' => 'MINUTES', 'Hours' => 'DOUBLE', 'Calculated amount' => 'CURRENCY',
                      'Changed amount' => 'CURRENCY', 'Final amount' => 'BOLDCASH', 'Paid' => 'TEXT', 'To review' => 'TEXT', 'Notes' => 'TEXT'];
const WH_GUIDE_TAB = 'Start Here';

// ---------------- Private folder (same place as the van stock app) ----------------
function wh_dir(): ?string {
  foreach (bk_key_paths() as $p) if (@is_readable($p)) return dirname($p);
  if (bk_mock()) { $d = sys_get_temp_dir() . '/hours-mock'; @mkdir($d, 0700, true); return $d; }
  return null;
}
function wh_read(string $name): array {
  $d = wh_dir();
  if (!$d || !@is_readable("$d/$name")) return [];
  return (array) json_decode((string) file_get_contents("$d/$name"), true);
}
function wh_write(string $name, array $data): bool {
  $d = wh_dir();
  if (!$d) return false;
  $ok = @file_put_contents("$d/$name", json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX) !== false;
  @chmod("$d/$name", 0600);
  return $ok;
}
function wh_log(string $what): void {
  $d = wh_dir();
  if ($d) @file_put_contents("$d/hours-log.txt", date('Y-m-d H:i:s') . ' ' . bk_client_ip() . ' ' . $what . "\n", FILE_APPEND | LOCK_EX);
}
/** One change at a time: a second save waits for the first one. */
function wh_locked(callable $fn) {
  $d = wh_dir();
  if (!$d) throw new RuntimeException("The server's private folder can't be opened.");
  $f = fopen("$d/hours.lock", 'c');
  if (!$f || !flock($f, LOCK_EX)) throw new RuntimeException('Busy, try again.');
  try { return $fn(); } finally { flock($f, LOCK_UN); fclose($f); }
}

// ---------------- Login ----------------
function wh_auth(): array { return wh_read('hours-auth.json') + ['devices' => [], 'codes' => [], 'sent' => [], 'fails' => []]; }
function wh_set_cookie(string $tok, bool $clear = false): void {
  setcookie(WH_COOKIE, $clear ? '' : $tok, [
    'expires' => $clear ? time() - 3600 : time() + WH_DEVICE_DAYS * 86400,
    'path' => '/hours/', 'secure' => !bk_mock(), 'httponly' => true, 'samesite' => 'Strict',
  ]);
}
function wh_logged_in(): bool {
  $tok = (string) ($_COOKIE[WH_COOKIE] ?? '');
  if (strlen($tok) < 40) return false;
  $a = wh_auth(); $was = $a; $h = hash('sha256', $tok); $now = time(); $found = false;
  foreach ($a['devices'] as $i => $d) {
    if (($d['seen'] ?? 0) < $now - WH_DEVICE_DAYS * 86400) { unset($a['devices'][$i]); continue; }
    if (hash_equals((string) $d['hash'], $h)) {
      $found = true;
      if ($d['seen'] < $now - 3600) { $a['devices'][$i]['seen'] = $now; wh_set_cookie($tok); }
    }
  }
  $a['devices'] = array_values($a['devices']);
  if ($a !== $was) wh_write('hours-auth.json', $a);
  return $found;
}
function wh_too_many(array $a): bool { $t0 = time() - WH_FAIL_WINDOW; return count(array_filter($a['fails'], fn($t) => $t > $t0)) >= WH_MAX_FAILS; }
function wh_send_code(): string {
  $a = wh_auth(); $now = time();
  if (wh_too_many($a)) return 'Too many wrong codes. Try again in 15 minutes.';
  $a['sent'] = array_values(array_filter($a['sent'], fn($t) => $t > $now - 3600));
  if (count($a['sent']) >= WH_CODES_PER_HOUR) return 'Too many codes this hour. Try again later.';
  $code = (string) random_int(100000, 999999);
  // Every code stays good for its 10 minutes, so asking for a second one does not kill the first.
  $a['codes'] = array_values(array_filter($a['codes'], fn($c) => $c['exp'] > $now));
  $a['codes'][] = ['hash' => password_hash($code, PASSWORD_DEFAULT), 'exp' => $now + WH_CODE_MINUTES * 60];
  $a['sent'][] = $now;
  if (!wh_write('hours-auth.json', $a)) return "The login can't be saved on the server right now.";
  if (bk_mock()) { @file_put_contents(sys_get_temp_dir() . '/hours_mock_code.txt', $code); return ''; }
  try { bk_sms(BK_OWNER_SMS, "Worker hours login code: $code (valid " . WH_CODE_MINUTES . " min). If you didn't ask for it, ignore this."); }
  catch (Throwable $e) { wh_log('SMS failed: ' . $e->getMessage()); return "Couldn't send the SMS. Try again in a minute."; }
  wh_log('code sent');
  return '';
}
function wh_verify(string $code): string {
  $a = wh_auth(); $now = time();
  if (wh_too_many($a)) return 'Too many wrong codes. Try again in 15 minutes.';
  $live = array_filter($a['codes'], fn($c) => $c['exp'] > $now);
  if (!$live) return 'The code has expired. Ask for a new one.';
  $good = false;
  if (preg_match('/^\d{6}$/', $code)) foreach ($live as $c) if (password_verify($code, (string) $c['hash'])) $good = true;
  if (!$good) {
    $a['fails'] = array_values(array_filter($a['fails'], fn($t) => $t > $now - WH_FAIL_WINDOW));
    $a['fails'][] = $now;
    if (wh_too_many($a)) $a['codes'] = [];
    wh_write('hours-auth.json', $a);
    wh_log('wrong code');
    return 'Wrong code.';
  }
  $tok = bin2hex(random_bytes(32));
  $a['devices'][] = ['hash' => hash('sha256', $tok), 'made' => $now, 'seen' => $now, 'device' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120)];
  $a['devices'] = array_slice($a['devices'], -10);
  $a['codes'] = []; $a['fails'] = [];
  wh_write('hours-auth.json', $a);
  wh_set_cookie($tok);
  wh_log('logged in');
  return '';
}
function wh_logout(): void {
  $a = wh_auth(); $h = hash('sha256', (string) ($_COOKIE[WH_COOKIE] ?? ''));
  $a['devices'] = array_values(array_filter($a['devices'], fn($d) => !hash_equals((string) $d['hash'], $h)));
  wh_write('hours-auth.json', $a);
  wh_set_cookie('', true);
}

// ---------------- Dates, times, numbers ----------------
function wh_today(): string { return (new DateTimeImmutable('now', bk_tz()))->format('Y-m-d'); }
function wh_dt(string $d): DateTimeImmutable { return new DateTimeImmutable($d . ' 12:00:00', new DateTimeZone('UTC')); }
function wh_add(string $d, int $n): string { return wh_dt($d)->modify(($n >= 0 ? '+' : '') . $n . ' day')->format('Y-m-d'); }
function wh_diff(string $a, string $b): int { return (int) round((wh_dt($b)->getTimestamp() - wh_dt($a)->getTimestamp()) / 86400); }
function wh_serial(string $d): int { return wh_diff('1899-12-30', $d); }
function wh_norm(string $n): string { return strtolower(trim(preg_replace('/\s+/', ' ', $n))); }
/** Reads a date the way the sheet shows it ("Wed Dec 23 2026", "2026-12-23", "12/23/2026", "Friday, December 4, 2026"). */
function wh_pdate($v): string {
  $t = trim((string) $v);
  if ($t === '') return '';
  static $mon = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
  if (preg_match('/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?\s+(\d{1,2}),?\s+(\d{4})\b/i', $t, $m)) $p = [$m[3], $mon[strtolower($m[1])], $m[2]];
  elseif (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $t, $m)) $p = [$m[1], $m[2], $m[3]];
  elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})#', $t, $m)) $p = [$m[3], $m[1], $m[2]];
  else return '';
  return checkdate((int) $p[1], (int) $p[2], (int) $p[0]) ? sprintf('%04d-%02d-%02d', $p[0], $p[1], $p[2]) : '';
}
/** Reads a time ("17:05:33", "5:05 PM") into "HH:MM" or "HH:MM:SS". */
function wh_ptime($v): string {
  if (!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?\s*(am|pm)?$/i', trim((string) $v), $m)) return '';
  $h = (int) $m[1]; $ap = strtolower($m[4] ?? '');
  if ($ap === 'pm' && $h < 12) $h += 12;
  if ($ap === 'am' && $h === 12) $h = 0;
  if ($h > 23 || (int) $m[2] > 59) return '';
  $s = (int) ($m[3] ?? 0);
  return sprintf('%02d:%02d', $h, $m[2]) . ($s ? sprintf(':%02d', $s) : '');
}
function wh_min(string $t): float { $p = array_map('intval', explode(':', $t)); return $p[0] * 60 + $p[1] + ($p[2] ?? 0) / 60; }
function wh_num($v): ?float {
  $t = str_replace(['$', ',', ' '], '', (string) $v);
  return is_numeric($t) ? (float) $t : null;
}
function wh_text($v, int $max = 300): string {
  return mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $v)), 0, $max);
}

// ---------------- Google Sheet ----------------
function wh_api(string $method, string $path, ?array $data = null): array {
  if (bk_mock()) return bk_http($method, getenv('HOURS_API') . $path, $data === null ? null : json_encode($data), ['Content-Type: application/json']);
  return bk_api($method, 'https://sheets.googleapis.com/v4/spreadsheets/' . WH_SHEET_ID . $path, $data);
}
function wh_q(string $tab): string { return "'" . str_replace("'", "''", $tab) . "'"; }
/** Tabs of the sheet: title => [id, rows, cols, table] */
function wh_meta(): array {
  $r = wh_api('GET', '?fields=' . rawurlencode('sheets(properties(sheetId,title,gridProperties),tables(tableId,range))'));
  $out = [];
  foreach ($r['sheets'] ?? [] as $s) {
    $p = $s['properties'];
    $out[$p['title']] = ['id' => $p['sheetId'], 'rows' => $p['gridProperties']['rowCount'] ?? 0, 'cols' => $p['gridProperties']['columnCount'] ?? 0,
                         'table' => $s['tables'][0]['tableId'] ?? '', 'end' => $s['tables'][0]['range']['endRowIndex'] ?? 0];
  }
  return $out;
}
function wh_cell($v, string $type, ?array $bg = null): array {
  $f = ['textFormat' => ['fontSize' => 10], 'verticalAlignment' => 'MIDDLE'];
  if ($bg) $f['backgroundColorStyle'] = ['rgbColor' => $bg];
  $fmt = ['DATE' => ['DATE', 'ddd, mmm d, yyyy'], 'TIME' => ['TIME', 'h:mm am/pm'], 'CURRENCY' => ['CURRENCY', '"$"#,##0.00'], 'DOUBLE' => ['NUMBER', '0.00'], 'INT' => ['NUMBER', '0'], 'MINUTES' => ['NUMBER', '0" min"'], 'BOLDCASH' => ['CURRENCY', '"$"#,##0.00']][$type] ?? null;
  if ($type === 'BOLDCASH') $f['textFormat']['bold'] = true;
  if ($fmt) { $f['numberFormat'] = ['type' => $fmt[0], 'pattern' => $fmt[1]]; $f['horizontalAlignment'] = $type === 'DATE' ? 'LEFT' : 'RIGHT'; }
  $c = ['userEnteredFormat' => $f];
  if ($v === null || $v === '') return $c;
  if ($type === 'DATE') $c['userEnteredValue'] = ['numberValue' => wh_serial((string) $v)];
  elseif ($type === 'TIME') $c['userEnteredValue'] = ['numberValue' => round(wh_min((string) $v) / 1440, 8)];
  elseif (in_array($type, ['CURRENCY', 'BOLDCASH', 'DOUBLE', 'INT', 'MINUTES'], true)) $c['userEnteredValue'] = ['numberValue' => (float) $v];
  else $c['userEnteredValue'] = ['stringValue' => (string) $v];
  return $c;
}
/**
 * Requests that make a tab hold exactly these rows as a Google table (creates the tab / table when missing).
 * A row is a list of values, or null for a blank line. $red = row numbers (0-based) shown in red.
 * $fresh = the look has changed: set the widths again and empty the columns to the right of the table.
 */
function wh_table_requests(array $meta, string $tab, array $cols, array $rows, array $red = [], array $widths = [], string $side = '', bool $fresh = false): array {
  $names = array_keys($cols); $types = array_values($cols); $n = count($names);
  $req = [];
  $m = $meta[$tab] ?? null;
  $need = max(2, count($rows) + 1);
  if (!$m) {
    $id = crc32('fpe-hours-' . $tab) & 0x3fffffff;
    $m = ['id' => $id, 'rows' => $need + 30, 'cols' => $n + 3, 'table' => '', 'end' => 0];
    $req[] = ['addSheet' => ['properties' => ['sheetId' => $id, 'title' => $tab, 'index' => $tab === WH_GUIDE_TAB ? 0 : 1, 'gridProperties' => ['rowCount' => $m['rows'], 'columnCount' => $m['cols'], 'frozenRowCount' => 1],
              'tabColorStyle' => ['rgbColor' => ['red' => 0.016, 'green' => 0.48, 'blue' => 0.41]]]]];
  }
  if ($m['rows'] < $need + 5) $req[] = ['appendDimension' => ['sheetId' => $m['id'], 'dimension' => 'ROWS', 'length' => $need + 30 - $m['rows']]];
  if ($m['cols'] < $n + 3) { $req[] = ['appendDimension' => ['sheetId' => $m['id'], 'dimension' => 'COLUMNS', 'length' => $n + 3 - $m['cols']]]; $m['cols'] = $n + 3; }
  if (!$m['table'] || $fresh) {
    foreach ($widths ?: array_fill(0, $n, 120) as $i => $w) $req[] = ['updateDimensionProperties' => ['range' => ['sheetId' => $m['id'], 'dimension' => 'COLUMNS', 'startIndex' => $i, 'endIndex' => $i + 1], 'properties' => ['pixelSize' => $w], 'fields' => 'pixelSize']];
    $req[] = ['updateCells' => ['start' => ['sheetId' => $m['id'], 'rowIndex' => 0, 'columnIndex' => 0], 'fields' => 'userEnteredValue',
              'rows' => [['values' => array_map(fn($x) => ['userEnteredValue' => ['stringValue' => $x]], $names)]]]];
    if ($side) $req[] = ['updateCells' => ['start' => ['sheetId' => $m['id'], 'rowIndex' => 0, 'columnIndex' => $n + 1], 'fields' => 'userEnteredValue,userEnteredFormat',
              'rows' => [['values' => [['userEnteredValue' => ['stringValue' => $side], 'userEnteredFormat' => ['textFormat' => ['italic' => true, 'fontSize' => 9], 'wrapStrategy' => 'OVERFLOW_CELL']]]]]]];
  }
  $range = ['sheetId' => $m['id'], 'startRowIndex' => 0, 'endRowIndex' => $need, 'startColumnIndex' => 0, 'endColumnIndex' => $n];
  // Dates, times and numbers get no table type: with one, Google shows its own format (12/23/2026, 9:39:00 AM) instead of ours
  $cp = [];
  foreach ($names as $i => $x) $cp[] = ['columnIndex' => $i, 'columnName' => $x] + (in_array($types[$i], ['TEXT', 'CURRENCY', 'BOLDCASH'], true) ? ['columnType' => $types[$i] === 'BOLDCASH' ? 'CURRENCY' : $types[$i]] : []);
  if ($m['table']) $req[] = ['updateTable' => ['table' => ['tableId' => $m['table'], 'range' => $range, 'columnProperties' => $cp], 'fields' => 'range,columnProperties']];
  else $req[] = ['addTable' => ['table' => ['name' => trim(preg_replace('/[^A-Za-z0-9]+/', '_', $tab), '_'), 'range' => $range, 'columnProperties' => $cp,
      'rowsProperties' => ['headerColorStyle' => ['rgbColor' => ['red' => 0.016, 'green' => 0.42, 'blue' => 0.36]], 'firstBandColorStyle' => ['rgbColor' => ['red' => 1, 'green' => 1, 'blue' => 1]],
                           'secondBandColorStyle' => ['rgbColor' => ['red' => 0.95, 'green' => 0.98, 'blue' => 0.97]]]]]];
  // The cells come after the table: making a table resets the number formats of its columns
  $req[] = ['repeatCell' => ['range' => ['sheetId' => $m['id'], 'startRowIndex' => 0, 'endRowIndex' => 1, 'startColumnIndex' => 0, 'endColumnIndex' => $n],
            'cell' => ['userEnteredFormat' => ['textFormat' => ['bold' => true, 'fontSize' => 10, 'foregroundColorStyle' => ['rgbColor' => ['red' => 1, 'green' => 1, 'blue' => 1]]]]], 'fields' => 'userEnteredFormat.textFormat']];
  $data = [];
  foreach ($rows as $i => $r) {
    $bg = in_array($i, $red, true) ? ['red' => 0.98, 'green' => 0.86, 'blue' => 0.85] : null;
    $data[] = ['values' => array_map(fn($k) => $r === null ? ['userEnteredFormat' => ['backgroundColorStyle' => ['rgbColor' => ['red' => 0.85, 'green' => 0.89, 'blue' => 0.88]]]] : wh_cell($r[$k] ?? '', $types[$k], $bg), range(0, $n - 1))];
  }
  $clear = max($need, (int) $m['end']);
  $req[] = ['updateCells' => ['range' => ['sheetId' => $m['id'], 'startRowIndex' => 1, 'endRowIndex' => $clear, 'startColumnIndex' => 0, 'endColumnIndex' => $n],
            'fields' => 'userEnteredValue,userEnteredFormat', 'rows' => $data]];
  // Last, when the table has its new width: emptying a heading inside a table only gives it a made-up name
  if ($fresh) $req[] = ['updateCells' => ['range' => ['sheetId' => $m['id'], 'startRowIndex' => 0, 'startColumnIndex' => $n, 'endColumnIndex' => $m['cols']], 'fields' => 'userEnteredValue,userEnteredFormat']];
  return $req;
}

// ---------------- Reading everything ----------------
function wh_load(): array {
  $have = array_keys(wh_meta());
  $want = [WH_LOG_TAB => 'A:W', WH_WORKERS_TAB => 'A:I'];
  foreach (WH_COLS as $t => $c) if (in_array($t, $have, true)) $want[$t] = 'A:L';
  $r = wh_api('GET', '/values:batchGet?' . implode('&', array_map(fn($t) => 'ranges=' . rawurlencode(wh_q($t) . '!' . $want[$t]), array_keys($want))));
  $v = [];
  foreach (array_keys($want) as $i => $t) $v[$t] = $r['valueRanges'][$i]['values'] ?? [];

  $st = ['log' => [], 'workers' => [], 'settings' => [], 'changes' => [], 'periods' => [], 'payments' => []];
  // Time Log, by its column names
  $head = array_map(fn($h) => strtolower(trim((string) $h)), $v[WH_LOG_TAB][0] ?? []);
  $col = function (string $n) use ($head) { foreach ($head as $i => $h) if ($h === $n || str_starts_with($h, "$n ")) return $i; return -1; };
  $c = ['date' => $col('date'), 'time' => $col('time'), 'action' => $col('action'), 'name' => $col('name'), 'job' => $col('job'), 'notes' => $col('notes')];
  if (min($c['date'], $c['time'], $c['action'], $c['name']) < 0) throw new RuntimeException('Time Log columns were not found in the sheet.');
  foreach (array_slice($v[WH_LOG_TAB], 1) as $i => $row) {
    $e = ['row' => $i, 'name' => trim((string) ($row[$c['name']] ?? '')), 'action' => trim((string) ($row[$c['action']] ?? '')),
          'date' => wh_pdate($row[$c['date']] ?? ''), 'time' => wh_ptime($row[$c['time']] ?? ''),
          'job' => trim((string) ($row[$c['job']] ?? '')), 'notes' => trim((string) ($row[$c['notes']] ?? ''))];
    if ($e['name'] === '' || $e['date'] === '' || $e['time'] === '' || !in_array($e['action'], ['Check In', 'Check Out'], true)) continue;
    $st['log'][wh_norm($e['name'])][$e['date']][] = $e;
  }
  // Workers (the check-in page's list)
  $wh = array_map(fn($h) => strtolower(trim((string) $h)), $v[WH_WORKERS_TAB][0] ?? []);
  $wc = [];
  foreach (['pin', 'active', 'role', 'pay type', 'rate', 'start date'] as $n) foreach ($wh as $i => $h) if (!isset($wc[$n]) && ($h === $n || str_starts_with($h, $n))) $wc[$n] = $i;
  $st['wcols'] = $wc; $st['wrows'] = count($v[WH_WORKERS_TAB]);
  foreach (array_slice($v[WH_WORKERS_TAB], 1) as $i => $row) {
    $name = trim((string) ($row[0] ?? ''));
    if ($name === '') continue;
    $g = fn($n) => isset($wc[$n]) ? trim((string) ($row[$wc[$n]] ?? '')) : '';
    $st['workers'][wh_norm($name)] = ['name' => $name, 'row' => $i + 2, 'pin' => $g('pin'), 'active' => strtoupper($g('active')) !== 'FALSE', 'role' => $g('role'),
                                      'ptype' => $g('pay type'), 'rate' => wh_num($g('rate')), 'start' => wh_pdate($g('start date'))];
  }
  // Our own tabs, by their headings
  $get = function (string $t) use ($v): array {
    $head = array_map(fn($h) => trim((string) $h), $v[$t][0] ?? []); $out = [];
    foreach (array_slice($v[$t] ?? [], 1) as $r) {
      if (trim((string) ($r[0] ?? '')) === '') continue;
      $x = [];
      foreach (array_keys(WH_COLS[$t]) as $n) {
        $i = array_search($n, $head, true);
        if ($i === false && isset(WH_OLD_NAMES[$n])) $i = array_search(WH_OLD_NAMES[$n], $head, true);
        $x[$n] = $i === false ? '' : trim((string) ($r[$i] ?? ''));
      }
      $out[] = $x;
    }
    return $out;
  };
  foreach ($get(WH_SET_TAB) as $r) $st['settings'][] = ['worker' => $r['Worker'], 'from' => wh_pdate($r['Starts from']), 'as' => $r['Paid as'], 'type' => $r['Pay type'], 'rate' => wh_num($r['Rate']),
    'period' => $r['Pay period'], 'role' => $r['Role'], 'start' => wh_pdate($r['First day']), 'end' => wh_pdate($r['Last day']), 'status' => $r['Status']];
  foreach ($get(WH_DAY_TAB) as $r) if (wh_pdate($r['Day']) !== '') $st['changes'][] = ['worker' => $r['Worker'], 'date' => wh_pdate($r['Day']), 'start' => wh_ptime($r['New check in']), 'end' => wh_ptime($r['New check out']),
    'amount' => wh_num($r['New amount']), 'skip' => $r['Not a work day'] !== '', 'ok' => $r['Worker note checked'] !== '', 'note' => $r['Your note'], 'saved' => $r['Changed on']];
  foreach ($get(WH_PER_TAB) as $r) if (wh_pdate($r['Period from']) !== '' && $r['Your note'] !== '') $st['periods'][] = ['worker' => $r['Worker'], 'from' => wh_pdate($r['Period from']), 'to' => wh_pdate($r['Period to']), 'note' => $r['Your note']];
  $hasPaidOn = in_array('Paid on', array_map(fn($h) => trim((string) $h), $v[WH_PAY_TAB][0] ?? []), true);
  foreach ($get(WH_PAY_TAB) as $r) if (wh_pdate($r['Paid up to']) !== '') {
    $on = wh_pdate($r['Paid on']); $marked = wh_pdate($r['Marked on']);
    // Before Dec 25, 2026 there was one column: real paid dates from the old tabs, and the day he pressed "Mark paid" (from Dec 24 on)
    if (!$hasPaidOn && $marked !== '' && $marked < '2026-12-24') { $on = $marked; $marked = ''; }
    $st['payments'][] = ['worker' => $r['Worker'], 'from' => wh_pdate($r['Paid from']), 'to' => wh_pdate($r['Paid up to']), 'amount' => wh_num($r['Amount']), 'status' => $r['Status'], 'on' => $on, 'note' => $r['Your note'],
                         'marked' => $marked, 'split' => $r['Split by pay period']];
  }
  return $st;
}

/** Pay settings of one worker, oldest first. A worker with no row yet uses the Workers tab. */
function wh_settings(array $st, string $key): array {
  $out = array_values(array_filter($st['settings'], fn($s) => wh_norm($s['worker']) === $key));
  usort($out, fn($a, $b) => strcmp($a['from'], $b['from']));
  if ($out) return $out;
  $w = $st['workers'][$key] ?? ['name' => $key, 'role' => '', 'ptype' => '', 'rate' => null, 'start' => '', 'active' => true];
  $coop = strtolower($w['role']) === 'co-op student';
  return [['worker' => $w['name'], 'from' => '', 'as' => $coop ? 'Co-op student' : (strtolower($w['ptype']) === 'unpaid' ? 'Unpaid' : 'Paid'),
           'type' => strtolower($w['ptype']) === 'hourly' ? 'Hourly' : 'Flat day', 'rate' => $w['rate'], 'period' => 'Biweekly', 'role' => $w['role'],
           'start' => $w['start'], 'end' => '', 'status' => $w['active'] ? 'Active' : 'Not active']];
}
function wh_setting_at(array $set, string $date): array {
  $cur = $set[0];
  foreach ($set as $s) if ($s['from'] === '' || $s['from'] <= $date) $cur = $s;
  return $cur;
}
/** Pay period of a date: [from, to]. Weekly and biweekly periods start on Mondays; a change of pay period cuts them. */
function wh_period(array $set, string $date): array {
  $len = fn($s) => $s['period'] === 'Weekly' ? 7 : 14;
  $i = 0;
  foreach ($set as $k => $s) if ($s['from'] === '' || $s['from'] <= $date) $i = $k;
  $n = $len($set[$i]);
  $from = wh_add(WH_ANCHOR, (int) floor(wh_diff(WH_ANCHOR, $date) / $n) * $n);
  $to = wh_add($from, $n - 1);
  for ($k = $i; $k > 0 && $len($set[$k - 1]) === $n; $k--);
  if ($k > 0 && $set[$k]['from'] > $from) $from = $set[$k]['from'];
  for ($k = $i + 1; $k < count($set) && $len($set[$k]) === $n; $k++);
  if ($k < count($set) && $set[$k]['from'] <= $to) $to = wh_add($set[$k]['from'], -1);
  return [$from, $to];
}

/** The day the cheque for a pay period is made: the Friday right after it ends. */
function wh_cheque_day(string $to): string { $n = (5 - (int) wh_dt($to)->format('N') + 7) % 7; return wh_add($to, $n ?: 7); }
/**
 * How much of one payment belongs to which pay period: [a day in the period => amount].
 * Old payments can cross a period line; for those the split is kept in the sheet, so later changes of a day don't move it.
 */
function wh_split(array $p, array $days, array $set): array {
  $out = [];
  if (preg_match_all('/(\d{4}-\d\d-\d\d):\s*(-?[\d.]+)/', $p['split'] ?? '', $m, PREG_SET_ORDER)) { foreach ($m as $x) $out[$x[1]] = (float) $x[2]; return $out; }
  foreach ($days as $d) if ($d['date'] >= $p['from'] && $d['date'] <= $p['to']) { $k = max($p['from'], wh_period($set, $d['date'])[0]); $out[$k] = round(($out[$k] ?? 0) + ($d['amount'] ?? 0), 2); }
  if (!$out) return [$p['from'] => (float) $p['amount']];
  $k = array_key_last($out); $out[$k] = round($out[$k] + (float) $p['amount'] - array_sum($out), 2);   // together always the amount that was paid
  return $out;
}
/**
 * Once, on his word of Dec 25, 2026: what was paid so far becomes one payment for each pay period, dated the Friday after it.
 * A period with a single payment and a known paid date stays as it is. Known dates and remarks of merged payments go to the note.
 */
function wh_one_payment(array $st): array {
  $out = array_values(array_filter($st['payments'], fn($p) => $p['status'] !== 'Paid'));
  foreach (array_unique(array_map(fn($p) => wh_norm($p['worker']), $st['payments'])) as $k) {
    $w = wh_worker($st, $k);
    foreach ($w['periods'] as $q) {
      $l = array_map(fn($x) => $w['payments'][$x[0]] + ['share' => $x[1]], $q['pays']);
      $l = array_values(array_filter($l, fn($p) => $p['status'] === 'Paid'));
      if (!$l) continue;
      if (count($l) === 1 && abs($l[0]['share'] - $l[0]['amount']) < 0.005) { $p = $l[0]; unset($p['share']); if ($p['on'] === '') $p['on'] = $q['cheque']; $out[] = $p; continue; }
      $note = [];
      foreach ($l as $p) if ($p['note'] !== '' || $p['on'] !== '' && $p['on'] !== $q['cheque']) $note[] = '$' . preg_replace('/\.00$/', '', number_format($p['share'], 2)) . ($p['on'] !== '' ? ' on ' . wh_dt($p['on'])->format('M j') : '') . ($p['note'] !== '' ? ': ' . $p['note'] : '');
      $out[] = ['worker' => $w['name'], 'from' => $q['from'], 'to' => $q['to'], 'amount' => round(array_sum(array_column($l, 'share')), 2), 'status' => 'Paid', 'on' => $q['cheque'],
                'note' => $note ? 'Old entries: ' . implode(' · ', $note) : '', 'marked' => max(array_column($l, 'marked')), 'split' => ''];
    }
  }
  $st['payments'] = $out;
  return $st;
}
/** Writes down the split of every payment that crosses a period line and has none yet. */
function wh_fill_splits(array $st): array {
  $w = [];
  foreach ($st['payments'] as $i => $p) {
    $k = wh_norm($p['worker']); if ($p['status'] !== 'Paid' || ($p['split'] ?? '') !== '' || $p['from'] === '') continue;
    $w[$k] ??= wh_worker($st, $k);
    if (wh_period($w[$k]['settings'], $p['from']) === wh_period($w[$k]['settings'], $p['to'])) continue;
    $s = wh_split($p, $w[$k]['days'], $w[$k]['settings']);
    $st['payments'][$i]['split'] = implode('; ', array_map(fn($d, $a) => $d . ': ' . number_format($a, 2, '.', ''), array_keys($s), $s));
  }
  return $st;
}

// ---------------- Hours and pay ----------------
/** Same rounding as the sheet's own script. */
function wh_r2(float $n): float { return floor($n * 100 + 0.5) / 100; }
function wh_calc(?float $hours, array $s): ?float {
  if ($hours === null || $s['as'] !== 'Paid' || !$s['rate']) return null;
  $r = $s['rate'];
  if ($s['type'] === 'Hourly') return wh_r2(wh_r2(max(0, $hours - ($hours > WH_BREAK_AFTER ? 0.5 : 0))) * $r);
  if ($hours < WH_HALF_UNDER) return wh_r2($r / 2);
  if ($hours <= WH_FULL_OVER) return wh_r2($hours * $r / WH_FULL_DAY);
  return wh_r2($r);
}
/**
 * Times a worker wrote in a note, in whatever way: "Ended 3.30", "Started 1030", "10-8pm", "Done around 6".
 * Returns [which side: 'in', 'out' or '', possible times in minutes] for each number that looks like a time.
 */
function wh_note_times(string $note): array {
  $t = strtolower($note); $out = []; $side = '';
  $t = preg_replace('/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?\s+\d{1,2}(st|nd|rd|th)?,?(\s+20\d\d)?/', ' ', $t);   // dates are not times
  $t = preg_replace('#\b\d{1,2}/\d{1,2}(/\d{2,4})?\b|\b20[2-3]\d-\d\d-\d\d\b|\b202[4-9]\b#', ' ', $t);
  preg_match_all('/([a-z]+)|(\$?)(\d+)(?:\s*[:.;]\s*(\d{1,2})(?!\d))?\s*(am|pm|a\.m|p\.m|a|p)?(?![a-z\d])|(\d+[a-z]*)/', $t, $m, PREG_SET_ORDER);
  $prev = '';
  foreach ($m as $i => $x) {
    if (($x[1] ?? '') !== '') {
      $w = $x[1];
      if (preg_match('/^(st[ae]r|began|begin|arriv|came|reach|in$)/', $w)) $side = 'in';
      elseif (preg_match('/^(end|fin|done|left|leave|out$|stop|till|until|til$)/', $w)) $side = 'out';
      elseif ($w === 'to' && $side === 'in') $side = 'out';
      elseif (preg_match('/^(from|work)/', $w)) $side = '';
      $prev = $w; continue;
    }
    $num = $x[3] ?? ''; $next = $m[$i + 1][1] ?? ''; $was = $prev; $prev = '';
    if ($num === '' || ($x[2] ?? '') === '$' || strlen($num) > 4) continue;
    if (preg_match('/^(h|hr|hrs|hour|hours|min|mins|minute|minutes|day|days|dollar|dollars|bucks|km|unit|units|feet|ft|inch|people|guys|extra)$/', $next)) continue;
    if (preg_match('/^(paid|pay|unit|apt|suite|phone|call|him|her|them|house|number|no)$/', $was)) continue;
    $ap = substr($x[5] ?? '', 0, 1); $frac = $x[4] ?? '';
    if ($frac !== '') { $h = (int) $num; $ms = strlen($frac) === 2 ? [(int) $frac] : ($frac === '5' ? [50, 30, 5] : [(int) $frac * 10, (int) $frac]); }
    elseif (strlen($num) >= 3) { $h = (int) substr($num, 0, -2); $ms = [(int) substr($num, -2)]; }
    else { $h = (int) $num; $ms = [0]; }
    if ($h > 23 || $h < 1) continue;
    $c = [];
    foreach ($ms as $n) if ($n < 60) {
      if ($h > 12) $c[] = $h * 60 + $n;
      elseif ($ap === 'a') $c[] = ($h % 12) * 60 + $n;
      elseif ($ap === 'p') $c[] = ($h % 12 + 12) * 60 + $n;
      else { $c[] = ($h % 12) * 60 + $n; $c[] = ($h % 12 + 12) * 60 + $n; }
    }
    if ($c) $out[] = [$side, $c];
  }
  return $out;
}
/** True when a time in the worker's own note is not one of the check in / out times of that day. */
function wh_note_differs(array $log): bool {
  $at = ['in' => [], 'out' => []];
  foreach ($log as $e) $at[$e['action'] === 'Check In' ? 'in' : 'out'][] = wh_min($e['time']);
  $at[''] = array_merge($at['in'], $at['out']);
  foreach (array_unique(array_column($log, 'notes')) as $n) foreach (wh_note_times($n) as [$side, $times]) {
    $hit = false;
    foreach ($at[$side] as $a) foreach ($times as $t) if (abs($a - $t) <= WH_NOTE_NEAR) $hit = true;
    if (!$hit) return true;
  }
  return false;
}
/** One day from its log entries + correction. */
function wh_day(string $date, array $log, ?array $ch, array $s): array {
  usort($log, fn($a, $b) => strcmp($a['time'], $b['time']) ?: $a['row'] <=> $b['row']);
  $ses = []; $open = null; $lastOut = ''; $ins = []; $outs = [];
  foreach ($log as $e) {
    if ($e['action'] === 'Check In') {
      if ($open === null) { $open = $e['time']; $ins[] = $e['time']; }
    } elseif ($open !== null) { $ses[] = [$open, $e['time']]; $outs[] = $lastOut = $e['time']; $open = null; }
    elseif ($e['time'] !== $lastOut) { $ses[] = [null, $e['time']]; $outs[] = $e['time']; }
  }
  if ($open !== null) $ses[] = [$open, null];
  $logStart = $ins[0] ?? ''; $logEnd = $outs ? end($outs) : '';
  if ($open !== null && $outs && $open > $logEnd) $logEnd = '';   // checked in again and never out
  $start = $ch && $ch['start'] !== '' ? $ch['start'] : $logStart;
  $end = $ch && $ch['end'] !== '' ? $ch['end'] : $logEnd;
  $fixed = $ch && ($ch['start'] !== '' || $ch['end'] !== '');
  $sum = function (array $x) { $m = 0; foreach ($x as [$a, $b]) $m += max(0, wh_min($b) - wh_min($a)); return $m; };
  $bad = (bool) array_filter($ses, fn($x) => $x[0] === null || $x[1] === null);
  $multi = !$bad && count($ses) > 1 && $sum($ses) >= WH_SHORT_MIN;
  $need = ''; $mins = null;
  if ($fixed && $start !== '' && $end !== '') {
    if ($multi) { $x = $ses; $x[0][0] = $start; $x[count($x) - 1][1] = $end; $mins = $sum($x); }
    else $mins = max(0, wh_min($end) - wh_min($start));
  } elseif ($log && !$bad) $mins = $sum($ses);
  if ($mins !== null && $mins < WH_SHORT_MIN) { $mins = null; $need = 'Check the time'; }
  if ($mins === null && !$need) {
    if (!$log && !$fixed) $need = 'Add the time';
    elseif ($start !== '' && $end === '') $need = $date === wh_today() ? 'Working now' : 'Forgot check out';
    elseif ($start === '' && $end !== '') $need = 'Forgot check in';
    else $need = 'Check the time';
  }
  $hours = $mins === null ? null : wh_r2($mins / 60);
  $calc = wh_calc($hours, $s);
  $ovr = $s['as'] === 'Paid' && $ch ? $ch['amount'] : null;
  if ($ovr !== null && $need !== 'Working now') $need = '';   // he entered the amount himself
  $uniq = fn(string $k) => implode('; ', array_unique(array_filter(array_column($log, $k), fn($x) => $x !== '' && $x !== 'Manual Entry')));
  $differs = wh_note_differs($log);
  return ['date' => $date, 'differs' => $differs, 'ok' => !empty($ch['ok']), 'start' => substr($start, 0, 5), 'end' => substr($end, 0, 5), 'logStart' => substr($logStart, 0, 5), 'logEnd' => substr($logEnd, 0, 5),
          'mins' => $mins === null ? null : round($mins, 4), 's' => $start !== '' ? round(wh_min($start), 4) : null, 'e' => $end !== '' ? round(wh_min($end), 4) : null, 'inLog' => (bool) $log, 'multi' => $multi,
          'break' => $hours !== null && $hours > WH_BREAK_AFTER ? 0.5 : 0, 'hours' => $hours, 'calc' => $calc, 'ovr' => $ovr, 'amount' => $ovr ?? $calc,
          'need' => $need, 'review' => $differs && !$fixed && empty($ch['ok']) && $need === '',
          'note' => $ch['note'] ?? '', 'logNote' => $uniq('notes'), 'job' => $uniq('job'),
          'edited' => (bool) $fixed];
}
/** Everything the page shows for one worker. */
function wh_worker(array $st, string $key): array {
  $set = wh_settings($st, $key);
  $w = $st['workers'][$key] ?? null;
  $ch = [];
  foreach ($st['changes'] as $c) if (wh_norm($c['worker']) === $key) $ch[$c['date']] = $c;
  $log = $st['log'][$key] ?? [];
  $pays = array_values(array_filter($st['payments'], fn($p) => wh_norm($p['worker']) === $key));
  usort($pays, fn($a, $b) => strcmp($a['to'], $b['to']));
  $paidTo = ''; $missed = [];
  foreach ($pays as $p) { if ($p['status'] === 'Paid') $paidTo = max($paidTo, $p['to']); elseif ($p['status'] === 'Missed') $missed[] = $p; }
  $dates = array_unique(array_merge(array_keys($log), array_keys($ch)));
  sort($dates);
  $today = wh_today(); $days = []; $skipped = [];
  foreach ($dates as $d) {
    if (!empty($ch[$d]['skip'])) { $skipped[] = $d; continue; }
    $x = wh_day($d, $log[$d] ?? [], $ch[$d] ?? null, wh_setting_at($set, $d));
    $x['paid'] = $paidTo !== '' && $d <= $paidTo && !array_filter($missed, fn($m) => $m['from'] <= $d && $d <= $m['to']);
    if ($x['paid']) $x['review'] = false;   // a paid day is finished
    $days[] = $x;
  }
  $saved = [];
  foreach ($st['periods'] as $p) if (wh_norm($p['worker']) === $key) $saved[$p['from'] . $p['to']] = $p;
  $cur = wh_setting_at($set, $today); $lastSet = $set[count($set) - 1];
  // "Not active" with a last day still to come: he works until then
  $status = $lastSet['status'] === 'Not active' && $lastSet['end'] !== '' && $lastSet['end'] >= $today ? 'Active' : $lastSet['status'];
  // Pay periods from the start date to today, or to the last day of a worker who has left. A day, payment or note outside that is never hidden.
  $all = array_filter(array_merge(array_column($days, 'date'), array_column($pays, 'from'), array_column($pays, 'to'), array_column($saved, 'from')));
  $first = min(array_merge($all, [$lastSet['start'] !== '' ? min($lastSet['start'], $today) : ($all ? min($all) : $today)]));
  $last = max(array_merge($all, [$status === 'Active' ? $today : ($lastSet['end'] !== '' ? $lastSet['end'] : ($all ? max($all) : $today))]));
  $shares = [];
  foreach ($pays as $i => $p) if (in_array($p['status'], ['Paid', 'Part'], true)) foreach (wh_split($p, $days, $set) as $on => $a) $shares[] = [$on, $a, $i];
  $periods = []; $d = $first;
  while ($d <= $last) {
    [$a, $b] = wh_period($set, $d);
    $in = array_filter($days, fn($x) => $x['date'] >= $a && $x['date'] <= $b);
    $p = ['from' => $a, 'to' => $b, 'len' => wh_diff($a, $b) + 1, 'days' => count(array_filter($in, fn($x) => $x['need'] === '')),
          'hours' => round(array_sum(array_column($in, 'hours')), 2), 'amount' => round(array_sum(array_column($in, 'amount')), 2)];
    $p['note'] = $saved[$a . $b]['note'] ?? ''; $p['cheque'] = wh_cheque_day($b);
    // What was paid for this period, and by which payments [number in the list, amount for this period]
    $mine = array_values(array_filter($shares, fn($x) => $x[0] >= $a && $x[0] <= $b));
    $p['paid'] = $mine ? round(array_sum(array_column($mine, 1)), 2) : null; $p['pays'] = array_map(fn($x) => [$x[2], $x[1]], $mine);
    $p['state'] = $paidTo >= $b || $mine && $in && max(array_column($in, 'date')) <= $paidTo && $b < $today ? 'Paid' : ($mine ? 'Part paid' : '');
    $periods[] = $p;
    $d = wh_add($b, 1);
  }
  return ['first' => $first, 'last' => $last, 'key' => $key, 'name' => $w['name'] ?? $set[0]['worker'], 'role' => $lastSet['role'], 'status' => $status, 'setStatus' => $lastSet['status'], 'startDate' => $lastSet['start'], 'endDate' => $lastSet['end'],
          'hasPin' => ($w['pin'] ?? '') !== '', 'canCheckIn' => $w ? $w['active'] : false, 'settings' => $set, 'now' => $cur,
          'days' => $days, 'skipped' => $skipped, 'periods' => $periods, 'payments' => $pays, 'paidTo' => $paidTo];
}
function wh_all(array $st): array {
  $out = [];
  foreach (array_keys($st['workers']) as $k) $out[] = wh_worker($st, $k);
  usort($out, fn($a, $b) => [$a['status'] !== 'Active', -count($a['days'])] <=> [$b['status'] !== 'Active', -count($b['days'])]);
  return $out;
}
/** Every worker keeps the colour he got first (a number in the page's list); a new one gets the next free number. */
function wh_colors(array $workers): array {
  $c = $was = wh_read('hours-colors.json');
  foreach ($workers as $w) if (!isset($c[$w['key']])) for ($n = 0; ; $n++) if (!in_array($n, $c, true)) { $c[$w['key']] = $n; break; }
  if ($c !== $was) wh_write('hours-colors.json', $c);
  return $c;
}
function wh_view_tab(string $name): string { return WH_VIEW_PREFIX . mb_substr(trim(str_replace(['[', ']', '*', '?', '/', '\\', ':'], '-', $name)), 0, 80); }
/** The answer the page gets. PINs are never in it (the Manage window asks for one worker's PIN). */
function wh_payload(array $st): array {
  $u = wh_read('hours-undo.json');
  if ($u && ($u['sig'] ?? '') !== wh_store_sig($st)) $u = [];   // the sheet has moved on: that change can't be undone any more
  $all = wh_all($st);
  return ['workers' => $all, 'colors' => wh_colors($all), 'today' => wh_today(), 'copy' => WH_IS_COPY, 'cheque' => WH_CHEQUE_URL,
          'sheet' => 'https://docs.google.com/spreadsheets/d/' . WH_SHEET_ID . '/edit',
          'view' => (object) wh_read('hours-view.json'),
          'undo' => $u && empty($u['used']) ? ['label' => $u['label'], 'at' => $u['at']] : null];
}

// ---------------- Rows written to our tabs ----------------
function wh_rows(array $st): array {
  $by = function (array $a, string $f) { usort($a, fn($x, $y) => strcasecmp($x['worker'], $y['worker']) ?: strcmp($y[$f], $x[$f])); return $a; };
  $per = [];
  foreach (wh_all($st) as $w) foreach (array_reverse($w['periods']) as $p) {
    if (!$p['days'] && $p['note'] === '' && !array_filter($w['days'], fn($d) => $d['date'] >= $p['from'] && $d['date'] <= $p['to'])) continue;
    $per[] = [$w['name'], $p['from'], $p['to'], $p['days'], $p['hours'], $w['now']['as'] === 'Paid' ? $p['amount'] : '',
              $p['state'], $p['paid'] ?? '', $p['paid'] !== null && abs($p['amount'] - $p['paid']) > 0.004 ? round($p['amount'] - $p['paid'], 2) : '', $p['note']];
  }
  return [
    WH_SET_TAB => array_map(fn($s) => [$s['worker'], $s['from'], $s['as'], $s['type'], $s['rate'], $s['period'], $s['role'], $s['start'], $s['end'], $s['status']], $by($st['settings'], 'from')),
    WH_DAY_TAB => array_map(fn($c) => [$c['worker'], $c['date'], $c['start'], $c['end'], $c['amount'], $c['skip'] ? 'Not a work day' : '', !empty($c['ok']) ? 'Time is right' : '', $c['note'], $c['saved']], $by($st['changes'], 'date')),
    WH_PAY_TAB => array_map(fn($p) => [$p['worker'], $p['from'], $p['to'], $p['amount'], $p['status'], $p['on'], $p['note'], $p['marked'] ?? '', $p['split'] ?? ''], $by($st['payments'], 'to')),
    WH_PER_TAB => $per,
  ];
}
const WH_FORMAT = 9;   // raise it when the look of the tabs changes: every tab is then written again once
const WH_WIDTHS = [WH_SET_TAB => [140, 140, 110, 90, 90, 100, 150, 140, 140, 90], WH_DAY_TAB => [140, 140, 110, 110, 110, 120, 160, 300, 130],
                   WH_PER_TAB => [140, 140, 140, 100, 95, 110, 80, 105, 105, 380], WH_PAY_TAB => [140, 140, 140, 100, 80, 140, 380, 140, 260]];
const WH_GUIDE = [
  ['Days - (worker name)', 'Every day this worker worked: check in, check out, hours and amount. Newest on top, a grey line after each pay period. Red = please review.'],
  [WH_PER_TAB, 'One line for each worker and pay period: days, hours, amount, what was paid for it, and your note.'],
  [WH_PAY_TAB, 'Every payment as it was made. A later change of a day does not change it.'],
  [WH_DAY_TAB, 'Only what you changed on the dashboard: times, amounts, your notes.'],
  [WH_SET_TAB, 'Pay settings of each worker, and from which day they count.'],
  [WH_WORKERS_TAB, 'Names and check-in PINs. The check-in page uses this list.'],
  [WH_LOG_TAB, 'Every check in and check out, exactly as the worker sent it.'],
  null,
  ['How to change something', 'Use the dashboard: fatehplumelec.com/hours. The tabs above then change by themselves.'],
  ['How pay is counted', 'Flat day: under 4 hours = half day, 4 to 6.5 hours = hours x (rate / 8), over 6.5 hours = full day. Hourly: 30 min break comes off when the day is over 6 hours.'],
  ['Grey tabs', 'Old tabs from the earlier sheet. Nothing uses them any more.'],
];

/** Keeps the clean tabs in step with the data. Writes only the tabs that changed. */
function wh_sync(array $st): int {
  $meta = wh_meta(); $sig = wh_read('hours-sync.json'); $req = []; $n = 0;
  $fresh = ($sig['format'] ?? 0) !== WH_FORMAT;
  if ($fresh) $st = wh_fill_splits(wh_one_payment($st));
  $all = wh_rows($st);
  $want = [];
  foreach (wh_all($st) as $w) {
    $rows = []; $red = []; $prev = '';
    foreach (array_reverse($w['days']) as $d) {
      $p = wh_period($w['settings'], $d['date'])[0];
      if ($prev !== '' && $p !== $prev) $rows[] = null;   // one blank line after each pay period
      $prev = $p;
      $look = $d['need'] !== '' ? $d['need'] : ($d['review'] ? 'Review note' : '');
      if ($look !== '' && $look !== 'Working now') $red[] = count($rows);
      $rows[] = [$d['date'], $d['start'], $d['end'], $d['break'] ? $d['break'] * 60 : '', $d['hours'], $d['calc'], $d['ovr'], $d['amount'], $d['paid'] ? 'Paid' : '', $look,
                 implode(' · ', array_filter([$d['note'], $d['job'], $d['logNote']]))];
    }
    $want[wh_view_tab($w['name'])] = [WH_VIEW_COLS, $rows, $red, [140, 85, 85, 65, 65, 125, 115, 105, 60, 120, 380]];
  }
  $want[WH_PER_TAB] = [WH_COLS[WH_PER_TAB], $all[WH_PER_TAB], [], WH_WIDTHS[WH_PER_TAB]];
  // Our data tabs are written when something is saved; here only if one is missing, not a table yet, or has the old look
  foreach (WH_STORE as $t) if (empty($meta[$t]['table']) || $fresh) { $req = array_merge($req, wh_table_requests($meta, $t, WH_COLS[$t], $all[$t], [], WH_WIDTHS[$t], '', $fresh)); $n++; }
  $want[WH_GUIDE_TAB] = [['Tab' => 'TEXT', 'What is in it' => 'TEXT'], WH_GUIDE, [], [220, 980]];
  foreach ($want as $tab => [$cols, $rows, $red, $widths]) {
    $h = sha1(json_encode([WH_FORMAT, $rows, $red]));
    if (isset($meta[$tab]) && ($sig[$tab] ?? '') === $h) continue;
    $req = array_merge($req, wh_table_requests($meta, $tab, $cols, $rows, $red, $widths, '', $fresh));
    $sig[$tab] = $h; $n++;
  }
  // After the last day the check-in page's list says "not active" too (the check-in page itself looks at the last day)
  foreach ($st['workers'] as $k => $w) if ($w['active'] && isset($st['wcols']['active'])) {
    $s = wh_settings($st, $k); $s = end($s);
    if ($s['status'] === 'Not active' && $s['end'] !== '' && $s['end'] < wh_today()) { $req = array_merge($req, wh_worker_requests($st, $w['row'], ['active' => false])); $n++; }
  }
  $sig['format'] = WH_FORMAT;
  if ($req) { wh_api('POST', ':batchUpdate', ['requests' => $req]); wh_write('hours-sync.json', $sig); }
  return $n;
}

// ---------------- Saving (every change can be undone once) ----------------
const WH_STORE = ['settings' => WH_SET_TAB, 'changes' => WH_DAY_TAB, 'payments' => WH_PAY_TAB];
function wh_store_sig(array $st): string { return sha1(json_encode(array_intersect_key(wh_rows($st), array_flip(array_values(WH_STORE))))); }
function wh_store_requests(array $before, array $after): array {
  $a = wh_rows($before); $b = wh_rows($after); $meta = wh_meta(); $req = [];
  foreach (array_merge(array_values(WH_STORE), [WH_PER_TAB]) as $t) if ($a[$t] !== $b[$t] || !isset($meta[$t])) $req = array_merge($req, wh_table_requests($meta, $t, WH_COLS[$t], $b[$t], [], WH_WIDTHS[$t]));
  return $req;
}
/** Cells of the Workers tab (the check-in page's list) for one worker. */
function wh_worker_requests(array $st, int $row, array $vals): array {
  $id = wh_meta()[WH_WORKERS_TAB]['id']; $req = [];
  foreach ($vals as $n => $v) {
    $c = $n === 'name' ? 0 : ($st['wcols'][$n] ?? -1);
    if ($c < 0) continue;
    $uv = $v === '' || $v === null ? new stdClass() : (is_bool($v) ? ['boolValue' => $v] : (is_float($v) || is_int($v) ? ['numberValue' => $v] : ['stringValue' => $v]));
    $req[] = ['updateCells' => ['start' => ['sheetId' => $id, 'rowIndex' => $row - 1, 'columnIndex' => $c], 'fields' => 'userEnteredValue',
              'rows' => [['values' => [['userEnteredValue' => $uv]]]]]];
  }
  return $req;
}
/**
 * $edit gets the state and returns [new state, label, worker cells or null].
 * worker cells: ['row' => 7, 'set' => [...], 'back' => [...]] for the Workers tab.
 */
function wh_commit(callable $edit): array {
  return wh_locked(function () use ($edit) {
    if ((wh_read('hours-sync.json')['format'] ?? 0) !== WH_FORMAT) wh_sync(wh_load());   // the tabs get their new columns first
    $old = wh_load();
    [$new, $label, $cells] = $edit($old) + [2 => null];
    $new = wh_fill_splits($new);
    $req = wh_store_requests($old, $new);
    if ($cells) $req = array_merge($req, wh_worker_requests($old, $cells['row'], $cells['set']));
    if ($req) wh_api('POST', ':batchUpdate', ['requests' => $req]);
    wh_write('hours-undo.json', ['label' => $label, 'at' => bk_sheet_now(), 'sig' => wh_store_sig($new), 'cells' => $cells,
      'before' => ['settings' => $old['settings'], 'changes' => $old['changes'], 'payments' => $old['payments'], 'periods' => $old['periods']]]);
    wh_log('saved: ' . $label);
    return wh_payload($cells ? wh_load() : $new);
  });
}
function wh_undo(): array {
  return wh_locked(function () {
    $u = wh_read('hours-undo.json');
    if (!$u || !empty($u['used'])) throw new RuntimeException('Nothing to undo.');
    $old = wh_load();
    if (wh_store_sig($old) !== $u['sig']) throw new RuntimeException('The sheet was changed by hand after that save, so Undo is not safe. Change it here instead.');
    $new = array_merge($old, $u['before']);
    $req = wh_store_requests($old, $new);
    if ($u['cells']) $req = array_merge($req, wh_worker_requests($old, $u['cells']['row'], $u['cells']['back']));
    if (isset($u['cells']['set']['name'])) {   // a new worker taken back: their made-by-us tab goes too
      $tab = wh_view_tab($u['cells']['set']['name']); $m = wh_meta()[$tab] ?? null;
      if ($m) { $req[] = ['deleteSheet' => ['sheetId' => $m['id']]]; $sig = wh_read('hours-sync.json'); unset($sig[$tab]); wh_write('hours-sync.json', $sig); }
    }
    if ($req) wh_api('POST', ':batchUpdate', ['requests' => $req]);
    $u['used'] = true; wh_write('hours-undo.json', $u);
    wh_log('undone: ' . $u['label']);
    return wh_payload(wh_load());
  });
}
function wh_need_worker(array $st, $key): string {
  $k = wh_norm((string) $key);
  if ($k === '' || !isset($st['workers'][$k])) throw new RuntimeException('Worker not found in the sheet.');
  return $k;
}

/** Corrected times, override amounts, added / removed days, notes. */
function wh_save_days(array $in): array {
  return wh_commit(function (array $st) use ($in) {
    $k = wh_need_worker($st, $in['worker'] ?? ''); $name = $st['workers'][$k]['name'];
    $list = array_slice((array) ($in['days'] ?? []), 0, 400);
    $notes = array_slice(array_filter((array) ($in['periods'] ?? [$in['period'] ?? null]), 'is_array'), 0, 60);   // notes of pay periods
    if (!$list && !$notes) throw new RuntimeException('Nothing to save.');
    foreach ($list as $x) {
      $d = wh_pdate($x['date'] ?? '');
      if ($d === '' || $d > wh_today()) throw new RuntimeException('Check the date: a day in the future cannot be saved.');
      $at = null;
      foreach ($st['changes'] as $i => $c) if (wh_norm($c['worker']) === $k && $c['date'] === $d) $at = $i;
      $c = $at === null ? ['worker' => $name, 'date' => $d, 'start' => '', 'end' => '', 'amount' => null, 'skip' => false, 'ok' => false, 'note' => '', 'saved' => ''] : $st['changes'][$at];
      $log = $st['log'][$k][$d] ?? [];
      $raw = wh_day($d, $log, null, wh_setting_at(wh_settings($st, $k), $d));
      foreach (['start' => 'logStart', 'end' => 'logEnd'] as $f => $orig) if (array_key_exists($f, $x)) {
        $t = trim((string) $x[$f]);
        if ($t !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t)) throw new RuntimeException('Check the time on ' . $d . '.');
        $c[$f] = $t === $raw[$orig] ? '' : $t;
      }
      if (array_key_exists('amount', $x)) {
        $a = $x['amount'] === '' || $x['amount'] === null ? null : wh_num($x['amount']);
        if ($x['amount'] !== '' && $x['amount'] !== null && ($a === null || $a < 0 || $a > 100000)) throw new RuntimeException('Check the amount on ' . $d . '.');
        $c['amount'] = $a === null ? null : round($a, 2);
      }
      if (array_key_exists('note', $x)) $c['note'] = wh_text($x['note']);
      if (array_key_exists('skip', $x)) $c['skip'] = (bool) $x['skip'];
      if (array_key_exists('ok', $x)) $c['ok'] = (bool) $x['ok'];
      $s = $c['start'] !== '' ? $c['start'] : substr($raw['logStart'], 0, 5); $e = $c['end'] !== '' ? $c['end'] : substr($raw['logEnd'], 0, 5);
      if (($c['start'] !== '' || $c['end'] !== '') && $s !== '' && $e !== '' && wh_min($e) <= wh_min($s)) throw new RuntimeException('End time must be after the start time on ' . $d . '.');
      $c['saved'] = bk_sheet_now();
      $empty = $c['start'] === '' && $c['end'] === '' && $c['amount'] === null && $c['note'] === '' && !$c['skip'] && !$c['ok'];
      if (!$log && $c['skip']) $empty = true;   // an added day that is removed again
      if ($at !== null) array_splice($st['changes'], $at, 1);
      if (!$empty) $st['changes'][] = $c;
    }
    foreach ($notes as $pn) {
      $from = wh_pdate($pn['from'] ?? ''); $to = wh_pdate($pn['to'] ?? '');
      if (!array_filter(wh_worker($st, $k)['periods'], fn($p) => $p['from'] === $from && $p['to'] === $to)) throw new RuntimeException('Pay period not found. Reload the page.');
      $st['periods'] = array_values(array_filter($st['periods'], fn($r) => !(wh_norm($r['worker']) === $k && $r['from'] === $from && $r['to'] === $to)));
      if (($note = wh_text($pn['note'] ?? '', 500)) !== '') $st['periods'][] = ['worker' => $name, 'from' => $from, 'to' => $to, 'note' => $note];
    }
    return [$st, $name . ': ' . ($list ? count($list) . (count($list) === 1 ? ' day' : ' days') . ' changed' : 'period note')];
  });
}
/** Which sections of the page he left open or closed; phone and computer each have their own. */
function wh_save_view(array $in): void {
  $kind = ($in['kind'] ?? '') === 'phone' ? 'phone' : 'desk';
  wh_locked(function () use ($in, $kind) {
    $v = wh_read('hours-view.json');
    foreach (['period', 'days', 'more', 'job', 'tools'] as $x) if (isset($in['open'][$x])) $v[$kind][$x] = (bool) $in['open'][$x];
    wh_write('hours-view.json', $v);
  });
}
/** "Paid up to": one row in Payments for each pay period from the last paid day to this date. */
function wh_save_paid(array $in): array {
  return wh_commit(function (array $st) use ($in) {
    $k = wh_need_worker($st, $in['worker'] ?? ''); $w = wh_worker($st, $k); $name = $w['name'];
    if (!empty($in['remove'])) {   // take back the last "paid" mark
      $at = null;
      foreach ($st['payments'] as $i => $p) if (wh_norm($p['worker']) === $k && $p['status'] === 'Paid' && ($at === null || $p['to'] > $st['payments'][$at]['to'])) $at = $i;
      if ($at === null) throw new RuntimeException('Nothing is marked paid.');
      $to = $st['payments'][$at]['to'];
      array_splice($st['payments'], $at, 1);
      return [$st, "$name: paid mark up to " . wh_dt($to)->format('M j') . ' removed'];
    }
    $to = wh_pdate($in['to'] ?? '');
    if ($to === '' || $to > wh_today() || $to <= $w['paidTo']) throw new RuntimeException('Already paid up to that day.');
    $by = [];
    foreach ($w['days'] as $d) if ($d['date'] > $w['paidTo'] && $d['date'] <= $to) { [$a, $b] = wh_period($w['settings'], $d['date']); $by[$a]['to'] = $b; $by[$a]['days'][] = $d; }
    if (!$by) throw new RuntimeException('No work days to pay here.');
    $note = wh_text($in['note'] ?? ''); $lines = array_column(array_filter((array) ($in['lines'] ?? []), 'is_array'), null, 'from');
    foreach ($by as $a => $x) {
      $l = $lines[$a] ?? []; $end = min($x['to'], $to); $sum = round(array_sum(array_column($x['days'], 'amount')), 2); $part = null;
      foreach ($st['payments'] as $i => $p) if (wh_norm($p['worker']) === $k && $p['status'] === 'Part' && $p['from'] >= $a && $p['from'] <= $x['to']) { $sum = round($sum - $p['amount'], 2); $part = $i; }
      $amount = array_key_exists('amount', $l) ? wh_paid_amount($l['amount']) : max(0, $sum);
      if ($part !== null && $amount < 0.005) { $st['payments'][$part]['status'] = 'Paid'; $st['payments'][$part]['to'] = $end; $st['payments'][$part]['marked'] = wh_today(); continue; }   // all of it was paid ahead
      $st['payments'][] = ['worker' => $name, 'from' => min(array_column($x['days'], 'date')), 'to' => $end, 'status' => 'Paid', 'marked' => wh_today(), 'split' => '', 'note' => $note, 'amount' => $amount,
        'on' => array_key_exists('on', $l) ? wh_pdate($l['on']) : wh_cheque_day($x['to'])];
    }
    foreach ($st['payments'] as $i => $p) if (wh_norm($p['worker']) === $k && $p['status'] === 'Missed' && $p['to'] <= $to && !empty($in['missed'])) { $st['payments'][$i]['status'] = 'Paid'; $st['payments'][$i]['marked'] = wh_today(); }
    return [$st, "$name: paid up to " . wh_dt($to)->format('M j')];
  });
}
function wh_paid_amount($v): float {
  $a = wh_num($v);
  if ($a === null || $a < 0 || $a > 1000000) throw new RuntimeException('Check the paid amount.');
  return round($a, 2);
}
/** One more payment for a pay period, such as an advance. "Part" until the period is paid in full or marked paid. */
function wh_add_payment(array $in): array {
  return wh_commit(function (array $st) use ($in) {
    $k = wh_need_worker($st, $in['worker'] ?? ''); $w = wh_worker($st, $k); $q = null;
    foreach ($w['periods'] as $x) if ($x['from'] === ($in['from'] ?? '')) $q = $x;
    if (!$q) throw new RuntimeException('Pay period not found. Reload the page.');
    $a = wh_paid_amount($in['amount'] ?? '');
    if ($a < 0.005) throw new RuntimeException('Enter the amount.');
    if (($in['on'] ?? '') !== '' && wh_pdate($in['on']) === '') throw new RuntimeException('Check the paid date.');
    $before = array_filter($w['days'], fn($d) => $d['date'] > $w['paidTo'] && $d['date'] < $q['from'] && $d['amount'] > 0);   // an older period still to pay
    $full = $q['to'] <= $w['paidTo'] || $q['to'] < wh_today() && !$before && $q['amount'] > 0 && $a + (float) $q['paid'] > $q['amount'] - 0.005;
    $st['payments'][] = ['worker' => $w['name'], 'from' => $q['from'], 'to' => $q['to'], 'amount' => $a, 'status' => $full ? 'Paid' : 'Part', 'on' => wh_pdate($in['on'] ?? ''), 'note' => wh_text($in['note'] ?? ''), 'marked' => wh_today(), 'split' => ''];
    return [$st, $w['name'] . ': payment for ' . wh_dt($q['from'])->format('M j') . ' to ' . wh_dt($q['to'])->format('M j') . ' added'];
  });
}
/** One payment corrected by hand: its amount, the day it was paid, cash / cheque number; or taken out. */
function wh_save_payment(array $in): array {
  if (!empty($in['add'])) return wh_add_payment($in);
  return wh_commit(function (array $st) use ($in) {
    $k = wh_need_worker($st, $in['worker'] ?? ''); $old = wh_num($in['was'] ?? ''); $at = null;
    foreach ($st['payments'] as $i => $p) if (wh_norm($p['worker']) === $k && $p['from'] === ($in['from'] ?? '') && $p['to'] === ($in['to'] ?? '') && abs((float) $p['amount'] - (float) $old) < 0.005 && $p['on'] === ($in['wasOn'] ?? $p['on'])) $at = $i;
    if ($at === null) throw new RuntimeException('This payment has changed. Reload the page.');
    if (!empty($in['remove'])) { $p = $st['payments'][$at]; array_splice($st['payments'], $at, 1); return [$st, $st['workers'][$k]['name'] . ': payment of $' . number_format($p['amount'], 2) . ' removed']; }
    $p = &$st['payments'][$at]; $a = wh_paid_amount($in['amount'] ?? '');
    if (($in['on'] ?? '') !== '' && wh_pdate($in['on']) === '') throw new RuntimeException('Check the paid date.');
    if ($p['split'] !== '' && abs($a - $p['amount']) > 0.004) {   // a payment over two periods: the difference goes to the last one
      $s = wh_split($p, [], []); $l = array_key_last($s); $s[$l] = round($s[$l] + $a - $p['amount'], 2);
      $p['split'] = implode('; ', array_map(fn($d, $x) => $d . ': ' . number_format($x, 2, '.', ''), array_keys($s), $s));
    }
    $p['amount'] = $a; $p['on'] = wh_pdate($in['on'] ?? ''); $p['note'] = wh_text($in['note'] ?? '');
    return [$st, $st['workers'][$k]['name'] . ': payment ' . wh_dt($p['from'])->format('M j') . ' to ' . wh_dt($p['to'])->format('M j') . ' changed'];
  });
}
/** Manage worker / new worker. */
function wh_save_worker(array $in): array {
  return wh_commit(function (array $st) use ($in) {
    $new = !empty($in['new']);
    $name = wh_text($in['name'] ?? '', 60); $k = wh_norm($name);
    if ($k === '' || !preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .\'-]*$/u', $name)) throw new RuntimeException('Enter the worker name (letters only).');
    if ($new && isset($st['workers'][$k])) throw new RuntimeException('A worker with this name is already in the list.');
    if (!$new) { wh_need_worker($st, $name); $name = $st['workers'][$k]['name']; }
    $pick = function (string $f, array $ok) use ($in) { $v = (string) ($in[$f] ?? ''); if (!in_array($v, $ok, true)) throw new RuntimeException("Choose: $f"); return $v; };
    $as = $pick('as', ['Paid', 'Unpaid', 'Co-op student']); $type = $pick('type', ['Flat day', 'Hourly']);
    $period = $pick('period', ['Weekly', 'Biweekly']); $status = $pick('status', ['Active', 'Not active']);
    $rate = ($in['rate'] ?? '') === '' ? null : wh_num($in['rate']);
    if (($in['rate'] ?? '') !== '' && ($rate === null || $rate < 0 || $rate > 10000)) throw new RuntimeException('Check the rate.');
    if ($as === 'Paid' && $new && !$rate) throw new RuntimeException('Enter the rate.');
    $role = wh_text($in['role'] ?? '', 60);
    $start = wh_pdate($in['start'] ?? ''); $end = wh_pdate($in['end'] ?? '');
    if ($status === 'Active') $end = '';
    elseif ($end === '') throw new RuntimeException('Choose the last day.');
    if ($start !== '' && $end !== '' && $end < $start) throw new RuntimeException('The last day is before the start date.');
    $works = $status === 'Active' || $end >= wh_today();   // the PIN works up to the last day
    $pin = trim((string) ($in['pin'] ?? '')); $hasPin = array_key_exists('pin', $in);
    if ($hasPin) {
      if (!preg_match('/^\d{4,8}$/', $pin)) throw new RuntimeException('The PIN must be 4 to 8 numbers.');
      foreach ($st['workers'] as $kk => $w) if ($kk !== $k && $w['pin'] === $pin) throw new RuntimeException('Another worker already uses this PIN. Pick another one.');
    }
    // Pay settings with the date they start from
    $set = $new ? [] : wh_settings($st, $k);
    $pay = ['as' => $as, 'type' => $type, 'rate' => $as === 'Paid' ? $rate : null, 'period' => $period];
    if ($new) $set = [$pay + ['worker' => $name, 'from' => '']];
    else {
      $last = $set[count($set) - 1];
      $same = $last['as'] === $as && $last['type'] === $type && (float) $last['rate'] === (float) $pay['rate'] && $last['period'] === $period;
      if (!$same) {
        $from = ($in['applyFrom'] ?? '') === 'start' ? '' : wh_pdate($in['applyFrom'] ?? '');
        if ($from === '' && ($in['applyFrom'] ?? '') !== 'start') throw new RuntimeException('Choose from which day the change applies.');
        $keep = array_values(array_filter($set, fn($s) => $from !== '' && ($s['from'] === '' || $s['from'] < $from)));
        // "Existing days too" with a new pay period: all older days are grouped the new way as well
        if ($from === $last['from']) foreach ($keep as $i => $s) $keep[$i]['period'] = $period;
        $set = array_merge($keep, [$pay + ['worker' => $name, 'from' => $from]]);
      }
    }
    $st['settings'] = array_values(array_filter($st['settings'], fn($s) => wh_norm($s['worker']) !== $k));
    foreach ($set as $s) $st['settings'][] = array_merge($s, ['worker' => $name, 'role' => $role, 'start' => $start, 'end' => $end, 'status' => $status]);
    // The check-in page's list gets the settings that count today
    $now = wh_setting_at(wh_settings($st, $k), wh_today());
    $vals = ['active' => $works, 'role' => $now['as'] === 'Co-op student' ? 'Co-op Student' : $role,
             'pay type' => $now['as'] === 'Paid' ? ($now['type'] === 'Hourly' ? 'Hourly' : 'Flat Day') : 'Unpaid', 'rate' => $now['rate'] ?? ''];
    if ($hasPin) $vals['pin'] = $pin;
    if ($new) {
      $rows = array_column($st['workers'], 'row'); $row = $rows ? max($rows) + 1 : 2;
      $cells = ['row' => $row, 'set' => ['name' => $name] + $vals, 'back' => ['name' => '', 'pin' => '', 'active' => '', 'role' => '', 'pay type' => '', 'rate' => '']];
      $st['workers'][$k] = ['name' => $name, 'row' => $row, 'pin' => $pin, 'active' => $works, 'role' => $role, 'ptype' => $vals['pay type'], 'rate' => $rate, 'start' => $start];
      return [$st, "New worker: $name", $cells];
    }
    $w = $st['workers'][$k];
    $back = ['active' => $w['active'], 'role' => $w['role'], 'pay type' => $w['ptype'], 'rate' => $w['rate'] ?? ''] + ($hasPin ? ['pin' => $w['pin']] : []);
    if (!$w['ptype'] && $now['as'] === 'Paid' && !$now['rate']) unset($vals['pay type'], $back['pay type']);
    return [$st, "$name: settings changed", ['row' => $w['row'], 'set' => $vals, 'back' => $back]];
  });
}
