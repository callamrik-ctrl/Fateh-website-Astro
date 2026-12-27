<?php
// JSON API for /tijori/. Everything except the login steps needs a remembered phone / computer.
require __DIR__ . '/_tijori.php';

$a = (string) ($_GET['a'] ?? '');
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post && (($_SERVER['HTTP_X_TIJORI'] ?? '') !== '1' || !bk_origin_ok())) bk_json(['ok' => false, 'error' => 'Not allowed'], 403);
$in = $post ? (json_decode((string) file_get_contents('php://input'), true) ?: []) : [];

try {
  if ($a === 'send_code' && $post) { $e = tj_send_code(); bk_json($e ? ['ok' => false, 'error' => $e] : ['ok' => true]); }
  if ($a === 'verify' && $post) { $e = tj_verify(trim(is_string($in['code'] ?? null) ? $in['code'] : '')); bk_json($e ? ['ok' => false, 'error' => $e] : ['ok' => true]); }

  if (!tj_logged_in()) bk_json(['ok' => false, 'error' => 'Please log in again.', 'login' => true], 401);

  if ($a === 'logout' && $post) { tj_logout(); bk_json(['ok' => true]); }
  if ($a === 'data') bk_json(['ok' => true, 'data' => tj_data()]);
  if ($a === 'save' && $post) {
    tj_locked('save', fn() => tj_save((string) ($in['fn'] ?? ''), array_values((array) ($in['args'] ?? []))));
    bk_json(['ok' => true]);
  }
  if ($a === 'statements' && $post) {
    require_once __DIR__ . '/_statements.php';
    bk_json(['ok' => true] + ns_click(substr(preg_replace('/\D/', '', (string) ($in['press'] ?? '')), 0, 20) ?: '1'));
  }
  bk_json(['ok' => false, 'error' => 'Unknown action'], 404);
} catch (Throwable $e) {
  $msg = $e->getMessage();
  tj_log("ERROR $a: $msg");
  if (stripos($msg, 'permission') !== false) $msg = 'The website cannot open the sheet yet (sheet access is missing).';
  bk_json(['ok' => false, 'error' => $msg], 500);
}
