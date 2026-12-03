<?php
// Public prices for the shop pages (no private columns). GET /api/catalog.php
require __DIR__ . '/_shop.php';
shop_cors();
try {
  $c = shop_catalog();
  $out = [];
  foreach ($c['products'] as $slug => $p) {
    if ($p['price'] === null) continue;
    $out[$slug] = ['show' => $p['show'], 'price' => $p['price'], 'install' => $p['install']];
  }
  header('Cache-Control: public, max-age=120');
  bk_json(['ok' => true, 'products' => $out, 'free_minutes' => $c['settings']['free_minutes']]);
} catch (Throwable $e) {
  bk_json(['ok' => false], 503);
}
