<?php
// Shared code for the shop admin panel (/shop/admin/). No secrets in this file.
// Login: password + 6-digit code emailed to the business inbox. Password hash and logs live in
// booking-private/ (outside the website folders), next to the Google service account key.

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }

require_once dirname(__DIR__) . '/api/_shop.php';

const ADM_URL          = 'https://fatehplumelec.com/shop/admin/';
const ADM_EMAIL        = BK_NOTIFY_TO;      // login codes and setup links go here only
const ADM_IDLE_SECONDS = 8 * 3600;          // logged out after 8 hours without use
const ADM_MAX_FAILS    = 5;                 // wrong passwords / codes per IP ...
const ADM_FAIL_WINDOW  = 15 * 60;           // ... in 15 minutes = locked for 15 minutes
const ADM_SQUARE_PCT   = 0.028;             // Square online fee 2.8% + 30¢
const ADM_SQUARE_FIXED = 0.30;

/** booking-private folder (where service-account.json is). */
function adm_dir(): ?string {
  foreach (bk_key_paths() as $p) if (@is_readable($p)) return dirname($p);
  return null;
}
function adm_read(string $name): array {
  $d = adm_dir();
  if (!$d || !@is_readable("$d/$name")) return [];
  return (array) json_decode((string) file_get_contents("$d/$name"), true);
}
function adm_write(string $name, ?array $data): bool {
  $d = adm_dir();
  if (!$d) return false;
  if ($data === null) { @unlink("$d/$name"); return true; }
  $ok = @file_put_contents("$d/$name", json_encode($data, JSON_PRETTY_PRINT), LOCK_EX) !== false;
  @chmod("$d/$name", 0600);
  return $ok;
}
function adm_log(string $what): void {
  $d = adm_dir();
  if ($d) @file_put_contents("$d/shop-admin-log.txt", date('Y-m-d H:i:s') . ' ' . bk_client_ip() . ' ' . $what . "\n", FILE_APPEND | LOCK_EX);
}
function adm_configured(): bool { return !empty(adm_read('shop-admin.json')['password_hash']); }

