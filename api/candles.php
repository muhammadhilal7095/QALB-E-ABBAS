<?php
/* GET /api/candles.php?s=OANDA:XAUUSD&i=15[&mtf=1]     i = 1, 5, 15, 30, 60, 240 (minutes) or D
   Price candles for the Gold Bank chart on /stock-exchange (our own chart and indicator).
     • No key needed: crypto from Coinbase / Binance; gold, silver, platinum, palladium, oil, natural gas,
       copper and the big US shares from Binance futures (Bybit and OKX for gold and silver if Binance
       doesn't answer).
     • Everything else (other currencies and shares): Twelve Data, with the free key saved in Admin → Members.
       The free plan allows 8 requests a minute and 800 a day, so answers are cached and a daily budget is kept.
   Answer: {ok, src, s, i, bars:[[time,open,high,low,close,volume],…]} oldest first, times in UTC seconds.
   With mtf=1 also {mtf:{"15":bars,"60":bars,"240":bars,"1D":bars}} for the trend table. */
declare(strict_types=1);
require __DIR__ . '/_lib.php';

const CD_TTL = ['1' => 60, '5' => 120, '15' => 240, '30' => 300, '60' => 900, '240' => 1800, 'D' => 3600];
const CD_LIVE = 15;           // seconds: free sources (Binance, Bybit, OKX, Coinbase) are refreshed this often so the last candle moves live
const CD_FMT = 2;             // cache format: 2 = 4-hour / daily candles start at 17:00 New York (older caches are not reused)
const CD_KEEP = 1500;         // candles kept and sent for the chart (Binance's most in one request; long history like TradingView)
const CD_TD_DAY = 600;        // Twelve Data requests a day for this chart (the arrows use the rest)
const CD_TD_MIN = 6;          // … and a minute

qa_rate_limit('candles', 120, 600);
$sym = strtoupper(trim((string)($_GET['s'] ?? 'OANDA:XAUUSD')));
$iv = (string)($_GET['i'] ?? '15');
if ($iv === '1D') $iv = 'D';
if (!isset(CD_TTL[$iv])) qa_json(422, ['ok' => false, 'error' => 'Unknown time frame.']);
if (!preg_match('/^[A-Z0-9_]{1,20}:[A-Z0-9_.\-]{1,20}$/', $sym)) qa_json(422, ['ok' => false, 'error' => 'Unknown market.']);
if (!function_exists('curl_init')) qa_json(503, ['ok' => false, 'error' => 'Live prices are not available on this server.']);

/** Where the candles can come from, best first: [['bf','XAUUSDT'], ['td','XAU/USD'], …].
    bf = Binance futures, bs = Binance spot, by = Bybit, ok = OKX (all public, no key), cb = Coinbase, td = Twelve Data (key). */
