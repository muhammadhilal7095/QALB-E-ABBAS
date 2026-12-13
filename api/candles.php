<?php
/* GET /api/candles.php?s=OANDA:XAUUSD&i=15[&mtf=1]     i = 1, 5, 15, 30, 60, 240 (minutes) or D
   Price candles for the Gold Bank chart on /stock-exchange (our own chart and indicator).
     • Crypto (COINBASE:…): Coinbase Exchange public market data, no key needed.
     • Gold, silver, platinum, oil, currencies and US shares: Twelve Data, with the free key saved in
       Admin → Members (the same key as the gold/silver arrows). The free plan allows 8 requests a minute
       and 800 a day, so every answer is cached and the server keeps a daily budget.
   Answer: {ok, src, s, i, bars:[[time,open,high,low,close,volume],…]} oldest first, times in UTC seconds.
   With mtf=1 also {mtf:{"15":bars,"60":bars,"240":bars,"1D":bars}} for the trend table. */
declare(strict_types=1);
require __DIR__ . '/_lib.php';

const CD_TTL = ['1' => 60, '5' => 120, '15' => 240, '30' => 300, '60' => 900, '240' => 1800, 'D' => 3600];
const CD_KEEP = 500;          // candles sent for the chart
const CD_TD_DAY = 600;        // Twelve Data requests a day for this chart (the arrows use the rest)
const CD_TD_MIN = 6;          // … and a minute

qa_rate_limit('candles', 120, 600);
$sym = strtoupper(trim((string)($_GET['s'] ?? 'OANDA:XAUUSD')));
$iv = (string)($_GET['i'] ?? '15');
if ($iv === '1D') $iv = 'D';
if (!isset(CD_TTL[$iv])) qa_json(422, ['ok' => false, 'error' => 'Unknown time frame.']);
if (!preg_match('/^[A-Z0-9_]{1,20}:[A-Z0-9_.\-]{1,20}$/', $sym)) qa_json(422, ['ok' => false, 'error' => 'Unknown market.']);
if (!function_exists('curl_init')) qa_json(503, ['ok' => false, 'error' => 'Live prices are not available on this server.']);

/** Where the candles come from: ['cb', 'BTC-USD'] or ['td', 'XAU/USD'] or null. */
function cd_source(string $sym): ?array {
    [$ex, $t] = explode(':', $sym, 2);
    if ($ex === 'COINBASE' && preg_match('/^([A-Z0-9]{2,10})USD$/', $t, $m)) return ['cb', $m[1] . '-USD'];
    if ($sym === 'TVC:USOIL') return ['td', 'WTI/USD'];
    if (in_array($ex, ['OANDA', 'FX', 'FX_IDC'], true) && preg_match('/^([A-Z]{3})([A-Z]{3})$/', $t, $m)) return ['td', $m[1] . '/' . $m[2]];
    if (in_array($ex, ['NASDAQ', 'NYSE'], true) && preg_match('/^[A-Z.]{1,8}$/', $t)) return ['td', $t];
    return null;
}
$src = cd_source($sym);
if (!$src) qa_json(200, ['ok' => false, 'unsupported' => true, 'error' => 'The Gold Bank chart is not available for this market yet.']);
$tdKey = trim((string)(qa_settings()['metalsKey'] ?? '')) ?: trim((string)getenv('TWELVEDATA_KEY'));
if ($src[0] === 'td' && $tdKey === '') qa_json(200, ['ok' => false, 'nokey' => true, 'error' => 'The Gold Bank chart for this market is switched on soon. Use the TradingView tab for now.']);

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

function cd_get(string $url): ?array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 9, CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: qalbeabbas-site/1.0']]);
    $raw = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $j = json_decode($raw, true);
    return $code === 200 && is_array($j) ? $j : null;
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

/** Ask the provider. Returns candles oldest first, or null. */
function cd_fetch(array $src, string $iv, string $tdKey): ?array {
    $out = [];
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

/** Cached candles for one market and time frame; old candles are used when the provider can't be asked. */
function cd_bars(array $src, string $iv, string $tdKey): ?array {
    $file = qa_data_dir() . '/candles-' . substr(hash('sha256', $src[0] . '|' . $src[1] . '|' . $iv), 0, 16) . '.json';
    $c = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    if (is_array($c) && time() - (int)($c['at'] ?? 0) < CD_TTL[$iv]) return $c['bars'];
    $lock = @fopen($file . '.lock', 'c');
    if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) { fclose($lock); return $c['bars'] ?? null; }   // someone else is asking right now
    $bars = cd_fetch($src, $iv, $tdKey);
    if ($bars) @file_put_contents($file, json_encode(['at' => time(), 'bars' => array_slice($bars, -CD_KEEP)]), LOCK_EX);
    if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
    return $bars ? array_slice($bars, -CD_KEEP) : ($c['bars'] ?? null);
}

$bars = cd_bars($src, $iv, $tdKey);
if (!$bars) qa_json(200, ['ok' => false, 'error' => 'Prices could not be loaded right now. Please try again in a minute.']);
$out = ['ok' => true, 'src' => $src[0] === 'cb' ? 'Coinbase' : 'Twelve Data', 's' => $sym, 'i' => $iv, 'bars' => $bars];
if (!empty($_GET['mtf'])) {
    $m15 = $iv === '15' ? $bars : cd_bars($src, '15', $tdKey);
    $m60 = $iv === '60' ? $bars : cd_bars($src, '60', $tdKey);
    $out['mtf'] = ['15' => $m15 ? array_slice($m15, -300) : null, '60' => $m60 ? array_slice($m60, -300) : null,
                   '240' => $iv === '240' ? $bars : ($m60 ? cd_agg($m60, 14400) : null), '1D' => $iv === 'D' ? $bars : cd_bars($src, 'D', $tdKey)];
}
header('Cache-Control: public, max-age=30');
qa_json(200, $out);
