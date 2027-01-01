<?php
// Shared code for shop.fatehplumelec.com/api/*.php. No secrets in this file.
// Prices, installation prices and shop rules come from the Google Sheet
// "Fateh Shop – Product Catalogue (Website)", read with the booking service account.
// Square keys are read from booking-private/square.json, OUTSIDE the website folders.

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }

require_once dirname(__DIR__, 2) . '/api/_booking.php';

const SHOP_SHEET_ID = '1TGbuVL8PvBh4NDAP1vWL0c-xB7ZpNdqxdYVMqykJPlQ';
const SHOP_ORIGIN   = 'https://fatehplumelec.com/shop';
const SHOP_CACHE_SECONDS = 300; // sheet changes show on the site within 5 minutes

function shop_cors(): void {
  $o = $_SERVER['HTTP_ORIGIN'] ?? '';
  $h = parse_url($o, PHP_URL_HOST) ?: '';
  if (in_array($h, ['shop.fatehplumelec.com', 'fatehplumelec.com', 'localhost', '127.0.0.1'], true)) {
    header('Access-Control-Allow-Origin: ' . $o);
    header('Vary: Origin');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
  }
  if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
}

function shop_num($v): ?float {
  if ($v === null || $v === '') return null;
  $n = preg_replace('/[^0-9.\-]/', '', (string) $v);
  return $n === '' ? null : (float) $n;
}

/** Whole catalogue + settings from the sheet, cached 5 minutes.
 *  Columns are found by their header text, so the admin panel can add columns at the end. */
function shop_catalog(): array {
  // v3: sale price, go-live date, colours (variants)
  $cache = sys_get_temp_dir() . '/shop_catalog8_' . md5(SHOP_SHEET_ID) . '.json';
  if (@is_readable($cache) && filemtime($cache) > time() - SHOP_CACHE_SECONDS) {
    $c = json_decode((string) file_get_contents($cache), true);
    if (is_array($c)) return $c;
  }
  $url = 'https://sheets.googleapis.com/v4/spreadsheets/' . SHOP_SHEET_ID . '/values:batchGet?'
       . 'ranges=' . rawurlencode('Products!A1:AH600') . '&ranges=' . rawurlencode('Settings!A2:B20')
       . '&valueRenderOption=UNFORMATTED_VALUE';
  try {
    $r = bk_api('GET', $url);
  } catch (Throwable $e) {
    // Sheet unreachable: keep using the last good copy rather than breaking the shop.
    if (@is_readable($cache)) return (array) json_decode((string) file_get_contents($cache), true);
    throw $e;
  }
  $rows = $r['valueRanges'][0]['values'] ?? [];
  $set  = $r['valueRanges'][1]['values'] ?? [];
  $head = array_map(fn($h) => strtolower(trim((string) $h)), array_shift($rows) ?? []);
  $col = function (string $start) use ($head) { foreach ($head as $i => $h) if ($h !== '' && str_starts_with($h, $start)) return $i; return null; };
  $c = ['show' => $col('show on website') ?? 0, 'id' => $col('product id') ?? 1, 'name' => $col('product name') ?? 3,
        'price' => $col('our product price') ?? 13, 'install' => $col('installation price') ?? 14,
        'category' => $col('category') ?? 2, 'short' => $col('short description'), 'features' => $col('key features'), 'size' => $col('size'),
        'sale' => $col('sale price'), 'sale_ends' => $col('sale ends'), 'golive' => $col('go live on'), 'variants' => $col('colours'), 'stock' => $col('stock'), 'cost' => $col('supplier cost')];
  $get = fn($row, $k) => $c[$k] === null ? '' : ($row[$c[$k]] ?? '');
  $products = [];
  foreach ($rows as $row) {
    $slug = trim((string) $get($row, 'id'));
    if ($slug === '') continue;
    $products[$slug] = [
      'show'      => shop_is_live((string) $get($row, 'show'), $get($row, 'golive')),
      'oos'       => strtolower(trim((string) $get($row, 'show'))) === 'out of stock',
      'cost'      => shop_num($get($row, 'cost')),   // private: never sent to the browser
      'name'      => (string) $get($row, 'name'),
      'price'     => shop_num($get($row, 'price')),
      'install'   => shop_num($get($row, 'install')),
      'sale'      => shop_num($get($row, 'sale')),
      'sale_ends' => shop_date($get($row, 'sale_ends')),
      'variants'  => shop_variants((string) $get($row, 'variants')),
      'stock'     => shop_num($get($row, 'stock')),
      'kind'      => shop_labour_kind((string) $get($row, 'category'), (string) $get($row, 'name'), $get($row, 'short') . ' ' . $get($row, 'features') . ' ' . $get($row, 'size'), shop_num($get($row, 'install'))),
    ];
  }
  // Settings rows, by position (see the Settings tab):
  $v = fn($i, $d) => shop_num($set[$i][1] ?? null) ?? $d;
  $settings = [
    'free_minutes'   => $v(0, 30),   // standard area, minutes of normal drive
    'fee_per_15'     => $v(1, 25),   // $ per extra 15 minutes
    'max_minutes'    => $v(2, 60),   // farther = call for a quote
    'hst'            => $v(3, 0.13),
    'time_factor'    => $v(9, 1.25),  // free map times are ideal; make them closer to real driving
    'max_km'         => $v(10, 50),   // farther = call / WhatsApp for a quote
    // Labour rules (rows 13–18 of the Settings tab, edited in the admin panel)
    'default_install' => $v(11, 120),  // pre-filled on new products
    'extra_pct'      => $v(12, 15),    // same product, each extra unit: labour less by %
    'round_to'       => $v(13, 5),     // ... rounded to the nearest $
    'mix_on'         => strtolower(trim((string) ($set[14][1] ?? 'No'))) === 'yes',   // different products, same visit
    'mix_type'       => trim((string) ($set[15][1] ?? '$')) === '%' ? '%' : '$',
    'mix_amount'     => $v(16, 10),
  ];
  // Promo codes and add-ons (their own tabs; missing tabs simply mean none yet)
  $tab = function (string $range) { try { return bk_api('GET', 'https://sheets.googleapis.com/v4/spreadsheets/' . SHOP_SHEET_ID . '/values/' . rawurlencode($range) . '?valueRenderOption=UNFORMATTED_VALUE')['values'] ?? []; } catch (Throwable $e) { return []; } };
  $promos = [];
  foreach ($tab('Promotions!A2:I300') as $i => $r) {
    $code = strtoupper(trim((string) ($r[0] ?? ''))); if ($code === '') continue;
    $promos[$code] = ['row' => $i + 2, 'pct' => (float) (shop_num($r[1] ?? null) ?? 0), 'starts' => shop_date($r[2] ?? ''), 'expires' => shop_date($r[3] ?? ''),
      'active' => strtolower(trim((string) ($r[4] ?? 'yes'))) !== 'no', 'max' => shop_num($r[5] ?? null), 'used' => (int) (shop_num($r[6] ?? null) ?? 0),
      'exclude' => array_values(array_filter(array_map('trim', explode(',', strtolower((string) ($r[7] ?? ''))))))];
  }
  $addons = [];
  foreach ($tab('Add-ons!A2:G300') as $r) {
    $id = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($r[0] ?? ''))); $price = shop_num($r[3] ?? null);
    if ($id === '' || $price === null || strtolower(trim((string) ($r[5] ?? 'yes'))) === 'no') continue;
    $addons[$id] = ['name' => (string) ($r[1] ?? $id), 'price' => $price, 'on' => array_values(array_filter(array_map('trim', explode(',', strtolower((string) ($r[4] ?? ''))))))];
  }
  $cats = [];   // category slug => shown (Off in the panel hides its products at once)
  foreach ($tab('Categories!A2:C100') as $r) if (trim((string) ($r[0] ?? '')) !== '')
    $cats[trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(str_replace('&', ' ', (string) $r[0]))), '-')] = strtolower(trim((string) ($r[2] ?? 'yes'))) !== 'no';
  $out = ['products' => $products, 'settings' => $settings, 'promos' => $promos, 'addons' => $addons, 'categories' => $cats, 'at' => time()];
  @file_put_contents($cache, json_encode($out));
  return $out;
}

