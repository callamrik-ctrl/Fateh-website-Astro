<?php
// Starts the morning email if it is due. No key needed: it can only send that one email, once, to the owner's own address,
// and the answer never says anything about workers, hours or pay.
require __DIR__ . '/_daily.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
ignore_user_abort(true);
try { bk_json(['ok' => true, 'state' => dm_run()]); }
catch (Throwable $e) { wh_log('ERROR summary email: ' . $e->getMessage()); bk_json(['ok' => false, 'state' => 'error'], 500); }
