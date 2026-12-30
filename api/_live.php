<?php
/* ==========================================================================
   Shared code for the live room (own WebRTC app at /live).
   Used by api/room.php (the browsers), api/live.php (status for the website)
   and admin/index.php (Admin → Live room).

   Stores (private data folder):
     liveroom-<room>  people in the room now + recent messages
     live-sessions    history: each session's people, peak, chat (newest first, last 100)
   Schedule of upcoming sessions: settings['liveSchedule'].
   ========================================================================== */
declare(strict_types=1);
require_once __DIR__ . '/_lib.php';

const LR_GONE = 20;        // seconds without a poll → left
const LR_KEEP = 400;       // most messages kept in the room file
const LR_CHAT_KEEP = 60;   // chat lines new people see
const LR_HISTORY = 100;    // sessions kept in the history
const LR_HISTORY_CHAT = 3000;

function lr_store(): string { return 'liveroom-' . (preg_replace('/[^a-z0-9-]/', '', strtolower((string)qa_settings()['liveRoom'])) ?: 'trading-room'); }
// Always "show": only the host and the people the host allows ("Invite to speak") can use camera and microphone.
function lr_mode(): string { return 'show'; }

/* ---------- Moderators (Admin → Live room → Moderators) ----------
   Store "live-mods": [{id, name, email, key, added}]. Each moderator opens /live?mod=<key>.
   In the room a moderator can only: let waiting people in (or turn them away), invite viewers to speak,
   make speakers viewers again and lower hands. Removing them in the admin stops the link at once. */
const LR_MOD_OPS = ['admit', 'deny', 'admitAll', 'speaker', 'viewer', 'lowerHand'];
const LR_WAIT_GONE = 30;   // a waiting person who stops asking for 30 s has left
function lr_mods(): array { return array_values(array_filter((array)qa_read('live-mods'), 'is_array')); }
function lr_mod_by_key(string $key): ?array {
    if (!preg_match('/^[a-f0-9]{32}$/', $key)) return null;
    foreach (lr_mods() as $m) if (hash_equals((string)($m['key'] ?? ''), $key)) return $m;
    return null;
}
/* Moderators can also join with the email the admin added for them: the first time on a device a 6-digit code is
   emailed to that address (so nobody can become a moderator just by typing their email). After the code, the browser
   keeps the moderator's key and next time joins as moderator straight away. "New link" / "Remove" in the admin cancels it. */
const LR_CODE_TTL = 600;   // the code works for 10 minutes
function lr_mod_by_email(string $email): ?array {
    $e = mb_strtolower(trim($email));
    if ($e === '') return null;
    foreach (lr_mods() as $m) if ($e === mb_strtolower(trim((string)($m['email'] ?? '')))) return $m;
    return null;
}
/** Email a new code to the moderator. Returns an error message or null. At most one code a minute. */
function lr_mod_code_send(array $mod): ?string {
    $code = (string)random_int(100000, 999999); $err = null;
    qa_update('live-mods', function (array $list) use ($mod, $code, &$err) {
        foreach ($list as $i => $m) if (is_array($m) && ($m['id'] ?? '') === $mod['id']) {
            if ((int)($m['codeSent'] ?? 0) > time() - 60) { $err = 'wait'; return $list; }
            $list[$i]['code'] = hash('sha256', $code . '|' . $m['key']); $list[$i]['codeExp'] = time() + LR_CODE_TTL; $list[$i]['codeTries'] = 0; $list[$i]['codeSent'] = time();
        }
        return $list;
    });
    if ($err === 'wait') return null;   // a code was sent less than a minute ago: use that one
    $ok = qa_mail((string)$mod['email'], 'Your Qalb-E-Abbas live room code: ' . $code,
        "Hi " . explode(' ', trim((string)$mod['name']))[0] . ",\n\nYour code to join the live room as a moderator:\n\n    $code\n\nEnter it on the join page. It works for 10 minutes.\n"
        . "If you didn't try to join the live room, ignore this email.\n\nQalb-E-Abbas\n" . QA_SITE . "/live\n");
    return $ok ? null : 'We couldn\'t send the code email right now. Please try again in a minute, or ask the admin for your moderator link.';
}
/** Check a code the moderator typed (5 tries per code). */
function lr_mod_code_ok(array $mod, string $code): bool {
    $code = preg_replace('/\D/', '', $code); $ok = false;
    qa_update('live-mods', function (array $list) use ($mod, $code, &$ok) {
        foreach ($list as $i => $m) if (is_array($m) && ($m['id'] ?? '') === $mod['id']) {
            if (empty($m['code']) || (int)($m['codeExp'] ?? 0) < time() || (int)($m['codeTries'] ?? 0) >= 5) return $list;
            $list[$i]['codeTries'] = (int)($m['codeTries'] ?? 0) + 1;
            if (strlen($code) === 6 && hash_equals((string)$m['code'], hash('sha256', $code . '|' . $m['key']))) { $ok = true; unset($list[$i]['code'], $list[$i]['codeExp'], $list[$i]['codeTries']); }
        }
        return $list;
    });
    return $ok;
}

