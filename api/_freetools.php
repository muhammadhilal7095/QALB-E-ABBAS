<?php
/* ==========================================================================
   Free tools page (/free-tools): three valleys, added in Admin → Free tools.
   - Tools Valley: tools with a link.
   - Wholesale Suppliers: supplier websites by country (FT_COUNTRIES).
   - AI Prompts Valley: prompts sorted into the fixed categories and topics
     below (FT_CATS), each marked with the AI tools it suits (FT_AI).
   Store "free-tools": { items: [ {id, kind: prompt|tool|supplier, title, category,
   sub, ai: [..], country (suppliers), logo (suppliers, /blog-img/…), text, url, live, createdAt, updatedAt} ] }.
   api/page.php puts the cards into free-tools.html on the server, so search
   engines and visitors without JavaScript see them too.
   ========================================================================== */
declare(strict_types=1);
require_once __DIR__ . '/_lib.php';

/** The AI tools a prompt can be marked for (Prompts Valley filter). */
const FT_AI = ['ChatGPT', 'Claude', 'Perplexity', 'Gemini', 'Midjourney', 'Nano Banana', 'Replit', 'Zapier', 'Kling', 'Lovable', 'n8n', 'Octopus.do', 'Sora'];

/** Colour of each AI tool's letter badge in the filter. */
const FT_AI_COL = ['ChatGPT' => '#10A37F', 'Claude' => '#D97757', 'Perplexity' => '#1FB8CD', 'Gemini' => '#8E75B2', 'Midjourney' => '#1F2937', 'Nano Banana' => '#CA8A04', 'Replit' => '#F26207', 'Zapier' => '#FF4F00', 'Kling' => '#7C3AED', 'Lovable' => '#E11D74', 'n8n' => '#EA4B71', 'Octopus.do' => '#2563EB', 'Sora' => '#0F172A'];

/** Official logos (single-colour SVG paths, 24x24) from Simple Icons 16.41.0 (simpleicons.org, CC0), shown white on the
    brand colour. Brands without an entry there (ChatGPT/OpenAI, Midjourney, Nano Banana, Kling, Lovable, Octopus.do, Sora)
    keep a letter badge. The logos are the brands' trademarks, shown only to say which tool a prompt is for. */
