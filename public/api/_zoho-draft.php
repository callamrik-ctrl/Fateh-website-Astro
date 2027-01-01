<?php
// Zoho Books draft invoice for a confirmed booking (used by booking-action.php).
//
// Fateh's rules (Dec 27, 2026): every confirmed job gets a draft, so no job goes unbilled.
//  - Its one line is the booking's service (or what he typed under "Other…") at the price from the booking form.
//    The wording is the line's description, without an item name (Dec 29): a name can't be changed in Zoho afterwards, a description can.
//    The Details text never goes on it: his own notes and the customer's messages.
//  - A job that already has a DRAFT for the same customer and the same work address gets no new one; that draft's number is used.
//    Exception (Dec 29): a "New job" for the same customer always gets its own draft, next to an older open one.
//  - Nothing that exists in Zoho is ever changed or deleted, with one exception: a customer's name, and only when he ticked
//    "Change the name in Zoho too" on the owner page (Dec 31, see bz_rename). No invoice is ever edited. This file only reads, makes a NEW customer, makes a NEW draft
//    and adds an internal comment to the draft it just made. Nothing is emailed.
//  - A customer he picked on the owner page (search by the last digits of the phone) gets the draft, also when the booking has another name.
//    Without his tick that name is not changed in Zoho, because Zoho then shows it on that customer's old bills too.
//  - In doubt it does not guess: the draft gets a "Check customer" note (calendar + internal Zoho comment).
// No secrets here: the connection (booking-private/zoho.json) is the one made in Shop admin > Settings.

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }

require_once __DIR__ . '/_booking.php';

// ---------------- Settings ----------------
const BZ_ON          = true;      // false = bookings work as before, no Zoho invoice
const BZ_DEFAULT_TAX = '0';       // tax on the new draft: '0' or '13'
const BZ_TAX_IDS     = ['0' => '2864030000000257695', '13' => '2864030000000074156']; // "Tax" 0%, "HST" 13%
const BZ_CUSTOMER_TAX = BZ_DEFAULT_TAX; // default tax saved on a NEW customer made here (his word, Dec 27: 0%; he changes a bill to 13% himself)
const BZ_ITEM        = 'Plumbing'; // line wording when a booking has no service
const BZ_AMOUNT      = 120;        // price when a booking has none (website and older ones); the owner form starts with the same number
const BZ_TEMPLATE_ID = '2864030000000017001';       // "Main "
const BZ_FIELD_WORK_ADDRESS = '2864030000000381134'; // custom field "Work Address"
const BZ_NOTES       = 'Thank you for your support. We truly appreciate your business and look forward to serving you again.';
const BZ_SECONDS     = 16;        // all Zoho work for one booking stops after this long
const BZ_OLD_DRAFT_DAYS = 60;     // an open draft older than this is still used, but with a check note
const BZ_CHECK       = 'Check customer';
const BZ_CHECK_OLD   = "Customer check \u{0915}\u{0930}\u{094B}"; // wording until Dec 27, 2026; still read on entries that have it
const BZ_LINE        = 'Zoho invoice';

/** Zoho said no (as opposed to a network problem). */
class BzRefused extends RuntimeException {}

// ---------------- Connection ----------------
function bz_file(string $name): ?string {
  foreach (bk_key_paths() as $p) if (@is_readable($p)) return dirname($p) . '/' . $name;
  return null;
}

function bz_cfg(): array {
  $f = bz_file('zoho.json');
  $c = $f && @is_readable($f) ? (array) json_decode((string) file_get_contents($f), true) : [];
  if (empty($c['refresh_token']) || empty($c['org_id'])) throw new RuntimeException('Zoho is not connected (Shop admin > Settings > Zoho Books invoices)');
  return $c;
}

/** Seconds left for Zoho. Starts counting at the first call of the page (or of bz_start()). */
function bz_left(bool $restart = false, float $secs = BZ_SECONDS): float {
  static $end = null;
  if ($end === null || $restart) $end = microtime(true) + $secs;
  return $end - microtime(true);
}

function bz_http(string $method, string $url, ?string $body, array $head): array {
  $left = bz_left();
  // Don't start making something when there is hardly time to hear the answer
  if ($left < ($method === 'GET' ? 1 : 3)) throw new RuntimeException('Zoho took too long to answer');
  $ch = curl_init($url);
  $opt = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5,
          CURLOPT_TIMEOUT_MS => (int) (min(9, $left) * 1000), CURLOPT_NOSIGNAL => true, CURLOPT_HTTPHEADER => $head];
  if ($body !== null) $opt[CURLOPT_POSTFIELDS] = $body;
  curl_setopt_array($ch, $opt);
  $raw = curl_exec($ch);
  $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  if ($raw === false || $http === 0) throw new RuntimeException('Zoho did not answer in time');
  $j = json_decode((string) $raw, true);
  if ($http >= 500 || !is_array($j)) throw new RuntimeException("Zoho is not working right now (HTTP $http)");
  if ($http >= 300 || (int) ($j['code'] ?? 0) !== 0 || isset($j['error'])) {
    $msg = mb_substr(strip_tags((string) ($j['message'] ?? $j['error'] ?? "HTTP $http")), 0, 160);
    throw new BzRefused('Zoho: ' . $msg, (int) ($j['code'] ?? $http));
  }
  return $j;
}

/** Access token, kept for most of its hour (Zoho allows only a few new ones per 10 minutes). */
function bz_token(array $c): string {
  static $tok = null;
  if ($tok) return $tok;
  $id = substr(hash('sha256', $c['refresh_token']), 0, 16);
  $f = bz_file('zoho-token.json');
  $k = $f && @is_readable($f) ? (array) json_decode((string) file_get_contents($f), true) : [];
  if (($k['id'] ?? '') === $id && ($k['exp'] ?? 0) > time() + 120) return $tok = (string) $k['token'];
  $j = bz_http('POST', $c['accounts'] . '/oauth/v2/token', http_build_query(['refresh_token' => $c['refresh_token'],
    'client_id' => $c['client_id'], 'client_secret' => $c['client_secret'], 'grant_type' => 'refresh_token']), []);
  if (empty($j['access_token'])) throw new RuntimeException('Zoho: could not sign in');
  if ($f) {
    $t = $f . '.' . bin2hex(random_bytes(4));
    if (@file_put_contents($t, json_encode(['id' => $id, 'token' => $j['access_token'], 'exp' => time() + min(3300, (int) ($j['expires_in'] ?? 3600)),
                                            'scope' => (string) ($j['scope'] ?? '')])) !== false) { @chmod($t, 0600); @rename($t, $f); }
  }
  return $tok = (string) $j['access_token'];
}

