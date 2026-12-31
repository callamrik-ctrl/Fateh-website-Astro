<?php
// Job close (Dec 31, 2026): one small screen on Customer jobs. Work + price from the job's own Zoho draft, extra lines from
// his preset list, tax, payment, Confirm. Confirm completes THAT job's draft (made when its booking was confirmed).
//
// Fateh's rules for Zoho stay: never delete an invoice, never touch another invoice, never override his own changes.
// His one exception (Dec 31, voice): Job close may complete the job's own draft. So:
//  - only a DRAFT whose id is saved on this job's calendar entry is changed; a bill that was sent or paid is never edited
//  - the screen starts from what is in Zoho now; if the draft changed in Zoho after the screen opened, nothing is saved
//  - one draft is completed by one job only
//  - wording goes in the line's description (no item name), as on every draft the site makes
//  - payment only when he ticks it was received: the draft is marked sent first (Zoho takes no payment on a draft),
//    which emails nothing. Every step is written down before the next one, so a second press or a lost answer never
//    makes a second payment or a second set of lines.
// Nothing is emailed or texted to the customer from here.

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/api/_zoho-draft.php';

const VAN_CLOSE_FILE   = 'van-closed.json';
const VAN_PRESET_FILE  = 'van-presets.json';
const VAN_LEARN_FILE   = 'van-presets-learn.json';
const VAN_PAY_MODES    = ['cash' => 'Cash', 'etransfer' => 'E Transfer', 'card' => 'Square', 'other' => 'others'];   // as on his own Zoho payments
const VAN_PAY_ACCOUNT  = '2864030000000000358';   // "No Cash Collected Funds": where his own payments went since Dec 27
const VAN_REVIEW_READY = false;                   // review requests: saved only until the WhatsApp message is approved and this is switched on

function van_close_lock() { $f = @fopen((van_dir() ?: sys_get_temp_dir()) . '/van-close.lock', 'c'); if ($f) flock($f, LOCK_EX); return $f; }
function van_close_unlock($f): void { if ($f) { flock($f, LOCK_UN); fclose($f); } }
function van_money(float $v): float { return round($v + 0.0000001, 2); }

/** The job's calendar entry, read fresh: who, what, the price he booked and its Zoho draft. */
function van_close_event(string $ev): array {
  if (bk_mock()) {
    foreach ((array) (van_read('van-mock-events.json')['events'] ?? []) as $x) if (($x['id'] ?? '') === $ev)
      return ['name' => (string) ($x['name'] ?? ''), 'day' => (string) ($x['day'] ?? ''), 'item' => (string) ($x['service'] ?? $x['job'] ?? BZ_ITEM),
              'price' => (float) ($x['price'] ?? BZ_AMOUNT), 'invId' => (string) ($x['invId'] ?? ''), 'inv' => (string) ($x['inv'] ?? ''), 'gone' => !empty($x['gone'])];
    throw new RuntimeException('That booking is not in the calendar any more');
  }
  $e = bk_get_event($ev);
  $s = bz_state($e); $d = (string) ($e['description'] ?? '');
  [$first] = bk_event_customer($e);
  $start = new DateTimeImmutable($e['start']['dateTime'] ?? ($e['start']['date'] ?? 'now'), bk_tz());
  return ['name' => bz_desc_get($d, 'Customer') ?: ($first === 'there' ? '' : $first), 'day' => $start->setTimezone(bk_tz())->format('Y-m-d'),
          'item' => bz_item($e), 'price' => bz_price($e), 'invId' => $s['id'], 'inv' => $s['number'], 'gone' => ($e['status'] ?? '') === 'cancelled'];
}

