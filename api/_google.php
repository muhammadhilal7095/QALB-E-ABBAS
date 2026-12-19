<?php
/* ==========================================================================
   Google Search Console and Google Analytics 4 numbers for Admin → SEO → Analytics.

   Uses a Google Cloud service account (a JSON key) that the owner pastes in the admin.
   The service account's email must be added as a user in Search Console (and, for
   GA4, as a Viewer on the GA4 property). Only real numbers from Google are shown;
   if a call fails, the admin shows the error, never made-up figures.
   Results are cached for 6 hours (qa-data/seo-analytics.json).
   ========================================================================== */
declare(strict_types=1);
require_once __DIR__ . '/_lib.php';

const G_CACHE_SECONDS = 6 * 3600;

/** The saved key and IDs (Admin → SEO → Analytics). */
function g_settings(): array {
    return qa_read('seo-google') + ['key' => '', 'site' => '', 'ga4Property' => ''];
}

/** Parse the pasted service-account JSON; returns [email, privateKey] or an error string. */
function g_parse_key(string $json) {
    $k = json_decode($json, true);
    if (!is_array($k) || ($k['type'] ?? '') !== 'service_account' || empty($k['client_email']) || empty($k['private_key'])) {
        return 'This is not a Google service-account key (JSON with "type": "service_account").';
    }
    if (!openssl_pkey_get_private((string)$k['private_key'])) return 'The private key in this file could not be read.';
    return [(string)$k['client_email'], (string)$k['private_key']];
}

function g_b64url(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

/** The signed request (JWT) Google swaps for an access token. */
function g_jwt(string $email, string $key, string $scope, ?int $now = null): string {
    $now = $now ?? time();
    $head = g_b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claims = g_b64url(json_encode(['iss' => $email, 'scope' => $scope, 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600]));
    $sig = '';
    if (!openssl_sign("$head.$claims", $sig, $key, OPENSSL_ALGO_SHA256)) throw new RuntimeException('Could not sign the request with this key.');
    return "$head.$claims." . g_b64url($sig);
}

function g_request(string $method, string $url, ?array $json = null, array $headers = [], ?string $form = null): array {
    if (!function_exists('curl_init')) throw new RuntimeException('cURL is not available on this server.');
    $ch = curl_init($url);
    $h = $headers;
    if ($json !== null) { $h[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json)); }
    if ($form !== null) { $h[] = 'Content-Type: application/x-www-form-urlencoded'; curl_setopt($ch, CURLOPT_POSTFIELDS, $form); }
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => $h]);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === '' && $err !== '') throw new RuntimeException('Could not reach Google: ' . $err);
    $j = json_decode($body, true);
    if ($code >= 400) {
        $msg = is_array($j) ? (string)($j['error']['message'] ?? $j['error_description'] ?? $j['error'] ?? '') : '';
        throw new RuntimeException('Google said: ' . ($msg !== '' ? $msg : "HTTP $code"));
    }
    return is_array($j) ? $j : [];
}

function g_token(string $email, string $key, string $scope): string {
    $form = http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => g_jwt($email, $key, $scope)]);
    $j = g_request('POST', 'https://oauth2.googleapis.com/token', null, [], $form);
    if (empty($j['access_token'])) throw new RuntimeException('Google did not return an access token.');
    return (string)$j['access_token'];
}