/** Date from the sheet (a real date cell or text) as Y-m-d, or ''. */
function shop_date($v): string {
  if ($v === '' || $v === null) return '';
  if (is_numeric($v)) return gmdate('Y-m-d', (int) round(((float) $v - 25569) * 86400));   // sheet serial date
  $t = strtotime((string) $v);
  return $t ? date('Y-m-d', $t) : '';
}
function shop_today(): string { return (new DateTimeImmutable('now', new DateTimeZone('America/Toronto')))->format('Y-m-d'); }
/** "Yes" and, if a go-live date is set, that day has come. */
function shop_is_live(string $show, $golive): bool {
  if (!in_array(strtolower(trim($show)), ['yes', 'out of stock'], true)) return false;   // "Out of stock" = shown, can't be bought
  $d = shop_date($golive);
  return $d === '' || $d <= shop_today();
}
/** Colours / variants saved by the admin panel as JSON: [{code, colour, model, cost, price, sku, swatch, photo, show}]. */
function shop_variants(string $json): array {
  $v = json_decode($json, true);
  if (!is_array($v)) return [];
  return array_values(array_filter($v, fn($x) => is_array($x) && !empty($x['code']) && isset($x['price']) && ($x['show'] ?? true)));
}
/** Price the customer pays for the product right now (sale price until its end date, or the colour's price). */
function shop_price_now(array $p, string $variant = ''): ?array {
  if ($p['variants']) {
    foreach ($p['variants'] as $v) if ($v['code'] === $variant) return ['price' => (float) $v['price'], 'label' => $v['colour'], 'sku' => $v['sku'] ?? ''];
    return null;   // a colour must be chosen
  }
  $sale = $p['sale'] !== null && $p['sale'] > 0 && $p['sale_ends'] !== '' && $p['sale_ends'] >= shop_today();
  return ['price' => $sale ? $p['sale'] : $p['price'], 'label' => '', 'sku' => ''];
}

/** Normal (no-traffic) drive time from the base, in minutes. */
function shop_drive_minutes(string $address, ?float $lat = null, ?float $lng = null): ?array {
  $to = ($lat && $lng && $lat > 41 && $lat < 47 && $lng < -74 && $lng > -84) ? [$lat, $lng] : bk_geocode($address);
  $from = bk_geocode(BK_HOME_ADDRESS);
  if (!$to || !$from) return null;
  $r = bk_cached_get(sprintf('https://router.project-osrm.org/route/v1/driving/%F,%F;%F,%F?overview=false', $from[1], $from[0], $to[1], $to[0]));
  if (empty($r['routes'][0])) return null;
  return ['min' => (int) round($r['routes'][0]['duration'] / 60), 'km' => round($r['routes'][0]['distance'] / 1000, 1), 'lat' => $to[0], 'lng' => $to[1]];
}

/** The travel fee follows the map point picked in the browser. Is that point far from the typed address? A line for the owner's email, or ''. */
function shop_address_doubt(string $address, ?float $lat, ?float $lng): string {
  if (!$lat || !$lng) return '';   // no point came along: the server looked the address up itself
  try { $p = bk_geocode($address); } catch (Throwable $e) { return ''; }
  if (!$p) return '';
  $km = 111 * sqrt(($p[0] - $lat) ** 2 + (($p[1] - $lng) * cos(deg2rad($lat))) ** 2);
  return $km > 5 ? 'CHECK THE ADDRESS: the map point used for the travel fee is about ' . round($km) . ' km away from the typed address. Look at it before you confirm.' : '';
}

/** Price breakdown for one product at one address. All amounts in cents. */
function shop_quote(string $slug, string $address, ?float $lat = null, ?float $lng = null, string $variant = ''): array {
  $cat = shop_catalog();
  $p = $cat['products'][$slug] ?? null;
  if (!$p || !$p['show'] || $p['price'] === null || $p['install'] === null) return ['ok' => false, 'error' => 'This product is not available right now.'];
  if (!empty($p['oos'])) return ['ok' => false, 'error' => 'This product is out of stock right now.'];
  $now = shop_price_now($p, $variant);
  if (!$now) return ['ok' => false, 'error' => 'Please choose a colour first.'];
  $s = $cat['settings'];
  $drive = shop_drive_minutes($address, $lat, $lng);
  if (!$drive) return ['ok' => false, 'error' => "We couldn't find that address. Please check it and include the city."];
  $min = (int) ceil($drive['min'] * max(1, $s['time_factor']));
  if ($min > $s['max_minutes'] || $drive['km'] > $s['max_km']) {
    return ['ok' => false, 'far' => true, 'error' => "This address is outside our online-order area. Call us at " . BK_PHONE . " for a quote."];
  }
  $extra = max(0, $min - $s['free_minutes']);
  $travel = (int) round(ceil($extra / 15) * $s['fee_per_15'] * 100);
  $product = (int) round($now['price'] * 100);
  $install = (int) round($p['install'] * 100);
  $sub = $product + $install + $travel;
  $hst = (int) round($sub * $s['hst']);
  return ['ok' => true, 'name' => $p['name'] . ($now['label'] ? ' – ' . $now['label'] : ''), 'sku' => $now['sku'], 'product' => $product, 'install' => $install, 'travel' => $travel,
          'hst' => $hst, 'total' => $sub + $hst, 'hst_rate' => $s['hst'], 'free_minutes' => $s['free_minutes']];
}

// ---------------- Square ----------------
/** Path of booking-private/square.json (or null). */
function shop_square_file(): ?string {
  $doc = rtrim($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__), '/');
  $paths = [dirname($doc) . '/booking-private/square.json', dirname($doc, 2) . '/booking-private/square.json', dirname($doc, 3) . '/booking-private/square.json'];
  if (getenv('HOME')) $paths[] = rtrim(getenv('HOME'), '/') . '/booking-private/square.json';
  foreach (array_unique($paths) as $f) if (@is_readable($f)) return $f;
  return null;
}
function shop_square_config(): ?array {
  $doc = rtrim($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__), '/');
  $paths = [dirname($doc) . '/booking-private/square.json', dirname($doc, 2) . '/booking-private/square.json',
            dirname($doc, 3) . '/booking-private/square.json'];
  if (getenv('HOME')) $paths[] = rtrim(getenv('HOME'), '/') . '/booking-private/square.json';
  foreach (array_unique($paths) as $f) {
    if (@is_readable($f)) {
      $c = json_decode((string) file_get_contents($f), true);
      if (!is_array($c)) continue;
      $env = ($c['env'] ?? 'sandbox') === 'production' ? 'production' : 'sandbox';
      $token = $env === 'production' ? ($c['production_token'] ?? '') : ($c['sandbox_token'] ?? '');
      // location_id in square.json is the real (production) shop location. The sandbox test
      // account has its own location, found automatically unless sandbox_location_id is given.
      $loc = $env === 'production' ? ($c['production_location_id'] ?? $c['location_id'] ?? '') : ($c['sandbox_location_id'] ?? '');
      $base = $env === 'production' ? 'https://connect.squareup.com' : 'https://connect.squareupsandbox.com';
      if ($token && $loc === '' && $env === 'sandbox') $loc = shop_sandbox_location($base, $token);
      if ($token && $loc) return ['env' => $env, 'token' => $token, 'location_id' => $loc, 'base' => $base];
    }
  }
  return null;
}