/** A whole invoice (any status), or null when Zoho no longer has it. */
function van_close_invoice(string $id): ?array {
  try { $i = bz_get('/invoices/' . rawurlencode($id))['invoice'] ?? null; }
  catch (BzRefused $e) { if (in_array($e->getCode(), [5, 1002, 404], true) || stripos($e->getMessage(), 'not exist') !== false) return null; throw $e; }
  return is_array($i) && ($i['invoice_number'] ?? '') !== '' ? $i : null;
}
function van_close_lines(array $inv): array {
  $out = [];
  foreach ((array) ($inv['line_items'] ?? []) as $l) {
    $t = trim(bz_plain((string) ($l['description'] ?? ''))) ?: trim(bz_plain((string) ($l['name'] ?? '')));
    $out[] = ['desc' => mb_substr($t, 0, 200), 'rate' => (float) ($l['rate'] ?? 0), 'qty' => (float) ($l['quantity'] ?? 1)];
  }
  return $out;
}
function van_close_tax(array $inv): string {
  foreach ((array) ($inv['line_items'] ?? []) as $l) if ((float) ($l['tax_percentage'] ?? 0) >= 12.9) return '13';
  return '0';
}

/** What the Job close screen starts from. */
function van_close_info(string $ck): array {
  $closed = van_read(VAN_CLOSE_FILE)[$ck] ?? null;
  if ($closed && ($closed['state'] ?? '') === 'done') return ['closed' => $closed];
  if (!preg_match('/^e:(.+)$/', $ck, $m)) return ['mode' => 'nobill', 'lines' => [], 'tax' => '0', 'why' => 'No booking: no Zoho bill from here. Closing only counts the material as used.'] + ($closed ? ['partial' => $closed] : []);
  $e = van_close_event($m[1]);
  $base = ['name' => $e['name'], 'day' => $e['day'], 'booked' => ['desc' => $e['item'], 'rate' => $e['price'], 'qty' => 1]] + ($closed ? ['partial' => $closed] : []);
  if ($e['invId'] === '') return $base + ['mode' => 'new', 'lines' => [['desc' => $e['item'], 'rate' => $e['price'], 'qty' => 1]], 'tax' => BZ_DEFAULT_TAX];
  bz_left(true);
  $inv = van_close_invoice($e['invId']);
  if (!$inv) return $base + ['mode' => 'gone', 'inv' => $e['inv'], 'lines' => [], 'tax' => '0', 'why' => $e['inv'] . ' is not in Zoho any more. Closing here only counts the material as used.'];
  $info = $base + ['inv' => (string) $inv['invoice_number'], 'invId' => (string) $inv['invoice_id'], 'status' => (string) $inv['status'], 'lines' => van_close_lines($inv), 'tax' => van_close_tax($inv),
                   'total' => (float) ($inv['total'] ?? 0), 'balance' => (float) ($inv['balance'] ?? 0), 'modified' => (string) ($inv['last_modified_time'] ?? '')];
  if ($inv['status'] === 'draft') {
    foreach (van_read(VAN_CLOSE_FILE) as $k => $c) if ($k !== $ck && ($c['invId'] ?? '') === $info['invId'] && ($c['state'] ?? '') === 'done')
      return $info + ['mode' => 'shared', 'why' => $info['inv'] . ' was completed by another job (' . ($c['name'] ?? '') . '). Open it in Zoho to change it.'];
    return $info + ['mode' => 'draft'];
  }
  if ($inv['status'] === 'void') return $info + ['mode' => 'void', 'why' => $info['inv'] . ' is void in Zoho. Closing here only counts the material as used.'];
  // sent / overdue / paid: never edited from here; a payment can still be added when something is owed
  return $info + ['mode' => $info['balance'] > 0.004 ? 'sent' : 'paid', 'why' => $info['balance'] > 0.004 ? $info['inv'] . ' was already sent in Zoho, so its lines stay as they are. You can still record the payment.' : $info['inv'] . ' is already paid in Zoho.'];
}

function van_close_clean_lines(array $in): array {
  $out = [];
  foreach (array_slice($in, 0, 20) as $l) {
    $d = trim(preg_replace('/\s+/u', ' ', str_replace(['<', '>'], '', (string) ($l['desc'] ?? ''))));
    $r = round((float) ($l['rate'] ?? 0), 2); $q = round((float) ($l['qty'] ?? 1), 2);
    if ($d === '' && $r == 0) continue;
    if ($d === '') throw new RuntimeException('A line has no wording');
    if ($r < 0 || $r > 100000 || $q <= 0 || $q > 999) throw new RuntimeException('A price or number is not right: ' . $d);
    $out[] = ['desc' => mb_substr($d, 0, 200), 'rate' => $r, 'qty' => $q];
  }
  return $out;
}
function van_close_sum(array $lines, string $tax): float {
  $sub = 0; foreach ($lines as $l) $sub += $l['rate'] * $l['qty'];
  return van_money($sub * (1 + ((float) $tax) / 100));
}

