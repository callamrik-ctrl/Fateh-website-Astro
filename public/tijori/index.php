<?php
// Private page (owner only, login by SMS code). Not linked from the site. The data lives in the owner's Google Sheet.
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
$v = '8';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#ffffff">
<link rel="icon" href="/favicon-48.png">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<title>Tijori</title>
<link rel="stylesheet" href="/tijori/tijori.css?v=<?= $v ?>">
</head>
<body>
<div class="login" id="login" hidden>
  <h1>Tijori</h1>
  <button class="btn pri" id="lsend" onclick="sendCode(this)">Send code to my phone</button>
  <form id="lcode" onsubmit="checkCode();return false">
    <input class="inp" id="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="Code" aria-label="6-digit code">
    <button class="btn" id="lgo">Open</button>
  </form>
  <div id="lmsg" role="alert"></div>
</div>
<div id="app" hidden>
<div class="rain" id="rl" aria-hidden="true"></div><div class="rain" id="rr" aria-hidden="true"></div>
<div class="bar"><span class="rt" title="Falling dollars">💵<button class="tg xs" id="rtg" role="switch" aria-checked="false" aria-label="Falling dollars" onclick="if(D)toggleRain()"></button></span><div class="shell">
  <div id="dropw"><h1>Expense Analysis</h1><button class="upto" id="upto" onclick="dropOn=!dropOn;$('drop').style.display=dropOn?'':'none'"></button><div class="drop" id="drop" style="display:none"></div></div>
  <div class="ctl">
    <select class="sel" id="month" aria-label="Month" onchange="pickMonth(this.value)"></select>
    <button class="btn pri" onclick="if(D)addForm('')">+ Add expense</button>
    <button class="btn" id="gs" onclick="if(D)getStatements()">Get new statements</button>
    <button class="ico" id="rf" title="Refresh" aria-label="Refresh" onclick="load()"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 11a8 8 0 1 0-.9 5"/><path d="M20 4v7h-7"/></svg></button>
  </div>
</div></div>
<div class="shell">
  <div class="tabs">
    <button class="on" id="t1" onclick="tabHome('p1')">Expense Analysis</button>
    <button id="t3" onclick="tabHome('p3')">Fixed and Variable expenses</button>
    <button id="t2" onclick="tabHome('p2')">Search</button>
  </div>
  <div class="page on" id="p1"><div class="load">Loading…</div></div>
  <div class="page" id="p3"></div>
  <div class="page" id="p2"></div>
</div>
</div>
<div id="pop" onclick="if(event.target===this)closePop()"><div id="pbox" role="dialog" aria-modal="true"></div></div>
<div id="toast" role="status"></div>
<script src="/tijori/tijori.js?v=<?= $v ?>"></script>
</body>
</html>
