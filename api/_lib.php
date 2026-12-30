<?php
/* ==========================================================================
   Qalb-E-Abbas — shared code for the PHP API and the admin dashboard.
   Runs on Hostinger PHP. Not reachable from the web (.htaccess blocks api/_*).

   Data is kept as JSON files OUTSIDE the website folder when possible
   (…/domains/qalbeabbas.com/qa-data), so it survives every GitHub deploy and
   can never be downloaded. Fallback: public_html/.qa-data (blocked as a dotfolder).
   ========================================================================== */
declare(strict_types=1);

const QA_SITE        = 'https://www.qalbeabbas.com';
const QA_ADMIN_EMAIL = 'contact@qalbeabbas.com';   // where notifications and setup links go
const QA_FROM_EMAIL  = 'no-reply@qalbeabbas.com';  // must be an address on your own domain
const QA_ROOT        = __DIR__ . '/..';

// ---------------------------------------------------------------------------
// Storage (JSON files with file locking)
// ---------------------------------------------------------------------------
function qa_data_dir(): string {
    static $dir = null;
    if ($dir !== null) return $dir;
    // Local preview (python3 serve.py → PHP's built-in server): keep data inside the project's .qa-data.
    if (PHP_SAPI === 'cli-server' && ($local = getenv('QA_LOCAL_DATA'))) { $dir = $local; if (!is_dir($dir)) @mkdir($dir, 0750, true); foreach (['photos'] as $sub) if (!is_dir("$dir/$sub")) @mkdir("$dir/$sub", 0750, true); return $dir; }
    $docRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    $outside = $docRoot !== '' ? dirname($docRoot) . '/qa-data' : '';
    if ($outside !== '' && (@is_dir($outside) || (@is_writable(dirname($outside)) && @mkdir($outside, 0750, true)))) {
        $dir = $outside;
    } else {
        $dir = QA_ROOT . '/.qa-data';
        if (!is_dir($dir)) @mkdir($dir, 0750, true);
        if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\n");
    }
    foreach (['photos'] as $sub) if (!is_dir("$dir/$sub")) @mkdir("$dir/$sub", 0750, true);
    return $dir;
}

function qa_store_path(string $name): string {
    if (!preg_match('/^[a-z0-9-]+$/', $name)) throw new RuntimeException('Bad store name');
    return qa_data_dir() . "/$name.json";
}

