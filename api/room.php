<?php
/* ==========================================================================
   Qalb-E-Abbas Live — signalling for the own video app (/live).
   Browsers send audio/video DIRECTLY to each other (WebRTC). This endpoint only
   passes the small connection messages (offer / answer / ICE), chat, reactions
   and host commands, and keeps the list of people in the room.

   POST {action:"join", name, email, alerts?, host?}            → my id + secret, room state
   POST {action:"poll", id, secret, since}      → new messages for me + people
   POST {action:"send", id, secret, to, type, data}
   POST {action:"state", id, secret, hand?, mic?, cam?, share?}
   POST {action:"host", id, secret, op, target?}  (host only)
   POST {action:"leave", id, secret}
   One JSON file per room; people who stop polling for 20 s are removed.
   ========================================================================== */
declare(strict_types=1);
require __DIR__ . '/_live.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') qa_json(405, ['ok' => false, 'error' => 'Method not allowed.']);
qa_check_origin();
$raw = file_get_contents('php://input', false, null, 0, 120001);
$b = json_decode((string)$raw, true);
if (!is_array($b) || strlen((string)$raw) > 120000) qa_json(400, ['ok' => false, 'error' => 'Invalid request.']);

$s = qa_settings();
$store = lr_store();
$mode = lr_mode();
$cap = max(2, min(qa_sfu_on() ? 300 : 100, (int)$s['liveCap']));   // through the SFU the host sends once, so more people fit
$action = (string)($b['action'] ?? '');
$now = time();

/* Privacy: viewers don't see each other's names. Everyone but the host shows up to them as "Guest N"
   (a number given on joining); the host keeps their name and every person sees their own name. The host
   sees everyone's real names. Done here, so the names never reach other viewers' browsers. */
function lr_guest_name(array $room, string $id): string {
    $n = $room['peers'][$id]['num'] ?? null;
    return $n ? 'Guest ' . $n : 'A guest';
}
function lr_shown(array $pub, array $room, array $me): array {
    if (!empty($me['host']) || $pub['id'] === $me['id'] || !empty($pub['host'])) return $pub;
    $pub['name'] = lr_guest_name($room, $pub['id']);
    return $pub;
}
function lr_peers_for(array $room, array $me): array {
    return array_values(array_map(fn($p) => lr_shown(lr_public($p), $room, $me), (array)$room['peers']));
}
function lr_msg_for(array $m, array $room, array $me): array {
    if (!empty($me['host']) || $m['from'] === $me['id']) return $m;
    $p = $room['peers'][$m['from']] ?? null;
    if ($p && !empty($p['host'])) return $m;
    if (!$p && substr((string)$m['name'], -6) === '(Host)') return $m;
    $m['name'] = lr_guest_name($room, (string)$m['from']);
    return $m;
}

/** Check id + secret; returns the peer or stops with an error. */
function lr_me(array $room, array $b): array {
    $id = (string)($b['id'] ?? '');
    $p = $room['peers'][$id] ?? null;
    if (!$p) qa_json(410, ['ok' => false, 'gone' => true, 'kicked' => in_array($id, (array)($room['kicked'] ?? []), true), 'ended' => !empty($room['ended']), 'error' => 'You are no longer in the room.']);
    if (!hash_equals($p['secret'], hash('sha256', (string)($b['secret'] ?? '')))) qa_json(403, ['ok' => false, 'error' => 'Not allowed.']);
    return $p;
}

