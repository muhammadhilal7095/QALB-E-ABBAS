<?php
/* ==========================================================================
   "Show my TradingView": the screen computer (or the admin page) shares its own
   TradingView window/screen; members watch it on /stock-exchange and on the
   destinations set in Admin → Live room (/live-screen?d=ID, also embeddable on
   other websites). The video goes directly from the sharing browser to each
   viewer (WebRTC); this endpoint only passes the connection messages.
   Nobody's TradingView login is used or stored: it is a picture of the screen.

   GET                                         → {live, paused, viewers}
   POST {action:"join", host?|club?, dest?}    → my id + secret (host: admin token or screen key, viewer: club token)
   POST {action:"poll", id, secret, since}     → messages for me, host id, paused, (host) viewers + restartAt
   POST {action:"send", id, secret, to, type, data}   offer / answer / ice / restart
   POST {action:"leave"|"stop", id, secret}    stop = host ends it for everyone
   POST {action:"log", host, text}             the screen computer reports a problem (error log)
   Stores: myscreen (now), screen-sessions (history), screen-log (events + errors).
   ========================================================================== */
declare(strict_types=1);
require __DIR__ . '/_screen.php';

header('Cache-Control: no-store');

function sc_me(array $room, array $b): array {
    $p = $room['peers'][(string)($b['id'] ?? '')] ?? null;
    if (!$p) qa_json(410, ['ok' => false, 'gone' => true, 'ended' => !empty($room['ended'])]);
    if (!hash_equals($p['secret'], hash('sha256', (string)($b['secret'] ?? '')))) qa_json(403, ['ok' => false, 'error' => 'Not allowed.']);
    return $p;
}
/** Notice that the sharing browser vanished (power cut, internet, Chrome closed): log it, end the session, email once. */
function sc_check_lost(array $room): void {
    if (empty($room['hostSeen']) || !empty($room['alerted']) || sc_host($room) && (int)($room['peers'][sc_host($room)]['seen'] ?? 0) >= time() - LR_GONE) return;
    if ((int)$room['hostSeen'] >= time() - 90) return;
    $first = false;
    qa_update(SC_STORE, function (array $r) use (&$first) { if (!empty($r['hostSeen']) && empty($r['alerted'])) { $r['alerted'] = true; $first = true; } return $r; });
    if (!$first) return;
    $at = (int)$room['hostSeen'];
    sc_end_session('lost', $at);
    sc_log('error', 'The screen computer stopped sending (no contact since ' . (new DateTimeImmutable('@' . $at))->setTimezone(new DateTimeZone('Europe/London'))->format('H:i') . '). Power, internet or Chrome closed?');
    if (!empty($room['auto']) && !qa_settings()['screenOff']) qa_notify('Your live TradingView screen has stopped', "The screen computer stopped sharing your TradingView screen at about "
        . (new DateTimeImmutable('@' . $at))->setTimezone(new DateTimeZone('Europe/London'))->format('H:i, j M') . " (UK time).\n\n"
        . "Please check that computer: it should be switched on, connected to the internet, and Chrome should be open. "
        . "Open the screen-computer link on it again (or run the cloud setup again) to start.\n\n" . QA_SITE . "/admin/?tab=live\n");
}

