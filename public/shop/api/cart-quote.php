<?php
// Price breakdown for the whole cart at an address. POST {items: [{product, variant, qty}], address, lat, lng}
require __DIR__ . '/_shop.php';
shop_cors();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') bk_json(['ok' => false, 'error' => 'POST only'], 405);
if (bk_throttle('quote|' . bk_ip_key(), 150, 600)) bk_json(['ok' => false, 'error' => 'Too many tries. Please wait a few minutes or call ' . BK_PHONE . '.'], 429);
$in = json_decode((string) file_get_contents('php://input'), true) ?: [];
$address = trim(mb_substr((string) ($in['address'] ?? ''), 0, 200));
if (mb_strlen($address) < 6) bk_json(['ok' => false, 'error' => 'Please enter your street address and city.'], 400);
try {
  $q = shop_cart_quote((array) ($in['items'] ?? []), $address, isset($in['lat']) ? (float) $in['lat'] : null, isset($in['lng']) ? (float) $in['lng'] : null, (string) ($in['promo'] ?? ''));
  // never send costs to the browser
  if ($q['ok']) $q['lines'] = array_map(fn($l) => array_intersect_key($l, array_flip(['product', 'variant', 'qty', 'name', 'sku', 'unit', 'addons'])), $q['lines']);
  bk_json($q);
} catch (Throwable $e) {
  bk_json(['ok' => false, 'error' => "We couldn't work out the price right now. Please call " . BK_PHONE . '.'], 503);
}
