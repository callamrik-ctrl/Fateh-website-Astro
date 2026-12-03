<?php
// Setup check for the owner: shows whether the sheet and Square keys work. Never shows the keys.
require __DIR__ . '/_shop.php';
$out = ['sheet' => 'not connected', 'products_in_sheet' => 0, 'square' => 'not connected', 'square_env' => null];
try { $c = shop_catalog(); $out['sheet'] = 'connected'; $out['products_in_sheet'] = count($c['products']); $out['settings'] = $c['settings']; }
catch (Throwable $e) { $out['sheet_error'] = $e->getMessage(); }
$sq = shop_square_config();
if ($sq) {
  $out['square_env'] = $sq['env'];
  $out['location_id_starts'] = substr($sq['location_id'], 0, 3) . '…';
  try { $r = shop_square('GET', '/v2/locations'); $out['token'] = 'works'; $out['locations_for_this_token'] = array_map(fn($l) => ['id' => $l['id'], 'name' => $l['name'] ?? ''], $r['locations'] ?? []); }
  catch (Throwable $e) { $out['token'] = 'not working'; $out['token_error'] = $e->getMessage(); }
  try { $r = shop_square('GET', '/v2/locations/' . rawurlencode($sq['location_id'])); $out['square'] = 'connected'; $out['square_location'] = $r['location']['name'] ?? ''; }
  catch (Throwable $e) { $out['square'] = 'key found but not working'; $out['square_error'] = $e->getMessage(); }
} else { $out['square'] = 'square.json not found or incomplete'; }
bk_json($out);
