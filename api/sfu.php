<?php
/* ==========================================================================
   Live room through the Cloudflare Realtime SFU.
   The browser has one connection to Cloudflare. Speakers send their voice and
   video once; everyone else pulls them from Cloudflare. This file only talks to
   the Cloudflare API with the app secret (which never reaches the browser) and
   checks that the caller is in the room and allowed to do what they ask.

   POST {id, secret, op:"new"}                          → {sessionId}
   POST {id, secret, op:"publish", sdp, tracks:[{mid, kind:"a"|"v"}]}   (speakers only) → Cloudflare answer
   POST {id, secret, op:"unpublish", mids:[...]}        → stops sending (back to viewer)
   POST {id, secret, op:"pull", peers:[peerId, ...]}    → Cloudflare offer + which mid is whose
   POST {id, secret, op:"renegotiate", sdp}             → after answering Cloudflare's offer
   POST {id, secret, op:"close", mids:[...]}            → stop receiving those tracks
   ========================================================================== */
declare(strict_types=1);
require __DIR__ . '/_live.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') qa_json(405, ['ok' => false, 'error' => 'Method not allowed.']);
qa_check_origin();
if (!qa_sfu_on() || !function_exists('curl_init')) qa_json(423, ['ok' => false, 'error' => 'The live room is not using the SFU.']);
$raw = file_get_contents('php://input', false, null, 0, 200001);
$b = json_decode((string)$raw, true);
if (!is_array($b) || strlen((string)$raw) > 200000) qa_json(400, ['ok' => false, 'error' => 'Invalid request.']);
qa_rate_limit('live-sfu', 600, 600);

$store = lr_store();
$room = qa_read($store);
$id = (string)($b['id'] ?? '');
$me = $room['peers'][$id] ?? null;
if (!$me) qa_json(410, ['ok' => false, 'gone' => true, 'error' => 'You are no longer in the room.']);
if (!hash_equals((string)$me['secret'], hash('sha256', (string)($b['secret'] ?? '')))) qa_json(403, ['ok' => false, 'error' => 'Not allowed.']);
$op = (string)($b['op'] ?? '');
$sid = (string)($me['sfu'] ?? '');

/** Save something on my entry in the room (session id, published tracks). */
function sfu_save(string $store, string $id, array $set): void {
    qa_update($store, function (array $r) use ($id, $set) {
        if (isset($r['peers'][$id])) foreach ($set as $k => $v) { if ($v === null) unset($r['peers'][$id][$k]); else $r['peers'][$id][$k] = $v; }
        if (array_key_exists('pub', $set)) lr_push($r, $id, '*', 'state', null);   // others pull (or drop) my tracks on their next poll
        return $r;
    });
}
function sfu_fail(?array $j, int $code, string $what): void {
    $why = is_array($j) ? (string)($j['errorDescription'] ?? $j['errorCode'] ?? '') : '';
    qa_json(502, ['ok' => false, 'error' => $what . ($why !== '' ? ': ' . mb_substr($why, 0, 160) : ' (Cloudflare ' . $code . ')')]);
}
$sdpOk = fn($v) => is_string($v) && strlen($v) > 20 && strlen($v) < 150000 && str_starts_with($v, 'v=0');
$mids = fn($list) => array_values(array_filter(array_map('strval', (array)$list), fn($m) => preg_match('/^[0-9]{1,4}$/', $m)));

