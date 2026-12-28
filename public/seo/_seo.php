<?php
// Shared code for the private SEO dashboard (/seo/, owner only). No secrets and no private data in this file (the repo is public).
// Once a week the server itself reads Google Search Console, opens every page of the sitemap and asks Google which pages it shows.
// No AI and no paid service is used. The report, the login and the settings live in booking-private/ (outside the website folders).
// Login: 6-digit code by SMS to the owner's phone, same kind as /van/, /hours/ and /tijori/.

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }

require_once dirname(__DIR__) . '/api/_booking.php';
require_once __DIR__ . '/_keywords.php';

const SE_COOKIE = 'fpe_seo', SE_DEVICE_DAYS = 90, SE_CODE_MINUTES = 10, SE_CODES_PER_HOUR = 5, SE_MAX_FAILS = 5, SE_FAIL_WINDOW = 900, SE_FAILS_PER_DAY = 15;
const SE_HOST = 'fatehplumelec.com', SE_PAGE = 'https://fatehplumelec.com/seo/';
const SE_SITEMAPS = ['/sitemap.xml', '/shop-sitemap.xml'];
const SE_START_HOUR = 3, SE_MAIL_HOUR = 8;      // Mondays, Toronto time
const SE_VERSION = 6;                          // raise it when the report holds something new: a fresh one is made at the next call
const SE_RUN = 20;                              // seconds one call works; the next call goes on from there
const SE_KEYWORDS = ['plumber brampton', 'emergency plumber brampton', 'drain cleaning brampton', 'toilet repair brampton', 'water softener installation brampton',
                     'electrician brampton', 'plumber mississauga', 'electrician mississauga'];   // first list; he changes it on the page
const SE_REVIEWS_SHEET = '1tzinKwnWCRQZp5EfQo51I58m9_O7tOCgBrUWf1Izl74';   // Google Reviews Tracker, refreshed every morning by the owner's own script

// ---------------- Private folder ----------------
function se_dir(): ?string {
  foreach (bk_key_paths() as $p) if (@is_readable($p)) return dirname($p);
  if (bk_mock()) { $d = sys_get_temp_dir() . '/seo-mock'; @mkdir($d, 0700, true); return $d; }
  return null;
}
function se_read(string $name): array {
  $d = se_dir();
  return $d && @is_readable("$d/$name") ? (array) json_decode((string) file_get_contents("$d/$name"), true) : [];
}
function se_write(string $name, array $data): void {
  $f = se_dir() . "/$name";
  if (@file_put_contents("$f.new", json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX) === false || !@rename("$f.new", $f)) throw new RuntimeException("The server's private folder can't be written.");
  @chmod($f, 0600);
}
function se_log(string $what): void {
  $d = se_dir();
  if ($d) @file_put_contents("$d/seo-log.txt", date('Y-m-d H:i:s') . ' ' . bk_client_ip() . ' ' . $what . "\n", FILE_APPEND | LOCK_EX);
}
/** One at a time. $wait = false: returns null when another call is at it. */
function se_locked(string $name, callable $fn, bool $wait = true) {
  $d = se_dir();
  if (!$d) throw new RuntimeException("The server's private folder can't be opened.");
  $f = fopen("$d/seo-$name.lock", 'c');
  if (!$f || !flock($f, $wait ? LOCK_EX : LOCK_EX | LOCK_NB)) return null;
  try { return $fn(); } finally { flock($f, LOCK_UN); fclose($f); }
}

// ---------------- Login ----------------
function se_auth(): array { return se_read('seo-auth.json') + ['devices' => [], 'codes' => [], 'sent' => [], 'fails' => []]; }
function se_set_cookie(string $tok, bool $clear = false): void {
  setcookie(SE_COOKIE, $clear ? '' : $tok, [
    'expires' => $clear ? time() - 3600 : time() + SE_DEVICE_DAYS * 86400,
    'path' => '/seo/', 'secure' => !bk_mock(), 'httponly' => true, 'samesite' => 'Lax',   // Lax: the link in the Monday email opens without a new login
  ]);
}
function se_logged_in(): bool {
  $tok = (string) ($_COOKIE[SE_COOKIE] ?? '');
  if (strlen($tok) < 40) return false;
  return se_locked('auth', function () use ($tok) {
    $a = se_auth(); $was = $a; $h = hash('sha256', $tok); $now = time(); $found = false;
    foreach ($a['devices'] as $i => $d) {
      if (($d['seen'] ?? 0) < $now - SE_DEVICE_DAYS * 86400) { unset($a['devices'][$i]); continue; }
      if (hash_equals((string) $d['hash'], $h)) { $found = true; if ($d['seen'] < $now - 3600) { $a['devices'][$i]['seen'] = $now; se_set_cookie($tok); } }
    }
    $a['devices'] = array_values($a['devices']);
    if ($a !== $was) se_write('seo-auth.json', $a);
    return $found;
  });
}
function se_lock_message(array $a): string {
  $now = time();
  if (count(array_filter($a['fails'], fn($t) => $t > $now - 86400)) >= SE_FAILS_PER_DAY) return 'Too many wrong codes today. Locked for 24 hours.';
  if (count(array_filter($a['fails'], fn($t) => $t > $now - SE_FAIL_WINDOW)) >= SE_MAX_FAILS) return 'Too many wrong codes. Try again in 15 minutes.';
  return '';
}
function se_send_code(): string {
  return se_locked('auth', function () {
    $a = se_auth(); $now = time();
    if ($m = se_lock_message($a)) return $m;
    $a['sent'] = array_values(array_filter($a['sent'], fn($t) => $t > $now - 3600));
    if (count($a['sent']) >= SE_CODES_PER_HOUR) return 'Too many codes this hour. Try again later.';
    $code = (string) random_int(100000, 999999);
    $a['codes'] = array_slice(array_values(array_filter($a['codes'], fn($c) => $c['exp'] > $now)), -1);   // the last two codes work
    $a['codes'][] = ['hash' => password_hash($code, PASSWORD_DEFAULT), 'exp' => $now + SE_CODE_MINUTES * 60];
    $a['sent'][] = $now;
    se_write('seo-auth.json', $a);
    if (bk_mock()) { @file_put_contents(se_dir() . '/code.txt', $code); return ''; }
    try { bk_sms(BK_OWNER_SMS, "SEO report login code: $code (valid " . SE_CODE_MINUTES . " min). If you didn't ask for it, ignore this and don't share it."); }
    catch (Throwable $e) { se_log('SMS failed: ' . $e->getMessage()); return "Couldn't send the SMS. Try again in a minute."; }
    se_log('code sent');
    return '';
  });
}
function se_verify(string $code): string {
  return se_locked('auth', function () use ($code) {
    $a = se_auth(); $now = time();
    if ($m = se_lock_message($a)) return $m;
    $live = array_filter($a['codes'], fn($c) => $c['exp'] > $now);
    if (!$live) return 'The code has expired. Ask for a new one.';
    $good = false;
    if (preg_match('/^\d{6}$/', $code)) foreach ($live as $c) if (password_verify($code, (string) $c['hash'])) $good = true;
    if (!$good) {
      $a['fails'] = array_values(array_filter($a['fails'], fn($t) => $t > $now - 86400)); $a['fails'][] = $now;
      if ($m = se_lock_message($a)) $a['codes'] = [];
      se_write('seo-auth.json', $a); se_log('wrong code');
      return $m ?: 'Wrong code.';
    }
    $tok = bin2hex(random_bytes(32));
    $a['devices'][] = ['hash' => hash('sha256', $tok), 'made' => $now, 'seen' => $now, 'device' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120)];
    $a['devices'] = array_slice($a['devices'], -8); $a['codes'] = []; $a['fails'] = [];
    se_write('seo-auth.json', $a); se_set_cookie($tok); se_log('logged in');
    return '';
  });
}

