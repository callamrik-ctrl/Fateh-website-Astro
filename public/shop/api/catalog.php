<?php
// Public prices for the shop pages (no private columns). GET /api/catalog.php
require __DIR__ . '/_shop.php';
shop_cors();
try {
  $c = shop_catalog();
  $out = [];
  foreach ($c['products'] as $slug => $p) {
    if ($p['price'] === null) continue;
    $now = shop_price_now($p, $p['variants'][0]['code'] ?? '');
    $onSale = !$p['variants'] && $now && $now['price'] < $p['price'];
    $lab = $p['install'] !== null ? shop_labour_rule($p, $c['settings']) : null;   // installation when more than one is ordered
    $out[$slug] = ['show' => $p['show'], 'price' => $now ? $now['price'] : $p['price'], 'install' => $p['install'],
      'labour' => $lab ? ['first' => (int) round($p['install'] * 100), 'full_units' => $lab['full'], 'extra' => (int) round($lab['extra'] * 100)] : null,
      'regular' => $onSale ? $p['price'] : null, 'sale_ends' => $onSale ? $p['sale_ends'] : null,
      'variants' => array_map(fn($v) => ['code' => $v['code'], 'price' => (float) $v['price']], $p['variants']), 'oos' => !empty($p['oos']),
      'addons' => array_values(array_map(fn($id) => ['id' => $id, 'name' => $c['addons'][$id]['name'], 'price' => $c['addons'][$id]['price']],
        array_keys(array_filter($c['addons'] ?? [], fn($a) => in_array($slug, $a['on'], true)))))];
  }
  header('Cache-Control: public, max-age=30');
  bk_json(['ok' => true, 'categories' => $c['categories'] ?? [], 'products' => $out, 'free_minutes' => $c['settings']['free_minutes']]);
} catch (Throwable $e) {
  bk_json(['ok' => false], 503);
}
