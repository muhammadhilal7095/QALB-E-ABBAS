<?php
/* ==========================================================================
   Page SEO managed in Admin → SEO → Page SEO.
   The website pages are static HTML (their default title/description come from
   booking/scripts/seo-pages.json at build time). Changes made in the admin are
   saved in qa-data/seo-pages.json and applied when a page is served by
   api/page.php, so they survive every GitHub deploy.
   ========================================================================== */
declare(strict_types=1);
require_once __DIR__ . '/_lib.php';
require_once __DIR__ . '/_content.php';

const SEO_SKIP = ['404', 'thank-you'];

/** All website pages: slug => file path (index = home page). */
function seo_pages(): array {
    $out = [];
    foreach (glob(QA_ROOT . '/*.html') ?: [] as $f) {
        $slug = basename($f, '.html');
        if ($slug[0] === '_' || in_array($slug, SEO_SKIP, true) || !preg_match('/^[a-z0-9-]+$/', $slug)) continue;
        if (preg_match('/^(google[0-9a-f]+|yandex_[0-9a-f]+)$/', $slug)) continue;   // search-engine verification files, not pages
        $out[$slug] = $f;
    }
    ksort($out);
    if (isset($out['index'])) $out = ['index' => $out['index']] + $out;
    return $out;
}

function seo_url(string $slug): string { return QA_SITE . ($slug === 'index' ? '/' : '/' . $slug); }

/** Saved admin changes: slug => [title, description, ogTitle, ogDescription, ogImage, ogImageAlt, noindex, keyword, updatedAt]. */
function seo_overrides(): array {
    static $o = null;
    if ($o === null) { $o = qa_read('seo-pages'); }
    return $o;
}

