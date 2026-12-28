<?php
// The record of what was changed on the website for Google, newest first. Whoever changes a page for SEO adds an entry here in the same commit.
// day, page, key (the search it should win), did (what changed), left (what is still open). No figures and no names in this file: the repo is public.
// The place on Google before the change is taken once from the weekly report and kept on the server (seo-changes.json).
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) { http_response_code(404); exit; }
const SE_CHANGES = [
  ['day' => '2026-12-28', 'page' => '/mississauga-electrician.html', 'key' => 'electrician mississauga',
    'did' => ['Only home work named: restaurants, offices, shops and plazas taken out', 'Missing photo replaced with your own panel photo'],
    'left' => ['More text of its own, the page is shorter than the Brampton one']],
  ['day' => '2026-12-28', 'page' => '/vaughan-electrician.html', 'key' => 'electrician vaughan',
    'did' => ['Only home work named: restaurants, offices, shops and plazas taken out', 'Missing photo replaced with your own panel photo'],
    'left' => ['More text of its own, the page is shorter than the Brampton one']],
  ['day' => '2026-12-28', 'page' => '/markham-electrician.html', 'key' => 'electrician markham',
    'did' => ['Only home work named: restaurants, offices, shops and plazas taken out', 'Missing photo replaced with your own panel photo'],
    'left' => ['More text of its own, the page is shorter than the Brampton one']],
  ['day' => '2026-12-28', 'page' => '/caledon-electrician.html', 'key' => 'electrician caledon',
    'did' => ['Only home work named: restaurants, offices, shops and plazas taken out', 'Missing photo replaced with your own panel photo'],
    'left' => ['More text of its own, the page is shorter than the Brampton one']],
  ['day' => '2026-12-28', 'page' => '/etobicoke-electrician.html', 'key' => 'electrician etobicoke',
    'did' => ['Only home work named: restaurants, offices, shops and plazas taken out', 'Missing photo replaced with your own panel photo'],
    'left' => ['More text of its own, the page is shorter than the Brampton one']],
  ['day' => '2026-12-28', 'page' => '/markham-plumber.html', 'key' => 'plumber markham',
    'did' => ['Missing photo replaced with your own water heater photo'],
    'left' => []],
  ['day' => '2026-12-28', 'page' => '/emergency-plumber.html', 'key' => 'emergency plumber brampton',
    'did' => ['New text: first steps, main valve, what can wait', 'Burst pipes moved to their own page', 'New title and description', 'Google rating and new questions'],
    'left' => ['Your own photo from an emergency visit']],
  ['day' => '2026-12-28', 'page' => '/brampton-plumber.html', 'key' => 'plumber brampton',
    'did' => ['“Emergency” and “24/7” taken out, they belong to the emergency page', 'New text: Brampton homes, permits, how to choose a plumber', 'Stock photos replaced', 'New title, description and questions'],
    'left' => ['Your own photo at work in a Brampton home']],
  ['day' => '2026-12-28', 'page' => '/services.html', 'key' => 'plumbing services brampton',
    'did' => ['Page written new, with all plumbing services in one list', 'Wrong links and a missing photo repaired', 'Now in the menu of every page', 'New title, description and questions'],
    'left' => ['Your own photo with the van or tools']],
  ['day' => '2026-12-28', 'page' => '/brampton-electrician.html', 'key' => 'electrician brampton',
    'did' => ['New text: older wiring, panels, EV chargers, ESA', 'Emergency part moved to the emergency electrician page', 'Your own panel photos', 'Only home work named, no commercial electrical'],
    'left' => ['Your own photo at work on a home electrical job']],
  ['day' => '2026-12-28', 'page' => '/burst-pipe-repair.html', 'key' => 'burst pipe repair brampton',
    'did' => ['About twice as much text: first steps, frozen pipes, insurance', 'Links from home page, menu and footer', 'New title, description and questions', 'Google rating added'],
    'left' => ['Your own photos of a split pipe, before and after']],
  ['day' => '2026-12-28', 'page' => '/pipe-repair.html', 'key' => 'pipe repair brampton',
    'did' => ['About twice as much text: copper, Poly-B, Kitec, repair or replace', 'Burst pipes moved to their own page', 'Pipe replacement added to the title', 'Google rating and new questions'],
    'left' => ['Your own photos of a pipe repair, before and after']],
  ['day' => '2026-12-28', 'page' => '/', 'key' => 'plumber brampton',
    'did' => ['One short line for each service, with a link to its own page', 'Emergency wording cut down', 'Shorter questions that lead to the right page'],
    'left' => []],
];
const SE_CHANGES_LEFT = ['Price on these pages: on hold, as you said', 'Links from other websites to these pages'];

/** The record with the place before each change: 'own' = this page, 'first' = [path, place] of another own page that stood higher. */
function se_changes(): array {
  $id = fn($c) => $c['day'] . ' ' . $c['page'] . ' ' . $c['key'];
  $kept = se_read('seo-changes.json'); $r = se_read('seo-report.json');
  $new = array_filter(SE_CHANGES, fn($c) => !isset($kept[$id($c)]) && ($r['total']['m']['to'] ?? '9999') <= $c['day']);
  if ($new) $kept = se_locked('changes', function () use ($new, $r, $id) {
    $kept = se_read('seo-changes.json');
    foreach ($new as $c) {
      $own = null; $first = null; $path = fn($n) => (string) parse_url($r['pages'][$n]['u'] ?? '', PHP_URL_PATH);
      foreach ($r['on'] ?? [] as $x) if ($x[1] === $c['key'] && $x[0] >= 0) { if ($path($x[0]) === $c['page']) $own = $x[4]; elseif ($x[3] >= 3 && (!$first || $x[4] < $first[1])) $first = [$path($x[0]), $x[4]]; }
      $p = current(array_filter($r['pages'], fn($p) => $p['u'] === 'https://' . SE_HOST . $c['page'])) ?: [];
      $kept[$id($c)] = ['own' => $own, 'first' => $first && ($own === null || $first[1] < $own) ? $first : null, 'm' => $p['m'] ?? null, 'to' => $r['total']['m']['to']];
    }
    se_write('seo-changes.json', $kept); return $kept;
  });
  return array_map(fn($c) => $c + ['was' => $kept[$id($c)] ?? null], SE_CHANGES);
}