/** Read a JSON store (array). */
function qa_read(string $name, array $default = []): array {
    $file = qa_store_path($name);
    if (!is_file($file)) return $default;
    $fh = fopen($file, 'r');
    if (!$fh) return $default;
    flock($fh, LOCK_SH);
    $raw = stream_get_contents($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    $data = json_decode((string)$raw, true);
    return is_array($data) ? $data : $default;
}

/** Change a JSON store safely: $fn receives the current data and returns the new data. */
function qa_update(string $name, callable $fn, array $default = []) {
    $file = qa_store_path($name);
    $fh = fopen($file, 'c+');
    if (!$fh) throw new RuntimeException('Cannot open data file');
    flock($fh, LOCK_EX);
    $raw = stream_get_contents($fh);
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) $data = $default;
    $new = $fn($data);
    if (is_array($new)) {
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($new, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($fh);
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    return $new;
}

/** Add a record to a list store (newest first). */
function qa_insert(string $name, array $record): void {
    qa_update($name, function (array $list) use ($record) { array_unshift($list, $record); return $list; });
}

/** Change one record (matched by id) in a list store. */
function qa_patch(string $name, string $id, callable $fn): bool {
    $found = false;
    qa_update($name, function (array $list) use ($id, $fn, &$found) {
        foreach ($list as $i => $row) {
            if (($row['id'] ?? '') === $id) { $list[$i] = $fn($row); $found = true; }
        }
        return $list;
    });
    return $found;
}

function qa_find(string $name, string $id): ?array {
    foreach (qa_read($name) as $row) if (($row['id'] ?? '') === $id) return $row;
    return null;
}

function qa_settings(): array {
    return qa_read('settings') + [
        'notifyEmail'    => QA_ADMIN_EMAIL,
        'stripeSecret'   => '',
        'stripePublishable' => '',
        'paypalClientId' => '',
        'paypalSecret'   => '',
        'paypalMode'     => 'live',   // 'live' or 'sandbox'
        'stripeWebhook'  => '',
        'manualPayments' => true,
        'hideSamples'    => false,
        'hiddenSampleKeys' => [],
        'clubWhatsapp'   => '',   // Stock Market Club WhatsApp group invite link (Admin → Members)
        'newsLines'      => [],   // own headlines for the news bar on /stock-exchange: [{t, u}] (Admin → Members)
        'forecasts'      => [],   // own long-term forecast on /stock-exchange: key => {dir, low, high, target, note} (Admin → Members)
        'forecastsAt'    => '',   // when it was last saved (Y-m-d)
        'arrows'         => [],   // ▲/▼ set by hand in Admin → Members: symbol => 'up' | 'down'
        'arrowsDay'      => '',   // the day (Europe/London) they were set; they clear themselves after it
        'metalsKey'      => '',   // Twelve Data API key: arrows on gold, silver, platinum, oil (Admin → Members)
        'quotesKey'      => '',   // Finnhub API key for the up/down arrows on the stock page (Admin → Members)
        'oandaToken'     => '',   // OANDA v20 API token: Gold Bank chart uses the same OANDA prices as TradingView's OANDA:… charts (Admin → Members)
        'oandaEnv'       => 'practice',   // practice (free demo account) or live
        'oandaAccount'   => '',   // account id found with the token (needed for live prices)
        // Live room (own WebRTC app at /live) — Admin → Members → Live room
        'liveRoom'       => 'trading-room',
        'liveTitle'      => 'Live trading session',
        'liveNext'       => '',   // next session, Europe/London "Y-m-d\TH:i"
        'liveOn'         => false, // "We're live now" badge
        'tvChartUrl'     => '',    // shared TradingView chart layout or profile link (read-only), shown under the hero chart
        'liveSchedule'   => [],    // upcoming sessions: [{id, at "Y-m-d\TH:i" UK time, title, note}]
        'liveSecret'     => '',   // signs the host link (created automatically)
        'screenOff'      => false, // Admin → Live room → Broadcast: stopped (the screen computer waits until Start)
        'screenPaused'   => false, // paused: members see "Paused, back shortly"
        'screenRestartAt'=> 0,     // last "Restart" press: the screen computer reconnects everyone
        'screenDests'    => [],    // where the live screen is shown besides /stock-exchange: [{id, name, kind: page|site, where, access: members|everyone, on}]
        'screenKeyVer'   => 1,    // "Show my TradingView" screen-computer keys: raising it cancels all old keys
        'liveMode'       => 'show',  // 'show' = host + invited speakers on camera; 'meeting' = everyone on camera
        'liveCap'        => 30,      // most people in the room at once
        'liveWait'       => false,
        'liveJoinMail'   => true,    // email the admin (notification email) when someone joins the live room or waits to be let in   // waiting room: guests wait until the host, a moderator or the admin lets them in
        'turnUrl'        => '',      // optional relay for strict networks, e.g. turn:relay.example.com:443
        'turnUser'       => '',
        'turnPass'       => '',
        'turnHost'       => '',      // own TURN server (coturn on the Hostinger VPS): its public IPv4 address or domain
        'turnSecret'     => '',      // shared secret with that server; passwords are made from it per visitor and expire
        'cfTurnId'       => '',      // Cloudflare Realtime TURN key ID (no server of our own needed)
        'cfTurnToken'    => '',      // its secret ("API token"); never shown again in the admin
        'sfuAppId'       => '',      // Cloudflare Realtime SFU app: video goes once to Cloudflare, which sends it to everyone
        'sfuSecret'      => '',      // its App Secret (server only)
        'sfuOn'          => false,   // use the SFU for the live room (off = people connect to each other directly)
        'ytLive'         => false,   // big sessions: viewers in the live room watch the host's YouTube Live instead of a video call
        'ytChannel'      => '',      // YouTube channel ID (UC…) or a live video ID
    ];
}

/** Website assistant settings + extra answers (Admin → Assistant). */
function qa_assistant(): array {
    $a = qa_read('assistant') + [
        'enabled' => true,
        'name'    => 'Qalb-E-Abbas',
        'welcome' => "Hi there! 👋 Welcome to Qalb-E-Abbas. How can we help you today? Ask me anything about our services, prices or how to get started.",
        'answers' => [],
    ];
    $a['answers'] = array_values(array_filter((array)$a['answers'], 'is_array'));
    foreach ($a['answers'] as $i => $x) $a['answers'][$i] = $x + ['id' => '', 'q' => '', 'keywords' => '', 'a' => '', 'link' => '', 'label' => '', 'live' => true];
    return $a;
}

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------
function qa_json(int $code, array $body): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
    $hasCache = false;
    foreach (headers_list() as $h) if (stripos($h, 'Cache-Control:') === 0) $hasCache = true;
    if (!$hasCache) header('Cache-Control: no-store');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function qa_text($v, int $max): string {
    $v = trim((string)($v ?? ''));
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    return mb_substr($v, 0, $max);
}

function qa_ref(string $prefix): string {
    return $prefix . '-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function qa_id(): string { return bin2hex(random_bytes(8)); }

function qa_now(): string { return gmdate('c'); }

function qa_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'); }

/** Only accept browser submissions from our own website. */
function qa_check_origin(): void {
    $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if (PHP_SAPI === 'cli-server' && preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?$#', $origin)) return; // local preview only
    if ($origin !== '' && !preg_match('#^https://(www\.)?qalbeabbas\.com$#', $origin)) qa_json(403, ['ok' => false, 'error' => 'Not allowed.']);
}

/* ---- Bot protection for public forms ------------------------------------
   site.js asks api/form-token.php for a signed, time-stamped token as soon as a
   visitor starts filling in a form and sends it as "_ft". Scripts that post
   straight to the API never have one, and a form sent within 3 seconds of
   getting the token is too fast for a person. */
function qa_form_token(): string {
    $t = (string)time();
    return $t . '.' . substr(hash_hmac('sha256', 'form|' . $t, qa_live_secret()), 0, 32);
}
/** '' when the token is fine, otherwise missing / invalid / fast / expired. */
function qa_form_token_check(string $tok): string {
    if (!preg_match('/^(\d{9,11})\.([a-f0-9]{32})$/', $tok, $m)) return 'missing';
    if (!hash_equals(substr(hash_hmac('sha256', 'form|' . $m[1], qa_live_secret()), 0, 32), $m[2])) return 'invalid';
    $age = time() - (int)$m[1];
    if ($age < 3) return 'fast';
    if ($age > 12 * 3600) return 'expired';
    return '';
}
/** Run first in every public form endpoint: honeypot + token. Stops the request for bots. */
function qa_guard_form(): void {
    if (qa_text($_POST['website'] ?? '', 200) !== '') qa_json(200, ['ok' => true]); // spam trap: pretend it worked
    $why = qa_form_token_check((string)($_POST['_ft'] ?? ''));
    if ($why === '') return;
    if ($why === 'fast') qa_json(429, ['ok' => false, 'error' => 'Please wait a few seconds and send again.']);
    if ($why === 'expired') qa_json(400, ['ok' => false, 'error' => 'This page has been open for a long time. Please reload it and send again.']);
    qa_json(400, ['ok' => false, 'error' => 'Please reload the page and send again. If it still fails, email us at ' . QA_ADMIN_EMAIL . '.']);
}
/** Why a message looks like spam ('' = looks fine). Spam is kept in Admin → Enquiries → Spam, never emailed. */
function qa_spam_reason(string $name, string $text): string {
    $all = $name . ' ' . $text;
    if (preg_match('~https?://|www\.|\.(com|ru|buzz|xyz|top|site|online|shop)\b~i', $name)) return 'Link in the name';
    if (preg_match('~\[url|\[link|<a\s+href~i', $text)) return 'Link code in the message';
    if (preg_match('~(https?://|www\.)[^\s/]*\.(buzz|xyz|top|click|link|icu|ru|su|tk|ml|ga|cf|gq|pw|cyou|sbs|rest|bond|cfd)\b~i', $text)) return 'Suspicious link';
    if (preg_match_all('~(https?://|www\.)\S+~i', $text) >= 3) return 'Too many links';
    $letters = preg_match_all('/\p{L}/u', $all);
    if ($letters >= 12) {
        if (preg_match_all('/\p{Cyrillic}/u', $all) / $letters > 0.3) return 'Written in Cyrillic (Russian) script';
        if (preg_match_all('/[\p{Han}\p{Hangul}\p{Hiragana}\p{Katakana}]/u', $all) / $letters > 0.3) return 'Written in Chinese/Korean/Japanese script';
    }
    if (preg_match('~\b(viagra|cialis|casino|porn|xxx|escort|sex\s?dating|onlyfans|1win|1xbet|pin-?up\s?casino)\b~i', $all)) return 'Spam words';
    return '';
}

/* ---- OANDA (official v20 REST API) ------------------------------------------
   Used by the Gold Bank chart for OANDA:… markets, so its candles and live price are the
   same feed TradingView shows for OANDA:XAUUSD. The token stays on the server. */
function qa_oanda_on(): bool { return trim((string)qa_settings()['oandaToken']) !== ''; }
/** OANDA:XAUUSD → XAU_USD (metals and currency pairs), or '' when OANDA doesn't have it. */
function qa_oanda_instrument(string $sym): string {
    if (!preg_match('/^OANDA:([A-Z]{3})([A-Z]{3})$/', $sym, $m)) return '';
    return $m[1] . '_' . $m[2];
}
/** GET from the OANDA API; returns the JSON or null. $err gets OANDA's message when it fails. */
function qa_oanda_get(string $path, ?string &$err = null, ?string $token = null, ?string $env = null): ?array {
    $s = qa_settings();
    $token = trim($token ?? (string)$s['oandaToken']);
    $env = $env ?? (string)$s['oandaEnv'];
    if ($token === '' || !function_exists('curl_init')) { $err = 'No OANDA token.'; return null; }
    $ch = curl_init(($env === 'live' ? 'https://api-fxtrade.oanda.com' : 'https://api-fxpractice.oanda.com') . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $token, 'Accept-Datetime-Format: UNIX', 'Accept: application/json', 'User-Agent: qalbeabbas-site/1.0']]);
    $raw = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $j = json_decode($raw, true);
    if ($code === 200 && is_array($j)) return $j;
    $err = is_array($j) && !empty($j['errorMessage']) ? (string)$j['errorMessage'] : ($code ? "OANDA answered $code." : 'OANDA could not be reached.');
    return null;
}
/** The account id that belongs to the token (looked up once, then kept in the settings). */
function qa_oanda_account(): string {
    $id = (string)qa_settings()['oandaAccount'];
    if ($id !== '') return $id;
    $j = qa_oanda_get('/v3/accounts');
    $id = (string)($j['accounts'][0]['id'] ?? '');
    if ($id !== '') qa_update('settings', function (array $s) use ($id) { $s['oandaAccount'] = $id; return $s; });
    return $id;
}

/** Simple rate limit per IP: at most $max hits per $seconds for $bucket. */
function qa_rate_limit(string $bucket, int $max, int $seconds): void {
    $file = sys_get_temp_dir() . '/qa_rl_' . $bucket . '_' . hash('sha256', qa_ip());
    $now = time();
    $hits = array_filter(array_map('intval', @file($file, FILE_IGNORE_NEW_LINES) ?: []), fn($t) => $t > $now - $seconds);
    if (count($hits) >= $max) qa_json(429, ['ok' => false, 'error' => 'Too many requests. Please try again a little later.']);
    $hits[] = $now;
    @file_put_contents($file, implode("\n", $hits));
}

function qa_read_json_body(int $maxBytes = 200000): array {
    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($raw === false || strlen($raw) > $maxBytes) qa_json(413, ['ok' => false, 'error' => 'Request too large.']);
    $data = json_decode($raw, true);
    if (!is_array($data)) qa_json(400, ['ok' => false, 'error' => 'Invalid request.']);
    return $data;
}

function qa_money(int $cents, string $currency): string {
    $sym = ['USD' => '$', 'GBP' => '£', 'EUR' => '€', 'PKR' => 'Rs ', 'AED' => 'AED '][strtoupper($currency)] ?? (strtoupper($currency) . ' ');
    $amount = $cents % 100 === 0 ? number_format($cents / 100) : number_format($cents / 100, 2);
    return $sym . $amount;
}

/** Plain-text email (optionally with one attachment). Returns true when handed to the mail server. */
function qa_mail(string $to, string $subject, string $text, ?string $replyTo = null, ?array $attachment = null): bool {
    $to = str_replace(["\r", "\n"], '', $to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $headers = "From: Qalb-E-Abbas <" . QA_FROM_EMAIL . ">\r\nMIME-Version: 1.0\r\n";
    if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $headers .= "Reply-To: " . str_replace(["\r", "\n"], '', $replyTo) . "\r\n";
    $subj = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    if (!$attachment) {
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n";
        return @mail($to, $subj, chunk_split(base64_encode($text)), $headers, '-f' . QA_FROM_EMAIL);
    }
    $b = 'qa_' . bin2hex(random_bytes(12));
    $headers .= "Content-Type: multipart/mixed; boundary=\"$b\"\r\n";
    $msg = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
         . "--$b\r\nContent-Type: {$attachment['mime']}; name=\"{$attachment['name']}\"\r\nContent-Transfer-Encoding: base64\r\n"
         . "Content-Disposition: attachment; filename=\"{$attachment['name']}\"\r\n\r\n" . chunk_split(base64_encode($attachment['data']))
         . "--$b--";
    return @mail($to, $subj, $msg, $headers, '-f' . QA_FROM_EMAIL);
}

function qa_notify(string $subject, string $text, ?string $replyTo = null, ?array $attachment = null): bool {
    return qa_mail(qa_settings()['notifyEmail'] ?: QA_ADMIN_EMAIL, $subject, $text, $replyTo, $attachment);
}

// ---------------------------------------------------------------------------
// Catalog & prices (api/_catalog.json is written by `npm run pricing:build`)
// Admin price changes are stored in prices.json and override the catalog.
// ---------------------------------------------------------------------------
function qa_catalog_raw(): array {
    static $raw = null;
    if ($raw === null) {
        $file = __DIR__ . '/_catalog.json';
        if (!is_file($file)) $file = QA_ROOT . '/booking/src/lib/service-catalog.json';
        $raw = json_decode((string)@file_get_contents($file), true) ?: [];
    }
    return $raw;
}

function qa_price_overrides(): array {
    return qa_read('prices') + ['items' => [], 'consultations' => []];
}

/** All purchasable items: sku => [sku,name,price,currency,unit,note,from,multiQty,page,group,defaultPrice]. */
function qa_catalog(): array {
    static $map = null;
    if ($map !== null) return $map;
    $raw = qa_catalog_raw();
    $ov = qa_price_overrides()['items'];
    $map = [];
    $add = function (array $i) use (&$map, $ov) {
        $i['defaultPrice'] = $i['price'];
        if (array_key_exists($i['sku'], $ov) && $ov[$i['sku']] !== null && $i['price'] !== null) $i['price'] = (float)$ov[$i['sku']];
        $map[$i['sku']] = $i;
    };
    foreach (($raw['pages'] ?? []) as $page => $p) {
        foreach (($p['groups'] ?? []) as $g) {
            $cur = $g['currency'] ?? ($p['currency'] ?? 'USD');
            foreach (($g['items'] ?? []) as $i) {
                $add([
                    'sku' => $i['sku'], 'name' => $i['name'], 'price' => $i['price'] ?? null, 'currency' => $cur,
                    'unit' => $i['unit'] ?? null, 'note' => $i['note'] ?? null, 'from' => !empty($i['from']),
                    'multiQty' => !empty($i['unit']) && empty($i['fixedQty']), 'page' => $page, 'group' => $g['title'] ?? '',
                ]);
            }
        }
        if (!empty($p['quarters'])) {
            foreach (['Q1', 'Q2', 'Q3', 'Q4'] as $q) {
                $add([
                    'sku' => $p['quarters']['skuPrefix'] . '-' . strtolower($q), 'name' => $p['quarters']['label'] . " — $q (20 products)",
                    'price' => $p['quarters']['price'], 'currency' => $p['currency'] ?? 'USD', 'unit' => null, 'note' => null,
                    'from' => false, 'multiQty' => false, 'page' => $page, 'group' => 'Quarterly products',
                ]);
            }
        }
    }
    foreach (($raw['usStateFees']['states'] ?? []) as $s) {
        $add([
            'sku' => 'us-state-fee-' . strtolower($s['code']), 'name' => 'US LLC state filing fee — ' . $s['name'], 'price' => $s['fee'],
            'currency' => 'USD', 'unit' => null, 'note' => $s['note'] ?? null, 'from' => false, 'multiQty' => false,
            'page' => 'us-llc', 'group' => 'US state filing fees', 'stateCode' => $s['code'],
        ]);
    }
    return $map;
}

function qa_consultations(): array {
    $ov = qa_price_overrides()['consultations'];
    $out = [];
    foreach ((qa_catalog_raw()['consultations']['types'] ?? []) as $c) {
        $c['defaultPrice'] = $c['price'];
        if (isset($ov[$c['slug']]) && $ov[$c['slug']] !== null) $c['price'] = (float)$ov[$c['slug']];
        $out[$c['slug']] = $c;
    }
    return $out;
}

function qa_availability(): array {
    return (qa_catalog_raw()['availability'] ?? []) + ['timezone' => 'Europe/London', 'days' => [1, 2, 3, 4, 5], 'start' => '10:00', 'end' => '18:00', 'slotMinutes' => 30, 'minNoticeHours' => 24];
}

class QaUserError extends RuntimeException {}

/** Validate & price a booking or cart order — prices always come from the catalog, never the browser. */
function qa_price_submission(array $sub, bool $checkDate = true): array {
    if (($sub['kind'] ?? '') === 'booking') {
        $c = qa_consultations()[(string)($sub['consultation'] ?? '')] ?? null;
        if (!$c) throw new QaUserError('Please choose a consultation type.');
        $date = (string)($sub['date'] ?? ''); $time = (string)($sub['time'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) throw new QaUserError('Please choose a preferred date.');
        if (!preg_match('/^\d{2}:\d{2}$/', $time)) throw new QaUserError('Please choose a preferred time.');
        if ($checkDate) qa_check_availability($date, $time, (int)$c['minutes']);
        $cents = (int)round($c['price'] * 100);
        // Booked from a platform page (e.g. Amazon): name it "Amazon consultation".
        $platform = ['amazon' => 'Amazon', 'ebay' => 'eBay', 'walmart' => 'Walmart', 'etsy' => 'Etsy', 'tiktok-shop' => 'TikTok Shop', 'shopify' => 'Shopify', 'aliexpo' => 'AliExpress', 'china-sourcing' => 'China sourcing', 'pakistan-sourcing' => 'Pakistan sourcing', 'turkey-sourcing' => 'Turkey sourcing'][(string)($sub['topic'] ?? '')] ?? null;
        if ($platform && in_array($sub['topic'], (array)($c['topics'] ?? []), true)) $c['name'] = "$platform consultation";
        return ['currency' => $c['currency'], 'title' => $c['name'], 'totalCents' => $cents,
                'lines' => [['name' => "{$c['name']} ({$c['minutes']} min)", 'unitCents' => $cents, 'quantity' => 1, 'lineCents' => $cents, 'note' => null]]];
    }
    $items = $sub['items'] ?? null;
    if (!is_array($items) || !$items || count($items) > 40) throw new QaUserError('Your cart is empty.');
    $merged = [];
    foreach ($items as $l) {
        $sku = qa_text($l['sku'] ?? '', 80);
        $q = (int)($l['quantity'] ?? 1);
        if ($q < 1 || $q > 50) throw new QaUserError('Please check the quantities in your cart.');
        $merged[$sku] = ($merged[$sku] ?? 0) + $q;
    }
    $raw = qa_catalog_raw();
    $packages = array_values(array_intersect(array_keys($merged), $raw['usStateFees']['packages'] ?? []));
    $stateFees = array_values(array_filter(array_keys($merged), fn($s) => str_starts_with($s, 'us-state-fee-')));
    if (count($packages) > 1) throw new QaUserError('Please choose one US LLC package per order (Basic or Advanced).');
    if (count($packages) === 1 && !$stateFees) throw new QaUserError('Please choose the state for your US LLC on the US LLC page, so we can add its filing fee.');
    if (count($stateFees) > 1) throw new QaUserError('Please choose only one state for your US LLC.');
    if (count($stateFees) === 1 && !$packages) throw new QaUserError('The state filing fee must be paid together with a US LLC package (Basic or Advanced).');

    $cat = qa_catalog();
    $currency = null; $lines = [];
    foreach ($merged as $sku => $qty) {
        $it = $cat[$sku] ?? null;
        if (!$it) throw new QaUserError('One of the services in your cart is no longer available. Please refresh the page.');
        if ($it['price'] === null) throw new QaUserError("{$it['name']} is priced on request — please book a consultation for a quote.");
        $quantity = $it['multiQty'] ? $qty : 1;
        if ($currency && $currency !== $it['currency']) throw new QaUserError('All services in one payment must use the same currency. Please check out each currency separately.');
        $currency = $it['currency'];
        $unit = (int)round($it['price'] * 100);
        $note = implode(' · ', array_filter([$it['from'] ? 'Starting price' : null, $it['note']]));
        $lines[] = ['name' => $it['name'], 'unitCents' => $unit, 'quantity' => $quantity, 'lineCents' => $unit * $quantity, 'note' => $note ?: null];
    }
    $total = array_sum(array_column($lines, 'lineCents'));
    return ['currency' => $currency, 'lines' => $lines, 'totalCents' => $total, 'title' => count($lines) === 1 ? $lines[0]['name'] : count($lines) . ' services'];
}

function qa_check_availability(string $date, string $time, int $minutes): void {
    $a = qa_availability();
    $tz = new DateTimeZone($a['timezone']);
    $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "$date $time", $tz);
    if (!$start) throw new QaUserError('Please choose a valid date and time.');
    $wd = (int)$start->format('N');
    if (!in_array($wd, $a['days'], true)) throw new QaUserError("We're not available on that day. Please choose another date.");
    $toMin = function (string $t) { [$h, $m] = array_map('intval', explode(':', $t)); return $h * 60 + $m; };
    $t = $toMin($time);
    if ($t < $toMin($a['start']) || $t + $minutes > $toMin($a['end']) || ($t - $toMin($a['start'])) % (int)$a['slotMinutes'] !== 0) {
        throw new QaUserError("Please choose a time between {$a['start']} and {$a['end']} UK time.");
    }
    if ($start->getTimestamp() < time() + (int)$a['minNoticeHours'] * 3600) throw new QaUserError("Please choose a time at least {$a['minNoticeHours']} hours from now.");
}

// ---------------------------------------------------------------------------
// Stripe (secret key is entered in Admin → Settings; never stored in GitHub)
// ---------------------------------------------------------------------------
function qa_stripe(string $method, string $path, array $params = []): array {
    $key = qa_settings()['stripeSecret'];
    if (!$key) throw new QaUserError('Card payments are not set up yet. Please contact us.');
    $ch = curl_init('https://api.stripe.com/v1/' . ltrim($path, '/') . ($method === 'GET' && $params ? '?' . http_build_query($params) : ''));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_USERPWD => $key . ':',
        CURLOPT_HTTPHEADER => ['Stripe-Version: 2024-06-20'],
    ]);
    if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params)); }
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode((string)$body, true);
    if ($code < 200 || $code >= 300 || !is_array($json)) {
        error_log('Stripe error ' . $code . ': ' . substr((string)$body, 0, 500));
        throw new QaUserError('We could not start the secure payment just now. Please try again, or contact us.');
    }
    return $json;
}

