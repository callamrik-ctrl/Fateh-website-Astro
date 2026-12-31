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
/** A discount on the whole bill (amount), taken off before tax. */
function van_close_disc(array $inv): float { return round((float) ($inv['discount_total'] ?? 0), 2); }
function van_close_tax(array $inv): string {
  foreach ((array) ($inv['line_items'] ?? []) as $l) if ((float) ($l['tax_percentage'] ?? 0) >= 12.9) return '13';
  return '0';
}

/** What the Job close screen starts from. */
function van_close_info(string $ck): array {
  $closed = van_read(VAN_CLOSE_FILE)[$ck] ?? null;
  if ($closed && ($closed['state'] ?? '') === 'done') return ['closed' => $closed];
  if ($closed && ($closed['state'] ?? '') === 'cancelled') throw new RuntimeException('This job was cancelled');
  if (!preg_match('/^e:(.+)$/', $ck, $m)) return ['mode' => 'nobill', 'lines' => [], 'tax' => '0', 'why' => 'No booking: no Zoho bill from here. Closing only counts the material as used.'] + ($closed ? ['partial' => $closed] : []);
  $e = van_close_event($m[1]);
  $base = ['name' => $e['name'], 'day' => $e['day'], 'booked' => ['desc' => $e['item'], 'rate' => $e['price'], 'qty' => 1]] + ($closed ? ['partial' => $closed] : []);
  if ($e['invId'] === '') return $base + ['mode' => 'new', 'lines' => [['desc' => $e['item'], 'rate' => $e['price'], 'qty' => 1]], 'tax' => BZ_DEFAULT_TAX];
  bz_left(true);
  $inv = van_close_invoice($e['invId']);
  if (!$inv) return $base + ['mode' => 'gone', 'inv' => $e['inv'], 'lines' => [], 'tax' => '0', 'why' => $e['inv'] . ' is not in Zoho any more. Closing here only counts the material as used.'];
  $info = $base + ['inv' => (string) $inv['invoice_number'], 'invId' => (string) $inv['invoice_id'], 'status' => (string) $inv['status'], 'lines' => van_close_lines($inv), 'tax' => van_close_tax($inv), 'disc' => van_close_disc($inv),
                   'total' => (float) ($inv['total'] ?? 0), 'balance' => (float) ($inv['balance'] ?? 0), 'modified' => (string) ($inv['last_modified_time'] ?? '')];
  if ($inv['status'] === 'draft') {
    foreach (van_read(VAN_CLOSE_FILE) as $k => $c) if ($k !== $ck && ($c['invId'] ?? '') === $info['invId'] && ($c['state'] ?? '') === 'done')
      return $info + ['mode' => 'shared', 'why' => $info['inv'] . ' was completed by another job (' . ($c['name'] ?? '') . '). Open it in Zoho to change it.'];
    return $info + ['mode' => 'draft'];
  }
  if ($inv['status'] === 'void') return $info + ['mode' => 'void', 'why' => $info['inv'] . ' is void in Zoho. Closing here only counts the material as used.'];
  // sent / overdue / paid: never edited from here; a payment can still be added when something is owed
  $paidSoFar = van_money($info['total'] - $info['balance']);
  if ($info['balance'] > 0.004) return $info + ['mode' => 'sent', 'paidSoFar' => $paidSoFar, 'why' => $paidSoFar > 0.004
    ? $info['inv'] . ' already has $' . number_format($paidSoFar, 2) . ' paid in Zoho, $' . number_format($info['balance'], 2) . ' still due. Its lines stay as they are (change them in Zoho). Paid records only the $' . number_format($info['balance'], 2) . ' still due.'
    : $info['inv'] . ' was already sent in Zoho, so its lines stay as they are (change them in Zoho). You can still record the payment.'];
  return $info + ['mode' => 'paid', 'paidSoFar' => $paidSoFar, 'why' => $info['inv'] . ' is already paid in Zoho.'];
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
function van_close_sum(array $lines, string $tax, float $disc = 0): float {
  $sub = 0; foreach ($lines as $l) $sub += $l['rate'] * $l['qty'];
  return van_money(max(0, $sub - $disc) * (1 + ((float) $tax) / 100));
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
  $disc = max(0, round((float) ($in['disc'] ?? 0), 2));
  $sub0 = 0; foreach ($lines as $l) $sub0 += $l['rate'] * $l['qty'];
  if ($disc > $sub0 + 0.001) throw new RuntimeException('The discount is more than the work');
  $review = !empty($in['review']['want']) ? ['want' => true, 'time' => preg_match('/^\d{2}:\d{2}$/', (string) ($in['review']['time'] ?? '')) ? $in['review']['time'] : '20:00', 'sent' => false] : null;
  $lock = van_close_lock();
  try {
    $all = van_read(VAN_CLOSE_FILE);
    $c = $all[$ck] ?? ['ck' => $ck, 'steps' => []];
    if (($c['state'] ?? '') === 'done') return ['closed' => $c, 'again' => true];
    if (($c['state'] ?? '') === 'cancelled') throw new RuntimeException('This job was cancelled');
    $save = function () use (&$all, &$c, $ck) { $all[$ck] = $c; if (!van_write(VAN_CLOSE_FILE, $all)) throw new RuntimeException('Could not save on the server'); };
    $c['name'] = van_text((string) ($in['name'] ?? ($c['name'] ?? '')), 60); $c['tax'] = $tax; $c['disc'] = $disc; $c['paid'] = $paid; $c['how'] = $paid ? $how : '';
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
            $body = ['customer_id' => (string) $inv['customer_id'], 'line_items' => array_map(fn($l) => ['description' => $l['desc'], 'rate' => $l['rate'], 'quantity' => $l['qty'], 'tax_id' => BZ_TAX_IDS[$tax]], $lines),
                     'discount_type' => 'entity_level', 'is_discount_before_tax' => true, 'discount' => $disc];
            $u = bz_http('PUT', $cfg['api_domain'] . '/books/v3/invoices/' . rawurlencode($c['invId']) . '?' . http_build_query(['organization_id' => $cfg['org_id']]),
                         json_encode($body, JSON_UNESCAPED_UNICODE), ['Authorization: Zoho-oauthtoken ' . bz_token($cfg), 'Content-Type: application/json']);
            $inv = $u['invoice'] ?? $inv;
            $c['lines'] = $lines;
          } else { $c['lines'] = van_close_lines($inv); $notes[] = $c['inv'] . ' was already ' . $inv['status'] . ' in Zoho, so its lines were not changed'; }
          $c['steps'][] = 'lines'; $c['total'] = (float) ($inv['total'] ?? van_close_sum($lines, $tax, $disc)); $save();
        }
        if (($inv['status'] ?? '') === 'paid' && !$paid) { $c['paid'] = true; $c['how'] = 'zoho'; $save();
        }
        // 2. payment, only when he ticked it was received
        if ($paid && !in_array('paid', $c['steps'], true)) { $n2 = van_close_payment($c, $how, $save); if ($n2) $notes[] = $n2; }
      }
    } else {
      $c['lines'] = $lines; $c['total'] = $lines ? van_close_sum($lines, $tax, $disc) : 0;
    }
    // 3. the material set aside for this job counts as used (leftovers go back into van stock)
    if (!in_array('material', $c['steps'], true)) {
      $jobs = van_jobs_get(); $cd = van_cust_get();
      $has = isset($jobs[$ck]) || array_filter($cd['mat'] ?? [], fn($x) => ($x['cust']['ck'] ?? '') === $ck && $x['q'] > 0);
      if ($has) { $used = []; foreach ((array) ($in['used'] ?? []) as $iid => $n) if (preg_match('/^V\d+$/', (string) $iid)) $used[$iid] = max(0, (int) $n); van_order_ops([['op' => 'jdone', 'ck' => $ck, 'used' => $used]]); }
      $c['steps'][] = 'material';
    }
    $c['state'] = 'done'; $c['at'] = date('Y-m-d H:i'); $c['notes'] = $notes;
    if (($c['invId'] ?? '') !== '') van_inv_forget($c['invId']);
    $save();
    return ['closed' => $c];
  } finally { van_close_unlock($lock); }
}

