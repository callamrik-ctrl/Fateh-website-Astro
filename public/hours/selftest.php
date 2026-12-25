<?php
// Temporary check of the "last day" rule with a made-up worker, in memory only: nothing is written to the sheet.
require __DIR__ . '/_checkin.php';
if (!wh_logged_in()) bk_json(['ok' => false], 401);
[$rows, , $set] = ci_load(); $h = array_map(fn($x) => trim((string) $x), $set[0]);
$fake = function (string $end, string $status) use ($h) { $r = array_fill(0, count($h), ''); $r[0] = 'Zz Test'; $r[array_search('Status', $h, true)] = $status; $r[array_search('Last day', $h, true)] = $end === '' ? '' : wh_dt($end)->format('D, M j, Y'); return $r; };
$t = wh_today(); $o = [];
foreach (['yesterday' => [wh_add($t, -1), 'Not active'], 'today' => [$t, 'Not active'], 'tomorrow' => [wh_add($t, 1), 'Not active'], 'active' => ['', 'Active']] as $k => [$e, $s]) $o[$k] = ci_ended(array_merge($set, [$fake($e, $s)]), 'zz  test') ? 'blocked' : 'works';
foreach (array_slice($rows, 1) as $r) if (trim((string) ($r[0] ?? '')) !== '') $o['now'][$r[0]] = ci_ended($set, $r[0]) || strtoupper(trim((string) ($r[2] ?? ''))) === 'FALSE' ? 'blocked' : 'works';
bk_json(['ok' => true, 'made_up' => $o]);
