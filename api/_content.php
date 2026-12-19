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
function pc_page(string $slug): array { return (pc_all()[$slug] ?? []) + ['texts' => [], 'sections' => [], 'links' => [], 'layout' => ['order' => [], 'hidden' => []]]; }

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

// ---------------------------------------------------------------------------
// Buttons: text and link of every button (<a class="btn …">) in <main>.
// Keyed by a hash of the original tag (+ which copy of it), like text edits.
// ---------------------------------------------------------------------------
/** Walk the buttons. $cb(array $b): ?array gets [key, text, href, n] and may return ['text' => …, 'href' => …]. */
function pc_scan_links(string $html, callable $cb): string {
    $r = pc_main_range($html); if (!$r) return $html;
    [$a, $b] = $r;
    $main = substr($html, $a, $b - $a);
    $seen = []; $n = 0;
    $out = preg_replace_callback('#<a\b([^>]*\bclass="[^"]*\bbtn\b[^"]*"[^>]*)>(.*?)</a>#s', function ($m) use ($cb, &$seen, &$n) {
        [$all, $attrs, $inner] = $m;
        if (preg_match('/\bdata-(?!cta)[a-z-]+=/i', $attrs)) return $all;          // buttons run by scripts stay as they are
        $text = trim(html_entity_decode(preg_replace('/\s+/', ' ', strip_tags(preg_replace('#<svg\b.*?</svg>#s', '', $inner))), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($text === '') return $all;
        $href = preg_match('/\bhref="([^"]*)"/', $attrs, $hm) ? html_entity_decode($hm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
        $h = substr(md5($all), 0, 12);
        $seen[$h] = ($seen[$h] ?? 0) + 1;
        $new = $cb(['key' => $h . '-' . $seen[$h], 'text' => $text, 'href' => $href, 'n' => $n++]);
        if ($new === null) return $all;
        $e = fn(string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if (($new['href'] ?? '') !== '') {
            $attrs = preg_match('/\bhref="[^"]*"/', $attrs) ? (string)preg_replace_callback('/\bhref="[^"]*"/', fn() => 'href="' . $e($new['href']) . '"', $attrs, 1) : $attrs . ' href="' . $e($new['href']) . '"';
            $ext = (bool)preg_match('#^https?://#i', $new['href']) && !preg_match('#^https?://(www\.)?qalbeabbas\.com#i', $new['href']);
            $attrs = (string)preg_replace('/\s(target|rel)="[^"]*"/', '', $attrs);
            if ($ext) $attrs .= ' target="_blank" rel="noopener"';
        }
        if (($new['text'] ?? '') !== '') {
            // Keep the icons; the new text goes where the old text was.
            $parts = preg_split('#(<svg\b.*?</svg>)#s', $inner, -1, PREG_SPLIT_DELIM_CAPTURE);
            $done = false;
            foreach ($parts as $i => $part) {
                if (str_starts_with($part, '<svg')) continue;
                if (trim(strip_tags($part)) === '') continue;
                if (!$done) {
                    // Text may sit inside a <span>: keep that wrapper.
                    $parts[$i] = preg_match('#^(\s*<span\b[^>]*>).*?(</span>\s*)$#s', $part, $sp) ? $sp[1] . $e($new['text']) . $sp[2] : ' ' . $e($new['text']) . ' ';
                    $done = true;
                } else $parts[$i] = '';
            }
            $inner = implode('', $parts);
        }
        return '<a' . $attrs . '>' . $inner . '</a>';
    }, $main);
    if ($out === null) return $html;
    return substr($html, 0, $a) . $out . substr($html, $b);
}

function pc_links(string $html): array {
    $list = [];
    pc_scan_links($html, function (array $b) use (&$list) { $list[] = $b; return null; });
    return $list;
}

/** A link a button may point to: a page on this site, a web address, email or phone. */
function pc_href_ok(string $h): bool {
    return (bool)preg_match('#^(https?://[^\s"<>]+|mailto:[^\s"<>]+|tel:[+0-9 ()-]+|/[^\s"<>]*|\#[A-Za-z0-9_-]*)$#', $h);
}

// ---------------------------------------------------------------------------
// Layout: the order of the page's sections, and sections hidden from visitors.
// ---------------------------------------------------------------------------
/** Top-level sections of <main> in page order: [key, label, start, end, added]. Offsets are in $html. */
function pc_layout_blocks(string $html): array {
    $r = pc_main_range($html); if (!$r) return [];
    $main = substr($html, $r[0], $r[1] - $r[0]);
    preg_match_all('#<(/?)section\b([^>]*)>#i', $main, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    $out = []; $depth = 0; $cur = null; $seen = [];
    foreach ($m as $t) {
        if ($t[1][0] === '/') {
            $depth--;
            if ($depth === 0 && $cur) { $cur['end'] = $r[0] + $t[0][1] + strlen($t[0][0]); $out[] = $cur; $cur = null; }
            continue;
        }
        if ($depth++ > 0) continue;
        $attrs = $t[2][0];
        $body = substr($main, $t[0][1], 6000);
        $label = preg_match('/aria-label="([^"]+)"/', $attrs, $al) ? $al[1] : (preg_match('#<h[1-3]\b[^>]*>(.*?)</h[1-3]>#s', $body, $hh) ? $hh[1] : '');
        $label = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($label), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if (preg_match('/\bid="([^"]+)"/', $attrs, $x)) $key = 'id:' . $x[1];
        elseif (preg_match('/aria-labelledby="([^"]+)"/', $attrs, $x)) $key = 'lb:' . $x[1];
        else {
            $cls = preg_match('/\bclass="([^"]*)"/', $attrs, $c) ? $c[1] : '';
            $key = 'h:' . substr(md5($cls . '|' . $label), 0, 10);
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            if ($seen[$key] > 1) $key .= '-' . $seen[$key];
        }
        $cur = ['key' => $key, 'label' => $label !== '' ? mb_strimwidth($label, 0, 80, '…') : '', 'start' => $r[0] + $t[0][1], 'end' => 0,
                'added' => str_starts_with($key, 'id:qa-add-'), 'hero' => (bool)preg_match('/hero/i', $attrs), 'hidden' => (bool)preg_match('/\bhidden\b/', $attrs)];
    }
    return $out;
}

/** Put the sections in the saved order and leave out hidden ones. New sections keep their place. */
function pc_layout_apply(string $html, array $layout): string {
    $order = array_values(array_filter((array)($layout['order'] ?? []), 'is_string'));
    $hidden = array_flip(array_filter((array)($layout['hidden'] ?? []), 'is_string'));
    if (!$order && !$hidden) return $html;
    $blocks = pc_layout_blocks($html);
    if (!$blocks) return $html;
    $rank = array_flip($order); $prev = -1.0; $step = 0;
    foreach ($blocks as $i => $b) {
        if (isset($rank[$b['key']])) { $blocks[$i]['rank'] = (float)$rank[$b['key']]; $prev = $blocks[$i]['rank']; $step = 0; }
        else { $step++; $blocks[$i]['rank'] = $prev + $step / 1000; }   // a section not in the saved order stays after the one before it
    }
    $sorted = $blocks;
    usort($sorted, fn($x, $y) => $x['rank'] <=> $y['rank']);
    // Fill the original slots with the sections in their new order; the space between sections stays put.
    $out = ''; $pos = 0;
    foreach ($blocks as $i => $slot) {
        $b = $sorted[$i];
        $out .= substr($html, $pos, $slot['start'] - $pos);
        if (!isset($hidden[$b['key']])) $out .= substr($html, $b['start'], $b['end'] - $b['start']);
        $pos = $slot['end'];
    }
    return $out . substr($html, $pos);
}

/** Apply the saved text edits, buttons, added sections and layout to a page. */
function pc_apply(string $html, string $slug, ?array $pc = null): string {
    $pc = ($pc ?? pc_page($slug)) + ['texts' => [], 'sections' => [], 'links' => [], 'layout' => ['order' => [], 'hidden' => []]];
    $links = (array)$pc['links'];
    if ($links) $html = pc_scan_links($html, fn(array $b) => isset($links[$b['key']]) ? (array)$links[$b['key']] : null);
    $html = pc_apply_main($html, $pc);
    $lay = (array)$pc['layout'];
    if (!empty($lay['order']) || !empty($lay['hidden'])) $html = pc_layout_apply($html, $lay);
    return $html;
}

function pc_apply_main(string $html, array $pc): string {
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
