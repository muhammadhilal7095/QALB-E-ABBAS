<?php
/* ==========================================================================
   IndexNow: tells Bing, Yandex, Seznam, Naver (and the search engines that use
   their index) straight away when pages are added or changed.
   The key is public by design: the file /<key>.txt in the website root proves
   the site is ours. Google does not use IndexNow; it reads the sitemaps.
   ========================================================================== */
declare(strict_types=1);
require_once __DIR__ . '/_lib.php';

function indexnow_key(): string {
    foreach (glob(QA_ROOT . '/*.txt') ?: [] as $f) {
        $k = basename($f, '.txt');
        if (preg_match('/^[a-f0-9]{32}$/', $k) && trim((string)file_get_contents($f)) === $k) return $k;
    }
    return '';
}

/** Send up to 10,000 URLs of this site. Returns [ok, message]. */
function indexnow_submit(array $urls, int $timeout = 15): array {
    // A local test copy (php -S with QA_LOCAL_DATA) never tells search engines anything.
    if (PHP_SAPI === 'cli-server' && getenv('QA_LOCAL_DATA')) return [false, 'Not sent: this is a local test copy.'];
    $key = indexnow_key();
    if ($key === '') return [false, 'The IndexNow key file is missing.'];
    $urls = array_values(array_unique(array_filter($urls, fn($u) => is_string($u) && str_starts_with($u, QA_SITE . '/'))));
    if (!$urls) return [false, 'No pages to send.'];
    if (!function_exists('curl_init')) return [false, 'cURL is not available on this server.'];
    $ch = curl_init('https://api.indexnow.org/indexnow');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
        CURLOPT_POSTFIELDS => json_encode(['host' => parse_url(QA_SITE, PHP_URL_HOST), 'key' => $key, 'keyLocation' => QA_SITE . '/' . $key . '.txt', 'urlList' => array_slice($urls, 0, 10000)], JSON_UNESCAPED_SLASHES)]);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $msg = [200 => 'Accepted', 202 => 'Accepted (the key is being checked)', 400 => 'Bad request', 403 => 'Key not valid (the key file could not be read)', 422 => 'Some addresses do not belong to this site', 429 => 'Too many requests: try again later'][$code] ?? ($err !== '' ? 'Could not reach IndexNow: ' . $err : "HTTP $code");
    $ok = $code === 200 || $code === 202;
    qa_update('seo-indexnow', function (array $s) use ($ok, $msg, $urls) {
        $s['last'] = ['at' => qa_now(), 'ok' => $ok, 'msg' => $msg, 'count' => count($urls)];
        if ($ok) foreach ($urls as $u) $s['sent'][$u] = qa_now();
        return $s;
    });
    return [$ok, $msg];
}

/** After a change in the admin: tell IndexNow about one page (quietly; never blocks saving). */
function indexnow_ping(string $url): void {
    try { indexnow_submit([$url], 4); } catch (Throwable $e) { /* optional */ }
}
