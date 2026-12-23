<?php
// Serves a van stock photo (logged-in phones only). ?k=<photo key>&s=t (small) or f (full)
require __DIR__ . '/_van.php';
if (!van_logged_in()) { http_response_code(403); exit; }
if (isset($_GET['b'])) {   // a supplier bill photo
  $b = preg_replace('/[^A-Za-z0-9-]/', '', (string) $_GET['b']);
  $bd = van_bill_dir();
  $bf = $bd ? "$bd/$b.jpg" : '';
  if ($b === '' || !$bf || !is_readable($bf)) { http_response_code(404); exit; }
  header('Content-Type: image/jpeg'); header('Cache-Control: private, max-age=300'); header('X-Robots-Tag: noindex, nofollow');
  readfile($bf); exit;
}
$key = preg_replace('/[^a-z0-9-]/', '', (string) ($_GET['k'] ?? ''));
$s = ($_GET['s'] ?? 't') === 'f' ? 'f' : 't';
$dir = van_photo_dir();
$f = ($dir && $key !== '') ? van_photo_file($dir, "$key-$s") : '';
if ($f === '') { http_response_code(404); exit; }
header('Content-Type: ' . (substr($f, -5) === '.webp' ? 'image/webp' : 'image/jpeg'));
header('Cache-Control: private, max-age=300');
header('X-Robots-Tag: noindex, nofollow');
readfile($f);
