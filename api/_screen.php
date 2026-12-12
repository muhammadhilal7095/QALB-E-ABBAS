<?php
/* Shared code for the live TradingView screen ("Show my TradingView"):
   used by api/screen.php (browsers) and admin/index.php (Admin → Live room → Broadcast). */
declare(strict_types=1);
require_once __DIR__ . '/_live.php';

const SC_STORE = 'myscreen';
const SC_CAP = 25;   // the sharing browser uploads one stream per viewer

function sc_host(array $room): ?string { foreach ((array)($room['peers'] ?? []) as $id => $p) if (!empty($p['host'])) return (string)$id; return null; }
function sc_fresh(): array { return ['peers' => [], 'msgs' => [], 'seq' => 0, 'ended' => false, 'started' => time()]; }
function sc_viewers(array $room): int { return count(array_filter((array)($room['peers'] ?? []), fn($p) => empty($p['host']) && (int)($p['seen'] ?? 0) >= time() - LR_GONE)); }
/** Destination by id ('stock' = /stock-exchange, always on, open to everyone). */
function sc_dest(string $id): ?array {
    if ($id === '' || $id === 'stock') return ['id' => 'stock', 'name' => '/stock-exchange', 'access' => 'everyone', 'on' => true];
    foreach ((array)qa_settings()['screenDests'] as $d) if (($d['id'] ?? '') === $id) return $d;
    return null;
}
/** Event log (Admin → Live room → Broadcast log), newest first, last 300. */
function sc_log(string $type, string $text): void {
    qa_update('screen-log', function (array $l) use ($type, $text) { array_unshift($l, ['at' => time(), 'type' => $type, 'text' => mb_substr($text, 0, 300)]); return array_slice($l, 0, 300); });
}
/** Close the open session in the history. */
function sc_end_session(string $why, ?int $at = null): void {
    qa_update('screen-sessions', function (array $l) use ($why, $at) {
        if ($l && empty($l[0]['end'])) { $l[0]['end'] = $at ?? time(); $l[0]['why'] = $why; }
        return $l;
    });
}
