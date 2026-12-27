<?php
// Is the Zoho connection for booking invoices working? Yes/no answers only, no customer data, nothing is made or changed.
require __DIR__ . '/_zoho-draft.php';
$cache = sys_get_temp_dir() . '/bz_health_' . md5(__DIR__ . filemtime(__DIR__ . '/_zoho-draft.php')) . '.json';
$h = @is_readable($cache) && filemtime($cache) > time() - 600 ? json_decode((string) file_get_contents($cache), true) : null;
if (!is_array($h)) { $h = bz_health() + ['checked' => date(DATE_RFC3339)]; @file_put_contents($cache, json_encode($h)); }
bk_json($h);
