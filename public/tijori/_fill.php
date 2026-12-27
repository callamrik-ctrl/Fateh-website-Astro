<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }
// Turns a read statement into new rows for its tab. Only works out what to write; bank rows that are there are never changed. No private data here.
const FILL_NEW = 'New name: check the category';

/** What stays the same from month to month in the bank's own words. */
function st_key(array $lines, int $amount): string {
  $l = [];
  foreach ($lines as $x) {
    if (str_contains($x, '@')) continue;                                   // foreign currency rate
    $x = preg_replace('/\s{2,}.*$/', '', trim($x) === '' ? '' : preg_replace('/^(E-TRANSFER|CHEQUE|DEPOSIT|RETAIL PURCHASE|INTERNET \w+(?: PAY)?|ABM DEPOSIT|VISA DEBIT RETAIL)\s{2,}/', '$1 ', $x));
    if (preg_match('/^\d{4}\*+\d+$/', $x)) continue;                       // card number
    $x = preg_replace('/\*([A-Z]{3,})\d{4,}\b/', ' $1', strtoupper($x));       // GOOGLE *ADS4147941982 -> GOOGLE ADS
    $x = preg_replace(['/\*(?=[A-Z0-9]*\d)[A-Z0-9]{8,}\b(?<!BILL)/', '/#?\d{3,}/', '/[#*\s]+$/'], ['', '', ''], strtoupper($x));
    $x = trim(preg_replace('/\s+/', ' ', $x));
    if ($x !== '') $l[] = $x;
  }
  if (isset($l[0]) && preg_match('/^CHEQUE\b/', $l[0])) $l = ['CHEQUE'];
  return ($amount > 0 ? '+' : '-') . implode('|', $l);
}
/** The shop's name alone, so a shop known from one card is known on every card. */
function st_shop(string $key): string {
  $p = explode('|', substr($key, 1));
  if (preg_match('/^(E-TRANSFER|CHEQUE|INTERNET|PREAUTHORIZED|DEBIT MEMO|CREDIT MEMO|MISC|PAY$|SERVICE|ACC FEE|DEPOSIT|ABM|ATM|PRE AUTHORIZED)/', $p[0])) return '';
  return $key[0] . (count($p) > 1 && preg_match('/PURCHASE/', $p[0]) ? $p[1] : $p[0]);
}
function st_title(string $s): string {
  $s = trim(preg_replace('/\s{2,}.*$/', '', trim($s)));
  return $s === mb_strtoupper($s) ? mb_convert_case(mb_strtolower($s), MB_CASE_TITLE) : ucfirst($s);
}