/** Marks the job's bill sent (Zoho takes no payment on a draft; nothing is emailed) and records the payment once. */
function van_close_payment(array &$c, string $how, callable $save): string {
  if (!isset(VAN_PAY_MODES[$how])) $how = 'cash';
  $inv = van_close_invoice($c['invId']);
  if (!$inv) throw new RuntimeException('The bill is not in Zoho any more');
  if (($inv['status'] ?? '') === 'draft') {
    if (!in_array('sent', $c['steps'], true)) { bz_new('/invoices/' . rawurlencode($c['invId']) . '/status/sent', []); $c['steps'][] = 'sent'; $save(); }
    $inv = van_close_invoice($c['invId']) ?? $inv;
  }
  $bal = (float) ($inv['balance'] ?? 0);
  $amt = van_money($bal);
  $ref = 'Van ' . substr(hash('sha256', $c['ck']), 0, 10);
  $have = false;
  // a payment whose answer was lost is found again by its reference, so it is never made twice
  foreach ((array) (bz_get('/invoices/' . rawurlencode($c['invId']) . '/payments')['payments'] ?? []) as $p) if (($p['reference_number'] ?? '') === $ref) { $have = true; $amt = (float) ($p['amount'] ?? $amt); }
  if (!$have && $amt > 0.004) {
    bz_new('/customerpayments', ['customer_id' => (string) $inv['customer_id'], 'payment_mode' => VAN_PAY_MODES[$how], 'amount' => $amt, 'date' => (new DateTimeImmutable('today', bk_tz()))->format('Y-m-d'),
                                 'reference_number' => $ref, 'account_id' => VAN_PAY_ACCOUNT, 'invoices' => [['invoice_id' => $c['invId'], 'amount_applied' => $amt]]]);
  }
  $c['amount'] = $amt; $c['paid'] = true; $c['how'] = $how; $c['steps'][] = 'paid'; $save();
  van_inv_forget($c['invId']);
  return ($bal <= 0.004 && !$have) ? $c['inv'] . ' had nothing left to pay in Zoho, so no payment was added' : '';
}
/** "Add payment" on a job closed as not paid. */
function van_close_pay(string $ck, string $how): array {
  $lock = van_close_lock();
  try {
    $all = van_read(VAN_CLOSE_FILE); $c = $all[$ck] ?? null;
    if (!$c || ($c['state'] ?? '') !== 'done') throw new RuntimeException('That job is not closed');
    if (in_array('paid', $c['steps'] ?? [], true) || !empty($c['paid'])) return $c;
    $save = function () use (&$all, &$c, $ck) { $all[$ck] = $c; if (!van_write(VAN_CLOSE_FILE, $all)) throw new RuntimeException('Could not save on the server'); };
    if (($c['invId'] ?? '') === '') { $c['paid'] = true; $c['how'] = isset(VAN_PAY_MODES[$how]) ? $how : 'cash'; $c['steps'][] = 'paid'; $save(); return $c; }
    bz_left(true);
    $n = van_close_payment($c, $how, $save);
    if ($n) { $c['notes'][] = $n; $save(); }
    return $c;
  } finally { van_close_unlock($lock); }
}