/** Search Console: this period vs the one before, a 90-day daily trend, keyword and page movers. */
function g_search_console(string $email, string $key, string $site): array {
    $tok = g_token($email, $key, 'https://www.googleapis.com/auth/webmasters.readonly');
    $auth = ['Authorization: Bearer ' . $tok];
    $base = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($site);
    $day = fn(int $ago) => gmdate('Y-m-d', time() - $ago * 86400);
    // Search Console data is ~2 days behind: this period = the 28 days ending 2 days ago.
    $cur = [$day(29), $day(2)]; $prev = [$day(57), $day(30)];
    $q = fn(array $range, array $body) => g_request('POST', $base . '/searchAnalytics/query', $body + ['startDate' => $range[0], 'endDate' => $range[1]], $auth)['rows'] ?? [];
    $tot = function (array $range) use ($q) {
        $r = $q($range, ['rowLimit' => 1])[0] ?? [];
        return ['clicks' => (int)($r['clicks'] ?? 0), 'impressions' => (int)($r['impressions'] ?? 0), 'ctr' => (float)($r['ctr'] ?? 0), 'position' => (float)($r['position'] ?? 0)];
    };
    $rows = fn(array $list) => array_map(fn($r) => ['key' => (string)$r['keys'][0], 'clicks' => (int)$r['clicks'], 'impressions' => (int)$r['impressions'], 'ctr' => (float)$r['ctr'], 'position' => (float)$r['position']], $list);
    $now = $tot($cur); $before = $tot($prev);
    $queries = $rows($q($cur, ['dimensions' => ['query'], 'rowLimit' => 250]));
    $queriesPrev = $rows($q($prev, ['dimensions' => ['query'], 'rowLimit' => 250]));
    $pages = $rows($q($cur, ['dimensions' => ['page'], 'rowLimit' => 100]));
    $pagesPrev = $rows($q($prev, ['dimensions' => ['page'], 'rowLimit' => 100]));
    $daily = array_map(fn($r) => ['date' => (string)$r['keys'][0], 'clicks' => (int)$r['clicks'], 'impressions' => (int)$r['impressions'], 'position' => (float)$r['position']],
        $q([$day(91), $day(2)], ['dimensions' => ['date'], 'rowLimit' => 120]));
    $qp = array_map(fn($r) => ['query' => (string)$r['keys'][0], 'page' => (string)$r['keys'][1], 'clicks' => (int)$r['clicks'], 'impressions' => (int)$r['impressions'], 'ctr' => (float)$r['ctr'], 'position' => (float)$r['position']],
        $q($cur, ['dimensions' => ['query', 'page'], 'rowLimit' => 1000]));
    $maps = g_request('GET', $base . '/sitemaps', null, $auth)['sitemap'] ?? [];
    return [
        'from' => $cur[0], 'to' => $cur[1], 'prevFrom' => $prev[0], 'prevTo' => $prev[1],
        'clicks' => $now['clicks'], 'impressions' => $now['impressions'], 'ctr' => $now['ctr'], 'position' => $now['position'],
        'prev' => $before,
        'pages' => array_slice($pages, 0, 10), 'queries' => array_slice($queries, 0, 10),
        'allQueries' => $queries, 'allQueriesPrev' => $queriesPrev, 'allPages' => $pages, 'allPagesPrev' => $pagesPrev,
        'daily' => $daily, 'queryPage' => $qp,
        'sitemaps' => array_map(fn($m) => ['path' => (string)($m['path'] ?? ''), 'lastDownloaded' => (string)($m['lastDownloaded'] ?? ''), 'errors' => (int)($m['errors'] ?? 0), 'warnings' => (int)($m['warnings'] ?? 0),
            'submitted' => array_sum(array_map(fn($c) => (int)($c['submitted'] ?? 0), (array)($m['contents'] ?? [])))], $maps),
    ];
}

/** GA4: visitors from Google search (Organic Search), this 28 days vs the 28 before, and a daily trend. */
function g_ga4(string $email, string $key, string $property): array {
    $tok = g_token($email, $key, 'https://www.googleapis.com/auth/analytics.readonly');
    $url = 'https://analyticsdata.googleapis.com/v1beta/properties/' . rawurlencode($property) . ':runReport';
    $auth = ['Authorization: Bearer ' . $tok];
    $period = function (string $from, string $to) use ($url, $auth) {
        $j = g_request('POST', $url, [
            'dateRanges' => [['startDate' => $from, 'endDate' => $to]],
            'dimensions' => [['name' => 'sessionDefaultChannelGroup']],
            'metrics' => [['name' => 'totalUsers'], ['name' => 'sessions']],
            'metricAggregations' => ['TOTAL'],
        ], $auth);
        $organic = ['users' => 0, 'sessions' => 0]; $all = ['users' => 0, 'sessions' => 0];
        foreach ((array)($j['rows'] ?? []) as $r) {
            $u = (int)($r['metricValues'][0]['value'] ?? 0); $s = (int)($r['metricValues'][1]['value'] ?? 0);
            $all['users'] += $u; $all['sessions'] += $s;
            if (($r['dimensionValues'][0]['value'] ?? '') === 'Organic Search') $organic = ['users' => $u, 'sessions' => $s];
        }
        // A visitor can arrive through several channels, so use Google's own total rather than adding rows up.
        $t = $j['totals'][0]['metricValues'] ?? null;
        if ($t) $all = ['users' => (int)($t[0]['value'] ?? 0), 'sessions' => (int)($t[1]['value'] ?? 0)];
        return ['organic' => $organic, 'all' => $all];
    };
    $now = $period('28daysAgo', 'yesterday');
    $before = $period('56daysAgo', '29daysAgo');
    $j = g_request('POST', $url, [
        'dateRanges' => [['startDate' => '90daysAgo', 'endDate' => 'yesterday']],
        'dimensions' => [['name' => 'date']],
        'metrics' => [['name' => 'totalUsers']],
        'dimensionFilter' => ['filter' => ['fieldName' => 'sessionDefaultChannelGroup', 'stringFilter' => ['value' => 'Organic Search']]],
        'orderBys' => [['dimension' => ['dimensionName' => 'date']]],
        'limit' => 120,
    ], $auth);
    $daily = [];
    foreach ((array)($j['rows'] ?? []) as $r) {
        $d = (string)($r['dimensionValues'][0]['value'] ?? '');
        if (strlen($d) === 8) $daily[] = ['date' => substr($d, 0, 4) . '-' . substr($d, 4, 2) . '-' . substr($d, 6, 2), 'users' => (int)($r['metricValues'][0]['value'] ?? 0)];
    }
    return $now + ['prev' => $before, 'daily' => $daily];
}

