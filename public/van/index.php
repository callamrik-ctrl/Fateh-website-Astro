<?php
// Van stock app (Sprinter). Phone-first page; data lives in the "Van Stock - Sprinter" Google Sheet.
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
$v = '10';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#1c3a73">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Van Stock">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="icon" href="/favicon-48.png">
<title>Van Stock</title>
<link rel="stylesheet" href="/van/van.css?v=<?= $v ?>">
</head>
<body>
<div id="app"><p class="loading">Loading…</p></div>
<div id="toast" hidden></div>
<script src="/van/van.js?v=<?= $v ?>"></script>
</body>
</html>
