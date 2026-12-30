<?php
// JSON API for the worker hours dashboard. Everything except the login steps needs a remembered computer / phone.
require __DIR__ . '/_hours.php';

header('X-Robots-Tag: noindex, nofollow');
$a = (string) ($_GET['a'] ?? '');
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post && (($_SERVER['HTTP_X_HOURS'] ?? '') !== '1' || !bk_origin_ok())) bk_json(['ok' => false, 'error' => 'Not allowed'], 403);
$in = $post ? (json_decode((string) file_get_contents('php://input'), true) ?: []) : [];

try {
  if ($a === 'status') bk_json(['ok' => true, 'in' => wh_logged_in()]);
  if ($a === 'send_code' && $post) { $e = bk_one_by_one('wh-login', fn() => wh_send_code()); bk_json($e ? ['ok' => false, 'error' => $e] : ['ok' => true]); }
  if ($a === 'verify' && $post) { $e = bk_one_by_one('wh-login', fn() => wh_verify(trim(is_string($in['code'] ?? null) ? $in['code'] : ''))); bk_json($e ? ['ok' => false, 'error' => $e] : ['ok' => true]); }

  if (!wh_logged_in()) bk_json(['ok' => false, 'error' => 'login', 'login' => true], 401);

  if ($a === 'logout' && $post) { wh_logout(); bk_json(['ok' => true]); }
  if ($a === 'data') bk_json(['ok' => true] + wh_payload(wh_load()));
  if ($a === 'sync' && $post) {
    $n = wh_locked(fn() => wh_sync(wh_load()));
    try { require_once __DIR__ . '/_daily.php'; dm_run(); } catch (Throwable $e) { wh_log('ERROR summary email: ' . $e->getMessage()); }   // backup if the morning job is late
    bk_json(['ok' => true, 'tabs' => $n]);
  }
  if ($a === 'pin' && $post) { $st = wh_load(); bk_json(['ok' => true, 'pin' => $st['workers'][wh_need_worker($st, $in['worker'] ?? '')]['pin']]); }
  if ($a === 'days' && $post) bk_json(['ok' => true] + wh_save_days($in));
  if ($a === 'view' && $post) { wh_save_view($in); bk_json(['ok' => true]); }
  if ($a === 'paid' && $post) bk_json(['ok' => true] + wh_save_paid($in));
  if ($a === 'payment' && $post) bk_json(['ok' => true] + wh_save_payment($in));
  if ($a === 'worker' && $post) bk_json(['ok' => true] + wh_save_worker($in));
  if ($a === 'undo' && $post) bk_json(['ok' => true] + wh_undo());
  bk_json(['ok' => false, 'error' => 'Unknown action'], 404);
} catch (Throwable $e) {
  $msg = $e->getMessage();
  wh_log("ERROR $a: $msg");
  if (stripos($msg, 'permission') !== false || stripos($msg, 'not have') !== false) $msg = 'The website cannot open the worker hours sheet (sheet access is missing).';
  bk_json(['ok' => false, 'error' => $msg], 500);
}