function shop_sandbox_location(string $base, string $token): string {
  $cache = sys_get_temp_dir() . '/shop_sbx_loc_' . md5($token) . '.txt';
  if (@is_readable($cache)) return trim((string) file_get_contents($cache));
  $ch = curl_init($base . '/v2/locations');
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Square-Version: 2024-10-17']]);
  $d = json_decode((string) curl_exec($ch), true);
  curl_close($ch);
  $id = (string) ($d['locations'][0]['id'] ?? '');
  if ($id) @file_put_contents($cache, $id);
  return $id;
}

function shop_square(string $method, string $path, ?array $body = null): array {
  $c = shop_square_config();
  if (!$c) throw new RuntimeException('Square is not set up');
  $ch = curl_init($c['base'] . $path);
  curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $c['token'], 'Content-Type: application/json', 'Square-Version: 2024-10-17']]);
  if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
  $raw = curl_exec($ch);
  $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  if ($raw === false) throw new RuntimeException('Network error');
  $data = json_decode((string) $raw, true) ?? [];
  if ($code >= 400) {
    $e = $data['errors'][0] ?? [];
    throw new RuntimeException('HTTP ' . $code . ' ' . ($e['code'] ?? '') . ': ' . ($e['detail'] ?? ''));
  }
  return $data;
}

// ---------------- Google Drive (photos), read-only ----------------
const SHOP_PHOTOS_FOLDER = '1lXoh_3rvRe3noielobC6NRWgpbkSaQ0i'; // "Fateh Shop Photos"

function shop_drive_token(): string {
  static $token = null;
  if ($token) return $token;
  $cache = sys_get_temp_dir() . '/shop_drive_tok_' . md5(__DIR__) . '.json';
  if (@is_readable($cache)) {
    $c = json_decode((string) file_get_contents($cache), true);
    if (!empty($c['token']) && ($c['exp'] ?? 0) > time() + 120) return $token = $c['token'];
  }
  $k = bk_load_key();
  if (!$k) throw new RuntimeException('Service account key file not found');
  $now = time();
  $aud = $k['token_uri'] ?? 'https://oauth2.googleapis.com/token';
  $jwt = bk_b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . bk_b64url(json_encode([
    'iss' => $k['client_email'], 'scope' => 'https://www.googleapis.com/auth/drive.readonly https://www.googleapis.com/auth/spreadsheets.readonly',
    'aud' => $aud, 'iat' => $now, 'exp' => $now + 3600,
  ]));
  if (!openssl_sign($jwt, $sig, $k['private_key'], 'sha256WithRSAEncryption')) throw new RuntimeException('Could not sign token');
  $jwt .= '.' . bk_b64url($sig);
  $r = bk_http('POST', $aud, http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt]),
               ['Content-Type: application/x-www-form-urlencoded']);
  if (empty($r['access_token'])) throw new RuntimeException('Google did not return a token');
  @file_put_contents($cache, json_encode(['token' => $r['access_token'], 'exp' => $now + (int) ($r['expires_in'] ?? 3600)]));
  @chmod($cache, 0600);
  return $token = $r['access_token'];
}

function shop_drive(string $path, array $q = []): array {
  $url = 'https://www.googleapis.com/drive/v3/' . $path . ($q ? '?' . http_build_query($q) : '');
  return bk_http('GET', $url, null, ['Authorization: Bearer ' . shop_drive_token()]);
}

/** Product photo folders: folder name (= Product ID) => [files sorted by name]. */
function shop_photo_folders(): array {
  $folders = [];
  $token = null;
  do {
    $r = shop_drive('files', ['q' => "'" . SHOP_PHOTOS_FOLDER . "' in parents and mimeType = 'application/vnd.google-apps.folder' and trashed = false",
      'fields' => 'nextPageToken, files(id,name)', 'pageSize' => 200, 'pageToken' => $token]);
    foreach ($r['files'] ?? [] as $f) $folders[$f['name']] = ['id' => $f['id'], 'files' => []];
    $token = $r['nextPageToken'] ?? null;
  } while ($token);
  foreach ($folders as $name => &$f) {
    $r = shop_drive('files', ['q' => "'" . $f['id'] . "' in parents and mimeType contains 'image/' and trashed = false",
      'fields' => 'files(id,name,mimeType,modifiedTime,createdTime,md5Checksum)', 'orderBy' => 'createdTime,name', 'pageSize' => 50]);
    $f['files'] = $r['files'] ?? [];
  }
  return $folders;
}

// ---------------- Photos uploaded in the shop admin panel ----------------
// Kept in booking-private/shop-photos/<product-id>/ (outside the website folders). order.json = their order (first = main photo).
// The "Sync shop" job picks them up through export.php / photo.php and turns them into WebP on the site.
function shop_upload_dir(?string $slug = null): ?string {
  foreach (bk_key_paths() as $p) if (@is_readable($p)) {
    $d = dirname($p) . '/shop-photos' . ($slug !== null ? '/' . preg_replace('/[^a-z0-9-]/', '', $slug) : '');
    return $d;
  }
  return null;
}
/** Uploaded photos of one product, in order: [['id','name','md5','file']]. */
function shop_server_photos(string $slug): array {
  $d = shop_upload_dir($slug);
  if (!$d || !is_dir($d)) return [];
  $order = (array) json_decode((string) @file_get_contents("$d/order.json"), true);
  $files = array_values(array_filter(scandir($d) ?: [], fn($f) => preg_match('/^s[0-9a-f]{10}\.(jpe?g|png|webp)$/', $f)));
  usort($files, function ($a, $b) use ($order) {
    $ia = array_search($a, $order, true); $ib = array_search($b, $order, true);
    return ($ia === false ? 999 : $ia) <=> ($ib === false ? 999 : $ib) ?: strcmp($a, $b);
  });
  return array_map(fn($f) => ['id' => pathinfo($f, PATHINFO_FILENAME), 'name' => $f, 'md5' => md5_file("$d/$f"), 'file' => "$d/$f"], $files);
}


// ---------------- Cart: several products, one visit ----------------
/** Labour for one extra unit of the same product (e.g. $120 → $100 with 15% off, rounded to $5). */
function shop_extra_labour(float $install, array $s): float {
  $r = max(1, (float) $s['round_to']);
  return max(0, round($install * (1 - $s['extra_pct'] / 100) / $r) * $r);
}
// Products with their own labour steps (Fateh, Dec 28 2026): price of the 1st, 2nd, 3rd ... piece in one order; the last
// number goes on for every further piece. Used only while the product's installation price is exactly the first number.
// Each kind is counted on its own; different models of one kind count together. Everything else keeps the general rule above.
const SHOP_LABOUR_STEPS = ['two' => [119, 119, 100], 'one' => [149, 149, 129], 'bidet' => [99, 85, 60]];
/** 'two' / 'one' (two-piece, one-piece toilet), 'bidet', or '' for the general rule.
 *  Toilet kind = what the name says, then the description, then the price. */