function adm_session(): void {
  if (session_status() === PHP_SESSION_ACTIVE) return;
  session_name('fpe_shop_admin');
  session_set_cookie_params(['lifetime' => 0, 'path' => '/shop/admin/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
  session_start();
}
function adm_logged_in(): bool {
  adm_session();
  if (empty($_SESSION['ok'])) return false;
  if (($_SESSION['seen'] ?? 0) < time() - ADM_IDLE_SECONDS) { $_SESSION = []; return false; }
  $_SESSION['seen'] = time();
  return true;
}

// ---- Lockout (per IP) ----
function adm_fail_file(): string { return sys_get_temp_dir() . '/shop_admin_fail_' . md5(bk_client_ip()) . '.json'; }
function adm_fails(): array {
  $now = time();
  return array_values(array_filter((array) json_decode((string) @file_get_contents(adm_fail_file()), true), fn($t) => $t > $now - ADM_FAIL_WINDOW));
}
function adm_locked(): bool { return count(adm_fails()) >= ADM_MAX_FAILS; }
function adm_fail(string $what): void {
  $f = adm_fails(); $f[] = time();
  @file_put_contents(adm_fail_file(), json_encode($f));
  adm_log("FAILED $what");
  if (count($f) === ADM_MAX_FAILS) bk_mail(ADM_EMAIL, 'Shop admin: login locked', "Too many wrong tries on the shop admin login from IP " . bk_client_ip() . ".\nIt is locked for 15 minutes. If this was not you, nothing else is needed – the panel stayed closed.");
}
function adm_clear_fails(): void { @unlink(adm_fail_file()); }

// ---- Google Sheet ----
function adm_sheet_url(string $path, array $q = []): string {
  return 'https://sheets.googleapis.com/v4/spreadsheets/' . SHOP_SHEET_ID . $path . ($q ? '?' . http_build_query($q) : '');
}
function adm_sheet_set(string $range, string $value): void {
  bk_api('PUT', adm_sheet_url('/values/' . rawurlencode($range), ['valueInputOption' => 'USER_ENTERED']), ['values' => [[$value]]]);
}
/** Website prices are cached for 5 minutes – clear it so a change shows right away. */
function adm_clear_cache(): void {
  @unlink(sys_get_temp_dir() . '/shop_catalog6_' . md5(SHOP_SHEET_ID) . '.json');
}
/** Optional: start the "Sync shop" GitHub job now instead of waiting up to 30 minutes.
 *  Works only if shop-admin.json has "github_token" (fine-grained token, Actions: read & write). */
function adm_trigger_sync(): bool {
  $t = adm_read('shop-admin.json')['github_token'] ?? '';
  if (!$t) return false;
  try {
    bk_http('POST', 'https://api.github.com/repos/callamrik-ctrl/Fateh-website-Astro/actions/workflows/shop-sync.yml/dispatches',
      json_encode(['ref' => 'main']), ['Authorization: Bearer ' . $t, 'Accept: application/vnd.github+json', 'User-Agent: fateh-shop-admin', 'Content-Type: application/json']);
    return true;
  } catch (Throwable $e) { error_log('[shop-admin] sync trigger: ' . $e->getMessage()); return false; }
}

// ---- Product sheet columns (found by header text, so moving columns is safe) ----
const ADM_FIELDS = [
  'show' => 'show on website', 'id' => 'product id', 'category' => 'category', 'name' => 'product name', 'brand' => 'brand',
  'model' => 'model', 'supplier_sku' => 'supplier sku', 'short' => 'short description', 'features' => 'key features',
  'finish' => 'finish', 'size' => 'size', 'cost' => 'supplier cost', 'hd' => 'home depot', 'price' => 'our product price',
  'install' => 'installation price', 'total' => 'total installed', 'profit' => 'profit on product', 'cheaper' => 'cheaper than',
  'folder' => 'photos folder', 'main' => 'main photo', 'warranty' => 'warranty', 'returns' => 'returns', 'hours' => 'install time',
  'link' => 'supplier product link', 'notes' => 'notes', 'type' => 'product type', 'feature' => 'main feature', 'sku' => 'our sku',
  'sale' => 'sale price', 'sale_ends' => 'sale ends', 'stock' => 'stock', 'golive' => 'go live on', 'variants' => 'colours', 'featured' => 'featured',
];
// Columns the panel adds at the end of the sheet the first time it saves a product.
const ADM_NEW_HEADERS = ['type' => 'Product type', 'feature' => 'Main feature', 'sku' => 'Our SKU (shown to customers)',
  'sale' => 'Sale price $ (optional)', 'sale_ends' => 'Sale ends (date)', 'stock' => 'Stock on hand (blank = pick up from supplier)',
  'golive' => 'Go live on (date, optional)', 'variants' => 'Colours / variants (set in admin panel)', 'featured' => 'Featured in top slider (Yes/No)'];
// Filled by the panel from the form (formula / link columns are left alone when editing).
const ADM_EDITABLE = ['show', 'category', 'name', 'brand', 'model', 'supplier_sku', 'short', 'features', 'finish', 'size', 'cost', 'hd',
  'price', 'install', 'warranty', 'returns', 'hours', 'link', 'notes', 'type', 'feature', 'sku', 'sale', 'sale_ends', 'stock', 'golive', 'variants', 'featured'];
const ADM_NUMBERS = ['cost', 'hd', 'price', 'install', 'hours', 'sale', 'stock'];

function adm_col_letter(int $i): string { $s = ''; for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; }

/** Reads the Products tab: ['head' => [...], 'col' => field => index|null, 'rows' => [[...]]] (rows without the header). */
function adm_products_sheet(): array {
  $r = bk_api('GET', adm_sheet_url('/values/' . rawurlencode('Products!A1:AZ600'), ['valueRenderOption' => 'UNFORMATTED_VALUE']));
  $rows = $r['values'] ?? [];
  $head = array_shift($rows) ?? [];
  $low = array_map(fn($h) => strtolower(trim((string) $h)), $head);
  $col = [];
  foreach (ADM_FIELDS as $k => $start) { $col[$k] = null; foreach ($low as $i => $h) if ($h !== '' && str_starts_with($h, $start)) { $col[$k] = $i; break; } }
  return ['head' => $head, 'col' => $col, 'rows' => $rows];
}
function adm_categories(): array {
  $r = bk_api('GET', adm_sheet_url('/values/' . rawurlencode('Categories!A1:G100')));
  $out = [];
  foreach ($r['values'] ?? [] as $i => $row) {
    if ($i === 0 || trim((string) ($row[0] ?? '')) === '') continue;
    $out[] = ['row' => $i + 1, 'name' => trim((string) $row[0]), 'dept' => trim((string) ($row[1] ?? '')),
              'show' => strtolower(trim((string) ($row[2] ?? 'yes'))) !== 'no', 'order' => (int) ($row[3] ?? 0),
              // Column G: base installation price for the category (blank = the default from Settings). New products start with it.
              'install' => shop_num($row[6] ?? null)];
  }
  return $out;
}
/** Text that starts like a formula is stored as plain text. */
function adm_cell($v, bool $number = false) {
  if ($number) { $n = shop_num($v); return $n === null ? '' : $n; }
  $v = trim(str_replace(["\r\n", "\r"], "\n", (string) $v));
  return ($v !== '' && strpbrk($v[0], '=+-@') !== false) ? "'" . $v : $v;
}
function adm_slugify(string $s): string { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(str_replace('&', ' ', $s))), '-'); }


