// Guard for the Buy and Sell chart (assets/js/gb-chart.js): BUY / SELL, BOS / CHoCH, order blocks, gaps,
// swing points and the trend table must come from closed candles only. If the live candle could change them,
// signals would appear and vanish while it moves ("repaint"). This check runs before every assets build and
// stops the build when that happens again.
//
// It needs no internet: the candles are made up here (a fixed random walk with up and down trends),
// so every run gives the same answer.
import { readFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const root = join(dirname(fileURLToPath(import.meta.url)), "..", "..");
const file = join(root, "assets", "js", "gb-chart.js");
const src = readFileSync(file, "utf8");

const START = "/* ---------- the indicator (pure functions";
const END = "/* ---------- end of the indicator";
const a = src.indexOf(START), b = src.indexOf(END);
if (a < 0 || b < 0 || b < a) {
  console.error(`check-gb-signals: could not find the indicator section in ${file}.\nKeep the "${START}" and "${END}" comment lines around the indicator functions.`);
  process.exit(1);
}
const body = src.slice(src.indexOf("\n", a) + 1, b);
const consts = (src.match(/var INTERNAL = (\d+), SWING = (\d+), KEEP_OB = (\d+), KEEP_FVG = (\d+);/) || []).slice(1).map(Number);
if (consts.length !== 4) { console.error("check-gb-signals: could not read INTERNAL, SWING, KEEP_OB, KEEP_FVG from gb-chart.js."); process.exit(1); }
const ind = new Function("INTERNAL", "SWING", "KEEP_OB", "KEEP_FVG", body + "\nreturn { analyse: analyse, trendOf: trendOf };")(...consts);

// Made-up candles: [time, open, high, low, close, volume], 15 minutes apart, with trends that turn.
function candles(n, seed) {
  let s = seed >>> 0;
  const rnd = () => ((s = (s * 1664525 + 1013904223) >>> 0) / 4294967296);
  const out = [];
  let p = 3600, drift = 0;
  for (let i = 0; i < n; i++) {
    if (i % 120 === 0) drift = (rnd() - 0.5) * 1.6;
    const o = p, c = o + drift + (rnd() - 0.5) * 12;
    const h = Math.max(o, c) + rnd() * 5, l = Math.min(o, c) - rnd() * 5;
    out.push([1700000000 + i * 900, +o.toFixed(3), +h.toFixed(3), +l.toFixed(3), +c.toFixed(3), Math.round(500 + rnd() * 5000)]);
    p = c;
  }
  return out;
}

// Everything a visitor sees as a signal, rounded so tiny float noise doesn't count.
const r = (v) => Math.round(v * 1000) / 1000;
function signals(B) {
  const A = ind.analyse(B);
  return JSON.stringify({
    ob: A.obs.map((z) => [z.i, z.made, z.bull, r(z.top), r(z.bot), r(z.bv), r(z.sv), r(z.cv), r(z.pct)]),
    inner: A.inner.ev.map((e) => [e.a, e.b, e.t, e.bull]),
    swing: A.swing.ev.map((e) => [e.a, e.b, e.t, e.bull]),
    fvg: A.fvg.map((z) => [z.i, z.bull, r(z.top), r(z.bot)]),
    sw: A.ex ? A.ex.sw.map((x) => [x.i, x.t]) : [],
    trend: ind.trendOf(B),
  });
}

// The live candle can move anywhere: far up, far down, a long wick, a volume spike.
function moves(L) {
  const c = L[4];
  return [
    [L[0], L[1], Math.max(L[2], c * 1.03), L[3], c * 1.03, L[5]],
    [L[0], L[1], L[2], Math.min(L[3], c * 0.97), c * 0.97, L[5]],
    [L[0], L[1], c * 1.05, c * 0.95, L[1], L[5] * 20],
    [L[0], L[1], L[1], L[1], L[1], 0],
  ];
}

let checked = 0, withSignals = 0;
const fails = [];
for (const seed of [7, 42, 2026]) {
  const all = candles(900, seed);
  for (const n of [300, 450, 600, 750, 900]) {
    const B = all.slice(0, n), base = signals(B);
    if (JSON.parse(base).ob.length) withSignals++;
    moves(B[n - 1]).forEach((L, m) => {
      checked++;
      if (signals(B.slice(0, -1).concat([L])) !== base) fails.push(`seed ${seed}, ${n} candles, live-candle move #${m + 1}`);
    });
  }
}

if (!withSignals) {
  console.error("check-gb-signals: the test candles made no order blocks at all, so the check proves nothing. Look at the indicator or the test data.");
  process.exit(1);
}
if (fails.length) {
  console.error("check-gb-signals: FAILED. BUY / SELL or other signals change while the live candle moves (they repaint):");
  fails.slice(0, 10).forEach((f) => console.error("  - " + f));
  console.error("Signals must come from closed candles only: see analyse() and trendOf() in assets/js/gb-chart.js.");
  process.exit(1);
}
console.log(`check-gb-signals: OK, signals stay put while the live candle moves (${checked} cases).`);
