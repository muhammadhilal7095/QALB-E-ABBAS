<?php
/* ==========================================================================
   Free tools page (/free-tools): free AI prompts and free tools, added in
   Admin → Free tools. Store "free-tools": { items: [ {id, kind: prompt|tool,
   title, category, text, url, live, createdAt, updatedAt} ] }.
   api/page.php puts the cards into free-tools.html on the server, so search
   engines and visitors without JavaScript see them too.
   ========================================================================== */
declare(strict_types=1);
require_once __DIR__ . '/_lib.php';

/** All items, newest first (only the ones shown on the website when $liveOnly). */
function ft_items(bool $liveOnly = false): array {
    $list = array_values(array_filter((array)(qa_read('free-tools')['items'] ?? []), 'is_array'));
    $list = array_map(fn($x) => $x + ['id' => '', 'kind' => 'prompt', 'title' => '', 'category' => '', 'text' => '', 'url' => '', 'live' => true, 'createdAt' => '', 'updatedAt' => ''], $list);
    if ($liveOnly) $list = array_values(array_filter($list, fn($x) => !empty($x['live'])));
    return $list;
}

function ft_e(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }

/** The cards for the public page. */
function ft_render(): string {
    $items = ft_items(true);
    $prompts = array_values(array_filter($items, fn($x) => $x['kind'] === 'prompt'));
    $tools = array_values(array_filter($items, fn($x) => $x['kind'] === 'tool'));
    $search = fn($x) => ft_e(mb_strtolower($x['title'] . ' ' . $x['category'] . ' ' . $x['text']));
    $o = '<div class="ft-bar" data-ft-bar>'
       . '<div class="ft-tabs" role="group" aria-label="Show">'
       . '<button type="button" data-ft-kind="all" aria-pressed="true">All <span>' . count($items) . '</span></button>'
       . '<button type="button" data-ft-kind="prompt" aria-pressed="false">Free prompts <span>' . count($prompts) . '</span></button>'
       . '<button type="button" data-ft-kind="tool" aria-pressed="false">Free tools <span>' . count($tools) . '</span></button></div>'
       . '<label class="ft-search"><span class="sr-only">Search prompts and tools</span><input type="search" placeholder="Search prompts and tools…" data-ft-search autocomplete="off"></label></div>';

    $o .= '<section class="ft-group" data-ft-group="prompt" aria-labelledby="ft-prompts"><div class="ft-group__head"><h2 id="ft-prompts" class="ft-group__title">Free AI prompts</h2>';
    if (!$prompts) $o .= '</div><p class="ft-empty">New free prompts are coming soon.</p>';
    else {
        // Prompts by category (default) or by name, A–Z (free-tools.js switches and sorts).
        $cats = [];
        foreach ($prompts as $x) $cats[$x['category'] !== '' ? $x['category'] : 'More prompts'][] = $x;
        $o .= '<div class="ft-sort" role="group" aria-label="Sort prompts"><button type="button" data-ft-sort="cat" aria-pressed="true">By category</button><button type="button" data-ft-sort="name" aria-pressed="false">By name (A–Z)</button></div></div>';
        if (count($cats) > 1) {
            $o .= '<nav class="ft-cats" aria-label="Prompt categories" data-ft-cats>';
            foreach ($cats as $c => $list) $o .= '<a href="#ft-cat-' . substr(md5($c), 0, 8) . '">' . ft_e($c) . ' <span>' . count($list) . '</span></a>';
            $o .= '</nav>';
        }
        $o .= '<div data-ft-bycat>';
        foreach ($cats as $c => $list) {
            $o .= '<div class="ft-cat" id="ft-cat-' . substr(md5($c), 0, 8) . '"><h3 class="ft-cat__title">' . ft_e($c) . ' <span>' . count($list) . '</span></h3><div class="ft-grid">';
            foreach ($list as $x) {
                $o .= '<article class="ft-card" data-kind="prompt" data-q="' . $search($x) . '" data-name="' . ft_e(mb_strtolower($x['title'])) . '">'
                    . ($x['category'] !== '' ? '<span class="ft-tag">' . ft_e($x['category']) . '</span>' : '')
                    . '<h4 class="ft-card__title">' . ft_e($x['title']) . '</h4>'
                    . '<pre class="ft-prompt" data-ft-text>' . ft_e($x['text']) . '</pre>'
                    . '<button type="button" class="btn btn--primary btn--sm ft-copy" data-ft-copy>Copy prompt</button>'
                    . '</article>';
            }
            $o .= '</div></div>';
        }
        $o .= '</div><div class="ft-grid" data-ft-byname hidden></div>';
    }
    $o .= '</section>';

    $o .= '<section class="ft-group" data-ft-group="tool" aria-labelledby="ft-tools"><h2 id="ft-tools" class="ft-group__title">Free tools</h2>';
    if (!$tools) $o .= '<p class="ft-empty">New free tools are coming soon.</p>';
    else {
        $o .= '<div class="ft-grid">';
        foreach ($tools as $x) {
            $o .= '<article class="ft-card ft-card--tool" data-kind="tool" data-q="' . $search($x) . '">'
                . ($x['category'] !== '' ? '<span class="ft-tag">' . ft_e($x['category']) . '</span>' : '')
                . '<h3 class="ft-card__title">' . ft_e($x['title']) . '</h3>'
                . ($x['text'] !== '' ? '<p class="ft-card__text">' . nl2br(ft_e($x['text'])) . '</p>' : '')
                . ($x['url'] !== '' ? '<a class="btn btn--accent btn--sm" href="' . ft_e($x['url']) . '"' . (str_starts_with($x['url'], '/') ? '' : ' target="_blank" rel="nofollow noopener noreferrer"') . '>Open tool<svg class="icon btn__arrow" aria-hidden="true"><use href="#i-arrow-right"></use></svg></a>' : '')
                . '</article>';
        }
        $o .= '</div>';
    }
    $o .= '</section><p class="ft-none" data-ft-none hidden>Nothing matches your search.</p>';
    return $o;
}