// ---------------- Settings ----------------
function se_settings(): array { return se_read('seo-settings.json') + ['keywords' => SE_KEYWORDS, 'mail_on' => false, 'mailed' => '']; }
function se_change(string $what, $value): array {
  return se_locked('settings', function () use ($what, $value) {
    $s = se_settings();
    if ($what === 'add' || $what === 'remove') {
      $k = mb_substr(trim(preg_replace('/\s+/u', ' ', mb_strtolower(is_string($value) ? $value : ''))), 0, 80);
      if ($k === '') throw new RuntimeException('Type a keyword first.');
      $s['keywords'] = array_values(array_filter($s['keywords'], fn($x) => $x !== $k));
      if ($what === 'add') { if (count($s['keywords']) >= 40) throw new RuntimeException('The list is full (40). Remove one first.'); $s['keywords'][] = $k; }
    } elseif ($what === 'mail') {
      $s['mail_on'] = $value === true;
      if ($s['mail_on']) $s['mailed'] = se_monday()->format('Y-m-d');   // the first one comes next Monday
    } else throw new RuntimeException('Unknown setting');
    se_write('seo-settings.json', $s);
    return $s;
  });
}
/** This week's Monday, 00:00 Toronto. */
function se_monday(): DateTimeImmutable { $n = new DateTimeImmutable('now', bk_tz()); return $n->setTime(0, 0)->modify('-' . ((int) $n->format('N') - 1) . ' days'); }

// ---------------- Google Search Console (a key that can only read) ----------------
function se_token(): string {
  static $t = null; if ($t) return $t;
  $k = bk_load_key(); if (!$k) throw new RuntimeException('Service account key file not found');
  $now = time(); $aud = $k['token_uri'] ?? 'https://oauth2.googleapis.com/token';
  $jwt = bk_b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . bk_b64url(json_encode(['iss' => $k['client_email'], 'scope' => 'https://www.googleapis.com/auth/webmasters.readonly', 'aud' => $aud, 'iat' => $now, 'exp' => $now + 3600]));
  if (!openssl_sign($jwt, $sig, $k['private_key'], 'sha256WithRSAEncryption')) throw new RuntimeException('Could not sign token');
  $r = bk_http('POST', $aud, http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt . '.' . bk_b64url($sig)]), ['Content-Type: application/x-www-form-urlencoded']);
  if (empty($r['access_token'])) throw new RuntimeException('Google did not return a token');
  return $t = $r['access_token'];
}
function se_google(string $method, string $path, ?array $data = null): array {
  $h = ['Content-Type: application/json']; $base = 'https://www.googleapis.com/webmasters/v3';
  if (bk_mock()) $base = getenv('SEO_MOCK_GSC'); else $h[] = 'Authorization: Bearer ' . se_token();
  return bk_http($method, $base . $path, $data === null ? null : json_encode($data), $h);
}
/** 'api_off', 'no_access' or 'error' for a refusal from Google. */
function se_why(Throwable $e): string {
  $m = $e->getMessage();
  if (preg_match('/has not been used|is disabled|SERVICE_DISABLED|accessNotConfigured/i', $m)) return 'api_off';
  return $e->getCode() === 403 || stripos($m, 'permission') !== false ? 'no_access' : 'error';
}
/** The property in Search Console that the robot account may read ('' = none). */
function se_property(): string {
  $have = [];
  foreach (se_google('GET', '/sites')['siteEntry'] ?? [] as $s) if (($s['permissionLevel'] ?? '') !== 'siteUnverifiedUser') $have[] = (string) $s['siteUrl'];
  foreach (['sc-domain:' . SE_HOST, 'https://' . SE_HOST . '/', 'https://www.' . SE_HOST . '/'] as $p) if (in_array($p, $have, true)) return $p;
  return '';
}
/** Search figures for Google searches made in Canada: rows of [keys..., clicks, impressions, position]. */
function se_query(string $site, string $from, string $to, array $dims): array {
  $out = []; $start = 0;
  do {
    $rows = se_google('POST', '/sites/' . rawurlencode($site) . '/searchAnalytics/query', ['startDate' => $from, 'endDate' => $to, 'dimensions' => $dims, 'type' => 'web', 'dataState' => 'final', 'rowLimit' => 25000, 'startRow' => $start,
      'dimensionFilterGroups' => [['filters' => [['dimension' => 'country', 'operator' => 'equals', 'expression' => 'can']]]]])['rows'] ?? [];
    foreach ($rows as $r) $out[] = array_merge($r['keys'], [(int) $r['clicks'], (int) $r['impressions'], round((float) $r['position'], 2)]);
    $start += 25000;
  } while (count($rows) === 25000 && $start < 100000);
  return $out;
}