function van_inv_forget(string $id): void { $c = van_read('van-invstatus.json'); if (isset($c[$id])) { unset($c[$id]); van_write('van-invstatus.json', $c); } }
/** Is the bill of each job already paid in Zoho? Read only, kept 3 minutes so the page opens quickly. */
function van_inv_status(array $ids): array {
  $ids = array_values(array_unique(array_filter(array_map('strval', array_slice($ids, 0, 25)), fn($x) => preg_match('/^\d{3,25}$/', $x))));
  $cache = van_read('van-invstatus.json'); $out = []; $left = []; $now = time();
  foreach ($ids as $id) { if (isset($cache[$id]) && $now - (int) $cache[$id]['t'] < 180) $out[$id] = $cache[$id]; else $left[] = $id; }
  if ($left) {
    bz_left(true);
    foreach ($left as $id) {
      if (bz_left() < 3) break;
      try { $i = van_close_invoice($id); } catch (Throwable $e) { continue; }
      $out[$id] = $cache[$id] = ['t' => $now, 'status' => $i ? (string) $i['status'] : 'gone', 'number' => $i ? (string) $i['invoice_number'] : '', 'total' => $i ? (float) $i['total'] : 0, 'balance' => $i ? (float) $i['balance'] : 0];
    }
    foreach ($cache as $k => $v) if ($now - (int) $v['t'] > 86400) unset($cache[$k]);
    van_write('van-invstatus.json', $cache);
  }
  return $out;
}