function qa_gateways(): array {
    $s = qa_settings();
    $g = [];
    if ($s['stripeSecret'] && function_exists('curl_init')) $g[] = 'STRIPE';
    if ($s['paypalClientId'] && $s['paypalSecret'] && function_exists('curl_init')) $g[] = 'PAYPAL';
    if ($s['manualPayments']) $g[] = 'MANUAL';
    return $g;
}

// ---------------------------------------------------------------------------
// PayPal (Orders v2): customers pay by debit/credit card or with a PayPal account
// on PayPal's secure page, then return to api/paypal-return.php, which captures the
// payment and marks the order paid. Keys are set in Admin → Payments.
// ---------------------------------------------------------------------------
function qa_paypal_base(): string { return qa_settings()['paypalMode'] === 'sandbox' ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com'; }

function qa_paypal(string $method, string $path, ?array $body = null): array {
    $s = qa_settings();
    if (!$s['paypalClientId'] || !$s['paypalSecret']) throw new QaUserError('Card payments are not set up yet. Please contact us.');
    static $token = null;
    if ($token === null) {
        $ch = curl_init(qa_paypal_base() . '/v1/oauth2/token');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_POST => true,
            CURLOPT_USERPWD => $s['paypalClientId'] . ':' . $s['paypalSecret'], CURLOPT_POSTFIELDS => 'grant_type=client_credentials',
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded']]);
        $res = json_decode((string)curl_exec($ch), true);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code !== 200 || empty($res['access_token'])) {
            error_log('PayPal auth error ' . $code . ': ' . substr(json_encode($res), 0, 300));
            throw new QaUserError('We could not start the secure payment just now. Please try again, or contact us.');
        }
        $token = $res['access_token'];
    }
    $ch = curl_init(qa_paypal_base() . $path);
    $headers = ['Authorization: Bearer ' . $token, 'Content-Type: application/json', 'Accept: application/json'];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    elseif ($method === 'POST') curl_setopt($ch, CURLOPT_POSTFIELDS, '');
    $raw = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode($raw, true);
    if ($code < 200 || $code >= 300 || !is_array($json)) {
        error_log('PayPal error ' . $code . ' ' . $path . ': ' . substr($raw, 0, 500));
        throw new QaUserError(is_array($json) && ($json['details'][0]['issue'] ?? '') === 'ORDER_ALREADY_CAPTURED' ? 'ALREADY_CAPTURED' : 'We could not complete the secure payment just now. Please try again, or contact us.');
    }
    return $json;
}

