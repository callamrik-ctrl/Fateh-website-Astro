<?php
// Public shop data for the website build (GitHub Action "Sync shop"): products from the sheet
// (public columns only) and the list of photos in each product's Drive folder. No prices are private here.
require __DIR__ . '/_shop.php';
header('Cache-Control: no-store');
try {
  $r = bk_api('GET', 'https://sheets.googleapis.com/v4/spreadsheets/' . SHOP_SHEET_ID . '/values:batchGet?'
    . 'ranges=' . rawurlencode('Products!A1:AZ600') . '&ranges=' . rawurlencode('Categories!A2:F100') . '&valueRenderOption=UNFORMATTED_VALUE');
  $rows = $r['valueRanges'][0]['values'] ?? [];
  $head = array_map(fn($h) => strtolower(trim((string) $h)), array_shift($rows) ?? []);
  $col = function (string $start) use ($head) { foreach ($head as $i => $h) if (str_starts_with($h, $start)) return $i; return null; };
  $c = [
    'show' => $col('show on website'), 'id' => $col('product id'), 'cat' => $col('category'), 'name' => $col('product name'),
    'brand' => $col('brand'), 'model' => $col('model'), 'short' => $col('short description'), 'features' => $col('key features'),
    'finish' => $col('finish'), 'size' => $col('size'), 'price' => $col('our product price'), 'install' => $col('installation price'),
    'main' => $col('main photo'), 'warranty' => $col('warranty'), 'returns' => $col('returns'), 'hours' => $col('install time'),
    'includes' => $col('installation includes'),
    'golive' => $col('go live on'), 'variants' => $col('colours'), 'sku' => $col('our sku'), 'links' => $col('photo links'), 'featured' => $col('featured'),
  ];
  $get = fn($row, $k) => ($c[$k] === null) ? '' : trim((string) ($row[$c[$k]] ?? ''));
  $folders = [];
  $photoError = null;
  try { $folders = shop_photo_folders(); } catch (Throwable $e) { $photoError = $e->getMessage(); }
  $products = [];
  foreach ($rows as $row) {
    $slug = preg_replace('/[^a-z0-9-]/', '', strtolower($get($row, 'id')));
    if ($slug === '' || $get($row, 'name') === '') continue;
    $files = $folders[$slug]['files'] ?? [];
    // Photos uploaded in the admin panel come first, in the order set there (first = main photo).
    $up = shop_server_photos($slug);
    if ($up) { $main = ''; $files = array_merge(array_map(fn($f) => ['id' => $f['id'], 'name' => $f['name'], 'md5Checksum' => $f['md5']], $up), $files); }
    // "Photo links" column: image web addresses (separate with |). The website build downloads them (allowed suppliers only).
    foreach (array_filter(array_map('trim', explode('|', $get($row, 'links')))) as $u)
      if (preg_match('#^https://(cdn\.shopify\.com|www\.aarplumbing\.ca|fatehplumelec\.com/assets/shop-src)/#i', $u)) $files[] = ['id' => 'u' . substr(md5($u), 0, 10), 'name' => basename(parse_url($u, PHP_URL_PATH)), 'md5Checksum' => md5($u), 'url' => $u];
    $main = $up ? '' : $get($row, 'main');
    if ($main !== '') usort($files, fn($a, $b) => ($b['name'] === $main) <=> ($a['name'] === $main));
    $products[] = [
      'slug' => $slug, 'show' => shop_is_live($get($row, 'show'), $c['golive'] === null ? '' : ($row[$c['golive']] ?? '')), 'sku' => $get($row, 'sku'),
      'variants' => array_map(fn($v) => array_intersect_key($v, array_flip(['code', 'colour', 'model', 'price', 'sku', 'swatch', 'photo'])), shop_variants($get($row, 'variants'))), 'category' => $get($row, 'cat'), 'name' => $get($row, 'name'),
      'brand' => $get($row, 'brand'), 'model' => $get($row, 'model'), 'short' => $get($row, 'short'), 'featured' => strtolower($get($row, 'featured')) === 'yes',
      'features' => array_values(array_filter(array_map('trim', explode('|', $get($row, 'features'))))),
      'finish' => $get($row, 'finish'), 'size' => $get($row, 'size'), 'warranty' => $get($row, 'warranty'), 'returns' => $get($row, 'returns'),
      'price' => shop_num($get($row, 'price')), 'install' => shop_num($get($row, 'install')),
      'installIncludes' => array_values(array_filter(array_map('trim', explode('|', $get($row, 'includes'))))),
      'photos' => array_map(fn($f) => ['id' => $f['id'], 'name' => $f['name'], 'md5' => $f['md5Checksum'] ?? $f['modifiedTime'] ?? ''] + (isset($f['url']) ? ['url' => $f['url']] : []), $files),
    ];
  }
  $cats = [];
  foreach ($r['valueRanges'][1]['values'] ?? [] as $row) {
    if (trim((string) ($row[0] ?? '')) === '') continue;
    $cats[] = ['name' => trim((string) $row[0]), 'dept' => trim((string) ($row[1] ?? '')), 'show' => strtolower(trim((string) ($row[2] ?? 'yes'))) !== 'no',
               'order' => (int) ($row[3] ?? 0), 'intro' => trim((string) ($row[4] ?? ''))];
  }
  bk_json(['ok' => true, 'at' => date('c'), 'products' => $products, 'categories' => $cats, 'photo_error' => $photoError]);
} catch (Throwable $e) {
  bk_json(['ok' => false, 'error' => $e->getMessage()], 503);
}
