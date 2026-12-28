<?php
// JSON API for /seo/. Everything except the login steps needs a remembered phone / computer.
require __DIR__ . '/_seo.php';

$a = (string) ($_GET['a'] ?? '');
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post && (($_SERVER['HTTP_X_SEO'] ?? '') !== '1' || !bk_origin_ok())) bk_json(['ok' => false, 'error' => 'Not allowed'], 403);
$in = $post ? (json_decode((string) file_get_contents('php://input'), true) ?: []) : [];

try {
  if ($a === 'send_code' && $post) { $e = se_send_code(); bk_json($e ? ['ok' => false, 'error' => $e] : ['ok' => true]); }
  if ($a === 'verify' && $post) { $e = se_verify(trim(is_string($in['code'] ?? null) ? $in['code'] : '')); bk_json($e ? ['ok' => false, 'error' => $e] : ['ok' => true]); }

  if (!se_logged_in()) bk_json(['ok' => false, 'error' => 'Please log in again.', 'login' => true], 401);

  if ($a === 'data') {
    se_pick();
    $r = se_read('seo-report.json'); $s = se_settings(); $out = ['ok' => true, 'report' => $r ?: null, 'keywords' => $s['keywords'], 'mail_on' => $s['mail_on'], 'mail_next' => se_mail_next(), 'record' => array_map(fn($x) => array_diff_key($x, ['off' => 1]), se_read('seo-history.json')), 'running' => (bool) se_read('seo-work.json')];
    if ($r) $out['changes'] = ['list' => se_changes(), 'left' => SE_CHANGES_LEFT];
    if ($r) $out['mail'] = array_intersect_key(se_mail($r), ['subject' => 1, 'html' => 1]);
    if ($r && ($r['google']['state'] ?? '') === 'ok') $out['verdict'] = ['w' => se_verdict($r, 'w'), 'm' => se_verdict($r, 'm')];
    else { $k = bk_load_key(); $out['robot'] = $k['client_email'] ?? ''; $out['project'] = $k['project_id'] ?? ''; }
    bk_json($out);
  }
  if ($a === 'points') bk_json(['ok' => true, 'names' => array_values(SE_POINTS), 'pages' => se_points() ?: (object) []]);
  if ($a === 'week') { $f = (string) ($_GET['from'] ?? ''); if (!preg_match('/^\d{4}-\d\d-\d\d$/', $f)) throw new RuntimeException('Unknown week'); bk_json(['ok' => true, 'week' => se_week($f)]); }
  if ($a === 'run' && $post) se_changes();
  if ($a === 'run' && $post) bk_json(['ok' => true] + se_run(!empty($in['start'])));
  if ($a === 'set' && $post) { $s = se_change((string) ($in['what'] ?? ''), $in['value'] ?? null); bk_json(['ok' => true, 'keywords' => $s['keywords'], 'mail_on' => $s['mail_on'], 'mail_next' => se_mail_next()]); }
  bk_json(['ok' => false, 'error' => 'Unknown action'], 404);
} catch (Throwable $e) {
  se_log("ERROR $a: " . $e->getMessage());
  bk_json(['ok' => false, 'error' => $e->getMessage()], 500);
}