/** Waiting room on? (Admin → Live room → Waiting room). Guests then wait until the host, a moderator or the admin lets them in. */
function lr_wait_on(): bool { return !empty(qa_settings()['liveWait']); }
/** People waiting to be let in (oldest first): only for the host, moderators and the admin. */
function lr_wait_list(array $room): array {
    $out = [];
    foreach ((array)($room['wait'] ?? []) as $w) if (($w['st'] ?? '') === '' && (int)$w['seen'] > time() - LR_WAIT_GONE) $out[] = ['id' => (string)$w['id'], 'name' => (string)$w['name'], 'at' => (int)$w['at']];
    usort($out, fn($a, $b) => $a['at'] <=> $b['at']);
    return $out;
}

function lr_public(array $p): array {
    return ['id' => $p['id'], 'name' => $p['name'], 'host' => !empty($p['host']), 'mod' => !empty($p['mod']), 'speaker' => !empty($p['speaker']),
        'hand' => !empty($p['hand']), 'mic' => !empty($p['mic']), 'cam' => !empty($p['cam']), 'share' => !empty($p['share']), 'joined' => $p['joined'],
        // Cloudflare SFU: the session this person's media is published on, and the track names others can pull
        'sfu' => $p['sfu'] ?? null, 'pub' => $p['pub'] ?? null];
}
function lr_push(array &$room, string $from, string $to, string $type, $data, string $name = ''): void {
    $room['seq'] = (int)($room['seq'] ?? 0) + 1;
    $room['msgs'][] = ['seq' => $room['seq'], 'from' => $from, 'to' => $to, 'type' => $type, 'data' => $data, 'name' => $name, 'at' => time()];
    // Keep the file small: connection messages live 60 s; chat keeps the last lines.
    $cut = time() - 60; $chat = 0;
    foreach ($room['msgs'] as $m) if ($m['type'] === 'chat') $chat++;
    $seen = 0;
    $room['msgs'] = array_values(array_filter($room['msgs'], function ($m) use ($cut, $chat, &$seen) {
        if ($m['type'] === 'chat') { $seen++; return $seen > $chat - LR_CHAT_KEEP; }
        return $m['at'] >= $cut;
    }));
    if (count($room['msgs']) > LR_KEEP) $room['msgs'] = array_slice($room['msgs'], -LR_KEEP);
}
function lr_fresh(): array {
    return ['peers' => [], 'msgs' => [], 'seq' => 0, 'locked' => false, 'ended' => false, 'hostIn' => false, 'started' => time(), 'session' => '', 'kicked' => [], 'wait' => []];
}
/** Remove people who stopped polling; ends the session in the history when the room becomes empty. */
function lr_sweep(array &$room): bool {
    $changed = false;
    foreach ((array)$room['peers'] as $id => $p) {
        $id = (string)$id;   // PHP turns an all-digit id ("253689372796") into a number key
        if ((int)$p['seen'] < time() - LR_GONE) {
            unset($room['peers'][$id]);
            lr_push($room, $id, '*', 'left', null, $p['name']);
            lr_log($room, 'left', ['id' => $id, 'at' => (int)$p['seen']]);
            $changed = true;
        }
    }
    foreach ((array)($room['wait'] ?? []) as $id => $w) if ((int)($w['seen'] ?? 0) < time() - LR_WAIT_GONE) { unset($room['wait'][$id]); $changed = true; }
    $room['hostIn'] = (bool)array_filter((array)$room['peers'], fn($p) => !empty($p['host']));
    if ($changed && !$room['peers']) { lr_log($room, 'end', ['by' => 'empty']); lr_relay_clear(); }
    return $changed;
}
/** Delete the backup-mode voice pieces of the room (api/relay.php): called when the room empties or a session starts/ends. */
function lr_relay_clear(): void {
    foreach ((array)glob(qa_data_dir() . '/relay/' . lr_store() . '/*', GLOB_ONLYDIR) as $d) {
        foreach ((array)glob("$d/*") as $f) @unlink($f);
        @rmdir($d);
    }
}
/** Start a new session in an empty room. */
function lr_start(array &$room): void {
    if (!empty($room['session'])) lr_log($room, 'end', ['by' => 'empty']);
    $wait = (array)($room['wait'] ?? []);   // people already waiting for the host keep their place
    $room = lr_fresh();
    $room['wait'] = $wait;
    $room['session'] = qa_id();
    lr_relay_clear();
    // Title: the scheduled session happening now (from 1 hour before to 3 hours after its start), else the default.
    $title = (string)qa_settings()['liveTitle'];
    foreach (lr_upcoming(5) as $u) if ($u['at'] <= time() + 3600 && $u['title'] !== '') { $title = $u['title']; break; }
    lr_log($room, 'start', ['title' => $title, 'mode' => lr_mode()]);
}

