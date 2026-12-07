<?php
/* GET /api/news.php — headlines for the scrolling news bar on /stock-exchange.
     1. Your own headlines (Admin → Members → "News bar headlines"), shown first.
     2. The latest Yahoo Finance headlines (title + link only), from Google News' public RSS feed.
        No key needed. Asked at most every 15 minutes.
   No headlines at all → {"ok": false} and the page shows the live price ticker instead. */
declare(strict_types=1);
require __DIR__ . '/_lib.php';

const NEWS_TTL = 900;
const NEWS_MAX = 15;

$s = qa_settings();
$items = [];
foreach ((array)$s['newsLines'] as $n) {
    $t = trim((string)($n['t'] ?? ''));
    if ($t !== '') $items[] = ['t' => $t, 'u' => (string)($n['u'] ?? ''), 's' => 'Qalb-E-Abbas'];
}

// Yahoo Finance headlines, from Google News' public RSS feed filtered to finance.yahoo.com (no key needed).
// Only the title and the link are used; the link opens the story (via Google News) on Yahoo.
function news_yahoo(): ?array {
    if (!function_exists('curl_init') || !function_exists('simplexml_load_string')) return null;
    $ch = curl_init('https://news.google.com/rss/search?q=' . rawurlencode('site:finance.yahoo.com when:1d') . '&hl=en-US&gl=US&ceid=US:en');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_FOLLOWLOCATION => true, CURLOPT_HTTPHEADER => ['Accept: application/rss+xml', 'User-Agent: qalbeabbas-site/1.0']]);
    $body = (string)curl_exec($ch); $ok = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200; curl_close($ch);
    if (!$ok) return null;
    $xml = @simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
    if (!$xml || !isset($xml->channel->item)) return null;
    $rows = [];
    foreach ($xml->channel->item as $it) {
        $t = trim(html_entity_decode((string)$it->title, ENT_QUOTES, 'UTF-8'));
        $t = (string)preg_replace('/\s+-\s+Yahoo!?(\s+Finance)?(\s+[A-Z][A-Za-z]+)?\s*$/i', '', $t);   // "… - Yahoo Finance" → "…"
        $u = (string)$it->link; $at = strtotime((string)$it->pubDate) ?: 0;
        if ($t === '' || !preg_match('#^https://#i', $u) || $at < time() - 2 * 86400) continue;
        $rows[] = ['t' => mb_substr($t, 0, 160), 'u' => $u, 's' => '', 'at' => $at];
    }
    usort($rows, fn($a, $b) => $b['at'] <=> $a['at']);
    return array_map(fn($r) => ['t' => $r['t'], 'u' => $r['u'], 's' => $r['s']], array_slice($rows, 0, NEWS_MAX));
}

$file = qa_data_dir() . '/news-cache.json';
$cached = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
if (!is_array($cached) || ($cached['v'] ?? 0) !== 2 || time() - (int)($cached['at'] ?? 0) >= NEWS_TTL) {
    $lock = @fopen(qa_data_dir() . '/news-cache.lock', 'c');
    if ($lock && flock($lock, LOCK_EX | LOCK_NB)) {
        $news = news_yahoo();
        if ($news) $cached = ['v' => 2, 'at' => time(), 'news' => $news];
        elseif (is_array($cached)) $cached['at'] = time() - NEWS_TTL + 120;   // failed: keep the old headlines, try again in 2 minutes
        if (is_array($cached)) @file_put_contents($file, json_encode($cached), LOCK_EX);
        flock($lock, LOCK_UN);
    }
    if ($lock) fclose($lock);
}
foreach ((array)($cached['news'] ?? []) as $n) $items[] = $n;

header('Cache-Control: public, max-age=120');
qa_json(200, ['ok' => (bool)$items, 'items' => $items]);
