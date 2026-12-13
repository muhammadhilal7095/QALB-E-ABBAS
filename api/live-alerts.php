<?php
/* POST /api/live-alerts.php {name, email}: subscribe to "We're live now" emails.
   GET  /api/live-alerts.php?u=<token>: stop them (link at the bottom of each email). */
declare(strict_types=1);
require __DIR__ . '/_live.php';

qa_rate_limit('live-alerts', 30, 600);

// POST {name, email}: the Subscribe button on /live and /stock-exchange → "We're live now" emails.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    qa_check_origin();
    $b = qa_read_json_body(4000);
    $name = trim(preg_replace('/\s+/u', ' ', preg_replace('/[<>]/', '', qa_text($b['name'] ?? '', 40))));
    $err = lr_name_error($name);
    if ($err) qa_json(422, ['ok' => false, 'field' => 'name', 'error' => $err]);
    $email = trim(qa_text($b['email'] ?? '', 120));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) qa_json(422, ['ok' => false, 'field' => 'email', 'error' => 'Please enter your email address.']);
    lr_person_save($name, $email, true, false, true);
    qa_json(200, ['ok' => true, 'message' => "You're subscribed. We'll email you when we go live."]);
}
$t = preg_replace('/[^a-f0-9]/', '', (string)($_GET['u'] ?? ''));
$done = false;
if (strlen($t) === 32) {
    qa_update('live-subs', function (array $d) use ($t, &$done) {
        foreach ($d['people'] ?? [] as $k => $p) if (hash_equals((string)$p['token'], $t)) { $d['people'][$k]['alerts'] = false; $d['people'][$k]['unsub'] = time(); $done = true; }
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
