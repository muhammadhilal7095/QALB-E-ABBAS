<?php
/* GET /api/quotes.php — today's % change for the company cards on /stock-exchange, used only to
   show the blinking ▲ / ▼ arrows. Data from Finnhub (free key saved in Admin → Members). The
   server asks the provider at most once every 2 minutes for a fixed list of symbols and caches it.
   Without a key it returns ok:false and the page simply hides the arrows. */
declare(strict_types=1);
require __DIR__ . '/_lib.php';

const QUOTE_SYMBOLS = ['AMZN', 'EBAY', 'ETSY', 'GOOGL', 'AAPL', 'MSFT', 'META', 'COIN', 'NFLX', 'ABNB', 'NVDA', 'QQQ'];
const QUOTE_TTL = 120;

$key = trim((string)qa_settings()['quotesKey']);
if ($key === '' || !function_exists('curl_init')) qa_json(200, ['ok' => false, 'quotes' => new stdClass()]);

$file = qa_data_dir() . '/quotes-cache.json';
$cached = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
$fresh = is_array($cached) && (time() - (int)($cached['at'] ?? 0)) < QUOTE_TTL;

$refreshLater = !$fresh && !empty($cached['quotes']) && function_exists('fastcgi_finish_request');
if ($refreshLater) {
    header('Cache-Control: public, max-age=60');
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(['ok' => true, 'updated' => $cached['at'] ?? null, 'quotes' => $cached['quotes']]);
    fastcgi_finish_request();
}
$lock = @fopen(qa_data_dir() . '/quotes-cache.lock', 'c');
$gotLock = $lock && flock($lock, LOCK_EX | LOCK_NB);
if (!$fresh && $gotLock) {
    $mh = curl_multi_init(); $handles = [];
    foreach (QUOTE_SYMBOLS as $sym) {
        $ch = curl_init('https://finnhub.io/api/v1/quote?symbol=' . rawurlencode($sym) . '&token=' . rawurlencode($key));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ['Accept: application/json']]);
        curl_multi_add_handle($mh, $ch); $handles[$sym] = $ch;
    }
    do { $st = curl_multi_exec($mh, $running); if ($running) curl_multi_select($mh, 1.0); } while ($running && $st === CURLM_OK);
    $quotes = [];
    foreach ($handles as $sym => $ch) {
        $j = json_decode((string)curl_multi_getcontent($ch), true);
        if ((int)curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 && is_array($j) && isset($j['c'], $j['dp']) && $j['c'] > 0) {
            $quotes[$sym] = ['c' => round((float)$j['c'], 2), 'dp' => round((float)$j['dp'], 2)];
        }
        curl_multi_remove_handle($mh, $ch); curl_close($ch);
    }
    curl_multi_close($mh);
    if ($quotes) {
        $cached = ['at' => time(), 'quotes' => $quotes];
        @file_put_contents($file, json_encode($cached), LOCK_EX);
    }
}

if ($lock) { if ($gotLock) flock($lock, LOCK_UN); fclose($lock); }
if ($refreshLater) exit;
header('Cache-Control: public, max-age=60');
qa_json(200, ['ok' => !empty($cached['quotes']), 'updated' => $cached['at'] ?? null, 'quotes' => $cached['quotes'] ?? new stdClass()]);
