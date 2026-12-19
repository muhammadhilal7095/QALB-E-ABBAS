<?php
/* GET /sitemap_index.xml — one address that lists both sitemaps (submit this one in Search Console). */
declare(strict_types=1);
require_once __DIR__ . '/_lib.php';
$last = function (string $xml): string {
    preg_match_all('#<lastmod>([0-9-]{10})#', $xml, $m);
    return $m[1] ? max($m[1]) : gmdate('Y-m-d');
};
$pages = ''; $blog = '';
try {
    ob_start(); include __DIR__ . '/sitemap.php'; $pages = (string)ob_get_clean();
    ob_start(); include __DIR__ . '/sitemap-blog.php'; $blog = (string)ob_get_clean();
} catch (Throwable $e) { while (ob_get_level()) ob_end_clean(); }
header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=600');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach (['sitemap.xml' => $pages, 'sitemap-blog.xml' => $blog] as $f => $x) echo '  <sitemap><loc>' . QA_SITE . '/' . $f . '</loc><lastmod>' . $last($x) . "</lastmod></sitemap>\n";
echo "</sitemapindex>\n";
