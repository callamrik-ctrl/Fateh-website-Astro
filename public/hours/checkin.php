<?php
// Worker check in / out: the page checkin.fatehplumelec.com sends here (repo Worker-Check-in-, config.js apiUrl).
// Same rules and same answers as the Google Apps Script it replaced, but it writes to the new sheet's "Time Log".
//   PING / CHECK_STATUS (pin) / CHECK_IN / CHECK_OUT (pin, name, job, notes, location ...)
// POST only, so a PIN never lands in a web address or a server log.
require __DIR__ . '/_checkin.php';

const CI_ORIGINS = ['https://checkin.fatehplumelec.com', 'https://fatehplumelec.com'];

$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
header('Vary: Origin');
if (in_array($origin, CI_ORIGINS, true)) header("Access-Control-Allow-Origin: $origin");
elseif (!bk_mock()) bk_json(['ok' => false, 'message' => 'Not allowed'], 403);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') bk_json(['ok' => false, 'message' => 'Not allowed'], 405);

ignore_user_abort(true);
try { $out = ci_handle($_POST); }
catch (Throwable $e) { wh_log('ERROR check in page: ' . $e->getMessage()); $out = ci_fail('Could not reach the sheet. Please tap the button again.'); }

// Answer the worker first, then bring the clean tabs of the sheet up to date
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (!empty($out['action'])) {
  $done = function_exists('litespeed_finish_request') ? 'litespeed_finish_request' : (function_exists('fastcgi_finish_request') ? 'fastcgi_finish_request' : '');
  if ($done || bk_mock()) {
    if ($done) $done();
    try { wh_locked(fn() => wh_sync(wh_load())); } catch (Throwable $e) { wh_log('ERROR sync after check in: ' . $e->getMessage()); }
    try { require_once __DIR__ . '/_daily.php'; dm_run(); } catch (Throwable $e) { wh_log('ERROR summary email: ' . $e->getMessage()); }   // backup if the morning job is late
  }
}