/**
 * Host controls, used by the host in the room (from = their id) and by the admin (from = 'admin').
 * Returns an error message or null.
 */
function lr_host_op(array &$room, string $from, string $op, string $target): ?string {
    $t = $room['peers'][$target] ?? null;
    switch ($op) {
        case 'mute':      if ($t) lr_push($room, $from, $target, 'cmd', 'mute'); break;
        case 'muteAll':   foreach ($room['peers'] as $pid => $x) if ((string)$pid !== $from && empty($x['host'])) lr_push($room, $from, (string)$pid, 'cmd', 'mute'); break;
        case 'camOff':    if ($t) lr_push($room, $from, $target, 'cmd', 'camOff'); break;
        case 'lowerHand': if ($t) { $room['peers'][$target]['hand'] = false; lr_push($room, $from, '*', 'state', null); } break;
        case 'lowerAll':  foreach ($room['peers'] as $pid => $x) $room['peers'][$pid]['hand'] = false; lr_push($room, $from, '*', 'state', null); break;
        case 'speaker':   if ($t) { $room['peers'][$target]['speaker'] = true; $room['peers'][$target]['hand'] = false; lr_push($room, $from, $target, 'cmd', 'speaker'); lr_push($room, $from, '*', 'state', null); } break;
        case 'viewer':    if ($t && empty($t['host'])) { $room['peers'][$target]['speaker'] = false; foreach (['mic', 'cam', 'share'] as $k) $room['peers'][$target][$k] = false; unset($room['peers'][$target]['pub']); lr_push($room, $from, $target, 'cmd', 'viewer'); lr_push($room, $from, '*', 'state', null); } break;
        case 'kick':
            if ($t && ($from === 'admin' || empty($t['host']))) {
                unset($room['peers'][$target]);
                $room['kicked'][] = $target; $room['kicked'] = array_slice((array)$room['kicked'], -50);
                lr_push($room, $from, '*', 'left', null, $t['name']);
                lr_log($room, 'left', ['id' => $target, 'kicked' => true]);
                $room['hostIn'] = (bool)array_filter((array)$room['peers'], fn($p) => !empty($p['host']));
                if (!$room['peers']) lr_log($room, 'end', ['by' => 'empty']);
            }
            break;
        case 'admit':     if (isset($room['wait'][$target]) && $room['wait'][$target]['st'] === '') { $room['wait'][$target]['st'] = 'ok'; lr_push($room, $from, 'hosts', 'state', null); } break;
        case 'deny':      if (isset($room['wait'][$target])) { $room['wait'][$target]['st'] = 'no'; lr_push($room, $from, 'hosts', 'state', null); } break;
        case 'admitAll':  foreach ((array)($room['wait'] ?? []) as $wid => $w) if ($w['st'] === '') $room['wait'][$wid]['st'] = 'ok'; lr_push($room, $from, 'hosts', 'state', null); break;
        case 'lock':      $room['locked'] = true; lr_push($room, $from, '*', 'state', null); break;
        case 'unlock':    $room['locked'] = false; lr_push($room, $from, '*', 'state', null); break;
        case 'end':
            $room['ended'] = true; $room['peers'] = []; $room['wait'] = []; $room['hostIn'] = false; lr_relay_clear();
            lr_push($room, $from, '*', 'ended', null);
            lr_log($room, 'end', ['by' => $from === 'admin' ? 'admin' : 'host']);
            break;
        default: return 'Unknown action.';
    }
    return null;
}