function cd_sources(string $sym): array {
    [$ex, $t] = explode(':', $sym, 2);
    // OANDA markets: the official OANDA feed first (same prices as TradingView's OANDA charts) when a token is saved.
    if (($oa = qa_oanda_instrument($sym)) !== '' && qa_oanda_on()) return array_merge([['oa', $oa]], cd_sources_free($sym));
    return cd_sources_free($sym);
}
function cd_sources_free(string $sym): array {
    [$ex, $t] = explode(':', $sym, 2);
    if ($ex === 'COINBASE' && preg_match('/^([A-Z0-9]{2,10})USD$/', $t, $m)) return [['cb', $m[1] . '-USD']];
    if ($ex === 'BINANCE' && preg_match('/^[A-Z0-9]{2,12}USDT$/', $t)) return [['bs', $t]];
    $metal = ['XAUUSD' => 'XAU', 'XAGUSD' => 'XAG', 'XPTUSD' => 'XPT', 'XPDUSD' => 'XPD'];
    if (in_array($ex, ['OANDA', 'FX', 'FX_IDC', 'TVC'], true) && isset($metal[$t])) {
        $m = $metal[$t];
        $list = in_array($m, ['XAU', 'XAG'], true) ? [['bi', $m . 'USDT'], ['bf', $m . 'USDT']] : [['bf', $m . 'USDT']];
        if ($m === 'XAU' || $m === 'XAG') { $list[] = ['by', $m . 'USDT']; $list[] = ['ok', $m . '-USDT-SWAP']; }
        $list[] = ['td', $m . '/USD'];
        return $list;
    }
    if ($sym === 'TVC:USOIL') return [['bf', 'CLUSDT'], ['td', 'WTI/USD']];
    if ($sym === 'PEPPERSTONE:NATGAS') return [['bf', 'NATGASUSDT']];
    if ($sym === 'CAPITALCOM:COPPER') return [['bf', 'COPPERUSDT']];
    if (in_array($ex, ['OANDA', 'FX', 'FX_IDC'], true) && preg_match('/^([A-Z]{3})([A-Z]{3})$/', $t, $m)) {
        return [['td', $m[1] . '/' . $m[2]]];   // (Bybit's EURUSD/GBPUSD contracts trade too thinly: many empty candles)
    }
    if (in_array($ex, ['NASDAQ', 'NYSE'], true) && preg_match('/^[A-Z]{1,8}$/', $t)) return [['bf', $t . 'USDT'], ['td', $t]];
    if (in_array($ex, ['NASDAQ', 'NYSE'], true) && preg_match('/^[A-Z.]{1,8}$/', $t)) return [['td', $t]];
    return [];
}
const CD_NAME = ['oa' => 'OANDA', 'bi' => 'Spot price (Binance index, USD)', 'cb' => 'Coinbase', 'bs' => 'Binance', 'bf' => 'Binance futures', 'by' => 'Bybit futures', 'ok' => 'OKX futures', 'td' => 'Twelve Data'];
$tdKey = trim((string)(qa_settings()['metalsKey'] ?? '')) ?: trim((string)getenv('TWELVEDATA_KEY'));
$srcs = array_values(array_filter(cd_sources($sym), fn($x) => $x[0] !== 'td' || $tdKey !== ''));
if (!cd_sources($sym)) qa_json(200, ['ok' => false, 'unsupported' => true, 'error' => 'The Gold Bank chart is not available for this market yet.']);
if (!$srcs) qa_json(200, ['ok' => false, 'nokey' => true, 'error' => 'The Gold Bank chart for this market is switched on soon. Use the TradingView tab for now.']);

/** Twelve Data budget: true if one more request is allowed now. */
function cd_td_allow(): bool {
    $ok = false;
    qa_update('candles-budget', function (array $b) use (&$ok) {
        $day = gmdate('Y-m-d'); $min = (int)floor(time() / 60);
        if (($b['day'] ?? '') !== $day) $b = ['day' => $day, 'n' => 0, 'min' => $min, 'm' => 0];
        if (($b['min'] ?? 0) !== $min) { $b['min'] = $min; $b['m'] = 0; }
        if ($b['n'] < CD_TD_DAY && $b['m'] < CD_TD_MIN) { $b['n']++; $b['m']++; $ok = true; }
        return $b;
    });
    return $ok;
}

/** Several GET requests at the same time; returns the decoded answers in the same order (null for a failed one). */
function cd_get_many(array $urls): array {
    $mh = curl_multi_init(); $hs = [];
    foreach ($urls as $i => $url) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 9, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: qalbeabbas-site/1.0']]);
        curl_multi_add_handle($mh, $ch); $hs[$i] = $ch;
    }
    do { $st = curl_multi_exec($mh, $run); if ($run) curl_multi_select($mh, 1.0); } while ($run && $st === CURLM_OK);
    $out = [];
    foreach ($hs as $i => $ch) {
        $j = json_decode((string)curl_multi_getcontent($ch), true);
        $out[$i] = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 && is_array($j) ? $j : null;
        curl_multi_remove_handle($mh, $ch);
    }
    curl_multi_close($mh);
    return $out;
}
function cd_get(string $url): ?array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 9, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: qalbeabbas-site/1.0']]);
    $raw = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $j = json_decode($raw, true);
    return $code === 200 && is_array($j) ? $j : null;
}

/** US dollars per USDT (Coinbase, then Kraken), kept 60 seconds; 1.0 if neither answers. */
function cd_usdt_usd(): float {
    static $k = null; if ($k !== null) return $k;
    $file = qa_data_dir() . '/usdt-usd.json';
    $c = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    if (is_array($c) && time() - (int)($c['at'] ?? 0) < 60 && (float)($c['k'] ?? 0) > 0.9) return $k = (float)$c['k'];
    $v = (float)(cd_get('https://api.exchange.coinbase.com/products/USDT-USD/ticker')['price'] ?? 0);
    if (!($v > 0.9 && $v < 1.1)) { $r = cd_get('https://api.kraken.com/0/public/Ticker?pair=USDTZUSD'); $v = (float)(array_values((array)($r['result'] ?? []))[0]['c'][0] ?? 0); }
    if ($v > 0.9 && $v < 1.1) { @file_put_contents($file, json_encode(['at' => time(), 'k' => $v])); return $k = $v; }
    return $k = (is_array($c) && (float)($c['k'] ?? 0) > 0.9 ? (float)$c['k'] : 1.0);
}
/** True when spot gold and silver don't trade (New York time): Friday 17:00 to Sunday 18:00, and 17:00–18:00 every weekday. */
function cd_closed(int $t): bool {
    $d = (new DateTimeImmutable('@' . $t))->setTimezone(new DateTimeZone('America/New_York'));
    $w = (int)$d->format('N'); $h = (int)$d->format('G');
    return $w === 6 || ($w === 5 && $h >= 17) || ($w === 7 && $h < 18) || ($w <= 4 && $h === 17);
}