function seo_attr(string $html, string $pattern): string {
    return preg_match($pattern, $html, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
}

/** The page's built-in SEO values, read from its HTML. */
function seo_defaults(string $html): array {
    return [
        'title' => seo_attr($html, '#<title>(.*?)</title>#s'),
        'description' => seo_attr($html, '#<meta name="description" content="([^"]*)"#'),
        'ogImage' => seo_attr($html, '#<meta property="og:image" content="([^"]*)"#'),
        'ogImageAlt' => seo_attr($html, '#<meta property="og:image:alt" content="([^"]*)"#'),
        'noindex' => str_contains(seo_attr($html, '#<meta name="robots" content="([^"]*)"#'), 'noindex'),
        'nofollow' => str_contains(seo_attr($html, '#<meta name="robots" content="([^"]*)"#'), 'nofollow'),
        'canonical' => seo_attr($html, '#<link rel="canonical" href="([^"]*)"#'),
        'twitterCard' => seo_attr($html, '#<meta name="twitter:card" content="([^"]*)"#') ?: 'summary_large_image',
    ];
}

/** Final values = saved changes on top of the defaults. */
function seo_effective(array $def, array $o): array {
    $pick = fn(string $k) => isset($o[$k]) && $o[$k] !== '' ? $o[$k] : ($def[$k] ?? '');
    $title = $pick('title'); $desc = $pick('description');
    return [
        'title' => $title, 'description' => $desc,
        'ogTitle' => ($o['ogTitle'] ?? '') !== '' ? $o['ogTitle'] : $title,
        'ogDescription' => ($o['ogDescription'] ?? '') !== '' ? $o['ogDescription'] : $desc,
        'ogImage' => $pick('ogImage'), 'ogImageAlt' => $pick('ogImageAlt'),
        'noindex' => array_key_exists('noindex', $o) ? (bool)$o['noindex'] : $def['noindex'],
        'nofollow' => array_key_exists('nofollow', $o) ? (bool)$o['nofollow'] : !empty($def['nofollow']),
        'keyword' => (string)($o['keyword'] ?? ''),
        'keywords2' => (string)($o['keywords2'] ?? ''),
        'canonical' => ($o['canonical'] ?? '') !== '' ? $o['canonical'] : ($def['canonical'] ?? ''),
        'twitterCard' => in_array($o['twitterCard'] ?? '', ['summary', 'summary_large_image'], true) ? $o['twitterCard'] : ($def['twitterCard'] ?? 'summary_large_image'),
        'schema' => (string)($o['schema'] ?? ''),
    ];
}

/** Rewrite the page's head tags with the saved values. Anything not changed is left as built. */
function seo_apply(string $html, array $o): string {
    if (!$o) return $html;
    $e = seo_effective(seo_defaults($html), $o);
    $a = fn(string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $img = $e['ogImage'];
    if ($img !== '' && $img[0] === '/') $img = QA_SITE . $img;
    $map = [
        '#<title>.*?</title>#s' => '<title>' . $a($e['title']) . '</title>',
        '#<meta name="description" content="[^"]*">#' => '<meta name="description" content="' . $a($e['description']) . '">',
        '#<meta name="robots" content="[^"]*">#' => '<meta name="robots" content="' . seo_robots_value($e['noindex'], $e['nofollow']) . '">',
        '#<link rel="canonical" href="[^"]*">#' => '<link rel="canonical" href="' . $a($e['canonical']) . '">',
        '#<meta property="og:url" content="[^"]*">#' => '<meta property="og:url" content="' . $a($e['canonical']) . '">',
        '#<meta name="twitter:card" content="[^"]*">#' => '<meta name="twitter:card" content="' . $a($e['twitterCard']) . '">',
        '#<meta property="og:title" content="[^"]*">#' => '<meta property="og:title" content="' . $a($e['ogTitle']) . '">',
        '#<meta property="og:description" content="[^"]*">#' => '<meta property="og:description" content="' . $a($e['ogDescription']) . '">',
        '#<meta name="twitter:title" content="[^"]*">#' => '<meta name="twitter:title" content="' . $a($e['ogTitle']) . '">',
        '#<meta name="twitter:description" content="[^"]*">#' => '<meta name="twitter:description" content="' . $a($e['ogDescription']) . '">',
        '#<meta property="og:image" content="[^"]*">#' => '<meta property="og:image" content="' . $a($img) . '">',
        '#<meta name="twitter:image" content="[^"]*">#' => '<meta name="twitter:image" content="' . $a($img) . '">',
        '#<meta property="og:image:alt" content="[^"]*">#' => '<meta property="og:image:alt" content="' . $a($e['ogImageAlt']) . '">',
        '#<meta name="twitter:image:alt" content="[^"]*">#' => '<meta name="twitter:image:alt" content="' . $a($e['ogImageAlt']) . '">',
    ];
    // A changed share image has its own size, so drop the built-in width/height tags.
    if (($o['ogImage'] ?? '') !== '') $map['#\s*<meta property="og:image:(?:width|height)" content="[^"]*">#'] = '';
    $head = strstr($html, '</head>', true);
    if ($head === false) return $html;
    $rest = substr($html, strlen($head));   // from </head> on, kept as is
    if ($e['canonical'] === '') { unset($map['#<link rel="canonical" href="[^"]*">#'], $map['#<meta property="og:url" content="[^"]*">#']); }
    foreach ($map as $re => $to) $head = preg_replace($re, str_replace(['\\', '$'], ['\\\\', '\\$'], $to), $head, 1) ?? $head;
    // Extra structured data added for this page (checked to be valid JSON when saved).
    if ($e['schema'] !== '') $head .= '<script type="application/ld+json">' . str_replace('</', '<\\/', $e['schema']) . "</script>\n";
    return $head . $rest;
}

function seo_robots_value(bool $noindex, bool $nofollow): string {
    return ($noindex ? 'noindex' : 'index') . ', ' . ($nofollow ? 'nofollow' : 'follow') . ($noindex ? '' : ', max-image-preview:large');
}

// ---------------------------------------------------------------------------
// Site-wide SEO settings (Admin → SEO → General)
// ---------------------------------------------------------------------------
function seo_global(): array {
    static $g = null;
    if ($g === null) $g = qa_read('seo-settings') + ['ga4' => '', 'gtm' => '', 'googleVerify' => '', 'bingVerify' => '', 'robotsExtra' => ''];
    return $g;
}

/** Schema.org types already in the page's JSON-LD (built by schema:build). */
function seo_schema_types(string $html): array {
    $types = [];
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
    $walk = function ($n) use (&$walk, &$types) {
        if (!is_array($n)) return;
        if (isset($n['@type'])) foreach ((array)$n['@type'] as $t) if (is_string($t)) $types[$t] = true;
        foreach ($n as $v) if (is_array($v)) $walk($v);
    };
    foreach ($m[1] as $j) $walk(json_decode($j, true));
    return array_keys($types);
}

/** robots.txt as served: the built file plus the admin's extra rules. */
function robots_preview(): string {
    $txt = (string)@file_get_contents(QA_ROOT . '/robots.txt');
    $extra = trim((string)seo_global()['robotsExtra']);
    if ($extra !== '') $txt = rtrim($txt) . "\n\n# Added in the admin (Admin → SEO → Robots & sitemap)\n" . $extra . "\n";
    return $txt;
}

/** Verification tags and the analytics IDs, added to every page's <head>. */
function seo_global_head(string $html): string {
    $tags = seo_global_tags();
    if ($tags === '' || ($i = strpos($html, '</head>')) === false) return $html;
    return substr($html, 0, $i) . $tags . substr($html, $i);
}

function seo_global_tags(): string {
    $g = seo_global();
    $a = fn(string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $tags = '';
    if ($g['googleVerify'] !== '') $tags .= '<meta name="google-site-verification" content="' . $a($g['googleVerify']) . '">' . "\n";
    if ($g['bingVerify'] !== '') $tags .= '<meta name="msvalidate.01" content="' . $a($g['bingVerify']) . '">' . "\n";
    $cfg = array_filter(['ga4' => $g['ga4'], 'gtm' => $g['gtm']]);
    if ($cfg) $tags .= '<script>window.QA_SEO=' . json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>' . "\n";
    return $tags;
}

// ---------------------------------------------------------------------------
// Redirects and 404 log (Admin → SEO → Redirects / 404 errors)
// ---------------------------------------------------------------------------
/** Normalise a path for matching: lower case, no query, no trailing slash (except "/"). */
function seo_norm_path(string $p): string {
    $p = strtolower(rawurldecode((string)parse_url($p, PHP_URL_PATH)));
    $p = '/' . ltrim($p, '/');
    return $p === '/' ? '/' : rtrim($p, '/');
}

function seo_redirects(): array { return qa_read('seo-redirects'); }

function seo_find_redirect(string $path): ?array {
    $n = seo_norm_path($path);
    foreach (seo_redirects() as $r) if (($r['from'] ?? '') === $n) return $r;
    return null;
}

/** Send the visitor on and count the hit. */
function seo_do_redirect(array $r): void {
    try {
        qa_update('seo-redirects', function (array $all) use ($r) {
            foreach ($all as &$x) if ($x['from'] === $r['from']) { $x['hits'] = (int)($x['hits'] ?? 0) + 1; $x['last'] = qa_now(); }
            return $all;
        });
    } catch (Throwable $e) { /* counting is optional */ }
    $to = $r['to'];
    if ($to[0] === '/') $to = QA_SITE . $to;
    header('Location: ' . $to, true, (int)($r['type'] ?? 301) === 302 ? 302 : 301);
    header('Cache-Control: no-cache');
    exit;
}

/** Remember a missing page (path, how often, when, which site linked to it). At most 500 paths are kept. */
function seo_log_404(string $path, string $referer): void {
    $n = seo_norm_path($path);
    if (strlen($n) > 200) $n = substr($n, 0, 200);
    $ref = (string)parse_url($referer, PHP_URL_HOST);
    qa_update('seo-404', function (array $all) use ($n, $ref) {
        $row = $all[$n] ?? ['count' => 0, 'first' => qa_now(), 'refs' => []];
        $row['count']++; $row['last'] = qa_now();
        if ($ref !== '') { $row['refs'][$ref] = ($row['refs'][$ref] ?? 0) + 1; arsort($row['refs']); $row['refs'] = array_slice($row['refs'], 0, 5, true); }
        $all[$n] = $row;
        if (count($all) > 500) { uasort($all, fn($a, $b) => strcmp($b['last'], $a['last'])); $all = array_slice($all, 0, 500, true); }
        return $all;
    });
}

// ---------------------------------------------------------------------------
// Site audit (Admin → SEO → Audit): reads the built pages, nothing is fetched from outside
// ---------------------------------------------------------------------------
function seo_link_ok(string $href): bool {
    $p = (string)parse_url($href, PHP_URL_PATH);
    if ($p === '' || $p === '/') return true;
    $p = rawurldecode($p);
    if (preg_match('#^/(blog/[a-z0-9-]+|blog-img/|api/|admin|sitemap(-blog|_index)?\.xml|robots\.txt|llms\.txt|live-screen|cart|\.well-known/)#', $p)) return true;
    $f = QA_ROOT . $p;
    if (is_file($f) || is_file(rtrim($f, '/') . '.html')) return true;
    return seo_find_redirect($p) !== null;
}

function seo_audit(): array {
    $ov = seo_overrides();
    $pages = []; $titles = []; $descs = []; $broken = []; $noAlt = [];
    foreach (seo_pages() as $slug => $file) {
        $html = seo_page_html($slug, $file);
        $e = seo_effective(seo_defaults($html), $ov[$slug] ?? []);
        $main = ($i = strpos($html, '<main')) !== false ? substr($html, $i) : $html;
        $main = ($j = strpos($main, '</main>')) !== false ? substr($main, 0, $j) : $main;
        preg_match_all('#<h1\b#i', $main, $h1);
        $issues = [];
        $tl = mb_strlen($e['title']); $dl = mb_strlen($e['description']);
        if ($tl < 30 || $tl > 62) $issues[] = "Title is $tl characters";
        if ($dl < 110 || $dl > 165) $issues[] = "Description is $dl characters";
        if (count($h1[0]) !== 1) $issues[] = count($h1[0]) . ' H1 headings';
        $words = seo_word_count($html);
        if ($words < 300 && !$e['noindex']) $issues[] = "Only $words words (aim for 300+)";
        if ($e['noindex']) $issues[] = 'Hidden from Google';
        if ($e['canonical'] !== '' && rtrim($e['canonical'], '/') !== rtrim(seo_url($slug), '/')) $issues[] = 'Canonical points to another page';
        preg_match_all('#<img\b[^>]*>#i', $main, $imgs);
        foreach ($imgs[0] as $t) if (!preg_match('/\balt="/', $t) && !preg_match('/\baria-hidden="true"|\brole="presentation"/', $t)) {
            $noAlt[] = ['page' => $slug, 'src' => seo_attr($t, '/\bsrc="([^"]*)"/')];
        }
        preg_match_all('#<a\b[^>]*href="(/[^"]*)"#i', $html, $links);
        foreach (array_unique($links[1]) as $href) if (!str_starts_with($href, '//') && !seo_link_ok($href)) $broken[] = ['page' => $slug, 'href' => $href];
        $titles[mb_strtolower($e['title'])][] = $slug; $descs[mb_strtolower($e['description'])][] = $slug;
        $pages[$slug] = ['title' => $e['title'], 'issues' => $issues, 'words' => $words, 'noindex' => (bool)$e['noindex']];
    }
    $dupT = array_values(array_filter($titles, fn($l) => count($l) > 1));
    $dupD = array_values(array_filter($descs, fn($l) => count($l) > 1));
    return ['pages' => $pages, 'broken' => $broken, 'noAlt' => $noAlt, 'dupTitles' => $dupT, 'dupDescs' => $dupD];
}

/** On-page SEO checks for the admin. Each: [label, ok, detail]. */
function seo_checks(string $html, array $e): array {
    $main = ($i = strpos($html, '<main')) !== false ? substr($html, $i) : $html;
    $main = ($j = strpos($main, '</main>')) !== false ? substr($main, 0, $j) : $main;
    $text = trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('#<(script|style|svg)\b.*?</\1>#s', ' ', $main))));
    $words = seo_word_count($html);
    preg_match_all('#<h1\b#i', $main, $h1); $h1 = count($h1[0]);
    preg_match_all('#<img\b[^>]*>#i', $main, $imgs);
    $noAlt = 0; foreach ($imgs[0] as $t) if (!preg_match('/\balt="[^"]+"/', $t)) $noAlt++;
    preg_match_all('#<a\b[^>]*href="(/[^"]*|https?://(www\.)?qalbeabbas\.com[^"]*)"#i', $main, $links);
    $tl = mb_strlen($e['title']); $dl = mb_strlen($e['description']);
    $kw = mb_strtolower(trim($e['keyword']));
    $c = [
        ['Title length', $tl >= 30 && $tl <= 62, "$tl characters (aim for 50–60)"],
        ['Meta description length', $dl >= 110 && $dl <= 165, "$dl characters (aim for 140–160)"],
        ['One main heading (H1)', $h1 === 1, $h1 . ' found'],
        ['Enough text on the page', $words >= 300, number_format($words) . ' words (aim for 300+)'],
        ['All images have alt text', $noAlt === 0, $noAlt ? "$noAlt image" . ($noAlt > 1 ? 's' : '') . ' without alt text' : count($imgs[0]) . ' images checked'],
        ['Links to other pages', count($links[0]) >= 3, count($links[0]) . ' internal links'],
        ['Share image set', $e['ogImage'] !== '', $e['ogImage'] !== '' ? 'Used when the page is shared' : 'No image for social shares'],
        ['Shown in Google', !$e['noindex'], $e['noindex'] ? 'Hidden (noindex)' : 'Indexable'],
    ];
    if ($kw !== '') {
        $c[] = ['Focus keyword in title', str_contains(mb_strtolower($e['title']), $kw), '“' . $e['keyword'] . '”'];
        $c[] = ['Focus keyword in description', str_contains(mb_strtolower($e['description']), $kw), ''];
        $c[] = ['Focus keyword in page text', str_contains(mb_strtolower($text), $kw), ''];
    }
    return $c;
}

