<?php
/* Turns a website page into plain Markdown for AI assistants that ask for it
   (request header "Accept: text/markdown"). Only the page's main content is kept. */
declare(strict_types=1);

function qa_page_markdown(string $html, string $url): string
{
    $title = preg_match('#<title>(.*?)</title>#is', $html, $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    $desc = preg_match('#<meta\s+name="description"\s+content="([^"]*)"#i', $html, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    $body = preg_match('#<main\b[^>]*>(.*)</main>#is', $html, $m) ? $m[1] : (preg_match('#<body\b[^>]*>(.*)</body>#is', $html, $m) ? $m[1] : $html);

    // Drop parts that are not reading content.
    $body = (string)preg_replace('#<(script|style|svg|noscript|template|dialog|form|button|select|video|iframe)\b.*?</\1>#is', '', $body);
    $body = (string)preg_replace('#<!--.*?-->#s', '', $body);
    $body = (string)preg_replace('#<[^>]+\bhidden\b[^>]*>.*?</(?:div|p|span|section)>#is', '', $body);

    $abs = function (string $href) use ($url): string {
        $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match('#^(https?:|mailto:|tel:)#i', $href)) return $href;
        if ($href === '' || $href[0] === '#') return '';
        $base = preg_replace('#^(https?://[^/]+).*$#', '$1', $url);
        return $base . '/' . ltrim($href, '/');
    };
    $text = fn(string $s): string => trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

    // Inline pieces shown side by side (badges, small notes) need a space between them.
    $body = (string)preg_replace('#</(span|small|em|i|label|time|mark)>#i', '$0 ', $body);
    $body = (string)preg_replace_callback('#<img\b[^>]*\balt="([^"]+)"[^>]*>#i', fn($m) => ' ' . $m[1] . ' ', $body);
    $body = (string)preg_replace_callback('#<a\b[^>]*\bhref="([^"]*)"[^>]*>(.*?)</a>#is', function ($m) use ($abs, $text) {
        $t = $text($m[2]); $h = $abs($m[1]);
        if ($t === '') return '';
        return $h === '' ? $t . ' ' : '[' . str_replace(['[', ']'], '', $t) . '](' . $h . ') ';
    }, $body);
    $body = (string)preg_replace_callback('#<h([1-6])\b[^>]*>(.*?)</h\1>#is', fn($m) => "\n\n" . str_repeat('#', (int)$m[1]) . ' ' . $text($m[2]) . "\n\n", $body);
    $body = (string)preg_replace_callback('#<(strong|b)\b[^>]*>(.*?)</\1>#is', fn($m) => ($t = $text($m[2])) === '' ? '' : '**' . $t . '** ', $body);
    $body = (string)preg_replace('#<li\b[^>]*>#i', "\n- ", $body);
    $body = (string)preg_replace('#<(br|hr)\b[^>]*>#i', "\n", $body);
    $body = (string)preg_replace('#</?(p|div|section|article|ul|ol|table|tr|header|footer|aside|nav|blockquote|figure|figcaption|dl|dt|dd)\b[^>]*>#i', "\n\n", $body);
    $body = (string)preg_replace('#</?(td|th)\b[^>]*>#i', ' | ', $body);
    $body = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');

    $lines = [];
    foreach (preg_split('/\n/', $body) ?: [] as $l) {
        $l = trim((string)preg_replace('/[ \t\x{00A0}]+/u', ' ', $l));
        $l = (string)preg_replace('/\s+([.,;:!?)])/', '$1', $l);
        if ($l === '- ' || $l === '-' || $l === '|') continue;
        $lines[] = $l;
    }
    $md = trim((string)preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));

    $head = '# ' . $title . "\n\n" . ($desc !== '' ? '> ' . $desc . "\n\n" : '') . 'Source: ' . $url . "\n\n";
    // The page's own H1 repeats the title, so start after it when it is first.
    return $head . $md . "\n\n---\nQalb-E-Abbas · contact@qalbeabbas.com · Manchester, United Kingdom · More pages: https://www.qalbeabbas.com/llms.txt\n";
}