const FT_AI_LOGO = [
    'Claude' => 'm4.7144 15.9555 4.7174-2.6471.079-.2307-.079-.1275h-.2307l-.7893-.0486-2.6956-.0729-2.3375-.0971-2.2646-.1214-.5707-.1215-.5343-.7042.0546-.3522.4797-.3218.686.0608 1.5179.1032 2.2767.1578 1.6514.0972 2.4468.255h.3886l.0546-.1579-.1336-.0971-.1032-.0972L6.973 9.8356l-2.55-1.6879-1.3356-.9714-.7225-.4918-.3643-.4614-.1578-1.0078.6557-.7225.8803.0607.2246.0607.8925.686 1.9064 1.4754 2.4893 1.8336.3643.3035.1457-.1032.0182-.0728-.164-.2733-1.3539-2.4467-1.445-2.4893-.6435-1.032-.17-.6194c-.0607-.255-.1032-.4674-.1032-.7285L6.287.1335 6.6997 0l.9957.1336.419.3642.6192 1.4147 1.0018 2.2282 1.5543 3.0296.4553.8985.2429.8318.091.255h.1579v-.1457l.1275-1.706.2368-2.0947.2307-2.6957.0789-.7589.3764-.9107.7468-.4918.5828.2793.4797.686-.0668.4433-.2853 1.8517-.5586 2.9021-.3643 1.9429h.2125l.2429-.2429.9835-1.3053 1.6514-2.0643.7286-.8196.85-.9046.5464-.4311h1.0321l.759 1.1293-.34 1.1657-1.0625 1.3478-.8804 1.1414-1.2628 1.7-.7893 1.36.0729.1093.1882-.0183 2.8535-.607 1.5421-.2794 1.8396-.3157.8318.3886.091.3946-.3278.8075-1.967.4857-2.3072.4614-3.4364.8136-.0425.0304.0486.0607 1.5482.1457.6618.0364h1.621l3.0175.2247.7892.522.4736.6376-.079.4857-1.2142.6193-1.6393-.3886-3.825-.9107-1.3113-.3279h-.1822v.1093l1.0929 1.0686 2.0035 1.8092 2.5075 2.3314.1275.5768-.3218.4554-.34-.0486-2.2039-1.6575-.85-.7468-1.9246-1.621h-.1275v.17l.4432.6496 2.3436 3.5214.1214 1.0807-.17.3521-.6071.2125-.6679-.1214-1.3721-1.9246L14.38 17.959l-1.1414-1.9428-.1397.079-.674 7.2552-.3156.3703-.7286.2793-.6071-.4614-.3218-.7468.3218-1.4753.3886-1.9246.3157-1.53.2853-1.9004.17-.6314-.0121-.0425-.1397.0182-1.4328 1.9672-2.1796 2.9446-1.7243 1.8456-.4128.164-.7164-.3704.0667-.6618.4008-.5889 2.386-3.0357 1.4389-1.882.929-1.0868-.0062-.1579h-.0546l-6.3385 4.1164-1.1293.1457-.4857-.4554.0608-.7467.2307-.2429 1.9064-1.3114Z',
    'Perplexity' => 'M22.3977 7.0896h-2.3106V.0676l-7.5094 6.3542V.1577h-1.1554v6.1966L4.4904 0v7.0896H1.6023v10.3976h2.8882V24l6.932-6.3591v6.2005h1.1554v-6.0469l6.9318 6.1807v-6.4879h2.8882V7.0896zm-3.4657-4.531v4.531h-5.355l5.355-4.531zm-13.2862.0676 4.8691 4.4634H5.6458V2.6262zM2.7576 16.332V8.245h7.8476l-6.1149 6.1147v1.9723H2.7576zm2.8882 5.0404v-3.8852h.0001v-2.6488l5.7763-5.7764v7.0111l-5.7764 5.2993zm12.7086.0248-5.7766-5.1509V9.0618l5.7766 5.7766v6.5588zm2.8882-5.0652h-1.733v-1.9723L13.3948 8.245h7.8478v8.087z',
    'Gemini' => 'M11.04 19.32Q12 21.51 12 24q0-2.49.93-4.68.96-2.19 2.58-3.81t3.81-2.55Q21.51 12 24 12q-2.49 0-4.68-.93a12.3 12.3 0 0 1-3.81-2.58 12.3 12.3 0 0 1-2.58-3.81Q12 2.49 12 0q0 2.49-.96 4.68-.93 2.19-2.55 3.81a12.3 12.3 0 0 1-3.81 2.58Q2.49 12 0 12q2.49 0 4.68.96 2.19.93 3.81 2.55t2.55 3.81',
    'Replit' => 'M2 1.5A1.5 1.5 0 0 1 3.5 0h7A1.5 1.5 0 0 1 12 1.5V8H3.5A1.5 1.5 0 0 1 2 6.5ZM12 8h8.5A1.5 1.5 0 0 1 22 9.5v5a1.5 1.5 0 0 1-1.5 1.5H12ZM2 17.5A1.5 1.5 0 0 1 3.5 16H12v6.5a1.5 1.5 0 0 1-1.5 1.5h-7A1.5 1.5 0 0 1 2 22.5Z',
    'Zapier' => 'M4.157 0A4.151 4.151 0 0 0 0 4.161v15.678A4.151 4.151 0 0 0 4.157 24h15.682A4.152 4.152 0 0 0 24 19.839V4.161A4.152 4.152 0 0 0 19.839 0H4.157Zm10.61 8.761h.03a.577.577 0 0 1 .23.038.585.585 0 0 1 .201.124.63.63 0 0 1 .162.431.612.612 0 0 1-.162.435.58.58 0 0 1-.201.128.58.58 0 0 1-.23.042.529.529 0 0 1-.235-.042.585.585 0 0 1-.332-.328.559.559 0 0 1-.038-.235.613.613 0 0 1 .17-.431.59.59 0 0 1 .405-.162Zm2.853 1.572c.03.004.061.004.095.004.325-.011.646.064.937.219.238.144.431.355.552.609.128.279.189.582.185.888v.193a2 2 0 0 1 0 .219h-2.498c.003.227.075.45.204.642a.78.78 0 0 0 .646.265.714.714 0 0 0 .484-.136.642.642 0 0 0 .23-.318l.915.257a1.398 1.398 0 0 1-.28.537c-.14.159-.321.284-.521.355a2.234 2.234 0 0 1-.836.136 1.923 1.923 0 0 1-1.001-.245 1.618 1.618 0 0 1-.665-.703 2.221 2.221 0 0 1-.227-1.036 1.95 1.95 0 0 1 .48-1.398 1.9 1.9 0 0 1 1.3-.488Zm-9.607.023c.162.004.325.026.48.079.207.065.4.174.563.314.26.302.393.692.366 1.088v2.276H8.53l-.109-.711h-.065c-.064.163-.155.31-.272.439a1.122 1.122 0 0 1-.374.264 1.023 1.023 0 0 1-.453.083 1.334 1.334 0 0 1-.866-.264.965.965 0 0 1-.329-.801.993.993 0 0 1 .076-.431 1.02 1.02 0 0 1 .242-.363 1.478 1.478 0 0 1 1.043-.303h.952v-.181a.696.696 0 0 0-.136-.454.553.553 0 0 0-.438-.154.695.695 0 0 0-.378.086.48.48 0 0 0-.193.254l-.99-.144a1.26 1.26 0 0 1 .257-.563c.14-.174.321-.302.533-.378.261-.091.54-.136.82-.129.053-.003.106-.007.163-.007Zm4.384.007c.174 0 .347.038.506.114.182.083.34.211.458.374.257.423.377.911.351 1.406a2.53 2.53 0 0 1-.355 1.448 1.148 1.148 0 0 1-1.009.517c-.204 0-.401-.045-.582-.136a1.052 1.052 0 0 1-.48-.457 1.298 1.298 0 0 1-.114-.234h-.045l.004 1.784h-1.059v-4.713h.904l.117.805h.057c.068-.208.177-.401.328-.56a1.129 1.129 0 0 1 .843-.344h.076v-.004Zm7.559.084h.903l.113.805h.053a1.37 1.37 0 0 1 .235-.484.813.813 0 0 1 .313-.242.82.82 0 0 1 .39-.076h.234v1.051h-.401a.662.662 0 0 0-.313.008.623.623 0 0 0-.272.155.663.663 0 0 0-.174.26.683.683 0 0 0-.027.314v1.875h-1.054v-3.666Zm-17.515.003h3.262v.896L3.73 13.104l.034.113h1.973l.042.9H2.4v-.9l1.931-1.754-.045-.117H2.441v-.896Zm11.815 0h1.055v3.659h-1.055V10.45Zm3.443.684.019.016a.69.69 0 0 0-.351.045.756.756 0 0 0-.287.204c-.11.155-.174.336-.189.522h1.545c-.034-.526-.257-.787-.74-.787h.003Zm-5.718.163c-.026 0-.057 0-.083.004a.78.78 0 0 0-.31.053.746.746 0 0 0-.257.189 1.016 1.016 0 0 0-.204.695v.064c-.015.257.057.507.204.711a.634.634 0 0 0 .253.196.638.638 0 0 0 .314.061.644.644 0 0 0 .578-.265c.14-.223.204-.48.189-.74a1.216 1.216 0 0 0-.181-.711.677.677 0 0 0-.503-.257Zm-4.509 1.266a.464.464 0 0 0-.268.102.373.373 0 0 0-.114.276c0 .053.008.106.027.155a.375.375 0 0 0 .087.132.576.576 0 0 0 .397.11v.004a.863.863 0 0 0 .563-.182.573.573 0 0 0 .211-.457v-.14h-.903Z',
    'n8n' => 'M4.8 16.8c.45 0 .6-.15.6-.6V15c0-1.8.6-2.4 2.4-2.4H9c1.8 0 2.4.6 2.4 2.4v1.2c0 .45.15.6.6.6s.6-.15.6-.6V15c0-1.8.6-2.4 2.4-2.4h1.2c1.8 0 2.4.6 2.4 2.4v1.2c0 .45.15.6.6.6s.6-.15.6-.6V15c0-1.8.6-2.4 2.4-2.4h1.2c.45 0 .6-.15.6-.6s-.15-.6-.6-.6h-1.2c-1.8 0-2.4-.6-2.4-2.4V7.8c0-.45-.15-.6-.6-.6s-.6.15-.6.6V9c0 1.8-.6 2.4-2.4 2.4H15c-1.8 0-2.4-.6-2.4-2.4V7.8c0-.45-.15-.6-.6-.6s-.6.15-.6.6V9c0 1.8-.6 2.4-2.4 2.4H7.8c-1.8 0-2.4-.6-2.4-2.4V7.8c0-.45-.15-.6-.6-.6s-.6.15-.6.6V9c0 1.8-.6 2.4-2.4 2.4H.6c-.45 0-.6.15-.6.6s.15.6.6.6h1.2c1.8 0 2.4.6 2.4 2.4v1.2c0 .45.15.6.6.6',
];

