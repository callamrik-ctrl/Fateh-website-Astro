<?php
// JSON API for the van stock app. Everything except the login steps needs a remembered phone.
require __DIR__ . '/_van.php';

header('X-Robots-Tag: noindex, nofollow');
$a = (string) ($_GET['a'] ?? '');
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post && (($_SERVER['HTTP_X_VAN'] ?? '') !== '1' || !bk_origin_ok())) bk_json(['ok' => false, 'error' => 'Not allowed'], 403);
$in = $post ? (json_decode((string) file_get_contents('php://input'), true) ?: []) : [];

try {
  if ($a === 'status') bk_json(['ok' => true, 'in' => van_logged_in()]);
  if ($a === 'send_code' && $post) { $e = bk_one_by_one('van-login', fn() => van_send_code()); bk_json($e ? ['ok' => false, 'error' => $e] : ['ok' => true]); }
  if ($a === 'verify' && $post) { $e = bk_one_by_one('van-login', fn() => van_verify(trim(is_string($in['code'] ?? null) ? $in['code'] : ''))); bk_json($e ? ['ok' => false, 'error' => $e] : ['ok' => true]); }

  if (!van_logged_in()) bk_json(['ok' => false, 'error' => 'login', 'login' => true], 401);

  if ($a === 'logout' && $post) { van_logout(); bk_json(['ok' => true]); }
  if ($a === 'data') { try { van_one_time_renames(); } catch (Throwable $e) { van_log('one-time rename: ' . $e->getMessage()); } }
  $pageV = preg_match("/\\\$v = '([^']+)'/", (string) @file_get_contents(__DIR__ . '/index.php'), $vm) ? $vm[1] : '';   // the page's version, so an open page can reload itself
  if ($a === 'ver') bk_json(['ok' => true, 'v' => $pageV]);
  if ($a === 'data') {
    $load = van_load();
    try { $order = van_order_get(); } catch (Throwable $e) { van_log('order read: ' . $e->getMessage()); $order = null; }
    $cust = van_cust_get();
    // customers' jobs are followed in the calendar only when there is a job, customer material or a customer line
    if (van_jobs_get() || $cust['mat'] || ($order && array_filter($order, fn($l) => $l['ck'] !== ''))) {
      try { $cust = van_cust_tick(); if (!empty($GLOBALS['van_tick_ran'])) { $order = van_order_get(); $load = van_load(); } } catch (Throwable $e) { van_log('customer material: ' . $e->getMessage()); }
    }
    bk_json(['ok' => true, 'v' => $pageV] + $load + ['billMap' => (object) van_read('van-bill-map.json'), 'order' => $order, 'cust' => $cust, 'jobs' => (object) van_jobs_get(), 'ui' => (object) van_read('van-ui.json'), 'closed' => (object) van_read('van-closed.json')]);
  }
  if ($a === 'ui' && $post) {   // page settings kept on the server, same on every phone and computer
    $ui = van_read('van-ui.json');
    if (array_key_exists('setupsBtn', $in)) $ui['setupsBtn'] = !empty($in['setupsBtn']);
    if (array_key_exists('storage', $in)) $ui['storage'] = !empty($in['storage']);   // Off only hides storage; the numbers stay in the sheet
    van_write('van-ui.json', $ui);
    bk_json(['ok' => true, 'ui' => $ui]);
  }
  if ($a === 'jobs') { try { bk_json(['ok' => true, 'jobs' => van_cust_jobs((int) ($_GET['days'] ?? 14), (int) ($_GET['back'] ?? 0))]); } catch (Throwable $e) { van_log('jobs: ' . $e->getMessage()); bk_json(['ok' => true, 'jobs' => [], 'err' => 'The calendar could not be read just now. You can type the name instead.']); } }
  // Job close (Dec 31): the job's own Zoho draft completed from the van page
  if (in_array($a, ['closeinfo', 'jobclose', 'reopen', 'presets', 'presetlearn', 'invstatus', 'jobpay', 'cancelinfo', 'jobcancel', 'pastjobs', 'custsearch', 'custinfo', 'billinfo', 'billedit'], true)) {
    require_once __DIR__ . '/_van-close.php';
    try {
      if ($a === 'closeinfo') bk_json(['ok' => true, 'info' => van_close_info((string) ($_GET['ck'] ?? '')), 'presets' => van_presets()]);
      if ($a === 'jobclose' && $post) { $r = van_close_do($in); van_log('jobclose ' . ($in['ck'] ?? '') . ' ' . json_encode($r['closed']['steps'] ?? [])); bk_json(['ok' => true] + $r + ['closedAll' => (object) van_read(VAN_CLOSE_FILE), 'order' => van_order_get(), 'cust' => van_cust_get(), 'jobs' => (object) van_jobs_get()]); }
      if ($a === 'reopen' && $post) { van_close_reopen((string) ($in['ck'] ?? '')); bk_json(['ok' => true, 'closedAll' => (object) van_read(VAN_CLOSE_FILE)]); }
      if ($a === 'presets' && $post) bk_json(['ok' => true, 'presets' => van_presets_put((array) ($in['list'] ?? []))]);
      if ($a === 'presets') bk_json(['ok' => true, 'presets' => van_presets()]);
      if ($a === 'custinfo') bk_json(['ok' => true, 'info' => !empty($_GET['inv']) && !preg_match('/^e:/', (string) ($_GET['ck'] ?? '')) ? van_cust_info_bill((string) $_GET['inv']) : van_cust_info((string) ($_GET['ck'] ?? ''))]);
      if ($a === 'billinfo') bk_json(['ok' => true, 'bill' => van_bill_info((string) ($_GET['id'] ?? ''))]);
      if ($a === 'billedit' && $post) { $b = van_bill_edit($in); bk_json(['ok' => true, 'bill' => $b, 'closedAll' => (object) van_read(VAN_CLOSE_FILE)]); }
      if ($a === 'pastjobs') bk_json(['ok' => true, 'past' => van_past_jobs()]);
      if ($a === 'custsearch') bk_json(['ok' => true, 'found' => van_cust_search((string) ($_GET['q'] ?? ''))]);
      if ($a === 'invstatus' && $post) bk_json(['ok' => true, 'st' => (object) van_inv_status((array) ($in['ids'] ?? []))]);
      if ($a === 'jobpay' && $post) { $r = van_close_pay((string) ($in['ck'] ?? ''), (string) ($in['how'] ?? 'cash')); bk_json(['ok' => true, 'closed' => $r, 'closedAll' => (object) van_read(VAN_CLOSE_FILE)]); }
      if ($a === 'cancelinfo') bk_json(['ok' => true, 'info' => van_cancel_info((string) ($_GET['ck'] ?? ''))]);
      if ($a === 'jobcancel' && $post) { $r = van_job_cancel((string) ($in['ck'] ?? ''), !empty($in['notify']), (string) ($in['name'] ?? '')); van_log('jobcancel ' . ($in['ck'] ?? '') . ' msg ' . ($r['msg'] ?? '')); bk_json(['ok' => true, 'cancel' => $r, 'closedAll' => (object) van_read(VAN_CLOSE_FILE), 'order' => van_order_get(), 'cust' => van_cust_get(), 'jobs' => (object) van_jobs_get()]); }
      if ($a === 'presetlearn' && $post) bk_json(['ok' => true, 'learn' => van_presets_learn()]);
    } catch (Throwable $e) { van_log($a . ': ' . $e->getMessage()); bk_json(['ok' => false, 'error' => $e->getMessage()]); }
    bk_json(['ok' => false, 'error' => 'Not allowed'], 405);
  }
  if ($a === 'ocr' && $post) {
    $r = van_vision_read((string) ($in['image'] ?? ''));
    van_log('ocr ' . ($r['ok'] ? 'vision ' . ($r['used'] ?? '') : $r['why']));
    bk_json(['ok' => true] + ['read' => $r]);
  }
  if ($a === 'order' && $post) {
    $lines = van_order_ops((array) ($in['ops'] ?? []));
    van_log('order ' . json_encode(array_slice((array) ($in['ops'] ?? []), 0, 20)));
    bk_json(['ok' => true, 'order' => $lines, 'cust' => van_cust_get(), 'jobs' => (object) van_jobs_get()]);
  }
  if ($a === 'purchases') bk_json(['ok' => true, 'bills' => van_purchases(), 'recv' => array_slice(van_read('van-recv-log.json'), -1500)]);
  if ($a === 'bill' && $post) {
    $r = van_add_bill($in);
    van_log('bill ' . $r['bill'] . ' items ' . $r['added']);
    bk_json(['ok' => true] + $r);
  }

  if ($a === 'update' && $post) {
    $id = (string) ($in['id'] ?? '');
    if (!preg_match('/^V\d+$/', $id)) bk_json(['ok' => false, 'error' => 'Bad item'], 400);
    $added = van_update_item($id, array_intersect_key((array) ($in['fields'] ?? []), ['min' => 1, 'cur' => 1, 'on' => 1, 'price' => 1, 'cat' => 1, 'sto' => 1, 'size' => 1, 'fit' => 1, 'sub' => 1]));
    van_log("update $id " . json_encode($in['fields'] ?? []));
    bk_json(['ok' => true, 'checkAdded' => $added]);
  }
  if ($a === 'bulk' && $post) {
    $ids = array_values(array_filter(array_map('strval', (array) ($in['ids'] ?? [])), fn($x) => preg_match('/^V\d+$/', $x)));
    if (!$ids) bk_json(['ok' => false, 'error' => 'Nothing selected'], 400);
    $added = van_update_items($ids, array_intersect_key((array) ($in['fields'] ?? []), ['min' => 1, 'on' => 1, 'cat' => 1, 'price' => 1, 'cur' => 1, 'sto' => 1, 'sub' => 1]));
    van_log('bulk ' . count($ids) . ' ' . json_encode($in['fields'] ?? []));
    bk_json(['ok' => true, 'checkAdded' => $added]);
  }
  if ($a === 'move' && $post) {
    $id = (string) ($in['id'] ?? '');
    if (!preg_match('/^V\d+$/', $id)) bk_json(['ok' => false, 'error' => 'Bad item'], 400);
    $r = van_move_to_van($id, $in['n'] ?? 0);
    van_log("move $id " . (int) ($in['n'] ?? 0));
    bk_json(['ok' => true] + $r);
  }
  if ($a === 'jobdone' && $post) { $r = van_job_done($in); van_log('job ' . $r['job']); bk_json(['ok' => true] + $r); }
  if ($a === 'jobundo' && $post) { $r = van_job_undo((string) ($in['job'] ?? '')); van_log('job undo ' . ($in['job'] ?? '')); bk_json(['ok' => true] + $r); }
  if ($a === 'jobs') bk_json(['ok' => true, 'jobs' => van_jobs()]);
  if ($a === 'add' && $post) {
    $id = van_add_item((string) ($in['cat'] ?? ''), (string) ($in['size'] ?? ''), (string) ($in['fit'] ?? ''), $in['min'] ?? '', $in['price'] ?? '', (string) ($in['sub'] ?? ''));
    van_log("add $id");
    bk_json(['ok' => true, 'id' => $id]);
  }
  if ($a === 'setups' && $post) {
    van_save_setups((array) ($in['setups'] ?? []));
    van_log('setups saved');
    bk_json(['ok' => true]);
  }
  if ($a === 'dupcat' && $post) {
    $r = van_dup_category((string) ($in['from'] ?? ''), (string) ($in['to'] ?? ''), !empty($in['photos']));
    van_log('dupcat ' . ($in['from'] ?? '') . ' -> ' . ($in['to'] ?? '') . ' added ' . $r['added']);
    bk_json(['ok' => true] + $r);
  }
  if ($a === 'groups' && $post) { van_save_groups((array) ($in['groups'] ?? [])); van_log('groups saved'); bk_json(['ok' => true]); }
  if ($a === 'arrange' && $post) { van_arrange(array_values(array_filter(array_map('strval', (array) ($in['ids'] ?? [])), fn($x) => preg_match('/^V\d+$/', $x)))); van_log('arrange'); bk_json(['ok' => true]); }
  if ($a === 'dup' && $post) {
    $id = (string) ($in['id'] ?? '');
    if (!preg_match('/^V\d+$/', $id)) bk_json(['ok' => false, 'error' => 'Bad item'], 400);
    $new = van_duplicate($id); van_log("dup $id -> $new"); bk_json(['ok' => true, 'id' => $new]);
  }
  if ($a === 'delete' && $post) { $n = van_delete_items((array) ($in['ids'] ?? [])); van_log('delete ' . json_encode($in['ids'] ?? [])); bk_json(['ok' => true, 'deleted' => $n]); }
  if ($a === 'imgfetch' && $post) {
    $url = trim((string) ($in['url'] ?? ''));
    if ($url === '' || strlen($url) > 2000) bk_json(['ok' => false, 'error' => 'No picture address'], 400);
    bk_json(['ok' => true, 'data' => van_fetch_image($url)]);
  }
  if ($a === 'photo' && $post) {
    $key = preg_replace('/[^a-z0-9-]/', '', (string) ($in['key'] ?? ''));
    $dir = van_photo_dir();
    if ($key === '' || strlen($key) > 120 || !$dir) bk_json(['ok' => false, 'error' => 'Photo not saved'], 400);
    foreach (['t' => 'thumb', 'f' => 'full'] as $suffix => $field) {
      $raw = (string) ($in[$field] ?? '');
      if (!preg_match('#^data:image/(jpeg|webp);base64,#', $raw, $m)) bk_json(['ok' => false, 'error' => 'Photo must be JPEG or WebP'], 400);
      $bytes = base64_decode(substr($raw, strlen($m[0])), true);
      if ($bytes === false || strlen($bytes) > 3 * 1024 * 1024) bk_json(['ok' => false, 'error' => 'Photo too big'], 400);
      $info = @getimagesizefromstring($bytes);
      if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) bk_json(['ok' => false, 'error' => 'Not a photo'], 400);
      van_save_photo($dir, "$key-$suffix", $bytes);
    }
    try { van_mark_photo($key); } catch (Throwable $e) { van_log('photo mark failed: ' . $e->getMessage()); }
    van_log("photo $key");
    bk_json(['ok' => true, 'key' => $key]);
  }
  bk_json(['ok' => false, 'error' => 'Unknown action'], 404);
} catch (Throwable $e) {
  van_log('ERROR ' . $a . ': ' . $e->getMessage());
  $msg = $e->getMessage();
  if (stripos($msg, 'permission') !== false || stripos($msg, 'not have') !== false) $msg = 'The website cannot open the Van Stock sheet yet (sheet access is missing).';
  bk_json(['ok' => false, 'error' => $msg], 500);
}
