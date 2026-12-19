<?php
/* Serves a website page (/services → services.html) with any SEO changes saved in
   Admin → SEO → Page SEO applied to its <head>. If anything goes wrong, the page is
   sent exactly as built, so the website never breaks because of SEO settings. */
declare(strict_types=1);

$slug = (string)($_GET['p'] ?? 'index');
// A redirect saved in Admin → SEO → Redirects also works for pages that still exist.
try {
    require_once __DIR__ . '/_seo.php';
    $r = seo_find_redirect($slug === 'index' ? '/' : '/' . $slug);
    if ($r) seo_do_redirect($r);
} catch (Throwable $e) { /* serve the page */ }
if (!preg_match('/^[a-z0-9-]+$/', $slug)) $slug = '404';
$file = dirname(__DIR__) . '/' . $slug . '.html';
if (!is_file($file)) { http_response_code(404); $file = dirname(__DIR__) . '/404.html'; $slug = '404'; }

header('Cache-Control: no-cache');
header('Vary: Accept');
// Tell AI assistants and crawlers where the site summary and page list are.
header('Link: </llms.txt>; rel="describedby"; type="text/plain", </sitemap.xml>; rel="sitemap"; type="application/xml"', false);
$html = (string)file_get_contents($file);
// Free tools page: the prompts and tools added in Admin → Free tools.
if ($slug === 'free-tools') {
    try {
        require_once __DIR__ . '/_freetools.php';
        $html = str_replace('<!-- FREE-TOOLS -->', ft_render(), $html);
    } catch (Throwable $e) {
        $html = str_replace('<!-- FREE-TOOLS -->', '<p class="ft-empty">The list could not be loaded just now. Please refresh the page.</p>', $html);
    }
}
// Visitor sitemap (/sitemap): every public page, grouped.
if ($slug === 'sitemap') {
    try { require_once __DIR__ . '/_seo.php'; $html = str_replace('<!-- SITEMAP -->', seo_html_sitemap(), $html); }
    catch (Throwable $e) { $html = str_replace('<!-- SITEMAP -->', '<p><a href="/sitemap.xml">sitemap.xml</a></p>', $html); }
}
// Text edits and added sections from Admin → SEO → page → Content.
try {
    require_once __DIR__ . '/_content.php';
    $html = pc_apply($html, $slug);
} catch (Throwable $e) { /* serve the page as built */ }
// Image alt text from Admin → SEO → Image alt text.
try { require_once __DIR__ . '/_seo.php'; $html = seo_alt_apply($html, $slug); } catch (Throwable $e) { /* serve the page as built */ }
try {
    require_once __DIR__ . '/_seo.php';
    $o = seo_overrides()[$slug] ?? [];
    if ($o) $html = seo_apply($html, $o);
    $html = seo_global_head($html);   // verification tags + analytics IDs from Admin → SEO → General
} catch (Throwable $e) {
    // Serve the page unchanged.
}

// AI assistants that ask for Markdown ("Accept: text/markdown") get the page as plain Markdown.
$accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
if (preg_match('#(^|,)\s*text/(markdown|x-markdown)\b#', $accept)) {
    try {
        require_once __DIR__ . '/_markdown.php';
        $url = 'https://www.qalbeabbas.com/' . ($slug === 'index' ? '' : $slug);
        header('Content-Type: text/markdown; charset=utf-8');
        echo qa_page_markdown($html, $url);
        exit;
    } catch (Throwable $e) {
        // Fall back to the normal page.
    }
}

// The footer is drawn by JavaScript; these plain links let crawlers that don't run
// JavaScript find the About, Contact and legal pages. The script replaces them.
$footerLinks = [['About us', '/about'], ['Our team', '/team'], ['Contact', '/contact'], ['Services', '/services'], ['Blog', '/blog'], ['Free tools', '/free-tools'],
    ['Privacy Policy', '/privacy'], ['Terms and Conditions', '/terms'], ['Disclaimer', '/disclaimer'], ['Sitemap', '/sitemap']];
$nav = '<nav class="sr-only" aria-label="Site links"><ul>';
foreach ($footerLinks as [$t, $h]) $nav .= '<li><a href="' . $h . '">' . $t . '</a></li>';
$nav .= '</ul></nav>';
$html = str_replace('<div id="footer-mount"></div>', '<div id="footer-mount">' . $nav . '</div>', $html);

header('Content-Type: text/html; charset=utf-8');
echo $html;
