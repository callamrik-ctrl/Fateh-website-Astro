<?php
// Starts the nightly reading of new bank statements. No key needed: it can only read the owner's own files, at most once an hour,
// and the answer never says anything about accounts, names or amounts.
require __DIR__ . '/_statements.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
ignore_user_abort(true);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') bk_json(['ok' => false], 405);
try { bk_json(['ok' => true, 'state' => ns_night()]); }
catch (Throwable $e) {
  tj_log('ERROR statements: ' . $e->getMessage());
  bk_json(['ok' => false, 'state' => $e->getMessage() === 'Google Drive API is off' ? 'drive api off' : 'error'], 500);
}
