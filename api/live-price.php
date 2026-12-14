<?php
/* GET /api/live-price.php?s=OANDA:XAUUSD — the latest OANDA price (bid, like TradingView's OANDA charts)
   for the Gold Bank chart, asked every second. Kept for 1 second on the server, so OANDA gets at most one
   request a second however many people watch. */
declare(strict_types=1);
require __DIR__ . '/_lib.php';

header('Cache-Control: no-store');
qa_rate_limit('live-price', 900, 600);
$sym = strtoupper(trim((string)($_GET['s'] ?? '')));
$ins = qa_oanda_instrument($sym);
if ($ins === '' || !qa_oanda_on()) qa_json(200, ['ok' => false, 'error' => 'No live price for this market.']);

$file = qa_data_dir() . '/price-' . strtolower($ins) . '.json';
$c = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
$fresh = is_array($c) && microtime(true) - (float)($c['at'] ?? 0) < 1.0;
if (!$fresh) {
    $lock = @fopen($file . '.lock', 'c');
    if ($lock && flock($lock, LOCK_EX | LOCK_NB)) {
        $acc = qa_oanda_account();
        $j = $acc !== '' ? qa_oanda_get('/v3/accounts/' . rawurlencode($acc) . '/pricing?instruments=' . rawurlencode($ins)) : null;
        $p = $j['prices'][0] ?? null;
        if ($p && isset($p['bids'][0]['price'])) {
            $c = ['at' => microtime(true), 'p' => (float)$p['bids'][0]['price'], 'ask' => (float)($p['asks'][0]['price'] ?? 0), 't' => (float)$p['time'], 'open' => !empty($p['tradeable'])];
            @file_put_contents($file, json_encode($c), LOCK_EX);
        }
        flock($lock, LOCK_UN);
    }
    if ($lock) fclose($lock);
}
if (!is_array($c) || !isset($c['p'])) qa_json(200, ['ok' => false, 'error' => 'Live price not available right now.']);
qa_json(200, ['ok' => true, 'p' => $c['p'], 'ask' => $c['ask'], 't' => $c['t'], 'open' => $c['open']]);
