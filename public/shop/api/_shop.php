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

/** Whole catalogue + settings from the sheet, cached 5 minutes. */
function shop_catalog(): array {
  // v2: settings include time_factor and max_km
  $cache = sys_get_temp_dir() . '/shop_catalog2_' . md5(SHOP_SHEET_ID) . '.json';
  if (@is_readable($cache) && filemtime($cache) > time() - SHOP_CACHE_SECONDS) {
    $c = json_decode((string) file_get_contents($cache), true);
    if (is_array($c)) return $c;
  }
  $url = 'https://sheets.googleapis.com/v4/spreadsheets/' . SHOP_SHEET_ID . '/values:batchGet?'
       . 'ranges=' . rawurlencode('Products!A2:Y500') . '&ranges=' . rawurlencode('Settings!A2:B20')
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
  $products = [];
  foreach ($rows as $row) {
    $slug = trim((string) ($row[1] ?? ''));
    if ($slug === '') continue;
    $products[$slug] = [
      'show'    => strtolower(trim((string) ($row[0] ?? ''))) === 'yes',
      'name'    => (string) ($row[3] ?? ''),
      'price'   => shop_num($row[13] ?? null),
      'install' => shop_num($row[14] ?? null),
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
function shop_quote(string $slug, string $address, ?float $lat = null, ?float $lng = null): array {
  $cat = shop_catalog();
  $p = $cat['products'][$slug] ?? null;
  if (!$p || $p['price'] === null || $p['install'] === null) return ['ok' => false, 'error' => 'This product is not available right now.'];
  $s = $cat['settings'];
  $drive = shop_drive_minutes($address, $lat, $lng);
  if (!$drive) return ['ok' => false, 'error' => "We couldn't find that address. Please check it and include the city."];
  $min = (int) ceil($drive['min'] * max(1, $s['time_factor']));
  if ($min > $s['max_minutes'] || $drive['km'] > $s['max_km']) {
    return ['ok' => false, 'far' => true, 'error' => "This address is outside our online-order area. Call us at " . BK_PHONE . " for a quote."];
  }
  $extra = max(0, $min - $s['free_minutes']);
  $travel = (int) round(ceil($extra / 15) * $s['fee_per_15'] * 100);
  $product = (int) round($p['price'] * 100);
  $install = (int) round($p['install'] * 100);
  $sub = $product + $install + $travel;
  $hst = (int) round($sub * $s['hst']);
  return ['ok' => true, 'name' => $p['name'], 'product' => $product, 'install' => $install, 'travel' => $travel,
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