/** Create a PayPal order for a priced submission. Returns ['id' => PayPal order id, 'url' => page to send the customer to]. */
function qa_paypal_start(array $priced, string $ref, string $cancelUrl): array {
    $value = number_format($priced['totalCents'] / 100, 2, '.', '');
    $o = qa_paypal('POST', '/v2/checkout/orders', [
        'intent' => 'CAPTURE',
        'purchase_units' => [[
            'reference_id' => $ref, 'custom_id' => $ref, 'invoice_id' => $ref,
            'description' => mb_substr($priced['title'], 0, 120),
            'amount' => ['currency_code' => strtoupper($priced['currency']), 'value' => $value],
        ]],
        'payment_source' => ['paypal' => ['experience_context' => [
            'brand_name' => 'Qalb-E-Abbas', 'user_action' => 'PAY_NOW', 'shipping_preference' => 'NO_SHIPPING', 'landing_page' => 'GUEST_CHECKOUT',
            'return_url' => QA_SITE . '/api/paypal-return.php?ref=' . rawurlencode($ref), 'cancel_url' => $cancelUrl,
        ]]],
    ]);
    $url = '';
    foreach ((array)($o['links'] ?? []) as $l) if (in_array($l['rel'] ?? '', ['payer-action', 'approve'], true)) $url = (string)$l['href'];
    if (!$url || empty($o['id'])) throw new QaUserError('We could not start the secure payment just now. Please try again, or contact us.');
    return ['id' => (string)$o['id'], 'url' => $url];
}

/** Text summary of an order, used in emails. */
function qa_order_text(array $o): string {
    $s = $o['submission']; $p = $o['priced'];
    $out = "Reference: {$o['ref']}\n";
    if ($s['kind'] === 'booking') {
        $out .= "Consultation: {$p['lines'][0]['name']}\nPreferred date: {$s['date']}\nPreferred time: {$s['time']} (UK time)\n";
    } else {
        foreach ($p['lines'] as $l) $out .= "- {$l['name']}" . ($l['quantity'] > 1 ? " × {$l['quantity']}" : '') . ': ' . qa_money($l['lineCents'], $p['currency']) . ($l['note'] ? " ({$l['note']})" : '') . "\n";
    }
    $out .= 'Total: ' . qa_money($p['totalCents'], $p['currency']) . "\n";
    return $out;
}

function qa_customer_text(array $o): string {
    $c = $o['submission']['customer'];
    $msg = $o['submission']['kind'] === 'booking' ? ($o['submission']['message'] ?? '') : ($o['submission']['notes'] ?? '');
    return "Name: {$c['name']}\nEmail: {$c['email']}\nPhone / WhatsApp: " . ($c['phone'] ?: '—') . "\nCountry: " . ($c['country'] ?: '—') . "\n\nMessage:\n" . ($msg ?: '—') . "\n";
}

/** Mark an order paid (once) and send the confirmation emails. */
function qa_mark_paid(string $ref, string $paymentId, ?int $paidCents = null): ?array {
    $order = null; $changed = false;
    qa_update('orders', function (array $list) use ($ref, $paymentId, $paidCents, &$order, &$changed) {
        foreach ($list as $i => $o) {
            if (($o['ref'] ?? '') !== $ref) continue;
            if (($o['payment'] ?? '') !== 'paid') {
                $o['payment'] = 'paid'; $o['paidAt'] = qa_now(); $o['paymentId'] = $paymentId;
                if ($paidCents !== null) $o['paidCents'] = $paidCents;
                if (($o['status'] ?? '') === 'new') $o['status'] = 'confirmed';
                $o['log'][] = ['at' => qa_now(), 'text' => 'Payment received (' . $paymentId . ')'];
                $list[$i] = $o; $changed = true;
            }
            $order = $list[$i];
        }
        return $list;
    });
    if ($order && $changed) {
        $isBooking = $order['submission']['kind'] === 'booking';
        $amount = qa_money($order['paidCents'] ?? $order['priced']['totalCents'], $order['priced']['currency']);
        qa_notify(($isBooking ? 'New paid booking: ' : 'New paid order: ') . "{$order['priced']['title']} — {$order['submission']['customer']['name']} ($amount)",
            "A payment was completed on the website.\n\n" . qa_order_text($order) . "\nClient details\n" . qa_customer_text($order) . "\nPayment ID: $paymentId\nOpen the admin dashboard: " . QA_SITE . "/admin/",
            $order['submission']['customer']['email']);
        if (!empty($order['membership'])) { qa_activate_member($order); return $order; }
        $first = explode(' ', trim($order['submission']['customer']['name']))[0];
        qa_mail($order['submission']['customer']['email'], "Payment received — {$order['priced']['title']} ({$order['ref']})",
            "Hi $first,\n\nThank you — we've received your payment of $amount. Our team will contact you within one working day"
            . ($isBooking ? " to confirm your consultation time and send the meeting link." : " to get started.") . "\n\n" . qa_order_text($order)
            . "\nQuestions? Just reply to this email.\n\nQalb-E-Abbas\n" . QA_SITE . "\n", qa_settings()['notifyEmail'] ?: QA_ADMIN_EMAIL);
    }
    return $order;
}

