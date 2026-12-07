<?php
// Open installation windows (same calendar as online booking). GET /api/slots.php
require __DIR__ . '/_shop.php';
shop_cors();
try { bk_json(['ok' => true, 'days' => shop_slots()]); }
catch (Throwable $e) { bk_json(['ok' => false, 'error' => 'Online scheduling is not available right now. Please call ' . BK_PHONE . '.'], 503); }
