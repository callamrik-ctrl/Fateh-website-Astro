<?php
// Starts the weekly SEO report and the Monday email if they are due (GitHub job "SEO report"). No key needed: it can only read
// the owner's own site and Search Console, mails only the owner's own address, and the answer never holds a figure.
require __DIR__ . '/_seo.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') bk_json(['ok' => false], 405);
try {
  $r = se_run();
  if ($r['state'] === 'more' || $r['state'] === 'busy') bk_json(['ok' => true, 'state' => $r['state']]);
  bk_json(['ok' => true, 'state' => $r['state'], 'google' => se_read('seo-report.json')['google']['state'] ?? '', 'mail' => se_mail_due()]);
} catch (Throwable $e) { se_log('ERROR run: ' . $e->getMessage()); bk_json(['ok' => false, 'state' => 'error'], 500); }