// ---------------- Opening the website's own pages ----------------
/** Several addresses at once: [url => ['code', 'to', 'secs', 'type', 'robots', 'body']]. */
function se_open(array $urls, array $post = [], array $headers = [], int $timeout = 20): array {
  $mh = curl_multi_init(); $hs = []; $rob = [];
  foreach ($urls as $k => $u) {
    $ch = curl_init(bk_mock() ? str_replace('https://' . SE_HOST, (string) getenv('SEO_MOCK_SITE'), $u) : $u); $rob[$k] = '';
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_ENCODING => '', CURLOPT_USERAGENT => 'FatehSiteCheck/1.0', CURLOPT_HTTPHEADER => $headers,
      CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$rob, $k) { if (stripos($l, 'x-robots-tag:') === 0) $rob[$k] .= strtolower(substr($l, 13)); return strlen($l); }]);
    if (isset($post[$k])) curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post[$k]]);
    curl_multi_add_handle($mh, $ch); $hs[$k] = $ch;
  }
  do { $st = curl_multi_exec($mh, $on); if ($on) curl_multi_select($mh, 1); } while ($on && $st === CURLM_OK);
  $out = [];
  foreach ($hs as $k => $ch) {
    $out[$k] = ['code' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), 'to' => (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL), 'secs' => round((float) curl_getinfo($ch, CURLINFO_TOTAL_TIME), 2), 'robots' => $rob[$k], 'body' => (string) curl_multi_getcontent($ch)];
    curl_multi_remove_handle($mh, $ch); curl_close($ch);
  }
  curl_multi_close($mh);
  return $out;
}
/** One form for every address of the site: https, no www, no # and no ?. '' = not a page of this site. */
function se_url(string $href, string $base = ''): string {
  $href = trim($href);
  if ($href === '' || $href[0] === '#' || preg_match('/^(mailto|tel|sms|javascript|data|whatsapp):/i', $href)) return '';
  if (str_starts_with($href, '//')) $href = 'https:' . $href;
  if (!preg_match('#^https?://#i', $href)) {
    if ($base === '') return '';
    $bp = parse_url($base, PHP_URL_PATH) ?: '/';
    $href = 'https://' . SE_HOST . ($href[0] === '/' ? $href : ($href[0] === '?' ? $bp : substr($bp, 0, strrpos($bp, '/') + 1) . $href));
  }
  $p = parse_url($href); $host = preg_replace('/^www\./', '', strtolower($p['host'] ?? ''));
  if ($host !== SE_HOST) return '';
  $path = $p['path'] ?? '/'; $seg = [];
  foreach (explode('/', $path) as $s) { if ($s === '..') array_pop($seg); elseif ($s !== '.') $seg[] = $s; }
  return 'https://' . SE_HOST . '/' . ltrim(implode('/', $seg), '/');
}
/** What one page holds, as far as a search engine cares. */
function se_facts(string $url, array $r): array {
  $f = ['u' => $url, 'code' => $r['code'], 'secs' => $r['secs'], 'to' => $r['to'] !== '' ? $r['to'] : null];
  if ($r['code'] !== 200 || $r['body'] === '') return $f;
  $d = new DOMDocument(); $e = libxml_use_internal_errors(true); $d->loadHTML('<?xml encoding="UTF-8">' . $r['body']); libxml_clear_errors(); libxml_use_internal_errors($e);
  $x = new DOMXPath($d); $t = fn($q) => ($n = $x->query($q)->item(0)) ? trim(preg_replace('/\s+/u', ' ', $n->nodeValue)) : '';
  $f['title'] = $t('//head/title'); $f['desc'] = $t('//meta[translate(@name,"DESCRIPTON","descripton")="description"]/@content');
  $f['h1'] = $x->query('//h1')->length; $f['name'] = $t('//h1');
  $f['noindex'] = str_contains(strtolower($t('//meta[@name="robots"]/@content')) . $r['robots'], 'noindex');
  $f['canon'] = se_url($t('//link[@rel="canonical"]/@href'), $url);
  $f['noalt'] = $x->query('//img[not(@alt)]')->length;
  $f['badld'] = 0; $f['key'] = '';
  foreach ($x->query('//script[@type="application/ld+json"]') as $s) { $j = json_decode($s->nodeValue, true); if ($j === null) $f['badld']++; elseif (is_string($j['keywords'] ?? null)) $f['key'] = trim($j['keywords']); }
  $f['links'] = []; $base = se_url($t('//head/base/@href'), $url) ?: $url;
  foreach ($x->query('//a[@href]') as $a) if (($l = se_url($a->getAttribute('href'), $base)) !== '' && $l !== $url) $f['links'][$l] = 1;
  $f['links'] = array_keys($f['links']);
  $w = ''; foreach ($x->query('//body//text()[not(ancestor::script or ancestor::style or ancestor::noscript or ancestor::header or ancestor::footer or ancestor::nav or ancestor::form)]') as $n) $w .= ' ' . $n->nodeValue;
  $f['words'] = (int) preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\'’-]*/u', $w);
  return $f;
}
function se_sitemap(): array {
  $out = [];
  foreach (se_open(array_map(fn($p) => 'https://' . SE_HOST . $p, SE_SITEMAPS)) as $r) if ($r['code'] === 200 && preg_match_all('#<loc>\s*([^<]+?)\s*</loc>#', $r['body'], $m))
    foreach ($m[1] as $u) if (($u = se_url(html_entity_decode($u))) !== '') $out[$u] = 1;
  return array_keys($out);
}

// ---------------- The weekly run, in short steps ----------------
/** Is a new report due? The button on the page asks for one at any time, but not twice within 10 minutes. */
function se_due(bool $button): bool {
  $r = se_read('seo-report.json'); if (!$r) return true;
  if (($r['v'] ?? 1) < SE_VERSION) return true;
  $age = time() - (int) ($r['made'] ?? 0); $st = $r['google']['state'] ?? 'error';
  if ($button) return $st !== 'ok' || $age > 600;
  if ((int) $r['made'] < se_monday()->setTime(SE_START_HOUR, 0)->getTimestamp() && time() >= se_monday()->setTime(SE_START_HOUR, 0)->getTimestamp()) return true;
  return $st === 'error' && $age > 3000;
}
/** Works for about SE_RUN seconds. Returns ['state' => 'more' | 'done' | 'nothing due' | 'busy', 'say' => progress]. */
function se_run(bool $button = false): array {
  @set_time_limit(120); ignore_user_abort(true);
  return se_locked('run', function () use ($button) {
    $end = microtime(true) + SE_RUN; $w = se_read('seo-work.json');
    if (!$w || ($w['made'] ?? 0) < time() - 6 * 3600) {
      if (!se_due($button)) return ['state' => 'nothing due', 'say' => ''];
      $w = ['made' => time(), 'step' => 'google', 'google' => ['state' => '', 'site' => ''], 'q' => [], 'facts' => [], 'links' => [], 'index' => []];
    }
    while ($w['step'] !== 'finish' && microtime(true) < $end) { se_step($w); se_write('seo-work.json', $w); }
    if ($w['step'] === 'finish') { se_finish($w); @unlink(se_dir() . '/seo-work.json'); return ['state' => 'done', 'say' => '']; }
    return ['state' => 'more', 'say' => $w['say'] ?? ''];
  }, false) ?? ['state' => 'busy', 'say' => ''];
}
function se_step(array &$w): void {
  $day = fn(string $d, int $n) => (new DateTimeImmutable($d, new DateTimeZone('UTC')))->modify("$n days")->format('Y-m-d');
  switch ($w['step']) {
    case 'google':                                             // 1. figures of the searches
      $w['say'] = 'Reading Google Search Console';
      try {
        if ($w['google']['site'] === '') {
          $w['google']['site'] = se_property();
          if ($w['google']['site'] === '') { $w['google']['state'] = 'no_access'; $w['step'] = 'map'; return; }
          $today = date('Y-m-d'); $w['days'] = se_query($w['google']['site'], $day($today, -122), $today, ['date']);
          if (!$w['days']) { $w['google']['state'] = 'empty'; $w['step'] = 'map'; return; }
          $w['last'] = max(array_column($w['days'], 0));
          return;
        }
        $L = $w['last']; $P = ['w' => [-6, 0], 'pw' => [-13, -7], 'm' => [-27, 0], 'pm' => [-55, -28]]; $D = ['q' => ['query'], 'p' => ['page'], 'pq' => ['page', 'query']];
        foreach ($P as $p => [$a, $b]) foreach ($D as $d => $dims) {
          if (isset($w['q']["$d-$p"])) continue;
          $w['q']["$d-$p"] = se_query($w['google']['site'], $day($L, $a), $day($L, $b), $dims); return;
        }
        $w['google']['state'] = 'ok';
      } catch (Throwable $e) {
        $w['tries'] = ($w['tries'] ?? 0) + 1; $why = se_why($e); se_log('ERROR Search Console: ' . $e->getMessage());
        if ($why === 'error' && $w['tries'] < 3) { sleep(2); return; }
        $w['google']['state'] = $why;
      }
      $w['step'] = 'map'; return;
    case 'map':                                                // 2. every page of the sitemap is opened
      $w['say'] = 'Opening the pages'; $w['map'] = se_sitemap(); $w['step'] = 'pages'; return;
    case 'pages':
      $todo = array_slice($w['map'], count($w['facts']), 6);
      if (!$todo) { $w['step'] = 'links'; return; }
      $got = se_open(array_combine($todo, $todo)); $again = array_filter($todo, fn($u) => $got[$u]['code'] === 0 || $got[$u]['code'] >= 429);
      if ($again) { sleep(1); $got = se_open(array_combine($again, $again)) + $got; }
      foreach ($todo as $u) $w['facts'][] = se_facts($u, $got[$u]);
      $w['say'] = 'Opening the pages: ' . count($w['facts']) . ' of ' . count($w['map']); return;
    case 'links':                                              // 3. links to anything that is not in the sitemap
      if (!isset($w['others'])) { $all = []; foreach ($w['facts'] as $f) foreach ($f['links'] ?? [] as $l) $all[$l] = 1; $w['others'] = array_slice(array_values(array_diff(array_keys($all), $w['map'])), 0, 400); }
      $todo = array_slice($w['others'], count($w['links']), 6); $w['say'] = 'Checking the links';
      if (!$todo) { $w['step'] = 'index'; return; }
      $got = se_open(array_combine($todo, $todo)); $again = array_filter($todo, fn($u) => $got[$u]['code'] === 0 || $got[$u]['code'] >= 429);
      if ($again) { sleep(1); $got = se_open(array_combine($again, $again)) + $got; }
      foreach ($todo as $u) $w['links'][$u] = $got[$u]['code'];
      return;
    case 'index':                                              // 4. is the page on Google? (free, 2,000 questions a day)
      if (!in_array($w['google']['state'], ['ok', 'empty'], true)) { $w['step'] = 'finish'; return; }
      $todo = array_slice($w['map'], count($w['index']), 5);
      if (!$todo) {                                            // pages Google gave no answer for are asked once more
        $none = array_keys(array_filter($w['index'], fn($x) => $x === null));
        if ($none && empty($w['again'])) { $w['again'] = 1; foreach ($none as $u) unset($w['index'][$u]); $w['map'] = array_merge(array_values(array_diff($w['map'], $none)), $none); return; }
        $w['step'] = 'finish'; return;
      }
      $api = bk_mock() ? getenv('SEO_MOCK_GSC') . '/inspect' : 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect'; $post = $to = [];
      foreach ($todo as $u) { $to[$u] = $api; $post[$u] = json_encode(['inspectionUrl' => $u, 'siteUrl' => $w['google']['site'], 'languageCode' => 'en-US']); }
      $got = se_open($to, $post, array_merge(['Content-Type: application/json'], bk_mock() ? [] : ['Authorization: Bearer ' . se_token()]), 30); $denied = 0;
      foreach ($todo as $u) {
        $j = json_decode($got[$u]['body'], true)['inspectionResult']['indexStatusResult'] ?? null;
        if (!$j) { $w['index'][$u] = null; if ($got[$u]['code'] === 403) $denied++; if (empty($w['said'])) { $w['said'] = 1; se_log('ERROR page inspection ' . $got[$u]['code'] . ': ' . substr($got[$u]['body'], 0, 300)); } continue; }
        $w['index'][$u] = [($j['verdict'] ?? '') === 'PASS' ? 1 : 0, (string) ($j['coverageState'] ?? ''), substr((string) ($j['lastCrawlTime'] ?? ''), 0, 10)];
      }
      if ($denied === count($todo)) { $w['google']['inspect'] = 'denied'; $w['step'] = 'finish'; }
      $w['say'] = 'Asking Google about the pages: ' . count($w['index']) . ' of ' . count($w['map']); return;
  }
  $w['step'] = 'finish';
}

