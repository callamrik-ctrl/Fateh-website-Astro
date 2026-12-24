<?php
// Worker check in / out: the page checkin.fatehplumelec.com sends here (repo Worker-Check-in-, config.js apiUrl).
// Same rules and same answers as the Google Apps Script it replaced, but it writes to the new sheet's "Time Log".
//   PING / CHECK_STATUS (pin) / CHECK_IN / CHECK_OUT (pin, name, job, notes, location ...)
// POST only, so a PIN never lands in a web address or a server log.
require __DIR__ . '/_hours.php';

const CI_ORIGINS = ['https://checkin.fatehplumelec.com', 'https://fatehplumelec.com'];
const CI_MAX_WRONG = 20, CI_WINDOW = 900;   // wrong PINs from one connection in 15 minutes

$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
header('Vary: Origin');
if (in_array($origin, CI_ORIGINS, true)) header("Access-Control-Allow-Origin: $origin");
elseif (!bk_mock()) bk_json(['ok' => false, 'message' => 'Not allowed'], 403);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') bk_json(['ok' => false, 'message' => 'Not allowed'], 405);

function ci_fail(string $msg, string $next = ''): array { return ['ok' => false, 'message' => $msg] + ($next ? ['nextAction' => $next] : []); }

/** Wrong PINs per connection; $add counts one more. */
function ci_wrong(bool $add = false): bool {
  $all = wh_read('checkin-wrong.json'); $now = time(); $k = md5(bk_client_ip());
  foreach ($all as $i => $l) { $all[$i] = array_values(array_filter($l, fn($t) => $t > $now - CI_WINDOW)); if (!$all[$i]) unset($all[$i]); }
  if ($add) { $all[$k][] = $now; wh_write('checkin-wrong.json', $all); }
  return count($all[$k] ?? []) >= CI_MAX_WRONG;
}

