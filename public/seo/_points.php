<?php
// Every page of the website against the owner's own list of 12 points, with its title and description. Reads the page files that stand on this
// server, so a new page or a changed title is here as soon as the website is updated. Nothing is changed on any page.
// Marks: ok (right), bad (missing), look (nobody can measure it: the note says why, and it is never counted as right), na (this page does not need it).
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }

const SE_TITLE_MAX = 60;                         // letters Google has room for
const SE_DESC_MAX = 155;
const SE_POINTS = [1 => 'One keyword, one page', 'Keyword in the name', 'First line and call button', 'Own content', 'Photos', 'Links inside the site', 'Questions and answers for AI', 'Business info for Google', 'Trust', 'Speed', 'On Google', 'Links from other websites'];
const SE_AREA = '/\b(Brampton|Mississauga|Caledon|Vaughan|Toronto|Etobicoke|Oakville|Milton|Markham|GTA|Ontario)\b/i';

function se_root(): string { return bk_mock() && getenv('SEO_MOCK_ROOT') ? (string) getenv('SEO_MOCK_ROOT') : dirname(__DIR__); }
/** The pages that stand on this server: [address => file]. Pages that tell Google to stay away are left out. */
function se_files(): array {
  $root = se_root(); $o = [];
  foreach (['', '/blog', '/shop'] as $d) foreach (glob($root . $d . '/*.html') ?: [] as $f) {
    $head = (string) file_get_contents($f, false, null, 0, 60000); $cut = stripos($head, '</head>'); if ($cut !== false) $head = substr($head, 0, $cut);
    if (preg_match('/<meta[^>]+name="?robots"?[^>]*noindex/i', $head) || stripos($head, 'http-equiv="refresh"') !== false || basename($f) === '404.html') continue;
    $o['https://' . SE_HOST . $d . '/' . (basename($f) === 'index.html' ? '' : basename($f))] = $f;
  }
  ksort($o); return $o;
}
/** Words that carry the meaning, without endings, so that "Plumbers in Brampton" is "brampton plumber". */
function se_words(string $s): array {
  $s = str_replace(['reverse osmosis', 'garbage disposal'], ['ro', 'garburator'], mb_strtolower($s)); $w = preg_split('/[^\p{L}\p{N}]+/u', str_replace(['reverse-osmosis', 'garbage-disposal'], ['ro', 'garburator'], $s), -1, PREG_SPLIT_NO_EMPTY); $o = [];
  foreach ($w as $x) if (!in_array($x, ['in', 'the', 'a', 'an', 'for', 'of', 'and', 'on', 'to', 'your', 'ontario', 'with'], true)) $o[] = mb_strlen($x) > 3 ? preg_replace('/s$/', '', $x) : $x;
  return array_values(array_unique($o));
}
function se_same(string $s): string { $w = se_words($s); sort($w); return implode(' ', $w); }
/** How much of a keyword stands in a text, 0 to 1. The city is left out unless asked for. "Install" and "installation" are the same word here. */
function se_in(string $key, string $text, bool $city = false): float {
  $k = se_words($key); if (!$city && count($k) > 1) $k = array_values(array_diff($k, ['brampton', 'service', 'system'])) ?: $k; if (!$k) return 0; $t = se_words($text); $n = 0;
  foreach ($k as $x) foreach ($t as $y) if ($x === $y || (($l = min(mb_strlen($x), mb_strlen($y))) >= 5 && mb_substr($x, 0, $l - 2) === mb_substr($y, 0, $l - 2)) || (mb_strlen($x) >= 7 && mb_substr($x, 0, 6) === mb_substr($y, 0, 6))) { $n++; break; }
  return $n / count($k);
}
/** What stands on one page. */
function se_read_page(string $u, string $file): array {
  $html = (string) file_get_contents($file); $d = new DOMDocument(); $e = libxml_use_internal_errors(true); $d->loadHTML('<?xml encoding="UTF-8">' . $html); libxml_clear_errors(); libxml_use_internal_errors($e);
  $x = new DOMXPath($d); $sp = fn($s) => trim(preg_replace('/\s+/u', ' ', (string) $s)); $t = fn($q) => ($n = $x->query($q)->item(0)) ? $sp($n->nodeValue) : '';
  $f = ['u' => $u, 'title' => $t('//head/title'), 'desc' => $t('//meta[@name="description"]/@content'), 'name' => $t('//h1'), 'key' => '', 'types' => [], 'served' => false, 'badld' => 0, 'qa' => []];
  $walk = function ($j) use (&$walk, &$f) {
    if (!is_array($j)) return;
    foreach ((array) ($j['@type'] ?? []) as $k) $f['types'][$k] = 1;
    if (!empty($j['areaServed'])) $f['served'] = true; if (!empty($j['serviceType'])) $f['types']['Service'] = 1;
    if (($j['@type'] ?? '') === 'Question') $f['qa'][] = count(preg_split('/\s+/u', trim(strip_tags((string) ($j['acceptedAnswer']['text'] ?? ''))), -1, PREG_SPLIT_NO_EMPTY));
    foreach ($j as $v) $walk($v);
  };
  foreach ($x->query('//script[@type="application/ld+json"]') as $s) { $j = json_decode($s->nodeValue, true); if ($j === null) $f['badld']++; else { $walk($j); if (is_string($j['keywords'] ?? null)) $f['key'] = trim($j['keywords']); } }
  $f['types'] = array_keys($f['types']);
  $out = 'not(ancestor-or-self::header or ancestor-or-self::footer or ancestor-or-self::nav)'; $txt = 'not(ancestor::script or ancestor::style or ancestor::noscript or ancestor::template)';
  $f['first'] = ''; foreach ($x->query("//h1/following::p[$out]") as $p) if (count(preg_split('/\s+/u', $s = $sp($p->nodeValue), -1, PREG_SPLIT_NO_EMPTY)) >= 6) { $f['first'] = $s; break; }
  $body = ''; foreach ($x->query("//body//text()[$out and $txt]") as $n) $body .= ' ' . $n->nodeValue; $all = ''; foreach ($x->query("//body//text()[$txt]") as $n) $all .= ' ' . $n->nodeValue;
  $f['words'] = (int) preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\'’-]*/u', $body); $f['price'] = (bool) preg_match('/\$\s?\d/', $body); $f['area'] = (bool) preg_match(SE_AREA, $body);
  $f['licence'] = (bool) preg_match('/licen[cs]ed?\b|ECRA/i', $all); $f['review'] = (bool) preg_match('/Google reviews?|customer reviews|★/iu', $all); $f['brand'] = stripos($all, 'Fateh Plumbing & Electric') !== false;
  $f['tel'] = []; foreach ($x->query('//a[starts-with(@href,"tel:")]') as $a) $f['tel'][substr(preg_replace('/\D/', '', $a->getAttribute('href')), -10)] = 1; $f['tel'] = array_keys($f['tel']);
  $f['cart'] = $x->query('//button[contains(translate(.,"ADTOCR","adtocr"),"add to cart")]')->length > 0;
  $base = se_url($t('//head/base/@href'), $u) ?: $u; $f['links'] = $f['in'] = [];
  foreach ($x->query('//a[@href]') as $a) if (($l = se_url($a->getAttribute('href'), $base)) !== '' && $l !== $u) $f['links'][$l] = 1;
  foreach ($x->query("//a[@href][$out]") as $a) if (($l = se_url($a->getAttribute('href'), $base)) !== '' && $l !== $u) $f['in'][$l] = mb_substr(trim(($f['in'][$l] ?? '') . ' ' . $sp($a->nodeValue)), 0, 300);
  $f['links'] = array_keys($f['links']); $f['img'] = [];
  foreach ($x->query("//img[@src][$out and $txt]") as $i) {
    $src = $i->getAttribute('src'); $w = (int) $i->getAttribute('width'); $alt = trim($i->getAttribute('alt'));
    if (preg_match('/\.svg|^data:|logo|icon|badge/i', $src) || ($w && $w < 90) || isset($f['img'][$src]) || ($alt === '' && $i->hasAttribute('alt') && ($x->query('ancestor::a|ancestor::button', $i)->length || str_contains($u, '/shop/')))) continue;   // an empty description is right for a picture beside a named link
    $own = se_url($src, $base); $path = $own ? se_root() . rawurldecode((string) parse_url($own, PHP_URL_PATH)) : '';
    $f['img'][$src] = [$own !== '', $alt !== '', $path && is_file($path) ? (int) round(filesize($path) / 1024) : 0, (bool) preg_match('/[a-z]{3,}[-_ ][a-z]{2,}/i', preg_replace('/\.\w+$/', '', basename((string) parse_url($src, PHP_URL_PATH)))) && !preg_match('/^(img|dsc|image|photo|screenshot|whatsapp)[-_ ]?[\d(]/i', basename($src))];
  }
  $f['img'] = array_values($f['img']);
  return $f;
}
function se_kind(array $f): string {
  $p = (string) parse_url($f['u'], PHP_URL_PATH);
  if ($p === '/') return 'home';
  if (str_starts_with($p, '/shop/')) return in_array('Product', $f['types'], true) ? 'product' : 'list';
  if (str_starts_with($p, '/blog/')) return 'blog';
  if (str_ends_with($p, '-calculator.html')) return 'tool';
  return se_main($f)[1] === 'none' || preg_match('/careers|co-op/', $p) ? 'info' : 'service';
}
/** All pages with their 12 points: [path => ['t' title, 'd' description, 'n' name, 'main', 'k' kind, 'map' in the site map, 'st' the 12 marks, 'li' [point => [[mark, words], ..]]]]. */
function se_points(): array {
  $files = se_files(); $r = se_read('seo-report.json'); if (!$files) return [];
  $sig = md5(json_encode([array_map('md5_file', $files), $r['made'] ?? 0, md5_file(__FILE__), md5_file(__DIR__ . '/_keywords.php'), array_map(fn($s) => @md5_file(se_root() . $s), SE_SITEMAPS)]));
  if (($c = se_read('seo-points.json')) && ($c['sig'] ?? '') === $sig) return $c['pages'];
  $map = []; foreach (SE_SITEMAPS as $s) if (preg_match_all('#<loc>\s*([^<]+?)\s*</loc>#', (string) @file_get_contents(se_root() . $s), $m)) foreach ($m[1] as $u) $map[se_url(html_entity_decode($u))] = 1;
  $P = []; foreach ($files as $u => $f) $P[$u] = se_read_page($u, $f);
  $path = fn($u) => (string) parse_url($u, PHP_URL_PATH); $nm = fn($u) => se_name($P[$u]);
  $tel = []; $title = $desc = $main = $from = []; $R = []; foreach ($r['pages'] ?? [] as $n => $p) $R[$p['u']] = $p + ['no' => $n];
  foreach ($P as $u => $f) {
    foreach ($f['tel'] as $x) $tel[$x] = ($tel[$x] ?? 0) + 1;
    if ($f['title'] !== '') $title[mb_strtolower($f['title'])][] = $u; if ($f['desc'] !== '') $desc[mb_strtolower($f['desc'])][] = $u;
    if (($k = se_main($f))[1] === 'ok' && se_kind($f) !== 'product') $main[se_same($k[0])][] = $u;
    foreach ($f['in'] as $l => $words) $from[$l][$u] = $words;
  }
  arsort($tel); $phone = (string) array_key_first($tel); $home = 'https://' . SE_HOST . '/'; $dead = []; foreach ($r['broken'] ?? [] as $b) foreach ($b['on'] as $u) $dead[$u][] = $b['to'];
  $shown = []; foreach ($r['on'] ?? [] as $x) if ($x[0] >= 0 && $x[3] >= 3) $shown[se_same($x[1])][] = $x;
  $ok = ($r['google']['state'] ?? '') === 'ok'; $out = [];
  foreach ($P as $u => $f) {
    $k = se_kind($f); [$key, $st] = se_main($f); $has = $st === 'ok'; $L = []; $mark = []; $is = fn(...$x) => in_array($k, $x, true);
    $set = function (int $n, array $lines, string $all = '') use (&$L, &$mark) { $lines = array_values(array_filter($lines)); $s = array_column($lines, 0); $L[$n] = $lines; $mark[$n] = !$lines ? 'na' : (in_array('bad', $s, true) ? 'bad' : ($all ?: (in_array('ok', $s, true) ? 'ok' : 'look'))); };
    $yes = fn(bool $b, string $good, string $bad) => $b ? ['ok', $good] : ['bad', $bad];
    // 1. One keyword, one page
    if ($is('info') || $st === 'none') $set(1, []);
    elseif (!$has) $set(1, [['look', 'The title does not say one clear keyword.']]);
    else {
      $twin = array_values(array_diff($main[se_same($key)] ?? [], [$u])); $own = $other = null;
      foreach ($shown[se_same($key)] ?? [] as $x) { if (($r['pages'][$x[0]]['u'] ?? '') === $u) { if (!$own || $x[3] > $own[3]) $own = $x; } elseif (!$other || $x[4] < $other[4]) $other = $x; }
      $lost = $other && (!$own || $other[4] < $own[4]) ? $other : null; $no = $lost ? $r['pages'][$lost[0]] : null;
      $set(1, [$is('product') ? null : $yes(!$twin, 'No other page is made for “' . $key . '”.', '“' . $key . '” is also the keyword of: ' . implode(', ', array_map($nm, array_slice($twin, 0, 3))) . '.'),
        $no ? ['bad', 'Google shows another page first: ' . $no['n'] . ' (place ' . round($lost[4]) . '). This page ' . ($own ? 'is at place ' . round($own[4]) . '.' : 'does not show.')] : ($own ? ['ok', 'Google shows this page first, at place ' . round($own[4]) . '.'] : null)]);
    }
    // 2. Keyword in the title, the heading and the address, and the two lengths
    $tl = mb_strlen($f['title']); $dl = mb_strlen($f['desc']); $same = fn($a, $s) => count($a[mb_strtolower($s)] ?? []) > 1;
    $set(2, [$has ? $yes(se_in($key, $f['title']) >= 1, 'The keyword is in the title.', 'The title does not have all words of “' . $key . '”.') : null,
      $f['name'] === '' ? ['bad', 'The page has no main heading.'] : ($has ? $yes(se_in($key, $f['name']) >= 1, 'The keyword is in the main heading.', 'The main heading does not have all words of “' . $key . '”: “' . $f['name'] . '”.') : null),
      $has && !$is('home') ? $yes(se_in($key, str_replace('/', ' ', $path($u))) >= 0.5, 'The keyword is in the address.', 'The address does not have the keyword.') : null,
      !$tl ? ['bad', 'No title.'] : $yes($tl <= SE_TITLE_MAX, "Title has $tl letters, that fits.", "Title has $tl letters. Google has room for about " . SE_TITLE_MAX . '.'), $tl && $same($title, $f['title']) ? ['bad', 'Another page has the same title.'] : null,
      !$dl ? ['bad', 'No description.'] : $yes($dl <= SE_DESC_MAX, "Description has $dl letters, that fits.", "Description has $dl letters. Google has room for about " . SE_DESC_MAX . '.'), $dl && $same($desc, $f['desc']) ? ['bad', 'Another page has the same description.'] : null]);
    // 3. First line and call button
    $set(3, $is('info', 'list') ? [] : [$has && !$is('product') ? $yes($f['first'] !== '' && se_in($key, $f['first']) >= 0.5, 'The first line says what the page is about.', 'The first line does not name “' . $key . '”.') : null,
      $is('product') ? $yes($f['cart'] || $f['tel'], 'There is a button to order or call.', 'No button to order or call.') : ($is('tool') ? null : $yes((bool) $f['tel'], 'There is a call button.', 'No call button.'))]);
    // 4. Own content
    $few = $is('blog') ? 300 : 250;
    $set(4, $is('info', 'list', 'tool') ? [] : [$is('product') ? null : $yes($f['words'] >= $few, 'Enough text: ' . number_format($f['words']) . ' words.', 'Little text: ' . $f['words'] . ' words. Aim for more than ' . $few . '.'),
      $is('service', 'product') ? $yes($f['price'], 'A price is on the page.', 'No price on the page.') : null, $is('service', 'home') ? $yes($f['area'], 'Your area is named.', 'No city or area is named.') : null,
      ['look', 'Is it your own real work and words? A computer can not judge that, so read it yourself.']], 'look');
    // 5. Photos
    $img = $f['img']; $c = fn($t) => count(array_filter($img, $t)); $ph = fn(int $n) => $n . ($n === 1 ? ' photo' : ' photos'); $big = $c(fn($i) => $i[2] > 300); $kb = $img ? max(array_column($img, 2)) : 0;
    if (!$img) $set(5, $is('service', 'home', 'blog', 'product') ? [['bad', 'No photo on the page.']] : []);
    else { $stock = $c(fn($i) => !$i[0]); $alt = $c(fn($i) => !$i[1]); $file = $c(fn($i) => $i[0] && !$i[3]);
      $set(5, [$stock ? ['bad', $ph($stock) . ' from a stock photo website, not your own.'] : ['ok', 'All ' . $ph(count($img)) . ' come from your own website.'], $yes(!$alt, 'Every photo has a description.', $ph($alt) . ' without a description.'), $stock < count($img) ? $yes(!$file, 'The file names say what the photo shows.', $ph($file) . ' with a file name that says nothing.') : null,
        $stock < count($img) ? $yes(!$big, 'Light photos' . ($kb ? ", the largest is $kb KB." : '.'), $ph($big) . " over 300 KB, the largest is $kb KB.") : null, $stock ? null : ['look', 'Did you take them yourself? Only you know that.']]); }
    // 6. Links inside the site
    $l = $from[$u] ?? []; unset($l[$u]); $n = count($l); $by = $has ? count(array_filter($l, fn($w) => se_in($key, $w) >= 0.6)) : 0;
    $set(6, $is('home') ? [] : [$is('service') ? $yes(in_array($u, $P[$home]['links'] ?? [], true), 'The home page links to it.', 'The home page does not link to it.') : null,
      $yes($n > 0, $n . ($n === 1 ? ' page links' : ' pages link') . ' to it in the text.', 'No page links to it in its text' . (array_filter($P, fn($q) => in_array($u, $q['links'], true)) ? ', only the menu or footer does.' : '.')), $has && $n ? $yes($by > 0, 'The link words name the keyword.', 'No link names the keyword in its words.') : null]);
    // 7. Questions and answers
    $q = $f['qa']; $long = $q ? max($q) : 0;
    $set(7, $is('info', 'list', 'product') ? [] : [$yes((bool) $q, count($q) . ' questions with answers.', 'No questions with answers on the page.'), $q ? $yes($long <= 80, "Short answers, the longest has $long words.", "The longest answer has $long words. AI likes them short, up to 80.") : null]);
    // 8. Business info for Google (schema)
    $ty = fn(...$x) => (bool) array_intersect($f['types'], $x);
    $set(8, $is('info') ? [] : [$f['badld'] ? ['bad', 'The hidden info has a mistake in it.'] : null,
      $is('service', 'home') ? $yes($ty('Plumber', 'Electrician', 'LocalBusiness', 'HomeAndConstructionBusiness'), 'Your business is described.', 'Your business is not described.') : null, $is('service') ? $yes($ty('Service'), 'The service is described.', 'The service is not described.') : null, $is('service', 'home') ? $yes($f['served'], 'Your area is described.', 'Your area is not described.') : null,
      $is('product') ? $yes($ty('Product') && $ty('Offer', 'AggregateOffer'), 'The product and its price are described.', 'The product or its price is not described.') : null, $is('blog') ? $yes($ty('Article', 'BlogPosting'), 'It is described as an article.', 'It is not described as an article.') : null,
      $is('tool') ? $yes($ty('WebApplication', 'SoftwareApplication'), 'It is described as a calculator.', 'It is not described as a calculator.') : null, $is('list') ? $yes((bool) $f['types'], 'The page is described.', 'No hidden info on the page.') : null]);
    // 9. Trust
    $odd = array_values(array_diff($f['tel'], [$phone]));
    $set(9, [$is('info', 'tool') ? null : $yes($f['review'], 'Reviews are named.', 'Reviews are not named.'), $is('info', 'tool') ? null : $yes($f['licence'], 'Your licence is named.', 'Your licence is not named.'), $yes($f['brand'], 'The business name is right.', 'The business name is missing.'),
      $f['tel'] ? $yes(!$odd, 'Same phone number as on every page.', 'A different phone number is on this page.') : null, ['look', 'Facebook and other websites are not checked here. Look there yourself.']]);
    // 10. Speed
    $g = $R[$u] ?? null; $x = count($dead[$u] ?? []);
    $set(10, [$g ? $yes(!$x, 'No broken link.', $x . ($x === 1 ? ' link goes nowhere.' : ' links go nowhere.')) : null, $g && in_array('slow', $g['bad'], true) ? ['bad', 'It took more than 3 seconds to answer.'] : null, ['look', 'Phone speed is not measured yet. Google’s free speed tool has to be switched on first.']], 'look');
    // 11. On Google
    $set(11, [$yes(isset($map[$u]), 'It is in the site map.', 'It is not in the site map.'), !$g || $g['on'] === null || !$ok ? ['look', 'Google has not been asked yet. That is done once a week.'] : ($g['on'] ? ['ok', 'It is on Google.'] : ['bad', 'It is not on Google yet.'])], !$g || $g['on'] === null || !$ok ? 'look' : '');
    // 12. Links from other websites
    $set(12, $is('info', 'list', 'product') ? [] : [['look', 'Google does not give this list to other programs. See it yourself in Search Console, under Links.']]);
    ksort($mark); ksort($L);
    $out[$path($u)] = ['n' => se_name($f), 't' => $f['title'], 'd' => $f['desc'], 'main' => se_main($f), 'k' => $k, 'map' => isset($map[$u]), 'twt' => $tl && $same($title, $f['title']), 'twd' => $dl && $same($desc, $f['desc']), 'st' => array_values($mark), 'li' => array_values($L)];
  }
  se_write('seo-points.json', ['sig' => $sig, 'pages' => $out]);
  return $out;
}