// ---------------- Putting the report together ----------------
/** [key => [clicks, impressions, position]] with the same page under two addresses put together. */
function se_sum(array $rows, bool $url = false): array {
  $o = [];
  foreach ($rows as [$k, $c, $i, $p]) {
    if ($url) $k = se_url($k) ?: $k;
    if (!isset($o[$k])) $o[$k] = [0, 0, 0.0];
    $o[$k][0] += $c; $o[$k][1] += $i; $o[$k][2] += $p * $i;
  }
  foreach ($o as &$v) $v[2] = $v[1] ? round($v[2] / $v[1], 1) : 0;
  return $o;
}
/** The page that stands best for each keyword: [keyword => [page number, place, how many pages show]]. A page seen only once or twice,
    or in less than a tenth of the searches, does not count as the best one. */
function se_best(array $pairs, array $no): array {
  $by = []; foreach ($pairs as [$u, $q, $c, $i, $p]) if (($n = $no[se_url($u) ?: $u] ?? -1) >= 0) { $x = $by[$q][$n] ?? [0, 0.0]; $by[$q][$n] = [$x[0] + $i, $x[1] + $p * $i]; }
  $o = [];
  foreach ($by as $q => $l) {
    $all = array_sum(array_column($l, 0)); $ok = array_filter($l, fn($x) => $x[0] >= max(3, 0.1 * $all)); if (!$ok) { arsort($l); $ok = array_slice($l, 0, 1, true); }
    uasort($ok, fn($a, $b) => $a[1] / $a[0] <=> $b[1] / $b[0]); $n = array_key_first($ok); $o[$q] = [$n, round($ok[$n][1] / $ok[$n][0], 1), count($l), count($ok)];
  }
  return $o;
}
/** Rows of [keyword, now [clicks, seen, place], before [..], his best page, how many pages show, Google's average of all his pages, how many of his pages really show].
    The place of a keyword is everywhere the place of his best page for exactly these words. */