function shop_labour_kind(string $category, string $name, string $text, ?float $install): string {
  $fits = fn($k) => $install !== null && abs($install - SHOP_LABOUR_STEPS[$k][0]) < 0.005;
  if (stripos($category, 'bidet') !== false || stripos($name, 'bidet') !== false) return $fits('bidet') ? 'bidet' : '';
  if (stripos($category, 'toilet') === false || stripos($name, 'toilet') === false || preg_match('/\btoilet seat\b/i', $name)) return '';
  $kind = '';
  foreach ([$name, $text] as $t) if (preg_match('/\b(one|two|1|2)[\s‑–-]*(?:piece|pc)\b/iu', $t, $m)) { $kind = in_array(strtolower($m[1]), ['two', '2'], true) ? 'two' : 'one'; break; }
  foreach (['two', 'one'] as $k) if ($fits($k) && ($kind === '' || $kind === $k)) return $k;
  return '';
}
/** Labour of one product, in dollars: price of the 1st, 2nd ... piece (the last one repeats). */
function shop_labour_steps(array $p, array $s): array {
  return ($p['kind'] ?? '') !== '' ? SHOP_LABOUR_STEPS[$p['kind']] : [(float) $p['install'], shop_extra_labour((float) $p['install'], $s)];
}
/** The next $units pieces when $before of the same kind are already counted, same prices together: [['price' => cents, 'qty' => n]]. */
function shop_labour_split(array $steps, int $units, int $before = 0): array {
  $out = [];
  for ($i = $before; $i < $before + $units; $i++) {
    $c = (int) round($steps[min($i, count($steps) - 1)] * 100); $n = count($out) - 1;
    if ($n >= 0 && $out[$n]['price'] === $c) $out[$n]['qty']++; else $out[] = ['price' => $c, 'qty' => 1];
  }
  return $out;
}
/** Price breakdown for a cart at one address. $items = [['product','variant','qty']]. Amounts in cents.
 *  Same product: first unit full labour, each extra unit less (Settings). Toilets and bidets: SHOP_LABOUR_STEPS. Different products: optional discount on
 *  the 2nd and 3rd product's labour (never the most expensive one). Travel once per order. */
function shop_cart_quote(array $items, string $address, ?float $lat = null, ?float $lng = null, string $promoCode = ''): array {
  $cat = shop_catalog(); $s = $cat['settings'];
  $lines = []; $seen = [];
  foreach (array_slice($items, 0, 12) as $it) {
    $slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($it['product'] ?? '')));
    $variant = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) ($it['variant'] ?? '')));
    $qty = max(1, min(5, (int) ($it['qty'] ?? 1)));
    $p = $cat['products'][$slug] ?? null;
    if (!$p || !$p['show'] || !empty($p['oos']) || $p['price'] === null || $p['install'] === null) return ['ok' => false, 'error' => 'One item in your cart is not available right now. Please remove it.', 'gone' => $slug];
    $now = shop_price_now($p, $variant);
    if (!$now) return ['ok' => false, 'error' => 'Please choose a colour for ' . $p['name'] . '.'];
    $adds = [];
    foreach (array_unique(array_map(fn($a) => preg_replace('/[^a-z0-9-]/', '', strtolower((string) $a)), (array) ($it['addons'] ?? []))) as $aid) {
      $a = $cat['addons'][$aid] ?? null;
      if ($a && in_array($slug, $a['on'], true)) $adds[] = ['id' => $aid, 'name' => $a['name'], 'unit' => (int) round($a['price'] * 100)];
    }
    $key = "$slug|$variant|" . implode(',', array_column($adds, 'id'));   // same product with other add-ons stays its own line
    if (isset($seen[$key])) { $lines[$seen[$key]]['qty'] = min(5, $lines[$seen[$key]]['qty'] + $qty); continue; }
    $seen[$key] = count($lines);
    $vcost = $p['cost']; foreach ($p['variants'] as $vv) if ($vv['code'] === $variant && isset($vv['cost'])) $vcost = shop_num($vv['cost']);
    $onSale = !$p['variants'] && $now['price'] < $p['price'];
    $lines[] = ['product' => $slug, 'variant' => $variant, 'qty' => $qty, 'name' => $p['name'] . ($now['label'] ? ' – ' . $now['label'] : ''),
                'sku' => $now['sku'], 'unit' => (int) round($now['price'] * 100), 'install' => (float) $p['install'], 'addons' => $adds,
                'cost' => $vcost, 'on_sale' => $onSale];
  }
  if (!$lines) return ['ok' => false, 'error' => 'Your cart is empty.'];
  // Labour per product (colours of one product count as the same product)
  $bySlug = [];
  foreach ($lines as $i => $l) $bySlug[$l['product']][] = $i;
  $labour = []; $mix = []; $counted = [];   // $counted: pieces so far, per kind
  foreach ($bySlug as $slug => $idx) {
    $units = array_sum(array_map(fn($i) => $lines[$i]['qty'], $idx));
    $first = $lines[$idx[0]]['install'];
    $kind = $cat['products'][$slug]['kind'] ?? '';
    $before = $kind !== '' ? $counted[$kind] ?? 0 : 0;
    if ($kind !== '') $counted[$kind] = $before + $units;
    $steps = shop_labour_split(shop_labour_steps($cat['products'][$slug], $s), $units, $before);
    $labour[$slug] = ['full' => (int) round($first * 100), 'steps' => $steps, 'later' => $steps[0]['price'] < (int) round($first * 100),
                      'name' => preg_replace('/ – [^–]+$/', '', $lines[$idx[0]]['name'])];
    $mix[$kind !== '' ? "kind:$kind" : $slug] = $first;   // all models of one kind are one product here
  }
  $discount = 0; $discountNote = '';
  if ($s['mix_on'] && count($mix) > 1) {
    arsort($mix);
    foreach (array_slice($mix, 1, 2) as $f) {
      $off = $s['mix_type'] === '%' ? $f - round($f * (1 - $s['mix_amount'] / 100) / max(1, $s['round_to'])) * max(1, $s['round_to']) : min($f, $s['mix_amount']);
      $discount += (int) round($off * 100);
    }
    if ($discount) $discountNote = 'Same-visit installation discount';
  }
  $drive = shop_drive_minutes($address, $lat, $lng);
  if (!$drive) return ['ok' => false, 'error' => "We couldn't find that address. Please check it and include the city."];
  $min = (int) ceil($drive['min'] * max(1, $s['time_factor']));
  if ($min > $s['max_minutes'] || $drive['km'] > $s['max_km']) return ['ok' => false, 'far' => true, 'error' => "This address is outside our online-order area. Call us at " . BK_PHONE . " for a quote."];
  $travel = (int) round(ceil(max(0, $min - $s['free_minutes']) / 15) * $s['fee_per_15'] * 100);
  $products = array_sum(array_map(fn($l) => $l['unit'] * $l['qty'], $lines));
  $addons = array_sum(array_map(fn($l) => array_sum(array_column($l['addons'], 'unit')) * $l['qty'], $lines));
  $install = array_sum(array_map(fn($x) => array_sum(array_map(fn($t) => $t['price'] * $t['qty'], $x['steps'])), $labour));
  $promo = ['amount' => 0, 'code' => '', 'pct' => 0, 'excluded' => [], 'error' => ''];
  if (trim($promoCode) !== '') $promo = shop_promo_apply($lines, $promoCode, $cat['promos'] ?? []);
  $sub = $products + $addons + $install - $discount - $promo['amount'] + $travel;
  $hst = (int) round($sub * $s['hst']);
  return ['ok' => true, 'lines' => $lines, 'labour' => $labour, 'product' => $products, 'addons' => $addons, 'install' => $install, 'discount' => $discount,
          'discount_note' => $discountNote, 'promo' => $promo, 'travel' => $travel, 'hst' => $hst, 'total' => $sub + $hst, 'hst_rate' => $s['hst']];
}

