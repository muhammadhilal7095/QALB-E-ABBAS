// Guard for the live room (assets/js/live-app.js): the voice fixes must stay in place. Without them voices
// sound thin and far away (low Opus bitrate, silence skipping), cut out on a busy line (no error correction,
// voice not sent first) or are faint when someone sits back from the mic (no automatic gain).
// Runs before every assets build and stops it if one of these is lost.
import { readFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const root = join(dirname(fileURLToPath(import.meta.url)), "..", "..");
const file = join(root, "assets", "js", "live-app.js");
const src = readFileSync(file, "utf8");
const fails = [];
const need = (ok, what) => { if (!ok) fails.push(what); };

// 1. The microphone asks for echo cancelling, noise removal and automatic gain.
need(/autoGainControl:\s*true/.test(src) && /echoCancellation:\s*true/.test(src) && /noiseSuppression:\s*true/.test(src),
  "microphone settings (echoCancellation, noiseSuppression, autoGainControl) in getMedia()");

// 2. Offers and answers go through tune() before they are used.
need(/createOffer\(\)\.then\(function \(o\) \{ return peer\.pc\.setLocalDescription\(tune\(o\)\)/.test(src), "tune() on the offer (connect())");
need(/setLocalDescription\(tune\(a\)\)/.test(src), "tune() on the answer (onOffer())");

// 3. The voice is sent first once a connection is up.
need(/voiceFirst\(peer\)/.test(src) && /networkPriority\s*=\s*"high"/.test(src), "voiceFirst(): voice with high priority");

// 5. Voices play on their own audio element (not tied to the video tiles), with a "tap to turn on sound" fallback.
need(/playVoice\(peer, e\.track\)/.test(src) && /createElement\("audio"\)/.test(src) && /catch\(soundBlocked\)/.test(src), "playVoice(): voice on its own audio element + soundBlocked() fallback");
need(/'<video autoplay playsinline muted><\/video><div class="lv-tile__av">' \+ |el\.innerHTML = '<video autoplay playsinline muted><\/video>/.test(src) && !/el\.innerHTML = '<video autoplay playsinline><\/video>/.test(src), "tile videos muted (the voice plays on the audio element, nobody heard twice)");

// 6. The microphone comes back by itself when it is unplugged or switched.
need(/addEventListener\("ended", recoverMic\)/.test(src) && /"devicechange"/.test(src), "recoverMic(): microphone picked up again after unplug / device change");

// 4. tune() really writes the Opus settings, with and without an existing fmtp line.
const a = src.indexOf("  function tune(desc) {"), b = src.indexOf("  // The voice goes first");
if (a < 0 || b < 0) fails.push("tune() not found");
else {
  const tune = new Function(src.slice(a, b) + "\nreturn tune;")();
  const base = "v=0\r\nm=audio 9 UDP/TLS/RTP/SAVPF 111 63\r\na=rtpmap:111 opus/48000/2\r\n";
  const withFmtp = tune({ type: "offer", sdp: base + "a=fmtp:111 minptime=10;useinbandfec=0;usedtx=1\r\na=rtpmap:63 red/48000/2\r\n" }).sdp;
  const noFmtp = tune({ type: "answer", sdp: base + "a=rtpmap:63 red/48000/2\r\n" }).sdp;
  for (const [name, sdp] of [["with an fmtp line", withFmtp], ["without an fmtp line", noFmtp]]) {
    const line = (sdp.match(/a=fmtp:111 [^\r\n]*/) || [""])[0];
    need(/maxaveragebitrate=64000/.test(line) && /useinbandfec=1/.test(line) && /usedtx=0/.test(line), "tune() " + name + " (got: " + (line || "no fmtp line") + ")");
  }
  need(/minptime=10/.test(withFmtp), "tune() keeps the other Opus settings (minptime)");
}

if (fails.length) {
  console.error("check-live-room: FAILED. Live room voice settings are missing in assets/js/live-app.js:");
  fails.forEach((f) => console.error("  - " + f));
  process.exit(1);
}
console.log("check-live-room: OK, voice settings in place (64 kb/s Opus, FEC, no DTX, auto gain, voice first, own audio, mic recovery).");