/** Pairs each statement entry with a row that is already in the tab. Returns [entry index => tab index]. Exact day first, then one day off inside the period. */
function st_pair(array $st, array $tab, int $days = 1): array {   // the same day first, then up to $days apart (typed by hand from the bank's list)
  $hit = []; $used = [];
  foreach (range(0, $days) as $off) foreach ($st['rows'] as $i => $r) {
    if (isset($hit[$i])) continue;
    $best = null;
    foreach ($tab as $k => $t) {
      if (isset($used[$k]) || $t['cents'] !== abs($r['amount'])) continue;
      $gap = abs((strtotime($t['date'] . ' UTC') - strtotime($r['date'] . ' UTC')) / 86400);
      if ($gap > $off || ($off && ($t['date'] < $st['from'] || $t['date'] > $st['to']))) continue;
      $score = ($t['type'] === 'Expense' ? $r['amount'] < 0 : (in_array($t['type'], ['Income', 'Refund'], true) ? $r['amount'] > 0 : true)) ? 0 : 1;
      if ($score && $off) continue;
      if ($best === null || $score < $best[0]) $best = [$score, $k];
      if ($best[0] === 0) break;
    }
    if ($best !== null) { $hit[$i] = $best[1]; $used[$best[1]] = true; }
  }
  return $hit;
}
/** Learns names and categories from a statement whose entries are already in the tab. */
function st_learn(array &$known, string $acct, array $st, array $tab): int {
  $n = 0;
  foreach (st_pair($st, $tab) as $i => $k) {
    $r = $st['rows'][$i]; $t = $tab[$k];
    if ($t['type'] === 'Expense' ? $r['amount'] > 0 : (in_array($t['type'], ['Income', 'Refund'], true) && $r['amount'] < 0)) continue;
    $key = st_key($r['lines'], $r['amount']); $v = [$t['name'], $t['cat'], $t['type'], $t['bp'], $t['date']];
    foreach (["$acct\t$key", ($s = st_shop($key)) !== '' ? "*\t$s" : ''] as $id) if ($id !== '' && ($known[$id][4] ?? '') <= $t['date']) { $known[$id] = $v; $n++; }
  }
  return $n;
}
/** The owner's own corrections of rows this job wrote: a name or category changed in the tab counts from now on. $seen = [[tab, key, date, cents, name, category]]. */
function st_relearn(array &$known, array &$seen, array $rows): int {
  $n = 0;
  foreach ($seen as &$x) {
    [$acct, $key, $day, $cents, $name, $cat] = $x; $hit = [];
    foreach ($rows[$acct] ?? [] as $t) if ($t['date'] === $day && $t['cents'] === $cents) $hit[] = $t;
    if (count($hit) !== 1 || ($hit[0]['name'] === $name && $hit[0]['cat'] === $cat)) continue;   // two alike on one day: can't tell which
    $t = $hit[0]; $v = [$t['name'], $t['cat'], $t['type'], $t['bp'], $t['date']];
    foreach (["$acct\t$key", ($s = st_shop($key)) !== '' ? "*\t$s" : ''] as $id) if ($id !== '' && ($known[$id][4] ?? '') <= $t['date']) $known[$id] = $v;
    $x[4] = $t['name']; $x[5] = $t['cat']; $n++;
  }
  return $n;
}
/** [name, category, type, business or personal, check note] for one entry. $cards = [tab => [rows, is business]] to tell which card a payment went to. */
function st_name(array $r, string $acct, bool $business, bool $owed, array $known, array $cards): array {
  $key = st_key($r['lines'], $r['amount']); $in = $r['amount'] > 0; $bp = $business ? 'Business' : 'Personal';
  $first = strtoupper($r['lines'][0] ?? '');
  if (!$owed && !$in && str_contains($key, 'CIBC CARD PRODUCTS')) {
    foreach ($cards as $tab => [$rows, $biz]) foreach ($rows as $t)
      if ($t['type'] === 'Transfer' && $t['cents'] === abs($r['amount']) && abs(strtotime($t['date']) - strtotime($r['date'])) <= 6 * 86400) return ["$tab payment", 'Transfer', 'Transfer', $biz ? 'Business' : 'Personal', ''];
    return ['CIBC Visa payment', 'Transfer', 'Transfer', 'Personal', ''];
  }
  $k = $known["$acct\t$key"] ?? null;
  if (preg_match('/^CHEQUE\b/', $first)) {
    preg_match_all('/\b\d{1,5}\b/', $first, $m);
    return ['Cheque ' . ($m[0][0] ?? ''), $k[1] ?? 'Cheques', $k[2] ?? 'Expense', $bp, $business && $k ? '' : 'Cheque: what was it for?'];
  }
  if ($k) return [$k[0], $k[1], $k[2], $k[3], ''];
  if ($s = st_shop($key)) if ($k = $known["*\t$s"] ?? null) return [$k[0], $k[1], $k[2], $business ? 'Business' : $k[3], ''];
  if ($in && $owed && ($s = st_shop($key)) && ($k = $known["$acct\t-" . substr($key, 1)] ?? $known["*\t-" . substr($s, 1)] ?? null) && $k[2] === 'Expense')
    return [preg_replace('/ \(refund\)$/', '', $k[0]) . ' (refund)', $k[1], 'Refund', $k[3], ''];   // money back from a shop that is known
  if (str_starts_with($first, 'E-TRANSFER')) {
    $who = st_title($r['lines'][1] ?? '') ?: 'unknown';
    if ($in) return ["E-transfer from $who", 'Income', 'Income', $bp, $business ? '' : FILL_NEW];
    return ["E-transfer to $who", $business ? 'Payments to people' : 'Other', 'Expense', $bp, FILL_NEW];
  }
  if ($owed && $in && preg_match('/PAYMENT/', $first)) return ['Card payment', 'Transfer', 'Transfer', 'Personal', ''];
  $shop = str_contains($first, 'PURCHASE') || preg_match('/^(PREAUTHORIZED|MISC|DEBIT MEMO|CREDIT MEMO|INTERNET BILL|PAY$)/', $first) ? (end($r['lines']) ?: $first) : ($r['lines'][0] ?? '');
  if (preg_match('/^\d{4}\*+\d+$/', $shop)) $shop = $r['lines'][count($r['lines']) - 2] ?? $shop;
  if (preg_match('/SERVICE CHARGE|\bFEE\b|INTEREST/', $first)) return [st_title($first), 'Fees & interest', $in ? 'Refund' : 'Expense', $bp, ''];
  return [st_title(preg_replace('/\s*#?\d{4,}\s*$/', '', $shop)), $in ? ($owed ? 'Other' : 'Income') : 'Other', $in ? ($owed ? 'Refund' : 'Income') : 'Expense', $bp, FILL_NEW];
}