/**
 * Confirm. $in: ck, lines, tax ('0'|'13'), paid (bool), how (cash|etransfer|card|other), modified (as the screen saw it),
 * used (material used, {id: n}), review ({want, time}).
 */
function van_close_do(array $in): array {
  $ck = (string) ($in['ck'] ?? '');
  if (!preg_match('/^[en]:/', $ck)) throw new RuntimeException('Bad job');
  $tax = (string) ($in['tax'] ?? '0') === '13' ? '13' : '0';
  $paid = !empty($in['paid']); $how = (string) ($in['how'] ?? 'cash'); if (!isset(VAN_PAY_MODES[$how])) $how = 'cash';
  $lines = van_close_clean_lines((array) ($in['lines'] ?? []));
  $review = !empty($in['review']['want']) ? ['want' => true, 'time' => preg_match('/^\d{2}:\d{2}$/', (string) ($in['review']['time'] ?? '')) ? $in['review']['time'] : '20:00', 'sent' => false] : null;
  $lock = van_close_lock();
  try {
    $all = van_read(VAN_CLOSE_FILE);
    $c = $all[$ck] ?? ['ck' => $ck, 'steps' => []];
    if (($c['state'] ?? '') === 'done') return ['closed' => $c, 'again' => true];
    $save = function () use (&$all, &$c, $ck) { $all[$ck] = $c; if (!van_write(VAN_CLOSE_FILE, $all)) throw new RuntimeException('Could not save on the server'); };
    $c['name'] = van_text((string) ($in['name'] ?? ($c['name'] ?? '')), 60); $c['tax'] = $tax; $c['paid'] = $paid; $c['how'] = $paid ? $how : '';
    if ($review) $c['review'] = $review;
    $notes = [];
    if (preg_match('/^e:(.+)$/', $ck, $m)) {
      bz_left(true);
      $e = van_close_event($m[1]);
      $c['day'] = $e['day']; if ($c['name'] === '') $c['name'] = van_text($e['name'], 60);
      $invId = (string) ($c['invId'] ?? '') ?: $e['invId'];
      // no draft yet (hand-made calendar entry, or the invoice tick was off): the booking's own way makes one
      if ($invId === '' && !in_array('made', $c['steps'], true)) {
        if (!$lines) throw new RuntimeException('Add at least one line for the bill');
        if (bk_mock()) $r = ['state' => 'failed', 'number' => '', 'id' => '', 'error' => 'no draft maker in the test copy'];
        else { $r = bz_run($m[1], true); bz_left(true); }
        if ($r['state'] === 'linked') throw new RuntimeException('This customer already has the open draft ' . $r['number'] . '. Open Job close again to see it, then Confirm.');
        if ($r['state'] !== 'made' || $r['id'] === '') throw new RuntimeException('The Zoho draft could not be made: ' . ($r['error'] ?? 'unknown'));
        $invId = $r['id']; $c['invId'] = $invId; $c['inv'] = $r['number']; $c['steps'][] = 'made'; $c['fresh'] = true; $save();
      }
      if ($invId !== '') {
        $inv = van_close_invoice($invId);
        if (!$inv) throw new RuntimeException('The bill is not in Zoho any more');
        $c['invId'] = (string) $inv['invoice_id']; $c['inv'] = (string) $inv['invoice_number'];
        foreach ($all as $k => $o) if ($k !== $ck && ($o['invId'] ?? '') === $c['invId'] && ($o['state'] ?? '') === 'done') throw new RuntimeException($c['inv'] . ' was completed by another job (' . ($o['name'] ?? '') . ')');
        // 1. the lines (only while it is this job's draft and nobody changed it after the screen opened)
        if (!in_array('lines', $c['steps'], true)) {
          if ($inv['status'] === 'draft') {
            if (!$lines) throw new RuntimeException('Add at least one line for the bill');
            if (empty($c['fresh']) && (string) ($in['modified'] ?? '') !== (string) ($inv['last_modified_time'] ?? ''))
              throw new RuntimeException($c['inv'] . ' was changed in Zoho after this screen opened. Close it and open Job close again to see the new lines.');
            $cfg = bz_cfg();
            $body = ['customer_id' => (string) $inv['customer_id'], 'line_items' => array_map(fn($l) => ['description' => $l['desc'], 'rate' => $l['rate'], 'quantity' => $l['qty'], 'tax_id' => BZ_TAX_IDS[$tax]], $lines)];
            $u = bz_http('PUT', $cfg['api_domain'] . '/books/v3/invoices/' . rawurlencode($c['invId']) . '?' . http_build_query(['organization_id' => $cfg['org_id']]),
                         json_encode($body, JSON_UNESCAPED_UNICODE), ['Authorization: Zoho-oauthtoken ' . bz_token($cfg), 'Content-Type: application/json']);
            $inv = $u['invoice'] ?? $inv;
            $c['lines'] = $lines;
          } else { $c['lines'] = van_close_lines($inv); $notes[] = $c['inv'] . ' was already ' . $inv['status'] . ' in Zoho, so its lines were not changed'; }
          $c['steps'][] = 'lines'; $c['total'] = (float) ($inv['total'] ?? van_close_sum($lines, $tax)); $save();
        }
        if (($inv['status'] ?? '') === 'paid' && !$paid) { $c['paid'] = true; $c['how'] = 'zoho'; $save();
        }
        // 2. payment, only when he ticked it was received
        if ($paid && !in_array('paid', $c['steps'], true)) {
          $inv = van_close_invoice($c['invId']) ?? $inv;
          if (($inv['status'] ?? '') === 'draft') {
            if (!in_array('sent', $c['steps'], true)) { bz_new('/invoices/' . rawurlencode($c['invId']) . '/status/sent', []); $c['steps'][] = 'sent'; $save(); }
            $inv = van_close_invoice($c['invId']) ?? $inv;
          }
          $bal = (float) ($inv['balance'] ?? 0);
          $amt = van_money(min($bal, van_close_sum($c['lines'] ?: $lines, $tax) ?: $bal));
          $ref = 'Van ' . substr(hash('sha256', $ck), 0, 10);
          $have = false;
          // a payment whose answer was lost is found again by its reference, so it is never made twice
          foreach ((array) (bz_get('/invoices/' . rawurlencode($c['invId']) . '/payments')['payments'] ?? []) as $p) if (($p['reference_number'] ?? '') === $ref) { $have = true; $amt = (float) ($p['amount'] ?? $amt); }
          if (!$have && $amt > 0.004) {
            bz_new('/customerpayments', ['customer_id' => (string) $inv['customer_id'], 'payment_mode' => VAN_PAY_MODES[$how], 'amount' => $amt, 'date' => (new DateTimeImmutable('today', bk_tz()))->format('Y-m-d'),
                                         'reference_number' => $ref, 'account_id' => VAN_PAY_ACCOUNT, 'invoices' => [['invoice_id' => $c['invId'], 'amount_applied' => $amt]]]);
          }
          $c['amount'] = $amt; $c['steps'][] = 'paid'; $save();
          if ($bal <= 0.004 && !$have) $notes[] = $c['inv'] . ' had nothing left to pay in Zoho, so no payment was added';
        }
      }
    } else {
      $c['lines'] = $lines; $c['total'] = $lines ? van_close_sum($lines, $tax) : 0;
    }
    // 3. the material set aside for this job counts as used (leftovers go back into van stock)
    if (!in_array('material', $c['steps'], true)) {
      $jobs = van_jobs_get(); $cd = van_cust_get();
      $has = isset($jobs[$ck]) || array_filter($cd['mat'] ?? [], fn($x) => ($x['cust']['ck'] ?? '') === $ck && $x['q'] > 0);
      if ($has) { $used = []; foreach ((array) ($in['used'] ?? []) as $iid => $n) if (preg_match('/^V\d+$/', (string) $iid)) $used[$iid] = max(0, (int) $n); van_order_ops([['op' => 'jdone', 'ck' => $ck, 'used' => $used]]); }
      $c['steps'][] = 'material';
    }
    $c['state'] = 'done'; $c['at'] = date('Y-m-d H:i'); $c['notes'] = $notes;
    $save();
    return ['closed' => $c];
  } finally { van_close_unlock($lock); }
}