/** Only GET and POST here on purpose. The one thing that is ever edited in Zoho is a customer's name, see bz_rename(). */
function bz_get(string $path, array $q = []): array {
  $c = bz_cfg();
  return bz_http('GET', $c['api_domain'] . '/books/v3' . $path . '?' . http_build_query($q + ['organization_id' => $c['org_id']]), null,
                 ['Authorization: Zoho-oauthtoken ' . bz_token($c)]);
}
function bz_new(string $path, array $data, array $q = []): array {
  $c = bz_cfg();
  return bz_http('POST', $c['api_domain'] . '/books/v3' . $path . '?' . http_build_query($q + ['organization_id' => $c['org_id']]),
                 json_encode($data, JSON_UNESCAPED_UNICODE), ['Authorization: Zoho-oauthtoken ' . bz_token($c), 'Content-Type: application/json']);
}

// ---------------- Names, phones, addresses ----------------
function bz_digits(string $v): string { return substr(preg_replace('/\D/', '', $v), -10); }

/** His rules: no "P" in front, first letter of each word big, never all capitals. */
function bz_name(string $v): string {
  $v = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', str_replace(['<', '>', '"'], '', $v)));
  $v = preg_replace('/^P\s+(?=\S)/u', '', $v);
  $w = array_map(function ($x) {
    // McDonald stays as typed; JOHN and john become John
    if ($x !== mb_strtoupper($x) && $x !== mb_strtolower($x)) return $x;
    return mb_convert_case($x, MB_CASE_TITLE, 'UTF-8');
  }, explode(' ', $v));
  return mb_substr(implode(' ', $w), 0, 100);
}

/** Small letters, é = e. Punjabi and Hindi letters stay. */
function bz_lower(string $v): string {
  $v = mb_strtolower(preg_replace('/[\s\x{00A0}]+/u', ' ', $v));
  return class_exists('Normalizer') ? preg_replace('/[\x{0300}-\x{036F}]/u', '', (string) Normalizer::normalize($v, Normalizer::FORM_D)) : $v;
}
function bz_words(string $name): array {
  return array_values(array_unique(array_filter(preg_split('/[^\p{L}\p{N}\p{M}]+/u', bz_lower($name)), fn($w) => $w !== '' && $w !== 'p')));
}
function bz_same_word(string $a, string $b): bool { return $a === $b || (min(strlen($a), strlen($b)) >= 5 && levenshtein($a, $b) <= 1); }

/** Every word of the shorter name is in the longer one ("John Smith" ~ "John Allan Smith"). */
function bz_similar_name(string $a, string $b): bool {
  [$x, $y] = [bz_words($a), bz_words($b)];
  if (count($x) > count($y)) [$x, $y] = [$y, $x];
  if (!$x) return false;
  foreach ($x as $w) { $ok = false; foreach ($y as $v) if (bz_same_word($w, $v)) $ok = true; if (!$ok) return false; }
  return true;
}
function bz_share_word(string $a, string $b): bool {
  foreach (bz_words($a) as $w) foreach (bz_words($b) as $v) if (bz_same_word($w, $v)) return true;
  return false;
}

/** "1 Main St, Unit 3, Brampton, ON L6X1A1, Canada" → [street with unit, "Brampton, ON L6X 1A1"], or null if it doesn't read like that. */
function bz_addr_split(string $a): ?array {
  $a = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $a), " ,");
  $a = preg_replace('/,?\s*Canada$/iu', '', $a);
  if (!preg_match('/^(\S.*?)\s*,\s*([^,]+?)\s*,\s*(?:ON|Ontario)\.?,?\s+([A-Z]\d[A-Z])\s?(\d[A-Z]\d)$/iu', $a, $m)) return null;
  return [$m[1], $m[2] . ', ON ' . strtoupper($m[3] . ' ' . $m[4])];
}

/** Parts used to compare two work addresses: house number, unit, street words, street type, direction, postal code, rest (city). */
function bz_addr_parts(string $a): array {
  static $types = ['street' => 'st', 'str' => 'st', 'avenue' => 'ave', 'av' => 'ave', 'road' => 'rd', 'drive' => 'dr', 'drv' => 'dr', 'crescent' => 'cres', 'cr' => 'cres', 'crs' => 'cres', 'cresent' => 'cres',
    'court' => 'crt', 'ct' => 'crt', 'boulevard' => 'blvd', 'circle' => 'cir', 'circ' => 'cir', 'lane' => 'ln', 'place' => 'pl', 'terrace' => 'terr', 'ter' => 'terr', 'trail' => 'trl', 'tr' => 'trl',
    'parkway' => 'pkwy', 'pky' => 'pkwy', 'highway' => 'hwy', 'square' => 'sq', 'gate' => 'gt', 'grove' => 'grv', 'heights' => 'hts', 'way' => 'way', 'path' => 'path', 'row' => 'row', 'close' => 'close', 'hill' => 'hill', 'mews' => 'mews', 'green' => 'grn', 'gardens' => 'gdns', 'line' => 'line', 'sideroad' => 'sdrd', 'landing' => 'landing', 'run' => 'run', 'walk' => 'walk', 'manor' => 'mnr', 'point' => 'pt', 'common' => 'common', 'park' => 'park'];
  static $dirs = ['north' => 'n', 'south' => 's', 'east' => 'e', 'west' => 'w', 'n' => 'n', 's' => 's', 'e' => 'e', 'w' => 'w'];
  $s = str_replace(['.', "'", '’'], '', bz_lower($a));
  $postal = '';
  if (preg_match('/\b([a-z]\d[a-z])[ -]?(\d[a-z]\d)\b/', $s, $m)) { $postal = $m[1] . $m[2]; $s = str_replace($m[0], ' ', $s); }
  $s = trim(preg_replace('/[\s,]*\b(canada|ontario|on)\b(?=[\s,]*($|canada))/', '', $s), ' ,');
  $s = trim(preg_replace('/\b(canada|ontario|on)\s*$/', '', $s), ' ,');
  $units = [];
  $s = preg_replace_callback('/(?:\b(?:unit|apt|apartment|suite|ste|rm|room)\b\s*(?:no|number)?\s*#?\s*|#\s*)([a-z0-9]+(?:-[a-z0-9]+)?)\b/', function ($m) use (&$units) { $units[] = $m[1]; return ' , '; }, $s);
  $s = preg_replace_callback('/\b(basement|bsmt|lower|upper|main floor|second floor|2nd floor|rear|garage)(\s+(?:unit|apartment|level|floor))?\b(?!\s+(?:st|street|rd|road|dr|drive|ave|avenue|cres|crescent|blvd|crt|court)\b)/', function ($m) use (&$units) {
    $units[] = str_replace(['second floor', '2nd floor'], 'upper', $m[1]); return ' , '; }, $s);
  $s = trim(preg_replace('/(\s*,\s*)+/', ', ', $s), ' ,');
  // "3-10 Main St" = unit 3, house 10
  if (preg_match('/^([a-z]?\d+[a-z]?)\s*-\s*(\d+[a-z]?)\s+/', $s, $m)) { $units[] = $m[1]; $s = $m[2] . ' ' . substr($s, strlen($m[0])); }
  $num = '';
  if (preg_match('/^(\d+)\s?([a-d])?\s*,?\s+(?=\S)/', $s, $m)) { $num = $m[1] . ($m[2] ?? ''); $s = substr($s, strlen($m[0])); }
  // "10 Main St, 3, Brampton": what stands between the street and the city is a unit
  $seg = array_values(array_filter(array_map('trim', explode(',', $s)), fn($x) => $x !== ''));
  $street = (string) array_shift($seg);
  $rest = $seg ? array_pop($seg) : null;
  foreach ($seg as $x) $units[] = trim(preg_replace('/[^a-z0-9]+/', ' ', $x));
  $words = preg_split('/[^\p{L}\p{N}\p{M}]+/u', $street, -1, PREG_SPLIT_NO_EMPTY);
  $isType = fn(?string $w) => $w !== null && (isset($types[$w]) || in_array($w, $types, true));
  // No commas ("10 main st richmond hill"): the street ends at the first street type (and a direction after it)
  if ($rest === null) {
    for ($i = 1; $i < count($words); $i++) if ($isType($words[$i]) && !$isType($words[$i + 1] ?? null)) {
      $cut = $i + 1; if (isset($words[$cut], $dirs[$words[$cut]])) $cut++;
      $rest = implode(' ', array_slice($words, $cut)); $words = array_slice($words, 0, $cut); break;
    }
  }
  $dir = ''; $type = '';
  if (count($words) > 1 && isset($dirs[end($words)])) $dir = $dirs[array_pop($words)];
  if (count($words) > 1) { $t = end($words); if ($isType($t)) { $type = $types[$t] ?? $t; array_pop($words); } }
  $units = array_map(fn($u) => in_array($u, ['bsmt', 'lower', 'basement'], true) ? 'basement' : $u, $units);
  sort($units);
  return ['num' => $num, 'unit' => implode('+', $units), 'name' => implode(' ', $words), 'type' => $type, 'dir' => $dir, 'postal' => $postal,
          'city' => trim(preg_replace('/[^a-z0-9]+/', ' ', (string) $rest))];
}