function seo_score(array $checks): int {
    return $checks ? (int)round(100 * count(array_filter($checks, fn($c) => $c[1])) / count($checks)) : 0;
}


// ---------------------------------------------------------------------------
// Page HTML as visitors get it (with content edits), plain text and headings
// ---------------------------------------------------------------------------
// ---------------------------------------------------------------------------
// Image alt text (Admin → SEO → Image alt text). Saved per page, because the same image
// file often has a different, page-specific alt text. Stored as
// ['amazon-fba' => ['/assets/img/x.webp' => ['alt' => '…', 'at' => '…']], …].
// ---------------------------------------------------------------------------
function seo_alts(): array { return qa_read('seo-alts'); }

/** The image's path without ?v=… so it still matches after a rebuild. */
function seo_img_key(string $src): string {
    $p = (string)parse_url(html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'), PHP_URL_PATH);
    return $p === '' ? '' : '/' . ltrim($p, '/');
}

/** Put the picture and alt text saved in the admin on this page's images.
    Entry: ['alt' => '…'] and/or ['src' => '/path.webp', 'w' => 1200, 'h' => 800]. */
function seo_alt_apply(string $html, string $slug, ?array $alts = null): string {
    $alts = $alts ?? (seo_alts()[$slug] ?? []);
    if (!$alts) return $html;
    $e = fn(string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $set = function (string $t, string $name, ?string $val) {
        $re = '/\s' . $name . '="[^"]*"/';
        if ($val === null) return (string)preg_replace($re, '', $t);
        $a = ' ' . $name . '="' . $val . '"';
        return preg_match($re, $t) ? (string)preg_replace_callback($re, fn() => $a, $t, 1) : substr($t, 0, 4) . $a . substr($t, 4);
    };
    return (string)preg_replace_callback('#<img\b[^>]*>#i', function (array $m) use ($alts, $e, $set) {
        $t = $m[0];
        $k = seo_img_key(seo_attr($t, '/\bsrc="([^"]*)"/'));
        if ($k === '' || !isset($alts[$k])) return $t;
        $x = $alts[$k];
        if (!empty($x['src'])) {
            $t = $set($t, 'src', $e((string)$x['src']));
            $t = $set($t, 'srcset', null); $t = $set($t, 'sizes', null);
            if (!empty($x['w']) && !empty($x['h'])) { $t = $set($t, 'width', (string)(int)$x['w']); $t = $set($t, 'height', (string)(int)$x['h']); }
        }
        if (array_key_exists('alt', $x)) {
            $t = $set($t, 'alt', $e((string)$x['alt']));
            if (preg_match('/\stitle="/', $t)) $t = $set($t, 'title', trim((string)$x['alt']) !== '' ? $e((string)$x['alt']) : null);
        }
        return $t;
    }, $html);
}

/** The images in a page's main part, one row per file, with the alt text as built. */
function seo_page_images(string $slug, ?string $file = null): array {
    $out = [];
    preg_match_all('#<img\b[^>]*>#i', seo_main(seo_page_html($slug, $file, false)), $m);
    foreach ($m[0] as $t) {
        $src = seo_attr($t, '/\bsrc="([^"]*)"/');
        $k = seo_img_key($src);
        if ($k === '' || isset($out[$k])) { if (isset($out[$k])) $out[$k]['count']++; continue; }
        $has = (bool)preg_match('/\balt="([^"]*)"/', $t, $am);
        $out[$k] = ['key' => $k, 'src' => html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    'alt' => $has ? html_entity_decode($am[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : null, 'count' => 1];
    }
    return $out;
}

/** descriptive | decorative (alt="") | missing (no alt at all). */
function seo_alt_state(?string $alt): string {
    return $alt === null ? 'missing' : (trim($alt) === '' ? 'decorative' : 'descriptive');
}

function seo_page_html(string $slug, ?string $file = null, bool $alts = true): string {
    $file = $file ?? (seo_pages()[$slug] ?? '');
    $html = $file !== '' ? (string)@file_get_contents($file) : '';
    // Parts the server fills in when the page is served (api/page.php), so checks and word counts match what visitors see.
    if ($slug === 'free-tools' && str_contains($html, '<!-- FREE-TOOLS -->')) {
        try { require_once __DIR__ . '/_freetools.php'; $html = str_replace('<!-- FREE-TOOLS -->', ft_render(), $html); } catch (Throwable $e) { /* as built */ }
    }
    if ($slug === 'sitemap' && str_contains($html, '<!-- SITEMAP -->')) {
        try { $html = str_replace('<!-- SITEMAP -->', seo_html_sitemap(), $html); } catch (Throwable $e) { /* as built */ }
    }
    try { $html = pc_apply($html, $slug); } catch (Throwable $e) { /* as built */ }
    if ($alts) { try { $html = seo_alt_apply($html, $slug); } catch (Throwable $e) { /* as built */ } }
    return $html;
}

function seo_main(string $html): string {
    $main = ($i = strpos($html, '<main')) !== false ? substr($html, $i) : $html;
    return ($j = strpos($main, '</main>')) !== false ? substr($main, 0, $j) : $main;
}

function seo_plain(string $fragment): string {
    $t = preg_replace('#<(script|style|svg|template)\b.*?</\1>#s', ' ', $fragment);
    return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $t)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

/** Words visitors read in the page's main area (menus, footer, scripts and icons not counted). */
function seo_word_count(string $html): int {
    $t = seo_plain(seo_main($html));
    return $t === '' ? 0 : count(preg_split('/\s+/u', $t));
}

/** Word count band for the admin: [badge colour, label]. 300+ is the usual floor for a service page. */
function seo_words_band(int $w): array {
    return $w >= 600 ? ['green', 'Good'] : ($w >= 300 ? ['amber', 'OK'] : ['red', 'Thin']);
}

function seo_headings(string $html, string $level): array {
    preg_match_all('#<' . $level . '\b[^>]*>(.*?)</' . $level . '>#s', seo_main($html), $m);
    return array_values(array_filter(array_map('seo_plain', $m[1])));
}

// ---------------------------------------------------------------------------
// Change log and SEO score history (Admin → SEO → Analytics: your progress)
// ---------------------------------------------------------------------------
function seo_log(string $page, string $what): void {
    qa_update('seo-log', function (array $all) use ($page, $what) {
        $all[] = ['at' => qa_now(), 'page' => $page, 'what' => $what];
        return array_slice($all, -300);
    });
}

/** Today's SEO scores for every page (our own checks), saved once a day; $force re-saves today. */
function seo_snapshot(bool $force = false): void {
    $today = gmdate('Y-m-d');
    $hist = qa_read('seo-history');
    if (!$force && isset($hist[$today])) return;
    $ov = seo_overrides(); $scores = [];
    foreach (seo_pages() as $slug => $file) {
        $html = seo_page_html($slug, $file);
        $e = seo_effective(seo_defaults($html), $ov[$slug] ?? []);
        $scores[$slug] = seo_score(seo_checks($html, $e));
    }
    $au = seo_audit();
    $row = ['avg' => $scores ? (int)round(array_sum($scores) / count($scores)) : 0, 'pages' => $scores,
        'issues' => count(array_filter($au['pages'], fn($p) => $p['issues'])), 'broken' => count($au['broken']), 'noAlt' => count($au['noAlt']),
        'keywords' => count(array_filter($ov, fn($o) => trim((string)($o['keyword'] ?? '')) !== ''))];
    qa_update('seo-history', function (array $all) use ($today, $row) {
        $all[$today] = $row;
        ksort($all);
        return array_slice($all, -400, null, true);
    });
}

// ---------------------------------------------------------------------------
// Keywords: usage on a page, ideas from the page's own words, Search Console tips
// ---------------------------------------------------------------------------
function seo_kw_list(array $e): array {
    $list = [];
    if (trim($e['keyword']) !== '') $list[] = trim($e['keyword']);
    foreach (preg_split('/\s*,\s*/', (string)$e['keywords2']) as $k) if (trim($k) !== '') $list[] = trim($k);
    return array_values(array_unique($list));
}

/** Where each keyword appears: title, description, H1, H2s, URL and how often in the text. */
function seo_keyword_usage(string $html, array $e, string $slug): array {
    $text = mb_strtolower(seo_plain(seo_main($html)));
    $words = max(1, count(preg_split('/\s+/', $text)));
    $h1 = mb_strtolower(implode(' ', seo_headings($html, 'h1')));
    $h2 = mb_strtolower(implode(' | ', array_merge(seo_headings($html, 'h2'), seo_headings($html, 'h3'))));
    $out = [];
    foreach (seo_kw_list($e) as $i => $k) {
        $kl = mb_strtolower($k);
        $n = substr_count($text, $kl);
        $out[] = ['kw' => $k, 'main' => $i === 0 && trim($e['keyword']) !== '', 'title' => str_contains(mb_strtolower($e['title']), $kl), 'desc' => str_contains(mb_strtolower($e['description']), $kl),
            'h1' => str_contains($h1, $kl), 'h2' => str_contains($h2, $kl), 'url' => str_contains(str_replace('-', ' ', $slug), $kl),
            'count' => $n, 'density' => round($n * count(preg_split('/\s+/', $kl)) / $words * 100, 1)];
    }
    return $out;
}

const SEO_STOP = ['a', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'for', 'from', 'how', 'in', 'is', 'it', 'of', 'on', 'or', 'our', 'the', 'to', 'we', 'with', 'you', 'your', 'what', 'who', 'why', 'that', 'this', 'into', 'every', 'can', 'will', 'all', 'get', 'more', 'than', 'up', 'us', 'per', 'do', 'does', 'not', 'no', 'yes', 'its', 'their', 'them', 'they', 'then', 'when', 'where', 'which', 'about', 'over', 'out', 'if', 'so', 'one', 'also', '&', '+', 'should', 'sure', 'works', 'working', 'send', 'talk', 'let', 'need', 'message', 'steps', 'three', 'two', 'important', 'information', 'here', 'now', 'see', 'read', 'find', 'just', 'like', 'want', 'make', 'my', 'me', 'i', 'have', 'has', 'was', 'were', 'been', 'being', 'say', 'said', 'ask', 'asked', 'questions', 'question', 'frequently', 'ready', 'related', 'other', 'some', 'any', 'each', 'most', 'many', 'much', 'very', 'well'];

/**
 * Keyword ideas from the page itself: 2–4 word phrases from the title, H1 and H2s,
 * scored by how often they appear in the page text. No search volumes (not available
 * without Google Ads); real demand shows up under "From Google" once Search Console is connected.
 */
function seo_keyword_ideas(string $html, array $e, int $max = 8): array {
    $text = ' ' . mb_strtolower(seo_plain(seo_main($html))) . ' ';
    $sources = array_merge([$e['title']], seo_headings($html, 'h1'), seo_headings($html, 'h2'));
    $cand = [];
    foreach ($sources as $si => $src) {
        $w = preg_split('/[^\p{L}\p{N}&+]+/u', mb_strtolower($src), -1, PREG_SPLIT_NO_EMPTY);
        $n = count($w);
        for ($len = 2; $len <= 4; $len++) for ($i = 0; $i + $len <= $n; $i++) {
            $g = array_slice($w, $i, $len);
            if (in_array($g[0], SEO_STOP, true) || in_array($g[$len - 1], SEO_STOP, true)) continue;
            if (count(array_filter($g, fn($x) => !in_array($x, SEO_STOP, true) && mb_strlen($x) > 2)) < 2) continue;
            if (count(array_filter($g, fn($x) => in_array($x, SEO_STOP, true))) > 1) continue;
            $ph = implode(' ', $g);
            if (str_contains($ph, 'qalb') || str_contains($ph, 'abbas')) continue;
            $hits = substr_count($text, ' ' . $ph . ' ') + substr_count($text, ' ' . $ph . 's ');
            if ($hits < ($si === 0 ? 1 : 2)) continue;
            $score = $hits * (1 + 0.35 * ($len - 2)) + ($si === 0 ? 2 : 0) + ($si === 1 ? 1.5 : 0);
            $cand[$ph] = max($cand[$ph] ?? 0, $score);
        }
    }
    arsort($cand);
    // Drop phrases that are part of a better one already chosen.
    $out = [];
    foreach ($cand as $ph => $sc) {
        foreach ($out as $o) if (str_contains($o['kw'], $ph) || str_contains($ph, $o['kw'])) continue 2;
        $out[] = ['kw' => $ph, 'score' => round($sc, 1), 'hits' => substr_count($text, ' ' . $ph)];
        if (count($out) >= $max) break;
    }
    return $out;
}

/** The page slug a Search Console URL belongs to ('' if not one of the pages). */
function seo_slug_of(string $url): string {
    $p = parse_url($url, PHP_URL_PATH) ?: '/';
    $p = trim($p, '/');
    if ($p === '') return 'index';
    return preg_match('/^[a-z0-9-]+$/', $p) && isset(seo_pages()[$p]) ? $p : '';
}

/**
 * Recommendations from real Search Console rows (query + page):
 *  - quick wins: position 4–20 with impressions → work them into the page;
 *  - low click rate: on page 1 but few clicks → better title/description;
 *  - not targeted yet: searches a page shows for that are not its keywords and not in its text.
 */
function seo_gsc_recommendations(array $qp, array $ov): array {
    $expected = fn(float $pos) => $pos <= 1.5 ? .25 : ($pos <= 3 ? .12 : ($pos <= 5 ? .06 : ($pos <= 10 ? .025 : .01)));
    $text = [];
    $out = ['quick' => [], 'ctr' => [], 'new' => []];
    foreach ($qp as $r) {
        $slug = seo_slug_of($r['page']);
        if ($slug === '' || $r['impressions'] < 5) continue;
        $o = $ov[$slug] ?? [];
        $mine = array_map('mb_strtolower', seo_kw_list(['keyword' => (string)($o['keyword'] ?? ''), 'keywords2' => (string)($o['keywords2'] ?? '')]));
        $q = mb_strtolower($r['query']);
        $row = $r + ['slug' => $slug, 'targeted' => in_array($q, $mine, true)];
        if ($r['position'] > 3.5 && $r['position'] <= 20) $out['quick'][] = $row;
        if ($r['position'] <= 10 && $r['impressions'] >= 20 && $r['ctr'] < $expected($r['position']) * .6) $out['ctr'][] = $row;
        if (!$row['targeted']) {
            $text[$slug] = $text[$slug] ?? ' ' . mb_strtolower(seo_plain(seo_main(seo_page_html($slug)))) . ' ';
            $words = array_filter(preg_split('/[^\p{L}\p{N}]+/u', $q, -1, PREG_SPLIT_NO_EMPTY), fn($w) => !in_array($w, SEO_STOP, true));
            $missing = array_filter($words, fn($w) => !preg_match('/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '/u', $text[$slug]));
            if (!str_contains($text[$slug], $q) && $missing) $out['new'][] = $row + ['missing' => array_values($missing)];
        }
    }
    $by = fn(array $a, string $k) => (usort($a, fn($x, $y) => $y[$k] <=> $x[$k]) ? array_slice($a, 0, 15) : $a);
    return ['quick' => $by($out['quick'], 'impressions'), 'ctr' => $by($out['ctr'], 'impressions'), 'new' => $by($out['new'], 'impressions')];
}

// ---------------------------------------------------------------------------
// Sitemaps: which pages are listed, the visitor sitemap page (/sitemap)
// ---------------------------------------------------------------------------
const SEO_LEGAL = ['privacy', 'terms', 'disclaimer'];

/** Every page with whether it is in a sitemap and why: slug => [in, where, reason, lastmod]. */
function seo_sitemap_status(): array {
    $ov = seo_overrides(); $pc = pc_all();
    $built = (string)@file_get_contents(QA_ROOT . '/sitemap.xml');
    $blogPages = json_decode((string)@file_get_contents(QA_ROOT . '/api/_blog-pages.json'), true) ?: [];
    $blogUrls = array_column(is_array($blogPages) ? $blogPages : [], 'date', 'url');
    $out = [];
    foreach (seo_pages() as $slug => $file) {
        $url = seo_url($slug);
        $html = (string)@file_get_contents($file);
        $e = seo_effective(seo_defaults($html), $ov[$slug] ?? []);
        $date = preg_match('#<loc>' . preg_quote($url, '#') . '</loc><lastmod>([0-9-]{10})#', $built, $m) ? $m[1] : ($blogUrls[$url] ?? gmdate('Y-m-d', (int)@filemtime($file)));
        foreach ([$ov[$slug]['updatedAt'] ?? '', $pc[$slug]['updatedAt'] ?? ''] as $t) if ($t !== '' && substr((string)$t, 0, 10) > $date) $date = substr((string)$t, 0, 10);
        $elsewhere = $e['canonical'] !== '' && rtrim($e['canonical'], '/') !== rtrim($url, '/');
        if ($e['noindex']) $row = [false, '', 'Hidden from Google (noindex)'];
        elseif ($elsewhere) $row = [false, '', 'Canonical points to another page'];
        elseif (isset($blogUrls[$url])) $row = [true, 'sitemap-blog.xml', 'Guide / article'];
        else $row = [true, 'sitemap.xml', ''];
        $out[$slug] = ['in' => $row[0], 'where' => $row[1], 'reason' => $row[2], 'lastmod' => $date, 'title' => $e['title'], 'priority' => preg_match('#<loc>' . preg_quote($url, '#') . '</loc><lastmod>[0-9-]{10}</lastmod><priority>([0-9.]+)#', $built, $pm) ? $pm[1] : '0.5'];
    }
    return $out;
}

/** The list on /sitemap: grouped pages plus blog posts. */
function seo_html_sitemap(): string {
    $groups = [
        'Company' => ['index', 'about', 'team', 'services', 'contact', 'book-consultation', 'free-tools'],
        'E-commerce & marketplaces' => ['ecommerce-services', 'amazon-fba', 'ebay', 'etsy', 'walmart', 'tiktok-shop', 'shopify-development', 'aliexpress'],
        'Product sourcing' => ['product-sourcing', 'china-sourcing', 'pakistan-sourcing', 'turkey-sourcing'],
        'Company formation, tax & trademarks' => ['company-formation', 'uk-ltd-formation', 'us-llc-formation', 'uae-company-formation', 'malta-company-formation', 'pakistan-company-formation', 'taxation', 'tax-filing', 'pakistan-tax-filing', 'trademark-registration'],
        'Marketing' => ['marketing-services', 'digital-marketing', 'social-media-marketing', 'seo', 'email-marketing', 'influencer-marketing', 'affiliate-marketing'],
        'Automation & development' => ['ai-automation', 'whatsapp-automation', 'instagram-automation', 'facebook-automation', 'tiktok-automation', 'web-development', 'website-development', 'app-development', 'crm-development'],
        'Education, trading & property' => ['university', 'education-consultancy', 'stock-exchange', 'stock-exchange-join', 'candlestick-patterns', 'live', 'real-estate'],
        'Guides & blog' => ['blog', 'beginners-guide'],
    ];
    $st = seo_sitemap_status();
    $a = fn(string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $name = function (string $slug, string $title) {
        if ($slug === 'index') return 'Home';
        $t = trim(preg_split('/\s+[|–—]\s+/u', $title)[0]);
        $t = trim(preg_split('/:\s/u', $t)[0]);
        return $t !== '' ? $t : ucwords(str_replace('-', ' ', $slug));
    };
    $used = [];
    $show = fn(string $s) => isset($st[$s]) && ($st[$s]['in'] || in_array($s, SEO_LEGAL, true));
    foreach ($st as $s => $r) if (str_starts_with($s, 'blog-') && $r['in']) $groups['Guides & blog'][] = $s;
    $html = '<div class="smap">';
    $card = function (string $title, array $items) use ($a) {
        if (!$items) return '';
        $o = '<section class="smap__group"><h2>' . $a($title) . '</h2><ul>';
        foreach ($items as [$href, $label]) $o .= '<li><a href="' . $a($href) . '">' . $a($label) . '</a></li>';
        return $o . '</ul></section>';
    };
    foreach ($groups as $g => $slugs) {
        $items = [];
        foreach ($slugs as $s) if ($show($s) && !isset($used[$s])) { $used[$s] = 1; $items[] = [$s === 'index' ? '/' : '/' . $s, $name($s, $st[$s]['title'])]; }
        if ($g === 'Guides & blog') {
            try {
                require_once __DIR__ . '/_blog.php';
                foreach (blog_posts() as $p) if (blog_is_live($p) && empty($p['noindex'])) $items[] = [parse_url(blog_url($p), PHP_URL_PATH) ?: '/blog', (string)$p['title']];
            } catch (Throwable $e) { /* pages only */ }
        }
        $html .= $card($g, $items);
    }
    // Anything new that is not in a group yet still shows up.
    $more = [];
    foreach ($st as $s => $r) if (!isset($used[$s]) && $r['in'] && $s !== 'sitemap' && !in_array($s, SEO_LEGAL, true)) $more[] = ['/' . $s, $name($s, $r['title'])];
    $html .= $card('More pages', $more);
    $legal = [];
    foreach (SEO_LEGAL as $s) if (isset($st[$s])) $legal[] = ['/' . $s, $name($s, $st[$s]['title'])];
    $html .= $card('Legal', $legal);
    return $html . '</div><p class="smap__xml">For search engines: <a href="/sitemap.xml">sitemap.xml</a> · <a href="/sitemap-blog.xml">sitemap-blog.xml</a> · <a href="/sitemap_index.xml">sitemap_index.xml</a></p>';
}
