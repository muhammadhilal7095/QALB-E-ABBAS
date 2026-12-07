<?php
/* GET /api/live.php — live room status for the website: title, "live now", the next scheduled
   sessions and how many people are in the room. The room itself is the own WebRTC app at /live
   (api/room.php); sessions and settings are managed in Admin → Live room. */
declare(strict_types=1);
require __DIR__ . '/_live.php';

$s = qa_settings();
$room = qa_read(lr_store());
$inRoom = 0;
foreach ((array)($room['peers'] ?? []) as $p) if ((int)($p['seen'] ?? 0) > time() - LR_GONE) $inRoom++;
$hostIn = $inRoom > 0 && !empty($room['hostIn']);
$up = array_map(fn($u) => ['at' => $u['at'], 'title' => $u['title'], 'note' => $u['note']], lr_upcoming(3));
$next = $up[0] ?? null;

header('Cache-Control: public, max-age=15');
qa_json(200, [
    'ok' => true, 'live' => (bool)$s['liveOn'] || $hostIn, 'hostIn' => $hostIn,
    'title' => ($next && !$s['liveOn'] && !$hostIn && $next['title'] !== '') ? $next['title'] : (string)$s['liveTitle'],
    'next' => $next['at'] ?? null, 'nextTitle' => $next['title'] ?? '', 'upcoming' => $up,
    'inRoom' => $inRoom, 'mode' => lr_mode(), 'locked' => !empty($room['locked']),
    'tvUrl' => (string)$s['tvChartUrl'],
]);
