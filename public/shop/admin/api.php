<?php
// Shop admin API. POST JSON {action, ...}. Every change is checked on the server; nothing is trusted from the browser.
require __DIR__ . '/_admin.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
// Small preview of an uploaded photo, for the panel only.
if (($_GET['thumb'] ?? '') !== '') {
  if (!adm_logged_in()) { http_response_code(403); exit; }
  $t = preg_replace('/[^a-z0-9]/', '', (string) $_GET['thumb']);
  foreach (glob(shop_upload_dir() . '/*/' . $t . '.*') ?: [] as $file) { header('Content-Type: ' . (mime_content_type($file) ?: 'image/jpeg')); header('Cache-Control: private, max-age=3600'); readfile($file); exit; }
  http_response_code(404); exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') bk_json(['ok' => false, 'error' => 'POST only'], 405);
if (!bk_origin_ok()) bk_json(['ok' => false, 'error' => 'Not allowed'], 403);
$in = json_decode((string) file_get_contents('php://input'), true) ?: [];
$action = (string) ($in['action'] ?? ($_POST['action'] ?? ''));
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
    try { $sh = adm_products_sheet(); $cats = adm_categories(); }
    catch (Throwable $e) { bk_json(['ok' => false, 'error' => 'Could not read the product sheet: ' . $e->getMessage()], 503); }
    $col = $sh['col'];
    $deptOf = array_column($cats, 'dept', 'name');
    $waiting = [];
    try { foreach (shop_sheet('GET', '/values/' . rawurlencode('Waitlist!A2:E3000'))['values'] ?? [] as $w) if (trim((string) ($w[4] ?? '')) === '') $waiting[$w[0] ?? ''] = ($waiting[$w[0] ?? ''] ?? 0) + 1; } catch (Throwable $e) {}
    $products = [];
    foreach ($sh['rows'] as $i => $row) {
      $f = [];
      foreach ($col as $k => $ci) $f[$k] = $ci === null ? '' : (is_string($row[$ci] ?? '') ? trim($row[$ci] ?? '') : $row[$ci]);
      if ($f['id'] === '' && $f['name'] === '') continue;
      $price = shop_num($f['price']); $install = shop_num($f['install']); $cost = shop_num($f['cost']);
      $total = ($price ?? 0) + ($install ?? 0);
      $fee = ($price !== null && $install !== null) ? round($total * ADM_SQUARE_PCT + ADM_SQUARE_FIXED, 2) : null;
      $photos = array_map(fn($p) => $p['id'], shop_server_photos((string) $f['id']));
      $products[] = $f + [
        'row' => $i + 2, 'show' => strtolower((string) $f['show']) === 'yes', 'dept' => $deptOf[$f['category']] ?? '',
        'margin' => ($price !== null && $cost !== null) ? round($price - $cost, 2) : null, 'fee' => $fee,
        'net' => $fee !== null ? round($total - $fee, 2) : null, 'photos' => $photos,
        'sample' => stripos((string) $f['notes'], 'example') !== false || stripos((string) $f['brand'], 'example') !== false,
      ];
      $i2 = count($products) - 1;
      $st = strtolower(trim((string) $f['show']));
      $products[$i2]['status'] = $st === 'yes' ? 'yes' : ($st === 'out of stock' ? 'oos' : 'no');
      $products[$i2]['show'] = $st === 'yes';
      $products[$i2]['waiting'] = $waiting[(string) $f['id']] ?? 0;
      $products[$i2]['sale_ends'] = shop_date($f['sale_ends']); $products[$i2]['golive'] = shop_date($f['golive']);
      $products[$i2]['variants'] = json_decode((string) $f['variants'], true) ?: [];
      $products[$i2]['stock'] = shop_num($f['stock']);
      $products[$i2]['featured'] = strtolower(trim((string) ($f['featured'] ?? ''))) === 'yes';
      $products[$i2]['scheduled'] = $products[$i2]['show'] && $products[$i2]['golive'] > shop_today();
    }
    bk_json(['ok' => true, 'products' => $products, 'categories' => $cats, 'at' => date('g:i A'), 'today' => shop_today(),
             'default_install' => (function () { try { return shop_catalog()['settings']['default_install']; } catch (Throwable $e) { return 120; } })(), 'extra_unit_pct' => 15, 'round_to' => 5]);

  // Add a new product (id empty) or save changes to one. New products get a web address (ID) and an SKU that never repeat.
  case 'save_product':
    $f = (array) ($in['fields'] ?? []);
    $id = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($in['id'] ?? '')));
    $err = [];
    if (trim((string) ($f['type'] ?? '')) === '') $err[] = 'Product type';
    if (trim((string) ($f['name'] ?? '')) === '') $err[] = 'a name';
    if (trim((string) ($f['brand'] ?? '')) === '' && trim((string) ($f['feature'] ?? '')) === '') $err[] = 'Brand + Model, or Main feature';
    if (trim((string) ($f['category'] ?? '')) === '') $err[] = 'a category';
    if (shop_num($f['price'] ?? null) === null) $err[] = 'our price';
    if (shop_num($f['install'] ?? null) === null) $err[] = 'the installation price';
    if ($err) bk_json(['ok' => false, 'error' => 'Please fill: ' . implode(', ', $err) . '.'], 400);
    try {
      $sh = adm_products_sheet(); $col = $sh['col']; $head = $sh['head'];
      // First save: add the new columns (Product type, Main feature, Our SKU) at the end of the header row.
      $add = [];
      foreach (ADM_NEW_HEADERS as $k => $label) if ($col[$k] === null) { $col[$k] = count($head); $head[] = $label; $add[] = ['range' => 'Products!' . adm_col_letter($col[$k]) . '1', 'values' => [[$label]]]; }
      if ($add) { adm_ensure_cols('Products', count($head) + 2); bk_api('POST', adm_sheet_url('/values:batchUpdate'), ['valueInputOption' => 'RAW', 'data' => $add]); }
      $ids = []; $skus = []; $rowNo = null; $last = 1;
      foreach ($sh['rows'] as $i => $r) {
        $rid = trim((string) ($r[$col['id']] ?? ''));
        if ($rid !== '' || trim((string) ($r[$col['name']] ?? '')) !== '') $last = $i + 2;
        if ($rid !== '') $ids[] = $rid;
        if ($col['sku'] !== null && preg_match('/-(\d{5})$/', (string) ($r[$col['sku']] ?? ''), $m)) $skus[] = (int) $m[1];
        if ($id !== '' && $rid === $id) $rowNo = $i + 2;
      }
      $isNew = $id === '';
      if (!$isNew && !$rowNo) bk_json(['ok' => false, 'error' => 'This product is no longer in the sheet. Reload.'], 404);
      if ($isNew) {
        $base = adm_slugify((string) $f['name']) ?: 'product';
        $id = $base; for ($n = 2; in_array($id, $ids, true); $n++) $id = "$base-$n";
        $rowNo = $last + 1;
        $code = strtoupper(substr(preg_replace('/[^a-z]/i', '', explode(' ', trim((string) $f['category']))[0]), 0, 3)) ?: 'PRD';
        $f['sku'] = 'FPE-' . $code . '-' . (max(array_merge([24800], $skus)) + 1);
      } elseif ($col['sku'] !== null && trim((string) ($sh['rows'][$rowNo - 2][$col['sku']] ?? '')) !== '') {
        $f['sku'] = $sh['rows'][$rowNo - 2][$col['sku']];   // an SKU never changes once given
      } else {
        $code = strtoupper(substr(preg_replace('/[^a-z]/i', '', explode(' ', trim((string) $f['category']))[0]), 0, 3)) ?: 'PRD';
        $f['sku'] = 'FPE-' . $code . '-' . (max(array_merge([24800], $skus)) + 1);
      }
      $f['show'] = ($f['show'] ?? '') === 'oos' ? 'Out of stock' : (!empty($f['show']) ? 'Yes' : 'No');
      foreach (['sale_ends', 'golive'] as $k) if (isset($f[$k])) $f[$k] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $f[$k]) ? $f[$k] : '';
      if (isset($f['stock'])) $f['stock'] = ($n = shop_num($f['stock'])) === null ? '' : max(0, (int) $n);
      // Colours: each gets a code + SKU; the first colour sets the price shown in lists.
      $oldV = (!$isNew && $col['variants'] !== null) ? (json_decode((string) ($sh['rows'][$rowNo - 2][$col['variants']] ?? ''), true) ?: []) : [];
      // Our SKU always ends the product name, e.g. "Pull-Down Kitchen Faucet – Brushed Nickel (FPE-KIT-24806)"
      if (!empty($f['sku'])) $f['name'] = trim(preg_replace('/\s*\(FPE-[A-Z]+-\d+\)\s*$/', '', (string) $f['name'])) . ' (' . $f['sku'] . ')';
      $vars = adm_clean_variants((array) ($in['variants'] ?? []), (string) $f['sku'], $oldV);
      $f['variants'] = $vars ? json_encode($vars, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
      if ($vars) { $f['price'] = $vars[0]['price']; if ($vars[0]['cost'] !== null) $f['cost'] = $vars[0]['cost']; }
      $L = fn($k) => adm_col_letter($col[$k]);
      $data = [];
      foreach (ADM_EDITABLE as $k) if ($col[$k] !== null && array_key_exists($k, $f))
        $data[] = ['range' => 'Products!' . $L($k) . $rowNo, 'values' => [[adm_cell($f[$k], in_array($k, ADM_NUMBERS, true))]]];
      if ($isNew) {
        $data[] = ['range' => 'Products!' . $L('id') . $rowNo, 'values' => [[$id]]];
        if ($col['total'] !== null) $data[] = ['range' => 'Products!' . $L('total') . $rowNo, 'values' => [["={$L('price')}$rowNo+{$L('install')}$rowNo"]]];
        if ($col['profit'] !== null) $data[] = ['range' => 'Products!' . $L('profit') . $rowNo, 'values' => [["=IF({$L('cost')}$rowNo=\"\",\"\",{$L('price')}$rowNo-{$L('cost')}$rowNo)"]]];
        if ($col['cheaper'] !== null) $data[] = ['range' => 'Products!' . $L('cheaper') . $rowNo, 'values' => [["=IF({$L('hd')}$rowNo=\"\",\"\",{$L('hd')}$rowNo-{$L('price')}$rowNo)"]]];
      }
      bk_api('POST', adm_sheet_url('/values:batchUpdate'), ['valueInputOption' => 'USER_ENTERED', 'data' => $data]);
    } catch (Throwable $e) {
      $m = $e->getMessage();
      if (stripos($m, 'permission') !== false) $m = 'The website can read the sheet but not change it yet. Share the sheet as Editor with the service account.';
      bk_json(['ok' => false, 'error' => $m], 503);
    }
    // Photos added before the first save were kept under a draft name: move them to the product.
    $draft = preg_replace('/[^a-z0-9-]/', '', (string) ($in['draft'] ?? ''));
    if ($isNew && str_starts_with($draft, 'draft-') && is_dir((string) shop_upload_dir($draft)) && !is_dir((string) shop_upload_dir($id))) @rename(shop_upload_dir($draft), shop_upload_dir($id));
    adm_clear_cache();
    $synced = adm_trigger_sync();
    adm_log(($isNew ? 'added' : 'edited') . " product \"$id\"");
    bk_json(['ok' => true, 'id' => $id, 'sku' => $f['sku'], 'new' => $isNew, 'synced' => $synced]);

  // Orders from the "Orders" tab, newest first, with this month's and all-time sales.
  case 'orders':
    try { shop_orders_tab(); $rows = shop_sheet('GET', '/values/' . rawurlencode('Orders!A1:V3000') . '?valueRenderOption=UNFORMATTED_VALUE')['values'] ?? []; }
    catch (Throwable $e) { bk_json(['ok' => false, 'error' => 'Could not read orders: ' . $e->getMessage()], 503); }
    $month = date('Y-m'); $sum = ['month' => ['sales' => 0, 'fees' => 0, 'pocket' => 0, 'count' => 0], 'all' => ['sales' => 0, 'fees' => 0, 'pocket' => 0, 'count' => 0]];
    $out = [];
    foreach ($rows as $i => $r) {
      if ($i === 0 || trim((string) ($r[0] ?? '')) === '') continue;
      // Not paid (customer opened the payment page and left): kept in the sheet, never shown in the panel
      if (trim((string) ($r[2] ?? '')) === 'Waiting for payment') continue;
      $o = ['id' => $r[0], 'created' => (string) ($r[1] ?? ''), 'status' => (string) ($r[2] ?? ''), 'paid_at' => (string) ($r[3] ?? ''),
            'name' => $r[4] ?? '', 'phone' => (string) ($r[5] ?? ''), 'email' => $r[6] ?? '', 'address' => $r[7] ?? '', 'when' => $r[8] ?? '', 'items' => $r[9] ?? '',
            'hst' => shop_num($r[14] ?? null), 'total' => shop_num($r[15] ?? null), 'fee' => shop_num($r[16] ?? null), 'pocket' => shop_num($r[17] ?? null), 'stock' => $r[19] ?? ''];
      if ($o['status'] === 'Paid') foreach (['all', 'month'] as $k) {
        if ($k === 'month' && !str_starts_with($o['paid_at'] ?: $o['created'], $month)) continue;
        $sum[$k]['sales'] += ($o['total'] ?? 0) - ($o['hst'] ?? 0); $sum[$k]['fees'] += $o['fee'] ?? 0; $sum[$k]['pocket'] += $o['pocket'] ?? 0; $sum[$k]['count']++;
      }
      $out[] = $o;
    }
    bk_json(['ok' => true, 'orders' => array_reverse($out), 'sum' => $sum]);

  // Asks Square about every order still waiting for payment (last 10 days).
  case 'check_payments':
    $done = 0; $paid = 0;
    try {
      shop_orders_tab();
      $rows = shop_sheet('GET', '/values/' . rawurlencode('Orders!A1:C3000'))['values'] ?? [];
      foreach ($rows as $i => $r) {
        if ($i === 0 || ($r[2] ?? '') !== 'Waiting for payment' || strtotime((string) ($r[1] ?? '')) < time() - 10 * 86400) continue;
        if (++$done > 20) break;
        if (shop_confirm_order((string) $r[0]) === 'paid') $paid++;
      }
    } catch (Throwable $e) { bk_json(['ok' => false, 'error' => $e->getMessage()], 503); }
    bk_json(['ok' => true, 'checked' => min($done, 20), 'paid' => $paid]);

  // ---- Promo codes (tab "Promotions") ----
  case 'promos':
    try {
      shop_tab_ensure('Promotions', ['Code', 'Percent off products', 'Starts (date)', 'Expires (date)', 'Active', 'Max uses (blank = no limit)', 'Times used', 'Excluded product IDs (comma)', 'Notes']);
      $rows = shop_sheet('GET', '/values/' . rawurlencode('Promotions!A2:I300') . '?valueRenderOption=UNFORMATTED_VALUE')['values'] ?? [];
    } catch (Throwable $e) { bk_json(['ok' => false, 'error' => $e->getMessage()], 503); }
    $out = [];
    foreach ($rows as $r) if (trim((string) ($r[0] ?? '')) !== '') $out[] = ['code' => strtoupper(trim((string) $r[0])), 'pct' => shop_num($r[1] ?? null), 'starts' => shop_date($r[2] ?? ''),
      'expires' => shop_date($r[3] ?? ''), 'active' => strtolower(trim((string) ($r[4] ?? 'yes'))) !== 'no', 'max' => shop_num($r[5] ?? null), 'used' => (int) (shop_num($r[6] ?? null) ?? 0),
      'exclude' => array_values(array_filter(array_map('trim', explode(',', strtolower((string) ($r[7] ?? '')))))), 'notes' => (string) ($r[8] ?? '')];
    bk_json(['ok' => true, 'promos' => $out, 'low_margin' => SHOP_LOW_MARGIN]);

  case 'promo_save':
    $v = (array) ($in['promo'] ?? []);
    $code = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string) ($v['code'] ?? '')));
    $pct = shop_num($v['pct'] ?? null);
    if (strlen($code) < 3 || $pct === null || $pct <= 0 || $pct > 90) bk_json(['ok' => false, 'error' => 'Code (3+ letters/numbers) and a percent between 1 and 90 are needed.'], 400);
    $date = fn($x) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $x) ? $x : '';
    $ex = implode(', ', array_filter(array_map(fn($x) => preg_replace('/[^a-z0-9-]/', '', strtolower((string) $x)), (array) ($v['exclude'] ?? []))));
    try {
      shop_tab_ensure('Promotions', ['Code', 'Percent off products', 'Starts (date)', 'Expires (date)', 'Active', 'Max uses (blank = no limit)', 'Times used', 'Excluded product IDs (comma)', 'Notes']);
      $rows = shop_sheet('GET', '/values/' . rawurlencode('Promotions!A1:G300'))['values'] ?? [];
      $row = null; $used = 0;
      foreach ($rows as $i => $r) if ($i > 0 && strtoupper(trim((string) ($r[0] ?? ''))) === $code) { $row = $i + 1; $used = (int) ($r[6] ?? 0); }
      if (!$row) $row = max(1, count($rows)) + 1;
      elseif (!empty($v['is_new'])) bk_json(['ok' => false, 'error' => 'That code already exists.'], 400);
      $max = shop_num($v['max'] ?? null);
      shop_sheet('PUT', '/values/' . rawurlencode("Promotions!A$row:I$row") . '?valueInputOption=USER_ENTERED', ['values' => [[
        $code, $pct, $date($v['starts'] ?? ''), $date($v['expires'] ?? ''), empty($v['active']) ? 'No' : 'Yes', $max === null ? '' : (int) $max, $used, $ex, adm_cell($v['notes'] ?? '')]]]);
    } catch (Throwable $e) { bk_json(['ok' => false, 'error' => $e->getMessage()], 503); }
    adm_clear_cache(); adm_log("promo $code saved");
    bk_json(['ok' => true]);

  // ---- Add-ons (tab "Add-ons") ----
  case 'addons':
    try {
      shop_tab_ensure('Add-ons', ['Add-on ID', 'Name', 'Your cost $ (private)', 'Price $', 'Used on (product IDs, comma)', 'Active', 'Notes']);
      $rows = shop_sheet('GET', '/values/' . rawurlencode('Add-ons!A2:G300') . '?valueRenderOption=UNFORMATTED_VALUE')['values'] ?? [];
    } catch (Throwable $e) { bk_json(['ok' => false, 'error' => $e->getMessage()], 503); }
    $out = [];
    foreach ($rows as $r) if (trim((string) ($r[0] ?? '')) !== '') $out[] = ['id' => (string) $r[0], 'name' => (string) ($r[1] ?? ''), 'cost' => shop_num($r[2] ?? null),
      'price' => shop_num($r[3] ?? null), 'on' => array_values(array_filter(array_map('trim', explode(',', strtolower((string) ($r[4] ?? '')))))),
      'active' => strtolower(trim((string) ($r[5] ?? 'yes'))) !== 'no', 'notes' => (string) ($r[6] ?? '')];
    bk_json(['ok' => true, 'addons' => $out]);

  case 'addon_save':
    $v = (array) ($in['addon'] ?? []);
    $name = trim(mb_substr(strip_tags((string) ($v['name'] ?? '')), 0, 80)); $price = shop_num($v['price'] ?? null);
    if ($name === '' || $price === null) bk_json(['ok' => false, 'error' => 'Name and price are needed.'], 400);
    $on = implode(', ', array_filter(array_map(fn($x) => preg_replace('/[^a-z0-9-]/', '', strtolower((string) $x)), (array) ($v['on'] ?? []))));
    try {
      shop_tab_ensure('Add-ons', ['Add-on ID', 'Name', 'Your cost $ (private)', 'Price $', 'Used on (product IDs, comma)', 'Active', 'Notes']);
      $rows = shop_sheet('GET', '/values/' . rawurlencode('Add-ons!A1:A300'))['values'] ?? [];
      $ids = array_map(fn($r) => (string) ($r[0] ?? ''), array_slice($rows, 1));
      $id = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($v['id'] ?? '')));
      $row = $id !== '' ? array_search($id, $ids, true) : false;
      if ($row === false) { $base = adm_slugify($name) ?: 'addon'; $id = $base; for ($n = 2; in_array($id, $ids, true); $n++) $id = "$base-$n"; $row = count($rows) + 1; }
      else $row = $row + 2;
      shop_sheet('PUT', '/values/' . rawurlencode("Add-ons!A$row:G$row") . '?valueInputOption=USER_ENTERED', ['values' => [[
        $id, adm_cell($name), adm_cell($v['cost'] ?? '', true), $price, $on, empty($v['active']) ? 'No' : 'Yes', adm_cell($v['notes'] ?? '')]]]);
    } catch (Throwable $e) { bk_json(['ok' => false, 'error' => $e->getMessage()], 503); }
    adm_clear_cache(); adm_log("add-on $id saved");
    bk_json(['ok' => true, 'id' => $id]);

  // GitHub key: lets every save start the website update at once (instead of waiting for GitHub's timer)
  case 'gh_status':
    bk_json(['ok' => true, 'connected' => (adm_read('shop-admin.json')['github_token'] ?? '') !== '']);

  case 'gh_save':
    $t = trim((string) ($in['token'] ?? ''));
    if (!preg_match('/^(github_pat_|ghp_)[A-Za-z0-9_]{20,}$/', $t)) bk_json(['ok' => false, 'error' => 'That does not look like a GitHub key (it starts with github_pat_).'], 400);
    try {
      bk_http('GET', 'https://api.github.com/repos/callamrik-ctrl/Fateh-website-Astro/actions/workflows/shop-sync.yml',
        null, ['Authorization: Bearer ' . $t, 'Accept: application/vnd.github+json', 'User-Agent: fateh-shop-admin']);
    } catch (Throwable $e) { bk_json(['ok' => false, 'error' => 'GitHub did not accept this key: ' . $e->getMessage()], 400); }
    $cfg = adm_read('shop-admin.json'); $cfg['github_token'] = $t;
    if (!adm_write('shop-admin.json', $cfg)) bk_json(['ok' => false, 'error' => 'Could not save.'], 500);
    adm_log('GitHub key saved');
    bk_json(['ok' => true, 'started' => adm_trigger_sync()]);

  case 'update_site':
    if (!adm_trigger_sync()) bk_json(['ok' => false, 'error' => 'Add the GitHub key in Settings first.'], 400);
    adm_log('website update started by hand');
    bk_json(['ok' => true]);

  // Claude API key for "Fill from a link" (rewrites wording in your own words)
  case 'ai_status':
    bk_json(['ok' => true, 'connected' => (adm_read('anthropic.json')['api_key'] ?? '') !== '']);

  case 'ai_save':
    $k = trim((string) ($in['key'] ?? ''));
    if (!preg_match('/^sk-ant-[A-Za-z0-9_\-]{20,}$/', $k)) bk_json(['ok' => false, 'error' => 'That does not look like a Claude API key (it starts with sk-ant-).'], 400);
    if (!adm_write('anthropic.json', ['api_key' => $k, 'saved' => date('c')])) bk_json(['ok' => false, 'error' => 'Could not save.'], 500);
    adm_log('Claude API key saved');
    bk_json(['ok' => true]);

  // Labour rules (Settings tab rows 13–18)
  case 'settings':
    $s = shop_catalog()['settings'];
    bk_json(['ok' => true, 'settings' => $s + ['toilet_rules' => SHOP_TOILET_RULES, 'toilet_full' => SHOP_TOILET_FULL_UNITS]]);

  case 'settings_save':
    $v = (array) ($in['settings'] ?? []);
    $n = fn($k, $min, $max, $d) => max($min, min($max, (float) (shop_num($v[$k] ?? null) ?? $d)));
    $rows = [
      ['Default installation price for new products ($)', $n('default_install', 0, 5000, 120), 'Set in the shop admin panel. Each product can have its own price.'],
      ['Same product, extra unit in the same visit: labour less by (%)', $n('extra_pct', 0, 100, 15), 'Set in the shop admin panel.'],
      ['Round discounted labour to the nearest ($)', $n('round_to', 1, 100, 5), 'Set in the shop admin panel. Example: $102 → $100.'],
      ['Discount on different products, same visit', !empty($v['mix_on']) ? 'Yes' : 'No', 'Most expensive labour always full; 2nd and 3rd product get the discount.'],
      ['Different-products discount type ($ or %)', ($v['mix_type'] ?? '$') === '%' ? '%' : '$', ''],
      ['Different-products discount amount', $n('mix_amount', 0, 1000, 10), ''],
    ];
    try {
      shop_sheet('PUT', '/values/' . rawurlencode('Settings!A13:C18') . '?valueInputOption=RAW', ['values' => $rows]);
      // Travel rules (rows 2–4 and 12 of the Settings tab)
      if (isset($v['free_minutes'])) {
        shop_sheet('PUT', '/values/' . rawurlencode('Settings!B2:B4') . '?valueInputOption=RAW', ['values' => [[$n('free_minutes', 0, 240, 30)], [$n('fee_per_15', 0, 500, 25)], [$n('max_minutes', 5, 480, 60)]]]);
        shop_sheet('PUT', '/values/' . rawurlencode('Settings!B12') . '?valueInputOption=RAW', ['values' => [[$n('max_km', 1, 500, 50)]]]);
      }
    }
    catch (Throwable $e) { bk_json(['ok' => false, 'error' => $e->getMessage()], 503); }
    adm_clear_cache(); adm_log('labour settings saved');
    bk_json(['ok' => true]);

  // One piece used from stock (e.g. on a service call). At 1 left: email. At 0: back to "pick up from supplier".
  case 'stock_minus':
    $key = trim((string) ($in['id'] ?? ''));
    try {
      $sh = adm_products_sheet(); $col = $sh['col'];
      if ($col['stock'] === null) bk_json(['ok' => false, 'error' => 'No stock column yet. Save a product with stock first.'], 400);
      $row = null; foreach ($sh['rows'] as $i => $r) if (trim((string) ($r[$col['id']] ?? '')) === $key) { $row = $i + 2; $cur = shop_num($r[$col['stock']] ?? null); $name = $r[$col['name']] ?? $key; break; }
      if (!$row || $cur === null) bk_json(['ok' => false, 'error' => 'This product is not kept in stock.'], 400);
      $new = max(0, (int) $cur - 1);
      adm_sheet_set('Products!' . adm_col_letter($col['stock']) . $row, $new === 0 ? '' : (string) $new);
    } catch (Throwable $e) { bk_json(['ok' => false, 'error' => $e->getMessage()], 503); }
    if ($new === 1) bk_mail(ADM_EMAIL, "Shop stock: only 1 left – $name", "Only 1 piece of \"$name\" is left in stock.\nWhen it runs out the shop keeps selling it as \"pick up from supplier\" – nothing goes out of stock.");
    if ($new === 0) bk_mail(ADM_EMAIL, "Shop stock: $name now from supplier", "The last piece of \"$name\" was used. The shop now sells it as \"pick up from supplier\".");
    adm_log("stock -1 \"$key\" -> $new");
    bk_json(['ok' => true, 'stock' => $new === 0 ? null : $new]);

  // Reads a supplier / brand product page and fills the form (Claude rewrites the wording when an API key is set).
  case 'fetch_link':
    // Link, or (when a site blocks reading) the page text pasted by hand and/or a screenshot
    $url = trim((string) ($in['url'] ?? '')); $pasted = mb_substr(trim((string) ($in['text'] ?? '')), 0, 80000);
    $img = (string) ($in['image'] ?? ''); $imgType = 'image/jpeg';
    if ($img !== '' && preg_match('#^data:(image/(?:jpeg|png|webp));base64,(.+)$#s', $img, $im)) { $imgType = $im[1]; $img = $im[2]; } elseif ($img !== '') $img = '';
    if (strlen($img) > 6_000_000) bk_json(['ok' => false, 'error' => 'Screenshot is too big.'], 400);
    if ($pasted !== '' || $img !== '') {
      if (!(adm_read('anthropic.json')['api_key'] ?? '')) bk_json(['ok' => false, 'error' => 'Reading pasted text or a screenshot needs the Claude key in Settings.'], 400);
      $facts = ['name' => '', 'brand' => '', 'model' => '', 'description' => '', 'colour' => ''];
      $ai = adm_ai_fill($facts, $pasted, $img, $imgType);
      if (!$ai || !array_filter(array_map(fn($v) => is_array($v) ? count($v) : trim((string) $v), $ai))) bk_json(['ok' => false, 'error' => $GLOBALS['ADM_AI_ERR'] ?? 'No product details found in that text or screenshot.'], 404);
      adm_log('read pasted product details');
      bk_json(['ok' => true, 'ai' => true, 'fields' => $ai, 'link' => $url]);
    }
    try { $html = adm_fetch_page($url); }
    catch (Throwable $e) { bk_json(['ok' => false, 'blocked' => true, 'error' => $e->getMessage()], 400); }
    $facts = adm_page_facts($html);
    $blockedPage = $facts['name'] === '' && preg_match('/captcha|robot check|not a robot|access denied|are you a human/i', mb_substr($html, 0, 60000));
    $ai = $blockedPage ? null : adm_ai_fill($facts, adm_page_text($html));
    if ($ai && !array_filter(array_map(fn($v) => is_array($v) ? count($v) : trim((string) $v), $ai))) $ai = null;
    if (!$ai && $facts['name'] === '' && $facts['description'] === '') bk_json(['ok' => false, 'blocked' => true, 'error' => 'This website blocks automatic reading.'], 404);
    adm_log('read link ' . parse_url($url, PHP_URL_HOST));
    bk_json(['ok' => true, 'ai' => (bool) $ai, 'fields' => $ai ?: ['brand' => $facts['brand'], 'model' => $facts['model'], 'short' => $facts['description'], 'finish' => $facts['colour'], 'name_hint' => $facts['name']], 'link' => $url]);

  // ---- Zoho Books (invoice for each paid online order) ----
  case 'zoho_status':
    $z = adm_read('zoho.json');
    bk_json(['ok' => true, 'connected' => !empty($z['refresh_token']) && !empty($z['org_id']), 'org' => $z['org_name'] ?? '', 'tax' => $z['tax_name'] ?? '']);

  case 'zoho_save':
    $id = trim((string) ($in['client_id'] ?? '')); $sec = trim((string) ($in['client_secret'] ?? '')); $code = trim((string) ($in['code'] ?? ''));
    if ($id === '' || $sec === '' || $code === '') bk_json(['ok' => false, 'error' => 'Fill Client ID, Client Secret and the code.'], 400);
    $tok = null; $acc = '';
    foreach (['https://accounts.zohocloud.ca', 'https://accounts.zoho.com', 'https://accounts.zoho.eu', 'https://accounts.zoho.in', 'https://accounts.zoho.com.au'] as $a) {
      $ch = curl_init("$a/oauth/v2/token");
      curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'authorization_code', 'client_id' => $id, 'client_secret' => $sec, 'code' => $code])]);
      $j = json_decode((string) curl_exec($ch), true) ?: []; curl_close($ch);
      if (!empty($j['refresh_token'])) { $tok = $j; $acc = $a; break; }
    }
    if (!$tok) bk_json(['ok' => false, 'error' => 'Zoho did not accept the code. Codes work for a few minutes only – make a new one and try again.'], 400);
    $c = ['client_id' => $id, 'client_secret' => $sec, 'refresh_token' => $tok['refresh_token'], 'accounts' => $acc, 'api_domain' => rtrim($tok['api_domain'] ?? 'https://www.zohoapis.com', '/')];
    try {
      $orgs = shop_zoho_http('GET', $c['api_domain'] . '/books/v3/organizations', null, ['Authorization: Zoho-oauthtoken ' . $tok['access_token']])['organizations'] ?? [];
      if (!$orgs) throw new RuntimeException('No Zoho Books organization found on this account.');
      $org = $orgs[0]; foreach ($orgs as $o) if (stripos($o['name'] ?? '', 'fateh') !== false) { $org = $o; break; }
      $c['org_id'] = (string) $org['organization_id']; $c['org_name'] = (string) ($org['name'] ?? '');
      $taxes = shop_zoho_api($c, $tok['access_token'], 'GET', '/settings/taxes')['taxes'] ?? [];
      $c['tax_id'] = shop_zoho_pick_tax($taxes);
      foreach ($taxes as $t) if ((string) $t['tax_id'] === $c['tax_id']) $c['tax_name'] = (string) ($t['tax_name'] ?? 'HST');
    } catch (Throwable $e) { bk_json(['ok' => false, 'error' => $e->getMessage()], 400); }
    if (!adm_write('zoho.json', $c)) bk_json(['ok' => false, 'error' => 'Could not save on the server.'], 500);
    adm_log('connected Zoho Books (' . $c['org_name'] . ')');
    bk_json(['ok' => true, 'org' => $c['org_name'], 'tax' => $c['tax_name'] ?? '']);

  // ---- Payments: Test (Square sandbox) or Live (real cards) ----
  case 'square_status':
    $f = shop_square_file(); $c = $f ? (array) json_decode((string) file_get_contents($f), true) : [];
    bk_json(['ok' => true, 'found' => (bool) $f, 'mode' => ($c['env'] ?? 'sandbox') === 'production' ? 'live' : 'test',
      'live_ready' => !empty($c['production_token']) && !empty($c['production_location_id'] ?? $c['location_id'] ?? '')]);

  case 'square_mode':
    $f = shop_square_file(); if (!$f) bk_json(['ok' => false, 'error' => 'Square settings file not found on the server.'], 500);
    $c = (array) json_decode((string) file_get_contents($f), true); $live = ($in['mode'] ?? '') === 'live';
    if ($live) {
      if (empty($c['production_token']) || empty($c['production_location_id'] ?? $c['location_id'] ?? '')) bk_json(['ok' => false, 'error' => 'The real (production) Square key is not on the server yet.'], 400);
      $loc = $c['production_location_id'] ?? $c['location_id'];
      $ch = curl_init('https://connect.squareup.com/v2/locations/' . rawurlencode($loc));
      curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $c['production_token'], 'Square-Version: 2024-10-17']]);
      $r = json_decode((string) curl_exec($ch), true) ?: []; $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
      if ($code !== 200) bk_json(['ok' => false, 'error' => 'The real Square key did not work: ' . ($r['errors'][0]['detail'] ?? "HTTP $code")], 400);
    }
    $c['env'] = $live ? 'production' : 'sandbox';
    if (@file_put_contents($f, json_encode($c, JSON_PRETTY_PRINT), LOCK_EX) === false) bk_json(['ok' => false, 'error' => 'Could not save on the server.'], 500);
    adm_log('payments switched to ' . ($live ? 'LIVE' : 'test'));
    bk_json(['ok' => true, 'mode' => $live ? 'live' : 'test']);

  case 'lead_get': bk_json(['ok' => true, 'days' => shop_lead_days()]);
  case 'lead_save':
    $n = max(0, min(14, (int) ($in['days'] ?? 2)));
    if (!adm_write('shop-lead.json', ['days' => $n])) bk_json(['ok' => false, 'error' => 'Could not save on the server.'], 500);
    adm_log("earliest install set to $n days"); bk_json(['ok' => true, 'days' => $n]);

  // Base installation price of one category (blank = use the default). Products keep their own price; new ones start with this.
  case 'cat_install':
    $name = trim((string) ($in['name'] ?? '')); $raw = trim((string) ($in['install'] ?? ''));
    $val = $raw === '' ? '' : shop_num($raw);
    if ($name === '' || ($raw !== '' && ($val === null || $val < 0 || $val > 10000))) bk_json(['ok' => false, 'error' => 'Type a price in dollars, or leave it empty.'], 400);
    try {
      $row = null; foreach (adm_categories() as $c) if ($c['name'] === $name) $row = $c['row'];
      if (!$row) bk_json(['ok' => false, 'error' => 'Category not found – reload the page.'], 404);
      bk_api('PUT', adm_sheet_url('/values/' . rawurlencode('Categories!G1'), ['valueInputOption' => 'RAW']), ['values' => [['Base installation $ (blank = default)']]]);
      bk_api('PUT', adm_sheet_url('/values/' . rawurlencode("Categories!G$row"), ['valueInputOption' => 'RAW']), ['values' => [[$val === '' ? '' : round($val, 2)]]]);
    } catch (Throwable $e) { bk_json(['ok' => false, 'error' => $e->getMessage()], 503); }
    adm_log("category \"$name\" base installation -> " . ($val === '' ? 'default' : $val));
    bk_json(['ok' => true, 'install' => $val === '' ? null : round($val, 2)]);

  case 'add_category':
    $name = trim(mb_substr(strip_tags((string) ($in['name'] ?? '')), 0, 60)); $dept = trim(mb_substr(strip_tags((string) ($in['dept'] ?? '')), 0, 60));
    if ($name === '' || $dept === '') bk_json(['ok' => false, 'error' => 'Type the category name and department.'], 400);
    try {
      $cats = adm_categories();
      foreach ($cats as $c) if (strcasecmp($c['name'], $name) === 0) bk_json(['ok' => false, 'error' => 'That category already exists.'], 400);
      $row = max(array_merge([1], array_column($cats, 'row'))) + 1;
      bk_api('PUT', adm_sheet_url('/values/' . rawurlencode("Categories!A$row:D$row"), ['valueInputOption' => 'RAW']),
        ['values' => [[adm_cell($name), adm_cell($dept), 'Yes', count($cats) + 1]]]);
    } catch (Throwable $e) { bk_json(['ok' => false, 'error' => $e->getMessage()], 503); }
    adm_log("added category \"$name\" ($dept)"); adm_trigger_sync();
    bk_json(['ok' => true]);

  // ---- Photos (kept privately on the server; the shop sync turns them into WebP on the site) ----
  case 'photo_upload':
    $pid = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($_POST['product'] ?? '')));
    $f = $_FILES['photo'] ?? null;
    if ($pid === '' || !$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) bk_json(['ok' => false, 'error' => 'Upload failed. Try again.'], 400);
    if ($f['size'] > 12 * 1024 * 1024) bk_json(['ok' => false, 'error' => 'Photo is too big (max 12 MB).'], 400);
    $info = @getimagesize($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
    if (!$ext) bk_json(['ok' => false, 'error' => 'Use a JPG, PNG or WebP photo.'], 400);
    $dir = shop_upload_dir($pid);
    if (!$dir || (!is_dir($dir) && !@mkdir($dir, 0700, true))) bk_json(['ok' => false, 'error' => 'The server could not save photos.'], 500);
    if (count(shop_server_photos($pid)) >= 10) bk_json(['ok' => false, 'error' => 'Up to 10 photos per product.'], 400);
    $pidPhoto = 's' . bin2hex(random_bytes(5));
    if (!move_uploaded_file($f['tmp_name'], "$dir/$pidPhoto.$ext")) bk_json(['ok' => false, 'error' => 'Could not save the photo.'], 500);
    $order = (array) json_decode((string) @file_get_contents("$dir/order.json"), true);
    $order[] = "$pidPhoto.$ext";
    file_put_contents("$dir/order.json", json_encode(array_values($order)));
    adm_clear_cache();
    adm_trigger_sync(); // photo goes on the site in ~3-4 min (queued runs merge into one)
    bk_json(['ok' => true, 'photo' => $pidPhoto]);

  case 'photo_order':
    $pid = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($in['product'] ?? '')));
    $have = shop_server_photos($pid);
    $byId = array_column($have, 'name', 'id');
    $order = [];
    foreach ((array) ($in['order'] ?? []) as $p) if (isset($byId[$p])) $order[] = $byId[$p];
    foreach ($have as $h) if (!in_array($h['name'], $order, true)) $order[] = $h['name'];
    if ($have) { file_put_contents(shop_upload_dir($pid) . '/order.json', json_encode($order)); adm_trigger_sync(); }
    bk_json(['ok' => true]);

  case 'photo_delete':
    $pid = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($in['product'] ?? '')));
    foreach (shop_server_photos($pid) as $h) if ($h['id'] === ($in['photo'] ?? '')) { @unlink($h['file']); adm_log("deleted photo $pid/{$h['name']}"); }
    adm_trigger_sync();
    bk_json(['ok' => true]);

  // Live / Off for one product or one category. Finds the row again by its name/ID before writing.
  case 'set_show':
    $kind = (string) ($in['kind'] ?? ''); $key = trim((string) ($in['key'] ?? ''));
    $val = ($in['state'] ?? '') === 'oos' ? 'Out of stock' : (($in['state'] ?? '') === 'yes' || (!isset($in['state']) && !empty($in['show'])) ? 'Yes' : 'No');
    if ($kind === 'category' && $val === 'Out of stock') $val = 'No';
    $wasOos = false; $pname = $key;
    if (!in_array($kind, ['product', 'category'], true) || $key === '') bk_json(['ok' => false, 'error' => 'Bad request'], 400);
    try {
      $range = $kind === 'product' ? 'Products!A1:D600' : 'Categories!A1:A100';
      $list = bk_api('GET', adm_sheet_url('/values/' . rawurlencode($range)))['values'] ?? [];
      $row = null; $k = $kind === 'product' ? 1 : 0;
      foreach ($list as $i => $r) if ($i > 0 && trim((string) ($r[$k] ?? '')) === $key) {
        $row = $i + 1;
        if ($kind === 'product') { $wasOos = strtolower(trim((string) ($r[0] ?? ''))) === 'out of stock'; $pname = $r[3] ?? $key; }
        break;
      }
      if (!$row) bk_json(['ok' => false, 'error' => 'Not found in the sheet – reload the page.'], 404);
      adm_sheet_set(($kind === 'product' ? 'Products!A' : 'Categories!C') . $row, $val);
    } catch (Throwable $e) {
      $m = $e->getMessage();
      if (stripos($m, 'permission') !== false) $m = 'The website can read the sheet but not change it yet. Share the sheet as Editor with the service account (see setup steps).';
      bk_json(['ok' => false, 'error' => $m], 503);
    }
    adm_clear_cache();
    $synced = adm_trigger_sync();
    $told = ($kind === 'product' && $wasOos && $val === 'Yes') ? shop_notify_waitlist($key, (string) $pname) : 0;
    adm_log("$kind \"$key\" -> $val" . ($told ? " ($told waiting customers emailed)" : ''));
    bk_json(['ok' => true, 'show' => $val === 'Yes', 'state' => $val === 'Yes' ? 'yes' : ($val === 'No' ? 'no' : 'oos'), 'synced' => $synced, 'told' => $told]);

  default:
    bk_json(['ok' => false, 'error' => 'Unknown action'], 400);
}