/** 'same' = same job address; 'near' = looks like the same house but not sure (unit or direction differs); '' = different. */
function bz_addr_match(string $a, string $b): string {
  if (trim($a) === '' || trim($b) === '') return '';
  [$x, $y] = [bz_addr_parts($a), bz_addr_parts($b)];
  if ($x['num'] === '' || $x['num'] !== $y['num'] || $x['name'] === '' || $x['name'] !== $y['name']) return '';
  if ($x['type'] !== $y['type'] && $x['type'] !== '' && $y['type'] !== '') return '';
  $postalSame = $x['postal'] !== '' && $x['postal'] === $y['postal'];
  $citySame = $x['city'] !== '' && $x['city'] === $y['city'];
  // Different town: both say so (Bolton/Caledon share a postal code, and a postal code alone can be a typo)
  if (!$postalSame && !$citySame && ($x['postal'] !== '' || $x['city'] !== '') && ($y['postal'] !== '' || $y['city'] !== '')) return '';
  if ($x['unit'] !== $y['unit']) return 'near';
  if ($x['dir'] !== $y['dir']) return ($x['dir'] === '' || $y['dir'] === '') && $postalSame ? 'same' : 'near';
  return 'same';
}

// ---------------- Calendar notes ----------------
/** Description as [text, separator, text, separator, …]; Google turns line breaks into <br> when he edits it. */
function bz_desc_parts(string $d): array { return preg_split('/(\R|<br\s*\/?>)/iu', $d, -1, PREG_SPLIT_DELIM_CAPTURE); }
function bz_plain(string $s): string { return trim(html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8')); }

/** Takes our lines out of a description and puts the new ones (if any) above "Customer:". Everything else stays as it is. */
function bz_desc(string $d, array $lines): string {
  $p = bz_desc_parts($d);
  $out = ''; $at = null; $top = true; $nl = preg_match('/\R/u', $d) || stripos($d, '<br') === false ? "\n" : '<br>';
  $skipBlank = false;
  for ($i = 0; $i < count($p); $i += 2) {
    $t = bz_plain($p[$i]); $sep = $p[$i + 1] ?? '';
    if (preg_match('/^Details:/', $t)) $top = false;            // the customer's own words are never touched
    if ($top && (str_starts_with($t, BZ_LINE . ':') || str_starts_with($t, BZ_CHECK . ':') || str_starts_with($t, BZ_CHECK_OLD . ':'))) { $skipBlank = true; continue; }
    if ($top && $skipBlank && $t === '') { $skipBlank = false; continue; }  // the empty line that came with ours
    $skipBlank = false;
    if ($top && $at === null && str_starts_with($t, 'Customer:')) $at = strlen($out);
    $out .= $p[$i] . $sep;
  }
  if (!$lines) return $out;
  $block = implode($nl, array_map(fn($l) => str_replace(["\r", "\n", '<', '>'], [' ', ' ', '', ''], $l), $lines)) . $nl . $nl;
  return $at === null ? $block . $out : substr($out, 0, $at) . $block . substr($out, $at);
}

/** Value of a "Label: value" line above "Details:". */
function bz_desc_get(string $d, string $label): string {
  $p = bz_desc_parts($d);
  for ($i = 0; $i < count($p); $i += 2) {
    $t = bz_plain($p[$i]);
    if (preg_match('/^Details:/', $t)) break;
    if (str_starts_with($t, $label . ':')) return trim(substr($t, strlen($label) + 1));
  }
  return '';
}

// Kept on the calendar event: bkInv (number), bkInvId, bkInvState (pending | made | linked | none | failed), bkInvCheck (1 = check note)
// bkNewJob = 1: a "New job", billed apart from the customer's other jobs. bkInvOf: invoice id of the same work's earlier entry.
// bkInvOld: day and open drafts of a New job's first try ("2027-01-04|id,id").
const BZ_PROPS = ['bkInv', 'bkInvId', 'bkInvState', 'bkInvCheck', 'bkInvOld', 'bkInvOf'];
/** What an entry for the same work (return visit, booked again) takes along about its bill. */
function bz_same_work(array $priv): array {
  $of = ($priv['bkInvId'] ?? '') ?: ($priv['bkInvOf'] ?? '');
  return (!empty($priv['bkNewJob']) ? ['bkNewJob' => '1'] : []) + ($of !== '' ? ['bkInvOf' => $of] : []);
}
function bz_state(array $ev): array {
  $p = $ev['extendedProperties']['private'] ?? []; $d = (string) ($ev['description'] ?? '');
  return ['state' => (string) ($p['bkInvState'] ?? ''), 'number' => (string) ($p['bkInv'] ?? ''), 'id' => (string) ($p['bkInvId'] ?? ''),
          'check' => !empty($p['bkInvCheck']) ? (bz_desc_get($d, BZ_CHECK) ?: bz_desc_get($d, BZ_CHECK_OLD)) : ''];
}

/** Changes for the event while the invoice is still to be made, so a crash can never hide a missing bill. */
function bz_pending(array $ev): array {
  return ['description' => bz_desc((string) ($ev['description'] ?? ''), [BZ_LINE . ': NOT MADE YET - open the booking and press "Create invoice"']),
          'props' => ['bkInvState' => 'pending']];
}

/** What goes on the bill: price and service of a booking. The price is only in the event's private data, so no message can show it. */
function bz_price(array $ev): float {
  $p = $ev['extendedProperties']['private']['bkPrice'] ?? '';
  return is_numeric($p) && $p > 0 ? round((float) $p, 2) : (float) BZ_AMOUNT;
}
function bz_item(array $ev): string {
  $s = trim(preg_replace('/\s+/u', ' ', str_replace(['<', '>'], '', bz_desc_get((string) ($ev['description'] ?? ''), 'Service'))));
  $s = preg_replace('/^(Return visit – )?Other…?$/u', '$1' . BZ_ITEM, $s); // the website's "Other" says nothing on a bill
  return $s !== '' ? mb_substr($s, 0, 100) : BZ_ITEM;
}
function bz_money(float $v): string { return '$' . (floor($v) === $v ? number_format($v) : number_format($v, 2)); }

// ---------------- Zoho: find ----------------
/** Customers whose phone or mobile is this number. Stored numbers have many formats, so search the last 4 digits and compare. */
function bz_by_phone(string $phone): array {
  $d = bz_digits($phone);
  if (strlen($d) !== 10) return [];
  $out = [];
  for ($page = 1; $page <= 3; $page++) {
    $r = bz_get('/contacts', ['contact_type' => 'customer', 'phone_contains' => substr($d, -4), 'per_page' => 200, 'page' => $page]);
    foreach ($r['contacts'] ?? [] as $c) if (bz_digits((string) ($c['phone'] ?? '')) === $d || bz_digits((string) ($c['mobile'] ?? '')) === $d) $out[(string) $c['contact_id']] = $c;
    if (empty($r['page_context']['has_more_page'])) break;
  }
  return array_values($out);
}

/** One customer by id; null when it is no longer in Zoho. */
function bz_contact(string $id): ?array {
  try { $c = bz_get('/contacts/' . rawurlencode($id))['contact'] ?? []; }
  catch (BzRefused $e) {
    if (in_array($e->getCode(), [5, 1002, 404], true) || stripos($e->getMessage(), 'not exist') !== false) return null;
    throw $e; // e.g. too many requests: that says nothing about the customer
  }
  return ($c['contact_type'] ?? 'customer') === 'customer' && !empty($c['contact_id']) ? $c : null;
}

/** The name as the owner page shows it. "Priya Example 905-555-0142" was saved that way because the name was taken: the number is not part of the name. */
function bz_shown_name(string $v): string {
  return bz_name(trim(preg_replace('/\s+\(?\d{3}\)?[\s.-]?\d{3}[\s.-]?\d{4}$/', '', bz_plain($v))));
}

/**
 * Changes the name of one customer in Zoho; his tick on the owner page asks for it. $was = the name he saw there.
 * Everything else on the customer is sent back as it was, because Zoho can drop contact persons that are left out of an update,
 * and it is compared afterwards. Returns '' when the name is now $new, otherwise why it is not (or what to check).
 */
function bz_rename(string $id, string $was, string $new): string {
  $new = bz_name($new);
  if ($new === '') return 'the new name is empty';
  $c = bz_contact($id);
  if (!$c) return 'the customer is no longer in Zoho';
  if (bz_plain((string) $c['contact_name']) === $new) return '';
  if (bz_shown_name((string) $c['contact_name']) !== $was) return 'the name in Zoho was changed in the meantime (' . bz_label($c) . '), so it was left alone';
  $only = fn($a, array $keys) => array_filter(array_intersect_key((array) $a, array_flip($keys)), fn($v) => $v !== null && $v !== '');
  $addr = ['attention', 'address', 'street2', 'city', 'state', 'state_code', 'zip', 'country', 'phone', 'fax'];
  $body = ['contact_name' => $new, 'contact_type' => 'customer']
    + $only($c, ['customer_sub_type', 'company_name', 'website', 'notes', 'payment_terms', 'payment_terms_label', 'currency_id', 'is_taxable', 'tax_id', 'language_code', 'credit_limit'])
    + array_filter(['billing_address' => $only($c['billing_address'] ?? [], $addr), 'shipping_address' => $only($c['shipping_address'] ?? [], $addr),
        'contact_persons' => array_values(array_map(fn($p) => $only($p, ['contact_person_id', 'salutation', 'first_name', 'last_name', 'email', 'phone', 'mobile', 'department', 'designation', 'skype', 'is_primary_contact']), (array) ($c['contact_persons'] ?? []))),
        'custom_fields' => array_values(array_map(fn($f) => $only($f, ['customfield_id', 'value']), (array) ($c['custom_fields'] ?? [])))]);
  $cfg = bz_cfg();
  try {
    bz_http('PUT', $cfg['api_domain'] . '/books/v3/contacts/' . rawurlencode($id) . '?' . http_build_query(['organization_id' => $cfg['org_id']]),
            json_encode($body, JSON_UNESCAPED_UNICODE), ['Authorization: Zoho-oauthtoken ' . bz_token($cfg), 'Content-Type: application/json']);
  } catch (BzRefused $e) {
    if ((int) $e->getCode() === 3062 || stripos($e->getMessage(), 'already exist') !== false) return 'another customer in Zoho already has the name ' . $new;
    return $e->getMessage();
  }
  $d = bz_contact($id) ?? [];
  if (bz_plain((string) ($d['contact_name'] ?? '')) !== $new) return 'Zoho did not keep the new name';
  $see = fn(array $x) => json_encode([$only($x, ['status', 'customer_sub_type', 'company_name', 'website', 'notes', 'payment_terms', 'tax_id', 'phone', 'mobile', 'email']),
    $only($x['billing_address'] ?? [], $addr), $only($x['shipping_address'] ?? [], $addr),
    array_map(fn($p) => $only($p, ['contact_person_id', 'first_name', 'last_name', 'email', 'phone', 'mobile']), array_values((array) ($x['contact_persons'] ?? []))),
    array_map(fn($f) => $only($f, ['customfield_id', 'value']), array_values((array) ($x['custom_fields'] ?? [])))], JSON_PARTIAL_OUTPUT_ON_ERROR);
  return $see($c) === $see($d) ? '' : 'CHANGED|the name was changed, but something else on this customer looks different now, please look at the customer in Zoho';
}

/** A Zoho address block (all in one box, or split in city / province / code) on one line; '' when only the country is filled in. */
function bz_addr_line($a): string {
  if (!is_array($a)) return '';
  $g = fn($k) => trim((string) ($a[$k] ?? ''));
  $main = array_filter([$g('address'), $g('street2'), $g('city')], fn($v) => $v !== '');
  $zip = $g('zip') ?: $g('zipcode');
  if (!$main) return '';
  if ($g('city') !== '' || $zip !== '') $main[] = trim('ON ' . $zip);
  $t = preg_replace('/\s*\R\s*/u', ', ', bz_plain(implode(', ', $main)));
  return trim(preg_replace(['/[\s\x{00A0}]+/u', '/\s+,/', '/(,\s*)+/', '/,?\s*Canada$/iu'], [' ', ',', ', ', ''], $t), ' ,');
}

/**
 * His search on the owner page: customers whose phone or mobile ends with these digits (4 or more), with every address
 * Zoho has for them: work addresses of their bills (newest first), then the ones on the customer. Only reads.
 * Returns ['list' => [['id','name','phone','email','active','addresses' => [['line','address','unit','city','postal']]]], 'more' => bool].
 */
function bz_find(string $digits): array {
  $d = bz_digits($digits);
  if (strlen($d) < 4) return ['list' => [], 'more' => false];
  $hit = [];
  for ($page = 1; $page <= 3; $page++) {
    $r = bz_get('/contacts', ['contact_type' => 'customer', 'phone_contains' => substr($d, -4), 'per_page' => 200, 'page' => $page]);
    foreach ($r['contacts'] ?? [] as $c) foreach (['mobile', 'phone'] as $k) {
      $n = bz_digits((string) ($c[$k] ?? ''));
      if ($n !== '' && str_ends_with($n, $d)) { $hit[(string) $c['contact_id']] = $c + ['hit' => $n]; break; }
    }
    if (empty($r['page_context']['has_more_page'])) break;
  }
  uasort($hit, fn($a, $b) => (($b['status'] ?? 'active') === 'active') <=> (($a['status'] ?? 'active') === 'active'));
  $out = [];
  foreach (array_slice($hit, 0, 8, true) as $id => $c) {
    $lines = [];
    $inv = bz_get('/invoices', ['customer_id' => $id, 'per_page' => 50, 'sort_column' => 'created_time', 'sort_order' => 'D'])['invoices'] ?? [];
    foreach ($inv as $i) if ((string) ($i['customer_id'] ?? '') === (string) $id) $lines[] = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', bz_draft_addr($i)));
    $full = bz_contact((string) $id) ?? [];
    foreach ([$full['billing_address'] ?? null, $full['shipping_address'] ?? null, ...array_values((array) ($full['addresses'] ?? []))] as $a) $lines[] = bz_addr_line($a);
    $seen = [];
    foreach ($lines as $l) {
      if (mb_strlen($l) < 5) continue;
      foreach ($seen as $x) if (bz_lower($x) === bz_lower($l) || bz_addr_match($x, $l) === 'same') continue 2;
      if (count($seen) < 6) $seen[] = $l;
    }
    $out[] = ['id' => (string) $id, 'name' => bz_shown_name((string) $c['contact_name']), 'phone' => strlen($c['hit']) === 10 ? substr($c['hit'], 0, 3) . '-' . substr($c['hit'], 3, 3) . '-' . substr($c['hit'], 6) : $c['hit'],
              'email' => filter_var($c['email'] ?? '', FILTER_VALIDATE_EMAIL) ? (string) $c['email'] : '', 'active' => ($c['status'] ?? 'active') === 'active',
              'addresses' => array_map('bz_addr_form', $seen)];
  }
  return ['list' => $out, 'more' => count($hit) > 8];
}
/** One address line cut up for the boxes of the form; what can't be read stays in 'address'. */
function bz_addr_form(string $line): array {
  $r = ['line' => $line, 'address' => $line, 'unit' => '', 'city' => '', 'postal' => ''];
  if (!($s = bz_addr_split($line)) || !preg_match('/^(.*), ON (\S{3} \S{3})$/u', $s[1], $m)) return $r;
  [$street, $unit] = array_pad(preg_split('/\s*,\s*/', $s[0], 2), 2, '');
  // "Unit 3, 10 Main St": the part with the house number and street is the address
  if ($unit !== '' && preg_match('/^(unit|apt|apartment|suite|#)/i', $street)) [$street, $unit] = [$unit, $street];
  return ['line' => $s[0] . ', ' . $s[1], 'address' => $street, 'unit' => $unit, 'city' => $m[1], 'postal' => $m[2]];
}

/** Customers with a similar name (at most a few), other than the ones given. */
function bz_by_name(string $name, array $notIds = []): array {
  $common = ['singh', 'kaur', 'kumar', 'sharma', 'patel', 'khan', 'muhammad', 'mohammad', 'mohammed', 'md', 'ali', 'inc', 'ltd'];
  $words = bz_words($name);
  $use = array_values(array_diff($words, $common)) ?: $words;
  usort($use, fn($a, $b) => strlen($b) <=> strlen($a));
  $out = [];
  foreach (array_slice($use, 0, 2) as $w) {
    if (mb_strlen($w) < 2) continue;
    // First 4 letters, so a small spelling difference is still found
    $r = bz_get('/contacts', ['contact_type' => 'customer', 'contact_name_contains' => mb_substr($w, 0, 4), 'per_page' => 200]);
    foreach ($r['contacts'] ?? [] as $c) if (!in_array((string) $c['contact_id'], $notIds, true) && bz_similar_name($name, (string) $c['contact_name'])) $out[(string) $c['contact_id']] = $c;
  }
  return array_values($out);
}

/** Open drafts, newest first; of one customer or (no ID) the newest 200 of everyone. */
function bz_drafts(string $customerId = ''): array {
  $q = ['status' => 'draft', 'per_page' => 200, 'sort_column' => 'created_time', 'sort_order' => 'D'];
  if ($customerId !== '') $q['customer_id'] = $customerId;
  $r = bz_get('/invoices', $q);
  // The status and customer are checked again here: a sent or paid bill must never count as a draft
  return array_values(array_filter($r['invoices'] ?? [], fn($i) => ($i['status'] ?? '') === 'draft' && ($customerId === '' || (string) ($i['customer_id'] ?? '') === $customerId)));
}
function bz_draft_addr(array $inv): string {
  $v = (string) ($inv['cf_work_address'] ?? '');
  if ($v === '') foreach ($inv['custom_fields'] ?? [] as $f) if ((string) ($f['customfield_id'] ?? '') === BZ_FIELD_WORK_ADDRESS) $v = (string) ($f['value'] ?? '');
  return $v;
}
function bz_total(float $price): float { return round($price * (1 + ((float) BZ_DEFAULT_TAX) / 100), 2); }
function bz_label(array $c): string { return mb_substr(bz_plain((string) ($c['contact_name'] ?? $c['customer_name'] ?? '')), 0, 60); }

// ---------------- The job ----------------
/** One invoice while it is still a draft; null when it was sent, paid or deleted. */
function bz_draft(string $id): ?array {
  try { $i = bz_get('/invoices/' . rawurlencode($id))['invoice'] ?? []; }
  catch (BzRefused $e) {
    if (in_array($e->getCode(), [5, 1002, 404], true) || stripos($e->getMessage(), 'not exist') !== false) return null;
    throw $e; // e.g. too many requests: that says nothing about the draft
  }
  return ($i['status'] ?? '') === 'draft' && ($i['invoice_number'] ?? '') !== '' ? $i : null;
}

/**
 * Finds the job's open draft, or makes one.
 * $j: name, phone, email, address, date (Y-m-d), item, price;
 *     own = invoice id of this same work's bill (return visit, booked again), used first while it is a draft;
 *     cust = the Zoho customer he picked on the owner page: the draft goes on that one, whatever name is on the booking;
 *     rename = that customer gets the booking's name right after this;
 *     newJob = a "New job": other drafts of the customer are not its bill; before = what an earlier try noted; note = keeps that note.
 * $create = false (tick off) only looks; $again = an earlier try did not finish.
 * Returns ['state' => made|linked|none, 'number', 'id', 'check' => [notes], 'warn' => [notes for the page only]].
 */
function bz_job(array $j, bool $create, bool $again = false): array {
  $name = bz_name($j['name']) ?: 'Customer ' . $j['phone'];
  $phone = bz_digits($j['phone']);
  $addr = trim($j['address']);
  $check = [];
  $newJob = !empty($j['newJob']);
  if (($j['own'] ?? '') !== '' && ($d = bz_draft($j['own']))) return ['state' => 'linked', 'number' => (string) $d['invoice_number'], 'id' => (string) $d['invoice_id'], 'check' => [], 'warn' => []];
  if ($newJob && !$create) return ['state' => 'none', 'number' => '', 'id' => '', 'check' => [], 'warn' => []];
  // His own numbers say nothing about who the customer is
  $own = [bz_digits(BK_PHONE), bz_digits(BK_OWNER_SMS), bz_digits(BK_TWILIO_FROM)];
  $usable = strlen($phone) === 10 && !in_array($phone, $own, true);
  if (!$usable) $check[] = strlen($phone) === 10 ? 'the phone on this booking is your own number, not the customer\'s' : 'no customer phone number on this booking';

  $picked = null;
  if (($j['cust'] ?? '') !== '') {
    $picked = bz_contact($j['cust']);
    if (!$picked) $check[] = 'the customer you picked is no longer in Zoho';
    elseif ($create && ($picked['status'] ?? 'active') !== 'active') throw new RuntimeException('the customer you picked is inactive in Zoho, make it active there first');
  }
  $found = $picked ? [$picked] : ($usable ? bz_by_phone($phone) : []);
  // 1. An open draft for this customer and address: use it, make nothing
  $same = []; $near = [];
  $scan = function (array $drafts) use (&$same, &$near, $addr) {
    foreach ($drafts as $d) { $m = bz_addr_match($addr, bz_draft_addr($d)); if ($m === 'same') $same[(string) $d['invoice_id']] = $d; elseif ($m === 'near') $near[(string) $d['invoice_id']] = $d; }
  };
  foreach (array_slice($found, 0, 4) as $c) $scan(bz_drafts((string) $c['contact_id']));
  $others = [];
  if ($picked && !$same && $usable) {
    // The same number on another customer record: its open draft for this address is only pointed out
    foreach (array_slice(array_filter(bz_by_phone($phone), fn($c) => (string) $c['contact_id'] !== (string) $picked['contact_id']), 0, 3) as $c)
      foreach (bz_drafts((string) $c['contact_id']) as $d) if (bz_addr_match($addr, bz_draft_addr($d)) === 'same') $others[] = $d;
  }
  if (!$found) {
    // Phone not in Zoho: he may have moved the draft to another customer record, or typed another number there
    foreach (bz_drafts() as $d) {
      $m = bz_addr_match($addr, bz_draft_addr($d));
      if ($m === '') continue;
      if ($m === 'same' && bz_similar_name($name, (string) ($d['customer_name'] ?? ''))) { $same[(string) $d['invoice_id']] = $d; $check['phone'] = 'the phone number is not on this customer in Zoho'; }
      else $others[] = $d;
    }
  }
  $older = [];
  if ($newJob) {
    // An earlier try may have made the draft without us hearing the answer: look for one that was not there before that try
    if (($j['before'] ?? '') !== '') {
      [$day, $ids] = array_pad(explode('|', $j['before'], 2), 2, '');
      foreach (array_diff_key($same, array_flip(explode(',', $ids))) as $id => $d) {
        if (in_array($d['date'] ?? '', [$day, $j['date']], true) && abs((float) ($d['total'] ?? 0) - bz_total($j['price'])) < 0.005) return ['state' => 'made', 'number' => (string) $d['invoice_number'], 'id' => (string) $id, 'check' => [], 'warn' => []];
        $check[] = 'open draft ' . $d['invoice_number'] . ' for this address was made after the first try, it may be for this same job';
      }
    } else $j['note']($j['date'] . '|' . implode(',', array_slice(array_keys($same), 0, 40)));
    $older = array_values(array_column($same, 'invoice_number'));
  } elseif ($same) {
    $d = reset($same); $n = (string) $d['invoice_number'];
    if (count($same) > 1) $check[] = 'more than one open draft for this address (' . implode(', ', array_column(array_slice($same, 0, 4), 'invoice_number')) . ')';
    if (strtotime((string) ($d['date'] ?? 'now')) < time() - BZ_OLD_DRAFT_DAYS * 86400) $check[] = "$n is an old draft from " . $d['date'] . ', this job may need its own bill';
    if (count($found) > 1) $check[] = 'this phone is on ' . count($found) . ' customers in Zoho';
    return ['state' => 'linked', 'number' => $n, 'id' => (string) $d['invoice_id'], 'check' => array_values($check), 'warn' => []];
  }
  if (!$create) return ['state' => 'none', 'number' => '', 'id' => '', 'check' => [], 'warn' => $near ? ['A draft for the same house but another unit is open: ' . reset($near)['invoice_number']] : []];

  // 2. Which customer
  $active = array_values(array_filter($found, fn($c) => ($c['status'] ?? 'active') === 'active'));
  $exact = array_values(array_filter($active, fn($c) => in_array(implode(' ', bz_words((string) $c['contact_name'])), [implode(' ', bz_words($name)), implode(' ', bz_words($name . ' ' . $j['phone'])), implode(' ', bz_words($name . ' ' . bk_phone_dash($j['phone'])))], true)));
  $cid = '';
  if (count($active) === 1) $cid = (string) $active[0]['contact_id'];
  elseif (count($active) > 1) {
    // Saved more than once with this phone: the one with the booking's name (the oldest of several), so the same customer isn't saved again
    $like = $exact ?: array_values(array_filter($active, fn($c) => bz_similar_name($name, (string) $c['contact_name'])));
    usort($like, fn($a, $b) => strcmp((string) ($a['created_time'] ?? ''), (string) ($b['created_time'] ?? '')));
    if ($like) $cid = (string) $like[0]['contact_id'];
  }
  if ($cid === '' && $same) {
    // New job: stay with the customer his older draft for this address is on
    $c0 = (string) (reset($same)['customer_id'] ?? '');
    if (!in_array($c0, array_map(fn($c) => (string) $c['contact_id'], array_udiff($found, $active, fn($a, $b) => strcmp((string) $a['contact_id'], (string) $b['contact_id']))), true)) $cid = $c0;
  }
  if (count($found) > 1) $check[] = 'this phone is on ' . count($found) . ' customers in Zoho (' . implode(', ', array_map('bz_label', array_slice($found, 0, 3))) . ')';
  elseif ($found && !$active) $check[] = 'the customer with this phone (' . bz_label($found[0]) . ') is inactive in Zoho';
  elseif ($picked && empty($j['rename']) && !bz_similar_name($name, (string) $picked['contact_name'])) $check[] = 'the booking says ' . $name . ', this customer in Zoho is ' . bz_label($picked);
  elseif (!$picked && $cid !== '' && $active && !bz_share_word($name, (string) $active[0]['contact_name'])) $check[] = 'the booking says ' . $name . ', this phone in Zoho is ' . bz_label($active[0]);
  if (!$picked && (!$found || $again)) {
    $sim = bz_by_name($name, [...array_map(fn($c) => (string) $c['contact_id'], $found), $cid]);
    if ($sim) $check[] = 'similar name already in Zoho with another or no phone: ' . implode(', ', array_map('bz_label', array_slice($sim, 0, 3)));
  }
  foreach (array_slice($others, 0, 2) as $d) $check[] = 'open draft ' . $d['invoice_number'] . ' (' . bz_label($d) . ') is for the same house';
  if ($near) $check[] = 'open draft ' . reset($near)['invoice_number'] . ' is for the same house, unit or direction is different';

  $split = bz_addr_split($addr);
  if (!$split) $check[] = $addr === '' ? 'no address on this booking' : 'the address could not be read fully';
  $twoLines = $split ? $split[0] . "\n" . $split[1] : $addr;

  if ($cid === '') $cid = bz_new_customer($name, $usable ? $j['phone'] : '', $j['email'], $twoLines, $check);

  // 3. The draft. Terms are left out: Zoho puts his saved terms on by itself.
  $body = [
    'customer_id' => $cid, 'date' => $j['date'], 'payment_terms' => 0, 'payment_terms_label' => 'Due on Receipt',
    'template_id' => BZ_TEMPLATE_ID, 'notes' => BZ_NOTES,
    'line_items' => [['description' => $j['item'], 'rate' => $j['price'], 'quantity' => 1, 'tax_id' => BZ_TAX_IDS[BZ_DEFAULT_TAX]]],
    // No 'shipping_address' here, not even an empty one: with it Zoho leaves the Bill To address blank (seen Dec 27).
    // The work address is only in its own field; a customer's saved shipping address gets a note on the page.
  ];
  // Hard spaces inside "City, ON L6X 1A1" keep the field on 2 lines
  if ($addr !== '') $body['custom_fields'] = [['customfield_id' => BZ_FIELD_WORK_ADDRESS, 'value' => $split ? $split[0] . ', ' . str_replace(' ', "\u{00A0}", $split[1]) : $addr]];
  try { $r = bz_new('/invoices', $body, ['send' => 'false']); }
  catch (BzRefused $e) {
    // Zoho said no, so nothing was made. In case it wants an item name on the line: once more with the wording as the name (no answer in time is not a no)
    error_log('[booking] zoho line without a name: ' . $e->getMessage());
    $line = ['name' => $j['item']] + $body['line_items'][0]; unset($line['description']);
    $r = bz_new('/invoices', ['line_items' => [$line]] + $body, ['send' => 'false']);
  }
  $inv = $r['invoice'] ?? [];
  $num = (string) ($inv['invoice_number'] ?? ''); $iid = (string) ($inv['invoice_id'] ?? '');
  if ($num === '') throw new RuntimeException('Zoho did not give an invoice number');

  // 4. Look at what Zoho made (it is never changed from here)
  $warn = [];
  $want = bz_total($j['price']);
  if (abs((float) ($inv['total'] ?? $want) - $want) > 0.005) $warn[] = 'The draft total is $' . number_format((float) $inv['total'], 2) . ', not $' . number_format($want, 2) . '. Check the tax.';
  if (($l = $inv['line_items'][0] ?? null) && trim(($l['description'] ?? '') . ($l['name'] ?? '')) === '') $warn[] = 'The line on the draft has no wording. Add "' . $j['item'] . '" before you send the bill.';
  if (trim((string) ($inv['shipping_address']['address'] ?? '')) !== '') $warn[] = 'The customer\'s saved shipping address is on the draft too. Clear it before you send the bill.';
  if (isset($inv['billing_address']) && trim((string) ($inv['billing_address']['address'] ?? '')) === '') $warn[] = 'The draft has no Bill To address. Add it before you send the bill.';
  if (($inv['status'] ?? 'draft') !== 'draft') $warn[] = 'Zoho did not keep this invoice as a draft. Check it.';
  $check = array_values($check);
  if ($check) {
    try { bz_new("/invoices/$iid/comments", ['description' => mb_substr(BZ_CHECK . ': ' . implode('; ', $check), 0, 450), 'show_comment_to_clients' => false]); }
    catch (Throwable $e) { error_log('[booking] zoho comment: ' . $e->getMessage()); $warn[] = 'The check note is on the calendar, but could not be added in Zoho.'; }
  }
  return ['state' => 'made', 'number' => $num, 'id' => $iid, 'check' => $check, 'warn' => $warn, 'older' => $older];
}

function bz_new_customer(string $name, string $phone, string $email, string $billing, array &$check): string {
  [$first, $last] = array_pad(explode(' ', $name, 2), 2, '');
  $phone = bk_phone_dash($phone);
  $person = array_filter(['first_name' => $first, 'last_name' => $last, 'phone' => $phone, 'mobile' => $phone,
                          'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : ''], fn($v) => $v !== '') + ['is_primary_contact' => true];
  $c = ['contact_name' => $name, 'contact_type' => 'customer', 'customer_sub_type' => 'individual', 'payment_terms' => 0, 'payment_terms_label' => 'Due on Receipt',
        'is_taxable' => true, 'tax_id' => BZ_TAX_IDS[BZ_CUSTOMER_TAX], 'contact_persons' => [$person]];
  if ($billing !== '') $c['billing_address'] = ['address' => $billing];
  try { return (string) bz_new('/contacts', $c)['contact']['contact_id']; }
  catch (BzRefused $e) {
    // The exact name is taken by a customer without this phone: don't guess that it is the same person
    if ((int) $e->getCode() !== 3062 && stripos($e->getMessage(), 'already exist') === false) throw $e;
    $c['contact_name'] = trim($name . ' ' . $phone);
    if ($c['contact_name'] === $name) $c['contact_name'] .= ' ' . date('Y-m-d H:i');
    $check['taken'] = 'the name ' . $name . ' is already used in Zoho, so this customer was saved as ' . $c['contact_name'];
    return (string) bz_new('/contacts', $c)['contact']['contact_id'];
  }
}

// ---------------- Called by the booking page ----------------
/** One Zoho job at a time, so two presses (or two days of one job) can't make two drafts. */
function bz_lock() {
  $dir = ($f = bz_file('zoho-draft.lock')) && is_writable(dirname($f)) ? $f : sys_get_temp_dir() . '/bz_zoho-draft.lock';
  $h = @fopen($dir, 'c');
  if (!$h) return null;
  $until = microtime(true) + BZ_SECONDS + 4;
  while (!flock($h, LOCK_EX | LOCK_NB)) { if (microtime(true) > $until) { fclose($h); return false; } usleep(150000); }
  return $h;
}

/**
 * Makes or finds the draft for a booking and writes the number on its calendar entry. Never throws.
 * $create: true = invoice tick on; false = only look for an open draft (tick off). $again = the "Create invoice" button after a failed try.
 */
function bz_run(string $eventId, bool $create, bool $again = false): array {
  if (!BZ_ON) return ['state' => 'off', 'number' => '', 'id' => '', 'check' => [], 'warn' => []];
  @ignore_user_abort(true); @set_time_limit(120); // closing the page must not stop it halfway
  $r = ['state' => 'failed', 'number' => '', 'id' => '', 'check' => [], 'warn' => [], 'error' => ''];
  $lock = null; $ev = null;
  try {
    bz_cfg();
    $lock = bz_lock();
    if ($lock === false) throw new RuntimeException('another booking is still being billed');
    $ev = bk_get_event($eventId); // fresh copy: another press may have finished it while this one waited
    $s = bz_state($ev);
    if (in_array($s['state'], ['made', 'linked'], true) && $s['number'] !== '') return ['state' => $s['state'], 'number' => $s['number'], 'id' => $s['id'], 'check' => $s['check'] !== '' ? [$s['check']] : [], 'warn' => []];
    bz_left(true);
    [$first, $phone] = bk_event_customer($ev);
    $desc = (string) ($ev['description'] ?? ''); $p = $ev['extendedProperties']['private'] ?? [];
    $start = (new DateTimeImmutable($ev['start']['dateTime'] ?? ($ev['start']['date'] ?? 'now'), bk_tz()))->setTimezone(bk_tz());
    $r = bz_job(['name' => bz_desc_get($desc, 'Customer') ?: ($first === 'there' ? '' : $first), 'phone' => $phone, 'email' => preg_match('/\S+@\S+/', bz_desc_get($desc, 'Email'), $m) ? $m[0] : '',
                 'address' => (string) ($ev['location'] ?? '') ?: bz_desc_get($desc, 'Address'), 'date' => $start->format('Y-m-d'),
                 'cust' => (string) ($p['bkZohoId'] ?? ''), 'rename' => ($p['bkZohoName'] ?? '') !== '', 'item' => bz_item($ev), 'price' => bz_price($ev), 'own' => (string) ($p['bkInvOf'] ?? ''), 'newJob' => !empty($p['bkNewJob']), 'before' => (string) ($p['bkInvOld'] ?? ''),
                 // Saved before anything is made. If it can't be saved, nothing is made and "Create invoice" can try again
                 'note' => fn(string $v) => bk_patch_event($eventId, ['extendedProperties' => ['private' => ['bkInvOld' => $v]]])], $create, $again) + ['error' => ''];
  } catch (Throwable $e) {
    error_log('[booking] zoho draft: ' . $e->getMessage());
    $r['error'] = $e->getMessage();
    if (!$create) $r['state'] = 'none';
  }
  // His tick "Change the name in Zoho too": after the draft, so it can never cost the booking its bill. Once done it is not done again.
  $q = $ev['extendedProperties']['private'] ?? []; $renamed = false;
  if ($ev && ($q['bkZohoName'] ?? '') !== '' && ($q['bkZohoId'] ?? '') !== '' && $lock !== false) {
    $why = 'Zoho did not answer';
    if ($r['error'] === '') try { bz_left(true, 7); $why = bz_rename((string) $q['bkZohoId'], (string) ($q['bkZohoWas'] ?? ''), (string) $q['bkZohoName']); }
    catch (Throwable $e) { error_log('[booking] zoho name: ' . $e->getMessage()); $why = $e->getMessage(); }
    $renamed = $why === '' || str_starts_with($why, 'CHANGED|');
    if ($renamed) $r['renamed'] = bz_name((string) $q['bkZohoName']);
    if ($why !== '') $r['check'][] = $renamed ? substr($why, 8) : 'the name in Zoho was NOT changed to ' . bz_name((string) $q['bkZohoName']) . ' (' . $why . ')';
  }
  // Number (or the reason there is none) on the calendar entry
  try {
    $ev = bk_get_event($eventId); // read again, so a note he typed in the meantime is not lost
    $s = bz_state($ev);
    if ($r['number'] === '' && $s['number'] !== '') return ['state' => $s['state'], 'number' => $s['number'], 'id' => $s['id'], 'check' => $s['check'] !== '' ? [$s['check']] : [], 'warn' => []]; // another press made it
    $lines = [];
    if ($r['number'] !== '') $lines[] = BZ_LINE . ': ' . $r['number'];
    elseif ($r['state'] === 'failed') $lines[] = BZ_LINE . ': NOT MADE (' . $r['error'] . ') - open the booking and press "Create invoice"';
    if ($r['check']) $lines[] = BZ_CHECK . ': ' . implode('; ', $r['check']);
    bk_patch_event($eventId, ['description' => bz_desc((string) ($ev['description'] ?? ''), $lines), 'extendedProperties' => ['private' =>
      ['bkInvState' => $r['state'], 'bkInv' => $r['number'], 'bkInvId' => $r['id'], 'bkInvCheck' => $r['check'] ? '1' : ''] + ($renamed ? ['bkZohoName' => ''] : [])]]);
  } catch (Throwable $e) {
    error_log('[booking] zoho number on calendar: ' . $e->getMessage());
    $r['warn'][] = 'The number could not be written on the calendar entry' . ($r['number'] !== '' ? '. Please add ' . $r['number'] . ' yourself.' : '.');
  }
  if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
  return $r;
}

/** Yes/no answers about the connection, for booking-invoice-check.php. Reads only; no customer data in the answer. */
function bz_health(): array {
  $h = ['on' => BZ_ON, 'default_tax' => BZ_DEFAULT_TAX, 'connected' => false, 'read_customers' => false, 'read_invoices' => false, 'tax_ok' => false, 'template_ok' => false, 'scope' => null, 'error' => ''];
  try {
    bz_token(bz_cfg()); $h['connected'] = true;
    $k = ($f = bz_file('zoho-token.json')) && @is_readable($f) ? (array) json_decode((string) file_get_contents($f), true) : [];
    $h['scope'] = ($k['scope'] ?? '') !== '' ? $k['scope'] : null;
    $h['read_customers'] = isset(bz_get('/contacts', ['per_page' => 1])['contacts']);
    $h['read_invoices'] = isset(bz_get('/invoices', ['per_page' => 1, 'status' => 'draft'])['invoices']);
    foreach (bz_get('/settings/taxes')['taxes'] ?? [] as $t) if ((string) $t['tax_id'] === BZ_TAX_IDS[BZ_DEFAULT_TAX]) $h['tax_ok'] = abs((float) $t['tax_percentage'] - (float) BZ_DEFAULT_TAX) < 0.01;
    foreach (bz_get('/invoices/templates')['templates'] ?? [] as $t) if ((string) $t['template_id'] === BZ_TEMPLATE_ID) $h['template_ok'] = true;
  } catch (Throwable $e) { $h['error'] = $e->getMessage(); }
  return $h;
}
