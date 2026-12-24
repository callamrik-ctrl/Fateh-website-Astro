<?php
// TEMPORARY: runs check in / out end to end with a made-up worker, then removes every trace of it. Deleted after use.
require __DIR__ . '/_checkin.php';
if (!wh_logged_in()) bk_json(['ok' => false, 'error' => 'login'], 401);
set_time_limit(180); ignore_user_abort(true);
$N = 'Zz Test'; $k = 'zz test'; $out = []; $p1 = (string) random_int(10000000, 49999999); $p2 = (string) random_int(50000000, 99999999);
$say = function (string $what, $r) use (&$out) { $out[] = $what . ': ' . (is_array($r) ? json_encode(array_diff_key($r, ['pin' => 1]), JSON_UNESCAPED_SLASHES) : $r); };
$undo = wh_read('hours-undo.json'); [, $log0] = ci_load(); $st0 = wh_load(); $sig0 = wh_store_sig($st0); $w0 = json_encode($st0['workers']);
if (isset($st0['workers'][$k])) bk_json(['ok' => false, 'error' => 'test worker is already there']);
$do = fn(string $a, string $pin, array $x = []) => ci_handle(['action' => $a, 'pin' => $pin] + $x);
$form = ['name' => $N, 'role' => 'Helper', 'status' => 'Active', 'start' => wh_today(), 'end' => '', 'as' => 'Paid', 'type' => 'Flat day', 'rate' => '100', 'period' => 'Biweekly'];
try {
  wh_save_worker(['new' => true, 'pin' => $p1] + $form); $say('worker added on the dashboard', 'ok');
  $say('status with the new PIN', $do('CHECK_STATUS', $p1)); $say('check out before check in', $do('CHECK_OUT', $p1));
  $say('check in', $do('CHECK_IN', $p1, ['name' => $N, 'job' => 'Test job', 'notes' => 'Started 7', 'latitude' => '43.7000000', 'longitude' => '-79.7000000', 'accuracyMeters' => '5', 'timezone' => 'America/Toronto', 'clientLocalTime' => 'test', 'userAgent' => 'test']));
  $say('check in again', $do('CHECK_IN', $p1)); $say('status', $do('CHECK_STATUS', $p1));
  wh_save_worker(['pin' => $p2] + $form); $say('PIN changed on the dashboard while checked in', 'ok');
  $say('old PIN', $do('CHECK_STATUS', $p1)); $say('new PIN', $do('CHECK_STATUS', $p2)); sleep(1); $say('check out with the new PIN', $do('CHECK_OUT', $p2, ['notes' => 'Ended 3.30']));
  $say('tabs', wh_locked(fn() => wh_sync(wh_load())));
  $r = wh_api('GET', '/values/' . rawurlencode(wh_q(WH_LOG_TAB) . '!A1:M5')); $say('top of Time Log', $r['values']);
  $r = wh_api('GET', '/values/' . rawurlencode(wh_q(wh_view_tab($N)) . '!A1:K3')); $say('days tab', $r['values']);
  wh_save_worker(['status' => 'Not active'] + $form); $say('not active', $do('CHECK_STATUS', $p2));
} catch (Throwable $e) { $say('ERROR', $e->getMessage()); }
// Clean up: only rows and cells of the test worker
wh_locked(function () use ($k, $N, $say, $undo, $log0, $sig0, $w0) {
  $st = wh_load(); [, $log] = ci_load(); $c = ci_cols($log[0]); $meta = wh_meta(); $req = [];
  $new = $st; $new['settings'] = array_values(array_filter($st['settings'], fn($s) => wh_norm($s['worker']) !== $k)); $w = $new['workers'][$k] ?? null; unset($new['workers'][$k], $new['log'][$k]);
  $req = wh_store_requests($st, $new);
  if ($w) $req = array_merge($req, wh_worker_requests($st, $w['row'], ['name' => '', 'pin' => '', 'active' => '', 'role' => '', 'pay type' => '', 'rate' => '']));
  for ($i = count($log) - 1; $i > 0; $i--) if (wh_norm((string) ($log[$i][$c['name']] ?? '')) === $k) $req[] = ['deleteDimension' => ['range' => ['sheetId' => $meta[WH_LOG_TAB]['id'], 'dimension' => 'ROWS', 'startIndex' => $i, 'endIndex' => $i + 1]]];
  $tab = wh_view_tab($N); if (isset($meta[$tab])) $req[] = ['deleteSheet' => ['sheetId' => $meta[$tab]['id']]];
  if ($req) wh_api('POST', ':batchUpdate', ['requests' => $req]);
  $sig = wh_read('hours-sync.json'); unset($sig[$tab]); wh_write('hours-sync.json', $sig); wh_write('hours-undo.json', $undo);
  wh_sync(wh_load());
  [, $log1] = ci_load(); $st1 = wh_load();
  $say('left behind', ['time_log_same' => $log1 === $log0, 'settings_same' => wh_store_sig($st1) === $sig0, 'workers_same' => json_encode($st1['workers']) === $w0, 'tab_gone' => !isset(wh_meta()[$tab])]);
});
wh_write('checkin-wrong.json', []);
bk_json(['ok' => true, 'steps' => $out]);
