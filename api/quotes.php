<?php
/* GET /api/quotes.php — today's % change, used only to show the blinking ▲ / ▼ arrows on /stock-exchange.
     • Crypto (live price cards): Coinbase Exchange public market data, no key needed. Today's change =
       latest price vs today's daily open (UTC), the same basis as the COINBASE:… TradingView cards.
     • US shares (company cards): Finnhub, only when a free key is saved in Admin → Members.
     • Gold, silver, platinum, WTI oil (price strip): Twelve Data, only when a free key is saved in
       Admin → Members. Asked at most every 10 minutes (the free plan allows 800 requests a day).
   The server asks the providers at most once every 2 minutes and caches the result.
   Anything that can't be fetched is simply left out, and the page hides that arrow.
   Arrows set by hand in Admin → Members are added for cards without live numbers ({"dir": "up"|"down", "m": true}). */
declare(strict_types=1);
require __DIR__ . '/_lib.php';

const QUOTE_SYMBOLS = ['AMZN', 'EBAY', 'ETSY', 'GOOGL', 'AAPL', 'MSFT', 'META', 'COIN', 'NFLX', 'ABNB', 'NVDA', 'QQQ'];
const QUOTE_CRYPTO = ['COINBASE:BTCUSD' => 'BTC-USD', 'COINBASE:ETHUSD' => 'ETH-USD', 'COINBASE:ETCUSD' => 'ETC-USD', 'COINBASE:LTCUSD' => 'LTC-USD'];
const QUOTE_METALS = ['OANDA:XAUUSD' => 'XAU/USD', 'OANDA:XAGUSD' => 'XAG/USD', 'OANDA:XPTUSD' => 'XPT/USD', 'TVC:USOIL' => 'WTI/USD'];
const QUOTE_TTL = 120;
const QUOTE_METALS_TTL = 600;

/** Live numbers first; hand-set arrows fill the cards that have none. */
function quotes_out(array $live): array {
    foreach (qa_arrows_now() as $sym => $dir) if (!isset($live[$sym])) $live[$sym] = ['dir' => $dir, 'm' => true];
    return $live;
}
if (!function_exists('curl_init')) { $q = quotes_out([]); qa_json(200, ['ok' => (bool)$q, 'quotes' => $q ?: new stdClass()]); }
$key = trim((string)qa_settings()['quotesKey']);
$mkey = trim((string)(qa_settings()['metalsKey'] ?? ''));

$file = qa_data_dir() . '/quotes-cache.json';
$cached = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
$fresh = is_array($cached) && (time() - (int)($cached['at'] ?? 0)) < QUOTE_TTL && ($cached['v'] ?? 0) === 2;

// Stale-while-revalidate: answer with the old numbers at once, refresh after the response is sent.
$refreshLater = !$fresh && !empty($cached['quotes']) && function_exists('fastcgi_finish_request');
if ($refreshLater) {
    header('Cache-Control: public, max-age=60');
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(['ok' => true, 'updated' => $cached['at'] ?? null, 'quotes' => quotes_out((array)$cached['quotes'])]);
    fastcgi_finish_request();
}
$lock = @fopen(qa_data_dir() . '/quotes-cache.lock', 'c');
$gotLock = $lock && flock($lock, LOCK_EX | LOCK_NB);
if (!$fresh && $gotLock) {
    $mh = curl_multi_init(); $handles = [];
    $add = function (string $id, string $url) use ($mh, &$handles) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: qalbeabbas-site/1.0']]);
        curl_multi_add_handle($mh, $ch); $handles[$id] = $ch;
    };
    foreach (QUOTE_CRYPTO as $sym => $product) $add($sym, 'https://api.exchange.coinbase.com/products/' . $product . '/candles?granularity=86400');
    $askMetals = $mkey !== '' && (time() - (int)($cached['metalsAt'] ?? 0)) >= QUOTE_METALS_TTL;
    if ($askMetals) $add('@metals', 'https://api.twelvedata.com/quote?symbol=' . rawurlencode(implode(',', QUOTE_METALS)) . '&apikey=' . rawurlencode($mkey));
    if ($key !== '') foreach (QUOTE_SYMBOLS as $sym) $add($sym, 'https://finnhub.io/api/v1/quote?symbol=' . rawurlencode($sym) . '&token=' . rawurlencode($key));
    do { $st = curl_multi_exec($mh, $running); if ($running) curl_multi_select($mh, 1.0); } while ($running && $st === CURLM_OK);
    $quotes = []; $metalsAt = (int)($cached['metalsAt'] ?? 0);
    // Metals are asked less often: keep the last numbers in between.
    if ($mkey !== '' && !$askMetals) foreach (QUOTE_METALS as $sym => $_) if (isset($cached['quotes'][$sym])) $quotes[$sym] = $cached['quotes'][$sym];
    foreach ($handles as $sym => $ch) {
        $ok = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200;
        $j = json_decode((string)curl_multi_getcontent($ch), true);
        if ($sym === '@metals') {
            // Batch answer: {"XAU/USD": {...}, ...}; percent_change is against the previous close.
            $got = false;
            foreach (QUOTE_METALS as $tvSym => $tdSym) {
                $q = $j[$tdSym] ?? null;
                if ($ok && is_array($q) && isset($q['close'], $q['percent_change']) && is_numeric($q['percent_change']) && (float)$q['close'] > 0) {
                    $quotes[$tvSym] = ['c' => (float)$q['close'], 'dp' => round((float)$q['percent_change'], 2)]; $got = true;
                } elseif (isset($cached['quotes'][$tvSym])) $quotes[$tvSym] = $cached['quotes'][$tvSym];
            }
            if ($got) $metalsAt = time(); else $metalsAt = time() - QUOTE_METALS_TTL + 120; // failed: try again in 2 minutes
        } elseif ($ok && isset(QUOTE_CRYPTO[$sym])) {
            // newest daily candle first: [time, low, high, open, close, volume]
            $c = $j[0] ?? null;
            if (is_array($c) && count($c) >= 5 && (float)$c[3] > 0) $quotes[$sym] = ['c' => (float)$c[4], 'dp' => round(((float)$c[4] - (float)$c[3]) / (float)$c[3] * 100, 2)];
        } elseif ($ok && is_array($j) && isset($j['c'], $j['dp']) && $j['c'] > 0) {
            $quotes[$sym] = ['c' => round((float)$j['c'], 2), 'dp' => round((float)$j['dp'], 2)];
        }
        curl_multi_remove_handle($mh, $ch); curl_close($ch);
    }
    curl_multi_close($mh);
    if ($quotes) {
        $cached = ['v' => 2, 'at' => time(), 'metalsAt' => $metalsAt, 'quotes' => $quotes];
        @file_put_contents($file, json_encode($cached), LOCK_EX);
    }
}

if ($lock) { if ($gotLock) flock($lock, LOCK_UN); fclose($lock); }
if ($refreshLater) exit;
header('Cache-Control: public, max-age=60');
$out = quotes_out((array)($cached['quotes'] ?? []));
qa_json(200, ['ok' => (bool)$out, 'updated' => $cached['at'] ?? null, 'quotes' => $out ?: new stdClass()]);