// ---------------------------------------------------------------------------
// Stock Market Club members (stock-exchange-join → $20 → WhatsApp group)
// ---------------------------------------------------------------------------
// Monthly plans (prices live in the catalog / Admin → Prices; signals = market signals per month).
const QA_CLUB_PLANS = [
    'basic'   => ['sku' => 'stock-club-basic',   'name' => 'Basic',   'signals' => 20],
    'advance' => ['sku' => 'stock-club-advance', 'name' => 'Advance', 'signals' => 100],
    'premium' => ['sku' => 'stock-club-premium', 'name' => 'Premium', 'signals' => 200],
];
const QA_CLUB_SKU = 'stock-club-basic';

/** The plan record for a SKU (falls back to Basic). */
function qa_club_plan_by_sku(string $sku): array {
    foreach (QA_CLUB_PLANS as $k => $p) if ($p['sku'] === $sku) return $p + ['key' => $k];
    return QA_CLUB_PLANS['basic'] + ['key' => 'basic'];
}

/**
 * Start a PayPal monthly subscription for a club plan. The PayPal product and the plan
 * (one per SKU + price + mode) are created on first use and their ids are cached in the
 * "paypal-plans" store, so a price change in Admin → Prices simply creates a new plan.
 * Returns ['id' => subscription id, 'url' => PayPal approval page].
 */
function qa_paypal_subscribe(array $priced, string $sku, string $ref, array $customer, string $cancelUrl): array {
    $mode = qa_settings()['paypalMode'];
    $value = number_format($priced['totalCents'] / 100, 2, '.', '');
    $cur = strtoupper($priced['currency']);
    $cache = qa_read('paypal-plans');
    $prodKey = "product:$mode";
    if (empty($cache[$prodKey])) {
        $prod = qa_paypal('POST', '/v1/catalogs/products', ['name' => 'Qalb-E-Abbas Stock Market Club', 'type' => 'SERVICE', 'category' => 'EDUCATIONAL_AND_TEXTBOOKS',
            'description' => 'Monthly Stock Market Club membership', 'home_url' => QA_SITE . '/stock-exchange']);
        $cache[$prodKey] = (string)$prod['id'];
        qa_update('paypal-plans', function (array $c) use ($prodKey, $cache) { $c[$prodKey] = $cache[$prodKey]; return $c; });
    }
    $planKey = "plan:$mode:$sku:$cur:$value";
    if (empty($cache[$planKey])) {
        $plan = qa_paypal('POST', '/v1/billing/plans', [
            'product_id' => $cache[$prodKey], 'name' => mb_substr($priced['title'], 0, 120), 'status' => 'ACTIVE',
            'description' => mb_substr($priced['title'] . ' (monthly)', 0, 120),
            'billing_cycles' => [['frequency' => ['interval_unit' => 'MONTH', 'interval_count' => 1], 'tenure_type' => 'REGULAR', 'sequence' => 1, 'total_cycles' => 0,
                'pricing_scheme' => ['fixed_price' => ['value' => $value, 'currency_code' => $cur]]]],
            'payment_preferences' => ['auto_bill_outstanding' => true, 'payment_failure_threshold' => 1, 'setup_fee_failure_action' => 'CANCEL'],
        ]);
        $cache[$planKey] = (string)$plan['id'];
        qa_update('paypal-plans', function (array $c) use ($planKey, $cache) { $c[$planKey] = $cache[$planKey]; return $c; });
    }
    $names = explode(' ', trim($customer['name']), 2);
    $sub = qa_paypal('POST', '/v1/billing/subscriptions', [
        'plan_id' => $cache[$planKey], 'custom_id' => $ref,
        'subscriber' => ['name' => ['given_name' => mb_substr($names[0], 0, 140), 'surname' => mb_substr($names[1] ?? '', 0, 140)], 'email_address' => $customer['email']],
        'application_context' => ['brand_name' => 'Qalb-E-Abbas', 'user_action' => 'SUBSCRIBE_NOW', 'shipping_preference' => 'NO_SHIPPING',
            'return_url' => QA_SITE . '/api/paypal-return.php?ref=' . rawurlencode($ref), 'cancel_url' => $cancelUrl],
    ]);
    $url = '';
    foreach ((array)($sub['links'] ?? []) as $l) if (($l['rel'] ?? '') === 'approve') $url = (string)$l['href'];
    if (!$url || empty($sub['id'])) throw new QaUserError('We could not start the secure payment just now. Please try again, or contact us.');
    return ['id' => (string)$sub['id'], 'url' => $url];
}

function qa_member_id(): string {
    return 'QAS-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
}

/** Find the member linked to an order reference. */
function qa_member_by_ref(string $ref): ?array {
    foreach (qa_read('members') as $m) if (($m['ref'] ?? '') === $ref) return $m;
    return null;
}

/** Activate the member after payment and email the WhatsApp group link (once). */
function qa_activate_member(array $order): void {
    if (empty($order['membership'])) return;
    $member = null; $changed = false;
    qa_update('members', function (array $list) use ($order, &$member, &$changed) {
        foreach ($list as $i => $m) {
            if (($m['ref'] ?? '') !== $order['ref']) continue;
            if (($m['status'] ?? '') !== 'active') { $m['status'] = 'active'; $m['activatedAt'] = qa_now(); $list[$i] = $m; $changed = true; }
            $member = $list[$i];
        }
        return $list;
    });
    if (!$member || !$changed) return;
    $link = trim((string)qa_settings()['clubWhatsapp']);
    $first = explode(' ', trim($member['name']))[0];
    qa_mail($member['email'], "Welcome to the Qalb-E-Abbas Stock Market Club ({$member['memberId']})",
        "Hi $first,\n\nThank you for joining the Qalb-E-Abbas Stock Market Club. Your membership is now active.\n\n"
        . "Member ID: {$member['memberId']}\n" . (!empty($member['plan']) ? "Plan: {$member['plan']} (up to {$member['signals']} market signals a month, renews monthly)\n" : '') . "Name: {$member['name']}\nWhatsApp: {$member['whatsapp']}\n\n"
        . ($link !== '' ? "Join our WhatsApp group here:\n$link\n\nPlease join using the WhatsApp number you gave us ({$member['whatsapp']}).\n"
                        : "Our team will add you to the WhatsApp group within one working day using the number you gave us ({$member['whatsapp']}).\n")
        . "\nSignals and group posts are general market information for learning. They are not personal investment advice: you are responsible for your own trades, profit, loss and risk management.\n"
        . (!empty($member['plan']) ? "You can cancel your monthly plan at any time by replying to this email. If you pay with PayPal you can also cancel in your PayPal account (Settings → Payments → Automatic payments).\n\n" : "\n")
        . "Questions? Just reply to this email.\n\nQalb-E-Abbas\n" . QA_SITE . "\n",
        qa_settings()['notifyEmail'] ?: QA_ADMIN_EMAIL);
    qa_notify("New Stock Market Club member: {$member['name']} ({$member['memberId']})",
        "A new member has paid and joined the Stock Market Club.\n\nMember ID: {$member['memberId']}\nPlan: " . ($member['plan'] ?? '—') . "\nName: {$member['name']}\nEmail: {$member['email']}\nWhatsApp: {$member['whatsapp']}\n"
        . "Country: " . ($member['country'] ?: '—') . "\nExperience: " . ($member['experience'] ?: '—') . "\nMarkets: " . (implode(', ', $member['markets'] ?? []) ?: '—') . "\n\n"
        . ($link === '' ? "No WhatsApp group link is saved yet — add them to the group manually, or save the link in Admin → Members.\n" : '')
        . "Admin: " . QA_SITE . "/admin/?tab=members\n", $member['email']);
}

