<?php
declare(strict_types=1);
/**
 * GET /api/gold-forecast.php?m=gold|silver|oil|btc|eth|etc: our own month-by-month price projection (US$),
 * worked out from live prices and refreshed on its own every 6 hours. No key needed.
 *
 *  - History: monthly candles on Binance (gold: PAXG, a token backed 1:1 by an ounce of gold, since 2020;
 *    silver and WTI oil: Binance futures, since they were listed; crypto: Binance spot, since 2017/2018).
 *  - Today's price and this month's open/low/high: gold and silver use the Binance spot index (average of
 *    spot feeds, the same price as our live chart) turned from USDT into US dollars; others the live Binance price.
 *  - Trend per month = half the average monthly change (up to 5 years) + half the last 12 months', capped,
 *    weaker when there are less than 3 years of prices, and fading by 10 % each month further out.
 *  - Each month: open = last month's close, close = open × trend, low/high = the typical monthly
 *    range of the last 24 months spread around the open and close.
 * This month's open/low/high are real prices so far; only its close and later months are projected.
 * The projection is kept for a minute, so today's price on the page stays in step with the chart.
 * It is a statistical projection from past prices, not a promise of future prices.
 */
require __DIR__ . '/_lib.php';

const GF_TTL = 60;         // 1 minute: today's price stays close to the live chart
const GF_MONTHS = 24;      // months after the current one
const GF_OZ_G = 31.1034768;
const GF_FADE = 0.9;       // each month keeps 90 % of the previous month's trend
const GF_SPOT = 'https://data-api.binance.vision/api/v3/';
const GF_FUT = 'https://fapi.binance.com/fapi/v1/';
// market => [history klines URL, live price URL, cap on the monthly trend, sold per gram too?, Binance spot index pair]
const GF_MARKETS = [
    'gold'   => [GF_SPOT . 'klines?symbol=PAXGUSDT&interval=1M&limit=120', GF_FUT . 'ticker/price?symbol=XAUUSDT', 0.025, true, 'XAUUSDT'],
    'silver' => [GF_FUT . 'klines?symbol=XAGUSDT&interval=1M&limit=120', GF_FUT . 'ticker/price?symbol=XAGUSDT', 0.03, true, 'XAGUSDT'],
    'oil'    => [GF_FUT . 'klines?symbol=CLUSDT&interval=1M&limit=120', GF_FUT . 'ticker/price?symbol=CLUSDT', 0.03, false],
    'btc'    => [GF_SPOT . 'klines?symbol=BTCUSDT&interval=1M&limit=120', GF_SPOT . 'ticker/price?symbol=BTCUSDT', 0.04, false],
    'eth'    => [GF_SPOT . 'klines?symbol=ETHUSDT&interval=1M&limit=120', GF_SPOT . 'ticker/price?symbol=ETHUSDT', 0.04, false],
    'etc'    => [GF_SPOT . 'klines?symbol=ETCUSDT&interval=1M&limit=120', GF_SPOT . 'ticker/price?symbol=ETCUSDT', 0.04, false],
];
$mk = strtolower((string)($_GET['m'] ?? 'gold'));
if (!isset(GF_MARKETS[$mk])) qa_json(422, ['ok' => false, 'error' => 'Unknown market.']);

qa_rate_limit('gold-forecast', 60, 600);
if (!function_exists('curl_init')) qa_json(503, ['ok' => false, 'error' => 'Not available on this server.']);

function gf_get(string $url): ?array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 9, CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: qalbeabbas-site/1.0']]);
    $raw = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $j = json_decode($raw, true);
    return $code === 200 && is_array($j) ? $j : null;
}

/** USDT → US dollar rate (Coinbase, then Kraken), shared 60-second cache with api/candles.php. */
function gf_usdt_usd(): float {
    $file = qa_data_dir() . '/usdt-usd.json';
    $c = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    if (is_array($c) && time() - (int)($c['at'] ?? 0) < 60 && (float)($c['k'] ?? 0) > 0.9) return (float)$c['k'];
    $v = (float)(gf_get('https://api.exchange.coinbase.com/products/USDT-USD/ticker')['price'] ?? 0);
    if (!($v > 0.9 && $v < 1.1)) { $r = gf_get('https://api.kraken.com/0/public/Ticker?pair=USDTZUSD'); $v = (float)(array_values((array)($r['result'] ?? []))[0]['c'][0] ?? 0); }
    if ($v > 0.9 && $v < 1.1) { @file_put_contents($file, json_encode(['at' => time(), 'k' => $v])); return $v; }
    return is_array($c) && (float)($c['k'] ?? 0) > 0.9 ? (float)$c['k'] : 1.0;
}

