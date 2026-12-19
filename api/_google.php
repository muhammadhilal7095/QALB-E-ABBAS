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

/** Search Console: totals, top pages, top searches and sitemaps for the last 28 days. */
function g_search_console(string $email, string $key, string $site): array {
    $tok = g_token($email, $key, 'https://www.googleapis.com/auth/webmasters.readonly');
    $auth = ['Authorization: Bearer ' . $tok];
    $base = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($site);
    $end = gmdate('Y-m-d', time() - 2 * 86400); $start = gmdate('Y-m-d', time() - 29 * 86400);   // Search Console data is ~2 days behind
    $q = fn(array $body) => g_request('POST', $base . '/searchAnalytics/query', $body + ['startDate' => $start, 'endDate' => $end], $auth);
    $tot = $q(['rowLimit' => 1])['rows'][0] ?? ['clicks' => 0, 'impressions' => 0, 'ctr' => 0, 'position' => 0];
    $pages = $q(['dimensions' => ['page'], 'rowLimit' => 10])['rows'] ?? [];
    $queries = $q(['dimensions' => ['query'], 'rowLimit' => 10])['rows'] ?? [];
    $maps = g_request('GET', $base . '/sitemaps', null, $auth)['sitemap'] ?? [];
    return [
        'from' => $start, 'to' => $end,
        'clicks' => (int)($tot['clicks'] ?? 0), 'impressions' => (int)($tot['impressions'] ?? 0),
        'ctr' => (float)($tot['ctr'] ?? 0), 'position' => (float)($tot['position'] ?? 0),
        'pages' => array_map(fn($r) => ['key' => $r['keys'][0], 'clicks' => (int)$r['clicks'], 'impressions' => (int)$r['impressions'], 'position' => (float)$r['position']], $pages),
        'queries' => array_map(fn($r) => ['key' => $r['keys'][0], 'clicks' => (int)$r['clicks'], 'impressions' => (int)$r['impressions'], 'position' => (float)$r['position']], $queries),
        'sitemaps' => array_map(fn($m) => ['path' => (string)($m['path'] ?? ''), 'lastDownloaded' => (string)($m['lastDownloaded'] ?? ''), 'errors' => (int)($m['errors'] ?? 0), 'warnings' => (int)($m['warnings'] ?? 0),
            'submitted' => array_sum(array_map(fn($c) => (int)($c['submitted'] ?? 0), (array)($m['contents'] ?? [])))], $maps),
    ];
}

/** GA4: visitors who came from Google search (Organic Search) in the last 28 days. */
function g_ga4(string $email, string $key, string $property): array {
    $tok = g_token($email, $key, 'https://www.googleapis.com/auth/analytics.readonly');
    $j = g_request('POST', 'https://analyticsdata.googleapis.com/v1beta/properties/' . rawurlencode($property) . ':runReport', [
        'dateRanges' => [['startDate' => '28daysAgo', 'endDate' => 'yesterday']],
        'dimensions' => [['name' => 'sessionDefaultChannelGroup']],
        'metrics' => [['name' => 'totalUsers'], ['name' => 'sessions']],
        'metricAggregations' => ['TOTAL'],
    ], ['Authorization: Bearer ' . $tok]);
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