// ---------------- Orders (tab "Orders" in the product sheet) ----------------
const SHOP_ORDER_HEAD = ['Order #', 'Created', 'Status', 'Paid at', 'Customer', 'Phone', 'Email', 'Address', 'Install time', 'Items',
  'Products $', 'Installation $', 'Travel $', 'Discount $', 'HST $', 'Total paid $', 'Square fee $ (2.8% + 30¢)', 'In your pocket $ (after fee & HST)',
  'Square order ID', 'Stock updated', 'Items data (do not edit)', 'Notes', 'Zoho invoice'];
const SHOP_SQ_PCT = 0.028; const SHOP_SQ_FIXED = 30;   // cents

function shop_sheet(string $method, string $path, ?array $body = null): array {
  return bk_api($method, 'https://sheets.googleapis.com/v4/spreadsheets/' . SHOP_SHEET_ID . $path, $body);
}
function shop_orders_tab(): void {
  static $ok = false; if ($ok) return;
  $meta = shop_sheet('GET', '?fields=sheets.properties.title');
  foreach ($meta['sheets'] ?? [] as $sh) if (($sh['properties']['title'] ?? '') === 'Orders') { $ok = true; return; }
  shop_sheet('POST', ':batchUpdate', ['requests' => [['addSheet' => ['properties' => ['title' => 'Orders', 'gridProperties' => ['frozenRowCount' => 1]]]]]]);
  shop_sheet('PUT', '/values/' . rawurlencode('Orders!A1') . '?valueInputOption=RAW', ['values' => [SHOP_ORDER_HEAD]]);
  $ok = true;
}
/** Starts a Square payment page for a cart and records the order as "Waiting for payment". */
function shop_start_order(array $q, array $c): array {
  $sq = shop_square_config();
  if (!$sq) return ['ok' => false, 'error' => 'Online payment is not set up yet. Please call ' . BK_PHONE . '.'];
  $orderId = 'FS-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
  $money = fn($v) => ['amount' => $v, 'currency' => 'CAD'];
  $items = [];
  foreach ($q['lines'] as $l) {
    $items[] = ['name' => mb_substr($l['name'], 0, 500), 'quantity' => (string) $l['qty'], 'base_price_money' => $money($l['unit']),
      'note' => $l['product'] . ($l['sku'] ? ' · ' . $l['sku'] : '')];
    foreach ($l['addons'] ?? [] as $a) $items[] = ['name' => 'Add-on: ' . mb_substr($a['name'], 0, 200), 'quantity' => (string) $l['qty'], 'base_price_money' => $money($a['unit'])];
  }
  foreach ($q['labour'] as $x) {
    foreach ($x['steps'] as $t) $items[] = ['name' => 'Installation – ' . ($t['price'] < $x['full'] ? 'extra unit, same visit – ' : '') . mb_substr($x['name'], 0, 200),
      'quantity' => (string) $t['qty'], 'base_price_money' => $money($t['price'])];
  }
  if ($q['travel'] > 0) $items[] = ['name' => 'Travel fee', 'quantity' => '1', 'base_price_money' => $money($q['travel'])];
  $order = ['location_id' => $sq['location_id'], 'reference_id' => $orderId, 'line_items' => $items,
    'taxes' => [['uid' => 'hst', 'name' => 'HST', 'percentage' => rtrim(rtrim(number_format($q['hst_rate'] * 100, 3, '.', ''), '0'), '.'), 'scope' => 'ORDER']]];
  $disc = [];
  if ($q['discount'] > 0) $disc[] = ['uid' => 'visit', 'name' => $q['discount_note'], 'amount_money' => $money($q['discount']), 'scope' => 'ORDER'];
  if (($q['promo']['amount'] ?? 0) > 0) $disc[] = ['uid' => 'promo', 'name' => 'Promo ' . $q['promo']['code'] . ' (' . rtrim(rtrim(number_format($q['promo']['pct'], 2), '0'), '.') . '% off products)', 'amount_money' => $money($q['promo']['amount']), 'scope' => 'ORDER'];
  if ($disc) $order['discounts'] = $disc;
  $r = shop_square('POST', '/v2/online-checkout/payment-links', [
    'idempotency_key' => $orderId, 'order' => $order,
    'checkout_options' => ['redirect_url' => SHOP_ORIGIN . '/thank-you.html?order=' . $orderId, 'merchant_support_email' => BK_NOTIFY_TO, 'ask_for_shipping_address' => false],
    'pre_populated_data' => ['buyer_email' => $c['email'], 'buyer_phone_number' => '+1' . $c['phone']],
    'payment_note' => mb_substr("$orderId · Install {$c['when']} · {$c['address']}" . ($c['unit'] ? " ({$c['unit']})" : ''), 0, 500),
  ]);
  $url = $r['payment_link']['url'] ?? '';
  if (!$url) return ['ok' => false, 'error' => "We couldn't open the payment page. Please call " . BK_PHONE . '.'];
  $d = fn($cents) => round($cents / 100, 2);
  $fee = (int) round($q['total'] * SHOP_SQ_PCT) + SHOP_SQ_FIXED;
  $itemsText = implode("\n", array_map(fn($l) => $l['qty'] . ' × ' . $l['name'] . ($l['sku'] ? " ({$l['sku']})" : '')
    . implode('', array_map(fn($a) => "\n   + add-on: {$a['name']}", $l['addons'] ?? [])), $q['lines']))
    . (($q['promo']['amount'] ?? 0) ? "\nPromo {$q['promo']['code']}: −$" . number_format($q['promo']['amount'] / 100, 2) : '');
  $promoNote = ($q['promo']['amount'] ?? 0) ? 'Promo: ' . $q['promo']['code'] . ($c['notes'] ? ' | ' : '') : '';
  try {
    shop_orders_tab();
    shop_sheet('POST', '/values/' . rawurlencode('Orders!A1') . ':append?valueInputOption=RAW&insertDataOption=INSERT_ROWS', ['values' => [[
      $orderId, date('Y-m-d H:i'), 'Waiting for payment', '', $c['name'], $c['phone'], $c['email'], $c['address'] . ($c['unit'] ? ", {$c['unit']}" : ''),
      $c['when'], $itemsText, $d($q['product'] + ($q['addons'] ?? 0)), $d($q['install']), $d($q['travel']), $d($q['discount'] + ($q['promo']['amount'] ?? 0)), $d($q['hst']), $d($q['total']),
      $d($fee), $d($q['total'] - $q['hst'] - $fee), $r['payment_link']['order_id'] ?? '', '',
      json_encode(array_map(fn($l) => ['p' => $l['product'], 'v' => $l['variant'], 'q' => $l['qty'], 'n' => $l['name'], 's' => $l['sku'], 'u' => $l['unit'], 'a' => array_map(fn($a) => ['n' => $a['name'], 'u' => $a['unit']], $l['addons'] ?? [])], $q['lines'])), $promoNote . $c['notes']]]]);
  } catch (Throwable $e) { error_log('[shop] order row: ' . $e->getMessage()); }
  $test = $sq['env'] === 'sandbox' ? '[TEST] ' : '';
  $m = fn($v) => '$' . number_format($v / 100, 2);
  bk_mail(BK_NOTIFY_TO, "{$test}Shop order started – {$c['name']}", implode("\n", array_filter([
    'A customer opened the payment page. You get another email when the payment is confirmed.', '',
    "Order: $orderId" . ($test ? ' (Square sandbox test, no real money)' : ''), "Items:\n$itemsText", "Install time requested: {$c['when']}",
    "Customer: {$c['name']}, {$c['phone']}, {$c['email']}", "Address: {$c['address']}" . ($c['unit'] ? ", {$c['unit']}" : ''), $c['notes'] ? "Notes: {$c['notes']}" : '', ($c['check'] ?? '') !== '' ? $c['check'] : null, '',
    'Products ' . $m($q['product'] + ($q['addons'] ?? 0)) . ' + Installation ' . $m($q['install']) . ($q['discount'] ? ' − Discount ' . $m($q['discount']) : '')
      . (($q['promo']['amount'] ?? 0) ? ' − Promo ' . $m($q['promo']['amount']) : '')
      . ($q['travel'] ? ' + Travel ' . $m($q['travel']) : '') . ' + HST ' . $m($q['hst']) . ' = ' . $m($q['total']),
  ], fn($x) => $x !== null)), [], $c['email']);
  return ['ok' => true, 'url' => $url, 'order' => $orderId];
}
/** Checks Square for one order; when paid: marks it Paid, takes the pieces off stock, emails you. Returns the status. */
function shop_confirm_order(string $orderId): string {
  shop_orders_tab();
  $rows = shop_sheet('GET', '/values/' . rawurlencode('Orders!A1:V3000'))['values'] ?? [];
  $row = null;
  foreach ($rows as $i => $r) if ($i > 0 && ($r[0] ?? '') === $orderId) { $row = $i + 1; $data = $r; break; }
  if (!$row) return 'unknown';
  if (($data[2] ?? '') === 'Paid') return 'paid';
  // One check at a time per order, so the invoice and thank-you email are never made twice
  $lk = @fopen(sys_get_temp_dir() . '/shop_paid_' . md5($orderId) . '.lock', 'c');
  if ($lk && !flock($lk, LOCK_EX | LOCK_NB)) return 'waiting';
  $sqId = $data[18] ?? '';
  if ($sqId === '') return 'waiting';
  $o = shop_square('GET', '/v2/orders/' . rawurlencode($sqId))['order'] ?? [];
  $due = (int) ($o['net_amount_due_money']['amount'] ?? 1);
  if (empty($o['tenders']) || $due > 0) return 'waiting';
  $paidTotal = (int) ($o['total_money']['amount'] ?? 0);
  $fee = (int) round($paidTotal * SHOP_SQ_PCT) + SHOP_SQ_FIXED; $hst = (int) ($o['total_tax_money']['amount'] ?? 0);
  bk_api('POST', 'https://sheets.googleapis.com/v4/spreadsheets/' . SHOP_SHEET_ID . '/values:batchUpdate', ['valueInputOption' => 'RAW', 'data' => [
    ['range' => "Orders!C$row:D$row", 'values' => [['Paid', date('Y-m-d H:i')]]],
    ['range' => "Orders!O$row:Q$row", 'values' => [[round($hst / 100, 2), round($paidTotal / 100, 2), round($fee / 100, 2)]]],
    ['range' => "Orders!R$row", 'values' => [[round(($paidTotal - $hst - $fee) / 100, 2)]]],
  ]]);
  $stockNote = shop_take_stock(json_decode((string) ($data[20] ?? ''), true) ?: []);
  if (preg_match('/^Promo: ([A-Z0-9-]+)/', (string) ($data[21] ?? ''), $pm)) {   // count one use of the promo code
    try { $pr = shop_sheet('GET', '/values/' . rawurlencode('Promotions!A1:G300'))['values'] ?? [];
      foreach ($pr as $i => $r) if ($i > 0 && strtoupper(trim((string) ($r[0] ?? ''))) === $pm[1]) {
        shop_sheet('PUT', '/values/' . rawurlencode('Promotions!G' . ($i + 1)) . '?valueInputOption=RAW', ['values' => [[(int) ($r[6] ?? 0) + 1]]]); break; }
    } catch (Throwable $e) { error_log('[shop] promo count: ' . $e->getMessage()); }
  }
  shop_sheet('PUT', '/values/' . rawurlencode("Orders!T$row") . '?valueInputOption=RAW', ['values' => [[$stockNote ?: 'No stock items']]]);
  @unlink(sys_get_temp_dir() . '/shop_catalog8_' . md5(SHOP_SHEET_ID) . '.json');
  $inv = shop_after_paid($orderId, $data, $paidTotal, $row);
  bk_mail(BK_NOTIFY_TO, "Shop order PAID – $orderId – " . ($data[4] ?? '') . ($inv ? " – Invoice $inv" : ''), "Payment confirmed by Square.\n\nOrder: $orderId\nItems:\n" . ($data[9] ?? '')
    . "\nInstall time requested: " . ($data[8] ?? '') . "\nCustomer: " . ($data[4] ?? '') . ', ' . ($data[5] ?? '') . "\nAddress: " . ($data[7] ?? '')
    . "\n\nTotal paid: $" . number_format($paidTotal / 100, 2) . ($stockNote ? "\nStock: $stockNote" : '') . "\n\nConfirm the product with the supplier and the time with the customer.");
  return 'paid';
}
/** Takes sold pieces off "Stock on hand". 1 left → email; 0 → blank (back to "pick up from supplier"). */
function shop_take_stock(array $items): string {
  if (!$items) return '';
  $sheet = shop_sheet('GET', '/values/' . rawurlencode('Products!A1:AH600'));
  $rows = $sheet['values'] ?? []; $head = array_map(fn($h) => strtolower(trim((string) $h)), $rows[0] ?? []);
  $sc = null; $ic = null; $nc = null;
  foreach ($head as $i => $h) { if ($sc === null && str_starts_with($h, 'stock')) $sc = $i; if ($ic === null && str_starts_with($h, 'product id')) $ic = $i; if ($nc === null && str_starts_with($h, 'product name')) $nc = $i; }
  if ($sc === null || $ic === null) return '';
  $col = ''; for ($n = $sc + 1; $n > 0; $n = intdiv($n - 1, 26)) $col = chr(65 + ($n - 1) % 26) . $col;
  $notes = []; $data = [];
  $sold = []; foreach ($items as $it) $sold[$it['p'] ?? ''] = ($sold[$it['p'] ?? ''] ?? 0) + (int) ($it['q'] ?? 1);
  foreach ($rows as $i => $r) {
    $slug = $r[$ic] ?? ''; if ($i === 0 || !isset($sold[$slug])) continue;
    $have = shop_num($r[$sc] ?? null); if ($have === null) continue;
    $left = max(0, (int) $have - $sold[$slug]);
    $data[] = ['range' => 'Products!' . $col . ($i + 1), 'values' => [[$left === 0 ? '' : $left]]];
    $name = $r[$nc] ?? $slug;
    $notes[] = "$name: $have → " . ($left === 0 ? '0 (now from supplier)' : $left);
    if ($left === 1) bk_mail(BK_NOTIFY_TO, "Shop stock: only 1 left – $name", "Only 1 piece of \"$name\" is left after an online order.");
    if ($left === 0) bk_mail(BK_NOTIFY_TO, "Shop stock: $name now from supplier", "The last piece of \"$name\" was sold online. The shop now sells it as \"pick up from supplier\".");
  }
  if ($data) bk_api('POST', 'https://sheets.googleapis.com/v4/spreadsheets/' . SHOP_SHEET_ID . '/values:batchUpdate', ['valueInputOption' => 'RAW', 'data' => $data]);
  return implode('; ', $notes);
}


