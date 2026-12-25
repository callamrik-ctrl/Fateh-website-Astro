<?php
// The "Work Summary" email: every morning after 9 (Toronto) for the day before, only if someone worked.
// Started by /hours/daily.php (GitHub job "Work summary email"), and as a backup by the check-in page and the dashboard.
// A day is written down as done BEFORE its mail goes out, so it is never mailed twice.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }
require_once __DIR__ . '/_hours.php';

const DM_TO    = BK_NOTIFY_TO;   // info@fatehplumelec.com, from the same address (his word, Dec 25, 2026)
const DM_HOUR  = 9;              // Toronto time, summer and winter
const DM_START = '2026-12-24';   // days up to here had the old sheet's email
const DM_BACK  = 3;              // if some mornings were missed: at most this many days back
const DM_TRIES = 5;              // when the server does not take the mail
const DM_PAGE  = 'https://fatehplumelec.com/hours/';

/** Sends what is due. Safe to call at any time by anyone: the answer holds no figures, and nothing goes out twice. */
function dm_run(): string {
  $s = wh_read('hours-mail.json');   // TEST-ONCE
  if (empty($s['test'])) {   // TEST-ONCE
    $s['test'] = wh_today(); if (!wh_write('hours-mail.json', $s)) return 'cannot save';   // TEST-ONCE
    $m = dm_mail(wh_all(wh_load()), '2026-12-10'); $h = '<p style="font-family:Arial,sans-serif;text-align:center;"><b>TEST</b>: this is how the 9 AM email looks, with the figures of Dec 10.</p>';   // TEST-ONCE
    $ok = bk_mail(DM_TO, 'TEST: ' . $m['subject'], "TEST: this is how the 9 AM email looks, with the figures of Dec 10.\n\n" . $m['text'], [], null, $h . $m['html']);   // TEST-ONCE
    wh_log('summary email test: ' . ($ok ? 'taken by the mail server' : 'NOT taken')); return $ok ? 'test sent' : 'test not taken';   // TEST-ONCE
  }   // TEST-ONCE
  $now = new DateTimeImmutable('now', bk_tz()); $day = wh_add(wh_today(), -1);
  $s = wh_read('hours-mail.json');
  if ((int) $now->format('G') < DM_HOUR || ($s['done'] ?? DM_START) >= $day) return 'nothing due';
  $dir = wh_dir(); $f = $dir ? fopen("$dir/hours-mail.lock", 'c') : false;
  if (!$f || !flock($f, LOCK_EX | LOCK_NB)) return 'already running';
  try {
    $s = wh_read('hours-mail.json') + ['done' => DM_START, 'tries' => 0, 'last' => 0];
    if ($s['done'] >= $day) return 'nothing due';
    if (time() - $s['last'] < 120) return 'just tried';   // a broken sheet or mail server is not asked again and again
    $s['last'] = time(); if (!wh_write('hours-mail.json', $s)) return 'cannot save';
    $all = wh_all(wh_load()); $sent = 0;
    for ($d = max(wh_add($s['done'], 1), wh_add($day, 1 - DM_BACK)); $d <= $day; $d = wh_add($d, 1)) {
      $was = $s; $m = dm_mail($all, $d);
      $s['done'] = $d; $s['tries'] = 0;
      if (!wh_write('hours-mail.json', $s)) return 'cannot save';
      if (!$m) { wh_log("summary email $d: nobody worked"); continue; }
      if (bk_mail(DM_TO, $m['subject'], $m['text'], [], null, $m['html'])) { $sent++; wh_log("summary email $d: taken by the mail server"); continue; }
      $t = $was['tries'] + 1; wh_log("ERROR summary email $d: not taken by the mail server, try $t");
      if ($t < DM_TRIES) wh_write('hours-mail.json', ['tries' => $t] + $was);   // not sent: again at the next call
      return 'mail server did not take it';
    }
    return $sent ? 'sent' : 'nobody worked';
  } finally { flock($f, LOCK_UN); fclose($f); }
}