// ---------------------------------------------------------------------------
// Session history. Events are collected while the room file is locked and
// written afterwards with lr_flush(), so the two files are never locked together.
// ---------------------------------------------------------------------------
$GLOBALS['LR_LOG'] = [];
function lr_log(array $room, string $type, array $d = []): void {
    $sid = (string)($room['session'] ?? '');
    if ($sid !== '') $GLOBALS['LR_LOG'][] = [$sid, $type, $d, (int)($d['at'] ?? time())];
}
function lr_flush(): void {
    $events = $GLOBALS['LR_LOG']; $GLOBALS['LR_LOG'] = [];
    if (!$events) return;
    qa_update('live-sessions', function (array $list) use ($events) {
        foreach ($events as [$sid, $type, $d, $at]) {
            $i = null;
            foreach ($list as $k => $s) if (($s['id'] ?? '') === $sid) { $i = $k; break; }
            if ($type === 'start') {
                if ($i === null) array_unshift($list, ['id' => $sid, 'title' => $d['title'] ?? '', 'mode' => $d['mode'] ?? 'show', 'started' => $at, 'ended' => null,
                    'endedBy' => '', 'peak' => 0, 'joins' => 0, 'people' => [], 'chat' => []]);
                continue;
            }
            if ($i === null) continue;
            $s = $list[$i];
            $s['people'] = (array)($s['people'] ?? []);
            switch ($type) {
                case 'join':
                    $s['joins'] = (int)$s['joins'] + 1;
                    $s['people'][$d['id']] = ['name' => $d['name'], 'host' => !empty($d['host']), 'joined' => $at, 'left' => null];
                    if (count($s['people']) > 1000) $s['people'] = array_slice($s['people'], -1000, null, true);
                    $s['peak'] = max((int)$s['peak'], (int)($d['count'] ?? 0));
                    break;
                case 'left':
                    if (isset($s['people'][$d['id']]) && empty($s['people'][$d['id']]['left'])) {
                        $s['people'][$d['id']]['left'] = $at;
                        if (!empty($d['kicked'])) $s['people'][$d['id']]['removed'] = true;
                    }
                    break;
                case 'chat':
                    $s['chat'][] = ['name' => $d['name'], 'text' => $d['text'], 'at' => $at];
                    if (count($s['chat']) > LR_HISTORY_CHAT) $s['chat'] = array_slice($s['chat'], -LR_HISTORY_CHAT);
                    break;
                case 'end':
                    if (empty($s['ended'])) {
                        foreach ($s['people'] as $pid => $p) if (empty($p['left'])) $s['people'][$pid]['left'] = $at;
                        $s['ended'] = $at; $s['endedBy'] = (string)($d['by'] ?? '');
                    }
                    break;
            }
            $list[$i] = $s;
        }
        return array_slice($list, 0, LR_HISTORY);
    });
}