/** Undo of a close on the page only (Zoho stays as it is). */
function van_close_reopen(string $ck): void {
  $lock = van_close_lock();
  try { $all = van_read(VAN_CLOSE_FILE); if (isset($all[$ck])) { $all[$ck]['state'] = 'reopened'; $all[$ck]['steps'] = array_values(array_diff($all[$ck]['steps'] ?? [], ['material'])); van_write(VAN_CLOSE_FILE, $all); } }
  finally { van_close_unlock($lock); }
}

// ---------------- Preset works: his list, first made from his own past bills ----------------
function van_presets(): array { $p = van_read(VAN_PRESET_FILE); return isset($p['list']) ? $p : ['list' => [], 'learned' => false]; }
function van_presets_put(array $list): array {
  $out = [];
  foreach (array_slice($list, 0, 80) as $x) {
    $n = trim(preg_replace('/\s+/u', ' ', str_replace(['<', '>'], '', (string) ($x['name'] ?? ''))));
    if ($n === '') continue;
    $out[] = ['name' => mb_substr($n, 0, 120), 'rate' => max(0, min(100000, round((float) ($x['rate'] ?? 0), 2)))];
  }
  $p = ['list' => $out, 'learned' => true, 'at' => date('Y-m-d H:i')];
  van_write(VAN_PRESET_FILE, $p);
  return $p;
}
/** Reads his last paid bills a few at a time (read only) and keeps the works that come back, at their usual price. */
function van_presets_learn(): array {
  $L = van_read(VAN_LEARN_FILE) + ['ids' => null, 'done' => 0, 'seen' => []];
  bz_left(true);
  if ($L['ids'] === null) {
    $ids = [];
    foreach ([1, 2] as $pg) {
      $r = bz_get('/invoices', ['status' => 'paid', 'per_page' => 50, 'page' => $pg, 'sort_column' => 'date', 'sort_order' => 'D']);
      foreach ($r['invoices'] ?? [] as $i) $ids[] = (string) $i['invoice_id'];
      if (empty($r['page_context']['has_more_page'])) break;
    }
    $L['ids'] = $ids;
  }
  while ($L['done'] < count($L['ids']) && bz_left() > 4) {
    $inv = van_close_invoice($L['ids'][$L['done']]);
    foreach (van_close_lines($inv ?? []) as $l) {
      $first = trim(preg_split('/\R/u', $l['desc'])[0] ?? '');
      if ($first === '' || $l['rate'] <= 0) continue;
      $key = mb_strtolower(preg_replace('/[^\p{L}\p{N} ]+/u', '', $first));
      $key = trim(preg_replace('/\s+/u', ' ', $key));
      if ($key === '') continue;
      $s = &$L['seen'][$key]; $s = ($s ?? []) + ['n' => 0, 'names' => [], 'rates' => []];
      $s['n']++; $s['names'][$first] = ($s['names'][$first] ?? 0) + 1; $s['rates'][(string) $l['rate']] = ($s['rates'][(string) $l['rate']] ?? 0) + 1; unset($s);
    }
    $L['done']++;
  }
  van_write(VAN_LEARN_FILE, $L);
  $total = count($L['ids']);
  if ($L['done'] < $total) return ['busy' => true, 'done' => $L['done'], 'total' => $total];
  $rows = [];
  foreach ($L['seen'] as $s) { arsort($s['names']); arsort($s['rates']); $rows[] = ['name' => (string) array_key_first($s['names']), 'rate' => (float) array_key_first($s['rates']), 'n' => $s['n']]; }
  usort($rows, fn($a, $b) => $b['n'] <=> $a['n']);
  $keep = array_values(array_filter($rows, fn($r) => $r['n'] >= 2));
  if (count($keep) < 10) $keep = array_slice($rows, 0, 25);
  $p = van_presets_put(array_slice($keep, 0, 25));
  @unlink(van_dir() . '/' . VAN_LEARN_FILE);
  return ['busy' => false, 'done' => $total, 'total' => $total] + $p;
}
