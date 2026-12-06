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
  $cache = sys_get_temp_dir() . '/shop_catalog3_' . md5(SHOP_SHEET_ID) . '.json';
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
        'sale' => $col('sale price'), 'sale_ends' => $col('sale ends'), 'golive' => $col('go live on'), 'variants' => $col('colours')];
  $get = fn($row, $k) => $c[$k] === null ? '' : ($row[$c[$k]] ?? '');
  $products = [];
  foreach ($rows as $row) {
    $slug = trim((string) $get($row, 'id'));
    if ($slug === '') continue;
    $products[$slug] = [
      'show'      => shop_is_live((string) $get($row, 'show'), $get($row, 'golive')),
      'name'      => (string) $get($row, 'name'),
      'price'     => shop_num($get($row, 'price')),
      'install'   => shop_num($get($row, 'install')),
      'sale'      => shop_num($get($row, 'sale')),
      'sale_ends' => shop_date($get($row, 'sale_ends')),
      'variants'  => shop_variants((string) $get($row, 'variants')),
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
  ];
  $out = ['products' => $products, 'settings' => $settings, 'at' => time()];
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
  if (strtolower(trim($show)) !== 'yes') return false;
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

/** Price breakdown for one product at one address. All amounts in cents. */
function shop_quote(string $slug, string $address, ?float $lat = null, ?float $lng = null, string $variant = ''): array {
  $cat = shop_catalog();
  $p = $cat['products'][$slug] ?? null;
  if (!$p || !$p['show'] || $p['price'] === null || $p['install'] === null) return ['ok' => false, 'error' => 'This product is not available right now.'];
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