function gf_build(string $mk): ?array {
    [$histUrl, $nowUrl, $cap, $perGram] = GF_MARKETS[$mk];
    $idx = GF_MARKETS[$mk][4] ?? null;
    $k = gf_get($histUrl);
    if (!$k || count($k) < 7) return null;
    $m = array_map(fn($r) => ['t' => intdiv((int)$r[0], 1000), 'o' => (float)$r[1], 'h' => (float)$r[2], 'l' => (float)$r[3], 'c' => (float)$r[4]], $k);
    $cur = array_pop($m);                                   // the month in progress
    $done = array_slice($m, -60);                           // finished months, up to 5 years

    $ret = [];
    for ($i = 1; $i < count($done); $i++) $ret[] = log($done[$i]['c'] / $done[$i - 1]['c']);
    $avg = fn(array $a) => $a ? array_sum($a) / count($a) : 0.0;
    $mu = 0.5 * $avg($ret) + 0.5 * $avg(array_slice($ret, -12));
    $mu = max(-$cap, min($cap, $mu));
    $mu *= min(1.0, count($ret) / 36);                     // less than 3 years of history: trust the trend less
    $range = $avg(array_map(fn($b) => log($b['h'] / $b['l']), array_slice($done, -24)));   // typical high/low spread

    $now = 0.0; $scale = null;
    if ($idx) {                                             // gold/silver: the real spot index, in US dollars
        $k = gf_usdt_usd();
        $ik = gf_get(GF_FUT . 'indexPriceKlines?pair=' . $idx . '&interval=1M&limit=1');
        $pi = gf_get(GF_FUT . 'premiumIndex?symbol=' . $idx);
        $b = is_array($ik) ? end($ik) : null;
        if (is_array($b) && (int)$b[0] === $cur['t'] * 1000 && (float)$b[4] > 0) {
            $cur = ['t' => $cur['t'], 'o' => $b[1] * $k, 'h' => $b[2] * $k, 'l' => $b[3] * $k, 'c' => $b[4] * $k];
            $scale = 1.0;
        }
        $now = (float)($pi['indexPrice'] ?? 0) * $k;
    }
    if (!($now > 0)) { $live = gf_get($nowUrl); $now = $live && (float)($live['price'] ?? 0) > 0 ? (float)$live['price'] : $cur['c']; }
    $scale = $scale ?? $now / $cur['c'];                    // history → live price (gold: PAXG → spot gold)
    $dp = $now >= 100 ? 2 : ($now >= 1 ? 3 : 5);
    $r2 = fn(float $v) => round($v, $dp);

    $rows = [];
    // The current month: real open/low/high so far, projected close for the days left.
    $start = $cur['t']; $end = strtotime(gmdate('Y-m-01', $start) . ' +1 month');
    $left = max(0.0, ($end - time()) / max(1, $end - $start));
    $close = $now * exp($mu * $left);
    // open/low/high are the real prices so far this month (only stretched to take in today's live price)
    $rows[] = ['m' => gmdate('Y-m', $start), 'o' => $r2($cur['o'] * $scale), 'l' => $r2(min($cur['l'] * $scale, $now)),
               'h' => $r2(max($cur['h'] * $scale, $now)), 'c' => $r2($close), 'now' => true];
    $open = $close; $t = $end;
    for ($i = 0; $i < GF_MONTHS; $i++) {
        $muM = $mu * pow(GF_FADE, $i + 1);                   // the trend fades month by month
        $c = $open * exp($muM);
        $extra = exp(max(0.0, $range - abs($muM)) / 2);
        $rows[] = ['m' => gmdate('Y-m', $t), 'o' => $r2($open), 'l' => $r2(min($open, $c) / $extra), 'h' => $r2(max($open, $c) * $extra), 'c' => $r2($c)];
        $open = $c; $t = strtotime(gmdate('Y-m-01', $t) . ' +1 month');
    }
    foreach ($rows as &$r) $r['pct'] = round(($r['c'] / $r['o'] - 1) * 100, 1);
    unset($r);
    return ['ok' => true, 'm' => $mk, 'now' => $r2($now), 'gram' => $perGram ? GF_OZ_G : null, 'trend' => round((exp($mu) - 1) * 100, 2), 'range' => round((exp($range) - 1) * 100, 1),
            'months' => count($done), 'at' => gmdate('c'), 'rows' => $rows];
}

$file = qa_data_dir() . '/forecast-' . $mk . '.json';
$c = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
if (!is_array($c) || time() - strtotime((string)($c['at'] ?? '')) > GF_TTL) {
    $lock = @fopen($file . '.lock', 'c');
    if ($lock && flock($lock, LOCK_EX | LOCK_NB)) {
        $fresh = gf_build($mk);
        if ($fresh) { @file_put_contents($file, json_encode($fresh), LOCK_EX); $c = $fresh; }
        flock($lock, LOCK_UN);
    }
    if ($lock) fclose($lock);
}
if (!is_array($c) || empty($c['rows'])) qa_json(200, ['ok' => false, 'error' => 'The forecast could not be worked out right now.']);
header('Cache-Control: public, max-age=60');
qa_json(200, $c);