// ---- Colours / variants ----
/** Short colour code for the SKU, e.g. Black → BLK. Unique inside one product. */
function adm_colour_code(string $colour, array $taken): string {
  $map = ['matte black' => 'MBK', 'black' => 'BLK', 'chrome' => 'CHR', 'brushed nickel' => 'BRN', 'nickel' => 'NKL', 'white' => 'WHT',
          'matte white' => 'MWH', 'gold' => 'GLD', 'brushed gold' => 'BGD', 'stainless' => 'SST', 'stainless steel' => 'SST', 'bronze' => 'BRZ',
          'oil rubbed bronze' => 'ORB', 'grey' => 'GRY', 'gray' => 'GRY', 'silver' => 'SLV', 'brass' => 'BRS', 'copper' => 'CPR'];
  $k = strtolower(trim($colour));
  $code = $map[$k] ?? (strtoupper(substr(preg_replace('/[^a-z]/i', '', $k), 0, 3)) ?: 'VAR');
  $c = $code; for ($n = 2; in_array($c, $taken, true); $n++) $c = substr($code, 0, 2) . $n;
  return $c;
}
/** Cleans the colours sent by the form and gives each a code + SKU (an SKU never changes once given). */
function adm_clean_variants(array $list, string $baseSku, array $old): array {
  $oldByCode = []; foreach ($old as $o) if (!empty($o['code'])) $oldByCode[$o['code']] = $o;
  $out = []; $taken = [];
  foreach (array_slice($list, 0, 12) as $v) {
    $colour = trim(mb_substr(strip_tags((string) ($v['colour'] ?? '')), 0, 40));
    $price = shop_num($v['price'] ?? null);
    if ($colour === '' || $price === null) continue;
    $code = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) ($v['code'] ?? '')));
    if ($code === '' || in_array($code, $taken, true)) $code = adm_colour_code($colour, $taken);
    $taken[] = $code;
    $out[] = ['code' => $code, 'colour' => $colour, 'model' => trim(mb_substr(strip_tags((string) ($v['model'] ?? '')), 0, 40)),
      'cost' => shop_num($v['cost'] ?? null), 'price' => $price,
      'sku' => $oldByCode[$code]['sku'] ?? ($baseSku . '-' . $code),
      'swatch' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($v['swatch'] ?? '')) ? $v['swatch'] : '#cbd5e1',
      // Photo of this colour: an admin-panel upload (s + 10 hex), a "Photo links" photo (u + 10 hex) or a Google Drive photo id
      'photo' => preg_match('/^(s[0-9a-f]{10}|u[0-9a-f]{10}|[A-Za-z0-9_-]{20,80})$/', (string) ($v['photo'] ?? '')) ? $v['photo'] : '',
      'show' => ($v['show'] ?? true) ? true : false];
  }
  return $out;
}