// ---------------- Cancel from Customer jobs (the booking page's cancel, same message) ----------------
function van_cancel_vars(array $e): array {
  [$first, $phone] = bk_event_customer($e);
  $start = (new DateTimeImmutable($e['start']['dateTime'] ?? ($e['start']['date'] ?? 'now')))->setTimezone(bk_tz());
  $end = isset($e['end']['dateTime']) ? (new DateTimeImmutable($e['end']['dateTime']))->setTimezone(bk_tz()) : null;
  [$date, $time] = bk_when_parts($start, $end);
  return [$first, $phone, $date, $time];
}
function van_cancel_info(string $ck): array {
  if (!preg_match('/^e:(.+)$/', $ck, $m)) return ['booking' => false];
  if (bk_mock()) return ['booking' => true, 'phone' => true, 'preview' => 'Hi Test, your appointment on (day) at (time) with Fateh Plumbing & Electric has been cancelled. (test copy)'];
  $e = bk_get_event($m[1]);
  [$first, $phone, $date, $time] = van_cancel_vars($e);
  $pv = bk_wa_preview('cancelled', [$first, $date, $time]);
  return ['booking' => true, 'phone' => $phone !== '', 'preview' => (string) ($pv['body'] ?? ''), 'inv' => bz_state($e)['number']];
}
/** Cancels: the calendar entry stays, grey, as CANCELLED (time free again); WhatsApp only on his tick; material back to van; Zoho untouched. */
function van_job_cancel(string $ck, bool $notify, string $name): array {
  if (!preg_match('/^[en]:/', $ck)) throw new RuntimeException('Bad job');
  $lock = van_close_lock();
  try {
    $all = van_read(VAN_CLOSE_FILE); $c = $all[$ck] ?? ['ck' => $ck, 'steps' => []];
    if (($c['state'] ?? '') === 'cancelled') return $c;
    if (($c['state'] ?? '') === 'done') throw new RuntimeException('This job is closed. Open it again first.');
    $c['name'] = van_text($name ?: ($c['name'] ?? ''), 60); $c['msg'] = 'none';
    if (preg_match('/^e:(.+)$/', $ck, $m) && !in_array('cancel', $c['steps'], true)) {
      if (bk_mock()) { $c['msg'] = $notify ? 'sent' : 'off'; $c['day'] = ''; }
      else {
        $e = bk_get_event($m[1]);
        if (($e['status'] ?? '') === 'cancelled') throw new RuntimeException('That booking was already removed from the calendar');
        [$first, $phone, $date, $time] = van_cancel_vars($e);
        $priv = $e['extendedProperties']['private'] ?? [];
        $priv['bkStatus'] = 'declined'; $priv['bkCancelMsg'] = $notify ? '1' : '0';
        $sum = preg_replace('/^Return visit – /u', '', preg_replace('/^(RETURN VISIT – (NEW|CONFIRMED)|NEW|CONFIRMED|RESCHEDULED|CANCELLED|MOVED[^:]*):\s*/u', '', (string) ($e['summary'] ?? '')));
        bk_patch_event($m[1], ['colorId' => BK_COLOR_CANCELLED, 'summary' => 'CANCELLED: ' . $sum, 'transparency' => 'transparent', 'extendedProperties' => ['private' => $priv]]);
        try { bk_sheet_log($e, 'Cancelled'); } catch (Throwable $x) { van_log('cancel sheet: ' . $x->getMessage()); }
        $c['day'] = (new DateTimeImmutable($e['start']['dateTime'] ?? ($e['start']['date'] ?? 'now')))->setTimezone(bk_tz())->format('Y-m-d');
        $c['msg'] = 'off';
        if ($notify) {
          if ($phone === '') $c['msg'] = 'nophone';
          else { try { bk_whatsapp($phone, 'cancelled', [$first, $date, $time]); $c['msg'] = 'sent'; } catch (Throwable $x) { $c['msg'] = 'failed'; van_log('cancel whatsapp: ' . $x->getMessage()); try { bk_patch_event($m[1], ['extendedProperties' => ['private' => ['bkCancelMsg' => 'failed']]]); } catch (Throwable $y) {} } }
        }
        $c['inv'] = bz_state($e)['number'];
      }
      $c['steps'][] = 'cancel';
    }
    $jobs = van_jobs_get(); $cd = van_cust_get();
    if (isset($jobs[$ck]) || array_filter($cd['mat'] ?? [], fn($x) => ($x['cust']['ck'] ?? '') === $ck && $x['q'] > 0)) van_order_ops([['op' => 'jcancel', 'ck' => $ck]]);
    $c['state'] = 'cancelled'; $c['at'] = date('Y-m-d H:i');
    $all[$ck] = $c; van_write(VAN_CLOSE_FILE, $all);
    return $c;
  } finally { van_close_unlock($lock); }
}

