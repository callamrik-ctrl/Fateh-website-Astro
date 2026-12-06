<?php
// Shop admin API. POST JSON {action, ...}. Every change is checked on the server; nothing is trusted from the browser.
require __DIR__ . '/_admin.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') bk_json(['ok' => false, 'error' => 'POST only'], 405);
if (!bk_origin_ok()) bk_json(['ok' => false, 'error' => 'Not allowed'], 403);
$in = json_decode((string) file_get_contents('php://input'), true) ?: [];
$action = (string) ($in['action'] ?? '');
adm_session();

$pub = ['status', 'setup_send', 'setup_save', 'login', 'code'];
if (!in_array($action, $pub, true)) {
  if (!adm_logged_in()) bk_json(['ok' => false, 'error' => 'Please log in again.', 'login' => true], 401);
  if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_SERVER['HTTP_X_CSRF'] ?? ''))) bk_json(['ok' => false, 'error' => 'Please reload the page.'], 403);
}

switch ($action) {

  case 'status':
    $logged = adm_logged_in();
    bk_json(['ok' => true, 'configured' => adm_configured(), 'storage' => adm_dir() !== null, 'logged_in' => $logged,
             'csrf' => $logged ? $_SESSION['csrf'] : null, 'sa_email' => $logged ? (bk_load_key()['client_email'] ?? '') : null, 'email' => preg_replace('/^(.).*(@.*)$/', '$1•••$2', ADM_EMAIL)]);

  // First-time setup and "forgot password": a one-time link goes to the business inbox only.
  case 'setup_send':
    if (adm_locked()) bk_json(['ok' => false, 'error' => 'Too many tries. Wait 15 minutes.'], 429);
    $old = adm_read('shop-admin-setup.json');
    if (($old['sent'] ?? 0) > time() - 300) bk_json(['ok' => false, 'error' => 'A link was sent less than 5 minutes ago. Check the inbox (and spam).'], 429);
    $token = bin2hex(random_bytes(24));
    if (!adm_write('shop-admin-setup.json', ['hash' => hash('sha256', $token), 'exp' => time() + 1800, 'sent' => time()]))
      bk_json(['ok' => false, 'error' => 'The server could not save the setup. Tell Claude: booking-private is not writable.'], 500);
    $link = ADM_URL . '?setup=' . $token;
    bk_mail(ADM_EMAIL, 'Shop admin: set your password', "Open this link to set the shop admin password (works once, for 30 minutes):\n\n$link\n\nIf you did not ask for this, ignore this email – nothing changes.");
    adm_log('setup link sent');
    bk_json(['ok' => true]);

  case 'setup_save':
    if (adm_locked()) bk_json(['ok' => false, 'error' => 'Too many tries. Wait 15 minutes.'], 429);
    $s = adm_read('shop-admin-setup.json');
    $token = (string) ($in['token'] ?? '');
    if (empty($s['hash']) || ($s['exp'] ?? 0) < time() || !hash_equals($s['hash'], hash('sha256', $token))) {
      adm_fail('setup link'); bk_json(['ok' => false, 'error' => 'This link has expired or was already used. Ask for a new one.'], 400);
    }
    $pw = (string) ($in['password'] ?? '');
    if (mb_strlen($pw) < 10) bk_json(['ok' => false, 'error' => 'Use at least 10 characters.'], 400);
    $cfg = adm_read('shop-admin.json');
    $cfg['password_hash'] = password_hash($pw, PASSWORD_DEFAULT);
    $cfg['password_set'] = date('c');
    if (!adm_write('shop-admin.json', $cfg)) bk_json(['ok' => false, 'error' => 'Could not save. Try again.'], 500);
    adm_write('shop-admin-setup.json', null);
    adm_log('password set');
    bk_mail(ADM_EMAIL, 'Shop admin: password changed', "The shop admin password was just set or changed (IP " . bk_client_ip() . ").\nIf this was not you, ask for a new setup link right away.");
    bk_json(['ok' => true]);

  case 'login':
    if (adm_locked()) bk_json(['ok' => false, 'error' => 'Too many wrong tries. Locked for 15 minutes.'], 429);
    $cfg = adm_read('shop-admin.json');
    if (empty($cfg['password_hash']) || !password_verify((string) ($in['password'] ?? ''), $cfg['password_hash'])) {
      adm_fail('password'); bk_json(['ok' => false, 'error' => 'Wrong password.'], 401);
    }
    $code = (string) random_int(100000, 999999);
    $_SESSION['pending'] = ['hash' => hash('sha256', $code), 'exp' => time() + 600, 'tries' => 0];
    bk_mail(ADM_EMAIL, "Shop admin login code: $code", "Your shop admin login code is: $code\n\nIt works for 10 minutes. If you did not just log in, change the password – someone knows it.");
    bk_json(['ok' => true, 'step' => 'code']);

  case 'code':
    $p = $_SESSION['pending'] ?? null;
    if (!$p || $p['exp'] < time() || $p['tries'] >= 5) { unset($_SESSION['pending']); bk_json(['ok' => false, 'error' => 'Code expired. Log in again.', 'restart' => true], 400); }
    $_SESSION['pending']['tries']++;
    if (!hash_equals($p['hash'], hash('sha256', preg_replace('/\D/', '', (string) ($in['code'] ?? ''))))) { adm_fail('code'); bk_json(['ok' => false, 'error' => 'Wrong code.'], 401); }
    session_regenerate_id(true);
    unset($_SESSION['pending']);
    $_SESSION['ok'] = true; $_SESSION['seen'] = time(); $_SESSION['csrf'] = bin2hex(random_bytes(16));
    adm_clear_fails();
    adm_log('logged in');
    bk_json(['ok' => true, 'csrf' => $_SESSION['csrf']]);

  case 'logout':
    $_SESSION = []; session_destroy();
    bk_json(['ok' => true]);

  // Everything the panel shows, straight from the sheet (all rows, samples too).
  case 'data':
    try {
      $r = bk_api('GET', adm_sheet_url('/values:batchGet') . '?ranges=' . rawurlencode('Products!A1:Z500') . '&ranges=' . rawurlencode('Categories!A1:F100') . '&valueRenderOption=UNFORMATTED_VALUE');
    } catch (Throwable $e) {
      bk_json(['ok' => false, 'error' => 'Could not read the product sheet: ' . $e->getMessage()], 503);
    }
    $rows = $r['valueRanges'][0]['values'] ?? [];
    $head = array_map(fn($h) => strtolower(trim((string) $h)), array_shift($rows) ?? []);
    $col = function (string $start) use ($head) { foreach ($head as $i => $h) if (str_starts_with($h, $start)) return $i; return null; };
    $c = ['show' => $col('show on website'), 'id' => $col('product id'), 'cat' => $col('category'), 'name' => $col('product name'),
          'brand' => $col('brand'), 'model' => $col('model'), 'cost' => $col('supplier cost'), 'price' => $col('our product price'),
          'install' => $col('installation price'), 'notes' => $col('notes')];
    $get = fn($row, $k) => ($c[$k] === null) ? '' : trim((string) ($row[$c[$k]] ?? ''));
    $cats = [];
    foreach ($r['valueRanges'][1]['values'] ?? [] as $i => $row) {
      if ($i === 0 || trim((string) ($row[0] ?? '')) === '') continue;
      $cats[] = ['name' => trim((string) $row[0]), 'dept' => trim((string) ($row[1] ?? '')), 'show' => strtolower(trim((string) ($row[2] ?? 'yes'))) !== 'no', 'order' => (int) ($row[3] ?? 0)];
    }
    $deptOf = array_column($cats, 'dept', 'name');
    $products = [];
    foreach ($rows as $i => $row) {
      $id = $get($row, 'id');
      if ($id === '' && $get($row, 'name') === '') continue;
      $price = shop_num($get($row, 'price')); $install = shop_num($get($row, 'install')); $cost = shop_num($get($row, 'cost'));
      $total = ($price ?? 0) + ($install ?? 0);
      $fee = ($price !== null && $install !== null) ? round($total * ADM_SQUARE_PCT + ADM_SQUARE_FIXED, 2) : null;
      $products[] = [
        'row' => $i + 2, 'id' => $id, 'show' => strtolower($get($row, 'show')) === 'yes', 'name' => $get($row, 'name'),
        'brand' => $get($row, 'brand'), 'model' => $get($row, 'model'), 'category' => $get($row, 'cat'), 'dept' => $deptOf[$get($row, 'cat')] ?? '',
        'cost' => $cost, 'price' => $price, 'install' => $install, 'margin' => ($price !== null && $cost !== null) ? round($price - $cost, 2) : null,
        'fee' => $fee, 'net' => $fee !== null ? round($total - $fee, 2) : null,
        'sample' => stripos($get($row, 'notes'), 'example') !== false || stripos($get($row, 'brand'), 'example') !== false,
      ];
    }
    bk_json(['ok' => true, 'products' => $products, 'categories' => $cats, 'at' => date('g:i A')]);

  // Live / Off for one product or one category. Finds the row again by its name/ID before writing.
  case 'set_show':
    $kind = (string) ($in['kind'] ?? ''); $key = trim((string) ($in['key'] ?? '')); $val = !empty($in['show']) ? 'Yes' : 'No';
    if (!in_array($kind, ['product', 'category'], true) || $key === '') bk_json(['ok' => false, 'error' => 'Bad request'], 400);
    try {
      $range = $kind === 'product' ? 'Products!B1:B500' : 'Categories!A1:A100';
      $list = bk_api('GET', adm_sheet_url('/values/' . rawurlencode($range)))['values'] ?? [];
      $row = null;
      foreach ($list as $i => $r) if ($i > 0 && trim((string) ($r[0] ?? '')) === $key) { $row = $i + 1; break; }
      if (!$row) bk_json(['ok' => false, 'error' => 'Not found in the sheet – reload the page.'], 404);
      adm_sheet_set(($kind === 'product' ? 'Products!A' : 'Categories!C') . $row, $val);
    } catch (Throwable $e) {
      $m = $e->getMessage();
      if (stripos($m, 'permission') !== false) $m = 'The website can read the sheet but not change it yet. Share the sheet as Editor with the service account (see setup steps).';
      bk_json(['ok' => false, 'error' => $m], 503);
    }
    adm_clear_cache();
    $synced = adm_trigger_sync();
    adm_log("$kind \"$key\" -> $val");
    bk_json(['ok' => true, 'show' => $val === 'Yes', 'synced' => $synced]);

  default:
    bk_json(['ok' => false, 'error' => 'Unknown action'], 400);
}