/** Ask Google to (re)read a sitemap. Needs the service account as a Full user (or Owner) in Search Console. */
function g_submit_sitemap(string $sitemapUrl): void {
    $set = g_settings();
    if ($set['key'] === '' || $set['site'] === '') throw new RuntimeException('Connect Google Search Console first (Admin → SEO → Analytics).');
    $k = g_parse_key($set['key']);
    if (is_string($k)) throw new RuntimeException($k);
    $tok = g_token($k[0], $k[1], 'https://www.googleapis.com/auth/webmasters');
    g_request('PUT', 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($set['site']) . '/sitemaps/' . rawurlencode($sitemapUrl), null, ['Authorization: Bearer ' . $tok, 'Content-Length: 0']);
}

/**
 * Google's own index status of pages (URL Inspection API, read-only).
 * Checks up to $max pages that were not checked in the last 20 hours; results kept in seo-index.json.
 */
function g_inspect_batch(array $urls, int $max = 15): array {
    $set = g_settings();
    if ($set['key'] === '' || $set['site'] === '') throw new RuntimeException('Connect Google Search Console first (Admin → SEO → Analytics).');
    $k = g_parse_key($set['key']);
    if (is_string($k)) throw new RuntimeException($k);
    $have = qa_read('seo-index');
    $todo = array_values(array_filter($urls, fn($u) => empty($have[$u]['at']) || strtotime((string)$have[$u]['at']) < time() - 20 * 3600));
    usort($todo, fn($a, $b) => strcmp((string)($have[$a]['at'] ?? ''), (string)($have[$b]['at'] ?? '')));
    $todo = array_slice($todo, 0, $max);
    if (!$todo) return ['checked' => 0, 'left' => 0];
    @set_time_limit(150);
    $tok = g_token($k[0], $k[1], 'https://www.googleapis.com/auth/webmasters.readonly');
    $res = [];
    foreach ($todo as $u) {
        try {
            $j = g_request('POST', 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect', ['inspectionUrl' => $u, 'siteUrl' => $set['site']], ['Authorization: Bearer ' . $tok]);
            $r = $j['inspectionResult']['indexStatusResult'] ?? [];
            $res[$u] = ['at' => qa_now(), 'verdict' => (string)($r['verdict'] ?? ''), 'coverage' => (string)($r['coverageState'] ?? ''), 'lastCrawl' => (string)($r['lastCrawlTime'] ?? ''),
                'fetch' => (string)($r['pageFetchState'] ?? ''), 'robots' => (string)($r['robotsTxtState'] ?? ''), 'canonical' => (string)($r['googleCanonical'] ?? ''), 'link' => (string)($j['inspectionResult']['inspectionResultLink'] ?? '')];
        } catch (Throwable $e) {
            $res[$u] = ['at' => qa_now(), 'error' => $e->getMessage()];
            if (stripos($e->getMessage(), 'quota') !== false) break;
        }
    }
    qa_update('seo-index', function (array $all) use ($res) { foreach ($res as $u => $r) $all[$u] = $r; return $all; });
    $left = count(array_filter($urls, fn($u) => !isset($res[$u]) && (empty($have[$u]['at']) || strtotime((string)$have[$u]['at']) < time() - 20 * 3600)));
    return ['checked' => count($res), 'left' => $left];
}

/** Cached numbers; $refresh asks Google again. Each part keeps its own error. */
function g_analytics(bool $refresh = false): array {
    $set = g_settings();
    $cache = qa_read('seo-analytics');
    if (!$refresh && !empty($cache['at']) && strtotime((string)$cache['at']) > time() - G_CACHE_SECONDS) return $cache;
    if ($set['key'] === '') return [];
    $k = g_parse_key($set['key']);
    if (is_string($k)) return ['at' => qa_now(), 'gscError' => $k];
    [$email, $key] = $k;
    $out = ['at' => qa_now()];
    if ($set['site'] !== '') {
        try { $out['gsc'] = g_search_console($email, $key, $set['site']); } catch (Throwable $e) { $out['gscError'] = $e->getMessage(); }
    }
    if ($set['ga4Property'] !== '') {
        try { $out['ga4'] = g_ga4($email, $key, $set['ga4Property']); } catch (Throwable $e) { $out['ga4Error'] = $e->getMessage(); }
    }
    qa_update('seo-analytics', fn() => $out);
    return $out;
}