// ---------------------------------------------------------------------------
// Live room (own WebRTC app at /live). Browsers send video directly to each other;
// api/room.php only passes the connection messages, chat and host commands.
// The host link from the admin makes you the host.
// ---------------------------------------------------------------------------
/** ICE servers for the browsers: public STUN, plus the optional TURN relay from the admin. */
function qa_live_ice(): array {
    $s = qa_settings();
    $ice = [['urls' => ['stun:stun.l.google.com:19302', 'stun:stun.cloudflare.com:3478']]];
    // Own TURN server (coturn on the VPS): a username that expires in 12 hours and a password made from the shared
    // secret (the "TURN REST" scheme), so nobody can keep using the server with a copied password.
    foreach (qa_turn_own() as $t) $ice[] = $t;
    foreach (qa_turn_cf() as $t) if (!empty($t['username'])) $ice[] = $t;   // Cloudflare TURN (its STUN entries add nothing new)
    if ($s['turnUrl'] !== '') $ice[] = ['urls' => array_values(array_filter(array_map('trim', explode(',', (string)$s['turnUrl'])))), 'username' => (string)$s['turnUser'], 'credential' => (string)$s['turnPass']];
    return $ice;
}
/** The own TURN server's entry for RTCPeerConnection, or [] when none is set up. */
function qa_turn_own(int $hours = 12): array {
    $s = qa_settings();
    $host = (string)($s['turnHost'] ?? ''); $secret = (string)($s['turnSecret'] ?? '');
    if ($host === '' || $secret === '') return [];
    $user = (time() + $hours * 3600) . ':qa';
    return [['urls' => ["turn:$host:3478?transport=udp", "turn:$host:3478?transport=tcp"], 'username' => $user, 'credential' => base64_encode(hash_hmac('sha1', $user, $secret, true))]];
}
/**
 * YouTube Live for big sessions: the address to show in the live room, or '' when off.
 * A channel ID shows whatever that channel is streaming live; a video ID shows that one stream.
 */
function qa_yt_embed(bool $muted = false): string {
    $s = qa_settings();
    $v = (string)($s['ytChannel'] ?? '');
    if (empty($s['ytLive']) || $v === '') return '';
    $q = 'autoplay=1&rel=0&modestbranding=1&playsinline=1' . ($muted ? '&mute=1' : '');
    if (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $v)) return 'https://www.youtube.com/embed/live_stream?channel=' . $v . '&' . $q;
    if (preg_match('/^[A-Za-z0-9_-]{11}$/', $v)) return 'https://www.youtube.com/embed/' . $v . '?' . $q;
    return '';
}
/** Turn what the owner pasted (channel ID, channel / watch / live / youtu.be link) into a channel ID or video ID. */
function qa_yt_parse(string $in): string {
    $in = trim($in);
    if (preg_match('#(UC[A-Za-z0-9_-]{22})#', $in, $m)) return $m[1];
    if (preg_match('#(?:youtu\.be/|[?&]v=|/live/|/embed/)([A-Za-z0-9_-]{11})#', $in, $m)) return $m[1];
    if (preg_match('/^[A-Za-z0-9_-]{11}$/', $in)) return $in;
    return '';
}

/** Is the Cloudflare SFU set up and switched on for the live room? */
function qa_sfu_on(): bool { $s = qa_settings(); return !empty($s['sfuOn']) && (string)($s['sfuAppId'] ?? '') !== '' && (string)($s['sfuSecret'] ?? '') !== ''; }
/**
 * One call to the Cloudflare Realtime SFU API (https://rtc.live.cloudflare.com/v1/apps/{appId}/...).
 * $body null = no body at all (sessions/new must have none). Returns the decoded answer (or null); $code = HTTP status.
 */
function qa_sfu_call(string $method, string $path, ?array $body, ?int &$code = null, ?string $appId = null, ?string $secret = null): ?array {
    $s = qa_settings();
    $appId = $appId ?? (string)$s['sfuAppId']; $secret = $secret ?? (string)$s['sfuSecret'];
    // Local preview only: a stand-in SFU for testing (QA_SFU_BASE); the live site always talks to Cloudflare.
    $base = PHP_SAPI === 'cli-server' && getenv('QA_SFU_BASE') ? rtrim((string)getenv('QA_SFU_BASE'), '/') : 'https://rtc.live.cloudflare.com/v1';
    $ch = curl_init($base . '/apps/' . rawurlencode($appId) . '/' . ltrim($path, '/'));
    $h = ['Authorization: Bearer ' . $secret];
    $opt = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 4];
    if ($body !== null) { $h[] = 'Content-Type: application/json'; $opt[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_SLASHES); }
    elseif ($method === 'POST') $opt[CURLOPT_POSTFIELDS] = '';
    $opt[CURLOPT_HTTPHEADER] = $h;
    curl_setopt_array($ch, $opt);
    $raw = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $j = json_decode($raw, true);
    return is_array($j) ? $j : ($code >= 200 && $code < 300 ? [] : null);
}

/** Is any TURN relay set (own server, Cloudflare or another one)? */
function qa_turn_on(): bool {
    $s = qa_settings();
    return (string)$s['turnUrl'] !== '' || ((string)($s['turnHost'] ?? '') !== '' && (string)($s['turnSecret'] ?? '') !== '')
        || ((string)($s['cfTurnId'] ?? '') !== '' && (string)($s['cfTurnToken'] ?? '') !== '');
}
/**
 * Cloudflare Realtime TURN: ICE servers with a username and password that last 24 hours, fetched from Cloudflare
 * and kept for 12 hours (everyone gets the same set; it stops working by itself a day later).
 * $fresh: ask Cloudflare now (admin test). $err gets Cloudflare's answer when it fails.
 */
function qa_turn_cf(bool $fresh = false, ?string &$err = null, ?string $id = null, ?string $token = null): array {
    $s = qa_settings();
    $id = $id ?? (string)($s['cfTurnId'] ?? ''); $token = $token ?? (string)($s['cfTurnToken'] ?? '');
    if ($id === '' || $token === '' || !function_exists('curl_init')) return [];
    $file = qa_data_dir() . '/cf-turn.json';
    $c = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    if (!$fresh && is_array($c) && ($c['id'] ?? '') === $id && time() - (int)($c['at'] ?? 0) < 12 * 3600 && !empty($c['ice'])) return $c['ice'];
    $ask = function (string $path) use ($id, $token, &$code) {
        $ch = curl_init('https://rtc.live.cloudflare.com/v1/turn/keys/' . rawurlencode($id) . '/credentials/' . $path);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'], CURLOPT_POSTFIELDS => '{"ttl":86400}']);
        $raw = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return [$code, json_decode($raw, true), $raw];
    };
    [$code, $j, $raw] = $ask('generate-ice-servers');
    $list = is_array($j['iceServers'] ?? null) ? $j['iceServers'] : null;
    if (!$list) {   // older endpoint: one object instead of a list
        [$code, $j, $raw] = $ask('generate');
        if (is_array($j['iceServers'] ?? null)) $list = isset($j['iceServers']['urls']) ? [$j['iceServers']] : $j['iceServers'];
    }
    $ok = [];
    foreach ((array)$list as $e) if (is_array($e) && !empty($e['urls'])) $ok[] = array_filter(['urls' => (array)$e['urls'], 'username' => $e['username'] ?? null, 'credential' => $e['credential'] ?? null], fn($v) => $v !== null);
    if (!array_filter($ok, fn($e) => !empty($e['username']))) {
        $err = 'Cloudflare answered ' . ($code ?: 'nothing') . ($raw !== '' ? ': ' . mb_substr(preg_replace('/\s+/', ' ', $raw), 0, 160) : '');
        return is_array($c) && ($c['id'] ?? '') === $id && !empty($c['ice']) && !$fresh ? $c['ice'] : [];
    }
    @file_put_contents($file, json_encode(['at' => time(), 'id' => $id, 'ice' => $ok]), LOCK_EX);
    return $ok;
}
/** Commands that install and set up coturn on an Ubuntu / Debian VPS for this website. */
function qa_turn_setup_cmd(string $host, string $secret): string {
    $ip = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? "external-ip=$host\\n" : '';
    $realm = parse_url(QA_SITE, PHP_URL_HOST) ?: 'qalbeabbas.com';
    $conf = "listening-port=3478\\nfingerprint\\nuse-auth-secret\\nstatic-auth-secret=$secret\\nrealm=$realm\\n$ip"
          . "min-port=49160\\nmax-port=49999\\ntotal-quota=300\\nstale-nonce=600\\nno-multicast-peers\\nno-cli\\n"
          // never relay into private or special networks (keeps the server from being used to reach inside networks)
          . "denied-peer-ip=0.0.0.0-0.255.255.255\\ndenied-peer-ip=10.0.0.0-10.255.255.255\\ndenied-peer-ip=100.64.0.0-100.127.255.255\\n"
          . "denied-peer-ip=127.0.0.0-127.255.255.255\\ndenied-peer-ip=169.254.0.0-169.254.255.255\\ndenied-peer-ip=172.16.0.0-172.31.255.255\\n"
          . "denied-peer-ip=192.0.0.0-192.0.0.255\\ndenied-peer-ip=192.168.0.0-192.168.255.255\\ndenied-peer-ip=198.18.0.0-198.19.255.255\\n"
          . "denied-peer-ip=224.0.0.0-255.255.255.255\\n";
    return "sudo apt-get update && sudo DEBIAN_FRONTEND=noninteractive apt-get install -y coturn"
         . " && printf '" . $conf . "' | sudo tee /etc/turnserver.conf >/dev/null"
         . " && (sudo sed -i 's/^#\\?TURNSERVER_ENABLED=.*/TURNSERVER_ENABLED=1/' /etc/default/coturn 2>/dev/null || true)"
         . " && (if command -v ufw >/dev/null && sudo ufw status | grep -q 'Status: active'; then sudo ufw allow 3478/tcp && sudo ufw allow 3478/udp && sudo ufw allow 49160:49999/udp; fi)"
         . " && sudo systemctl enable coturn && sudo systemctl restart coturn && systemctl is-active coturn && echo 'TURN server is running.'";
}

