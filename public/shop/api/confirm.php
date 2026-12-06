<?php
// Thank-you page asks: has Square received the payment for this order? (Marks it Paid and updates stock once.)
require __DIR__ . '/_shop.php';
shop_cors();
header('Cache-Control: no-store');
$o = (string) ($_GET['order'] ?? '');
if (!preg_match('/^FS-\d{6}-[0-9A-F]{6}$/', $o)) bk_json(['ok' => false], 400);
try { bk_json(['ok' => true, 'status' => shop_confirm_order($o)]); }
catch (Throwable $e) { error_log('[shop] confirm: ' . $e->getMessage()); bk_json(['ok' => false, 'status' => 'unknown'], 503); }
