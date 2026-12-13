<?php
/* GET /api/reviews.php — approved reviews for the review sections on the website. */
declare(strict_types=1);
require __DIR__ . '/_lib.php';

$out = [];
foreach (qa_read('reviews') as $r) {
    if (($r['status'] ?? '') !== 'approved') continue;
    // Country shown with its proper name and flag, even if the visitor typed it in lower case or with a typo.
    $code = ($r['flag'] ?? '') ?: qa_country_flag((string)($r['country'] ?? ''));
    $country = $r['country'] ? qa_country_name($code, (string)$r['country']) : '';
    $out[$r['page'] ?: 'students'][] = [
        'name' => $r['name'], 'country' => $country ?: null, 'flag' => $code ?: null,
        'service' => $r['service'] ? qa_brand_case((string)$r['service']) : null, 'rating' => (int)$r['rating'], 'text' => $r['text'],
        'photo' => $r['photo'] ? '/api/review-photo.php?id=' . rawurlencode($r['id']) . '&v=' . substr(md5((string)$r['photo']), 0, 8) : null,
        'featured' => !empty($r['featured']),
    ];
}
foreach ($out as &$list) usort($list, fn($a, $b) => (int)$b['featured'] <=> (int)$a['featured']);
unset($list);
header('Cache-Control: public, max-age=60');
$s = qa_settings();
qa_json(200, ['ok' => true, 'hideSamples' => (bool)$s['hideSamples'], 'hiddenSamples' => array_values((array)$s['hiddenSampleKeys']), 'reviews' => (object)$out]);