function se_kw(array $now, array $was, array $pairs, array $pairs0, array $no): array {
  $a = se_sum($now); $b = se_sum($was); $x = se_best($pairs, $no); $y = se_best($pairs0, $no); $o = [];
  uasort($a, fn($p, $q) => $q[1] <=> $p[1]);
  foreach (array_slice($a, 0, 2000, true) as $q => $v) {
    $avg = $v[2]; $z = $b[$q] ?? null; if (isset($x[$q])) $v[2] = $x[$q][1]; if ($z && isset($y[$q])) $z[2] = $y[$q][1];
    $o[] = [(string) $q, $v, $z, $x[$q][0] ?? -1, $x[$q][2] ?? 0, $avg, $x[$q][3] ?? 0];
  }
  return $o;
}
function se_name(array $f): string {
  if ($f['u'] === 'https://' . SE_HOST . '/') return 'Home page';
  $n = trim((string) ($f['title'] ?? '')); if ($n === '') $n = trim((string) ($f['name'] ?? ''));
  $n = trim(preg_split('/\s+[|–—]\s+/u', $n)[0] ?? $n);
  return $n !== '' ? $n : (string) parse_url($f['u'], PHP_URL_PATH);
}
/** The search a page was made for: [keyword, 'ok' | 'none' (not made for a search) | 'unclear']. From the site's plan, else from what the page says itself. */
function se_main(array $f): array {
  $path = (string) parse_url($f['u'], PHP_URL_PATH); $t = trim(preg_split('/\s+\|\s+/u', (string) ($f['title'] ?? ''))[0] ?? '');
  if (($f['key'] ?? '') !== '') return [mb_strtolower($f['key']), 'ok'];
  if (isset(SE_PLAN[$path])) {
    $k = SE_PLAN[$path]; if ($k === '') return ['', 'none'];
    return [stripos($t, 'Brampton') !== false && !str_contains($k, 'brampton') ? "$k brampton" : $k, 'ok'];       // the title aims at Brampton, so the search does too
  }
  $shop = str_starts_with($path, '/shop/'); $product = str_contains($t, '(FPE');
  $k = trim(preg_replace(['/\s*\(.*$/u', '/\s+[–—-]\s+.*$/u', '/\s+with Installation$/i', '/\s+Services?$/i', '/\s+(Canada|Ontario)$/i'], '', $t));
  if ($k === '' || str_ends_with($k, '?') || str_word_count($k) > 9 || ($shop && !$product && (str_contains($k, '&') || in_array($k, ['Bathroom', 'Kitchen'], true)))) return ['', 'unclear'];
  if ($shop) return [mb_strtolower($k), 'ok'];
  // Title and main heading must speak of the same thing
  $w = fn($x) => array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($x)), fn($y) => mb_strlen($y) > 3 && !in_array($y, ['brampton', 'services', 'installation'], true));
  return array_intersect(array_map(fn($y) => rtrim($y, 's'), $w($k)), array_map(fn($y) => rtrim($y, 's'), $w((string) ($f['name'] ?? '')))) ? [mb_strtolower($k), 'ok'] : ['', 'unclear'];
}
function se_finish(array $w): void {
  $ok = $w['google']['state'] === 'ok'; $r = ['v' => SE_VERSION, 'made' => time(), 'at' => date('M j, Y, g:i A'), 'google' => $w['google']];
  // Totals and the weekly line come from the days
  if ($ok) {
    $sum = function (int $from, int $to) use ($w): array {
      $c = $i = 0; $p = 0.0; $a = date('Y-m-d', strtotime($w['last'] . " $from days")); $b = date('Y-m-d', strtotime($w['last'] . " $to days"));
      foreach ($w['days'] as [$d, $dc, $di, $dp]) if ($d >= $a && $d <= $b) { $c += $dc; $i += $di; $p += $dp * $di; }
      return ['from' => $a, 'to' => $b, 'c' => $c, 'i' => $i, 'p' => $i ? round($p / $i, 1) : 0];
    };
    $r['total'] = ['w' => $sum(-6, 0), 'pw' => $sum(-13, -7), 'm' => $sum(-27, 0), 'pm' => $sum(-55, -28)];
    $from = date('Y-m-d', strtotime($w['last'] . ' -55 days')); $r['days'] = array_values(array_map(fn($d) => [$d[0], $d[1], $d[2]], array_filter($w['days'], fn($d) => $d[0] >= $from)));
    $first = min(array_column($w['days'], 0)); $r['trend'] = [];
    for ($n = 15; $n >= 0; $n--) { $s = $sum(-6 - 7 * $n, -7 * $n); if ($s['from'] >= $first) $r['trend'][] = $s; }
  }
  // Pages: the sitemap, plus old addresses that still show on Google
  $S = []; foreach (['w', 'pw', 'm', 'pm'] as $p) $S[$p] = se_sum($w['q']["p-$p"] ?? [], true);
  $pages = $w['facts']; $no = []; foreach ($pages as $n => $f) $no[$f['u']] = $n;
  foreach ($S['m'] as $u => $v) if (!isset($no[$u])) { $no[$u] = count($pages); $pages[] = ['u' => $u, 'extra' => true]; }
  $in = []; foreach ($w['facts'] as $f) foreach ($f['links'] ?? [] as $l) $in[$l][] = $f['u'];
  $same = ['title' => [], 'desc' => []]; foreach ($w['facts'] as $f) foreach ($same as $k => $_) if (($f[$k] ?? '') !== '') $same[$k][mb_strtolower($f[$k])][] = $f['u'];
  $r['pages'] = [];
  foreach ($pages as $f) {
    $u = $f['u']; $shop = str_starts_with($u, 'https://' . SE_HOST . '/shop/'); $bad = [];
    if (empty($f['extra'])) {
      if ($f['code'] !== 200) $bad[] = $f['code'] >= 300 && $f['code'] < 400 ? 'moved' : 'dead';
      else {
        if ($f['noindex']) $bad[] = 'hidden';
        if ($f['canon'] !== '' && $f['canon'] !== $u) $bad[] = 'canon';
        if ($f['title'] === '') $bad[] = 'notitle'; elseif (count($same['title'][mb_strtolower($f['title'])]) > 1) $bad[] = 'sametitle'; elseif (mb_strlen(preg_replace('/\s*[|–—-]\s*Fateh Plumbing.*$/u', '', $f['title'])) > 65) $bad[] = 'longtitle';
        if ($f['desc'] === '') $bad[] = 'nodesc'; elseif (count($same['desc'][mb_strtolower($f['desc'])]) > 1) $bad[] = 'samedesc';
        if ($f['h1'] === 0) $bad[] = 'noh1';
        if (!$shop && $f['words'] < 250 && !preg_match('#/(contact|book-online|privacy-policy|disclaimer|careers|calculators|blog|[a-z-]+-calculator)\.html$#', $u)) $bad[] = 'thin';
        if ($f['noalt'] > 0) $bad[] = 'noalt';
        if ($f['badld'] > 0) $bad[] = 'badld';
        if ($f['secs'] > 3) $bad[] = 'slow';
        if (!isset($in[$u]) && $u !== 'https://' . SE_HOST . '/') $bad[] = 'alone';
      }
    }
    $ix = $w['index'][$u] ?? null; $v = fn($p) => $S[$p][$u] ?? null;
    $r['pages'][] = ['u' => $u, 'n' => se_name($f), 'words' => $f['words'] ?? 0, 'shop' => $shop, 'extra' => !empty($f['extra']), 'main' => empty($f['extra']) && $f['code'] === 200 ? se_main($f) : ['', 'none'], 'on' => $ix[0] ?? null, 'why' => $ix[1] ?? '', 'seen' => $ix[2] ?? '', 'bad' => $bad,
      'w' => $v('w'), 'pw' => $v('pw'), 'm' => $v('m'), 'pm' => $v('pm')];
  }
  // Broken links: which page holds them
  $r['broken'] = [];
  foreach ($w['links'] as $l => $code) if ($code === 0 || $code >= 400) if ($code !== 401 && $code !== 403) $r['broken'][] = ['to' => $l, 'on' => array_slice($in[$l] ?? [], 0, 50)];
  // Keywords: [keyword, now [clicks, seen, place], before [..], best page]
  $r['kw'] = ['w' => [], 'm' => []]; $r['on'] = []; $old = [];
  foreach ($w['q']['pq-pm'] ?? [] as [$u, $q, $c, $i, $pos]) if (($n = $no[se_url($u) ?: $u] ?? -1) >= 0) $old["$n $q"] = [$c, $i, round($pos, 1)];
  foreach (['w' => 'pw', 'm' => 'pm'] as $p => $before) $r['kw'][$p] = se_kw($w['q']["q-$p"] ?? [], $w['q']["q-$before"] ?? [], $w['q']["pq-$p"] ?? [], $w['q']["pq-$before"] ?? [], $no);
  foreach ($w['q']['pq-m'] ?? [] as [$u, $q, $c, $i, $pos]) { $n = $no[se_url($u) ?: $u] ?? -1; $r['on'][] = [$n, $q, $c, $i, round($pos, 1), $old["$n $q"] ?? null]; }
  usort($r['on'], fn($x, $y) => $y[3] <=> $x[3]); $r['pairs'] = count($r['on']); $r['on'] = array_slice($r['on'], 0, 12000);
  try { $r['reviews'] = se_reviews(); } catch (Throwable $e) { $r['reviews'] = null; se_log('ERROR reviews: ' . $e->getMessage()); }
  $map = array_filter($r['pages'], fn($p) => !$p['extra']); $known = array_filter($map, fn($p) => $p['on'] !== null);
  $r['site'] = ['pages' => count($map), 'on' => $known ? count(array_filter($known, fn($p) => $p['on'])) : null, 'asked' => count($known), 'open' => count(array_filter($map, fn($p) => !in_array('dead', $p['bad'], true))), 'links' => count($r['broken'])];
  $r['todo'] = se_todo($r);
  // The record: one line a week of what is on Google and which problems are open
  $mon = se_monday()->format('Y-m-d'); $h = array_values(array_filter(se_read('seo-history.json'), fn($x) => ($x['week'] ?? '') < $mon)); $prev = $h ? end($h) : null; $r['before'] = $prev;
  $path = fn($p) => (string) parse_url($p['u'], PHP_URL_PATH); $off = array_values(array_map($path, array_filter($map, fn($p) => $p['on'] === 0))); $why = $bad = [];
  foreach ($map as $p) { if ($p['on'] === 0) $why[$p['why']] = ($why[$p['why']] ?? 0) + 1; foreach ($p['bad'] as $b) $bad[$b] = ($bad[$b] ?? 0) + 1; }
  if ($r['broken']) $bad['broken'] = count($r['broken']);
  $x = ['week' => $mon, 'day' => date('Y-m-d'), 'pages' => $r['site']['pages'], 'on' => $r['site']['on'], 'why' => $why, 'bad' => $bad, 'off' => $off, 'in' => [], 'out' => []];
  if (isset($prev['off']) && $r['site']['on'] !== null) { $now = array_map($path, array_filter($map, fn($p) => $p['on'] === 1)); $x['in'] = array_values(array_intersect($prev['off'], $now)); $x['out'] = array_values(array_diff($off, $prev['off'])); }
  $h[] = $x; foreach ($h as $i => &$y) if ($i < count($h) - 3) unset($y['off']); unset($y);   // the full list of missing pages is only needed for the last weeks
  se_write('seo-history.json', array_slice($h, -156));
  se_write('seo-report.json', $r); se_log('report made, Search Console: ' . $r['google']['state']);
}
/** Where the clicks of one week came from: asked from Google when a week is opened, then kept. */
function se_week(string $from): array {
  $r = se_read('seo-report.json'); $t = null; foreach ($r['trend'] ?? [] as $x) if ($x['from'] === $from) $t = $x;
  if (!$t || ($r['google']['state'] ?? '') !== 'ok') throw new RuntimeException('This week is not in the report.');
  $f = "seo-week-$from.json"; if ($c = se_read($f)) return $c;
  $b = [date('Y-m-d', strtotime("$from -7 days")), date('Y-m-d', strtotime("$from -1 day"))]; $site = $r['google']['site']; $no = [];
  foreach ($r['pages'] as $n => $p) $no[$p['u']] = $n;
  $get = fn($d) => [se_query($site, $t['from'], $t['to'], $d), se_query($site, $b[0], $b[1], $d)];
  [$q, $q0] = $get(['query']); [$p, $p0] = $get(['page']); [$x, $x0] = $get(['page', 'query']); $p = se_sum($p, true); $p0 = se_sum($p0, true);
  $o = ['total' => $t, 'kw' => se_kw($q, $q0, $x, $x0, $no), 'pages' => []];
  foreach ($p as $k => $v) $o['pages'][] = [$k, $v, $p0[$k] ?? null];
  foreach (glob(se_dir() . '/seo-week-*.json') ?: [] as $old) if (filemtime($old) < time() - 8 * 86400) @unlink($old);
  se_write($f, $o); return $o;
}
/** Stars and number of Google reviews, from the owner's own daily tracker. */
function se_reviews(): ?array {
  if (bk_mock()) return ['count' => 196, 'stars' => 4.8, 'week' => 3, 'pending' => 1];
  $get = fn($range) => bk_api('GET', 'https://sheets.googleapis.com/v4/spreadsheets/' . SE_REVIEWS_SHEET . '/values/' . rawurlencode($range))['values'] ?? [];
  $o = ['count' => 0, 'stars' => 0, 'week' => 0, 'pending' => 0];
  foreach ($get('Dashboard!A1:B12') as $x) { $k = strtolower(trim($x[0] ?? '')); $v = $x[1] ?? '';
    if ($k === 'active reviews') $o['count'] = (int) $v; if (str_starts_with($k, 'average stars')) $o['stars'] = round((float) $v, 1); if (str_starts_with($k, 'low-star follow-ups')) $o['pending'] = (int) $v; }
  $from = date('Y-m-d', time() - 7 * 86400);
  foreach ($get('Reviews!E2:H3000') as $x) if (strtolower(trim($x[3] ?? '')) === 'active' && substr((string) ($x[0] ?? ''), 0, 10) >= $from) $o['week']++;
  return $o['count'] ? $o : null;
}
/** What to do first: plain rules on the figures above, most urgent first. Each: [kind, title, why, what to do, page numbers]. */
function se_todo(array $r): array {
  $t = []; $P = $r['pages']; $add = function (int $rank, string $kind, string $title, string $do, array $pages = []) use (&$t) { $t[] = ['rank' => $rank, 'kind' => $kind, 'title' => $title, 'do' => $do, 'pages' => array_values($pages)]; };
  $with = fn(string $b) => array_keys(array_filter($P, fn($p) => in_array($b, $p['bad'], true)));
  $n = fn(array $a, string $one, string $many) => count($a) . ' ' . (count($a) === 1 ? $one : $many);
  $short = fn(string $s) => mb_strlen($s) > 60 ? rtrim(mb_substr($s, 0, 58)) . '…' : $s;
  if ($a = $with('dead')) $add(1, 'dead', $n($a, 'page does not open', 'pages do not open'), 'Visitors see an error there. Ask Claude to repair ' . (count($a) === 1 ? 'it.' : 'them.'), $a);
  if ($a = $with('hidden')) $add(2, 'hidden', $n($a, 'page is hidden from Google', 'pages are hidden from Google'), 'The page itself tells Google to stay away. Ask Claude to remove that.', $a);
  if ($r['broken']) $add(3, 'broken', $n($r['broken'], 'link goes nowhere', 'links go nowhere'), 'A visitor who taps it sees an error. The list is under Website check.');
  $drop = []; $near = []; $skip = [];
  foreach ($r['kw']['m'] as [$q, $v, $b, $pg]) {
    [$c, $i, $pos] = $v; $pos = (int) round($pos); $was = $b ? (int) round($b[2]) : 0;
    if (preg_match('/fateh/i', $q)) continue;                                        // his own name
    if ($b && $was <= 20 && $pos - $was >= 4 && min($i, $b[1]) >= 15) $drop[] = [$q, $was, $pos, $pg, $i];
    elseif ($pos >= 11 && $pos <= 20 && $i >= 20) $near[] = [$q, $was, $pos, $pg, $i];
    elseif ($pos <= 10 && $i >= 80 && $c / $i < 0.01) $skip[] = [$q, $was, $pos, $pg, $i];
  }
  foreach (array_slice($drop, 0, 2) as [$q, $was, $pos, $pg]) $add(4, 'drop', "“{$q}” went down, from place $was to $pos", 'Look at the page that shows for it. Fresh text and photos usually help.', $pg >= 0 ? [$pg] : []);
  foreach (array_slice($near, 0, 2) as [$q, $was, $pos, $pg, $i]) $add(5, 'near', "“{$q}” is almost on page 1 (place $pos)", "People saw you $i times for it this month. Add more about it on the page, and link to that page from others.", $pg >= 0 ? [$pg] : []);
  foreach (array_slice($skip, 0, 1) as [$q, $was, $pos, $pg, $i]) $add(6, 'skip', "“{$q}”: seen $i times, almost nobody tapped", "You are on page 1 (place $pos). A clearer page title gets more taps.", $pg >= 0 ? [$pg] : []);
  $off = array_keys(array_filter($P, fn($p) => $p['on'] === 0 && !$p['shop'])); $offShop = array_keys(array_filter($P, fn($p) => $p['on'] === 0 && $p['shop']));
  if ($off) $add(4, 'off', $n($off, 'service or blog page is not on Google', 'service or blog pages are not on Google'), 'Nobody can find them in a search yet. Tap to see why for each page.', $off);
  if ($a = $with('notitle')) $add(5, 'notitle', $n($a, 'page has no title', 'pages have no title'), 'Google shows the title as the blue line. Ask Claude to write it.', $a);
  if ($a = $with('sametitle')) $add(7, 'sametitle', $n($a, 'page shares its title', 'pages share the same title'), 'Google can not tell them apart. Each page needs its own title.', $a);
  if ($a = $with('nodesc')) $add(7, 'nodesc', $n($a, 'page has no description', 'pages have no description'), 'The description is the grey text under the title on Google. Ask Claude to write it.', $a);
  if ($offShop) $add(8, 'offshop', $n($offShop, 'shop page is not on Google', 'shop pages are not on Google'), 'Normal for new products. It takes Google some weeks.', $offShop);
  if ($a = $with('thin')) $add(8, 'thin', $n($a, 'page has very little text', 'pages have very little text'), 'Google likes pages that explain the job well. Add more useful text.', $a);
  usort($t, fn($a, $b) => $a['rank'] <=> $b['rank']);
  return $t;
}

