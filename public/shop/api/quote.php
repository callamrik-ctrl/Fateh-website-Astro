<?php
// Price breakdown for a product at an address. POST {product, address}
require __DIR__ . '/_shop.php';
shop_cors();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') bk_json(['ok' => false, 'error' => 'POST only'], 405);
if (bk_throttle('quote|' . bk_ip_key(), 150, 600)) bk_json(['ok' => false, 'error' => 'Too many tries. Please wait a few minutes or call ' . BK_PHONE . '.'], 429);
$in = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
$slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($in['product'] ?? '')));
$address = trim(mb_substr((string) ($in['address'] ?? ''), 0, 200));
if ($slug === '' || mb_strlen($address) < 6) bk_json(['ok' => false, 'error' => 'Please enter your street address and city.'], 400);
try {
  bk_json(shop_quote($slug, $address, isset($in['lat']) ? (float) $in['lat'] : null, isset($in['lng']) ? (float) $in['lng'] : null, preg_replace('/[^A-Z0-9]/', '', strtoupper((string) ($in['variant'] ?? '')))));
} catch (Throwable $e) {
  bk_json(['ok' => false, 'error' => "We couldn't work out the price right now. Please call " . BK_PHONE . '.'], 503);
}