switch ($op) {
    case 'new':
        // A new connection to Cloudflare (on joining, or after the old one dropped). No body: Cloudflare wants none.
        $j = qa_sfu_call('POST', 'sessions/new', null, $code);
        if (!$j || empty($j['sessionId'])) sfu_fail($j, (int)$code, 'Could not open a connection to the video server');
        sfu_save($store, $id, ['sfu' => (string)$j['sessionId'], 'pub' => null]);
        qa_json(200, ['ok' => true, 'sessionId' => (string)$j['sessionId']]);

    case 'publish':
        if (empty($me['speaker'])) qa_json(403, ['ok' => false, 'error' => 'Only the host and invited speakers can send video and voice.']);
        if ($sid === '' || !$sdpOk($b['sdp'] ?? null)) qa_json(422, ['ok' => false, 'error' => 'Bad request.']);
        $tracks = []; $names = [];
        foreach ((array)($b['tracks'] ?? []) as $t) {
            $kind = ($t['kind'] ?? '') === 'v' ? 'v' : 'a'; $mid = (string)($t['mid'] ?? '');
            if (!preg_match('/^[0-9]{1,4}$/', $mid) || isset($names[$kind])) continue;
            $names[$kind] = $id . '-' . $kind;   // track names are tied to the person, so nobody can publish as someone else
            $tracks[] = ['location' => 'local', 'mid' => $mid, 'trackName' => $names[$kind]];
        }
        if (!$tracks) qa_json(422, ['ok' => false, 'error' => 'Nothing to send.']);
        $j = qa_sfu_call('POST', 'sessions/' . rawurlencode($sid) . '/tracks/new', ['sessionDescription' => ['type' => 'offer', 'sdp' => $b['sdp']], 'tracks' => $tracks], $code);
        if (!$j || empty($j['sessionDescription']['sdp'])) sfu_fail($j, (int)$code, 'Could not send your video');
        foreach ((array)($j['tracks'] ?? []) as $t) if (!empty($t['errorCode'])) sfu_fail($t, (int)$code, 'Could not send ' . ($t['trackName'] ?? 'a track'));
        sfu_save($store, $id, ['pub' => $names]);
        qa_json(200, ['ok' => true, 'sessionDescription' => $j['sessionDescription']]);

    case 'unpublish':
        if ($sid !== '' && ($m = $mids($b['mids'] ?? []))) qa_sfu_call('PUT', 'sessions/' . rawurlencode($sid) . '/tracks/close', ['tracks' => array_map(fn($x) => ['mid' => $x], $m), 'force' => true], $code);
        sfu_save($store, $id, ['pub' => null]);
        qa_json(200, ['ok' => true]);

    case 'pull':
        if ($sid === '') qa_json(422, ['ok' => false, 'error' => 'Bad request.']);
        $tracks = []; $who = [];
        foreach (array_slice((array)($b['peers'] ?? []), 0, 30) as $pid) {
            $pid = (string)$pid; $p = $room['peers'][$pid] ?? null;
            if (!$p || $pid === $id || empty($p['sfu']) || empty($p['pub'])) continue;   // only people in this room who are sending
            foreach ((array)$p['pub'] as $kind => $name) {
                $tracks[] = ['location' => 'remote', 'sessionId' => (string)$p['sfu'], 'trackName' => (string)$name];
                $who[(string)$name] = ['id' => $pid, 'kind' => (string)$kind];
            }
        }
        if (!$tracks) qa_json(200, ['ok' => true, 'tracks' => []]);
        $j = qa_sfu_call('POST', 'sessions/' . rawurlencode($sid) . '/tracks/new', ['tracks' => $tracks], $code);
        if (!$j) sfu_fail($j, (int)$code, 'Could not get the video');
        $out = [];
        foreach ((array)($j['tracks'] ?? []) as $t) {
            $name = (string)($t['trackName'] ?? '');
            if (!isset($who[$name]) || !empty($t['errorCode'])) continue;
            $out[] = ['mid' => (string)($t['mid'] ?? ''), 'id' => $who[$name]['id'], 'kind' => $who[$name]['kind'], 'session' => (string)($t['sessionId'] ?? '')];
        }
        qa_json(200, ['ok' => true, 'tracks' => $out, 'renegotiate' => !empty($j['requiresImmediateRenegotiation']), 'sessionDescription' => $j['sessionDescription'] ?? null]);

    case 'renegotiate':
        if ($sid === '' || !$sdpOk($b['sdp'] ?? null)) qa_json(422, ['ok' => false, 'error' => 'Bad request.']);
        $j = qa_sfu_call('PUT', 'sessions/' . rawurlencode($sid) . '/renegotiate', ['sessionDescription' => ['type' => 'answer', 'sdp' => $b['sdp']]], $code);
        if ($j === null || (int)$code >= 300 || !empty($j['errorCode'])) sfu_fail($j, (int)$code, 'Could not finish connecting the video');
        qa_json(200, ['ok' => true]);

    case 'close':
        if ($sid !== '' && ($m = $mids($b['mids'] ?? []))) qa_sfu_call('PUT', 'sessions/' . rawurlencode($sid) . '/tracks/close', ['tracks' => array_map(fn($x) => ['mid' => $x], $m), 'force' => true], $code);
        qa_json(200, ['ok' => true]);
}
qa_json(422, ['ok' => false, 'error' => 'Unknown request.']);
