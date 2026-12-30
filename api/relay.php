<?php
/* ==========================================================================
   Qalb-E-Abbas Live — backup mode for the live room (/live).
   When someone's internet blocks the direct video connection (mobile data,
   strict Wi-Fi) and there is no TURN server, their browser hears a speaker
   through this website instead: sound only (no picture), sent by the
   speaker's browser as short pieces of 8-bit μ-law at 16 kHz. Phone-call
   quality and about a second late, but it works on any network that can
   open the website. While the host shares the screen, a picture of it
   (JPEG, about one a second) comes the same way, so the screen never stays black.

   Speakers only send while someone has asked in the last few seconds.
   Every call carries the room id + secret (headers X-Lv-Id, X-Lv-Secret).

   POST ?op=need                     speaker: does anyone want my backup feed?  → {need}
   POST ?op=up&kind=a   (μ-law body) speaker: the next piece of my voice        → {need}
   POST ?op=up&kind=v   (JPEG body)  host sharing the screen: the newest picture → {need}
   POST ?op=get&src=ID&a=M&v=N       anyone in the room: newer voice pieces and the newest screen picture → {a, au, rate, v, img}
   ========================================================================== */
declare(strict_types=1);
require __DIR__ . '/_live.php';

const RL_WANT = 8;        // seconds a "get" keeps the speaker sending
const RL_AKEEP = 40;      // voice pieces kept (about 20 s)
const RL_RATE = 16000;    // voice samples per second
const RL_VMAX = 700000;   // biggest screen picture (bytes)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') qa_json(405, ['ok' => false, 'error' => 'Method not allowed.']);
qa_check_origin();

$op = (string)($_GET['op'] ?? '');
$store = lr_store();
$room = qa_read($store);
$id = (string)($_SERVER['HTTP_X_LV_ID'] ?? '');
$me = $room['peers'][$id] ?? null;
if (!$me || !hash_equals((string)$me['secret'], hash('sha256', (string)($_SERVER['HTTP_X_LV_SECRET'] ?? '')))) qa_json(403, ['ok' => false, 'gone' => true, 'error' => 'Not allowed.']);

function rl_dir(string $store, string $src, bool $make = false): string {
    $d = qa_data_dir() . '/relay/' . $store . '/' . $src;
    if ($make && !is_dir($d)) @mkdir($d, 0750, true);
    return $d;
}
function rl_put(string $file, string $data): void { $t = $file . '.' . bin2hex(random_bytes(3)); file_put_contents($t, $data); rename($t, $file); }
function rl_num(string $file): int { return (int)@file_get_contents($file); }
function rl_want(string $dir): int { clearstatcache(); return (int)@filemtime("$dir/want"); }
function rl_need(string $dir): bool { return rl_want($dir) >= time() - RL_WANT; }

// ---------- the speaker ----------
if ($op === 'need' || $op === 'up') {
    if (empty($me['speaker'])) qa_json(403, ['ok' => false, 'error' => 'Only speakers send.']);
    $dir = rl_dir($store, $id, $op === 'up');
    if ($op === 'up') {
        $kind = (string)($_GET['kind'] ?? '');
        $body = (string)file_get_contents('php://input', false, null, 0, RL_VMAX + 1);
        if ($kind === 'v') {
            if (empty($me['host']) || empty($me['share'])) qa_json(403, ['ok' => false, 'error' => 'Only the host sharing the screen sends pictures.']);
            if (strlen($body) < 100 || strlen($body) > RL_VMAX || substr($body, 0, 3) !== "\xFF\xD8\xFF") qa_json(422, ['ok' => false, 'error' => 'Bad picture.']);
            $n = rl_num("$dir/v.n") + 1;
            rl_put("$dir/v-$n.jpg", $body);
            rl_put("$dir/v.n", (string)$n);
            @unlink("$dir/v-" . ($n - 3) . '.jpg');
        } elseif ($kind === 'a') {
            if ($body === '' || strlen($body) > 64000) qa_json(422, ['ok' => false, 'error' => 'Bad sound.']);
            $n = rl_num("$dir/a.n") + 1;
            rl_put("$dir/a-$n.bin", $body);
            rl_put("$dir/a.n", (string)$n);
            @unlink("$dir/a-" . ($n - RL_AKEEP) . '.bin');
        } else qa_json(422, ['ok' => false, 'error' => 'Unknown kind.']);
    } elseif (mt_rand(1, 20) === 1) {
        // now and then: remove the feeds of people who have left the room
        foreach ((array)glob(qa_data_dir() . '/relay/' . $store . '/*', GLOB_ONLYDIR) as $d) {
            if (isset($room['peers'][basename($d)])) continue;
            foreach ((array)glob("$d/*") as $f) @unlink($f);
            @rmdir($d);
        }
    }
    qa_json(200, ['ok' => true, 'need' => rl_need($dir)]);
}

// ---------- the person whose direct connection is blocked ----------
if ($op === 'get') {
    $src = (string)($_GET['src'] ?? '');
    if (!preg_match('/^[a-f0-9]{12}$/', $src)) qa_json(422, ['ok' => false, 'error' => 'Bad source.']);
    $p = $room['peers'][$src] ?? null;
    if (!$p || empty($p['speaker'])) qa_json(404, ['ok' => false, 'gone' => true]);
    $dir = rl_dir($store, $src, true);
    if (rl_want($dir) < time() - 1) @touch("$dir/want");   // keeps the speaker sending (touched at most once a second)
    $a = rl_num("$dir/a.n");
    $haveA = (int)($_GET['a'] ?? 0);
    $out = ['ok' => true, 'a' => $a, 'rate' => RL_RATE, 'au' => null, 'v' => 0, 'img' => null];
    // the screen picture: only while the host shares, and only when there is a newer one than the viewer has
    if (!empty($p['share'])) {
        $v = rl_num("$dir/v.n"); $out['v'] = $v;
        if ($v > (int)($_GET['v'] ?? 0) && (int)@filemtime("$dir/v-$v.jpg") >= time() - 20 && ($img = @file_get_contents("$dir/v-$v.jpg")) !== false) $out['img'] = base64_encode($img);
    }
    if ($a > $haveA) {
        // new listeners (or ones far behind) start near the newest piece, so the voice stays close to live
        $from = ($haveA <= 0 || $a - $haveA > 6) ? max(1, $a - 1) : $haveA + 1;
        $au = '';
        for ($i = $from; $i <= $a; $i++) $au .= (string)@file_get_contents("$dir/a-$i.bin");
        if ($au !== '') $out['au'] = base64_encode($au);
    }
    qa_json(200, $out);
}

qa_json(400, ['ok' => false, 'error' => 'Unknown action.']);
