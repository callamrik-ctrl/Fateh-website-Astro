<?php
// Private SEO dashboard (owner only, login by SMS code). Not linked from the site.
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
$v = '6';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#f5f8fd">
<meta name="apple-mobile-web-app-title" content="SEO">
<link rel="icon" href="/favicon-48.png">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<title>Website on Google</title>
<link rel="stylesheet" href="/seo/seo.css?v=<?= $v ?>">
</head>
<body>
<div id="app"><p class="loading">Loading…</p></div>
<div id="sheet" hidden></div>
<div id="toast" role="status" hidden></div>
<script src="/seo/seo.js?v=<?= $v ?>"></script>
</body>
</html>