/** Join candles into bigger ones of $sec seconds (UTC-aligned). */
function cd_agg(array $bars, int $sec): array {
    $out = [];
    foreach ($bars as $b) {
        $k = intdiv($b[0], $sec) * $sec;
        $n = count($out);
        if ($n && $out[$n - 1][0] === $k) { $o = &$out[$n - 1]; $o[2] = max($o[2], $b[2]); $o[3] = min($o[3], $b[3]); $o[4] = $b[4]; $o[5] += $b[5]; unset($o); }
        else $out[] = [$k, $b[1], $b[2], $b[3], $b[4], $b[5]];
    }
    return $out;
}

/** Start of the OANDA-style candle that time $t belongs to: trading days start at 17:00 New York time
    (like OANDA and TradingView's OANDA charts), 4-hour candles at 17, 21, 1, 5, 9 and 13 o'clock New York time. */
function cd_ny_bucket(int $t, int $hours): int {
    $d = (new DateTimeImmutable('@' . $t))->setTimezone(new DateTimeZone('America/New_York'));
    $s = $d->setTime(17, 0);
    if ($d < $s) $s = $d->modify('-1 day')->setTime(17, 0);
    $st = $s->getTimestamp();
    return $hours >= 24 ? $st : $st + intdiv($t - $st, $hours * 3600) * $hours * 3600;
}
/** Join hourly candles into OANDA-style 4-hour ($hours = 4) or daily ($hours = 24) candles. */
function cd_agg_ny(array $bars, int $hours): array {
    $out = [];
    foreach ($bars as $b) {
        $k = cd_ny_bucket($b[0], $hours);
        $n = count($out);
        if ($n && $out[$n - 1][0] === $k) { $o = &$out[$n - 1]; $o[2] = max($o[2], $b[2]); $o[3] = min($o[3], $b[3]); $o[4] = $b[4]; $o[5] += $b[5]; unset($o); }
        else $out[] = [$k, $b[1], $b[2], $b[3], $b[4], $b[5]];
    }
    return $out;
}