// ---- Fill the form from a product page link ----
/** Fetches a public web page (no local / private addresses), up to 3 MB. */
function adm_fetch_page(string $url): string {
  for ($hop = 0; $hop < 4; $hop++) {
    $u = parse_url($url);
    if (!in_array(strtolower($u['scheme'] ?? ''), ['http', 'https'], true) || empty($u['host'])) throw new RuntimeException('Use a full https:// link.');
    $ip = gethostbyname($u['host']);
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) throw new RuntimeException('That link is not allowed.');
    $ch = curl_init($url);
    $body = '';
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => false, CURLOPT_HEADER => false, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => false,
      CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_ENCODING => '',
      CURLOPT_RESOLVE => [$u['host'] . ':' . ($u['port'] ?? (($u['scheme'] === 'https') ? 443 : 80)) . ':' . $ip],
      CURLOPT_HTTPHEADER => ['User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36', 'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Accept-Language: en-CA,en;q=0.9'],
      CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body) { $body .= $chunk; return strlen($body) > 3000000 ? 0 : strlen($chunk); }]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    if ($code >= 300 && $code < 400 && $next) { $url = $next; continue; }
    if ($code >= 400 || $body === '') throw new RuntimeException($code === 403 ? 'That website blocks automatic reading. Fill the form by hand or ask Claude.' : "The page could not be opened (HTTP $code).");
    return $body;
  }
  throw new RuntimeException('Too many redirects.');
}
/** Product facts from the page's structured data (schema.org Product) and meta tags. */
function adm_page_facts(string $html): array {
  $f = ['name' => '', 'brand' => '', 'model' => '', 'description' => '', 'colour' => ''];
  if (preg_match_all('#<script[^>]+application/ld\+json[^>]*>(.*?)</script>#si', $html, $m)) {
    foreach ($m[1] as $json) {
      $d = json_decode(html_entity_decode(trim($json)), true);
      if (!is_array($d)) continue;
      $stack = [$d];
      while ($stack) {
        $x = array_pop($stack);
        if (!is_array($x)) continue;
        foreach ($x as $v) if (is_array($v)) $stack[] = $v;
        $type = (array) ($x['@type'] ?? []);
        if (!in_array('Product', $type, true)) continue;
        $f['name'] = $f['name'] ?: (string) ($x['name'] ?? '');
        $b = $x['brand'] ?? ''; $f['brand'] = $f['brand'] ?: (is_array($b) ? (string) ($b['name'] ?? '') : (string) $b);
        $f['model'] = $f['model'] ?: (string) ($x['model'] ?? $x['mpn'] ?? $x['sku'] ?? '');
        if (is_array($f['model'])) $f['model'] = '';
        $f['description'] = $f['description'] ?: strip_tags((string) ($x['description'] ?? ''));
        $f['colour'] = $f['colour'] ?: (is_string($x['color'] ?? null) ? $x['color'] : '');
      }
    }
  }
  $meta = function ($p) use ($html) { return preg_match('#<meta[^>]+(?:property|name)=["\']' . $p . '["\'][^>]+content=["\']([^"\']*)#i', $html, $mm) ? html_entity_decode($mm[1]) : ''; };
  $f['name'] = $f['name'] ?: $meta('og:title');
  $f['description'] = $f['description'] ?: ($meta('og:description') ?: $meta('description'));
  return array_map(fn($v) => trim(preg_replace('/\s+/', ' ', html_entity_decode((string) $v))), $f);
}
/** Visible text of the page (for the AI), trimmed. */
function adm_page_text(string $html): string {
  $html = preg_replace('#<(script|style|noscript|svg|header|footer|nav)[^>]*>.*?</\1>#si', ' ', $html);
  return mb_substr(trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html))))), 0, 14000);
}
/** Optional: rewrites the facts in the shop's own words with Claude. Needs booking-private/anthropic.json {"api_key": "..."}. */
function adm_ai_fill(array $facts, string $text, string $imgB64 = '', string $imgType = 'image/jpeg'): ?array {
  $key = adm_read('anthropic.json')['api_key'] ?? '';
  if (!$key) return null;
  $prompt = "You fill a product form for Fateh Plumbing & Electric, a licensed plumbing and electrical company in Brampton, Ontario that sells products WITH professional installation across the GTA.\n"
    . "From the supplier page below, return ONLY a JSON object with these keys: type (short product type, e.g. \"Kitchen Faucet\"), brand (ONLY a well-known manufacturer such as Delta, Moen, Pfister, American Standard, Kohler, Grohe, TOTO, InSinkErator, Leviton, Lutron – NEVER a store, supplier, distributor or online-seller name such as AAR, Home Depot, Canadian Tire, Amazon or small Amazon-only brands; otherwise \"\"), model (only when brand is filled, else \"\"), feature (main size/material in a few words, e.g. \"60 in, Acrylic\"), "
    . "short (2-3 sentences in our own words – do not copy the supplier's sentences – plain Canadian English, may mention professional installation in Brampton & the GTA), "
    . "features (array of up to 6 short key features), size, finish, warranty. Use \"\" for anything the page does not state. Never invent numbers. The text may be a whole copied web page (menus, ads, other products, reviews): find the ONE main product and ignore the rest.\n\n"
    . "Structured data: " . json_encode($facts) . "\n\nPage text:\n" . $text
    . ($imgB64 !== '' ? "\n\nA screenshot of the product page is attached – read the product details from it." : '');
  $content = $imgB64 !== '' ? [['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $imgType, 'data' => $imgB64]], ['type' => 'text', 'text' => $prompt]] : $prompt;
  $ch = curl_init('https://api.anthropic.com/v1/messages');
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90,
    CURLOPT_HTTPHEADER => ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01', 'content-type: application/json'],
    CURLOPT_POSTFIELDS => json_encode(['model' => 'claude-haiku-5-5', 'max_tokens' => 3000, 'messages' => [['role' => 'user', 'content' => $content]]], JSON_INVALID_UTF8_SUBSTITUTE)]);
  $raw = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $cerr = curl_error($ch); curl_close($ch);
  $r = json_decode((string) $raw, true);
  if ($code !== 200) {
    $GLOBALS['ADM_AI_ERR'] = 'Claude: ' . ($r['error']['message'] ?? ($cerr ?: "HTTP $code"));
    error_log('[shop-admin] ai: ' . $GLOBALS['ADM_AI_ERR']);
    return null;
  }
  $out = '';
  foreach ((array) ($r['content'] ?? []) as $blk) if (($blk['type'] ?? '') === 'text') $out .= (string) ($blk['text'] ?? '');
  $out = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($out));
  if (preg_match('/\{.*\}/s', $out, $m)) { $j = json_decode($m[0], true); if (is_array($j)) return $j; }
  $GLOBALS['ADM_AI_ERR'] = 'Claude did not return product details (' . ($r['stop_reason'] ?? '?') . '): ' . mb_substr(preg_replace('/\s+/', ' ', $out), 0, 160);
  error_log('[shop-admin] ai reply: ' . mb_substr($out, 0, 2000));
  return null;
}

/** Makes sure a tab has at least $cols columns (Google Sheets refuses writes past the grid edge). */
function adm_ensure_cols(string $title, int $cols): void {
  $meta = bk_api('GET', adm_sheet_url('', ['fields' => 'sheets.properties(sheetId,title,gridProperties.columnCount)']));
  foreach ($meta['sheets'] ?? [] as $sh) {
    $p = $sh['properties'] ?? [];
    if (($p['title'] ?? '') !== $title) continue;
    $have = (int) ($p['gridProperties']['columnCount'] ?? 0);
    if ($have < $cols) bk_api('POST', adm_sheet_url(':batchUpdate'), ['requests' => [['appendDimension' => ['sheetId' => $p['sheetId'], 'dimension' => 'COLUMNS', 'length' => $cols - $have]]]]);
    return;
  }
}
