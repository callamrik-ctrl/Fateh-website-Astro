<?php
// Starts a Square checkout for one product, or a whole cart (items: [{product, variant, qty}]), with installation. POST JSON:
// {product | items, address, unit, name, phone, email, date, window, notes, agree, website(honeypot)}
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
  foreach (shop_slots() as $d) if ($d['date'] === $date) foreach ($d['windows'] as $w) if ($w['start'] === $window && $w['available']) { $open = true; $label = $w['label']; }
} catch (Throwable $e) { $open = false; }
if (!$open) bk_json(['ok' => false, 'error' => 'That time was just taken. Please pick another time.'], 409);

$variant = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) ($in['variant'] ?? '')));
$items = isset($in['items']) && is_array($in['items']) ? $in['items'] : [['product' => $slug, 'variant' => $variant, 'qty' => 1, 'addons' => (array) ($in['addons'] ?? [])]];
$promoIn = trim((string) ($in['promo'] ?? ''));
try { $q = shop_cart_quote($items, $address, isset($in['lat']) ? (float) $in['lat'] : null, isset($in['lng']) ? (float) $in['lng'] : null, $promoIn); }
catch (Throwable $e) { bk_json(['ok' => false, 'error' => "We couldn't work out the price. Please call " . BK_PHONE . '.'], 503); }
if (!$q['ok']) bk_json($q, 400);
if ($promoIn !== '' && !empty($q['promo']['error'])) bk_json(['ok' => false, 'error' => $q['promo']['error'] . ' Remove it to continue.'], 400);

$when = (new DateTimeImmutable($date, bk_tz()))->format('D M j') . ', ' . $label;
try {
  $r = shop_start_order($q, ['name' => $name, 'phone' => $phone, 'email' => $email, 'address' => $address, 'unit' => $unit, 'notes' => $notes, 'when' => $when,
    'check' => shop_address_doubt($address, isset($in['lat']) ? (float) $in['lat'] : null, isset($in['lng']) ? (float) $in['lng'] : null)]);
} catch (Throwable $e) {
  error_log('[shop] checkout: ' . $e->getMessage());
  bk_json(['ok' => false, 'error' => "We couldn't open the payment page. Please call " . BK_PHONE . '.'], 502);
}
bk_json($r, $r['ok'] ? 200 : 502);