// ---------------- The Monday email ----------------
/** Days with far more clicks (1) or views (2) than usual: they say little about how the website really does. [day => usual number]. */
function se_odd(array $days, int $n): array {
  $v = array_column($days, $n); if (count($v) < 28) return [];
  sort($v); $mid = $v[intdiv(count($v), 2)]; $top = max($n === 1 ? 10 : 100, 4 * $mid); $o = [];
  foreach ($days as $d) if ($d[$n] >= $top) $o[$d[0]] = $mid;
  return $o;
}
/** What the figures say: [1 up | 0 | -1 down, sentence, note about unusual days]. $p = 'w' (week) or 'm' (4 weeks). */
function se_verdict(array $r, string $p): array {
  $now = $r['total'][$p]; $was = $r['total']["p$p"]; $days = $r['days'] ?? []; $note = '';
  // Unusual days count as an ordinary day here; the numbers on the page stay as Google gives them
  $fair = function (array $t, int $n) use ($days): array {
    $x = $t[$n === 1 ? 'c' : 'i']; $hit = [];
    foreach (se_odd($days, $n) as $day => $usual) if ($day >= $t['from'] && $day <= $t['to']) foreach ($days as $d) if ($d[0] === $day) { $x -= $d[$n] - $usual; $hit[$day] = $d[$n]; }
    return [$x, $hit];
  };
  [$c, $h1] = $fair($now, 1); [$c0, $h0] = $fair($was, 1); [$i] = $fair($now, 2); [$i0] = $fair($was, 2);
  $d = $c - $c0; $e = $i - $i0;
  $click = abs($d) < max(2, 0.05 * $c0) ? 0 : (abs($d) < 1.6 * sqrt(max(1, $c + $c0)) ? 1 : 2) * ($d > 0 ? 1 : -1);   // small numbers jump by themselves: that is "a little"
  $view = abs($e) < max(50, 0.1 * $i0) ? 0 : ($e > 0 ? 1 : -1);
  if ($click === 2) $out = [1, 'Your website went up'];
  elseif ($click === -2) $out = $view > 0 ? [0, 'Seen more, but fewer clicks'] : [-1, 'Your website went down'];
  elseif ($view > 0) $out = $click < 0 ? [0, 'Seen more, clicks a little lower'] : [1, 'More people are seeing your website'];
  elseif ($view < 0) $out = $click > 0 ? [0, 'Seen less, clicks a little higher'] : [-1, 'Fewer people are seeing your website'];
  else $out = [0, $click > 0 ? 'A little higher than before' : ($click < 0 ? 'A little lower than before' : 'About the same as before')];
  if ($h = $h1 + $h0) {
    ksort($h); $k = array_keys($h); $f = fn($x) => date('M j', strtotime($x)); $run = count($k) > 1 && strtotime(end($k)) - strtotime($k[0]) <= (count($k) + 1) * 86400;
    $when = count($k) === 1 ? $f($k[0]) : ($run ? $f($k[0]) . ' to ' . $f(end($k)) : implode(', ', array_map($f, array_slice($k, 0, -1))) . ' and ' . $f(end($k)));
    $note = "$when had far more clicks than usual (" . array_sum($h) . " in " . (count($h) === 1 ? '1 day' : count($h) . ' days') . "). Without that extra: about $c clicks now, about $c0 before.";
  }
  return [...$out, $note];
}
/** The keyword that moved most, among those really searched: [keyword, was, now] or null. */
function se_mover(array $r, int $dir): ?array {
  $best = null; $score = 0;
  foreach ($r['kw']['w'] ?? [] as [$q, $v, $b]) {
    if (!$b || min($v[1], $b[1]) < 5) continue;
    $was = (int) round($b[2]); $now = (int) round($v[2]); $d = ($was - $now) * $dir;
    if ($d >= 1 && min($was, $now) <= 30 && ($s = $d * sqrt($v[1])) > $score) { $score = $s; $best = [$q, $was, $now]; }
  }
  return $best;
}
function se_mail(array $r): array {
  $e = fn($x) => htmlspecialchars((string) $x, ENT_QUOTES, 'UTF-8'); $d = fn($x) => date('M j', strtotime($x));
  if (($r['google']['state'] ?? '') !== 'ok') {
    $s = "This week's Google numbers could not be read. Please open the page to see why.";
    return ['subject' => 'Website report: numbers missing this week', 'text' => "$s\n\n" . SE_PAGE . "\n", 'html' => '<div style="font-family:Arial,sans-serif;font-size:16px;">' . $e($s) . '<br><br><a href="' . SE_PAGE . '">Open the report</a></div>'];
  }
  $n = $r['total']['w']; $b = $r['total']['pw']; [$sign, $say, $note] = se_verdict($r, 'w');
  $more = fn($x, $y) => $x === $y ? 'same as the week before' : number_format(abs($x - $y)) . ($x > $y ? ' more' : ' less') . ' than the week before';
  $rows = [['Clicks from Google', number_format($n['c']), $more($n['c'], $b['c'])], ['Times seen on Google', number_format($n['i']), $more($n['i'], $b['i'])]];
  if ($m = se_mover($r, 1)) $rows[] = ['Went up', "“{$m[0]}”", "place {$m[1]} to {$m[2]}"];
  if ($m = se_mover($r, -1)) $rows[] = ['Went down', "“{$m[0]}”", "place {$m[1]} to {$m[2]}"];
  $col = $sign > 0 ? '#1b7f3b' : ($sign < 0 ? '#b3261e' : '#1f4f9c'); $bg = $sign > 0 ? '#e9f7ee' : ($sign < 0 ? '#fdeeec' : '#eaf1fc'); $ar = $sign > 0 ? '▲' : ($sign < 0 ? '▼' : '●');
  $text = "$say (" . $d($n['from']) . ' to ' . $d($n['to']) . ").\n" . ($note ? "$note\n" : '') . "\n"; $html = '';
  foreach ($rows as [$a, $v, $x]) { $text .= "$a: $v, $x\n";
    $html .= '<div style="padding:12px 2px;border-bottom:1px solid #e6e9ef;"><div style="color:#5b6472;font-size:14px;">' . $e($a) . '</div><div style="font-size:18px;color:#16233b;"><b>' . $e($v) . '</b> <span style="color:#5b6472;font-size:14px;">' . $e($x) . '</span></div></div>'; }
  return ['subject' => "Website this week: " . lcfirst($say) . ($sign ? " $ar" : ''), 'text' => $text . "\nOpen the full report: " . SE_PAGE . "\n",
    'html' => '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;padding:8px;"><div style="background:' . $bg . ';border-radius:12px;padding:18px;"><div style="font-size:21px;font-weight:bold;color:' . $col . ';">' . $ar . ' ' . $e($say) . '</div><div style="color:#44506a;font-size:14px;margin-top:4px;">'
      . $d($n['from']) . ' to ' . $d($n['to']) . '</div>' . ($note ? '<div style="color:#44506a;font-size:14px;margin-top:6px;">' . $e($note) . '</div>' : '') . '</div>' . $html . '<div style="text-align:center;margin:20px 0 6px;"><a href="' . SE_PAGE . '" style="background:#1f4f9c;color:#fff;text-decoration:none;font-weight:bold;font-size:16px;padding:13px 26px;border-radius:10px;display:inline-block;">Open the full report</a></div></div>'];
}
/** The day the next Monday email goes out. */
function se_mail_next(): string { $m = se_monday(); return (se_settings()['mailed'] >= $m->format('Y-m-d') || time() > $m->modify('+1 day')->getTimestamp() ? $m->modify('+7 days') : $m)->format('l, F j'); }
/** Sends the Monday email if it is switched on and due. The week is written down as mailed BEFORE it goes out, so it never goes twice. */
function se_mail_due(): string {
  $s = se_settings(); $mon = se_monday(); $now = time(); $key = $mon->format('Y-m-d');
  if (!$s['mail_on']) return 'mail off';
  if ($s['mailed'] >= $key || $now > $mon->modify('+3 days')->getTimestamp()) return 'nothing due';
  if ($now < $mon->setTime(SE_MAIL_HOUR, 0)->getTimestamp()) return 'too early';
  $r = se_read('seo-report.json');
  if (!$r || $r['made'] < $mon->getTimestamp()) return 'report not ready';
  if ($r['google']['state'] !== 'ok' && $now < $mon->setTime(11, 0)->getTimestamp()) return 'report not ready';   // later tries may still get the numbers
  return se_locked('settings', function () use ($key, $r) {
    $s = se_settings(); if ($s['mailed'] >= $key) return 'nothing due';
    $was = $s['mailed']; $s['mailed'] = $key; se_write('seo-settings.json', $s); $m = se_mail($r);
    if (bk_mail(BK_NOTIFY_TO, $m['subject'], $m['text'], [], null, $m['html'])) { se_log('Monday email: taken by the mail server'); return 'mailed'; }
    $s['mailed'] = $was; se_write('seo-settings.json', $s); se_log('ERROR Monday email: not taken by the mail server');
    return 'mail server did not take it';
  });
}

