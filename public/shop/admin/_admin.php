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
  @unlink(sys_get_temp_dir() . '/shop_catalog2_' . md5(SHOP_SHEET_ID) . '.json');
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
];
// Columns the panel adds at the end of the sheet the first time it saves a product.
const ADM_NEW_HEADERS = ['type' => 'Product type', 'feature' => 'Main feature', 'sku' => 'Our SKU (shown to customers)'];
// Filled by the panel from the form (formula / link columns are left alone when editing).
const ADM_EDITABLE = ['show', 'category', 'name', 'brand', 'model', 'supplier_sku', 'short', 'features', 'finish', 'size', 'cost', 'hd',
  'price', 'install', 'warranty', 'returns', 'hours', 'link', 'notes', 'type', 'feature', 'sku'];
const ADM_NUMBERS = ['cost', 'hd', 'price', 'install', 'hours'];

function adm_col_letter(int $i): string { $s = ''; for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; }

/** Reads the Products tab: ['head' => [...], 'col' => field => index|null, 'rows' => [[...]]] (rows without the header). */
function adm_products_sheet(): array {
  $r = bk_api('GET', adm_sheet_url('/values/' . rawurlencode('Products!A1:AH600'), ['valueRenderOption' => 'UNFORMATTED_VALUE']));
  $rows = $r['values'] ?? [];
  $head = array_shift($rows) ?? [];
  $low = array_map(fn($h) => strtolower(trim((string) $h)), $head);
  $col = [];
  foreach (ADM_FIELDS as $k => $start) { $col[$k] = null; foreach ($low as $i => $h) if ($h !== '' && str_starts_with($h, $start)) { $col[$k] = $i; break; } }
  return ['head' => $head, 'col' => $col, 'rows' => $rows];
}
function adm_categories(): array {
  $r = bk_api('GET', adm_sheet_url('/values/' . rawurlencode('Categories!A1:F100')));
  $out = [];
  foreach ($r['values'] ?? [] as $i => $row) {
    if ($i === 0 || trim((string) ($row[0] ?? '')) === '') continue;
    $out[] = ['row' => $i + 1, 'name' => trim((string) $row[0]), 'dept' => trim((string) ($row[1] ?? '')),
              'show' => strtolower(trim((string) ($row[2] ?? 'yes'))) !== 'no', 'order' => (int) ($row[3] ?? 0)];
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