// ---------------- Past jobs from Zoho for the Closed filter (read only) ----------------
const VAN_PAST_FILE = 'van-pastjobs.json';
/** A bill that is no job: shop orders (FS- reference), $1 test items, test customers. */
function van_past_skip(array $i): bool {
  return in_array($i['status'] ?? '', ['draft', 'void'], true) || str_starts_with((string) ($i['reference_number'] ?? ''), 'FS-')
    || (float) ($i['total'] ?? 0) <= 2 || preg_match('/\b(te[as]t|do not buy)\b/i', (string) ($i['customer_name'] ?? ''));
}
function van_past_row(array $i): array {
  return ['id' => (string) $i['invoice_id'], 'num' => (string) $i['invoice_number'], 'name' => van_text(bz_shown_name((string) ($i['customer_name'] ?? '')), 60),
          'date' => (string) ($i['date'] ?? ''), 'total' => (float) ($i['total'] ?? 0), 'bal' => (float) ($i['balance'] ?? 0), 'status' => (string) ($i['status'] ?? ''),
          'ph4' => substr(preg_replace('/\D/', '', (string) ($i['phone'] ?? '')), -4)];
}
function van_past_work(array $inv): string {
  $w = [];
  foreach (van_close_lines($inv) as $l) { $first = trim(preg_split('/\R/u', $l['desc'])[0] ?? ''); if ($first !== '') $w[] = ($l['qty'] > 1 ? $l['qty'] . ' × ' : '') . $first; }
  return van_text(implode(' + ', array_slice($w, 0, 3)) . (count($w) > 3 ? ' + ' . (count($w) - 3) . ' more' : ''), 140);
}
/** His last 50 jobs: the list is read again every 30 minutes; the work of each bill once (one Zoho call per bill, a few per press). */
function van_past_jobs(): array {
  $P = van_read(VAN_PAST_FILE) + ['at' => 0, 'list' => [], 'work' => []];
  bz_left(true);
  if (time() - (int) $P['at'] > 1800) {
    $list = [];
    foreach ([1, 2] as $pg) {
      $r = bz_get('/invoices', ['per_page' => 100, 'page' => $pg, 'sort_column' => 'date', 'sort_order' => 'D']);
      foreach ($r['invoices'] ?? [] as $i) { if (van_past_skip($i)) continue; $list[] = van_past_row($i); if (count($list) >= 50) break 2; }
      if (empty($r['page_context']['has_more_page'])) break;
    }
    $P['list'] = $list; $P['at'] = time();
  }
  foreach ($P['list'] as $x) {
    if (isset($P['work'][$x['id']])) continue;
    if (bz_left() < 4) break;
    try { $inv = van_close_invoice($x['id']); } catch (Throwable $e) { break; }
    $P['work'][$x['id']] = $inv ? van_past_work($inv) : '';
  }
  $keep = array_flip(array_column($P['list'], 'id')); $P['work'] = array_intersect_key($P['work'], $keep);
  van_write(VAN_PAST_FILE, $P);
  $left = count(array_diff_key($keep, $P['work']));
  return ['list' => array_map(fn($x) => $x + ['work' => $P['work'][$x['id']] ?? null], $P['list']), 'busy' => $left > 0, 'left' => $left];
}
/** Customer search by the last digits of the phone, also customers older than the 50 jobs. Read only. */
function van_cust_search(string $digits): array {
  $d = preg_replace('/\D/', '', $digits);
  if (strlen($d) < 4) return [];
  bz_left(true);
  $hit = [];
  $r = bz_get('/contacts', ['contact_type' => 'customer', 'phone_contains' => substr($d, -4), 'per_page' => 50]);
  foreach ($r['contacts'] ?? [] as $c) foreach (['mobile', 'phone'] as $k) { $n = bz_digits((string) ($c[$k] ?? '')); if ($n !== '' && str_ends_with($n, $d)) { $hit[(string) $c['contact_id']] = $c; break; } }
  $work = (van_read(VAN_PAST_FILE)['work'] ?? []);
  $out = [];
  foreach (array_slice($hit, 0, 6, true) as $id => $c) {
    $bills = [];
    if (bz_left() > 3) foreach (bz_get('/invoices', ['customer_id' => $id, 'per_page' => 15, 'sort_column' => 'date', 'sort_order' => 'D'])['invoices'] ?? [] as $i) {
      if ((string) ($i['customer_id'] ?? '') !== (string) $id || in_array($i['status'] ?? '', ['void'], true) || str_starts_with((string) ($i['reference_number'] ?? ''), 'FS-')) continue;
      $row = van_past_row($i); $row['work'] = $work[$row['id']] ?? null; $bills[] = $row;
    }
    $out[] = ['name' => van_text(bz_shown_name((string) $c['contact_name']), 60), 'ph4' => substr(bz_digits((string) (($c['mobile'] ?? '') ?: ($c['phone'] ?? ''))), -4), 'bills' => $bills];
  }
  return $out;
}