// ---------------------------------------------------------------------------
// Schedule (Admin → Live room → Upcoming sessions)
// ---------------------------------------------------------------------------
function lr_tz(): DateTimeZone { return new DateTimeZone('Europe/London'); }
function lr_ts(string $local): ?int {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $local)) return null;
    try { return (new DateTimeImmutable($local, lr_tz()))->getTimestamp(); } catch (Throwable $e) { return null; }
}
/** Upcoming sessions (soonest first). A session stays "upcoming" until 3 hours after its start. */
function lr_upcoming(int $limit = 10): array {
    $s = qa_settings();
    $out = [];
    foreach ((array)($s['liveSchedule'] ?? []) as $row) {
        $ts = lr_ts((string)($row['at'] ?? ''));
        if ($ts && $ts > time() - 3 * 3600) $out[] = ['id' => (string)$row['id'], 'at' => $ts, 'title' => (string)($row['title'] ?? ''), 'note' => (string)($row['note'] ?? '')];
    }
    // The single "Next session" field from before still counts.
    $ts = lr_ts((string)$s['liveNext']);
    if ($ts && $ts > time() - 3 * 3600) $out[] = ['id' => 'next', 'at' => $ts, 'title' => (string)$s['liveTitle'], 'note' => ''];
    usort($out, fn($a, $b) => $a['at'] <=> $b['at']);
    return array_slice($out, 0, $limit);
}

/* ---------- Live alerts: people who joined /live with name + email ----------
   Store "live-subs": { people: { <email lower>: {name, email, token, first, last, joins, alerts, alertsAt} }, lastSent: ts }
   Everyone who joins is listed (Admin → Live room). Only people who ticked "Email me when you go live"
   (alerts = true) get the email, once per live session at most every LR_ALERT_GAP seconds. */
const LR_ALERT_GAP = 43200;   // 12 hours: at most one "we're live" email per day-part
const LR_ALERT_MAX = 500;     // emails sent per alert run

/** A real person's name: first and last name, letters only, not a phone / computer / placeholder name. */
function lr_name_error(string $name): ?string {
    $n = trim(preg_replace('/\s+/u', ' ', $name));
    if (mb_strlen($n) < 4 || mb_strlen($n) > 40) return 'Please enter your full name (first and last name).';
    if (preg_match('/\d/u', $n)) return 'Please enter your own name, without numbers.';
    if (!preg_match("/^[\\p{L}][\\p{L}\\p{M} .'\\-]*$/u", $n)) return 'Please use letters only in your name.';
    $words = array_values(array_filter(explode(' ', $n), fn($w) => mb_strlen(trim($w, ".'-")) >= 2));
    if (count($words) < 2) return 'Please enter your first and last name, e.g. Ali Khan.';
    $bad = ['iphone', 'ipad', 'ipod', 'android', 'samsung', 'galaxy', 'redmi', 'xiaomi', 'poco', 'oppo', 'vivo', 'huawei', 'honor', 'realme', 'infinix', 'tecno', 'itel', 'nokia',
            'motorola', 'moto', 'pixel', 'oneplus', 'sony', 'xperia', 'lg', 'htc', 'lenovo', 'dell', 'hp', 'asus', 'acer', 'macbook', 'mac', 'imac', 'windows', 'chromebook',
            'phone', 'mobile', 'smartphone', 'tablet', 'laptop', 'desktop', 'pc', 'computer', 'device', 'user', 'guest', 'admin', 'host', 'test', 'owner', 'unknown', 'anonymous',
            'name', 'myname', 'viewer', 'nobody', 'someone', 'abc', 'xyz', 'asdf', 'qwerty'];
    foreach (explode(' ', mb_strtolower($n)) as $w) if (in_array(trim($w, ".'-"), $bad, true)) return 'Please enter your own name, not the name of your phone or computer.';
    return null;
}

/** Save a person who joined: name, email and whether they want "we're live" emails.
    $explicit: the Subscribe button (always subscribes). Joining subscribes automatically too,
    but never re-subscribes someone who used the unsubscribe link. */
function lr_person_save(string $name, string $email, bool $alerts, bool $joined = true, bool $explicit = false): void {
    $key = mb_strtolower($email);
    qa_update('live-subs', function (array $d) use ($key, $name, $email, $alerts, $joined, $explicit) {
        $p = $d['people'][$key] ?? ['token' => bin2hex(random_bytes(16)), 'first' => time(), 'joins' => 0, 'alerts' => false, 'alertsAt' => null];
        $p['name'] = $name; $p['email'] = $email; $p['last'] = time(); if ($joined) $p['joins'] = (int)$p['joins'] + 1;
        if ($explicit) unset($p['unsub']);
        if ($alerts && empty($p['alerts']) && empty($p['unsub'])) { $p['alerts'] = true; $p['alertsAt'] = time(); }   // subscribing never unsubscribes; an unsubscribe is respected
        $d['people'][$key] = $p;
        return $d;
    }, ['people' => [], 'lastSent' => 0]);
}