function qa_live_secret(): string {
    $sec = (string)qa_settings()['liveSecret'];
    if ($sec !== '') return $sec;
    $sec = bin2hex(random_bytes(32));
    qa_update('settings', function (array $s) use ($sec) { if (empty($s['liveSecret'])) $s['liveSecret'] = $sec; return $s; });
    return (string)(qa_read('settings')['liveSecret'] ?? $sec);
}

/** Stock Market Club sign-in (api/club-access.php): the token is base64url(json{m, exp}) + '.' + signature. */
function qa_club_sign(string $payload): string { return substr(hash_hmac('sha256', 'club-access|' . $payload, qa_live_secret()), 0, 40); }
function qa_club_member(string $memberId): ?array {
    foreach (qa_read('members') as $m) if (strcasecmp((string)($m['memberId'] ?? ''), $memberId) === 0) return $m;
    return null;
}
/** The active member a club sign-in token belongs to, or null (bad, expired or membership not active). */
function qa_club_token_member(string $t): ?array {
    [$payload, $mac] = array_pad(explode('.', $t, 2), 2, '');
    if ($payload === '' || !hash_equals(qa_club_sign($payload), $mac)) return null;
    $d = json_decode((string)base64_decode(strtr($payload, '-_', '+/'), true), true);
    if (!is_array($d) || (int)($d['exp'] ?? 0) < time()) return null;
    $m = qa_club_member((string)($d['m'] ?? ''));
    return $m && ($m['status'] ?? '') === 'active' ? $m : null;
}

/** Key for the always-on screen computer (Admin → Live room → Automatic screen computer). Valid $days; cancelled by raising screenKeyVer. */
function qa_screen_key(int $days = 365): string {
    $v = (int)qa_settings()['screenKeyVer']; $exp = (string)(time() + $days * 86400);
    return 'S' . $v . '.' . $exp . '.' . substr(hash_hmac('sha256', 'screen-host|' . $v . '|' . $exp, qa_live_secret()), 0, 40);
}
function qa_screen_key_ok(string $k): bool {
    if (!preg_match('/^S(\d+)\.(\d+)\.([a-f0-9]{40})$/', $k, $m)) return false;
    if ((int)$m[1] !== (int)qa_settings()['screenKeyVer'] || (int)$m[2] < time()) return false;
    return hash_equals(substr(hash_hmac('sha256', 'screen-host|' . $m[1] . '|' . $m[2], qa_live_secret()), 0, 40), $m[3]);
}

/** Host link token, valid for $hours (made in the admin). */
function qa_live_host_token(int $hours = 12): string {
    $exp = (string)(time() + $hours * 3600);
    return $exp . '.' . substr(hash_hmac('sha256', 'live-host|' . $exp, qa_live_secret()), 0, 40);
}

function qa_live_host_ok(string $token): bool {
    [$exp, $mac] = array_pad(explode('.', $token, 2), 2, '');
    if (!ctype_digit($exp) || (int)$exp < time()) return false;
    return hash_equals(substr(hash_hmac('sha256', 'live-host|' . $exp, qa_live_secret()), 0, 40), $mac);
}

// ---------------------------------------------------------------------------
// Reviews: page keys used by the review sections on the website
// ---------------------------------------------------------------------------
const QA_REVIEW_KEYS = [
    'students' => 'Home page & University (students)', 'amazon' => 'Amazon FBA', 'ebay' => 'eBay', 'tiktok' => 'TikTok Shop',
    'walmart' => 'Walmart', 'etsy' => 'Etsy', 'shopify' => 'Shopify', 'aliexpo' => 'AliExpress', 'us-llc-formation' => 'US LLC formation',
    'uk-ltd-formation' => 'UK LTD formation', 'uae-company-formation' => 'UAE company formation', 'malta-company-formation' => 'Malta company formation', 'pakistan-company-formation' => 'Pakistan company formation',
    'taxation' => 'Taxation', 'pakistan-tax-filing' => 'Pakistan tax filing', 'trademark-registration' => 'Trademark registration', 'education-consultancy' => 'Education consultancy',
    'real-estate' => 'Real estate (Pakistan)', 'china-sourcing' => 'China sourcing', 'pakistan-sourcing' => 'Pakistan sourcing', 'turkey-sourcing' => 'Turkey sourcing', 'stock-exchange' => 'Stock exchange & investing', 'digital-marketing' => 'Digital marketing', 'seo' => 'SEO', 'social-media-marketing' => 'Social media marketing',
    'email-marketing' => 'Email marketing', 'influencer-marketing' => 'Influencer marketing', 'affiliate-marketing' => 'Affiliate marketing',
    'website-development' => 'Website development', 'app-development' => 'App development', 'crm-development' => 'CRM development',
    'facebook-automation' => 'Facebook automation', 'instagram-automation' => 'Instagram automation', 'whatsapp-automation' => 'WhatsApp automation',
    'tiktok-automation' => 'TikTok automation',
];

/** Best guess of the review section for the "Service or course" the reviewer chose. */
function qa_review_key_for(string $service): string {
    $map = [
        'Amazon FBA' => 'amazon', 'eBay' => 'ebay', 'Walmart' => 'walmart', 'TikTok Shop' => 'tiktok', 'Etsy' => 'etsy', 'Shopify' => 'shopify', 'AliExpress' => 'aliexpo', 'Ali Expo' => 'aliexpo',
        'Qalb-E-Abbas University course' => 'students', 'US LLC formation' => 'us-llc-formation', 'UK LTD formation' => 'uk-ltd-formation',
        'UAE company formation' => 'uae-company-formation', 'Malta company formation' => 'malta-company-formation', 'Pakistan company formation' => 'pakistan-company-formation', 'Taxation' => 'taxation', 'Pakistan tax filing' => 'pakistan-tax-filing',
        'Trademark registration' => 'trademark-registration', 'Education consultancy (Malta)' => 'education-consultancy', 'Real estate (Pakistan)' => 'real-estate', 'China sourcing' => 'china-sourcing', 'Pakistan sourcing' => 'pakistan-sourcing', 'Turkey sourcing' => 'turkey-sourcing', 'Stock exchange & investing' => 'stock-exchange',
        'Digital marketing / ads' => 'digital-marketing', 'SEO' => 'seo', 'Social media marketing' => 'social-media-marketing',
        'Website or app development' => 'website-development', 'WhatsApp / social automation' => 'whatsapp-automation',
    ];
    return $map[$service] ?? 'students';
}

/** Two-letter flag code for common countries (for the flag on review cards). */
function qa_country_flag(string $country): string {
    $c = strtolower(trim($country));
    $map = ['united kingdom' => 'gb', 'uk' => 'gb', 'england' => 'gb', 'scotland' => 'gb', 'wales' => 'gb', 'great britain' => 'gb',
        'pakistan' => 'pk', 'united states' => 'us', 'usa' => 'us', 'us' => 'us', 'united arab emirates' => 'ae', 'uae' => 'ae', 'dubai' => 'ae',
        'saudi arabia' => 'sa', 'ksa' => 'sa', 'malta' => 'mt', 'canada' => 'ca', 'australia' => 'au', 'india' => 'in', 'qatar' => 'qa',
        'germany' => 'de', 'france' => 'fr', 'ireland' => 'ie', 'italy' => 'it', 'spain' => 'es', 'netherlands' => 'nl', 'oman' => 'om',
        'kuwait' => 'kw', 'bahrain' => 'bh', 'bangladesh' => 'bd', 'turkey' => 'tr', 'malaysia' => 'my', 'new zealand' => 'nz', 'sweden' => 'se'];
    if (isset($map[$c])) return $map[$c];
    // Small typing mistakes ("United Kingom", "Pakistn"): closest known name within 2 letters.
    $best = ''; $dist = 3;
    if (strlen($c) >= 5) foreach ($map as $k => $code) { if (strlen($k) < 5) continue; $d = levenshtein($c, $k); if ($d < $dist) { $dist = $d; $best = $code; } }
    return $best;
}