/** Ask the provider. Returns candles oldest first, or null. */
function cd_fetch(array $src, string $iv, string $tdKey): ?array {
    $out = [];
    $ms = fn($v) => intdiv((int)$v, 1000);
    if ($src[0] === 'oa') {
        // OANDA: bid prices (what TradingView shows), oldest first, the last candle still forming; no weekend candles.
        $g = ['1' => 'M1', '5' => 'M5', '15' => 'M15', '30' => 'M30', '60' => 'H1', '240' => 'H4', 'D' => 'D'][$iv];
        $j = qa_oanda_get('/v3/instruments/' . rawurlencode($src[1]) . '/candles?granularity=' . $g . '&count=' . CD_KEEP . '&price=B');
        foreach ((array)($j['candles'] ?? []) as $c) {
            if (!isset($c['bid']['o'])) continue;
            $out[] = [(int)floor((float)$c['time']), (float)$c['bid']['o'], (float)$c['bid']['h'], (float)$c['bid']['l'], (float)$c['bid']['c'], (float)($c['volume'] ?? 0)];
        }
        return $out ?: null;
    }
    if ($src[0] === 'bi') {
        // Spot metal without a key: Binance's index price (an average of spot feeds such as dxFeed and Kaiko),
        // turned from USDT into US dollars, with the hours spot gold is closed left out (like OANDA / TradingView).
        // Volume comes from the futures market (the index has none).
        // 4-hour and daily candles are built from hourly ones, starting at 17:00 New York time like OANDA's
        // (Binance's own start at midnight UTC, which gives different candles).
        $ny = $iv === '240' ? 4 : ($iv === 'D' ? 24 : 0);
        $bi = $ny ? '1h' : ['1' => '1m', '5' => '5m', '15' => '15m', '30' => '30m', '60' => '1h'][$iv];
        $q = '&interval=' . $bi . '&limit=1500';
        [$j, $f] = cd_get_many([   // index prices and futures volume, asked at the same time
            'https://fapi.binance.com/fapi/v1/indexPriceKlines?pair=' . rawurlencode($src[1]) . $q,
            'https://fapi.binance.com/fapi/v1/klines?symbol=' . rawurlencode($src[1]) . $q]);
        if (!$j || !array_is_list($j)) return null;
        if ($iv === 'D' && isset($j[0][0])) {   // daily: 1500 more hours before those (about four months in all)
            $q2 = $q . '&endTime=' . ((int)$j[0][0] - 1);
            [$j0, $f0] = cd_get_many(['https://fapi.binance.com/fapi/v1/indexPriceKlines?pair=' . rawurlencode($src[1]) . $q2,
                                      'https://fapi.binance.com/fapi/v1/klines?symbol=' . rawurlencode($src[1]) . $q2]);
            if (is_array($j0) && array_is_list($j0)) $j = array_merge($j0, $j);
            if (is_array($f0) && array_is_list($f0)) $f = array_merge($f0, (array)$f);
        }
        $vol = []; foreach ((array)$f as $c) if (is_array($c) && count($c) >= 6) $vol[$ms($c[0])] = (float)$c[5];
        $k = cd_usdt_usd(); $len = $ny ? 3600 : ['1' => 60, '5' => 300, '15' => 900, '30' => 1800, '60' => 3600][$iv];
        foreach ($j as $c) {
            if (!is_array($c) || count($c) < 5) continue;
            $t = $ms($c[0]);
            if (cd_closed($t) && cd_closed($t + $len - 60)) continue;
            $out[] = [$t, round((float)$c[1] * $k, 3), round((float)$c[2] * $k, 3), round((float)$c[3] * $k, 3), round((float)$c[4] * $k, 3), $vol[$t] ?? 0.0];
        }
        if ($ny && $out) $out = cd_agg_ny($out, $ny);
        return $out ?: null;
    }
    if ($src[0] === 'bf' || $src[0] === 'bs') {
        // Binance: oldest first [openTime ms, open, high, low, close, volume, …]
        $base = $src[0] === 'bf' ? 'https://fapi.binance.com/fapi/v1/klines' : 'https://data-api.binance.vision/api/v3/klines';
        $j = cd_get($base . '?symbol=' . rawurlencode($src[1]) . '&interval=' . ['1' => '1m', '5' => '5m', '15' => '15m', '30' => '30m', '60' => '1h', '240' => '4h', 'D' => '1d'][$iv] . '&limit=' . ($src[0] === 'bf' ? 1500 : 1000));
        if (!$j || !array_is_list($j)) return null;
        foreach ($j as $c) if (is_array($c) && count($c) >= 6) $out[] = [$ms($c[0]), (float)$c[1], (float)$c[2], (float)$c[3], (float)$c[4], (float)$c[5]];
        return $out ?: null;
    }
    if ($src[0] === 'by') {
        // Bybit: newest first [start ms, open, high, low, close, volume, turnover]
        $j = cd_get('https://api.bybit.com/v5/market/kline?category=linear&symbol=' . rawurlencode($src[1]) . '&interval=' . ['1' => '1', '5' => '5', '15' => '15', '30' => '30', '60' => '60', '240' => '240', 'D' => 'D'][$iv] . '&limit=1000');
        if (!$j || (int)($j['retCode'] ?? 1) !== 0) return null;
        foreach ((array)($j['result']['list'] ?? []) as $c) if (is_array($c) && count($c) >= 6) $out[] = [$ms($c[0]), (float)$c[1], (float)$c[2], (float)$c[3], (float)$c[4], (float)$c[5]];
        usort($out, fn($a, $b) => $a[0] <=> $b[0]);
        return $out ?: null;
    }
    if ($src[0] === 'ok') {
        // OKX: newest first [ts ms, open, high, low, close, vol, …]; 300 at most
        $j = cd_get('https://www.okx.com/api/v5/market/candles?instId=' . rawurlencode($src[1]) . '&bar=' . ['1' => '1m', '5' => '5m', '15' => '15m', '30' => '30m', '60' => '1H', '240' => '4H', 'D' => '1Dutc'][$iv] . '&limit=300');
        if (!$j || (string)($j['code'] ?? '1') !== '0') return null;
        foreach ((array)($j['data'] ?? []) as $c) if (is_array($c) && count($c) >= 6) $out[] = [$ms($c[0]), (float)$c[1], (float)$c[2], (float)$c[3], (float)$c[4], (float)$c[5]];
        usort($out, fn($a, $b) => $a[0] <=> $b[0]);
        return $out ?: null;
    }
    if ($src[0] === 'cb') {
        // Coinbase has 1m, 5m, 15m, 1h and 1D (300 a request); 30m and 4H are joined from 15m and 1h.
        [$g, $pages, $join] = ['1' => [60, 1, 0], '5' => [300, 1, 0], '15' => [900, 1, 0], '30' => [900, 2, 1800], '60' => [3600, 1, 0], '240' => [3600, 4, 14400], 'D' => [86400, 1, 0]][$iv];
        $end = time();
        for ($p = 0; $p < $pages; $p++) {
            $q = $pages > 1 ? '&start=' . gmdate('c', $end - 300 * $g) . '&end=' . gmdate('c', $end) : '';
            $j = cd_get('https://api.exchange.coinbase.com/products/' . rawurlencode($src[1]) . '/candles?granularity=' . $g . $q);
            if (!$j) { if ($p === 0) return null; break; }
            // newest first: [time, low, high, open, close, volume]
            foreach ($j as $c) if (is_array($c) && count($c) >= 6) $out[(int)$c[0]] = [(int)$c[0], (float)$c[3], (float)$c[2], (float)$c[1], (float)$c[4], (float)$c[5]];
            $end -= 300 * $g;
        }
        ksort($out); $out = array_values($out);
        if ($join) $out = cd_agg($out, $join);
    } else {
        if (!cd_td_allow()) return null;
        $j = cd_get('https://api.twelvedata.com/time_series?symbol=' . rawurlencode($src[1]) . '&interval=' . ['1' => '1min', '5' => '5min', '15' => '15min', '30' => '30min', '60' => '1h', '240' => '4h', 'D' => '1day'][$iv]
             . '&outputsize=' . CD_KEEP . '&order=asc&timezone=UTC&apikey=' . rawurlencode($tdKey));
        if (!$j) return null;
        if (($j['status'] ?? '') !== 'ok' || !is_array($j['values'] ?? null)) return null;
        foreach ($j['values'] as $v) {
            $t = strtotime((string)($v['datetime'] ?? '') . ' UTC');
            if ($t === false || !is_numeric($v['open'] ?? null)) continue;
            $out[] = [$t, (float)$v['open'], (float)$v['high'], (float)$v['low'], (float)$v['close'], (float)($v['volume'] ?? 0)];
        }
    }
    return $out ?: null;
}

