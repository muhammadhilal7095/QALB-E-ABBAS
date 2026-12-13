<?php
/* GET /api/live-alerts.php?u=<token>: stop the "We're live now" emails (link at the bottom of each email). */
declare(strict_types=1);
require __DIR__ . '/_live.php';

qa_rate_limit('live-alerts', 30, 600);
$t = preg_replace('/[^a-f0-9]/', '', (string)($_GET['u'] ?? ''));
$done = false;
if (strlen($t) === 32) {
    qa_update('live-subs', function (array $d) use ($t, &$done) {
        foreach ($d['people'] ?? [] as $k => $p) if (hash_equals((string)$p['token'], $t)) { $d['people'][$k]['alerts'] = false; $done = true; }
        return $d;
    }, ['people' => [], 'lastSent' => 0]);
}
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
$msg = $done ? 'You will no longer get “We’re live now” emails from Qalb-E-Abbas.' : 'This link is not valid or has already been used.';
echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Live alerts | Qalb-E-Abbas</title>'
   . '<style>body{font:16px/1.6 system-ui,sans-serif;background:#0B1424;color:#E2E8F0;display:grid;place-items:center;min-height:100vh;margin:0;padding:20px}main{max-width:440px;text-align:center}a{color:#93C5FD}</style></head>'
   . '<body><main><h1>Live alerts</h1><p>' . htmlspecialchars($msg) . '</p><p><a href="/live">Go to the live room</a> · <a href="/">Home</a></p></main></body></html>';
