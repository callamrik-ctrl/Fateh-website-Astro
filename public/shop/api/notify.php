<?php
// "Email me when it's back" for products set to Out of stock. POST {product, email, website(honeypot)}
require __DIR__ . '/_shop.php';
shop_cors();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') bk_json(['ok' => false], 405);
if (!bk_origin_ok()) bk_json(['ok' => false], 403);
$in = json_decode((string) file_get_contents('php://input'), true) ?: [];
if (!empty($in['website'])) bk_json(['ok' => true]);
if (bk_rate_limited()) bk_json(['ok' => false, 'error' => 'Too many tries. Please call ' . BK_PHONE . '.'], 429);
$slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($in['product'] ?? '')));
$email = trim(mb_substr((string) ($in['email'] ?? ''), 0, 120));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) bk_json(['ok' => false, 'error' => 'Please enter a valid email.'], 400);
try {
  $p = shop_catalog()['products'][$slug] ?? null;
  if (!$p) bk_json(['ok' => false, 'error' => 'Product not found.'], 404);
  shop_tab_ensure('Waitlist', ['Product ID', 'Product', 'Email', 'Asked on', 'Emailed when back']);
  shop_sheet('POST', '/values/' . rawurlencode('Waitlist!A1') . ':append?valueInputOption=RAW&insertDataOption=INSERT_ROWS', ['values' => [[$slug, $p['name'], $email, date('Y-m-d H:i'), '']]]);
} catch (Throwable $e) { error_log('[shop] notify: ' . $e->getMessage()); bk_json(['ok' => false, 'error' => 'Please try again later.'], 503); }
bk_json(['ok' => true]);