/** Cached candles for one market and time frame (tries each source in turn); old candles are used when no source answers.
    Returns [bars, source code] or [null, '']. */
function cd_bars(array $srcs, string $sym, string $iv, string $tdKey, int $keep = 0): array {
    $file = qa_data_dir() . '/candles-' . substr(hash('sha256', $sym . '|' . $iv), 0, 16) . '.json';
    $c = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    $old = is_array($c) && is_array($c['bars'] ?? null) && (int)($c['v'] ?? 1) === CD_FMT ? [$c['bars'], (string)($c['src'] ?? '')] : [null, ''];
    $ttl = $keep ?: (($c['src'] ?? '') === 'td' ? CD_TTL[$iv] : min(CD_TTL[$iv], CD_LIVE));   // Twelve Data has a daily quota; the others don't
    $age = time() - (int)($c['at'] ?? 0);
    if ($old[0] && $age < $ttl) return $old;
    // A little out of date (up to 5 minutes, or 20 × its lifetime): answer with it at once and fetch the new
    // candles after the answer has gone, so nobody waits for the providers. The live candle moves in the browser anyway.
    if ($old[0] && $age < max(300, $ttl * 20) && cd_can_finish_early()) {
        cd_later(function () use ($srcs, $iv, $tdKey, $file, $old, $age) { cd_refresh($srcs, $iv, $tdKey, $file, $old, $age); });
        return $old;
    }
    return cd_refresh($srcs, $iv, $tdKey, $file, $old, $age) ?? $old;
}
/** Ask the providers and save the candles. Returns [bars, source code], or null when someone else is already asking or nobody answers. */
function cd_refresh(array $srcs, string $iv, string $tdKey, string $file, array $old = [null, ''], int $age = PHP_INT_MAX): ?array {
    $prev = $old[0] ? $old[1] : '';
    $lock = @fopen($file . '.lock', 'c');
    if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) { fclose($lock); return null; }   // someone else is asking right now
    $bars = null; $used = '';
    foreach ($srcs as $n => $src) {
        $bars = cd_fetch($src, $iv, $tdKey); if ($bars) { $used = $src[0]; break; }
        // The best source missed once: keep its last candles (up to 30 minutes old) rather than switch to another
        // source whose candles look different (e.g. Binance futures days start at midnight UTC, not 17:00 New York).
        if ($n === 0 && $prev === $src[0] && $age < 1800) break;
    }
    // Same source as before: older candles we already have stay in front, so a short answer never shortens the history.
    if ($bars && $used === $prev && is_array($old[0])) {
        $first = $bars[0][0]; $keep = [];
        foreach ($old[0] as $b) if ($b[0] < $first) $keep[] = $b;
        if ($keep) $bars = array_merge($keep, $bars);
    }
    if ($bars) { $bars = array_slice($bars, -CD_KEEP); @file_put_contents($file, json_encode(['at' => time(), 'v' => CD_FMT, 'src' => $used, 'bars' => $bars]), LOCK_EX); }
    if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
    return $bars ? [$bars, $used] : null;
}
/** True when this server can send the answer first and keep working afterwards (PHP-FPM or LiteSpeed). */
function cd_can_finish_early(): bool { return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'); }
/** Run $job after the answer has been sent to the browser. */
function cd_later(callable $job): void {
    static $jobs = null;
    if ($jobs === null) {
        $jobs = new ArrayObject();
        register_shutdown_function(function () use ($jobs) {
            ignore_user_abort(true);
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
            foreach ($jobs as $j) { try { $j(); } catch (Throwable $e) {} }
        });
    }
    $jobs[] = $job;
}

[$bars, $used] = cd_bars($srcs, $sym, $iv, $tdKey);
if (!$bars) {
    $needsKey = $tdKey === '' && in_array('td', array_column(cd_sources($sym), 0), true);
    qa_json(200, $needsKey ? ['ok' => false, 'nokey' => true, 'error' => 'The Gold Bank chart for this market is switched on soon. Use the TradingView tab for now.']
                           : ['ok' => false, 'error' => 'Prices could not be loaded right now. Please try again in a minute.']);
}
// ?n=5: only the newest candles (the chart's 15-second updates); the full history is sent once when the chart opens
$n = (int)($_GET['n'] ?? 0);
$out = ['ok' => true, 'src' => CD_NAME[$used] ?? 'Market data', 's' => $sym, 'i' => $iv, 'bars' => $n > 0 && $n < count($bars) ? array_slice($bars, -$n) : $bars];
// Binance markets: the browser also follows the public kline stream so the last candle moves every second.
foreach ($srcs as $x) if ($x[0] === $used && in_array($used, ['bf', 'bs'], true)) { $out['live'] = ['ex' => $used, 'sym' => $x[1]]; break; }
if ($used === 'oa') $out['live'] = ['ex' => 'oa', 'sym' => $sym];
foreach ($srcs as $x) if ($x[0] === 'bi' && $used === 'bi') { $out['live'] = ['ex' => 'bi', 'sym' => $x[1], 'k' => cd_usdt_usd()]; break; }   // OANDA: the browser asks /api/live-price.php every second
if (!empty($_GET['mtf'])) {   // trend table: the other time frames may be a few minutes old (4 min for 15m … 1 h for 1D), so this stays quick
    $m15 = $iv === '15' ? $bars : cd_bars($srcs, $sym, '15', $tdKey, CD_TTL['15'])[0];
    $m60 = $iv === '60' ? $bars : cd_bars($srcs, $sym, '60', $tdKey, CD_TTL['60'])[0];
    $m30 = $iv === '30' ? $bars : cd_bars($srcs, $sym, '30', $tdKey, CD_TTL['30'])[0];
    $out['mtf'] = ['15' => $m15 ? array_slice($m15, -300) : null, '30' => $m30 ? array_slice($m30, -300) : null, '60' => $m60 ? array_slice($m60, -300) : null,
                   '240' => array_slice(($iv === '240' ? $bars : cd_bars($srcs, $sym, '240', $tdKey, CD_TTL['240'])[0]) ?? [], -500) ?: null, '1D' => array_slice(($iv === 'D' ? $bars : cd_bars($srcs, $sym, 'D', $tdKey, CD_TTL['D'])[0]) ?? [], -500) ?: null];
}
header('Cache-Control: public, max-age=10');
qa_json(200, $out);
