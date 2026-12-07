<?php
/* Stock Market Club: which markets a visitor may open on the /stock-exchange chart.
   POST /api/club-access.php {memberId, email} → checks the member is active and returns their plan
        and a signed token (kept in the browser for 30 days).
   GET  /api/club-access.php?t=TOKEN → checks the token again (and that the membership is still active).
   Plans: basic (10 markets), advance (50), premium (all + any market). Visitors without a plan: 5. */
declare(strict_types=1);
require __DIR__ . '/_lib.php';

const CA_DAYS = 30;

function ca_plan(array $m): string {
    $k = strtolower((string)($m['planKey'] ?? ''));
    if (isset(QA_CLUB_PLANS[$k])) return $k;
    foreach (QA_CLUB_PLANS as $key => $p) if (strcasecmp((string)($m['plan'] ?? ''), $p['name']) === 0) return $key;
    return 'basic';
}
function ca_sign(string $payload): string { return substr(hash_hmac('sha256', 'club-access|' . $payload, qa_live_secret()), 0, 40); }
function ca_member(string $memberId): ?array {
    foreach (qa_read('members') as $m) if (strcasecmp((string)($m['memberId'] ?? ''), $memberId) === 0) return $m;
    return null;
}
function ca_answer(array $m, string $token): void {
    $plan = ca_plan($m);
    qa_json(200, ['ok' => true, 'plan' => $plan, 'planName' => QA_CLUB_PLANS[$plan]['name'],
        'name' => explode(' ', trim((string)$m['name']))[0], 'memberId' => $m['memberId'], 'token' => $token]);
}
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    qa_rate_limit('club-access-check', 120, 600);
    $t = (string)($_GET['t'] ?? '');
    [$payload, $mac] = array_pad(explode('.', $t, 2), 2, '');
    $d = json_decode((string)base64_decode(strtr($payload, '-_', '+/'), true), true);
    if (!is_array($d) || !hash_equals(ca_sign($payload), $mac) || (int)($d['exp'] ?? 0) < time()) qa_json(200, ['ok' => false]);
    $m = ca_member((string)($d['m'] ?? ''));
    if (!$m || ($m['status'] ?? '') !== 'active') qa_json(200, ['ok' => false, 'error' => 'Your membership is not active.']);
    ca_answer($m, $t);
}

qa_check_origin();
qa_rate_limit('club-access', 10, 600);
$b = qa_read_json_body(2000);
$id = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string)($b['memberId'] ?? '')));
$email = strtolower(trim((string)($b['email'] ?? '')));
$m = $id !== '' ? ca_member($id) : null;
if (!$m || $email === '' || !hash_equals(strtolower(trim((string)$m['email'])), $email)) {
    qa_json(200, ['ok' => false, 'error' => 'We could not find a member with this Member ID and email. Check the welcome email we sent you.']);
}
if (($m['status'] ?? '') !== 'active') qa_json(200, ['ok' => false, 'error' => 'Your membership is not active yet. It becomes active as soon as the payment is confirmed.']);
$payload = rtrim(strtr(base64_encode(json_encode(['m' => $m['memberId'], 'exp' => time() + CA_DAYS * 86400])), '+/', '-_'), '=');
ca_answer($m, $payload . '.' . ca_sign($payload));
