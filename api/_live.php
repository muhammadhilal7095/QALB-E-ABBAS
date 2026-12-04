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
function lr_mode(): string { return qa_settings()['liveMode'] === 'meeting' ? 'meeting' : 'show'; }

function lr_public(array $p): array {
    return ['id' => $p['id'], 'name' => $p['name'], 'host' => !empty($p['host']), 'speaker' => !empty($p['speaker']),
        'hand' => !empty($p['hand']), 'mic' => !empty($p['mic']), 'cam' => !empty($p['cam']), 'share' => !empty($p['share']), 'joined' => $p['joined']];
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
    return ['peers' => [], 'msgs' => [], 'seq' => 0, 'locked' => false, 'ended' => false, 'hostIn' => false, 'started' => time(), 'session' => '', 'kicked' => []];
}
/** Remove people who stopped polling; ends the session in the history when the room becomes empty. */
function lr_sweep(array &$room): bool {
    $changed = false;
    foreach ((array)$room['peers'] as $id => $p) {
        if ((int)$p['seen'] < time() - LR_GONE) {
            unset($room['peers'][$id]);
            lr_push($room, $id, '*', 'left', null, $p['name']);
            lr_log($room, 'left', ['id' => $id, 'at' => (int)$p['seen']]);
            $changed = true;
        }
    }
    $room['hostIn'] = (bool)array_filter((array)$room['peers'], fn($p) => !empty($p['host']));
    if ($changed && !$room['peers']) lr_log($room, 'end', ['by' => 'empty']);
    return $changed;
}
/** Start a new session in an empty room. */
function lr_start(array &$room): void {
    if (!empty($room['session'])) lr_log($room, 'end', ['by' => 'empty']);
    $room = lr_fresh();
    $room['session'] = qa_id();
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
        case 'muteAll':   foreach ($room['peers'] as $pid => $x) if ($pid !== $from && empty($x['host'])) lr_push($room, $from, $pid, 'cmd', 'mute'); break;
        case 'camOff':    if ($t) lr_push($room, $from, $target, 'cmd', 'camOff'); break;
        case 'lowerHand': if ($t) { $room['peers'][$target]['hand'] = false; lr_push($room, $from, '*', 'state', null); } break;
        case 'lowerAll':  foreach ($room['peers'] as $pid => $x) $room['peers'][$pid]['hand'] = false; lr_push($room, $from, '*', 'state', null); break;
        case 'speaker':   if ($t) { $room['peers'][$target]['speaker'] = true; $room['peers'][$target]['hand'] = false; lr_push($room, $from, $target, 'cmd', 'speaker'); lr_push($room, $from, '*', 'state', null); } break;
        case 'viewer':    if ($t && empty($t['host'])) { $room['peers'][$target]['speaker'] = false; foreach (['mic', 'cam', 'share'] as $k) $room['peers'][$target][$k] = false; lr_push($room, $from, $target, 'cmd', 'viewer'); lr_push($room, $from, '*', 'state', null); } break;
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
        case 'lock':      $room['locked'] = true; lr_push($room, $from, '*', 'state', null); break;
        case 'unlock':    $room['locked'] = false; lr_push($room, $from, '*', 'state', null); break;
        case 'end':
            $room['ended'] = true; $room['peers'] = []; $room['hostIn'] = false;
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
