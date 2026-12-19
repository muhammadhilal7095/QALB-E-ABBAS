<?php
/* Missing pages (ErrorDocument 404 in .htaccess).
   1. A redirect saved in Admin → SEO → Redirects for this address? Send the visitor there (301/302).
   2. Otherwise remember the address in the 404 log (Admin → SEO → 404 errors) and show the 404 page.
   If anything goes wrong, the normal 404 page is still shown. */
declare(strict_types=1);

$uri = (string)($_SERVER['REDIRECT_URL'] ?? $_SERVER['REQUEST_URI'] ?? '/');
try {
    require_once __DIR__ . '/_seo.php';
    $r = seo_find_redirect($uri);
    if ($r) seo_do_redirect($r);
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    // Don't log the website's own private folders or obvious attack probes.
    $p = seo_norm_path($uri);
    if (!preg_match('#^/(api/_|admin|\.)|\.(php\d?|env|ini|sql|bak|git)$|wp-(admin|login|content|includes)|xmlrpc#i', $p) && $ua !== '') {
        seo_log_404($uri, (string)($_SERVER['HTTP_REFERER'] ?? ''));
    }
} catch (Throwable $e) { /* show the 404 page */ }

http_response_code(404);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
readfile(dirname(__DIR__) . '/404.html');
