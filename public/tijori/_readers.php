<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }
// Reads a CIBC chequing "CIBC Account Statement" PDF (personal or business) without any outside program. Data only, no secrets.

/** Every piece of text with its place: [page, y, x, text]. Streams stand in page order in these files. */
function pdf_items(string $pdf): array {
  $out = []; $page = 0; $at = 0;
  $ebcdic = strpos(substr($pdf, 0, 40), "\xc5\xd9\xd5\xc9\xc5") !== false;   // Scotiabank files are written in mainframe letters
  while (preg_match('/stream\r?\n/', $pdf, $m, PREG_OFFSET_CAPTURE, $at)) {
    $from = $m[0][1] + strlen($m[0][0]); $end = strpos($pdf, 'endstream', $from);
    if ($end === false) break;
    $at = $end + 9;
    $s = @gzuncompress(rtrim(substr($pdf, $from, $end - $from), "\r\n"));
    if ($s === false) $s = @gzuncompress(substr($pdf, $from, $end - $from));
    if ($s === false || strpos($s, 'BT') === false) continue;
    $page++; $x = $y = 0.0; $lx = $ly = 0.0;
    preg_match_all('/([-\d.]+) ([-\d.]+) ([-\d.]+) ([-\d.]+) ([-\d.]+) ([-\d.]+) Tm|([-\d.]+) ([-\d.]+) Td|\(((?:\\\\.|[^\\\\()])*)\)\s*Tj|\[((?:\s*\((?:\\\\.|[^\\\\()])*\)\s*[-\d.]*)+)\s*\]\s*TJ/s', $s, $t, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
    foreach ($t as $k) {
      if ($k[1] !== null) { $x = (float) $k[5]; $y = (float) $k[6]; }
      elseif ($k[7] !== null) { $x += (float) $k[7]; $y += (float) $k[8]; }
      else {
        if ($k[9] === null) { preg_match_all('/\((?:\\\\.|[^\\\\()])*\)/s', $k[10], $parts); $k[9] = implode('', array_map(fn($q) => substr($q, 1, -1), $parts[0])); }
        $txt = preg_replace_callback('/\\\\([0-7]{1,3}|.)/s', fn($q) => ctype_digit($q[1][0]) ? chr(octdec($q[1]) & 255) : (['n' => "\n", 'r' => "\r", 't' => "\t"][$q[1]] ?? $q[1]), $k[9]);
        $txt = trim($ebcdic ? strtr($txt, ebcdic()) : mb_convert_encoding($txt, 'UTF-8', 'Windows-1252'));
        if ($txt !== '') $out[] = [$page, $y, $x, $txt];
      }
    }
  }
  return $out;
}
function ebcdic(): array {
  static $m = null;
  if ($m === null) { $to = '           .<(+|&         !$*); -/         ,%_>?         `:#@\'=" abcdefghi       jklmnopqr       ~stuvwxyz      ^         []    {ABCDEFGHI      }JKLMNOPQR      \\ STUVWXYZ      0123456789      '; $m = []; for ($i = 0; $i < 256; $i++) $m[chr($i)] = $i < 64 ? ' ' : $to[$i - 64]; }
  return $m;
}
function cents(string $s): ?int {
  return preg_match('/^(-?)\$?(-?)([\d,]+)\.(\d\d)$/', $s, $m) ? (int) (str_replace(',', '', $m[3]) . $m[4]) * ($m[1] . $m[2] !== '' ? -1 : 1) : null;
}

/** ['account','from','to','open','close','rows'=>[['date','lines','amount' (cents, + in / - out),'balance']]]; throws when anything at all does not add up. */
function read_cibc_chequing(string $pdf): array {
  $it = pdf_items($pdf);
  $lines = [];
  foreach ($it as $i) $lines[$i[0]][(string) round($i[1], 1)][] = [$i[2], $i[3]];
  $flat = implode("\n", array_column($it, 3));
  if (strpos($flat, 'CIBC Account Statement') === false) throw new RuntimeException('This is not a CIBC account statement.');
  if (!preg_match('/For ([A-Z][a-z]{2}) (\d+) to ([A-Z][a-z]{2}) (\d+), (\d{4})/', $flat, $p) && !preg_match('/([A-Z][a-z]{2}) (\d+) to ([A-Z][a-z]{2}) (\d+), (\d{4})/', $flat, $p)) throw new RuntimeException('No period found.');
  $to = new DateTimeImmutable("$p[3] $p[4] $p[5]"); $from = new DateTimeImmutable("$p[1] $p[2] $p[5]");
  if ($from > $to) $from = $from->modify('-1 year');
  preg_match('/\b\d{2}-\d{4}(\d)\b|\b\d{2}-(\d{5})\b/', $flat, $ac);
  $sum = [];
  foreach ($lines as $pg => $ys) foreach ($ys as $y => $cells) {
    $txt = implode(' ', array_column($cells, 1));
    foreach (['open' => 'Opening balance on', 'close' => 'Closing balance on', 'out' => 'Withdrawals', 'in' => 'Deposits'] as $k => $w)
      if (!isset($sum[$k]) && strpos($txt, $w) !== false) foreach ($ys as $y2 => $c2) if (abs((float) $y2 - (float) $y) < 12) foreach ($c2 as $c) if ($c[0] < 380 && ($v = cents($c[1])) !== null) $near[$k][(string) abs((float) $y2 - (float) $y)] = $v;
  }
  foreach (['open', 'close', 'out', 'in'] as $k) { if (empty($near[$k])) throw new RuntimeException("Summary line missing: $k."); ksort($near[$k], SORT_NUMERIC); $sum[$k] = reset($near[$k]); }

  // The table: the right edge of each column comes from the headings on that page.
  $rows = []; $date = null; $cur = null; $seen = false; $done = false;
  foreach ($lines as $pg => $ys) {
    krsort($ys, SORT_NUMERIC); $col = null;
    foreach ($ys as $cells) {
      usort($cells, fn($a, $b) => $a[0] <=> $b[0]);
      $names = array_column($cells, 0, 1);
      if (isset($names['Withdrawals ($)'], $names['Deposits ($)'], $names['Balance ($)'])) { $col = $names; $seen = true; continue; }
      if (!$col || $done) continue;
      $txt = implode(' ', array_column($cells, 1));
      if (preg_match('/^(\(continued on next page|Important:|\d{5}E )/', $txt)) { $col = null; continue; }
      if (preg_match('/^([A-Z][a-z]{2}) (\d{1,2})$/', $cells[0][1], $dm) && $cells[0][0] < $names_min = $col['Description'] - 5) {
        $d = new DateTimeImmutable("$dm[1] $dm[2] " . $to->format('Y')); if ($d > $to) $d = $d->modify('-1 year');
        $date = $d; array_shift($cells);
      }
      $desc = []; $nums = [];
      foreach ($cells as [$x, $s]) {
        $v = cents($s);
        if ($v !== null && $x > $col['Description'] + 130) $nums[] = [$x, $v]; else $desc[] = $s;
      }
      $name = trim(implode(' ', $desc));
      if (preg_match('/^(Opening balance|Balance forward)$/', $name)) { $cur = null; continue; }
      if ($name === 'Closing balance') { if (!$nums || end($nums)[1] !== $sum['close']) throw new RuntimeException('Closing balance differs.'); $done = true; continue; }
      if ($nums) {
        if (count($nums) !== 2 || !$date) throw new RuntimeException("A line could not be read: $name");
        $rows[] = ['date' => $date->format('Y-m-d'), 'lines' => $name === '' ? [] : [$name], 'amount' => abs($nums[0][1]), 'balance' => $nums[1][1], 'side' => $nums[0][0] < ($col['Deposits ($)'] - 5) ? 'out' : 'in'];
        $cur = count($rows) - 1;
      } elseif ($name !== '') {
        if ($cur === null) throw new RuntimeException("Text without an entry: $name");
        $rows[$cur]['lines'][] = $name;
      }
    }
  }
  if (!$seen || !$done) throw new RuntimeException('The list of entries was not found up to the closing balance.');
  // Three checks: every entry against its own balance, both totals, and the closing balance.
  $bal = $sum['open']; $in = $out = 0;
  foreach ($rows as $i => &$r) {
    if ($r['side'] === 'in') $in += $r['amount']; else $out += $r['amount'];
    $r['amount'] = $r['side'] === 'in' ? $r['amount'] : -$r['amount']; unset($r['side']);
    $bal += $r['amount'];
    if ($bal !== $r['balance']) throw new RuntimeException("Balance does not add up at entry " . ($i + 1) . " ({$r['date']}).");
    if ($r['date'] < $from->format('Y-m-d') || $r['date'] > $to->format('Y-m-d')) throw new RuntimeException('A date is outside the period.');
  }
  unset($r);
  if ($in !== $sum['in'] || $out !== $sum['out'] || $bal !== $sum['close']) throw new RuntimeException('Totals do not match the statement.');
  return ['account' => $ac ? substr($ac[0], -5) : '', 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'open' => $sum['open'], 'close' => $sum['close'], 'rows' => $rows];
}

/** Lines of the file from top to bottom: [page, [[x, text], ...]]; pieces less than 2 points apart in height are one line. */
function pdf_lines(string $pdf): array {
  $pages = [];
  foreach (pdf_items($pdf) as [$p, $y, $x, $t]) $pages[$p][] = [$y, $x, $t];
  $out = [];
  foreach ($pages as $p => $l) {
    usort($l, fn($a, $b) => $b[0] <=> $a[0]);
    $cur = []; $y0 = null;
    foreach ($l as [$y, $x, $t]) {
      if ($y0 !== null && $y0 - $y > 2) { $out[] = [$p, $cur]; $cur = []; $y0 = null; }
      $y0 ??= $y; $cur[] = [$x, $t];
    }
    if ($cur) $out[] = [$p, $cur];
  }
  foreach ($out as &$o) usort($o[1], fn($a, $b) => $a[0] <=> $b[0]);
  return $out;
}
function line_text(array $cells): string { return preg_replace('/\s+/', ' ', implode(' ', array_column($cells, 1))); }
/** "Oct 6" inside a period: the year is the one that puts it nearest before the end of the period. */
function day_in(string $mon, int $d, DateTimeImmutable $to): string {
  $x = new DateTimeImmutable("$mon $d " . $to->format('Y'));
  if ($x > $to) $x = $x->modify('-1 year');
  return $x->format('Y-m-d');
}
function find_money(string $all, string $re): ?int { return preg_match($re . "u", $all, $m) ? cents($m[1]) : null; }
/** Card and credit line: rows in + (paid in) and - (spent), checked against both totals and the new balance. 'balance' = what is owed after each entry, by date. */
function finish_owed(string $acct, string $from, string $to, int $open, int $close, int $credits, int $charges, array $rows): array {
  $in = $out = 0;
  foreach ($rows as $r) if ($r['amount'] > 0) $in += $r['amount']; else $out -= $r['amount'];
  if ($in !== $credits || $out !== $charges) throw new RuntimeException(sprintf('Totals do not match the statement (read %.2f in and %.2f out, printed %.2f and %.2f).', $in / 100, $out / 100, $credits / 100, $charges / 100));
  if ($open - $in + $out !== $close) throw new RuntimeException('The new balance does not add up.');
  foreach ($rows as $i => &$r) $r['i'] = $i;
  unset($r);
  usort($rows, fn($a, $b) => [$a['date'], $a['i']] <=> [$b['date'], $b['i']]);
  $b = $open;
  foreach ($rows as &$r) { $b -= $r['amount']; $r['balance'] = $b; unset($r['i']); }
  return ['account' => $acct, 'from' => $from, 'to' => $to, 'open' => $open, 'close' => $close, 'rows' => $rows, 'owed' => true];
}

function read_cibc_visa(string $pdf): array {
  $L = pdf_lines($pdf); $all = implode("\n", array_map(fn($l) => line_text($l[1]), $L));
  if (!preg_match('/Transactions from ([A-Z][a-z]+) (\d+)(?:, (\d{4}))? to ([A-Z][a-z]+) (\d+), (\d{4})/', $all, $p)) throw new RuntimeException('No period found.');
  $to = new DateTimeImmutable("$p[4] $p[5] $p[6]"); $from = new DateTimeImmutable("$p[1] $p[2] " . ($p[3] ?: $p[6])); if ($from > $to) $from = $from->modify('-1 year');
  preg_match('/\d{4} XXXX XXXX (\d{4})/', $all, $ac);
  $m = '\s*[+\-–=]?\s*(-?\$?-?[\d,]+\.\d\d)';
  $open = find_money($all, "/Previous balance$m/"); $close = find_money($all, "/Total balance$m/"); $cr = find_money($all, "/Total credits$m/"); $ch = find_money($all, "/Total charges$m/");
  if ($open === null || $close === null || $cr === null || $ch === null || !$ac) throw new RuntimeException('The summary could not be read.');
  $rows = []; $on = false; $pay = false; $cur = null;
  foreach ($L as [$pg, $c]) {
    $t = line_text($c);
    if (preg_match('/Your payments/', $t)) { $on = $pay = true; continue; }
    if (preg_match('/^(Your new charges|Your interest|Interest charged)/', $t)) { $on = true; $pay = false; $cur = null; continue; }
    if (preg_match('/^(Total |Card number|Information about|\*\* Denotes)/', $t)) { $cur = null; if (str_starts_with($t, 'Information about')) $on = false; continue; }
    if (!$on) continue;
    $c = array_values(array_filter($c, fn($q) => !in_array($q[1], ['Ø', 'Q'], true)));
    $last = end($c);
    if (count($c) >= 3 && preg_match('/^([A-Z][a-z]{2}) (\d{2})$/', $c[0][1], $d) && preg_match('/^[A-Z][a-z]{2} \d{2}$/', $c[1][1]) && $last[0] > 480 && ($v = cents($last[1])) !== null) {
      $rows[] = ['date' => day_in($d[1], (int) $d[2], $to), 'lines' => [preg_replace('/\s{2,}/', '  ', $c[2][1])], 'amount' => $pay ? $v : -$v, 'kind' => $pay ? 'payment' : (isset($c[3]) && $c[3][0] < 480 ? $c[3][1] : '')];
      $cur = count($rows) - 1;
    } elseif ($cur !== null && $c && $c[0][0] > 100 && $c[0][0] < 135 && preg_match('/@/', $t)) { $rows[$cur]['lines'][] = preg_replace('/\s+/', ' ', $t); }
    else $cur = null;
  }
  return finish_owed($ac[1], $from->format('Y-m-d'), $to->format('Y-m-d'), $open, $close, $cr, $ch, $rows);
}

function read_cibc_line(string $pdf): array {
  $L = pdf_lines($pdf); $all = implode("\n", array_map(fn($l) => line_text($l[1]), $L));
  if (!preg_match('/STATEMENT PERIOD: ([A-Z]{3})(\d\d)\/(\d\d) \S+ ([A-Z]{3})(\d\d)\/(\d\d)/', $all, $p)) throw new RuntimeException('No period found.');
  $from = new DateTimeImmutable("$p[1] $p[2] 20$p[3]"); $to = new DateTimeImmutable("$p[4] $p[5] 20$p[6]");
  preg_match('/\b\d{5}-\d\d-(\d{5})\b/', $all, $ac);
  $m = '\s*[+\-–=]?\s*(-?\$?-?[\d,]+\.\d\d)';
  $open = find_money($all, "/PREVIOUS BALANCE:$m/"); $close = find_money($all, "/NEW BALANCE:$m/"); $cr = find_money($all, "/Total credits$m/"); $de = find_money($all, "/Total debits$m/");
  if ($open === null || $close === null || $cr === null || $de === null || !$ac) throw new RuntimeException('The summary could not be read.');
  $rows = []; $on = false; $cur = null;
  foreach ($L as [$pg, $c]) {
    $t = line_text($c);
    if (str_starts_with($t, 'STATEMENT PERIOD:')) { $on = true; continue; }
    if (str_starts_with($t, 'NEW BALANCE:')) { $on = false; $cur = null; }
    if (!$on) continue;
    $money = array_values(array_filter($c, fn($q) => $q[0] > 470 && cents($q[1]) !== null));
    if (preg_match('/^([A-Z]{3})(\d\d)$/', $c[0][1], $d)) {
      if (!$money) { $cur = null; continue; }
      $v = cents($money[0][1]);
      $desc = array_filter(array_slice($c, 1), fn($q) => $q[0] < 470);
      $rows[] = ['date' => day_in(ucfirst(strtolower($d[1])), (int) $d[2], $to), 'lines' => [line_text($desc)], 'amount' => end($c)[1] === 'CR' ? $v : -$v];
      $cur = count($rows) - 1;
    } elseif ($cur !== null && !$money && $c[0][0] > 100 && $c[0][0] < 200) $rows[$cur]['lines'][] = $t;
    else $cur = null;
  }
  return finish_owed(substr($ac[1], -4), $from->format('Y-m-d'), $to->format('Y-m-d'), $open, $close, $cr, $de, $rows);
}

function read_scotia_visa(string $pdf): array {
  $L = pdf_lines($pdf); $all = implode("\n", array_map(fn($l) => line_text($l[1]), $L));
  if (!preg_match('/([A-Z][a-z]{2}) (\d+), (\d{4}) ?- ?([A-Z][a-z]{2}) (\d+), (\d{4})/', $all, $p)) throw new RuntimeException('No period found.');
  $from = new DateTimeImmutable("$p[1] $p[2] $p[3]"); $to = new DateTimeImmutable("$p[4] $p[5] $p[6]");
  preg_match('/\d{4} XXXX XXXX (\d{4})/', $all, $ac);
  $m = '[^$\n]*?(-?\$-?[\d,]+\.\d\d)';
  $open = find_money($all, "/Previous balance, [A-Z][a-z]{2} \d+\/\d\d$m/"); $close = find_money($all, "/Account Balance ?=?$m/"); $cr = find_money($all, "/Payments\/credits$m/"); $ch = find_money($all, "/Purchases\/charges$m/"); $int = find_money($all, "/Interest$m/") ?? 0;
  if ($open === null || $close === null || $cr === null || $ch === null || !$ac) throw new RuntimeException('The summary could not be read.');
  $rows = []; $cur = null;
  foreach ($L as [$pg, $c]) {
    if (count($c) >= 5 && preg_match('/^\d{3}$/', $c[0][1]) && preg_match('/^([A-Z][a-z]{2}) (\d{1,2})$/', $c[1][1], $d)) {
      $minus = end($c)[1] === '-'; $v = null;
      foreach ($c as $q) if ($q[0] > 310 && cents($q[1]) !== null) $v = cents($q[1]);
      if ($v === null) throw new RuntimeException('An entry has no amount.');
      $rows[] = ['date' => day_in($d[1], (int) $d[2], $to), 'lines' => [preg_replace('/\s{2,}/', '  ', $c[3][1])], 'amount' => $minus ? $v : -$v];
      $cur = count($rows) - 1;
    } elseif ($cur !== null && count($c) === 1 && $c[0][0] > 155 && $c[0][0] < 175) { $rows[$cur]['lines'][] = $c[0][1]; $cur = null; }
    else $cur = null;
  }
  if ($int > 0) { $rows[] = ['date' => $to->format('Y-m-d'), 'lines' => ['INTEREST CHARGES'], 'amount' => -$int]; $ch += $int; }
  return finish_owed($ac[1], $from->format('Y-m-d'), $to->format('Y-m-d'), $open, $close, $cr, $ch, $rows);
}

/** Picks the right reader by what the file says about itself. */
function read_statement(string $pdf): array {
  if (strncmp($pdf, '%PDF', 4) !== 0) throw new RuntimeException('This is not a PDF.');
  $all = implode("\n", array_map(fn($l) => line_text($l[1]), pdf_lines($pdf)));
  if (strpos($all, 'CIBC Account Statement') !== false) return read_cibc_chequing($pdf);
  if (strpos($all, 'Personal Line of Credit') !== false && strpos($all, 'CIBC') !== false) return read_cibc_line($pdf);
  if (preg_match('/CIBC.*Visa/i', $all) && strpos($all, 'Transactions from') !== false) return read_cibc_visa($pdf);
  if (stripos($all, 'Scotia') !== false && strpos($all, 'since your last statement') !== false) return read_scotia_visa($pdf);
  if (trim($all) === '') throw new RuntimeException('No text in this PDF (a scan or a photo).');
  throw new RuntimeException('This kind of statement is not set up yet.');
}
