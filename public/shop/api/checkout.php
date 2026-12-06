<?php
// Starts a Square checkout for one product with installation. POST JSON:
// {product, address, unit, name, phone, email, date, window, notes, agree, website(honeypot)}
// Returns {ok, url} – the Square payment page. Prices are always worked out here, never trusted from the browser.
require __DIR__ . '/_shop.php';
shop_cors();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') bk_json(['ok' => false, 'error' => 'POST only'], 405);
if (!bk_origin_ok()) bk_json(['ok' => false, 'error' => 'Not allowed'], 403);
$in = json_decode((string) file_get_contents('php://input'), true) ?: [];
if (!empty($in['website'])) bk_json(['ok' => true, 'url' => SHOP_ORIGIN . '/']);   // bot
if (bk_rate_limited()) bk_json(['ok' => false, 'error' => 'Too many tries. Please call ' . BK_PHONE . '.'], 429);

$clean = fn($k, $n = 120) => trim(mb_substr(strip_tags((string) ($in[$k] ?? '')), 0, $n));
$slug = preg_replace('/[^a-z0-9-]/', '', strtolower($clean('product', 80)));
$address = $clean('address', 200); $unit = $clean('unit', 40); $name = $clean('name', 80);
$phone = preg_replace('/\D/', '', $clean('phone', 30)); $email = $clean('email', 120); $notes = $clean('notes', 500);
$date = $clean('date', 10); $window = $clean('window', 5);
if (strlen($phone) === 11 && $phone[0] === '1') $phone = substr($phone, 1);

$err = [];
if (mb_strlen($name) < 2) $err[] = 'your name';
if (strlen($phone) !== 10) $err[] = 'a 10-digit phone number';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err[] = 'a valid email';
if (mb_strlen($address) < 6) $err[] = 'your installation address';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $window)) $err[] = 'an installation time';
if (empty($in['agree'])) $err[] = 'to agree to the cancellation & refund policy';
if ($err) bk_json(['ok' => false, 'error' => 'Please add ' . implode(', ', $err) . '.'], 400);

// The chosen window must still be open.
$open = false; $label = '';
try {
  foreach (bk_slots() as $d) if ($d['date'] === $date) foreach ($d['windows'] as $w) if ($w['start'] === $window && $w['available']) { $open = true; $label = $w['label']; }
} catch (Throwable $e) { $open = false; }
if (!$open) bk_json(['ok' => false, 'error' => 'That time was just taken. Please pick another time.'], 409);

$variant = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) ($in['variant'] ?? '')));
try { $q = shop_quote($slug, $address, isset($in['lat']) ? (float) $in['lat'] : null, isset($in['lng']) ? (float) $in['lng'] : null, $variant); }
catch (Throwable $e) { bk_json(['ok' => false, 'error' => "We couldn't work out the price. Please call " . BK_PHONE . '.'], 503); }
if (!$q['ok']) bk_json($q, 400);

$sq = shop_square_config();
if (!$sq) bk_json(['ok' => false, 'error' => 'Online payment is not set up yet. Please call ' . BK_PHONE . '.'], 503);

$orderId = 'FS-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
$when = (new DateTimeImmutable($date, bk_tz()))->format('D M j') . ', ' . $label;
$money = fn($c) => ['amount' => $c, 'currency' => 'CAD'];
$lines = [
  ['name' => $q['name'], 'quantity' => '1', 'base_price_money' => $money($q['product']), 'note' => $slug . ($q['sku'] ? ' · ' . $q['sku'] : '')],
  ['name' => 'Installation', 'quantity' => '1', 'base_price_money' => $money($q['install'])],
];
if ($q['travel'] > 0) $lines[] = ['name' => 'Travel fee', 'quantity' => '1', 'base_price_money' => $money($q['travel'])];

$body = [
  'idempotency_key' => $orderId,
  'order' => [
    'location_id' => $sq['location_id'],
    'reference_id' => $orderId,
    'line_items' => $lines,
    'taxes' => [['uid' => 'hst', 'name' => 'HST', 'percentage' => rtrim(rtrim(number_format($q['hst_rate'] * 100, 3, '.', ''), '0'), '.'), 'scope' => 'ORDER']],
  ],
  'checkout_options' => [
    'redirect_url' => SHOP_ORIGIN . '/thank-you.html?order=' . $orderId,
    'merchant_support_email' => BK_NOTIFY_TO,
    'ask_for_shipping_address' => false,
  ],
  'pre_populated_data' => ['buyer_email' => $email, 'buyer_phone_number' => '+1' . $phone],
  'payment_note' => mb_substr("$orderId · Install $when · $address" . ($unit ? " ($unit)" : ''), 0, 500),
];
try {
  $r = shop_square('POST', '/v2/online-checkout/payment-links', $body);
} catch (Throwable $e) {
  error_log('[shop] checkout: ' . $e->getMessage());
  bk_json(['ok' => false, 'error' => "We couldn't open the payment page. Please call " . BK_PHONE . '.'], 502);
}
$url = $r['payment_link']['url'] ?? '';
if (!$url) bk_json(['ok' => false, 'error' => "We couldn't open the payment page. Please call " . BK_PHONE . '.'], 502);

$test = $sq['env'] === 'sandbox' ? '[TEST] ' : '';
$fmt = fn($c) => '$' . number_format($c / 100, 2);
bk_mail(BK_NOTIFY_TO, "{$test}Shop order started – {$q['name']} – $name", implode("\n", [
  "A customer opened the payment page. Square emails you when the payment goes through.",
  '', "Order: $orderId" . ($test ? ' (Square sandbox test, no real money)' : ''),
  "Product: {$q['name']} ($slug" . ($q['sku'] ? ", SKU {$q['sku']}" : '') . ")", "Install time requested: $when",
  "Customer: $name, $phone, $email", "Address: $address" . ($unit ? ", $unit" : ''), $notes ? "Notes: $notes" : '',
  '', 'Product ' . $fmt($q['product']) . ' + Installation ' . $fmt($q['install']) . ($q['travel'] ? ' + Travel ' . $fmt($q['travel']) : '')
    . ' + HST ' . $fmt($q['hst']) . ' = ' . $fmt($q['total']),
]), [], $email);

bk_json(['ok' => true, 'url' => $url, 'order' => $orderId]);
