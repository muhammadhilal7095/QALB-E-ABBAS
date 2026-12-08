<?php
/* ==========================================================================
   "Show my TradingView": the admin shares their own TradingView window (screen
   share in the browser) and signed-in Stock Market Club members watch it live
   on /stock-exchange. The video goes directly from the admin's browser to each
   member's browser (WebRTC); this endpoint only passes the connection messages.
   Nobody's TradingView login is used or stored: it is a picture of the screen.

   GET                                         → {live, viewers}
   POST {action:"join", host?|club?}           → my id + secret (host: admin token, viewer: club token)
   POST {action:"poll", id, secret, since}     → messages for me, host id, viewers (host only)
   POST {action:"send", id, secret, to, type, data}   offer / answer / ice / restart
   POST {action:"leave"|"stop", id, secret}    stop = host ends it for everyone
   ========================================================================== */
declare(strict_types=1);
require __DIR__ . '/_live.php';

const SC_STORE = 'myscreen';
const SC_CAP = 25;   // the admin's browser uploads one stream per viewer
header('Cache-Control: no-store');

function sc_host(array $room): ?string { foreach ((array)($room['peers'] ?? []) as $id => $p) if (!empty($p['host'])) return (string)$id; return null; }
function sc_me(array $room, array $b): array {
    $p = $room['peers'][(string)($b['id'] ?? '')] ?? null;
    if (!$p) qa_json(410, ['ok' => false, 'gone' => true, 'ended' => !empty($room['ended'])]);
    if (!hash_equals($p['secret'], hash('sha256', (string)($b['secret'] ?? '')))) qa_json(403, ['ok' => false, 'error' => 'Not allowed.']);
    return $p;
}
function sc_fresh(): array { return ['peers' => [], 'msgs' => [], 'seq' => 0, 'ended' => false, 'started' => time()]; }

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $room = qa_read(SC_STORE);
    $live = false; $n = 0;
    foreach ((array)($room['peers'] ?? []) as $p) {
        if ((int)($p['seen'] ?? 0) < time() - LR_GONE) continue;
        if (!empty($p['host'])) $live = true; else $n++;
    }
    // The automatic screen computer stopped without pressing Stop (power cut, internet, Chrome closed): email the team once.
    if (!$live && !empty($room['auto']) && empty($room['alerted']) && (int)($room['hostSeen'] ?? 0) < time() - 90) {
        $send = false;
        qa_update(SC_STORE, function (array $r) use (&$send) { if (!empty($r['auto']) && empty($r['alerted'])) { $r['alerted'] = true; $send = true; } return $r; });
        if ($send) qa_notify('Your live TradingView screen has stopped', "The automatic screen computer stopped sharing your TradingView screen to /stock-exchange at about "
            . (new DateTimeImmutable('@' . (int)($room['hostSeen'] ?? time())))->setTimezone(new DateTimeZone('Europe/London'))->format('H:i, j M') . " (UK time).\n\n"
            . "Please check that computer: it should be switched on, connected to the internet, and Chrome should be open. "
            . "Double-click the Qalb-E-Abbas screen launcher on it to start again.\n\n" . QA_SITE . "/admin/?tab=live\n");
    }
    qa_json(200, ['ok' => true, 'live' => $live, 'viewers' => $n]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') qa_json(405, ['ok' => false, 'error' => 'Method not allowed.']);
qa_check_origin();
$b = qa_read_json_body(120000);
$action = (string)($b['action'] ?? '');

if ($action === 'join') {
    qa_rate_limit('screen-join', 30, 600);
    $isAuto = qa_screen_key_ok((string)($b['host'] ?? ''));
    $isHost = $isAuto || qa_live_host_ok((string)($b['host'] ?? ''));
    $member = $isHost ? null : qa_club_token_member((string)($b['club'] ?? ''));
    if (!$isHost && !$member) qa_json(403, ['ok' => false, 'signin' => true, 'error' => 'Please sign in with your Stock Market Club Member ID to watch.']);
    $secret = bin2hex(random_bytes(16)); $id = bin2hex(random_bytes(6));
    $err = null; $hostId = null; $since = 0;
    qa_update(SC_STORE, function (array $room) use (&$err, &$hostId, &$since, $isHost, $isAuto, $member, $secret, $id) {
        if (!isset($room['peers'])) $room = sc_fresh();
        lr_sweep($room);
        if ($isHost) {
            // One host at a time: a new admin tab takes over and everyone reconnects to it.
            $room = sc_fresh();
            $room['auto'] = $isAuto; $room['hostSeen'] = time();
        } else {
            if (!sc_host($room)) { $err = 'The live screen is off right now.'; return $room; }
            if (count($room['peers']) > SC_CAP) { $err = 'The live screen is full right now. Please try again in a few minutes.'; return $room; }
        }
        $name = $isHost ? 'Host' : trim(explode(' ', trim((string)$member['name']))[0] . ' · ' . $member['memberId']);
        $room['peers'][$id] = ['id' => $id, 'secret' => hash('sha256', $secret), 'name' => $name, 'host' => $isHost, 'seen' => time(), 'joined' => microtime(true)];
        $since = (int)$room['seq'] + 1;
        lr_push($room, $id, '*', 'joined', null, $name);
        $hostId = sc_host($room);
        return $room;
    }, sc_fresh());
    if ($err) qa_json(423, ['ok' => false, 'error' => $err]);
    qa_json(200, ['ok' => true, 'id' => $id, 'secret' => $secret, 'host' => $isHost, 'hostId' => $hostId, 'since' => $since, 'ice' => qa_live_ice()]);
}

if ($action === 'poll') {
    $room = qa_read(SC_STORE);
    if (!isset($room['peers'])) qa_json(410, ['ok' => false, 'gone' => true]);
    $me = sc_me($room, $b);
    if ((int)$me['seen'] < time() - 4) {
        $room = qa_update(SC_STORE, function (array $r) use ($me) {
            if (isset($r['peers'][$me['id']])) { $r['peers'][$me['id']]['seen'] = time(); if (!empty($me['host'])) $r['hostSeen'] = time(); }
            lr_sweep($r);
            return $r;
        });
        if (!isset($room['peers'][$me['id']])) qa_json(410, ['ok' => false, 'gone' => true]);
    }
    $since = (int)($b['since'] ?? 0); $msgs = [];
    foreach ((array)$room['msgs'] as $m) {
        if ($m['seq'] < $since || $m['from'] === $me['id']) continue;
        if ($m['to'] !== '*' && $m['to'] !== $me['id']) continue;
        $msgs[] = $m;
    }
    $out = ['ok' => true, 'next' => (int)$room['seq'] + 1, 'msgs' => $msgs, 'hostId' => sc_host($room)];
    if (!empty($me['host'])) $out['viewers'] = array_values(array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name']], array_filter($room['peers'], fn($p) => empty($p['host']))));
    qa_json(200, $out);
}

if ($action === 'send') {
    $type = (string)($b['type'] ?? ''); $to = (string)($b['to'] ?? '');
    if (!in_array($type, ['offer', 'answer', 'ice', 'restart'], true) || !preg_match('/^[a-f0-9]{12}$/', $to)) qa_json(422, ['ok' => false, 'error' => 'Bad message.']);
    $ok = false;
    qa_update(SC_STORE, function (array $room) use (&$ok, $b, $type, $to) {
        $id = (string)($b['id'] ?? ''); $p = $room['peers'][$id] ?? null;
        if (!$p || !hash_equals($p['secret'], hash('sha256', (string)($b['secret'] ?? '')))) return $room;
        if (!isset($room['peers'][$to])) return $room;
        if (empty($p['host']) && $to !== sc_host($room)) return $room;   // viewers only talk to the host
        lr_push($room, $id, $to, $type, $b['data'] ?? null);
        $room['peers'][$id]['seen'] = time();
        $ok = true;
        return $room;
    });
    qa_json($ok ? 200 : 410, ['ok' => $ok]);
}

if ($action === 'leave' || $action === 'stop') {
    qa_update(SC_STORE, function (array $room) use ($b, $action) {
        $id = (string)($b['id'] ?? ''); $p = $room['peers'][$id] ?? null;
        if (!$p || !hash_equals($p['secret'], hash('sha256', (string)($b['secret'] ?? '')))) return $room;
        if (!empty($p['host'])) { $room = sc_fresh(); $room['ended'] = true; return $room; }
        unset($room['peers'][$id]);
        lr_push($room, $id, '*', 'left', null, $p['name']);
        return $room;
    });
    qa_json(200, ['ok' => true]);
}

qa_json(400, ['ok' => false, 'error' => 'Unknown action.']);
