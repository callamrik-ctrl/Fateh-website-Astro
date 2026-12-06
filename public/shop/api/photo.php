<?php
// Streams one product photo from the "Fateh Shop Photos" Drive folder (only from that folder), for the sync build.
require __DIR__ . '/_shop.php';
$id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_GET['id'] ?? ''));
if ($id === '') { http_response_code(400); exit; }
// Photo uploaded in the admin panel (id = s + 10 hex): served from the private folder.
if (preg_match('/^s[0-9a-f]{10}$/', $id)) {
  foreach (glob(shop_upload_dir() . '/*/' . $id . '.*') ?: [] as $f) {
    header('Content-Type: ' . (mime_content_type($f) ?: 'image/jpeg'));
    header('Cache-Control: no-store');
    readfile($f); exit;
  }
  http_response_code(404); exit;
}
try {
  $f = shop_drive('files/' . $id, ['fields' => 'id,mimeType,parents,size']);
  $parent = $f['parents'][0] ?? '';
  $p = $parent ? shop_drive('files/' . $parent, ['fields' => 'parents']) : [];
  if (!in_array(SHOP_PHOTOS_FOLDER, $p['parents'] ?? [], true) || !str_starts_with((string) ($f['mimeType'] ?? ''), 'image/') || (int) ($f['size'] ?? 0) > 15000000) {
    http_response_code(404); exit;
  }
  $ch = curl_init('https://www.googleapis.com/drive/v3/files/' . $id . '?alt=media');
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . shop_drive_token()]]);
  $bytes = curl_exec($ch);
  $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  if ($bytes === false || $code !== 200) { http_response_code(502); exit; }
  header('Content-Type: ' . $f['mimeType']);
  header('Cache-Control: no-store');
  echo $bytes;
} catch (Throwable $e) { http_response_code(502); }