/** Workers and Time Log as the sheet shows them. */
function ci_load(): array {
  $r = wh_api('GET', '/values:batchGet?ranges=' . rawurlencode(wh_q(WH_WORKERS_TAB) . '!A:I') . '&ranges=' . rawurlencode(wh_q(WH_LOG_TAB) . '!A:N'));
  return [$r['valueRanges'][0]['values'] ?? [], $r['valueRanges'][1]['values'] ?? []];
}
function ci_cols(array $head): array {
  $head = array_map(fn($h) => strtolower(trim((string) $h)), $head); $out = [];
  foreach (['timestamp', 'date', 'time', 'action', 'name', 'job', 'notes', 'latitude', 'longitude', 'accuracy meters', 'map link', 'worker local time', 'worker timezone', 'device'] as $n)
    foreach ($head as $i => $h) if (!isset($out[$n]) && ($h === $n || str_starts_with($h, "$n "))) $out[$n] = $i;
  foreach (['date', 'time', 'action', 'name'] as $n) if (!isset($out[$n])) throw new RuntimeException("Time Log is missing the \"$n\" column.");
  return $out;
}
/** ['name' => ..., 'blocked' => bool] or null */
function ci_worker(array $rows, string $name, string $pin): ?array {
  $head = array_map(fn($h) => strtolower(trim((string) $h)), $rows[0] ?? []);
  $p = array_search('pin', $head, true); $a = array_search('active', $head, true);
  if ($p === false) throw new RuntimeException('Workers is missing the PIN column.');
  foreach (array_slice($rows, 1) as $r) {
    $n = trim((string) ($r[0] ?? '')); $has = trim((string) ($r[$p] ?? ''));
    if ($n === '' || $has === '' || !hash_equals($has, $pin) || ($name !== '' && wh_norm($name) !== wh_norm($n))) continue;
    return ['name' => $n, 'blocked' => $a !== false && strtoupper(trim((string) ($r[$a] ?? ''))) === 'FALSE'];
  }
  return null;
}
/** Newest entry of this worker. A check in from an earlier day that was never closed counts as closed. */
function ci_status(array $log, array $c, string $name): array {
  $best = ''; $action = ''; $day = '';
  foreach (array_slice($log, 1) as $r) {
    if (wh_norm((string) ($r[$c['name']] ?? '')) !== wh_norm($name)) continue;
    $d = wh_pdate($r[$c['date']] ?? ''); $t = wh_ptime($r[$c['time']] ?? '');
    if ($d === '' || $t === '') continue;
    if (strlen($t) === 5) $t .= ':00';
    if ("$d $t" > $best) { $best = "$d $t"; $day = $d; $action = trim((string) ($r[$c['action']] ?? '')); }
  }
  if ($action === 'Check In' && $day < wh_today()) return ['Check Out', true];
  return [$action, false];
}
/** Requests that put one entry in its place: newest on top, one blank line between weeks (Monday to Sunday). */
function ci_insert(int $sheet, array $log, array $c, DateTimeImmutable $now, array $vals): array {
  $week = fn(string $d) => wh_add($d, 1 - (int) wh_dt($d)->format('N'));
  $date = $now->format('Y-m-d'); $key = $date . ' ' . $now->format('H:i:s'); $wk = $week($date);
  $prev = $target = null;   // rows of the sheet (1 = headings)
  foreach (array_slice($log, 1) as $i => $r) {
    $d = wh_pdate($r[$c['date']] ?? ''); $t = wh_ptime($r[$c['time']] ?? '');
    if ($d === '' || $t === '') continue;
    if (strlen($t) === 5) $t .= ':00';
    $x = ['row' => $i + 2, 'week' => $week($d)];
    if ("$d $t" <= $key) { $target = $x; break; }
    $prev = $x;
  }
  $blank = fn(int $row) => !array_filter($log[$row - 1] ?? [], fn($v) => trim((string) $v) !== '');
  $before = $after = false;
  if (!$target) { $at = $prev ? $prev['row'] + 1 : 2; $before = $prev && $prev['week'] !== $wk; }
  elseif ($prev && $prev['week'] === $wk) { $at = $prev['row'] + 1; $after = $target['week'] !== $wk && !$blank($at); }
  elseif ($target['week'] === $wk) { $at = $target['row']; $before = $prev && !$blank($at - 1); }
  else { $at = $target['row']; $after = true; $before = $prev && !$blank($at - 1); }
  $n = 1 + (int) $before + (int) $after;
  $cells = array_fill(0, 14, new stdClass());
  $put = function (string $k, $v, array $fmt = []) use (&$cells, $c) {
    if (!isset($c[$k]) || $v === '' || $v === null) return;
    $cells[$c[$k]] = ['userEnteredValue' => is_string($v) ? ['stringValue' => $v] : ['numberValue' => $v]] + ($fmt ? ['userEnteredFormat' => ['numberFormat' => $fmt]] : []);
  };
  $serial = wh_serial($date);
  $put('timestamp', round($serial + ((int) $now->format('H') * 3600 + (int) $now->format('i') * 60 + (int) $now->format('s')) / 86400, 8), ['type' => 'DATE_TIME', 'pattern' => 'm/d/yyyy hh:mm:ss']);
  $put('date', $serial, ['type' => 'DATE', 'pattern' => 'ddd mmm d yyyy']);
  $put('time', $now->format('H:i:s'), ['type' => 'TEXT', 'pattern' => '@']);
  foreach ($vals as $k => $v) $put($k, $v);
  return [
    ['insertDimension' => ['range' => ['sheetId' => $sheet, 'dimension' => 'ROWS', 'startIndex' => $at - 1, 'endIndex' => $at - 1 + $n], 'inheritFromBefore' => false]],
    ['updateCells' => ['range' => ['sheetId' => $sheet, 'startRowIndex' => $at - 1, 'endRowIndex' => $at - 1 + $n, 'startColumnIndex' => 0, 'endColumnIndex' => 14], 'fields' => 'userEnteredValue,userEnteredFormat',
      'rows' => array_merge($before ? [new stdClass()] : [], [['values' => $cells]], $after ? [new stdClass()] : [])]],
  ];
}