/** Brand names written the official way in review labels ("Ebay" → "eBay", "tiktok shop" → "TikTok Shop"). */
function qa_brand_case(string $s): string {
    $brands = ['ebay' => 'eBay', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'whatsapp' => 'WhatsApp',
        'aliexpress' => 'AliExpress', 'ppc' => 'PPC', 'seo' => 'SEO', 'fba' => 'FBA', 'llc' => 'LLC', 'ltd' => 'LTD', 'amazon' => 'Amazon',
        'walmart' => 'Walmart', 'etsy' => 'Etsy', 'shopify' => 'Shopify'];
    return trim((string)preg_replace_callback('/\b(' . implode('|', array_keys($brands)) . ')\b/i', fn($m) => $brands[strtolower($m[1])], $s));
}

/** Proper display name for a 2-letter code from qa_country_flag() (falls back to the visitor's own text). */
function qa_country_name(string $code, string $typed = ''): string {
    $names = ['gb' => 'United Kingdom', 'pk' => 'Pakistan', 'us' => 'United States', 'ae' => 'United Arab Emirates', 'sa' => 'Saudi Arabia',
        'mt' => 'Malta', 'ca' => 'Canada', 'au' => 'Australia', 'in' => 'India', 'qa' => 'Qatar', 'de' => 'Germany', 'fr' => 'France',
        'ie' => 'Ireland', 'it' => 'Italy', 'es' => 'Spain', 'nl' => 'Netherlands', 'om' => 'Oman', 'kw' => 'Kuwait', 'bh' => 'Bahrain',
        'bd' => 'Bangladesh', 'tr' => 'Turkey', 'my' => 'Malaysia', 'nz' => 'New Zealand', 'se' => 'Sweden'];
    return $names[$code] ?? trim($typed);
}

// ---------------------------------------------------------------------------
// Photos (review photos): validated, re-encoded and resized before saving to
// qa-data/photos/. Returns ['file' => …, 'mime' => …] or ['error' => message].
// ---------------------------------------------------------------------------
function qa_upload_error(int $code): string {
    return [
        UPLOAD_ERR_INI_SIZE => 'The photo is too large for the server. Please use a smaller photo.',
        UPLOAD_ERR_FORM_SIZE => 'The photo is too large. Please use a smaller photo.',
        UPLOAD_ERR_PARTIAL => 'The photo was only partly uploaded. Please try again.',
        UPLOAD_ERR_NO_TMP_DIR => 'The server has no temporary folder for uploads. Please contact your host.',
        UPLOAD_ERR_CANT_WRITE => 'The server could not save the photo. Please contact your host.',
    ][$code] ?? 'The photo could not be uploaded. Please try again.';
}

function qa_store_photo(?array $f, string $prefix, int $maxSide = 800, int $maxBytes = 20 * 1024 * 1024): ?array {
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) return ['error' => qa_upload_error((int)$f['error'])];
    if (!is_uploaded_file($f['tmp_name'])) return ['error' => 'The photo could not be uploaded. Please try again.'];
    if ($f['size'] > $maxBytes) return ['error' => 'The photo must be ' . round($maxBytes / 1048576) . ' MB or smaller.'];
    $info = @getimagesize($f['tmp_name']);
    $types = [IMAGETYPE_JPEG => ['jpg', 'image/jpeg'], IMAGETYPE_PNG => ['png', 'image/png'], IMAGETYPE_WEBP => ['webp', 'image/webp']];
    if (!$info || !isset($types[$info[2]])) return ['error' => 'Please use a JPG, PNG or WebP photo (iPhone HEIC photos: set the camera to “Most Compatible”, or take a screenshot of the photo).'];
    [$ext, $mime] = $types[$info[2]];
    $dir = qa_data_dir() . '/photos';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    if (!is_writable($dir)) return ['error' => 'The photo folder on the server is not writable. Check Admin → Settings → System check.'];
    $name = $prefix . '-' . bin2hex(random_bytes(4));

    // Re-encode with GD when available: fixes phone rotation, removes hidden data (GPS), makes it small.
    $src = null;
    if (function_exists('imagecreatetruecolor')) {
        $src = match ($ext) { 'jpg' => @imagecreatefromjpeg($f['tmp_name']), 'png' => @imagecreatefrompng($f['tmp_name']), 'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($f['tmp_name']) : false, default => false };
    }
    if ($src) {
        if ($ext === 'jpg' && function_exists('exif_read_data')) {
            $o = (int)(@exif_read_data($f['tmp_name'])['Orientation'] ?? 1);
            if ($o === 3) $src = imagerotate($src, 180, 0); elseif ($o === 6) $src = imagerotate($src, -90, 0); elseif ($o === 8) $src = imagerotate($src, 90, 0);
        }
        $w = imagesx($src); $h = imagesy($src);
        $scale = min(1, $maxSide / max($w, $h));
        $nw = max(1, (int)round($w * $scale)); $nh = max(1, (int)round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);
        $ok = false;
        if (function_exists('imagewebp')) { $ok = @imagewebp($dst, "$dir/$name.webp", 84); if ($ok) { $ext = 'webp'; $mime = 'image/webp'; } }
        if (!$ok) { $ok = @imagejpeg($dst, "$dir/$name.jpg", 86); $ext = 'jpg'; $mime = 'image/jpeg'; }
        imagedestroy($dst);
        if ($ok) return ['file' => "$name.$ext", 'mime' => $mime];
    }
    // No GD: keep the original file.
    if (@move_uploaded_file($f['tmp_name'], "$dir/$name.$ext")) return ['file' => "$name.$ext", 'mime' => $mime];
    return ['error' => 'The server could not save the photo. Check Admin → Settings → System check.'];
}

/** Server checks shown in Admin → Settings. */
function qa_system_check(): array {
    $dir = qa_data_dir();
    $photos = "$dir/photos";
    return [
        ['Data folder', is_writable($dir), $dir],
        ['Photos folder', is_dir($photos) && is_writable($photos), $photos],
        ['Image processing (GD)', function_exists('imagecreatetruecolor'), function_exists('imagewebp') ? 'WebP supported' : 'WebP not available — JPG used'],
        ['File type check (fileinfo)', class_exists('finfo'), ''],
        ['Max upload size', true, ini_get('upload_max_filesize') . ' per file, ' . ini_get('post_max_size') . ' per form'],
        ['Email sending (mail)', function_exists('mail'), ''],
        ['Card payments (cURL)', function_exists('curl_init'), ''],
        ['PHP version', version_compare(PHP_VERSION, '8.0', '>='), PHP_VERSION],
    ];
}

/** Cards on /stock-exchange whose ▲/▼ can be set by hand in Admin → Members (crypto arrows are automatic). */
function qa_arrow_list(): array {
    return ['OANDA:XAUUSD' => 'Gold', 'OANDA:XAGUSD' => 'Silver', 'TVC:USOIL' => 'Crude oil', 'OANDA:XPTUSD' => 'Platinum', 'PEPPERSTONE:NATGAS' => 'Natural gas',
        'AMZN' => 'Amazon', 'EBAY' => 'eBay', 'ETSY' => 'Etsy', 'GOOGL' => 'Google', 'AAPL' => 'Apple', 'MSFT' => 'Microsoft', 'META' => 'Facebook (Meta)',
        'COIN' => 'Coinbase', 'NFLX' => 'Netflix', 'ABNB' => 'Airbnb', 'NVDA' => 'Nvidia', 'QQQ' => 'Nasdaq 100'];
}
function qa_arrow_today(): string { return (new DateTimeImmutable('now', new DateTimeZone('Europe/London')))->format('Y-m-d'); }
/** Hand-set arrows, only on the day they were set (so an old arrow never stays up on later days). */
function qa_arrows_now(): array {
    $s = qa_settings();
    if ((string)$s['arrowsDay'] !== qa_arrow_today()) return [];
    return array_filter((array)$s['arrows'], fn($v, $k) => ($v === 'up' || $v === 'down') && isset(qa_arrow_list()[$k]), ARRAY_FILTER_USE_BOTH);
}

/** Markets in the long-term forecast section on /stock-exchange: key => [name, pair]. */
function qa_forecast_list(): array {
    return ['gold' => ['Gold', 'XAU / USD'], 'silver' => ['Silver', 'XAG / USD'], 'oil' => ['Crude oil', 'OIL / USD'],
        'btc' => ['Bitcoin', 'BTC / USD'], 'eth' => ['Ethereum', 'ETH / USD'], 'etc' => ['Ethereum Classic', 'ETC / USD']];
}
