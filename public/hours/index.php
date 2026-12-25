<?php
// Worker hours dashboard (owner only). Data lives in the worker hours Google Sheet.
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
$v = '11';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#047a69">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="icon" href="/favicon-48.png">
<title>Worker Hours Dashboard</title>
<link rel="stylesheet" href="/hours/hours.css?v=<?= $v ?>">
</head>
<body>
<div id="app"><p class="loading">Loading…</p></div>
<div id="toast" hidden></div>
<script src="/hours/hours.js?v=<?= $v ?>"></script>
</body>
</html>