// ---------------- Promo codes ----------------
const SHOP_LOW_MARGIN = 0.10;   // margin of 10% of cost or less = "already our lowest price": promo codes never apply

/** Is this product line too low in margin (or already on sale) for a promo code? */
function shop_promo_blocked(array $l): string {
  if (!empty($l['on_sale'])) return 'already on sale';
  if ($l['cost'] !== null && ($l['unit'] / 100 - $l['cost']) <= $l['cost'] * SHOP_LOW_MARGIN) return 'already our lowest price';
  return '';
}
/** Promo code discount on product prices only (never installation, add-ons, travel). Amount in cents. */
function shop_promo_apply(array $lines, string $code, array $promos): array {
  $code = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $code));
  $none = ['amount' => 0, 'code' => '', 'pct' => 0, 'excluded' => []];
  $p = $promos[$code] ?? null; $today = shop_today();
  if (!$p || !$p['active'] || $p['pct'] <= 0) return $none + ['error' => 'That promo code is not valid.'];
  if ($p['starts'] !== '' && $p['starts'] > $today) return $none + ['error' => 'That promo code has not started yet.'];
  if ($p['expires'] !== '' && $p['expires'] < $today) return $none + ['error' => 'That promo code has expired.'];
  if ($p['max'] !== null && $p['max'] > 0 && $p['used'] >= $p['max']) return $none + ['error' => 'That promo code has been fully used.'];
  $base = 0; $excluded = [];
  foreach ($lines as $l) {
    $why = in_array($l['product'], $p['exclude'], true) ? 'not part of this offer' : shop_promo_blocked($l);
    // Discount would be bigger than our product margin (price - cost): leave it out automatically
    if (!$why && $l['cost'] !== null && ($l['unit'] / 100) * min(100, $p['pct']) / 100 > ($l['unit'] / 100 - $l['cost'])) $why = 'already our lowest price';
    if ($why) { $excluded[] = $l['name'] . " ($why)"; continue; }
    $base += $l['unit'] * $l['qty'];
  }
  $amount = (int) round($base * min(100, $p['pct']) / 100);
  return ['amount' => $amount, 'code' => $code, 'pct' => $p['pct'], 'excluded' => $excluded,
          'error' => $amount ? '' : 'This code does not apply to the items in your cart.'];
}

