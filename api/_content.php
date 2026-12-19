<?php
/* ==========================================================================
   Page content edits (Admin → SEO → page → Content).

   - Text edits: headings, paragraphs and list items inside <main> can be rewritten.
     Each edit is keyed by a hash of the original text (+ which copy of it), so if the
     page file changes later, an edit whose text is gone simply stops applying.
   - Added sections: new blocks of content (heading + rich text) placed after any
     section of the page or at the end.
   Stored in qa-data/page-content.json. page.php applies them; if anything fails the
   page is served exactly as built.
   ========================================================================== */
declare(strict_types=1);
require_once __DIR__ . '/_lib.php';

const PC_INLINE = ['strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 'br' => [], 'a' => ['href', 'title', 'target', 'rel'],
    'span' => ['class'], 'small' => [], 'code' => [], 'sup' => [], 'sub' => [], 'mark' => [], 'abbr' => ['title']];

function pc_all(): array { return qa_read('page-content'); }
function pc_page(string $slug): array { return (pc_all()[$slug] ?? []) + ['texts' => [], 'sections' => []]; }

/** [start, end] of the inside of <main>, or null. */
function pc_main_range(string $html): ?array {
    $s = strpos($html, '<main'); if ($s === false) return null;
    $s = strpos($html, '>', $s); if ($s === false) return null;
    $e = strpos($html, '</main>', $s); if ($e === false) return null;
    return [$s + 1, $e];
}

/**
 * Walk the editable blocks of a page. $cb(array $block): ?string gets
 * [key, tag, inner, text, section, n] and may return new inner HTML. Returns the new html.
 */
