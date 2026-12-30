<?php
// Setup check: do the product sheet and the Square key work? Yes/no only: no keys, no account names, no error texts.
require __DIR__ . '/_shop.php';
$out = ['sheet' => 'not connected', 'square' => 'not connected'];
try { if (shop_catalog()['products']) $out['sheet'] = 'connected'; } catch (Throwable $e) { error_log('[shop] status sheet: ' . $e->getMessage()); }
$cache = sys_get_temp_dir() . '/shop_status_' . md5(__DIR__) . '.txt';   // Square is asked at most once a minute
if (@is_readable($cache) && filemtime($cache) > time() - 60) $out['square'] = (string) file_get_contents($cache);
elseif ($sq = shop_square_config()) {
  try { shop_square('GET', '/v2/locations/' . rawurlencode($sq['location_id'])); $out['square'] = 'connected'; }
  catch (Throwable $e) { error_log('[shop] status square: ' . $e->getMessage()); $out['square'] = 'not working'; }
  @file_put_contents($cache, $out['square']);
}
bk_json($out);