/** Wholesale Suppliers: the countries, in page order: key => [short name, flag, full name]. */
const FT_COUNTRIES = ['uk' => ['UK', '🇬🇧', 'United Kingdom'], 'usa' => ['USA', '🇺🇸', 'United States'], 'australia' => ['Australia', '🇦🇺', 'Australia']];

/** Prompts Valley categories and their topics, in page order. */
const FT_CATS = [
    'Productivity & Workflow' => ['Daily work automation', 'Meetings and notes', 'Calendar and scheduling', 'File and data processing'],
    'Research & Knowledge Work' => ['Competitor and market analysis', 'Research briefs and structured summaries', 'Knowledge management', 'Fact-checking and verification'],
    'Content Creation & Marketing' => ['Copywriting', 'Visual content', 'Video and audio', 'Repurposing and multi-format content'],
    'Freelancing & Client Work' => ['Proposals and pitches', 'Project documentation', 'Feedback and iteration', 'Client communication and negotiation'],
    'Decision Making & Strategy' => ['Prioritization and problem-solving', 'Scenario planning', 'Brainstorming and ideation', 'Experimentation and testing'],
    'Learning & Skill Development' => ['AI learning', 'Coding and automation', 'Prompt engineering practice', 'Knowledge consolidation'],
    'Personal Productivity & Life' => ['Personal planning', 'Habit formation and tracking', 'Writing and creativity', 'Learning and curiosity'],
];