function ci_handle(array $in): array {
  $g = fn(string $k, int $max = 300) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max);
  $action = $g('action'); $name = $g('name', 80); $pin = $g('pin', 20);
  if ($action === 'PING') { ci_load(); return ['ok' => true]; }
  if (!in_array($action, ['CHECK_IN', 'CHECK_OUT', 'CHECK_STATUS'], true)) return ci_fail('Choose check in or check out.');
  if ($pin === '') return ci_fail('Worker PIN is required.');
  if (ci_wrong()) return ci_fail('Too many wrong PINs. Try again in 15 minutes.');
  $who = function (array $rows) use ($name, $pin): array {
    $w = ci_worker($rows, $name, $pin);
    if (!$w) { if (strlen($pin) >= 4) ci_wrong(true); return [null, ci_fail('Name or PIN is incorrect.')]; }
    return $w['blocked'] ? [null, ci_fail('Your access is blocked. Please contact the company.')] : [$w['name'], null];
  };
  if ($action === 'CHECK_STATUS') {
    [$rows, $log] = ci_load(); [$n, $no] = $who($rows);
    if ($no) return $no;
    [$last, $closed] = ci_status($log, ci_cols($log[0] ?? []), $n);
    return ['ok' => true, 'name' => $n, 'lastAction' => $last, 'nextAction' => $last === 'Check In' ? 'CHECK_OUT' : 'CHECK_IN',
            'message' => $closed ? 'Last time you forgot to check out. Ready to check in.' : ($last === 'Check In' ? 'Ready to check out.' : 'Ready to check in.')];
  }
  return wh_locked(function () use ($action, $who, $g) {
    [$rows, $log] = ci_load(); [$n, $no] = $who($rows);
    if ($no) return $no;
    $c = ci_cols($log[0] ?? []); [$last] = ci_status($log, $c, $n);
    if ($action === 'CHECK_IN' && $last === 'Check In') return ci_fail("$n is already checked in. Please check out first.", 'CHECK_OUT');
    if ($action === 'CHECK_OUT' && $last !== 'Check In') return ci_fail("$n is not checked in. Please check in first.", 'CHECK_IN');
    $now = new DateTimeImmutable('now', bk_tz()); $num = fn(string $k) => is_numeric($g($k, 30)) ? (float) $g($k, 30) : '';
    $lat = $num('latitude'); $lng = $num('longitude'); $what = $action === 'CHECK_IN' ? 'Check In' : 'Check Out';
    $req = ci_insert(wh_meta()[WH_LOG_TAB]['id'], $log, $c, $now, ['action' => $what, 'name' => $n, 'job' => $g('job'), 'notes' => $g('notes', 1000), 'latitude' => $lat, 'longitude' => $lng, 'accuracy meters' => $num('accuracyMeters'),
      'map link' => $lat !== '' && $lng !== '' ? sprintf('https://www.google.com/maps?q=%.7f,%.7f', $lat, $lng) : '', 'worker local time' => $g('clientLocalTime', 60), 'worker timezone' => $g('timezone', 60), 'device' => $g('userAgent')]);
    wh_log("$what $n");   // kept on the server too, in case the sheet cannot be reached
    wh_api('POST', ':batchUpdate', ['requests' => $req]);
    return ['ok' => true, 'name' => $n, 'action' => $action, 'date' => $now->format('D M j Y'), 'time' => $now->format('H:i:s'), 'nextAction' => $action === 'CHECK_IN' ? 'CHECK_OUT' : 'CHECK_IN', 'message' => 'Saved.'];
  });
}

ignore_user_abort(true);
try { $out = ci_handle($_POST); }
catch (Throwable $e) { wh_log('ERROR check in page: ' . $e->getMessage()); $out = ci_fail('Could not reach the sheet. Please tap the button again.'); }

// Answer the worker first, then bring the clean tabs of the sheet up to date
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (!empty($out['action'])) {
  $done = function_exists('litespeed_finish_request') ? 'litespeed_finish_request' : (function_exists('fastcgi_finish_request') ? 'fastcgi_finish_request' : '');
  if ($done || bk_mock()) {
    if ($done) $done();
    try { wh_locked(fn() => wh_sync(wh_load())); } catch (Throwable $e) { wh_log('ERROR sync after check in: ' . $e->getMessage()); }
  }
}