// ---------- join ----------
if ($action === 'join') {
    qa_rate_limit('live-room-join', 20, 600);
    $name = trim(preg_replace('/[<>]/', '', qa_text($b['name'] ?? '', 40)));
    if (mb_strlen($name) < 2) qa_json(422, ['ok' => false, 'error' => 'Please enter your name to join.']);
    $isHost = qa_live_host_ok((string)($b['host'] ?? ''));
    if (!$isHost) {   // guests: their own full name and an email address
        $nameErr = lr_name_error($name);
        if ($nameErr) qa_json(422, ['ok' => false, 'field' => 'name', 'error' => $nameErr]);
        $email = trim(qa_text($b['email'] ?? '', 120));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) qa_json(422, ['ok' => false, 'field' => 'email', 'error' => 'Please enter your email address.']);
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        lr_person_save($name, $email, true);   // joining also subscribes to "we're live" emails (notice under the Join button)
    }
    $secret = bin2hex(random_bytes(16));
    do $id = bin2hex(random_bytes(6)); while (ctype_digit($id));   // always a letter in it: all-digit ids become number keys in PHP arrays
    $err = null; $out = null;
    qa_update($store, function (array $room) use (&$err, &$out, $name, $isHost, $secret, $id, $mode, $cap) {
        if (!$room || !isset($room['peers'])) $room = lr_fresh();
        lr_sweep($room);
        if (!$room['peers']) lr_start($room);   // empty room: start a new session (clears old chat)
        if (!$isHost && !empty($room['locked'])) { $err = 'The host has locked the room. Please try again later.'; return $room; }
        if (!$isHost && count($room['peers']) >= $cap) { $err = 'The room is full right now. Please try again in a few minutes.'; return $room; }
        if ($isHost) $room['ended'] = false;
        $room['n'] = (int)($room['n'] ?? 0) + 1;   // this person's guest number for the session
        $room['peers'][$id] = ['num' => $room['n'], 'id' => $id, 'secret' => hash('sha256', $secret), 'name' => $isHost ? $name . ' (Host)' : $name, 'host' => $isHost,
            'speaker' => $isHost || $mode === 'meeting', 'hand' => false, 'mic' => false, 'cam' => false, 'share' => false, 'seen' => time(), 'joined' => microtime(true)];
        $room['hostIn'] = $room['hostIn'] || $isHost;
        lr_log($room, 'join', ['id' => $id, 'name' => $room['peers'][$id]['name'], 'host' => $isHost, 'count' => count($room['peers'])]);
        $sinceSeq = (int)$room['seq'];
        lr_push($room, $id, '*', 'joined', null, $room['peers'][$id]['name']);
        // chat so far: the host sees everything; guests see only the host's messages
        $chat = array_values(array_filter($room['msgs'], fn($m) => $m['type'] === 'chat' && ($isHost || $m['to'] === '*')));
        $meP = $room['peers'][$id];
        $out = ['since' => $sinceSeq + 1, 'chat' => array_map(fn($m) => lr_msg_for($m, $room, $meP), array_slice($chat, -LR_CHAT_KEEP)), 'peers' => lr_peers_for($room, $meP),
            'locked' => !empty($room['locked']), 'started' => $room['started']];
        return $room;
    }, lr_fresh());
    lr_flush();
    if ($err) qa_json(423, ['ok' => false, 'error' => $err]);
    if ($isHost) lr_alert_later();   // host is in: email the people who asked to be told (once per 12 hours)
    qa_json(200, ['ok' => true, 'id' => $id, 'secret' => $secret, 'host' => $isHost, 'speaker' => $isHost || $mode === 'meeting', 'mode' => $mode,
        'title' => (string)$s['liveTitle'], 'ice' => qa_live_ice(), 'sfu' => qa_sfu_on(),
        'yt' => qa_yt_embed($isHost)] + $out);   // big sessions: the YouTube Live (muted for the host, so it doesn't echo)
}

// ---------- poll (about once a second per person) ----------
if ($action === 'poll') {
    $room = qa_read($store);
    if (!isset($room['peers'])) qa_json(410, ['ok' => false, 'gone' => true, 'error' => 'The session has ended.']);
    $me = lr_me($room, $b);
    // Write only every few seconds (heartbeat + clean-up), so polling stays light.
    if ((int)$me['seen'] < $now - 4) {
        qa_update($store, function (array $r) use ($me) {
            if (isset($r['peers'][$me['id']])) $r['peers'][$me['id']]['seen'] = time();
            lr_sweep($r);
            return $r;
        });
        lr_flush();
        $room = qa_read($store);
    }
    $since = (int)($b['since'] ?? 0);
    $msgs = [];
    foreach ((array)$room['msgs'] as $m) {
        if ($m['seq'] < $since || $m['from'] === $me['id']) continue;
        if ($m['to'] === 'hosts' ? empty($me['host']) : ($m['to'] !== '*' && $m['to'] !== $me['id'])) continue;
        $msgs[] = lr_msg_for($m, $room, $me);
    }
    qa_json(200, ['ok' => true, 'next' => (int)$room['seq'] + 1, 'msgs' => $msgs, 'peers' => lr_peers_for($room, $me),
        'locked' => !empty($room['locked']), 'ended' => !empty($room['ended']), 'mode' => $mode]);
}

