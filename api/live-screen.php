<?php
/* /live-screen?d=ID — the live TradingView screen on its own, for a destination set in
   Admin → Live room → Destinations. Put it on any page of this website or on your other
   websites with the embed code from the admin (allowed websites only). */
declare(strict_types=1);
require __DIR__ . '/_lib.php';

$s = qa_settings();
$id = preg_replace('/[^a-z0-9]/', '', (string)($_GET['d'] ?? ''));
$dest = null;
foreach ((array)$s['screenDests'] as $d) if (($d['id'] ?? '') === $id) { $dest = $d; break; }
// Only the websites listed as destinations may show this page inside their pages.
$allow = ["'self'"];
foreach ((array)$s['screenDests'] as $d) if (!empty($d['on']) && ($d['kind'] ?? '') === 'site' && preg_match('#^https://[a-z0-9.-]+$#', (string)($d['where'] ?? ''))) $allow[] = $d['where'];
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
header('X-Robots-Tag: noindex');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' https://s3.tradingview.com; frame-src https://www.tradingview-widget.com https://s.tradingview.com https://www.tradingview.com; media-src 'self' blob:; frame-ancestors " . implode(' ', array_unique($allow)));
$h = fn($t) => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
$js = '/assets/js/screen-view.min.js?v=' . @filemtime(dirname(__DIR__) . '/assets/js/screen-view.min.js');
$on = $dest && !empty($dest['on']);
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Live TradingView screen | Qalb-E-Abbas</title>
<style>
  html, body { height: 100%; margin: 0; }
  body { display: flex; flex-direction: column; background: #05080F; color: #E2E8F0; font: 15px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; }
  .bar { display: flex; align-items: center; gap: 10px; padding: 8px 12px; background: linear-gradient(90deg, rgba(220,38,38,.25), rgba(220,38,38,.06)); border-bottom: 1px solid rgba(239,68,68,.4); }
  .dot { width: 10px; height: 10px; border-radius: 50%; background: #64748B; flex: none; }
  .live .dot { background: #EF4444; animation: p 1.6s infinite; }
  @keyframes p { 50% { opacity: .35; } }
  .bar b { color: #fff; letter-spacing: .04em; }
  .t { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  button { padding: 6px 12px; border-radius: 999px; border: 1px solid rgba(255,255,255,.25); background: rgba(255,255,255,.08); color: #fff; font: inherit; font-size: .85rem; font-weight: 600; cursor: pointer; }
  button.pri { background: #2563EB; border-color: #2563EB; border-radius: 10px; padding: 9px 16px; }
  .stage { position: relative; flex: 1; min-height: 220px; display: grid; grid-template-columns: minmax(0, 1fr); place-items: center; }
  video { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: contain; background: #05080F; }
  [hidden] { display: none !important; }
  .msg { position: relative; margin: 0; padding: 0 20px; text-align: center; color: #CBD5E1; }
  .paused { position: absolute; inset: 0; display: grid; place-items: center; background: rgba(5,8,15,.82); color: #fff; font-weight: 600; text-align: center; padding: 20px; }
  form { position: relative; box-sizing: border-box; width: 100%; max-width: 380px; padding: 18px; display: grid; gap: 10px; text-align: left; }
  form h2 { margin: 0; font-size: 1.1rem; color: #fff; }
  form p { margin: 0; font-size: .9rem; color: #CBD5E1; }
  input { padding: 10px 12px; border-radius: 10px; border: 1px solid #334155; background: #0F172A; color: #fff; font: inherit; }
  .err { color: #FCA5A5; }
  a { color: #93C5FD; }
  .fb { position: absolute; inset: 0; display: flex; flex-direction: column; }
  .fb__note { margin: 0; padding: 6px 12px; font-size: .82rem; color: #CBD5E1; background: #0B1220; border-bottom: 1px solid #1E293B; }
  .fb__chart { flex: 1; min-height: 0; }
  .fb__chart .tradingview-widget-container, .fb__chart .tradingview-widget-container__widget { height: 100%; }
  .foot { padding: 6px 12px; font-size: .78rem; color: #94A3B8; border-top: 1px solid #1E293B; }
</style>
</head>
<body>
<div class="bar" data-sv-bar><span class="dot"></span><b data-sv-state>LIVE</b><span class="t"><?= $h($dest['name'] ?? 'Live TradingView screen') ?></span><button type="button" data-sv-full>Full screen</button></div>
<main class="stage" data-sv data-dest="<?= $h($on ? $dest['id'] : '') ?>" data-access="<?= $h($dest['access'] ?? 'members') ?>" data-chart="<?= $h($dest['chart'] ?? 'OANDA:XAUUSD') ?>">
  <div class="fb" data-sv-fallback hidden><p class="fb__note">My live screen is off right now, so here is the live market chart. My TradingView screen appears here by itself when I go live.</p><div class="fb__chart" data-sv-chart></div></div>
  <video data-sv-video playsinline autoplay muted hidden></video>
  <p class="msg" data-sv-msg><?= $on ? 'Checking if the live screen is on…' : 'This live screen is switched off.' ?></p>
  <div class="paused" data-sv-paused hidden>Paused for a moment. Back shortly…</div>
  <form data-sv-signin hidden>
    <h2>Members only</h2>
    <p>Sign in with the Member ID and email from your Stock Market Club welcome email.</p>
    <input name="memberId" required maxlength="30" placeholder="Member ID, e.g. QAS-1A2B3C" autocomplete="off" aria-label="Member ID">
    <input name="email" type="email" required maxlength="120" placeholder="Email" autocomplete="email" aria-label="Email">
    <p class="err" data-sv-err hidden></p>
    <button class="pri" type="submit">Sign in and watch</button>
    <p>Not a member? <a href="<?= $h(QA_SITE) ?>/stock-exchange#pricing" target="_blank" rel="noopener">See the plans</a></p>
  </form>
</main>
<div class="foot">Live screen by <a href="<?= $h(QA_SITE) ?>/stock-exchange" target="_blank" rel="noopener">Qalb-E-Abbas</a> · Charts by TradingView · For information only, not investment advice.</div>
<script src="<?= $h($js) ?>" defer></script>
</body>
</html>