function st_serial(string $day): int { return (int) round(strtotime($day . ' 00:00:00 UTC') / 86400) + 25569; }
/** Cells of one row as three blocks: A, C:J, L. Columns B, K and M hold the tab's own formulas and are never written. */
function st_blocks(int $sheetId, int $row, array $t): array {
  $v = fn($x) => $x === '' || $x === null ? new stdClass : ['userEnteredValue' => is_bool($x) ? ['boolValue' => $x] : (is_int($x) || is_float($x) ? ['numberValue' => $x] : ['stringValue' => (string) $x])];
  $fmt = fn($x, $type, $pat) => (array) $v($x) + ['userEnteredFormat' => ['numberFormat' => ['type' => $type, 'pattern' => $pat]]];
  $list = ['condition' => ['type' => 'ONE_OF_LIST', 'values' => array_map(fn($q) => ['userEnteredValue' => $q], ['Expense', 'Transfer', 'Income'])], 'showCustomUi' => true];
  $put = fn($col, $cells) => ['updateCells' => ['start' => ['sheetId' => $sheetId, 'rowIndex' => $row - 1, 'columnIndex' => $col], 'rows' => [['values' => $cells]], 'fields' => 'userEnteredValue,userEnteredFormat.numberFormat,dataValidation']];
  return [
    $put(0, [$fmt(st_serial($t['date']), 'DATE', 'mmm d, yyyy')]),
    $put(2, [$v($t['acct']), $v($t['name']), $v($t['cat']), $fmt($t['cents'] / 100, 'CURRENCY', '$#,##0.00'), (array) $v($t['type']) + ['dataValidation' => $list], $v($t['bp']), $v($t['note']),
      (array) $v((bool) $t['done']) + ['dataValidation' => ['condition' => ['type' => 'BOOLEAN']]]]),
    $put(11, [$fmt($t['bal'], 'CURRENCY', '$#,##0.00')]),
  ];
}
/** One all-or-nothing set of requests that adds $new (newest first) to a tab whose rows (newest first, first one in row 2) are $tab. */
function st_requests(int $sheetId, array $tab, array $new): array {
  if (!$new) return [];
  if (count($tab) < 2) throw new RuntimeException('The tab is too short.');
  $at = [];
  foreach ($new as $n) { $k = 0; while ($k < count($tab) && $tab[$k]['date'] > $n['date']) $k++; $at[$k][] = $n; }
  krsort($at); $req = []; $ins = fn($i, $n) => ['insertDimension' => ['range' => ['sheetId' => $sheetId, 'dimension' => 'ROWS', 'startIndex' => $i, 'endIndex' => $i + $n], 'inheritFromBefore' => true]];
  foreach ($at as $k => $l) if ($k >= 2) {
    $req[] = $ins($k + 1, count($l));
    foreach ($l as $j => $t) array_push($req, ...st_blocks($sheetId, $k + 2 + $j, $t));
  }
  // Rows 2 and 3 carry the tab's formulas, so nothing is inserted above row 4: the two newest entries move down instead.
  $head = array_merge($at[0] ?? [], [$tab[0]], $at[1] ?? [], [$tab[1]]); $n = count($head) - 2;
  if ($n) { $req[] = $ins(3, $n); foreach ($head as $j => $t) array_push($req, ...st_blocks($sheetId, 2 + $j, $t)); }
  return $req;
}
/** Tab values (A:L, unformatted, header first) -> rows. */
function st_tab(array $values): array {
  $out = [];
  foreach (array_slice($values, 1) as $i => $r) {
    if (!is_numeric($r[0] ?? null) || !is_numeric($r[5] ?? null)) { if (trim(implode('', array_map('strval', array_slice($r, 0, 6)))) === '') break; throw new RuntimeException('Row ' . ($i + 2) . ' of the tab can not be read.'); }
    $out[] = ['date' => gmdate('Y-m-d', (int) round((floor($r[0]) - 25569) * 86400)), 'acct' => (string) ($r[2] ?? ''), 'name' => (string) ($r[3] ?? ''), 'cat' => (string) ($r[4] ?? ''), 'cents' => (int) round($r[5] * 100),
      'type' => (string) ($r[6] ?? ''), 'bp' => (string) ($r[7] ?? ''), 'note' => (string) ($r[8] ?? ''), 'done' => ($r[9] ?? false) === true, 'bal' => is_numeric($r[11] ?? null) ? $r[11] + 0 : ''];
  }
  return $out;
}
/** What a statement means for its tab: ['new' => rows newest first, 'same' => count, 'gap' => text, 'covered' => bool]. */
function st_plan(array $st, string $acct, bool $business, array $tab, array $known, array $cards): array {
  if ($st['to'] <= $tab[0]['date'] && $st['to'] !== $tab[0]['date']) $covered = true; else $covered = false;
  $pair = st_pair($st, $tab, 4); $new = [];
  if ($covered || count($pair) === count($st['rows'])) return ['new' => [], 'same' => count($pair), 'gap' => '', 'covered' => true];
  $owed = !empty($st['owed']); $sign = 1;
  if ($owed) foreach ($tab as $t) if (is_numeric($t['bal']) && abs($t['bal']) > 0.004) { $sign = $t['bal'] < 0 ? -1 : 1; break; }   // one card tab shows what is owed as a minus
  $hasBal = $tab[0]['bal'] !== '';
  foreach ($st['rows'] as $i => $r) if (!isset($pair[$i])) {
    [$name, $cat, $type, $bp, $note] = st_name($r, $acct, $business, $owed, $known, $cards);
    $new[] = ['key' => st_key($r['lines'], $r['amount']), 'date' => $r['date'], 'acct' => $acct, 'name' => $name, 'cat' => $cat, 'cents' => abs($r['amount']), 'type' => $type, 'bp' => $bp, 'note' => $note, 'done' => false, 'bal' => $hasBal ? round($sign * $r['balance'] / 100, 2) + 0 : ''];
  }
  $gap = '';
  foreach ($tab as $t) if ($t['date'] < $st['from']) { if (!$owed && $hasBal && is_numeric($t['bal']) && (int) round($t['bal'] * 100) !== $st['open']) $gap = 'An earlier statement seems to be missing.'; elseif (strtotime($st['from']) - strtotime($t['date']) > 45 * 86400) $gap = 'An earlier statement may be missing.'; break; }
  // Rows of the tab in the middle of the period that the bank does not have: said, never changed.
  $used = array_flip($pair); $x = 0; $lo = date('Y-m-d', strtotime($st['from']) + 4 * 86400); $hi = date('Y-m-d', strtotime($st['to']) - 5 * 86400);
  foreach ($tab as $k => $t) if (!isset($used[$k]) && $t['date'] >= $lo && $t['date'] <= $hi) $x++;
  if ($x) $gap = trim("$gap $x entries in the tab are not in this statement, please look.");
  return ['new' => array_reverse($new), 'same' => count($pair), 'gap' => $gap, 'covered' => false];
}