// ---------- send a message (connection data, chat, reaction) ----------
if ($action === 'send') {
    $type = (string)($b['type'] ?? '');
    if (!in_array($type, ['offer', 'answer', 'ice', 'chat', 'react', 'restart'], true)) qa_json(422, ['ok' => false, 'error' => 'Unknown message.']);
    $to = (string)($b['to'] ?? '*');
    $data = $b['data'] ?? null;
    if ($type === 'chat') qa_rate_limit('live-room-chat', 20, 60);   // stop chat spam: 20 messages a minute per visitor
    if ($type === 'react') qa_rate_limit('live-room-react', 60, 60);
    if ($type === 'chat') { $data = is_string($data) ? qa_text($data, 500) : ''; if ($data === '') qa_json(422, ['ok' => false, 'error' => 'Empty message.']); $to = '*'; }
    if ($type === 'react') { $data = in_array($data, ['👍', '👏', '❤️', '😂', '😮', '🎉', '🔥', '🙏'], true) ? $data : '👍'; $to = '*'; }
    if (in_array($type, ['offer', 'answer', 'ice', 'restart'], true) && !preg_match('/^[a-f0-9]{12}$/', $to)) qa_json(422, ['ok' => false, 'error' => 'Bad target.']);
    $ok = false;
    qa_update($store, function (array $room) use (&$ok, $b, $type, $to, $data) {
        $id = (string)($b['id'] ?? '');
        $p = $room['peers'][$id] ?? null;
        if (!$p || !hash_equals($p['secret'], hash('sha256', (string)($b['secret'] ?? '')))) return $room;
        if ($type === 'chat' && empty($p['host'])) $to = 'hosts';   // guests' chat messages are seen by the host only
        if ($to !== '*' && $to !== 'hosts' && !isset($room['peers'][$to])) return $room;
        lr_push($room, $id, $to, $type, $data, $p['name']);
        if ($type === 'chat') lr_log($room, 'chat', ['name' => $p['name'], 'text' => $data]);
        $room['peers'][$id]['seen'] = time();
        $ok = true;
        return $room;
    });
    lr_flush();
    qa_json($ok ? 200 : 410, ['ok' => $ok]);
}

// ---------- my state: hand, mic, camera, screen share ----------
if ($action === 'state') {
    $ok = false;
    qa_update($store, function (array $room) use (&$ok, $b) {
        $id = (string)($b['id'] ?? '');
        $p = $room['peers'][$id] ?? null;
        if (!$p || !hash_equals($p['secret'], hash('sha256', (string)($b['secret'] ?? '')))) return $room;
        foreach (['hand', 'mic', 'cam', 'share'] as $k) if (array_key_exists($k, $b)) $room['peers'][$id][$k] = (bool)$b[$k];
        $room['peers'][$id]['cam'] = false;   // voice-only room: no camera for anyone
        if (empty($room['peers'][$id]['host'])) $room['peers'][$id]['share'] = false;   // only the host shares the screen
        if (!$room['peers'][$id]['speaker']) { $room['peers'][$id]['mic'] = false; $room['peers'][$id]['cam'] = false; $room['peers'][$id]['share'] = false; }
        $room['peers'][$id]['seen'] = time();
        lr_push($room, $id, '*', 'state', null);
        $ok = true;
        return $room;
    });
    qa_json($ok ? 200 : 410, ['ok' => $ok]);
}

// ---------- host controls ----------
if ($action === 'host') {
    $op = (string)($b['op'] ?? '');
    $target = (string)($b['target'] ?? '');
    $err = null;
    qa_update($store, function (array $room) use (&$err, $b, $op, $target) {
        $id = (string)($b['id'] ?? '');
        $p = $room['peers'][$id] ?? null;
        if (!$p || !hash_equals($p['secret'], hash('sha256', (string)($b['secret'] ?? ''))) || empty($p['host'])) { $err = 'Only the host can do this.'; return $room; }
        $err = lr_host_op($room, $id, $op, $target);
        return $room;
    });
    lr_flush();
    if ($op === 'end' && !$err) qa_update('settings', function (array $st) { $st['liveOn'] = false; return $st; });
    qa_json($err ? 403 : 200, ['ok' => !$err, 'error' => $err]);
}

// ---------- leave ----------
if ($action === 'leave') {
    qa_update($store, function (array $room) use ($b) {
        $id = (string)($b['id'] ?? '');
        $p = $room['peers'][$id] ?? null;
        if (!$p || !hash_equals($p['secret'], hash('sha256', (string)($b['secret'] ?? '')))) return $room;
        unset($room['peers'][$id]);
        lr_push($room, $id, '*', 'left', null, $p['name']);
        lr_log($room, 'left', ['id' => $id]);
        $room['hostIn'] = (bool)array_filter((array)$room['peers'], fn($x) => !empty($x['host']));
        if (!$room['peers']) { lr_log($room, 'end', ['by' => 'empty']); lr_relay_clear(); }
        return $room;
    });
    lr_flush();
    qa_json(200, ['ok' => true]);
}

qa_json(400, ['ok' => false, 'error' => 'Unknown action.']);