// ---------------- Round 3: customer details, a bill read on the page, Edit of an unpaid bill ----------------
/** The address of that very bill in Zoho Books (his own login opens it). */
function van_zoho_url(string $invId): string {
  $c = bz_cfg();
  $host = preg_replace('#^https?://(www\.)?zohoapis\.#', 'https://books.zoho.', (string) ($c['api_domain'] ?? 'https://www.zohoapis.com'));
  if (!preg_match('#^https://books\.zoho\.[a-z.]+$#', $host)) $host = 'https://books.zoho.com';
  return $host . '/app/' . rawurlencode((string) $c['org_id']) . '#/invoices/' . rawurlencode($invId);
}
function van_fmt_phone(string $v): string { $d = substr(preg_replace('/\D/', '', $v), -10); return strlen($d) === 10 ? substr($d, 0, 3) . '-' . substr($d, 3, 3) . '-' . substr($d, 6) : trim($v); }
/** Tap on a customer's name: phone, job address, the customer's own address, the job's bill. Read only. */
function van_cust_info(string $ck): array {
  if (!preg_match('/^e:(.+)$/', $ck, $m)) return ['booking' => false];
  bz_left(true);
  if (bk_mock()) {
    $x = null; foreach ((array) (van_read('van-mock-events.json')['events'] ?? []) as $y) if (($y['id'] ?? '') === $m[1]) $x = $y;
    if (!$x) throw new RuntimeException('That booking is not in the calendar any more');
    $name = (string) $x['name']; $phone = (string) ($x['phone'] ?? ''); $addr = (string) ($x['location'] ?? ''); $own = (string) ($x['ownAddr'] ?? '');
    $invId = (string) ($x['invId'] ?? ''); $job = (string) ($x['job'] ?? ''); $when = ($x['day'] ?? '') . ' ' . ($x['time'] ?? '');
  } else {
    $e = bk_get_event($m[1]);
    [$first, $phone] = bk_event_customer($e);
    $d = (string) ($e['description'] ?? '');
    $name = bz_desc_get($d, 'Customer') ?: $first; $addr = trim((string) ($e['location'] ?? '')); $job = bz_item($e);
    $invId = bz_state($e)['id']; $own = ''; $when = '';
  }
  $out = ['booking' => true, 'name' => van_text($name, 60), 'phone' => van_fmt_phone($phone), 'addr' => $addr, 'job' => $job, 'inv' => null];
  if ($invId !== '') {
    $inv = van_close_invoice($invId);
    if ($inv) {
      $out['inv'] = van_bill_view($inv, true);
      if (!bk_mock() && ($cid = (string) ($inv['customer_id'] ?? '')) !== '' && bz_left() > 2) {
        $c = bz_contact($cid);
        if ($c) {
          $own = bz_addr_line($c['billing_address'] ?? null);
          if ($out['phone'] === '') $out['phone'] = van_fmt_phone((string) (($c['mobile'] ?? '') ?: ($c['phone'] ?? '')));
        }
      }
    }
  }
  if ($own !== '' && ($addr === '' || bz_addr_match($addr, $own) !== 'same')) $out['own'] = $own;
  if ($addr === '' && $own !== '') { $out['addr'] = $own; unset($out['own']); }
  return $out;
}
/** The job's address on a bill: his "Work Address" field. */
function van_inv_workaddr(array $inv): string {
  $v = (string) ($inv['cf_work_address'] ?? '');
  if ($v === '') foreach ((array) ($inv['custom_fields'] ?? []) as $f) if (($f['api_name'] ?? '') === 'cf_work_address' || stripos((string) ($f['label'] ?? ''), 'work address') !== false) { $v = (string) ($f['value'] ?? ''); break; }
  return trim(preg_replace('/\s+/u', ' ', strip_tags($v)));
}
/** Customer details from a bill alone (past jobs from Zoho, no booking): work address, the customer's address and phone. */
function van_cust_info_bill(string $invId): array {
  if (!preg_match('/^\d{3,25}$/', $invId)) throw new RuntimeException('Bad bill');
  bz_left(true);
  $inv = van_close_invoice($invId);
  if (!$inv) throw new RuntimeException('That bill is not in Zoho any more');
  $out = ['booking' => false, 'name' => van_text(bz_shown_name((string) ($inv['customer_name'] ?? '')), 60), 'phone' => '', 'addr' => van_inv_workaddr($inv), 'inv' => van_bill_view($inv, true)];
  $own = '';
  if (($cid = (string) ($inv['customer_id'] ?? '')) !== '' && bz_left() > 2) {
    $c = bk_mock() ? null : bz_contact($cid);
    if ($c) { $own = bz_addr_line($c['billing_address'] ?? null); $out['phone'] = van_fmt_phone((string) (($c['mobile'] ?? '') ?: ($c['phone'] ?? ''))); }
  }
  if (bk_mock()) { $out['phone'] = van_fmt_phone((string) ($inv['phone'] ?? '')); $own = (string) ($inv['own'] ?? ''); }
  if ($out['addr'] === '') { $out['addr'] = $own; $own = ''; }
  if ($own !== '' && bz_addr_match($out['addr'], $own) !== 'same') $out['own'] = $own;
  return $out;
}
/** A bill as the page shows it: each work, quantity, price, discount, subtotal, HST, total, paid, due and the payments. */
function van_bill_view(array $inv, bool $payments = false): array {
  $lines = [];
  foreach ((array) ($inv['line_items'] ?? []) as $l) {
    $d = trim((string) (($l['description'] ?? '') ?: ($l['name'] ?? '')));
    $q = (float) ($l['quantity'] ?? 1); $r = (float) ($l['rate'] ?? 0);
    $lines[] = ['desc' => $d, 'qty' => $q, 'rate' => $r, 'total' => (float) ($l['item_total'] ?? $q * $r)];
  }
  $total = (float) ($inv['total'] ?? 0); $bal = (float) ($inv['balance'] ?? 0);
  $tax = 0.0; foreach ((array) ($inv['taxes'] ?? []) as $t) $tax += (float) ($t['tax_amount'] ?? 0);
  $sub = isset($inv['sub_total']) ? (float) $inv['sub_total'] : array_sum(array_column($lines, 'total'));
  $disc = (float) ($inv['discount_total'] ?? 0);
  if (!isset($inv['taxes'])) $tax = max(0, round($total - ($sub - $disc), 2));
  $v = ['id' => (string) $inv['invoice_id'], 'num' => (string) $inv['invoice_number'], 'status' => (string) $inv['status'], 'date' => (string) ($inv['date'] ?? ''),
        'name' => van_text(bz_shown_name((string) ($inv['customer_name'] ?? '')), 60), 'lines' => $lines, 'sub' => $sub, 'disc' => $disc, 'tax' => round($tax, 2),
        'taxPct' => van_close_tax($inv), 'total' => $total, 'bal' => $bal, 'paid' => van_money($total - $bal), 'modified' => (string) ($inv['last_modified_time'] ?? ''),
        'url' => van_zoho_url((string) $inv['invoice_id'])];
  $v['canEdit'] = $v['status'] === 'draft' || (in_array($v['status'], ['sent', 'overdue', 'viewed', 'unpaid'], true) && $v['paid'] < 0.005);
  if ($payments) {
    $ps = $inv['payments'] ?? null;
    if (!is_array($ps)) { try { $ps = bz_get('/invoices/' . rawurlencode($v['id']) . '/payments')['payments'] ?? []; } catch (Throwable $e) { $ps = []; } }
    $v['payments'] = array_map(fn($p) => ['date' => (string) ($p['date'] ?? ''), 'mode' => (string) ($p['payment_mode'] ?? ($p['mode'] ?? '')), 'amount' => (float) ($p['amount'] ?? 0)], $ps);
  }
  return $v;
}
function van_bill_info(string $invId): array {
  if (!preg_match('/^\d{3,25}$/', $invId)) throw new RuntimeException('Bad bill');
  bz_left(true);
  $inv = van_close_invoice($invId);
  if (!$inv) throw new RuntimeException('That bill is not in Zoho any more');
  return van_bill_view($inv, true);
}
/** Edit of an unpaid bill, only on his Save: never when the bill was changed in Zoho since he opened it, never a paid one. */
function van_bill_edit(array $in): array {
  $invId = (string) ($in['id'] ?? '');
  if (!preg_match('/^\d{3,25}$/', $invId)) throw new RuntimeException('Bad bill');
  $lines = van_close_clean_lines((array) ($in['lines'] ?? []));
  if (!$lines) throw new RuntimeException('Add at least one line for the bill');
  $tax = (string) ($in['tax'] ?? '0'); if (!isset(BZ_TAX_IDS[$tax])) $tax = '0';
  $disc = max(0, round((float) ($in['disc'] ?? 0), 2));
  $sub = 0; foreach ($lines as $l) $sub += $l['rate'] * $l['qty'];
  if ($disc > $sub + 0.001) throw new RuntimeException('The discount is more than the work');
  $lock = van_close_lock();
  try {
    bz_left(true);
    $inv = van_close_invoice($invId);
    if (!$inv) throw new RuntimeException('That bill is not in Zoho any more');
    $v = van_bill_view($inv);
    if (!$v['canEdit']) throw new RuntimeException($v['num'] . ' has a payment or is ' . $v['status'] . ' in Zoho. Open it in Zoho to change it.');
    if ((string) ($in['modified'] ?? '') !== $v['modified']) throw new RuntimeException($v['num'] . ' was changed in Zoho since you opened it. Close this and open it again.');
    $body = ['customer_id' => (string) $inv['customer_id'], 'line_items' => array_map(fn($l) => ['description' => $l['desc'], 'rate' => $l['rate'], 'quantity' => $l['qty'], 'tax_id' => BZ_TAX_IDS[$tax]], $lines),
             'discount_type' => 'entity_level', 'is_discount_before_tax' => true, 'discount' => $disc];
    $r = bz_http('PUT', bz_cfg()['api_domain'] . '/books/v3/invoices/' . rawurlencode($invId) . '?' . http_build_query(['organization_id' => bz_cfg()['org_id']]), json_encode($body),
                 ['Authorization: Zoho-oauthtoken ' . bz_token(bz_cfg()), 'Content-Type: application/json']);
    $new = $r['invoice'] ?? (van_close_invoice($invId) ?? $inv);
    van_inv_forget($invId);
    // keep the page's own record of a job closed here in step
    $ck = (string) ($in['ck'] ?? ''); $all = van_read(VAN_CLOSE_FILE);
    foreach ($all as $k => &$c) if (($c['invId'] ?? '') === $invId && ($ck === '' || $k === $ck)) { $c['lines'] = $lines; $c['tax'] = $tax; $c['disc'] = $disc; $c['total'] = (float) ($new['total'] ?? van_close_sum($lines, $tax, $disc)); }
    unset($c); van_write(VAN_CLOSE_FILE, $all);
    $P = van_read(VAN_PAST_FILE); if (isset($P['work'][$invId])) { unset($P['work'][$invId]); $P['at'] = 0; van_write(VAN_PAST_FILE, $P); }
    van_log('billedit ' . $v['num']);
    return van_bill_view($new, true);
  } finally { van_close_unlock($lock); }
}