/** Email the admin when a guest or a moderator joins the room (or waits in the waiting room).
    Sent after the answer reaches the visitor, so joining never waits for the email. Each person at most once per 30 minutes
    (a dropped connection and rejoin doesn't send it again); at most 60 of these emails an hour. */
const LR_JOIN_MAIL_GAP = 1800;
function lr_join_notify(string $name, string $email, string $how, int $inRoom = 0): void {
    if (empty(qa_settings()['liveJoinMail'])) return;
    $key = $email !== '' ? 'e:' . mb_strtolower($email) : 'n:' . mb_strtolower($name);
    $go = false;
    qa_update('live-joinmail', function (array $d) use ($key, &$go) {
        $now = time();
        $d['seen'] = array_filter((array)($d['seen'] ?? []), fn($t) => (int)$t > $now - LR_JOIN_MAIL_GAP);
        $d['sent'] = array_values(array_filter((array)($d['sent'] ?? []), fn($t) => (int)$t > $now - 3600));
        if (isset($d['seen'][$key]) || count($d['sent']) >= 60) return $d;
        $d['seen'][$key] = $now; $d['sent'][] = $now; $go = true;
        return $d;
    });
    if (!$go) return;
    register_shutdown_function(function () use ($name, $email, $how, $inRoom) {
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
        ignore_user_abort(true);
        $when = (new DateTimeImmutable('now', lr_tz()))->format('D j M Y, H:i');
        $subject = $how === 'wait' ? "Live room: $name is waiting to be let in" : ($how === 'mod' ? "Live room: moderator $name joined" : "Live room: $name joined");
        $text = ($how === 'wait' ? "$name is waiting in the waiting room of the live room.
Let them in (or turn them away) in the room under People, or here:
" . QA_SITE . "/admin/?tab=live

"
                : ($how === 'mod' ? "Your moderator $name joined the live room.

" : "$name joined the live room.

"))
              . "Name: $name
" . ($email !== '' ? "Email: $email
" : '') . "Time: $when (UK)
" . ($inRoom ? "People in the room now: $inRoom
" : '')
              . "
Live room in the admin: " . QA_SITE . "/admin/?tab=live
"
              . "
Turn these emails off: Admin → Live room → Go live → “Email me when someone joins”.
";
        qa_notify($subject, $text, $email !== '' ? $email : null);
    });
}

/** "We're live" email to everyone who asked for it. Runs after the response is sent; at most once per LR_ALERT_GAP. */
function lr_alert_later(bool $force = false): void {
    $go = false;
    qa_update('live-subs', function (array $d) use (&$go, $force) {
        if (!$force && time() - (int)($d['lastSent'] ?? 0) < LR_ALERT_GAP) return $d;
        $go = true; $d['lastSent'] = time(); return $d;
    }, ['people' => [], 'lastSent' => 0]);
    if (!$go) return;
    register_shutdown_function(function () {
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
        ignore_user_abort(true); @set_time_limit(300);
        $s = qa_settings(); $title = trim((string)$s['liveTitle']) ?: 'Qalb-E-Abbas Live';
        $sent = 0;
        foreach ((array)(qa_read('live-subs')['people'] ?? []) as $p) {
            if (empty($p['alerts']) || $sent >= LR_ALERT_MAX) continue;
            $first = explode(' ', (string)$p['name'])[0];
            $text = "Hi $first,\n\nWe're live now: $title\n\nJoin the live room here:\nhttps://www.qalbeabbas.com/live\n\n"
                  . "Watch the charts on screen and ask your questions in the chat.\n\nQalb-E-Abbas\n\n"
                  . "You get this email because you asked to be told when we go live.\nStop these emails: https://www.qalbeabbas.com/api/live-alerts.php?u=" . $p['token'] . "\n";
            if (qa_mail((string)$p['email'], "We're live now: $title", $text)) $sent++;
        }
        qa_update('live-subs', function (array $d) use ($sent) { $d['lastCount'] = $sent; return $d; }, ['people' => [], 'lastSent' => 0]);
    });
}
