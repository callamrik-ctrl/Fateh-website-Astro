<?php
// Live Google rating + a few good reviews for the website (Dec 12, 2026).
// Source: the "Google Reviews Tracker – Fateh Plumbing & Electric" sheet, which Fateh's own script refreshes
// from Google every morning. The website's service account has view-only access to it.
// Only 5-star, active reviews with real wording are sent out – never low-star or removed ones.
// The answer is cached on the server for 6 hours, so visitors never wait on Google.
require __DIR__ . '/_booking.php';

const GR_SHEET_ID = '1tzinKwnWCRQZp5EfQo51I58m9_O7tOCgBrUWf1Izl74';
const GR_CACHE_SECONDS = 6 * 3600;
const GR_MAX = 12;

header('Cache-Control: public, max-age=1800');
$cache = sys_get_temp_dir() . '/fpe-google-reviews.json';
if (is_file($cache) && time() - filemtime($cache) < GR_CACHE_SECONDS && (!isset($_GET['fresh']) || time() - filemtime($cache) < 300)) {
  header('Content-Type: application/json; charset=utf-8'); readfile($cache); exit;
}

function gr_get(string $range): array {
  return bk_api('GET', 'https://sheets.googleapis.com/v4/spreadsheets/' . GR_SHEET_ID . '/values/' . rawurlencode($range))['values'] ?? [];
}

try {
  $dash = gr_get('Dashboard!A1:B12');
  $count = null; $rating = null;
  foreach ($dash as $r) {
    $k = strtolower(trim($r[0] ?? '')); $v = trim((string) ($r[1] ?? ''));
    if ($k === 'active reviews') $count = (int) $v;
    if (strpos($k, 'average stars') === 0) $rating = round((float) $v, 1);
  }
  $rows = gr_get('Reviews!A2:H2000');
  $bad = '/\b(not|never|bad|worst|terrible|horrible|awful|poor|rude|scam|refund|disappoint|stay away|beware|overcharg|late|careless|unprofessional|waste)\b/i';
  $out = [];
  foreach ($rows as $r) {
    $stars = (int) ($r[2] ?? 0); $text = trim(preg_replace('/\s+/', ' ', (string) ($r[3] ?? ''))); $status = strtolower(trim($r[7] ?? ''));
    if ($stars !== 5 || $status !== 'active') continue;
    if (mb_strlen($text) < 60 || preg_match($bad, $text)) continue;
    $parts = preg_split('/\s+/', trim((string) ($r[1] ?? '')));
    $name = ucfirst(mb_strtolower($parts[0] ?? 'Customer')) . (isset($parts[1]) && $parts[1] !== '' ? ' ' . mb_strtoupper(mb_substr($parts[1], 0, 1)) : '');
    if (mb_strlen($text) > 260) $text = rtrim(mb_substr($text, 0, mb_strrpos(mb_substr($text, 0, 260), ' '))) . '…';
    $out[] = ['name' => $name, 'stars' => 5, 'text' => $text, 'date' => (string) ($r[4] ?? '')];
  }
  usort($out, fn($a, $b) => strcmp($b['date'], $a['date']));
  $data = ['ok' => ($count > 0 && $rating > 0), 'rating' => $rating, 'count' => $count, 'reviews' => array_slice($out, 0, GR_MAX), 'at' => date('c')];
  $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  if ($data['ok']) @file_put_contents($cache, $json, LOCK_EX);
  header('Content-Type: application/json; charset=utf-8'); echo $json;
} catch (Throwable $e) {
  if (is_file($cache)) { header('Content-Type: application/json; charset=utf-8'); readfile($cache); exit; }
  bk_json(['ok' => false], 503);
}
