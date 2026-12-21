<?php
// Serves a van stock photo (logged-in phones only). ?k=<photo key>&s=t (small) or f (full)
require __DIR__ . '/_van.php';
if (!van_logged_in()) { http_response_code(403); exit; }
$key = preg_replace('/[^a-z0-9-]/', '', (string) ($_GET['k'] ?? ''));
$s = ($_GET['s'] ?? 't') === 'f' ? 'f' : 't';
$dir = van_photo_dir();
$f = $dir ? "$dir/$key-$s.jpg" : '';
if ($key === '' || !$f || !is_readable($f)) { http_response_code(404); exit; }
header('Content-Type: image/jpeg');
header('Cache-Control: private, max-age=300');
header('X-Robots-Tag: noindex, nofollow');
readfile($f);