/** Look of each category on the page: icon (site sprite), colour and a short line. */
const FT_CAT_LOOK = [
    'Productivity & Workflow' => ['rocket', '#1F55E0', 'Automate the daily grind, run better meetings and tame your files.'],
    'Research & Knowledge Work' => ['search', '#0F766E', 'Study markets, summarise sources and check the facts.'],
    'Content Creation & Marketing' => ['megaphone', '#DB2777', 'Write, design and repurpose content that sells.'],
    'Freelancing & Client Work' => ['users', '#D97706', 'Win clients, document projects and handle feedback.'],
    'Decision Making & Strategy' => ['compass', '#7C3AED', 'Prioritise, plan scenarios and test ideas.'],
    'Learning & Skill Development' => ['graduation', '#0284C7', 'Learn AI, coding and prompt writing faster.'],
    'Personal Productivity & Life' => ['heart', '#16A34A', 'Plan your days, build habits and stay curious.'],
];
function ft_icon(string $name, string $cls = 'icon'): string { return '<svg class="' . $cls . '" aria-hidden="true"><use href="#i-' . $name . '"></use></svg>'; }

/** All items, newest first (only the ones shown on the website when $liveOnly). */
function ft_items(bool $liveOnly = false): array {
    $list = array_values(array_filter((array)(qa_read('free-tools')['items'] ?? []), 'is_array'));
    $list = array_map(function ($x) {
        $x += ['id' => '', 'kind' => 'prompt', 'title' => '', 'category' => '', 'sub' => '', 'ai' => [], 'country' => '', 'logo' => '', 'text' => '', 'url' => '', 'live' => true, 'createdAt' => '', 'updatedAt' => ''];
        $x['ai'] = array_values(array_intersect(FT_AI, (array)$x['ai']));
        return $x;
    }, $list);
    if ($liveOnly) $list = array_values(array_filter($list, fn($x) => !empty($x['live'])));
    return $list;
}

function ft_e(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
function ft_slug(string $s): string { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($s)) ?? '', '-'); }

/** One prompt card. */
function ft_prompt_card(array $x): string {
    $ai = $x['ai'];
    $topic = $x['sub'] !== '' ? $x['sub'] : $x['category'];
    return '<article class="ft-card pv-card" data-kind="prompt" data-ai="' . ft_e(implode('|', $ai)) . '" data-q="' . ft_e(mb_strtolower($x['title'] . ' ' . $x['category'] . ' ' . $x['sub'] . ' ' . implode(' ', $ai) . ' ' . $x['text'])) . '" data-name="' . ft_e(mb_strtolower($x['title'])) . '">'
        . ($topic !== '' ? '<span class="pv-card__topic">' . ft_e($topic) . '</span>' : '')
        . '<h4 class="ft-card__title pv-card__title">' . ft_e($x['title']) . '</h4>'
        . '<div class="pv-card__body"><pre class="ft-prompt pv-card__prompt" data-ft-text>' . ft_e($x['text']) . '</pre>'
        . '<button type="button" class="pv-more" data-pv-more hidden>Show full prompt</button></div>'
        . '<div class="pv-card__foot"><span class="pv-card__ai">' . ft_icon('bot') . ft_e($ai ? implode(' · ', $ai) : 'Any AI tool') . '</span>'
        . '<button type="button" class="pv-copy ft-copy" data-ft-copy>' . ft_icon('file-check') . '<span>Copy</span></button></div>'
        . '</article>';
}

/** Tools built into this website (always shown first in the Tools Valley). */
const FT_BUILTIN = [
    ['title' => 'Invoice Generator', 'url' => '/invoice-generator', 'icon' => 'receipt', 'category' => 'Business',
     'text' => 'Make a professional invoice with your logo, items, tax and discounts in any currency, then download it as a PDF. Free, no sign-up, nothing leaves your browser.'],
    ['title' => 'Quotation Generator', 'url' => '/quotation-generator', 'icon' => 'file-check', 'category' => 'Business',
     'text' => 'Send a clear price quote with your logo, items, tax and discounts, download it as a PDF, and turn it into an invoice in one click once it is accepted. Free, no sign-up.'],
];