$s = qa_settings();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $room = qa_read(SC_STORE);
    $live = false;
    foreach ((array)($room['peers'] ?? []) as $p) if (!empty($p['host']) && (int)($p['seen'] ?? 0) >= time() - LR_GONE) $live = true;
    if (!$live) sc_check_lost($room);
    qa_json(200, ['ok' => true, 'live' => $live, 'paused' => $live && (bool)$s['screenPaused'], 'viewers' => sc_viewers($room)]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') qa_json(405, ['ok' => false, 'error' => 'Method not allowed.']);
qa_check_origin();
$b = qa_read_json_body(120000);
$action = (string)($b['action'] ?? '');

// The screen server's helper (qa-screen-agent) checks in every ~10 s: reports that the server and its browser
// are running, and picks up what the admin asked for (open the TradingView screen inside the admin, restart the browser).
if ($action === 'agent') {
    if (!qa_screen_key_ok((string)($b['host'] ?? ''))) qa_json(403, ['ok' => false, 'error' => 'Not allowed.']);
    $out = [];
    qa_update('screen-agent', function (array $a) use ($b, &$out) {
        $a['seen'] = time();
        $a['browser'] = preg_replace('/[^a-z-]/', '', (string)($b['browser'] ?? ''));
        if (isset($b['viewUrl']) && preg_match('#^https://[a-z0-9.-]+:6443/$#', (string)$b['viewUrl']) && preg_match('/^[A-Za-z0-9]{8}$/', (string)($b['viewPass'] ?? ''))) {
            $a['viewUrl'] = (string)$b['viewUrl']; $a['viewPass'] = (string)$b['viewPass']; $a['viewAt'] = time(); $a['trusted'] = !empty($b['trusted']);
        }
        if (!empty($b['viewClosed'])) { $a['viewUrl'] = ''; $a['viewPass'] = ''; }
        $out = ['view' => (int)($a['viewUntil'] ?? 0) > time(), 'restart' => (int)($a['restartAt'] ?? 0)];
        return $a;
    });
    qa_json(200, ['ok' => true] + $out);
}

if ($action === 'log') {
    qa_rate_limit('screen-log', 20, 600);
    $key = (string)($b['host'] ?? '');
    if (!qa_screen_key_ok($key) && !qa_live_host_ok($key)) qa_json(403, ['ok' => false]);
    sc_log('error', 'Screen computer: ' . qa_text($b['text'] ?? '', 250));
    qa_json(200, ['ok' => true]);
}

if ($action === 'join') {
    qa_rate_limit('screen-join', 40, 600);
    $isAuto = qa_screen_key_ok((string)($b['host'] ?? ''));
    $isHost = $isAuto || qa_live_host_ok((string)($b['host'] ?? ''));
    if ($isAuto && $s['screenOff']) qa_json(423, ['ok' => false, 'off' => true, 'error' => 'Broadcasting is stopped in the admin. It starts again by itself when you press Start there.']);
    $dest = null; $member = null;
    if (!$isHost) {
        $dest = sc_dest(preg_replace('/[^a-z0-9]/', '', (string)($b['dest'] ?? 'stock')));
        if (!$dest || empty($dest['on'])) qa_json(423, ['ok' => false, 'error' => 'This live screen is switched off.']);
        if (($dest['access'] ?? 'members') !== 'everyone') {
            $member = qa_club_token_member((string)($b['club'] ?? ''));
            if (!$member) qa_json(403, ['ok' => false, 'signin' => true, 'error' => 'Please sign in with your Stock Market Club Member ID to watch.']);
        }
    }
    $secret = bin2hex(random_bytes(16)); $id = bin2hex(random_bytes(6));
    $err = null; $hostId = null; $since = 0; $prev = null; $count = 0;
    qa_update(SC_STORE, function (array $room) use (&$err, &$hostId, &$since, &$prev, &$count, $isHost, $isAuto, $member, $dest, $secret, $id) {
        if (!isset($room['peers'])) $room = sc_fresh();
        lr_sweep($room);
        if ($isHost) {
            // One sharing browser at a time: a new one takes over and everyone reconnects to it.
            $prev = $room;
            $room = sc_fresh();
            $room['auto'] = $isAuto; $room['hostSeen'] = time(); $room['restartAt'] = (int)qa_settings()['screenRestartAt'];
        } else {
            if (!sc_host($room)) { $err = 'The live screen is off right now.'; return $room; }
            if (count($room['peers']) > SC_CAP) { $err = 'The live screen is full right now. Please try again in a few minutes.'; return $room; }
        }
        $name = $isHost ? 'Host' : ($member ? trim(explode(' ', trim((string)$member['name']))[0] . ' · ' . $member['memberId']) : 'Guest');
        $room['peers'][$id] = ['id' => $id, 'secret' => hash('sha256', $secret), 'name' => $name, 'host' => $isHost, 'dest' => $dest['id'] ?? '', 'seen' => time(), 'joined' => microtime(true)];
        if (!$isHost) $room['dseen'][$dest['id']] = time();
        $since = (int)$room['seq'] + 1;
        lr_push($room, $id, '*', 'joined', null, $name);
        $hostId = sc_host($room); $count = sc_viewers($room);
        return $room;
    }, sc_fresh());
    if ($err) qa_json(423, ['ok' => false, 'error' => $err]);
    if ($isHost) {
        // History: close the previous session (taken over or dropped), open a new one.
        // History: a quick reconnect (internet break under 90 s) continues the same session; otherwise a new one starts.
        $open = $prev && empty($prev['alerted']) && !empty($prev['hostSeen']);
        if ($open && (int)$prev['hostSeen'] >= time() - 90) {
            sc_log('reconnect', 'The ' . ($isAuto ? 'screen computer' : 'admin page') . ' reconnected.');
        } else {
            if ($open) sc_end_session('replaced', (int)$prev['hostSeen']);
            qa_update('screen-sessions', function (array $l) use ($isAuto) {
                array_unshift($l, ['start' => time(), 'end' => null, 'why' => '', 'by' => $isAuto ? 'screen computer' : 'admin page', 'joins' => 0, 'peak' => 0]);
                return array_slice($l, 0, 200);
            });
            sc_log('start', 'Broadcasting started from the ' . ($isAuto ? 'screen computer' : 'admin page') . '.');
        }
    } else {
        qa_update('screen-sessions', function (array $l) use ($count) { if ($l && empty($l[0]['end'])) { $l[0]['joins']++; $l[0]['peak'] = max((int)$l[0]['peak'], $count); } return $l; });
    }
    qa_json(200, ['ok' => true, 'id' => $id, 'secret' => $secret, 'host' => $isHost, 'hostId' => $hostId, 'since' => $since, 'ice' => qa_live_ice(),
        'paused' => (bool)$s['screenPaused'], 'restartAt' => (int)$s['screenRestartAt']]);
}

if ($action === 'poll') {
    $room = qa_read(SC_STORE);
    if (!isset($room['peers'])) qa_json(410, ['ok' => false, 'gone' => true]);
    $me = sc_me($room, $b);
    if ((int)$me['seen'] < time() - 4) {
        $room = qa_update(SC_STORE, function (array $r) use ($me) {
            if (isset($r['peers'][$me['id']])) {
                $r['peers'][$me['id']]['seen'] = time();
                if (!empty($me['host'])) $r['hostSeen'] = time(); elseif ($me['dest'] ?? '') $r['dseen'][$me['dest']] = time();
            }
            lr_sweep($r);
            return $r;
        });
        if (!isset($room['peers'][$me['id']])) qa_json(410, ['ok' => false, 'gone' => true]);
    }
    if (!empty($me['host']) && !empty($room['auto']) && $s['screenOff']) qa_json(410, ['ok' => false, 'gone' => true, 'off' => true]);
    $since = (int)($b['since'] ?? 0); $msgs = [];
    foreach ((array)$room['msgs'] as $m) {
        if ($m['seq'] < $since || $m['from'] === $me['id']) continue;
        if ($m['to'] !== '*' && $m['to'] !== $me['id']) continue;
        $msgs[] = $m;
    }
    $out = ['ok' => true, 'next' => (int)$room['seq'] + 1, 'msgs' => $msgs, 'hostId' => sc_host($room), 'paused' => (bool)$s['screenPaused']];
    if (!empty($me['host'])) {
        $out['restartAt'] = (int)$s['screenRestartAt'];
        $out['viewers'] = array_values(array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name']], array_filter($room['peers'], fn($p) => empty($p['host']))));
    }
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
    $hostStop = false;
    qa_update(SC_STORE, function (array $room) use ($b, &$hostStop) {
        $id = (string)($b['id'] ?? ''); $p = $room['peers'][$id] ?? null;
        if (!$p || !hash_equals($p['secret'], hash('sha256', (string)($b['secret'] ?? '')))) return $room;
        if (!empty($p['host'])) { $hostStop = true; $room = sc_fresh(); $room['ended'] = true; return $room; }
        unset($room['peers'][$id]);
        lr_push($room, $id, '*', 'left', null, $p['name']);
        return $room;
    });
    if ($hostStop) { sc_end_session('stopped'); sc_log('stop', 'Broadcasting stopped on the sharing computer.'); }
    qa_json(200, ['ok' => true]);
}

qa_json(400, ['ok' => false, 'error' => 'Unknown action.']);
