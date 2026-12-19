<?php
/* GET /sitemap.xml — the built sitemap, kept in step with the admin:
   - pages hidden from Google (or whose canonical points elsewhere) in Admin → SEO are left out;
   - pages that are hidden by default but shown again in the admin are added;
   - <lastmod> moves forward when a page's SEO or content is changed in the admin. */
declare(strict_types=1);
$xml = (string)@file_get_contents(dirname(__DIR__) . '/sitemap.xml');
try {
    require_once __DIR__ . '/_seo.php';
    $st = seo_sitemap_status();
    foreach ($st as $slug => $r) {
        $url = seo_url((string)$slug);
        $loc = preg_quote($url, '#');
        $listed = (bool)preg_match('#<loc>' . $loc . '</loc>#', $xml);
        if ((!$r['in'] || $r['where'] !== 'sitemap.xml') && $listed) {
            $xml = preg_replace('#\s*<url>\s*<loc>' . $loc . '</loc>.*?</url>#s', '', $xml) ?? $xml;
        } elseif ($r['in'] && $r['where'] === 'sitemap.xml' && !$listed) {
            $xml = str_replace('</urlset>', '  <url><loc>' . htmlspecialchars($url, ENT_XML1) . '</loc><lastmod>' . $r['lastmod'] . '</lastmod><priority>0.5</priority></url>' . "\n</urlset>", $xml);
        } elseif ($listed) {
            $xml = preg_replace('#(<loc>' . $loc . '</loc><lastmod>)[0-9-]{10}#', '${1}' . $r['lastmod'], $xml, 1) ?? $xml;
        }
    }
} catch (Throwable $e) { /* serve as built */ }
header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=600');
echo $xml;