/** One door on the chooser: a valley's card (number, name, count, short text, three points and the button). */
function ft_door(string $id, string $icon, string $no, string $eyebrow, string $badge, string $title, string $text, array $points, string $cta, string $cls = ''): string {
    return '<a class="ft-door ft-door--' . ($cls ?: $id) . '" href="#' . $id . '" data-ft-open="' . $id . '">'
        . '<span class="ft-door__mark" aria-hidden="true">' . ft_icon($icon) . '</span>'
        . '<span class="ft-door__top"><span class="ft-door__icon">' . ft_icon($icon) . '</span><span class="ft-door__badge">' . ft_e($badge) . '</span></span>'
        . '<span class="ft-door__eyebrow">' . $no . ' · ' . ft_e($eyebrow) . '</span>'
        . '<b class="ft-door__title">' . ft_e($title) . '</b><span class="ft-door__text">' . ft_e($text) . '</span>'
        . '<span class="ft-door__points">' . implode('', array_map(fn($x) => '<span>' . ft_icon('check') . ft_e($x) . '</span>', $points)) . '</span>'
        . '<span class="ft-door__cta"><span>' . ft_e($cta) . '</span><i>' . ft_icon('arrow-right') . '</i></span></a>';
}

/** The page body: the chooser and the three valleys (Prompts, Tools, Wholesale Suppliers). */
function ft_render(): string {
    $items = ft_items(true);
    $prompts = array_values(array_filter($items, fn($x) => $x['kind'] === 'prompt'));
    $tools = array_values(array_filter($items, fn($x) => $x['kind'] === 'tool'));
    $ntools = count($tools) + count(FT_BUILTIN);
    $sups = array_values(array_filter($items, fn($x) => $x['kind'] === 'supplier' && isset(FT_COUNTRIES[$x['country']])));
    usort($sups, fn($a, $b) => strcasecmp($a['title'], $b['title']));
    $byC = array_fill_keys(array_keys(FT_COUNTRIES), []);
    foreach ($sups as $x) $byC[$x['country']][] = $x;

    // Chooser: the two valleys, with the numbers.
    $topics = 0; foreach (FT_CATS as $l) $topics += count($l);
    $o = '<div class="ft-choose" data-ft-choose>'
       . '<ul class="ft-stats" aria-label="In the valleys">'
       . '<li><b>' . count(FT_AI) . '</b><span>AI tools</span></li><li><b>' . count(FT_CATS) . '</b><span>Categories</span></li><li><b>' . $topics . '</b><span>Topics</span></li><li><b>' . count($prompts) . '</b><span>Prompts</span></li><li><b>' . $ntools . '</b><span>Tools</span></li><li><b>' . count($sups) . '</b><span>Suppliers</span></li></ul>'
       . '<div class="ft-doors">' . ft_door('prompts', 'bot', '01', 'AI prompts', count($prompts) . ' prompts', 'AI Prompts Valley',
            'Ready-to-use prompts for ChatGPT, Claude, Gemini, Midjourney and more, sorted into ' . count(FT_CATS) . ' categories and ' . $topics . ' topics.',
            [count(FT_AI) . ' AI tools to filter by', 'Browse by category or A–Z', 'Copy any prompt in one click'], 'Open the Prompts Valley')
       . ft_door('tools', 'layers', '02', 'Free tools', $ntools . ($ntools === 1 ? ' tool' : ' tools'), 'Tools Valley',
            'Hand-picked tools for business, e-commerce, design and trading, plus our own free invoice and quotation generators.',
            ['Free to start', 'Search by name or use', 'Each opens on its own website'], 'Open the Tools Valley')
       . ft_door('suppliers', 'store', '03', 'Wholesale', $sups ? count($sups) . (count($sups) === 1 ? ' supplier' : ' suppliers') : 'New', 'Wholesale Suppliers',
            'Wholesale supplier websites in the UK, the USA and Australia, sorted by country, to find stock for your online store.',
            array_map(fn($c) => $c[1] . ' ' . $c[2], FT_COUNTRIES), 'Open Wholesale Suppliers', 'sup')
       . '</div></div>';

    // ---- AI Prompts Valley ----
    $o .= '<section class="ft-valley" id="prompts" data-ft-valley="prompts" aria-labelledby="ft-prompts">'
        . '<div class="ft-valley__head ft-valley__head--prompts"><a class="ft-back" href="#" data-ft-back>' . ft_icon('chevron-left') . 'All valleys</a>'
        . '<div class="ft-valley__intro"><span class="ft-valley__icon">' . ft_icon('bot') . '</span><div><h2 id="ft-prompts" class="ft-valley__title">AI Prompts Valley</h2><p>Ready-to-use prompts. Pick your AI tool and a topic, then copy the one you need.</p></div></div></div>'
        . '<div class="ft-toolbar"><div class="ft-bar"><div class="ft-sort" role="group" aria-label="Show prompts"><button type="button" data-ft-sort="cat" aria-pressed="true">By category</button><button type="button" data-ft-sort="name" aria-pressed="false">By name (A–Z)</button></div>'
        . '<label class="ft-search">' . ft_icon('search') . '<span class="sr-only">Search prompts</span><input type="search" placeholder="Search prompts…" data-ft-search="prompts" autocomplete="off"></label></div></div>';

    // Sidebar (categories › topics) + the chosen topic's prompts. Without JavaScript every topic shows, one under another.
    $byCat = [];
    foreach ($prompts as $x) {
        $c = isset(FT_CATS[$x['category']]) ? $x['category'] : '';
        $sub = $c !== '' && in_array($x['sub'], FT_CATS[$c], true) ? $x['sub'] : '';
        $byCat[$c][$sub][] = $x;
    }
    $panels = [];   // [slug, category, topic, colour, icon, list]
    foreach (FT_CATS as $c => $subs) {
        [$ic, $col] = FT_CAT_LOOK[$c];
        foreach ($subs as $sub) $panels[] = [ft_slug($c . '-' . $sub), $c, $sub, $col, $ic, $byCat[$c][$sub] ?? []];
        if (!empty($byCat[$c][''])) $panels[] = [ft_slug($c . '-general'), $c, 'General', $col, $ic, $byCat[$c]['']];
    }
    if (!empty($byCat[''][''])) $panels[] = ['more', 'More prompts', 'Amazon, e-commerce and more', '#475569', 'list', $byCat['']['']];

    // AI tool filter: a row across the top, above the topics and the prompts (easy to see on phones too)
    $o .= '<div class="pv-ais pv-ais--top"><p class="pv-label">Choose your AI tool</p><div class="pv-ais__list" role="group" aria-label="Choose your AI tool">'
        . '<button type="button" class="pv-ai pv-ai--all" data-ft-ai="" aria-pressed="true"><span class="pv-ai__mono">' . ft_icon('layers') . '</span><span class="pv-ai__name">All AI tools</span>' . ft_icon('check', 'icon pv-ai__tick') . '</button>'
        . implode('', array_map(fn($a) => '<button type="button" class="pv-ai" data-ft-ai="' . ft_e($a) . '" aria-pressed="false" style="--ai:' . (FT_AI_COL[$a] ?? '#475569') . '"><span class="pv-ai__mono' . (isset(FT_AI_LOGO[$a]) ? ' has-logo' : '') . '" aria-hidden="true">' . (isset(FT_AI_LOGO[$a]) ? '<svg viewBox="0 0 24 24"><path fill="currentColor" d="' . FT_AI_LOGO[$a] . '"/></svg>' : ft_e(mb_strtoupper(mb_substr($a, 0, 1)))) . '</span><span class="pv-ai__name">' . ft_e($a) . '</span>' . ft_icon('check', 'icon pv-ai__tick') . '</button>', FT_AI)) . '</div></div>';
    $o .= '<div class="pv" data-pv><aside class="pv-side" data-pv-side>'
        . '<button type="button" class="pv-side__toggle" data-pv-toggle aria-expanded="false" aria-controls="pv-nav"><span>Topic</span><b data-pv-current>All prompts</b>' . ft_icon('chevron-down') . '</button>'
        . '<nav class="pv-nav" id="pv-nav" aria-label="Prompt categories and topics" data-ft-bycat>'
        . '<p class="pv-label">Browse</p>'
        . '<button type="button" class="pv-all is-on" data-pv-go="all" aria-current="true">' . ft_icon('layers') . '<span>All prompts</span><em data-pv-n="all">' . count($prompts) . '</em></button>';
    $groups = [];
    foreach ($panels as $pn) $groups[$pn[1]][] = $pn;
    foreach ($groups as $c => $list) {
        $o .= '<div class="pv-group" id="ft-cat-' . ($c === 'More prompts' ? 'more' : ft_slug($c)) . '" style="--cat:' . $list[0][3] . '"><p class="pv-group__title">' . ft_icon($list[0][4]) . ft_e($c) . '</p><ul>';
        foreach ($list as $pn) {
            $k = count($pn[5]);
            $o .= '<li><button type="button" class="pv-topic" data-pv-go="' . $pn[0] . '"><span>' . ft_e($c === 'More prompts' ? 'All of them' : $pn[2]) . '</span><em data-pv-n="' . $pn[0] . '"' . ($k ? '' : ' class="is-soon"') . '>' . ($k ?: 'Soon') . '</em></button></li>';
        }
        $o .= '</ul></div>';
    }
    $o .= '</nav></aside><div class="pv-main">'
        . '<div class="pv-bar"><div class="pv-bar__where"><span class="pv-bar__crumb">Prompts</span>' . ft_icon('chevron-right') . '<b data-pv-crumb>All prompts</b></div>'
        . '<div class="pv-bar__right"><span class="pv-bar__count" data-pv-count>' . count($prompts) . (count($prompts) === 1 ? ' prompt' : ' prompts') . '</span><button type="button" class="pv-clear" data-pv-clear hidden>' . ft_icon('close') . 'Clear filters</button></div></div>';
    foreach ($panels as [$slug, $c, $sub, $col, $ic, $list]) {
        $k = count($list);
        $o .= '<section class="pv-panel" data-pv-panel="' . $slug . '" style="--cat:' . $col . '"><header class="pv-panel__head"><span class="pv-panel__icon">' . ft_icon($ic) . '</span><div><small>' . ft_e($c) . '</small><h3>' . ft_e($sub) . '</h3></div><span class="pv-panel__n">' . ($k ? $k . ($k === 1 ? ' prompt' : ' prompts') : 'Coming soon') . '</span></header>';
        if (!$list) $o .= '<p class="ft-empty">Prompts for this topic are coming soon. Have a look at the other topics in the list.</p>';
        else { $o .= '<div class="ft-grid">'; foreach ($list as $x) $o .= ft_prompt_card($x); $o .= '</div>'; }
        $o .= '</section>';
    }
    $o .= '<div class="ft-grid" data-ft-byname hidden></div>'
        . '<p class="ft-none" data-ft-none="prompts" hidden>No prompts match. Try another AI tool or search word.</p></div></div></section>';

    // ---- Tools Valley ----
    $o .= '<section class="ft-valley" id="tools" data-ft-valley="tools" aria-labelledby="ft-tools">'
        . '<div class="ft-valley__head ft-valley__head--tools"><a class="ft-back" href="#" data-ft-back>' . ft_icon('chevron-left') . 'All valleys</a>'
        . '<div class="ft-valley__intro"><span class="ft-valley__icon">' . ft_icon('layers') . '</span><div><h2 id="ft-tools" class="ft-valley__title">Tools Valley</h2><p>Free tools for running an online business. Our own generators work right here; the others open on their own websites.</p></div></div></div>'
        . '<div class="ft-toolbar ft-toolbar--tools"><label class="ft-search">' . ft_icon('search') . '<span class="sr-only">Search tools</span><input type="search" placeholder="Search tools…" data-ft-search="tools" autocomplete="off"></label></div>';
    $o .= '<div class="ft-grid">';
    foreach (FT_BUILTIN as $x) {
        $o .= '<article class="ft-card ft-card--tool ft-card--own" data-kind="tool" data-q="' . ft_e(mb_strtolower($x['title'] . ' ' . $x['category'] . ' ' . $x['text'] . ' pdf bill receipt quote estimate')) . '">'
            . '<div class="ft-tool__head"><span class="ft-tool__mono" aria-hidden="true">' . ft_icon($x['icon']) . '</span><div><h3 class="ft-card__title">' . ft_e($x['title']) . '</h3>'
            . '<span class="ft-tool__meta">Free · works on this site</span></div></div>'
            . '<p class="ft-card__text">' . ft_e($x['text']) . '</p>'
            . '<a class="ft-open" href="' . ft_e($x['url']) . '">Open ' . ft_e(mb_strtolower($x['title'])) . '<svg class="icon" aria-hidden="true"><use href="#i-arrow-right"></use></svg></a>'
            . '</article>';
    }
    {
        foreach ($tools as $x) {
            $o .= '<article class="ft-card ft-card--tool" data-kind="tool" data-q="' . ft_e(mb_strtolower($x['title'] . ' ' . $x['category'] . ' ' . $x['text'])) . '">'
                . '<div class="ft-tool__head"><span class="ft-tool__mono" aria-hidden="true">' . ft_e(mb_strtoupper(mb_substr($x['title'], 0, 1))) . '</span><div><h3 class="ft-card__title">' . ft_e($x['title']) . '</h3>'
                . ($x['category'] !== '' ? '<span class="ft-tag ft-tool__meta">' . ft_e($x['category']) . '</span>' : '') . '</div></div>'
                . ($x['text'] !== '' ? '<p class="ft-card__text">' . nl2br(ft_e($x['text'])) . '</p>' : '')
                . ($x['url'] !== '' ? '<a class="ft-open" href="' . ft_e($x['url']) . '"' . (str_starts_with($x['url'], '/') ? '' : ' target="_blank" rel="nofollow noopener noreferrer"') . '>' . (str_starts_with($x['url'], '/') ? 'Open tool<svg class="icon" aria-hidden="true"><use href="#i-arrow-right"></use></svg>' : 'Visit<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 17 17 7M8 7h9v9"/></svg>') . '</a>' : '')
                . '</article>';
        }
    }
    $o .= '</div>';
    $o .= '<p class="ft-none" data-ft-none="tools" hidden>No tools match your search.</p></section>';

    // ---- Wholesale Suppliers: a tab per country; without JavaScript every country shows, one under another ----
    $o .= '<section class="ft-valley" id="suppliers" data-ft-valley="suppliers" aria-labelledby="ft-sup">'
        . '<div class="ft-valley__head ft-valley__head--sup"><a class="ft-back" href="#" data-ft-back>' . ft_icon('chevron-left') . 'All valleys</a>'
        . '<div class="ft-valley__intro"><span class="ft-valley__icon">' . ft_icon('store') . '</span><div><h2 id="ft-sup" class="ft-valley__title">Wholesale Suppliers</h2><p>Wholesale supplier websites, sorted by country. Pick a country below.</p></div></div></div>'
        . '<div class="sup-bar"><div class="sup-tabs" role="tablist" aria-label="Choose a country">';
    $first = true;
    foreach (FT_COUNTRIES as $k => [$short, $flag, $full]) {
        $o .= '<button type="button" class="sup-tab" role="tab" id="sup-tab-' . $k . '" aria-controls="sup-' . $k . '" aria-selected="' . ($first ? 'true' : 'false') . '" data-sup-c="' . $k . '"><span class="sup-tab__flag" aria-hidden="true">' . $flag . '</span><span class="sup-tab__name">' . ft_e($short) . '</span><em>' . count($byC[$k]) . '</em></button>';
        $first = false;
    }
    $o .= '</div><label class="ft-search">' . ft_icon('search') . '<span class="sr-only">Search suppliers</span><input type="search" placeholder="Search suppliers…" data-ft-search="suppliers" autocomplete="off"></label></div>';
    foreach (FT_COUNTRIES as $k => [$short, $flag, $full]) {
        $list = $byC[$k];
        $o .= '<section class="sup-panel" id="sup-' . $k . '" role="tabpanel" aria-labelledby="sup-tab-' . $k . '" data-sup-panel="' . $k . '">'
            . '<header class="sup-panel__head"><span class="sup-panel__flag" aria-hidden="true">' . $flag . '</span><div><h3>Wholesale suppliers in ' . ($k === 'usa' ? 'the ' : ($k === 'uk' ? 'the ' : '')) . ft_e($full) . '</h3><small>' . count($list) . (count($list) === 1 ? ' supplier' : ' suppliers') . '</small></div></header>';
        if (!$list) $o .= '<p class="ft-empty">Suppliers for ' . ft_e($short) . ' are coming soon.</p>';
        else {
            $o .= '<div class="ft-grid">';
            foreach ($list as $x) {
                $host = preg_replace('#^www\.#', '', (string)parse_url($x['url'], PHP_URL_HOST));
                $logo = preg_match('#^/blog-img/[A-Za-z0-9._-]+$#', (string)$x['logo']) ? $x['logo'] : '';
                $cat = rtrim((string)$x['category'], " \\/");   // drops a stray backslash typed by mistake
                $eye = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 17 17 7M8 7h9v9"/></svg>';
                $cp = '<svg class="icon sup-ic__copy" viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/></svg><svg class="icon sup-ic__ok" viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>';
                $o .= '<article class="ft-card ft-card--tool sup-card" data-kind="supplier" data-q="' . ft_e(mb_strtolower($x['title'] . ' ' . $x['category'] . ' ' . $x['text'] . ' ' . $host)) . '">'
                    . ($logo !== '' ? '<span class="sup-card__logo"><img src="' . ft_e($logo) . '" alt="' . ft_e($x['title']) . ' logo" width="40" height="40" loading="lazy" decoding="async"></span>' : '<span class="ft-tool__mono" aria-hidden="true">' . ft_e(mb_strtoupper(mb_substr($x['title'], 0, 1))) . '</span>')
                    . '<div class="sup-card__body"><div class="sup-card__name"><h4 class="ft-card__title" title="' . ft_e($x['title']) . '">' . ft_e($x['title']) . '</h4>' . ($cat !== '' ? '<span class="sup-card__cat" title="' . ft_e($cat) . '">' . ft_e($cat) . '</span>' : '') . '</div>'
                    . ($x['text'] !== '' ? '<p class="sup-card__text">' . ft_e($x['text']) . '</p>' : '')
                    . ($host !== '' ? '<p class="sup-card__host">' . ft_e($host) . '</p>' : '') . '</div>'
                    . '<div class="sup-card__acts"><a class="sup-ic sup-ic--view" href="' . ft_e($x['url']) . '" target="_blank" rel="nofollow noopener noreferrer" aria-label="Visit the ' . ft_e($x['title']) . ' website">Visit' . $eye . '</a>'
                    . '<button type="button" class="sup-ic sup-ic--copy" data-sup-copy="' . ft_e($x['url']) . '" title="Copy link" aria-label="Copy the link to ' . ft_e($x['title']) . '">' . $cp . '</button></div>'
                    . '</article>';
            }
            $o .= '</div>';
        }
        $o .= '</section>';
    }
    $o .= '<p class="ft-none" data-ft-none="suppliers" hidden>No suppliers match your search in this country.</p></section>';
    return $o;
}