function pc_scan(string $html, callable $cb): string {
    $r = pc_main_range($html); if (!$r) return $html;
    [$a, $b] = $r;
    $main = substr($html, $a, $b - $a);
    // Parts that are not page text: scripts, templates, SVG icons, hidden blocks.
    $skip = [];
    if (preg_match_all('#<(script|template|style|svg|noscript)\b.*?</\1>#s', $main, $m, PREG_OFFSET_CAPTURE)) foreach ($m[0] as [$t, $o]) $skip[] = [$o, $o + strlen($t)];
    $in = function (int $o) use ($skip) { foreach ($skip as [$x, $y]) if ($o >= $x && $o < $y) return true; return false; };
    $seen = []; $n = 0; $section = '';
    $out = preg_replace_callback('#<(h[1-4]|p|li|figcaption|blockquote|dt|dd)\b([^>]*)>(.*?)</\1>#s', function ($mm) use ($cb, $in, &$seen, &$n, &$section) {
        [$all, $tag, $attrs, $inner] = [$mm[0][0], strtolower($mm[1][0]), $mm[2][0], $mm[3][0]];
        if ($in($mm[0][1])) return $all;
        if (preg_match('/\bdata-[a-z-]+=|\bhidden\b|aria-hidden="true"/i', $attrs)) return $all;
        // Only blocks made of text and simple inline tags.
        if (preg_match_all('#<([a-z0-9]+)\b#i', $inner, $tags)) foreach ($tags[1] as $tg) if (!isset(PC_INLINE[strtolower($tg)])) return $all;
        $text = trim(html_entity_decode(preg_replace('/\s+/', ' ', strip_tags($inner)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (mb_strlen($text) < 2) return $all;
        if ($tag === 'h2' || $tag === 'h1') $section = $text;
        $h = substr(md5(trim($inner)), 0, 12);
        $seen[$h] = ($seen[$h] ?? 0) + 1;
        $key = $h . '-' . $seen[$h];
        $new = $cb(['key' => $key, 'tag' => $tag, 'inner' => trim($inner), 'text' => $text, 'section' => $section, 'n' => $n++]);
        if ($new === null) return $all;
        return '<' . $mm[1][0] . $attrs . '>' . $new . '</' . $mm[1][0] . '>';
    }, $main, -1, $cnt, PREG_OFFSET_CAPTURE);
    if ($out === null) return $html;
    return substr($html, 0, $a) . $out . substr($html, $b);
}

/** The editable blocks of a page (for the admin). */
function pc_blocks(string $html): array {
    $list = [];
    pc_scan($html, function (array $b) use (&$list) { $list[] = $b; return null; });
    return $list;
}

/** Top-level sections of <main> a new section can go after: [key => label]. */
function pc_anchors(string $html): array {
    $r = pc_main_range($html); if (!$r) return [];
    $main = substr($html, $r[0], $r[1] - $r[0]);
    $out = []; $depth = 0; $i = 0;
    preg_match_all('#<(/?)section\b([^>]*)>#i', $main, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($m as $t) {
        if ($t[1][0] === '/') { $depth--; continue; }
        if ($depth++ > 0) continue;
        $i++;
        $attrs = $t[2][0];
        if (preg_match('/\bhidden\b/', $attrs)) continue;
        $key = preg_match('/\bid="([^"]+)"/', $attrs, $x) ? 'id:' . $x[1] : (preg_match('/aria-labelledby="([^"]+)"/', $attrs, $x) ? 'lb:' . $x[1] : 'n:' . $i);
        // Label: the first heading after the opening tag.
        $label = preg_match('/aria-label="([^"]+)"/', $attrs, $al) ? html_entity_decode($al[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : null;
        $label = $label ?? (preg_match('#<h[1-3]\b[^>]*>(.*?)</h[1-3]>#s', substr($main, $t[0][1], 4000), $hh) ? trim(html_entity_decode(strip_tags($hh[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : 'Section ' . $i);
        $out[$key] = mb_strimwidth(preg_replace('/\s+/', ' ', $label), 0, 70, '…');
    }
    return $out;
}

/** Offset in $html just after the top-level section with $key, or null. */
function pc_anchor_offset(string $html, string $key): ?int {
    $r = pc_main_range($html); if (!$r) return null;
    $main = substr($html, $r[0], $r[1] - $r[0]);
    preg_match_all('#<(/?)section\b([^>]*)>#i', $main, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    $depth = 0; $i = 0; $open = false;
    foreach ($m as $t) {
        if ($t[1][0] === '/') { $depth--; if ($open && $depth === 0) return $r[0] + $t[0][1] + strlen($t[0][0]); continue; }
        if ($depth++ > 0) continue;
        $i++;
        $attrs = $t[2][0];
        $k = preg_match('/\bid="([^"]+)"/', $attrs, $x) ? 'id:' . $x[1] : (preg_match('/aria-labelledby="([^"]+)"/', $attrs, $x) ? 'lb:' . $x[1] : 'n:' . $i);
        $open = $k === $key;
    }
    return null;
}

/** Inline HTML for a text edit: only simple tags, safe links. */
function pc_clean_inline(string $html): string {
    $html = trim(str_replace(["\r", "\n"], ' ', $html));
    if ($html === '' || !class_exists('DOMDocument')) return htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8');
    $doc = new DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="pc-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    $root = (new DOMXPath($doc))->query('//*[@id="pc-root"]')->item(0);
    if (!$root) return '';
    $walk = function (DOMNode $node) use (&$walk, $doc) {
        for ($i = $node->childNodes->length - 1; $i >= 0; $i--) {
            $c = $node->childNodes->item($i);
            if ($c instanceof DOMComment) { $node->removeChild($c); continue; }
            if (!($c instanceof DOMElement)) continue;
            $tag = strtolower($c->tagName);
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form', 'input', 'button', 'textarea', 'select'], true)) { $node->removeChild($c); continue; }
            $walk($c);
            if (!isset(PC_INLINE[$tag])) {   // unwrap anything else (div, p, font …) and keep its text
                $f = $doc->createDocumentFragment();
                while ($c->firstChild) $f->appendChild($c->firstChild);
                $node->replaceChild($f, $c);
                continue;
            }
            foreach (iterator_to_array($c->attributes) as $at) if (!in_array(strtolower($at->name), PC_INLINE[$tag], true)) $c->removeAttribute($at->name);
            if ($tag === 'span' && $c->hasAttribute('class') && !preg_match('/^[a-z0-9_ -]{1,60}$/i', $c->getAttribute('class'))) $c->removeAttribute('class');
            if ($tag === 'a') {
                $href = trim($c->getAttribute('href'));
                if (!preg_match('#^(https?://|mailto:|tel:|/|\#)#i', $href)) $c->removeAttribute('href');
                elseif (preg_match('#^https?://#i', $href) && !preg_match('#^https?://(www\.)?qalbeabbas\.com#i', $href)) { $c->setAttribute('target', '_blank'); $c->setAttribute('rel', 'noopener'); }
                else { $c->removeAttribute('target'); $c->removeAttribute('rel'); }
            }
        }
    };
    $walk($root);
    $out = '';
    foreach ($root->childNodes as $c) $out .= $doc->saveHTML($c);
    return trim(preg_replace('#(<br\s*/?>\s*)+$#i', '', $out));
}

function pc_section_html(array $s): string {
    $id = 'qa-add-' . preg_replace('/[^a-z0-9]/', '', (string)$s['id']);
    $a = fn(string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $head = trim((string)($s['heading'] ?? ''));
    return "\n" . '<section class="section qa-added' . (!empty($s['soft']) ? ' section--soft' : '') . '" id="' . $id . '"' . ($head !== '' ? ' aria-labelledby="' . $id . '-t"' : '') . '><div class="container">'
        . ($head !== '' ? '<header class="section-head"><h2 id="' . $id . '-t" class="section-title">' . $a($head) . '</h2></header>' : '')
        . '<div class="prose qa-added__body">' . (string)($s['html'] ?? '') . '</div></div></section>' . "\n";
}

/** Apply the saved text edits and added sections to a page. */
function pc_apply(string $html, string $slug, ?array $pc = null): string {
    $pc = $pc ?? pc_page($slug);
    if (!$pc['texts'] && !$pc['sections']) return $html;
    $texts = $pc['texts'];
    if ($texts) $html = pc_scan($html, fn(array $b) => isset($texts[$b['key']]) ? (string)$texts[$b['key']]['html'] : null);
    $ins = [];
    foreach ($pc['sections'] as $s) {
        if (empty($s['on'])) continue;
        $after = (string)($s['after'] ?? 'end');
        $r = pc_main_range($html); if (!$r) break;
        $off = $after === 'start' ? $r[0] : ($after === 'end' ? $r[1] : pc_anchor_offset($html, $after));
        if ($off === null) $off = $r[1];   // the section it followed is gone: put it at the end
        $ins[] = [$off, pc_section_html($s)];
    }
    // Several sections at the same place keep their saved order.
    $grouped = [];
    foreach ($ins as [$o, $h]) $grouped[$o] = ($grouped[$o] ?? '') . $h;
    krsort($grouped);   // insert from the end backwards so earlier offsets stay valid
    foreach ($grouped as $o => $h) $html = substr($html, 0, $o) . $h . substr($html, $o);
    return $html;
}
