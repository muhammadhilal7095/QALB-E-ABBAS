<?php
/* GET /robots.txt: the built robots.txt plus any extra rules added in Admin → SEO → Robots & sitemap. */
declare(strict_types=1);
try {
    require_once __DIR__ . '/_seo.php';
    $txt = robots_preview();
} catch (Throwable $e) { $txt = (string)@file_get_contents(dirname(__DIR__) . '/robots.txt'); }
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: max-age=300');
echo $txt;