/** One day's email from the dashboard's own figures, his corrections included. null when nobody worked. */
function dm_mail(array $workers, string $date): ?array {
  $e = fn($x) => htmlspecialchars((string) $x, ENT_QUOTES, 'UTF-8');
  $t = fn($x) => $x === '' ? '—' : wh_dt("$date")->setTime((int) substr($x, 0, 2), (int) substr($x, 3, 2))->format('g:i A');
  $n = fn($x) => rtrim(rtrim(number_format($x, 2, '.', ''), '0'), '.');
  $list = [];
  foreach ($workers as $w) foreach ($w['days'] as $d) if ($d['date'] === $date) $list[] = [$w, $d];
  if (!$list) return null;
  usort($list, fn($a, $b) => strcasecmp($a[0]['name'], $b[0]['name']));
  $pay = $paid = $free = 0; $fix = 0; $cards = $lines = '';
  foreach ($list as [$w, $d]) {
    $set = wh_setting_at($w['settings'], $date); $isPaid = $set['as'] === 'Paid'; $coop = $set['as'] === 'Co-op student'; $first = strtok($w['name'], ' ');
    $net = $d['hours'] === null ? null : round($d['hours'] - $d['break'], 2);
    $bad = $d['need'] !== '' || $d['review']; if ($bad) $fix++;
    $what = match (true) {
      $d['need'] === 'Forgot check out' => "❌ $first forgot to check out", $d['need'] === 'Forgot check in' => "❌ $first forgot to check in",
      $d['need'] === 'Check the time' => '⚠️ Check in and check out are at the same time', $d['need'] !== '' => '⚠️ ' . $d['need'],
      $d['review'] => "⚠️ Please review note, time not matching", default => '✅ Complete' . ($d['edited'] ? ' (time changed by you)' : ''),
    };
    $hrs = '⏱ ' . ($d['hours'] === null ? '—' : $n($d['hours'])) . ' hrs worked • Break ' . $n($d['break']) . ' • ';
    $netText = ($net === null ? '—' : $n($net)) . ($isPaid ? ' payable hrs' : ($coop ? ' Co-op hours (unpaid)' : ' hours (unpaid)'));
    $money = $why = '';
    if ($isPaid) {
      $paid += $net ?? 0; $pay += $d['amount'] ?? 0;
      $money = $d['amount'] === null ? '—' : '$' . number_format($d['amount'], 2);
      $why = $d['ovr'] !== null ? 'set by you' : ($d['amount'] === null ? ($d['hours'] === null ? 'add the missing time' : 'rate not set') : dm_rule($d, $set, $n));
    } else $free += $net ?? 0;
    $note = implode(' • ', array_filter([$d['job'], $d['logNote'], $d['note'] !== '' ? 'Your note: ' . $d['note'] : '']));
    $was = fn($new, $old) => $old !== '' && $old !== $new ? ' <s style="color:#777;font-size:12px;">' . $t($old) . '</s>' : '';
    $cards .= '<div style="border:1px solid #dfe3ea;border-left:5px solid ' . ($bad ? '#d93025' : ($isPaid ? '#0b4ea2' : '#5e35b1')) . ';border-radius:8px;padding:12px 14px;margin:10px 0;background:#fff;">'
      . '<div style="font-size:16px;font-weight:bold;">👷 ' . $e($w['name']) . ($isPaid ? '' : ' <span style="font-size:12px;color:#5e35b1;">' . ($coop ? '🎓 Co-op' : 'Unpaid') . '</span>') . '</div>'
      . '<div style="margin-top:6px;">🟢 In: <b>' . $t($d['start']) . '</b>' . $was($d['start'], $d['logStart']) . ' &nbsp; 🔴 Out: <b>' . $t($d['end']) . '</b>' . $was($d['end'], $d['logEnd']) . '</div>'
      . '<div style="margin-top:4px;">' . $hrs . '<b>' . $netText . '</b></div>'
      . ($isPaid ? '<div style="margin-top:4px;">💵 Pay: <b>' . $money . '</b> <span style="color:#666;">(' . $e($why) . ')</span></div>' : '')
      . '<div style="margin-top:4px;">' . $e($what) . '</div>'
      . ($note !== '' ? '<div style="margin-top:4px;color:#555;">📝 ' . $e($note) . '</div>' : '')
      . ($bad ? '<div style="margin-top:8px;padding:8px;border-radius:6px;background:#fdecea;"><a href="' . DM_PAGE . '" style="color:#b71c1c;font-weight:bold;">Fix it on the dashboard</a></div>' : '') . '</div>';
    $lines .= "\n" . $w['name'] . ($isPaid ? '' : ($coop ? ' (Co-op)' : ' (Unpaid)')) . "\nIn: " . $t($d['start']) . '  Out: ' . $t($d['end']) . "\n$hrs$netText\n" . ($isPaid ? "Pay: $money ($why)\n" : '') . "$what\n" . ($note !== '' ? "Note: $note\n" : '');
  }
  $c = count($list); $label = wh_dt($date)->format('l, M j Y');
  $sum = [$c . ($c === 1 ? ' worker' : ' workers') . ' worked'];
  if ($paid > 0) $sum[] = $n($paid) . ' payable hrs';
  if ($pay > 0) $sum[] = '$' . number_format($pay, 2) . ' pay';
  if ($free > 0) $sum[] = $n($free) . ' co-op hrs (unpaid)';
  if ($fix) $sum[] = "⚠️ $fix to fix";
  $sum = implode(' • ', $sum);
  return ['subject' => "Work Summary – $label" . ($fix ? ' ⚠️' : ''),
    'text' => "Good morning Fateh!\nHere's the work summary for $label:\n$sum\n$lines\nDashboard: " . DM_PAGE . "\n",
    'html' => '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;background:#f6f8fb;padding:16px;border-radius:10px;">'
      . '<div style="font-size:20px;font-weight:bold;color:#0b4ea2;">Good morning Fateh! ☀️</div><div style="margin-top:4px;color:#333;">Here\'s the work summary for <b>' . $label . '</b>:</div>'
      . '<div style="margin-top:10px;padding:10px;background:#e8f0fe;border-radius:8px;font-weight:bold;">📊 ' . $sum . '</div>' . $cards
      . '<div style="margin-top:12px;color:#777;font-size:12px;">Sent automatically from your <a href="' . DM_PAGE . '" style="color:#0b4ea2;">Worker Hours dashboard</a>.</div></div>'];
}
/** Why the pay is what it is, in the words of the old email. */
function dm_rule(array $d, array $set, callable $n): string {
  $r = (float) $set['rate'];
  if ($set['type'] === 'Hourly') return $n($d['hours'] - $d['break']) . ' hrs × $' . number_format($r, 2) . '/hr';
  if ($d['hours'] < WH_HALF_UNDER) return 'half day, under ' . WH_HALF_UNDER . ' hrs';
  return $d['hours'] <= WH_FULL_OVER ? $n($d['hours']) . ' hrs × $' . number_format($r / WH_FULL_DAY, 2) . '/hr' : 'full day, over ' . WH_FULL_OVER . ' hrs';
}