/** Undo of a close on the page only (Zoho stays as it is). */
function van_close_reopen(string $ck): void {
  $lock = van_close_lock();
  try { $all = van_read(VAN_CLOSE_FILE); if (isset($all[$ck])) { $all[$ck]['state'] = 'reopened'; $all[$ck]['steps'] = array_values(array_diff($all[$ck]['steps'] ?? [], ['material'])); van_write(VAN_CLOSE_FILE, $all); } }
  finally { van_close_unlock($lock); }
}

// ---------------- Preset works: his list, first made from his own past bills ----------------
function van_presets(): array {
  $p = van_read(VAN_PRESET_FILE);
  if (!isset($p['list'])) return ['list' => [], 'learned' => false];
  // a shop test item is not a work (Dec 31, seen in his list)
  $p['list'] = array_values(array_filter($p['list'], fn($w) => !preg_match('/do not buy|test ite/i', (string) ($w['name'] ?? ''))));
  return $p;
}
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
  $rows = array_values(array_filter($rows, fn($r) => $r['rate'] > 1 && !preg_match('/do not buy|test ite/i', $r['name']) && mb_strlen($r['name']) <= 70));
  $keep = array_values(array_filter($rows, fn($r) => $r['n'] >= 2));
  if (count($keep) < 10) $keep = array_slice($rows, 0, 20);
  $p = van_presets_put(array_slice($keep, 0, 20));
  @unlink(van_dir() . '/' . VAN_LEARN_FILE);
  return ['busy' => false, 'done' => $total, 'total' => $total] + $p;
}