// ---------------- "Email me when it's back" ----------------
function shop_tab_ensure(string $title, array $head): void {
  static $have = null;
  if ($have === null) { $have = []; foreach (shop_sheet('GET', '?fields=sheets.properties.title')['sheets'] ?? [] as $sh) $have[] = $sh['properties']['title'] ?? ''; }
  if (in_array($title, $have, true)) return;
  shop_sheet('POST', ':batchUpdate', ['requests' => [['addSheet' => ['properties' => ['title' => $title, 'gridProperties' => ['frozenRowCount' => 1]]]]]]);
  shop_sheet('PUT', '/values/' . rawurlencode("$title!A1") . '?valueInputOption=RAW', ['values' => [$head]]);
  $have[] = $title;
}
/** Emails everyone waiting for a product that is back, and marks them notified. Returns how many were emailed. */
function shop_notify_waitlist(string $slug, string $name): int {
  try { $rows = shop_sheet('GET', '/values/' . rawurlencode('Waitlist!A1:E3000'))['values'] ?? []; } catch (Throwable $e) { return 0; }
  $n = 0; $data = [];
  foreach ($rows as $i => $r) {
    if ($i === 0 || ($r[0] ?? '') !== $slug || trim((string) ($r[4] ?? '')) !== '' || !filter_var($r[2] ?? '', FILTER_VALIDATE_EMAIL)) continue;
    bk_mail($r[2], "Back in stock: $name", "Good news – \"$name\" is available again at Fateh Plumbing & Electric, with professional installation.\n\n"
      . SHOP_ORIGIN . "/$slug.html\n\nQuestions? Call " . BK_PHONE . ".\n\nYou asked us to tell you when it was back. We won't email you about it again.");
    $data[] = ['range' => 'Waitlist!E' . ($i + 1), 'values' => [[date('Y-m-d H:i')]]];
    $n++;
  }
  if ($data) bk_api('POST', 'https://sheets.googleapis.com/v4/spreadsheets/' . SHOP_SHEET_ID . '/values:batchUpdate', ['valueInputOption' => 'RAW', 'data' => $data]);
  return $n;
}