/** One look at the real email, sent once to the owner's own address, with a few figures to check under it. Goes out again only when SE_TEST changes. */
const SE_TEST = '2026-12-28b';
function se_test(): string {
  $r = se_read('seo-report.json'); if (SE_TEST === '' || ($r['google']['state'] ?? '') !== 'ok' || ($r['v'] ?? 1) < SE_VERSION) return '';
  return se_locked('settings', function () use ($r) {
    $s = se_settings(); if (($s['test'] ?? '') === SE_TEST) return '';
    $s['test'] = SE_TEST; se_write('seo-settings.json', $s); $m = se_mail($r); $o = []; $n = fn($i) => $i >= 0 ? (string) parse_url($r['pages'][$i]['u'], PHP_URL_PATH) : '-';
    foreach (['w', 'm'] as $p) $o[] = "$p: " . implode(' / ', array_slice(se_verdict($r, $p), 1)) . ' ' . json_encode([$r['total'][$p], $r['total']["p$p"]]);
    $o[] = 'days ' . implode(' ', array_map(fn($d) => substr($d[0], 5) . '=' . $d[1], $r['days']));
    $o[] = 'asked ' . $r['site']['asked'] . ' on ' . $r['site']['on'] . ' of ' . $r['site']['pages'];
    $w = []; foreach ($r['pages'] as $p) if (!$p['extra']) { $k = ($p['shop'] ? 'shop' : 'main') . ' ' . ($p['on'] === null ? 'no answer' : $p['why']); $w[$k][] = $p; }
    foreach ($w as $k => $l) $o[] = count($l) . " $k" . (str_starts_with($k, 'main') && !$l[0]['on'] ? ': ' . implode(' ', array_map(fn($p) => parse_url($p['u'], PHP_URL_PATH) . '(' . $p['seen'] . ',' . ($p['m'][1] ?? 0) . ')', $l)) : '');
    $sum = array_fill_keys(array_keys($r['pages']), 0); foreach ($r['on'] as $x) if ($x[0] >= 0) $sum[$x[0]] += $x[2];
    $o[] = 'pairs ' . $r['pairs'] . ' kept ' . count($r['on']) . ', page clicks (known by keyword): '; foreach ($r['pages'] as $i => $p) if (($p['m'][0] ?? 0) > 0) $o[] = '  ' . $n($i) . ' ' . $p['m'][0] . " ({$sum[$i]})";
    $norm = function ($k) { $w = array_filter(preg_split('/\W+/', $k), fn($x) => $x !== '' && !in_array($x, ['in', 'the', 'a', 'for', 'of', 'and', 'on', 'ontario'], true)); $w = array_map(fn($x) => strlen($x) > 3 ? rtrim($x, 's') : $x, $w); sort($w); return implode(' ', $w); };
    foreach ($s['keywords'] as $k) { $o[] = "KEY $k"; foreach (['w', 'm'] as $p) foreach ($r['kw'][$p] as $x) if ($norm($x[0]) === $norm($k)) $o[] = "  $p '$x[0]' " . json_encode(array_slice($x, 1, 2)) . ' best ' . $n($x[3]) . " of $x[4], average $x[5]"; foreach ($r['on'] as $x) if ($norm($x[1]) === $norm($k)) $o[] = "    m '$x[1]' " . $n($x[0]) . " seen $x[3] clicks $x[2] place $x[4]"; }
    $o[] = 'todo: '  . implode(' | ', array_column($r['todo'], 'title')); $o[] = 'two or more own pages: ' . count(array_filter($r['kw']['m'], fn($x) => $x[6] > 1)) . ' of ' . count($r['kw']['m']) . ', page 1: ' . count(array_filter($r['kw']['m'], fn($x) => round($x[1][2]) <= 10)); $c = []; foreach ($r['pages'] as $p) $c[$p['main'][1]] = ($c[$p['main'][1]] ?? 0) + 1; $o[] = 'main ' . json_encode($c);
    foreach ($r['trend'] as $t) if ($t['from'] <= '2026-11-03' && $t['to'] >= '2026-11-03') { $k = se_week($t['from']); usort($k['pages'], fn($a, $b) => $b[1][0] <=> $a[1][0]); usort($k['kw'], fn($a, $b) => $b[1][0] <=> $a[1][0]);
      $o[] = $t['from'] . ' pages ' . implode(' ', array_map(fn($x) => parse_url($x[0], PHP_URL_PATH) . '=' . $x[1][0], array_slice($k['pages'], 0, 12))) . ' keywords ' . implode(', ', array_map(fn($x) => $x[0] . '=' . $x[1][0], array_slice($k['kw'], 0, 8))); }
    foreach (['device', 'query'] as $q) { $v = se_query($r['google']['site'], '2026-11-02', '2026-11-05', [$q]); usort($v, fn($a, $b) => $b[1] <=> $a[1]); $o[] = "Nov 2-5 $q " . implode(', ', array_map(fn($x) => "$x[0]=$x[1]", array_slice($v, 0, 8))); }
    $t = implode("\n", $o);
    return bk_mail(BK_NOTIFY_TO, 'TEST 2: ' . $m['subject'], $m['text'] . "\n\nFigures for checking:\n$t", [], null, $m['html'] . '<hr><p style="font:13px Arial;color:#666;">Figures for checking (only in this test):</p><pre style="font-size:11px;color:#666;white-space:pre-wrap;">' . htmlspecialchars($t) . '</pre>') ? 'test mailed' : 'test not taken';
  }) ?? '';
}