// ---------------- After payment: Zoho Books invoice (marked paid) + ONE thank-you email from us ----------------
function shop_private_file(string $name): ?string { foreach (bk_key_paths() as $p) if (@is_readable($p)) return dirname($p) . '/' . $name; return null; }
function shop_zoho_cfg(): array { $f = shop_private_file('zoho.json'); return $f && @is_readable($f) ? (array) json_decode((string) file_get_contents($f), true) : []; }
function shop_zoho_http(string $method, string $url, $body = null, array $head = [], bool $raw = false) {
  $ch = curl_init($url);
  $opt = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_HTTPHEADER => $head];
  if ($body !== null) $opt[CURLOPT_POSTFIELDS] = $body;
  curl_setopt_array($ch, $opt);
  $out = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  if ($raw) { if ($code !== 200) throw new RuntimeException("Zoho HTTP $code"); return (string) $out; }
  $j = json_decode((string) $out, true) ?: [];
  if ($code >= 300 || (isset($j['code']) && (int) $j['code'] !== 0 && !isset($j['access_token']))) throw new RuntimeException('Zoho: ' . ($j['message'] ?? $j['error'] ?? "HTTP $code"));
  return $j;
}
function shop_zoho_token(array $c): string {
  $j = shop_zoho_http('POST', $c['accounts'] . '/oauth/v2/token', http_build_query(['refresh_token' => $c['refresh_token'], 'client_id' => $c['client_id'],
    'client_secret' => $c['client_secret'], 'grant_type' => 'refresh_token']));
  if (empty($j['access_token'])) throw new RuntimeException('Zoho: could not sign in (' . ($j['error'] ?? '?') . ')');
  return $j['access_token'];
}
function shop_zoho_api(array $c, string $tok, string $method, string $path, ?array $body = null, bool $raw = false) {
  $url = $c['api_domain'] . '/books/v3' . $path . (str_contains($path, '?') ? '&' : '?') . 'organization_id=' . rawurlencode($c['org_id']);
  $head = ['Authorization: Zoho-oauthtoken ' . $tok];
  if ($body !== null) $head[] = 'Content-Type: application/json';
  return shop_zoho_http($method, $url, $body !== null ? json_encode($body) : null, $head, $raw);
}
/** Creates the invoice (sent + paid, never emailed by Zoho). Returns [number, pdf bytes]. */
function shop_zoho_invoice(string $orderId, array $d, int $paidCents): array {
  $c = shop_zoho_cfg();
  if (empty($c['refresh_token']) || empty($c['org_id'])) return ['', ''];
  $tok = shop_zoho_token($c);
  $name = trim((string) ($d[4] ?? '')) ?: 'Online customer'; $email = trim((string) ($d[6] ?? '')); $phone = bk_phone_dash((string) ($d[5] ?? ''));
  $cid = '';
  if ($email !== '') foreach (shop_zoho_api($c, $tok, 'GET', '/contacts?email=' . rawurlencode($email))['contacts'] ?? [] as $ct) { $cid = $ct['contact_id']; break; }
  if ($cid === '') {
    $new = fn($cn) => shop_zoho_api($c, $tok, 'POST', '/contacts', ['contact_name' => $cn, 'contact_type' => 'customer',
      'billing_address' => ['address' => (string) ($d[7] ?? '')], 'contact_persons' => [['first_name' => $name, 'email' => $email, 'phone' => $phone, 'is_primary_contact' => true]]])['contact']['contact_id'];
    try { $cid = $new($name); } catch (Throwable $e) { $cid = $new($name . ' (' . ($email ?: $orderId) . ')'); }   // same name already in Zoho
  }
  $tax = shop_zoho_tax($c, $tok); $line = fn($n, $desc, $rate, $qty = 1) => array_filter(['name' => mb_substr($n, 0, 100), 'description' => $desc, 'rate' => round($rate, 2), 'quantity' => $qty, 'tax_id' => $tax], fn($v) => $v !== '');
  $items = [];
  foreach ((array) json_decode((string) ($d[20] ?? ''), true) as $l) {
    if (!isset($l['u'])) continue;
    $items[] = $line($l['n'] ?? 'Product', ($l['s'] ?? '') ? 'SKU ' . $l['s'] : '', $l['u'] / 100, (int) ($l['q'] ?? 1));
    foreach ($l['a'] ?? [] as $a) $items[] = $line('Add-on: ' . $a['n'], '', $a['u'] / 100, (int) ($l['q'] ?? 1));
  }
  if (!$items) $items[] = $line('Products', (string) ($d[9] ?? ''), (float) ($d[10] ?? 0));
  $items[] = $line('Professional installation', 'Install time: ' . ($d[8] ?? '') . ' · ' . ($d[7] ?? ''), (float) ($d[11] ?? 0));
  if ((float) ($d[12] ?? 0) > 0) $items[] = $line('Travel', '', (float) $d[12]);
  $disc = (float) ($d[13] ?? 0);
  $body = ['customer_id' => $cid, 'reference_number' => $orderId, 'date' => date('Y-m-d'), 'line_items' => $items,
    'notes' => 'Thank you for your order. Paid online.', 'is_discount_before_tax' => true];
  if ($disc > 0) { $body['discount'] = round($disc, 2); $body['discount_type'] = 'entity_level'; }
  $body['terms'] = "Paid online. Price includes standard installation of the item listed. If the site needs anything extra (fittings, parts, repairs or more labour), we explain the cost before starting and only go ahead with your OK. Your old item stays at the property. Cancelling before the visit: $95 trip charge + 15% restocking fee. Installed products can't be returned; manufacturer warranty applies.";
  try { foreach (shop_zoho_api($c, $tok, 'GET', '/invoices/templates')['templates'] ?? [] as $t) if (stripos($t['template_name'] ?? '', 'online shop') !== false) { $body['template_id'] = $t['template_id']; break; } } catch (Throwable $e) {}
  $inv = shop_zoho_api($c, $tok, 'POST', '/invoices', $body)['invoice'];
  $iid = $inv['invoice_id']; $num = (string) $inv['invoice_number'];
  try { shop_zoho_api($c, $tok, 'POST', "/invoices/$iid/status/sent"); } catch (Throwable $e) {}
  $amt = min(round($paidCents / 100, 2), (float) ($inv['total'] ?? $paidCents / 100));
  shop_zoho_api($c, $tok, 'POST', '/customerpayments', ['customer_id' => $cid, 'payment_mode' => 'Square', 'amount' => $amt, 'date' => date('Y-m-d'),
    'reference_number' => $orderId, 'description' => 'Paid online (Square)', 'invoices' => [['invoice_id' => $iid, 'amount_applied' => $amt]]]);
  $pdf = '';
  try { $pdf = shop_zoho_api($c, $tok, 'GET', "/invoices/$iid?accept=pdf", null, true); } catch (Throwable $e) { error_log('[shop] zoho pdf: ' . $e->getMessage()); }
  return [$num, $pdf];
}
/** Runs once per paid order. Returns the invoice number ('' if none). */
function shop_after_paid(string $orderId, array $d, int $paidCents, int $row): string {
  $num = ''; $pdf = '';
  try { [$num, $pdf] = shop_zoho_invoice($orderId, $d, $paidCents); }
  catch (Throwable $e) { error_log('[shop] zoho: ' . $e->getMessage()); bk_mail(BK_NOTIFY_TO, "Zoho invoice NOT made – $orderId", "The order is paid, but the Zoho invoice could not be made: " . $e->getMessage() . "\nPlease make it by hand."); }
  try { shop_sheet('PUT', '/values/' . rawurlencode("Orders!W1") . '?valueInputOption=RAW', ['values' => [['Zoho invoice']]]);
        shop_sheet('PUT', '/values/' . rawurlencode("Orders!W$row") . '?valueInputOption=RAW', ['values' => [[$num ?: '–']]]); } catch (Throwable $e) {}
  $email = trim((string) ($d[6] ?? ''));
  if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $first = trim(explode(' ', trim((string) ($d[4] ?? '')))[0] ?? '');
    $items = preg_replace('/^/m', '  ', trim((string) ($d[9] ?? '')));
    $body = implode("\n", [
      'Hi ' . ($first ?: 'there') . ',', '',
      'Thank you for your order. Your payment has been received.', '',
      "Order: $orderId", "Items:\n$items", 'Installation address: ' . ($d[7] ?? ''), 'Requested time: ' . ($d[8] ?? ''), '',
      "We'll call or text you within 1 business day to confirm your installation time." . ($pdf !== '' ? ' Your invoice is attached.' : ''), '',
      'Questions? Call or WhatsApp ' . BK_PHONE . '.', '',
      'Fateh Plumbing & Electric']);
    $att = $pdf !== '' ? [['Invoice-' . preg_replace('/[^A-Za-z0-9-]/', '', $num ?: $orderId) . '.pdf', 'application/pdf', $pdf]] : [];
    try { bk_mail($email, "Thank you for your order – Fateh Plumbing & Electric (Order $orderId)", $body, $att, BK_NOTIFY_TO); }
    catch (Throwable $e) { error_log('[shop] thank-you mail: ' . $e->getMessage()); }
  }
  return $num;
}

/** Installation days a shop customer can pick: never sooner than N days after today (Settings, default 2). */
function shop_lead_days(): int { $f = shop_private_file('shop-lead.json'); $c = $f && @is_readable($f) ? (array) json_decode((string) file_get_contents($f), true) : []; return max(0, min(14, (int) ($c['days'] ?? 2))); }
function shop_slots(): array {
  // N business days after today (weekends don't count – no supplier pickups), and shop installs Monday to Friday only.
  // e.g. 2 days: ordered Wednesday -> Friday; ordered Friday -> Tuesday.
  $d = new DateTimeImmutable('today', bk_tz()); $n = shop_lead_days();
  while ($n > 0) { $d = $d->modify('+1 day'); if ((int) $d->format('N') <= 5) $n--; }
  $first = $d->format('Y-m-d');
  return array_values(array_filter(bk_slots(), fn($x) => $x['date'] >= $first && (int) (new DateTimeImmutable($x['date'], bk_tz()))->format('N') <= 5));
}

/** The 13% HST tax in Zoho – never one renamed "Don't use" or "old". */
function shop_zoho_tax(array $c, string $tok): string {
  try { return shop_zoho_pick_tax(shop_zoho_api($c, $tok, 'GET', '/settings/taxes')['taxes'] ?? []) ?: ($c['tax_id'] ?? ''); }
  catch (Throwable $e) { return $c['tax_id'] ?? ''; }
}
function shop_zoho_pick_tax(array $taxes): string {
  $best = ''; $score = -1;
  foreach ($taxes as $t) {
    if (abs((float) ($t['tax_percentage'] ?? 0) - 13) > 0.01) continue;
    $n = strtolower((string) ($t['tax_name'] ?? ''));
    if (preg_match("/don.?t|do not|old|inactive|unused/", $n)) continue;
    $sc = (str_contains($n, 'hst') ? 2 : 0) + (str_contains($n, 'on') ? 1 : 0);
    if ($sc > $score) { $score = $sc; $best = (string) $t['tax_id']; }
  }
  return $best;
}
