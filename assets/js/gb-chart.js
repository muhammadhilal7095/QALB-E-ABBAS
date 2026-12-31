/* =============================================================================
   Gold Bank chart (/stock-exchange): our own live chart with our own price-action
   indicator, shown to every visitor without any login.
     • Market structure: BOS, CHoCH and CHoCH+ on internal (5) and swing (50) pivots
     • Order blocks with BUY / SELL bubbles, removed once price closes through them
     • Fair value gaps
     • Trend table for 15m, 1H, 4H and 1D, plus the candle pattern on the last closed candle
   Written for this website (not a copy of any TradingView script).
   Chart drawing: TradingView Lightweight Charts™ (Apache-2.0, /assets/vendor).
   Prices: /api/candles.php (Coinbase for crypto, Twelve Data for metals, oil, currencies and shares).
   ============================================================================= */
(function () {
  "use strict";
  var LIB = "/assets/vendor/lightweight-charts.standalone.js?v=5.4.0";
  var API = "/api/candles.php";
  var UP = "#089981", DN = "#f23645";
  var INTERNAL = 5, SWING = 50, KEEP_OB = 5, KEEP_FVG = 5;

  var pro = document.querySelector("[data-pro]");
  var gb = document.querySelector("[data-gb]");
  if (!pro || !gb || !window.fetch) return;
  var tv = pro.querySelector('[data-tv="pro"]');
  var tabs = pro.querySelectorAll("[data-gb-tab]");
  var stage = gb.querySelector("[data-gb-stage]"), note = gb.querySelector("[data-gb-note]"), table = gb.querySelector("[data-gb-table]");
  var PREF = "qaChartTab";

  /* ---------- the indicator (pure functions on [time, open, high, low, close, volume] candles) ---------- */
  function cols(B) {
    return { t: B.map(function (b) { return b[0]; }), o: B.map(function (b) { return b[1]; }), h: B.map(function (b) { return b[2]; }),
      l: B.map(function (b) { return b[3]; }), c: B.map(function (b) { return b[4]; }), v: B.map(function (b) { return b[5] || 0; }) };
  }
  function atr(k, n) {
    var tr = [], out = [], sum = 0;
    for (var i = 0; i < k.c.length; i++) {
      tr.push(i ? Math.max(k.h[i] - k.l[i], Math.abs(k.h[i] - k.c[i - 1]), Math.abs(k.l[i] - k.c[i - 1])) : k.h[i] - k.l[i]);
      sum += tr[i]; if (i >= n) sum -= tr[i - n];
      out.push(sum / Math.min(i + 1, n));
    }
    return out;
  }
  // A pivot high is the highest high of `len` candles on each side; it is known `len` candles later.
  function pivots(k, len) {
    var hi = {}, lo = {}, n = k.h.length;
    for (var i = len; i < n - len; i++) {
      var isH = true, isL = true;
      for (var j = i - len; j <= i + len && (isH || isL); j++) {
        if (j === i) continue;
        if (k.h[j] > k.h[i] || (j < i && k.h[j] === k.h[i])) isH = false;
        if (k.l[j] < k.l[i] || (j < i && k.l[j] === k.l[i])) isL = false;
      }
      if (isH) hi[i + len] = i;
      if (isL) lo[i + len] = i;
    }
    return { hi: hi, lo: lo };
  }
  // Structure breaks: a close above the last swing high (or below the last swing low).
  // BOS keeps the trend, CHoCH flips it, CHoCH+ is a flip that the previous swing already hinted at.
  function structure(k, len, a) {
    var pv = pivots(k, len), n = k.c.length, top = null, btm = null, highs = [], lows = [], trend = 0, ev = [], obs = [];
    for (var i = 0; i < n; i++) {
      if (pv.hi[i] !== undefined) { top = { i: pv.hi[i], p: k.h[pv.hi[i]], x: false }; highs.push(top.p); }
      if (pv.lo[i] !== undefined) { btm = { i: pv.lo[i], p: k.l[pv.lo[i]], x: false }; lows.push(btm.p); }
      if (top && !top.x && k.c[i] > top.p) {
        var tU = trend < 0 ? (lows.length > 1 && lows[lows.length - 1] > lows[lows.length - 2] ? "CHoCH+" : "CHoCH") : "BOS";
        ev.push({ a: top.i, b: i, p: top.p, t: tU, bull: true }); top.x = true; trend = 1;
        if (a) obs.push(block(k, top.i, i, true, a));
      }
      if (btm && !btm.x && k.c[i] < btm.p) {
        var tD = trend > 0 ? (highs.length > 1 && highs[highs.length - 1] < highs[highs.length - 2] ? "CHoCH+" : "CHoCH") : "BOS";
        ev.push({ a: btm.i, b: i, p: btm.p, t: tD, bull: false }); btm.x = true; trend = -1;
        if (a) obs.push(block(k, btm.i, i, false, a));
      }
    }
    return { ev: ev, obs: obs, trend: trend };
  }
  // Order block: the candle with the lowest low (bullish) or highest high (bearish) before the break.
  function block(k, from, to, bull, a) {
    var m = from;
    for (var q = from; q < to; q++) if (bull ? k.l[q] < k.l[m] : k.h[q] > k.h[m]) m = q;
    var bodyTop = Math.max(k.o[m], k.c[m]), bodyBot = Math.min(k.o[m], k.c[m]);
    var top = bull ? bodyTop : k.h[m], bot = bull ? k.l[m] : bodyBot;
    if (top - bot < a[m] * 0.25) { if (bull) top = k.h[m]; else bot = k.l[m]; }
    return { i: m, made: to, top: top, bot: bot, bull: bull, end: null };
  }
  function alive(list, k, keep, byClose) {
    list.forEach(function (z) {
      for (var i = z.made + 1; i < k.c.length; i++) {
        var px = byClose ? k.c[i] : (z.bull ? k.l[i] : k.h[i]);
        if (z.bull ? px < z.bot : px > z.top) { z.end = i; break; }
      }
    });
    var up = list.filter(function (z) { return z.end === null && z.bull; }).slice(-keep);
    var dn = list.filter(function (z) { return z.end === null && !z.bull; }).slice(-keep);
    return up.concat(dn);
  }
  function gaps(k, a) {
    var out = [];
    for (var i = 2; i < k.c.length; i++) {
      if (k.l[i] > k.h[i - 2] && k.c[i - 1] > k.o[i - 1] && k.l[i] - k.h[i - 2] > a[i] * 0.15) out.push({ i: i - 1, made: i, top: k.l[i], bot: k.h[i - 2], bull: true, end: null });
      if (k.h[i] < k.l[i - 2] && k.c[i - 1] < k.o[i - 1] && k.l[i - 2] - k.h[i] > a[i] * 0.15) out.push({ i: i - 1, made: i, top: k.l[i - 2], bot: k.h[i], bull: false, end: null });
    }
    return out;
  }
  function ema(x, n) { var out = [], m = 2 / (n + 1); for (var i = 0; i < x.length; i++) out.push(i ? x[i] * m + out[i - 1] * (1 - m) : x[i]); return out; }
  // Supertrend (ATR 10, factor 3) with Wilder's ATR. Returns [{v, up}] per candle.
  function supertrend(k, n, f) {
    var out = [], a = 0, ub = 0, lb = 0, dir = 1;
    for (var i = 0; i < k.c.length; i++) {
      var tr = i ? Math.max(k.h[i] - k.l[i], Math.abs(k.h[i] - k.c[i - 1]), Math.abs(k.l[i] - k.c[i - 1])) : k.h[i] - k.l[i];
      a = i < n ? (a * i + tr) / (i + 1) : (a * (n - 1) + tr) / n;
      var mid = (k.h[i] + k.l[i]) / 2, u = mid + f * a, l = mid - f * a;
      if (i) { u = u < ub || k.c[i - 1] > ub ? u : ub; l = l > lb || k.c[i - 1] < lb ? l : lb; }
      if (i) { if (dir === 1 && k.c[i] < lb) dir = -1; else if (dir === -1 && k.c[i] > ub) dir = 1; }
      ub = u; lb = l;
      out.push({ v: dir === 1 ? l : u, up: dir === 1 });
    }
    return out;
  }
  // The pattern of the last closed candle (and the two before it). [name, bullish?]
  // The most recent candle pattern among the last 50 closed candles. [name, bullish?]
  function pattern(k) {
    var n = k.c.length; if (n < 20) return null;
    var o = k.o, c = k.c, h = k.h, l = k.l, e = ema(c, 50);
    var body = function (j) { return Math.abs(c[j] - o[j]); }, rng = function (j) { return Math.max(h[j] - l[j], 1e-9); };
    var up = function (j) { return h[j] - Math.max(o[j], c[j]); }, dn = function (j) { return Math.min(o[j], c[j]) - l[j]; };
    var bull = function (j) { return c[j] > o[j]; }, bear = function (j) { return c[j] < o[j]; };
    var at = function (i) {
      var avg = 0; for (var q = i - 13; q <= i; q++) avg += body(Math.max(q, 0)); avg /= 14;
      var low = c[i] < e[i], high = c[i] > e[i], mid1 = (o[i - 1] + c[i - 1]) / 2;
      if (bear(i - 2) && body(i - 1) < body(i - 2) * 0.5 && bull(i) && c[i] > (o[i - 2] + c[i - 2]) / 2 && body(i) > avg) return ["Morning Star", true];
      if (bull(i - 2) && body(i - 1) < body(i - 2) * 0.5 && bear(i) && c[i] < (o[i - 2] + c[i - 2]) / 2 && body(i) > avg) return ["Evening Star", false];
      if (bull(i) && bull(i - 1) && bull(i - 2) && c[i] > c[i - 1] && c[i - 1] > c[i - 2] && body(i) > avg * 0.7 && body(i - 1) > avg * 0.7) return ["Three White Soldiers", true];
      if (bear(i) && bear(i - 1) && bear(i - 2) && c[i] < c[i - 1] && c[i - 1] < c[i - 2] && body(i) > avg * 0.7 && body(i - 1) > avg * 0.7) return ["Three Black Crows", false];
      if (bear(i - 1) && bull(i) && c[i] >= o[i - 1] && o[i] <= c[i - 1] && body(i) > body(i - 1)) return ["Bullish Engulfing", true];
      if (bull(i - 1) && bear(i) && o[i] >= c[i - 1] && c[i] <= o[i - 1] && body(i) > body(i - 1)) return ["Bearish Engulfing", false];
      // Piercing line: opens under yesterday's low, closes back above the middle of yesterday's red body.
      if (bear(i - 1) && bull(i) && o[i] < l[i - 1] && c[i] > mid1 && c[i] < o[i - 1]) return ["Piercing Line", true];
      // Dark cloud cover: opens over yesterday's high, closes under the middle of yesterday's green body.
      if (bull(i - 1) && bear(i) && o[i] > h[i - 1] && c[i] < mid1 && c[i] > o[i - 1]) return ["Dark Cloud Cover", false];
      // Tweezers: two candles with (almost) the same low after a fall, or the same high after a rise.
      if (bear(i - 1) && bull(i) && low && Math.abs(l[i] - l[i - 1]) <= rng(i) * 0.05) return ["Tweezer Bottom", true];
      if (bull(i - 1) && bear(i) && high && Math.abs(h[i] - h[i - 1]) <= rng(i) * 0.05) return ["Tweezer Top", false];
      if (bear(i - 1) && bull(i) && c[i] <= o[i - 1] && o[i] >= c[i - 1] && body(i) < body(i - 1) * 0.6) return ["Bullish Harami", true];
      if (bull(i - 1) && bear(i) && o[i] <= c[i - 1] && c[i] >= o[i - 1] && body(i) < body(i - 1) * 0.6) return ["Bearish Harami", false];
      if (dn(i) >= body(i) * 2 && up(i) <= body(i) * 0.5 && low) return ["Hammer", true];
      if (up(i) >= body(i) * 2 && dn(i) <= body(i) * 0.5 && low) return ["Inverted Hammer", true];
      if (dn(i) >= body(i) * 2 && up(i) <= body(i) * 0.5 && high) return ["Hanging Man", false];
      if (up(i) >= body(i) * 2 && dn(i) <= body(i) * 0.5 && high) return ["Shooting Star", false];
      if (up(i) <= rng(i) * 0.05 && dn(i) <= rng(i) * 0.05 && body(i) > avg) return [bull(i) ? "Bullish Marubozu" : "Bearish Marubozu", bull(i)];
      if (body(i) <= rng(i) * 0.1) return ["Doji", null];
      return null;
    };
    for (var i = n - 2; i >= Math.max(3, n - 51); i--) { var f = at(i); if (f) return f; }
    return null;
  }
  function analyse(B) {
    // Signals (BOS / CHoCH, order blocks with BUY / SELL, gaps, swings) only from closed candles, so they don't
    // appear and vanish while the live candle is still moving; the live candle is only drawn.
    // Keep it that way: `npm run assets:build` runs booking/scripts/check-gb-signals.mjs and stops if signals repaint.
    var k = cols(B), kc = B.length > 30 ? cols(B.slice(0, -1)) : k, a = atr(kc, 14);
    var inner = structure(kc, INTERNAL, a), swing = structure(kc, SWING, null);
    var obs = alive(inner.obs, kc, KEEP_OB, true);
    // Overlapping blocks of the same side: keep the older one.
    obs = obs.filter(function (z, idx) {
      return !obs.some(function (y, j) { return j < idx && y.bull === z.bull && y.i < z.i && z.bot < y.top && z.top > y.bot; });
    });
    // Buy and sell activity while each block was built (from the block candle to the break), for the green / red bars.
    obs.forEach(function (z) { var bv = 0, sv = 0; for (var q = z.i; q <= z.made; q++) { if (kc.c[q] >= kc.o[q]) bv += kc.v[q]; else sv += kc.v[q]; } z.bv = bv; z.sv = sv; });
    // The block's volume is the volume of the order block candle itself; its share is among the blocks of the
    // same side (all BUY blocks together make 100 %, all SELL blocks together make 100 %).
    var side = { up: 0, dn: 0 };
    obs.forEach(function (z) { z.cv = kc.v[z.i] || 0; side[z.bull ? "up" : "dn"] += z.cv; });
    obs.forEach(function (z) { var t = side[z.bull ? "up" : "dn"]; z.pct = t ? z.cv / t * 100 : 0; });
    return { k: k, inner: inner, swing: swing, obs: obs, fvg: alive(gaps(kc, a), kc, KEEP_FVG, true), pat: pattern(k), ex: extras(kc, a, swing), lv: [] };
  }
  // Swing points (HH / LH / HL / LL), the current swing range (strong / weak high and low, premium / discount)
  // and equal highs / lows.
  function extras(k, a, swing) {
    var n = k.c.length, pv = pivots(k, SWING), sw = [], lastH = null, lastL = null, hiS = null, loS = null;
    for (var i = 0; i < n; i++) {
      if (pv.hi[i] !== undefined) { var j = pv.hi[i]; sw.push({ i: j, p: k.h[j], hi: true, t: lastH === null ? "" : k.h[j] > lastH ? "HH" : "LH" }); lastH = k.h[j]; hiS = j; }
      if (pv.lo[i] !== undefined) { var m = pv.lo[i]; sw.push({ i: m, p: k.l[m], hi: false, t: lastL === null ? "" : k.l[m] > lastL ? "HL" : "LL" }); lastL = k.l[m]; loS = m; }
    }
    var ti = hiS === null ? 0 : hiS, bi = loS === null ? 0 : loS;
    for (var q = ti; q < n; q++) if (k.h[q] >= k.h[ti]) ti = q;
    for (q = bi; q < n; q++) if (k.l[q] <= k.l[bi]) bi = q;
    var rng = { ti: ti, top: k.h[ti], bi: bi, btm: k.l[bi],
      topT: swing.trend < 0 ? "Strong High" : swing.trend > 0 ? "Weak High" : "High",
      btmT: swing.trend > 0 ? "Strong Low" : swing.trend < 0 ? "Weak Low" : "Low" };
    var small = pivots(k, 3), eq = [], ph = null, pl = null;
    for (i = 0; i < n; i++) {
      if (small.hi[i] !== undefined) { var h = small.hi[i]; if (ph !== null && Math.abs(k.h[h] - k.h[ph]) < a[h] * 0.1) eq.push({ a: ph, b: h, p: (k.h[h] + k.h[ph]) / 2, hi: true }); ph = h; }
      if (small.lo[i] !== undefined) { var l = small.lo[i]; if (pl !== null && Math.abs(k.l[l] - k.l[pl]) < a[l] * 0.1) eq.push({ a: pl, b: l, p: (k.l[l] + k.l[pl]) / 2, hi: false }); pl = l; }
    }
    return { sw: sw.filter(function (x) { return x.t; }), rng: rng, eq: eq.filter(function (x) { return x.hi; }).slice(-4).concat(eq.filter(function (x) { return !x.hi; }).slice(-4)) };
  }
  // Previous day / week / month high and low, from daily candles.
  function levels(D) {
    if (!D || D.length < 3) return [];
    var last = D[D.length - 1], pd = D[D.length - 2], out = [{ p: pd[2], t: "PDH" }, { p: pd[3], t: "PDL" }];
    var prevGroup = function (key) {
      var cur = key(last[0]), prev = null, h = -Infinity, l = Infinity;
      for (var i = D.length - 1; i >= 0; i--) {
        var g = key(D[i][0]); if (g === cur) continue;
        if (prev === null) prev = g; if (g !== prev) break;
        h = Math.max(h, D[i][2]); l = Math.min(l, D[i][3]);
      }
      return prev === null ? null : [h, l];
    };
    var w = prevGroup(function (t) { return Math.floor((t / 86400 + 3) / 7); });   // weeks start on Monday
    var m = prevGroup(function (t) { var d = new Date(t * 1000); return d.getUTCFullYear() * 12 + d.getUTCMonth(); });
    if (w) out.push({ p: w[0], t: "PWH" }, { p: w[1], t: "PWL" });
    if (m) out.push({ p: m[0], t: "PMH" }, { p: m[1], t: "PML" });
    var yr = prevGroup(function (t) { return new Date(t * 1000).getUTCFullYear(); });
    if (yr && D.length > 300) out.push({ p: yr[0], t: "PYH" }, { p: yr[1], t: "PYL" });
    return out;
  }
  function kfmt(v) { return v >= 1e9 ? (v / 1e9).toFixed(2) + "B" : v >= 1e6 ? (v / 1e6).toFixed(2) + "M" : v >= 1e3 ? (v / 1e3).toFixed(2) + "K" : v.toFixed(2); }
  function trendOf(B) { if (!B || B.length < 21) return 0; return structure(cols(B.slice(0, -1)), INTERNAL, null).trend; }   // closed candles only
  /* ---------- end of the indicator (booking/scripts/check-gb-signals.mjs tests everything above this line) ---------- */

  // A small coloured label with white text, easy to read on any background.
  function pill(ctx, t, x, y, col, hr, vr, al, base, big) {
    ctx.font = "bold " + Math.round((big ? 11 : 10) * vr) + "px sans-serif";
    var w = ctx.measureText(t).width + 8 * hr, h = (big ? 16 : 14) * vr;
    var left = al === "center" ? x - w / 2 : x, top = base === "bottom" ? y - h : y;
    ctx.fillStyle = col; ctx.fillRect(left, top, w, h);
    ctx.fillStyle = "#fff"; ctx.textAlign = "center"; ctx.textBaseline = "middle"; ctx.fillText(t, left + w / 2, top + h / 2 + 0.5 * vr);
  }
  /* ---------- drawing: one overlay for boxes, structure lines and labels ---------- */
  function Overlay() { this.d = null; this.p = null; var me = this; this.views = [{ zOrder: function () { return "normal"; }, renderer: function () { return me; } }]; }
  Overlay.prototype.attached = function (p) { this.p = p; };
  Overlay.prototype.detached = function () { this.p = null; };
  Overlay.prototype.updateAllViews = function () {};
  Overlay.prototype.paneViews = function () { return this.views; };
  Overlay.prototype.set = function (d) { this.d = d; if (this.p) this.p.requestUpdate(); };
  Overlay.prototype.drawBackground = function (target) {
    var d = this.d, p = this.p; if (!d || !p) return;
    target.useBitmapCoordinateSpace(function (s) {
      var ctx = s.context, hr = s.horizontalPixelRatio, vr = s.verticalPixelRatio, ts = p.chart.timeScale(), W = s.bitmapSize.width;
      var x = function (i) { var v = ts.logicalToCoordinate(i); return v === null ? null : v * hr; };
      var y = function (pr) { var v = p.series.priceToCoordinate(pr); return v === null ? null : v * vr; };
      var lastX = x(d.k.c.length - 1);
      var zone = function (z, fill, line, label) {
        var x1 = x(z.i), y1 = y(z.top), y2 = y(z.bot); if (x1 === null || y1 === null || y2 === null) return;
        x1 = Math.max(0, x1);
        var top = Math.min(y1, y2), hh = Math.max(1, Math.abs(y2 - y1));
        ctx.fillStyle = fill; ctx.fillRect(x1, top, W - x1, hh);
        if (!label) {   // fair value gap: dotted outline
          ctx.strokeStyle = line; ctx.lineWidth = hr; ctx.setLineDash([3 * hr, 3 * hr]); ctx.strokeRect(x1, top, W - x1, hh); ctx.setLineDash([]);
          return;
        }
        // Order block, TradingView style: light box, buy activity (green, top half) and sell activity (red, bottom half)
        // from the block's left edge, a dashed middle line, and the block volume with its share in big text.
        var tv = (z.bv || 0) + (z.sv || 0), end = lastX === null ? W : Math.max(x1 + 40 * hr, lastX);
        if (IND.obv && tv > 0) {
          var L = Math.max(0, end - x1) * 0.45;
          ctx.fillStyle = "rgba(8,153,129,.45)"; ctx.fillRect(x1, top, L * z.bv / tv, hh / 2);
          ctx.fillStyle = "rgba(242,54,69,.45)"; ctx.fillRect(x1, top + hh / 2, L * z.sv / tv, hh / 2);
        }
        ctx.strokeStyle = line; ctx.lineWidth = hr; ctx.setLineDash([5 * hr, 4 * hr]);
        ctx.beginPath(); ctx.moveTo(x1, top + hh / 2); ctx.lineTo(W, top + hh / 2); ctx.stroke(); ctx.setLineDash([]);
        if (IND.obv && z.cv > 0) {   // block candle volume and its share among the blocks of the same side
          var fs = Math.max(10 * vr, Math.min(hh * 0.6, 16 * vr));
          ctx.font = "bold " + Math.round(fs) + "px ui-monospace, Menlo, Consolas, monospace"; ctx.fillStyle = line; ctx.textAlign = "left"; ctx.textBaseline = "middle";
          ctx.fillText(kfmt(z.cv) + " (" + Math.round(z.pct) + "%)", end + 6 * hr, top + hh / 2);
        }
      };
      if (IND.pd && d.ex) {
        // Premium (top 5% of the swing range), equilibrium (middle) and discount (bottom 5%).
        var r = d.ex.rng, xs = x(Math.min(r.ti, r.bi)), span = r.top - r.btm;
        if (xs !== null && span > 0) {
          xs = Math.max(0, xs);
          var band = function (hi, lo, col) { var a1 = y(hi), a2 = y(lo); if (a1 === null || a2 === null) return; ctx.fillStyle = col; ctx.fillRect(xs, a1, W - xs, a2 - a1); };
          band(r.top, r.top - span * 0.05, "rgba(242,54,69,.16)");
          band(r.btm + span * 0.525, r.btm + span * 0.475, "rgba(120,123,134,.16)");
          band(r.btm + span * 0.05, r.btm, "rgba(8,153,129,.16)");
        }
      }
      if (IND.fvg) d.fvg.forEach(function (z) { zone(z, z.bull ? "rgba(41,98,255,.13)" : "rgba(255,152,0,.16)", z.bull ? "rgba(41,98,255,.7)" : "rgba(255,152,0,.8)", null); });
      if (IND.ob) d.obs.forEach(function (z) { zone(z, z.bull ? "rgba(8,153,129,.12)" : "rgba(242,54,69,.12)", z.bull ? UP : DN, true); });
    });
  };
  Overlay.prototype.draw = function (target) {
    var d = this.d, p = this.p; if (!d || !p) return;
    target.useBitmapCoordinateSpace(function (s) {
      var ctx = s.context, hr = s.horizontalPixelRatio, vr = s.verticalPixelRatio, ts = p.chart.timeScale();
      var x = function (i) { var v = ts.logicalToCoordinate(i); return v === null ? null : v * hr; };
      var y = function (pr) { var v = p.series.priceToCoordinate(pr); return v === null ? null : v * vr; };
      var seg = function (e, solid) {
        var x1 = x(e.a), x2 = x(e.b), yy = y(e.p); if (x1 === null || x2 === null || yy === null) return;
        var col = e.t === "BOS" ? (e.bull ? UP : DN) : (e.bull ? "#067362" : "#B5283A");
        ctx.strokeStyle = col; ctx.lineWidth = (solid ? 1.6 : 1.2) * hr; ctx.setLineDash(solid ? [] : [5 * hr, 4 * hr]);
        ctx.beginPath(); ctx.moveTo(x1, yy); ctx.lineTo(x2, yy); ctx.stroke(); ctx.setLineDash([]);
        ctx.font = Math.round(11 * vr) + "px ui-monospace, Menlo, Consolas, monospace"; ctx.fillStyle = col; ctx.textAlign = "center";
        ctx.textBaseline = e.bull ? "bottom" : "top"; ctx.fillText(e.t, (x1 + x2) / 2, yy + (e.bull ? -2 : 2) * vr);
      };
      var W = s.bitmapSize.width, k = d.k;
      if (IND.ms) { d.inner.ev.forEach(function (e) { seg(e, false); }); d.swing.ev.forEach(function (e) { seg(e, true); }); }
      var text = function (t, xx, yy, col, al, base) { ctx.font = "bold " + Math.round(11 * vr) + "px sans-serif"; ctx.fillStyle = col; ctx.textAlign = al; ctx.textBaseline = base; ctx.fillText(t, xx, yy); };
      var hline = function (x1, yy, col, dash, w) { ctx.strokeStyle = col; ctx.lineWidth = (w || 1.2) * hr; ctx.setLineDash(dash ? [dash * hr, dash * hr] : []); ctx.beginPath(); ctx.moveTo(x1, yy); ctx.lineTo(W, yy); ctx.stroke(); ctx.setLineDash([]); };
      if (IND.lv) (d.lv || []).forEach(function (l) {
        var yy = y(l.p); if (yy === null) return;
        hline(0, yy, "#2962FF", 4, 1.2); text(l.t + " " + fmt(l.p), W - 6 * hr, yy - 2 * vr, "#2962FF", "right", "bottom");
      });
      if (IND.pd && d.ex) {
        var r = d.ex.rng, tx = x(r.ti), bx = x(r.bi), ty = y(r.top), by = y(r.btm);
        if (tx !== null && ty !== null) { hline(Math.max(0, tx), ty, DN, 0, 1.6); text(r.topT, W - 6 * hr, ty - 2 * vr, DN, "right", "bottom"); }
        if (bx !== null && by !== null) { hline(Math.max(0, bx), by, UP, 0, 1.6); text(r.btmT, W - 6 * hr, by + 2 * vr, UP, "right", "top"); }
        if (ty !== null && by !== null) {
          var sx = Math.max(0, Math.min(tx === null ? 0 : tx, bx === null ? 0 : bx)) + 6 * hr;
          text("Premium", sx, ty + 2 * vr, DN, "left", "top"); text("Equilibrium", sx, (ty + by) / 2, "#787B86", "left", "middle"); text("Discount", sx, by - 2 * vr, UP, "left", "bottom");
        }
      }
      if (IND.eq && d.ex) d.ex.eq.forEach(function (e) {
        var x1 = x(e.a), x2 = x(e.b), yy = y(e.p); if (x1 === null || x2 === null || yy === null) return;
        var col = e.hi ? DN : UP;
        ctx.strokeStyle = col; ctx.lineWidth = 1.2 * hr; ctx.setLineDash([2 * hr, 3 * hr]); ctx.beginPath(); ctx.moveTo(x1, yy); ctx.lineTo(x2, yy); ctx.stroke(); ctx.setLineDash([]);
        text(e.hi ? "EQH" : "EQL", (x1 + x2) / 2, yy + (e.hi ? -2 : 2) * vr, col, "center", e.hi ? "bottom" : "top");
      });
      if (IND.swl && d.ex) d.ex.sw.forEach(function (p2) {
        var xx = x(p2.i), yy = y(p2.p); if (xx === null || yy === null) return;
        text(p2.t, xx, yy + (p2.hi ? -4 : 4) * vr, p2.hi ? DN : UP, "center", p2.hi ? "bottom" : "top");
      });
      if (IND.ob) d.obs.forEach(function (z) {
        // ▲ BUY under the bullish block candle, ▼ SELL over the bearish one.
        var xx = x(z.i), yy = y(z.bull ? k.l[z.i] : k.h[z.i]); if (xx === null || yy === null) return;
        var t = z.bull ? "▲ BUY" : "▼ SELL", col = z.bull ? UP : DN;
        ctx.font = "bold " + Math.round(11 * vr) + "px sans-serif";
        var w = ctx.measureText(t).width + 12 * hr, h = 18 * vr, tip = 5 * vr, gap = 4 * vr;
        var top = z.bull ? yy + gap + tip : yy - gap - tip - h;
        ctx.fillStyle = col; ctx.beginPath();
        if (z.bull) { ctx.moveTo(xx, yy + gap); ctx.lineTo(xx - tip, top); ctx.lineTo(xx + tip, top); }
        else { ctx.moveTo(xx, yy - gap); ctx.lineTo(xx - tip, top + h); ctx.lineTo(xx + tip, top + h); }
        ctx.closePath(); ctx.fill();
        ctx.fillRect(xx - w / 2, top, w, h);
        ctx.fillStyle = "#fff"; ctx.textAlign = "center"; ctx.textBaseline = "middle"; ctx.fillText(t, xx, top + h / 2 + 0.5 * vr);
      });
    });
  };

  /* ---------- drawings (trend line, horizontal line, box, text, ruler), kept per market in this browser ---------- */
  // A point is {t: time in seconds (may fall between candles or past the last one), p: price}.
  function Drawings() { this.p = null; var me = this; this.views = [{ zOrder: function () { return "top"; }, renderer: function () { return me; } }]; }
  Drawings.prototype.attached = function (p) { this.p = p; };
  Drawings.prototype.detached = function () { this.p = null; };
  Drawings.prototype.updateAllViews = function () {};
  Drawings.prototype.paneViews = function () { return this.views; };
  Drawings.prototype.update = function () { if (this.p) this.p.requestUpdate(); };
  Drawings.prototype.draw = function (target) {
    var p = this.p; if (!p || !S.B) return;
    var list = D.items.slice(); if (D.temp) list.push(D.temp);
    if (!list.length) return;
    target.useMediaCoordinateSpace(function (s) {
      var ctx = s.context, W = s.mediaSize.width, ts = p.chart.timeScale();
      var X = function (pt) { var v = ts.logicalToCoordinate(toLogical(pt.t)); return v === null ? -1e4 : v; };
      var Y = function (pt) { var v = p.series.priceToCoordinate(pt.p); return v === null ? -1e4 : v; };
      list.forEach(function (d) {
        var col = d.c || "#2962FF", ax = X(d.a), ay = Y(d.a), bx = d.b ? X(d.b) : ax, by = d.b ? Y(d.b) : ay;
        ctx.strokeStyle = col; ctx.fillStyle = col; ctx.lineWidth = 2; ctx.setLineDash([]);
        if (d.k === "line") { ctx.beginPath(); ctx.moveTo(ax, ay); ctx.lineTo(bx, by); ctx.stroke(); dot(ax, ay); dot(bx, by); }
        else if (d.k === "hline") {
          ctx.beginPath(); ctx.moveTo(0, ay); ctx.lineTo(W, ay); ctx.stroke();
          tag(fmt(d.a.p), W - 4, ay - 3, "right", col);
        } else if (d.k === "rect") {
          ctx.globalAlpha = .15; ctx.fillRect(Math.min(ax, bx), Math.min(ay, by), Math.abs(bx - ax), Math.abs(by - ay));
          ctx.globalAlpha = 1; ctx.lineWidth = 1.5; ctx.strokeRect(Math.min(ax, bx), Math.min(ay, by), Math.abs(bx - ax), Math.abs(by - ay));
        } else if (d.k === "text") {
          ctx.font = "600 13px sans-serif"; ctx.textAlign = "left"; ctx.textBaseline = "middle"; ctx.fillStyle = "#131722";
          ctx.fillText(d.x || "", ax, ay);
        } else if (d.k === "ruler") {
          var up = d.b.p >= d.a.p; col = up ? "#2962FF" : "#f23645";
          ctx.globalAlpha = .18; ctx.fillStyle = col; ctx.fillRect(Math.min(ax, bx), Math.min(ay, by), Math.abs(bx - ax), Math.abs(by - ay)); ctx.globalAlpha = 1;
          var diff = d.b.p - d.a.p, pct = d.a.p ? diff / d.a.p * 100 : 0, bars = Math.round(toLogical(d.b.t) - toLogical(d.a.t));
          var txt = (diff >= 0 ? "+" : "") + fmt(diff) + " (" + (diff >= 0 ? "+" : "") + pct.toFixed(2) + "%)  " + bars + " bars";
          tag(txt, (ax + bx) / 2, up ? Math.min(ay, by) - 6 : Math.max(ay, by) + 18, "center", col, true);
        }
      });
      function dot(x, y) { ctx.beginPath(); ctx.arc(x, y, 3, 0, 7); ctx.fillStyle = "#fff"; ctx.fill(); ctx.stroke(); }
      function tag(t, x, y, al, col, box) {
        ctx.font = "600 11px sans-serif"; ctx.textAlign = al; ctx.textBaseline = "bottom";
        if (box) { var w = ctx.measureText(t).width + 12; ctx.fillStyle = col; ctx.fillRect(x - w / 2, y - 16, w, 18); ctx.fillStyle = "#fff"; ctx.fillText(t, x, y); }
        else { ctx.fillStyle = col; ctx.fillText(t, x, y); }
      }
    });
  };
  function barSec() { var B = S.B; return B && B.length > 1 ? B[B.length - 1][0] - B[B.length - 2][0] || 60 : 60; }
  function toLogical(t) {   // time → position on the chart (works across time frames)
    var B = S.B, lo = 0, hi = B.length - 1;
    if (t <= B[0][0]) return (t - B[0][0]) / barSec();
    if (t >= B[hi][0]) return hi + (t - B[hi][0]) / barSec();
    while (hi - lo > 1) { var m = (lo + hi) >> 1; if (B[m][0] <= t) lo = m; else hi = m; }
    return lo + (t - B[lo][0]) / (B[lo + 1][0] - B[lo][0]);
  }
  function toTime(l) {      // chart position → time
    var B = S.B, n = B.length - 1, i = Math.max(0, Math.min(n, Math.floor(l)));
    return B[i][0] + (l - i) * (i < n && l < n ? B[i + 1][0] - B[i][0] : barSec());
  }
  // Times in the visitor's own time zone, like TradingView (the chart library would show UTC).
  var MONS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"], DAYS = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];
  var p2 = function (n) { return n < 10 ? "0" + n : "" + n; };
  function timeLocal(t) {
    var d = new Date(t * 1000);
    return DAYS[d.getDay()] + " " + d.getDate() + " " + MONS[d.getMonth()] + " '" + String(d.getFullYear()).slice(2) + (S.iv === "D" ? "" : "  " + p2(d.getHours()) + ":" + p2(d.getMinutes()));
  }
  function tickLocal(t, type) {   // 0 year, 1 month, 2 day, 3 time, 4 time with seconds
    var d = new Date(t * 1000);
    return type === 0 ? String(d.getFullYear()) : type === 1 ? MONS[d.getMonth()] : type === 2 ? String(d.getDate()) : p2(d.getHours()) + ":" + p2(d.getMinutes());
  }
  function fmt(v) { return Number(v).toLocaleString("en-US", { minimumFractionDigits: S.dp || 2, maximumFractionDigits: S.dp || 2 }); }
  var D = { tool: "cursor", items: [], temp: null, first: null };
  function dKey() { return "qaGbDraw:" + S.sym; }
  function dLoad() { try { D.items = JSON.parse(localStorage.getItem(dKey()) || "[]"); } catch (e) { D.items = []; } D.temp = null; D.first = null; if (S.dr) S.dr.update(); }
  function dSave() { try { localStorage.setItem(dKey(), JSON.stringify(D.items.slice(-100))); } catch (e) {} }
  function pointAt(param) {
    if (!param || !param.point || param.logical === undefined || param.logical === null || !S.B) return null;
    var pr = S.main.coordinateToPrice(param.point.y); if (pr === null) return null;
    var l = S.chart.timeScale().coordinateToLogical(param.point.x); if (l === null) l = param.logical;
    return { t: toTime(l), p: pr };
  }
  function setTool(t) {
    D.tool = t; D.first = null; D.temp = null; if (S.dr) S.dr.update();
    Array.prototype.forEach.call(gb.querySelectorAll("[data-gb-tool]"), function (b) { b.setAttribute("aria-pressed", b.getAttribute("data-gb-tool") === t ? "true" : "false"); });
    stage.style.cursor = t === "cursor" ? "" : "crosshair";
  }
  function onClick(param) {
    if (D.ruler) { D.ruler = false; D.temp = null; S.dr.update(); }   // a finished measurement goes away on the next click
    var pt = pointAt(param); if (!pt || D.tool === "cursor") return;
    if (D.tool === "hline") { D.items.push({ k: "hline", a: pt, c: "#f5b301" }); dSave(); setTool("cursor"); return; }
    if (D.tool === "text") {
      var txt = window.prompt("Text"); if (txt) { D.items.push({ k: "text", a: pt, x: txt.slice(0, 80) }); dSave(); }
      setTool("cursor"); return;
    }
    if (!D.first) { D.first = pt; D.temp = { k: D.tool, a: pt, b: pt, c: D.tool === "rect" ? "#9c27b0" : "#2962FF" }; S.dr.update(); return; }
    var item = { k: D.tool, a: D.first, b: pt, c: D.temp.c };
    if (D.tool !== "ruler") { D.items.push(item); dSave(); setTool("cursor"); }
    else { setTool("cursor"); D.temp = item; D.ruler = true; S.dr.update(); }
  }
  function onMove(param) {
    if (D.first && D.temp) { var pt = pointAt(param); if (pt) { D.temp.b = pt; S.dr.update(); } }
  }

  /* ---------- the chart ---------- */
  var S = { lib: null, chart: null, main: null, vol: null, markers: null, ov: null, dr: null, sym: "", iv: "", timer: null, mtfAt: 0, mtf: null, ok: false, busy: false, type: "candles", last: null };
  // Switched off and taken out of the Indicators menu: fvg, pd, eq, lv, ema, st, vol (their code stays, unused).
  // Defaults: structure, order blocks with volume, trend table, swing labels and the FVG Indicator on.
  // (Key bumped so everyone gets these defaults again, whatever they saved before.)
  var IND_KEY = "qaGbInd4", IND = { ms: true, ob: true, obv: true, fvg: false, table: true, swl: true, pd: false, eq: false, lv: false, ema: false, st: false, vol: false, fvp: true };
  var IND_LIST = [["ms", "Buy and Sell: market structure (BOS / CHoCH)"], ["ob", "Buy and Sell: order blocks + ▲ BUY / ▼ SELL"], ["obv", "Buy and Sell: buy / sell volume in order blocks"],
    ["table", "Buy and Sell: trend table"], ["swl", "Buy and Sell: swing points (HH / HL / LH / LL)"], ["fvp", "FVG Indicator"]];
  try { var saved = JSON.parse(localStorage.getItem(IND_KEY) || "null"); if (saved) IND_LIST.forEach(function (x) { if (typeof saved[x[0]] === "boolean") IND[x[0]] = saved[x[0]]; }); } catch (e) {}
  try { S.type = localStorage.getItem("qaGbType") || "candles"; } catch (e) {}
  var TFS = [["30", "30m"], ["60", "1h"], ["240", "4h"]];   // only these time frames on the chart
  var TF = {}; TFS.forEach(function (t) { TF[t[0]] = t[1]; });

  // TradingView-style top bar and left tool bar (made here so the page HTML stays short).
  var ICON = {
    candles: '<path d="M7 3v3M7 15v3M5 6h4v9H5zM15 5v3M15 17v3M13 8h4v9h-4z"/>',
    bars: '<path d="M7 3v15M4 7h3M7 14h3M15 5v15M12 9h3M15 16h3"/>',
    line: '<path d="M3 16l5-6 4 3 7-8"/>',
    cursor: '<path d="M11 3v6M11 13v6M3 11h6M13 11h6"/>',
    line2: '<path d="M4 18L18 4"/><circle cx="4" cy="18" r="1.6"/><circle cx="18" cy="4" r="1.6"/>',
    hline: '<path d="M2 11h18"/><circle cx="11" cy="11" r="1.6"/>',
    rect: '<rect x="4" y="6" width="14" height="10" rx="1"/>',
    text: '<path d="M5 5h12M11 5v13"/>',
    ruler: '<path d="M3 15L15 3l4 4L7 19z"/><path d="M7 11l2 2M10 8l2 2M13 5l2 2"/>',
    trash: '<path d="M4 6h14M9 6V4h4v2M6 6l1 13h8l1-13"/>',
    zin: '<circle cx="10" cy="10" r="6"/><path d="M14.5 14.5L19 19M7.5 10h5M10 7.5v5"/>',
    zout: '<circle cx="10" cy="10" r="6"/><path d="M14.5 14.5L19 19M7.5 10h5"/>',
    zfit: '<path d="M4 11a7 7 0 1 0 2.1-5"/><path d="M4 3v4h4"/>',
    ind: '<path d="M3 18h16M5 14l4-5 3 3 5-7"/>',
    cam: '<path d="M4 7h3l2-2h4l2 2h3v11H4z"/><circle cx="11" cy="12" r="3"/>',
    full: '<path d="M3 8V3h5M14 3h5v5M19 14v5h-5M8 19H3v-5"/>',
    exit: '<path d="M8 3v5H3M19 8h-5V3M14 19v-5h5M3 14h5v5"/>'
  };
  function svg(n) { return '<svg viewBox="0 0 22 22" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ICON[n] + "</svg>"; }
  var top = document.createElement("div"); top.className = "se-gb__top";
  top.innerHTML =
    '<div class="se-gb__grp" role="group" aria-label="Time frame">' + TFS.map(function (t) { return '<button type="button" data-gb-tf="' + t[0] + '">' + t[1] + "</button>"; }).join("") + "</div>" +
    '<span class="se-gb__sep"></span>' +
    '<div class="se-gb__grp" role="group" aria-label="Chart type">' +
      '<button type="button" data-gb-type="candles" title="Candles" aria-label="Candles">' + svg("candles") + "</button>" +
      '<button type="button" data-gb-type="bars" title="Bars" aria-label="Bars">' + svg("bars") + "</button>" +
      '<button type="button" data-gb-type="line" title="Line" aria-label="Line">' + svg("line") + "</button></div>" +
    '<span class="se-gb__sep"></span>' +
    '<div class="se-gb__ind"><button type="button" data-gb-indbtn aria-expanded="false">' + svg("ind") + "<span>Indicators</span></button>" +
      '<div class="se-gb__menu" data-gb-menu hidden>' + IND_LIST.map(function (x) { return '<label><input type="checkbox" data-gb-ind="' + x[0] + '"> ' + x[1] + "</label>"; }).join("") + "</div></div>" +
    '<span class="se-gb__fill"></span>' +
    '<button type="button" class="se-gb__cam" data-gb-cam title="Save a picture of the chart" aria-label="Save a picture of the chart">' + svg("cam") + "</button>" +
    '<button type="button" data-gb-full title="Full screen" aria-label="Full screen">' + svg("full") + "<span>Full screen</span></button>";
  var side = document.createElement("div"); side.className = "se-gb__side"; side.setAttribute("role", "toolbar"); side.setAttribute("aria-label", "Drawing tools");
  side.innerHTML = [["cursor", "cursor", "Cross"], ["line", "line2", "Trend line"], ["hline", "hline", "Horizontal line"], ["rect", "rect", "Box"], ["text", "text", "Text"], ["ruler", "ruler", "Measure"]].map(function (t) {
    return '<button type="button" data-gb-tool="' + t[0] + '" title="' + t[2] + '" aria-label="' + t[2] + '">' + svg(t[1]) + "</button>";
  }).join("") + '<span class="se-gb__hr"></span>' +
    '<button type="button" data-gb-zoom="in" title="Zoom in" aria-label="Zoom in">' + svg("zin") + "</button>" +
    '<button type="button" data-gb-zoom="out" title="Zoom out" aria-label="Zoom out">' + svg("zout") + "</button>" +
    '<button type="button" data-gb-zoom="fit" title="Reset the view" aria-label="Reset the view">' + svg("zfit") + "</button>" +
    '<span class="se-gb__hr"></span><button type="button" data-gb-clear title="Remove my drawings" aria-label="Remove my drawings">' + svg("trash") + "</button>";
  gb.insertBefore(side, gb.firstChild); gb.insertBefore(top, gb.firstChild);
  gb.appendChild(top.querySelector("[data-gb-menu]"));   // outside the scrolling bar so it isn't cut off
  pro.classList.add("has-gb");

  function load(src) { return new Promise(function (res, rej) { var s = document.createElement("script"); s.src = src; s.async = true; s.onload = res; s.onerror = rej; document.head.appendChild(s); }); }
  function say(t) { note.textContent = t || ""; note.hidden = !t; }
  function build() {
    var L = window.LightweightCharts;
    S.chart = L.createChart(stage, {
      autoSize: true,
      layout: { background: { type: "solid", color: "#FFFFFF" }, textColor: "#131722", fontSize: 11, attributionLogo: true },
      grid: { vertLines: { color: "#F0F3FA" }, horzLines: { color: "#F0F3FA" } },
      rightPriceScale: { borderColor: "#E0E3EB" },
      timeScale: { borderColor: "#E0E3EB", timeVisible: true, secondsVisible: false, rightOffset: 45, tickMarkFormatter: tickLocal },
      crosshair: { mode: 0 },
      localization: { locale: "en-GB", timeFormatter: timeLocal }
    });
    S.vol = S.chart.addSeries(L.HistogramSeries, { priceScaleId: "vol", priceFormat: { type: "volume" }, lastValueVisible: false, priceLineVisible: false });
    S.chart.priceScale("vol").applyOptions({ scaleMargins: { top: 0.85, bottom: 0 } });
    makeMain();
    var line = { lineWidth: 1, priceLineVisible: false, crosshairMarkerVisible: false };
    S.ema = S.chart.addSeries(L.LineSeries, Object.assign({ color: "#2962FF" }, line));
    S.st = S.chart.addSeries(L.LineSeries, Object.assign({}, line, { color: "#4CAF50", lineWidth: 2, lastValueVisible: true }));
    S.chart.subscribeCrosshairMove(function (p) { legend(p && p.logical !== undefined && p.logical !== null ? Math.round(p.logical) : null); onMove(p); });
    S.chart.subscribeClick(onClick);
    applyInd();
  }
  // The price series (candles, bars or line). Changing the type makes a new one and moves the drawings to it.
  function makeMain() {
    var L = window.LightweightCharts;
    if (S.main) { S.main.detachPrimitive(S.ov); S.main.detachPrimitive(S.dr); if (S.fv) S.main.detachPrimitive(S.fv); if (S.markers) S.markers.detach(); S.chart.removeSeries(S.main); }
    var c = { upColor: UP, downColor: DN };
    S.main = S.type === "line" ? S.chart.addSeries(L.LineSeries, { color: "#2962FF", lineWidth: 2 })
      : S.type === "bars" ? S.chart.addSeries(L.BarSeries, c)
      : S.chart.addSeries(L.CandlestickSeries, Object.assign(c, { borderUpColor: UP, borderDownColor: DN, wickUpColor: UP, wickDownColor: DN }));
    S.markers = L.createSeriesMarkers(S.main, []);
    S.ov = S.ov || new Overlay(); S.dr = S.dr || new Drawings();
    S.main.attachPrimitive(S.ov); S.main.attachPrimitive(S.dr);
    if (window.QA_FVGVP) { S.fv = S.fv || new window.QA_FVGVP.Primitive(); S.main.attachPrimitive(S.fv); }
    Array.prototype.forEach.call(gb.querySelectorAll("[data-gb-type]"), function (b) { b.setAttribute("aria-pressed", b.getAttribute("data-gb-type") === S.type ? "true" : "false"); });
  }
  function applyInd() {
    Array.prototype.forEach.call(gb.querySelectorAll("[data-gb-ind]"), function (x) { x.checked = !!IND[x.getAttribute("data-gb-ind")]; });
    table.hidden = !IND.table;
    if (!S.chart) return;
    S.ema.applyOptions({ visible: IND.ema }); S.st.applyOptions({ visible: IND.st }); S.vol.applyOptions({ visible: IND.vol });
    if (S.last) render(S.last, false); else S.dr.update();
  }
  function digits(p) { return p >= 1000 ? 2 : p >= 10 ? 3 : p >= 1 ? 4 : 6; }
  function render(j, fit) {
    var B = j.bars;
    if (S.lb && S.lbKey === S.sym + "|" + S.iv && B.length) {   // keep the second-by-second candle when the 15-second data arrives
      var lt = B[B.length - 1][0];
      if (S.lb[0] === lt) B[B.length - 1] = S.lb.slice(); else if (S.lb[0] > lt) B.push(S.lb.slice());
    }
    var A = analyse(B);
    var dp = digits(B[B.length - 1][4]);
    S.last = j; S.B = B;
    S.main.applyOptions({ priceFormat: { type: "price", precision: dp, minMove: Math.pow(10, -dp) } });
    S.main.setData(S.type === "line" ? B.map(function (b) { return { time: b[0], value: b[4] }; }) : B.map(function (b) { return { time: b[0], open: b[1], high: b[2], low: b[3], close: b[4] }; }));
    var hasVol = B.some(function (b) { return b[5] > 0; });
    S.vol.setData(hasVol ? B.map(function (b) { return { time: b[0], value: b[5], color: b[4] >= b[1] ? "rgba(8,153,129,.3)" : "rgba(242,54,69,.3)" }; }) : []);
    if (j.mtf) S.mtf = j.mtf;
    A.lv = levels(S.mtf && S.mtf["1D"]);
    S.ov.set(A);
    var e9 = ema(A.k.c, 9), st = supertrend(A.k, 10, 3);
    S.ema.setData(B.map(function (b, i) { return { time: b[0], value: e9[i] }; }));
    // One line; the jump where the trend flips is drawn see-through.
    S.st.setData(B.map(function (b, i) { return { time: b[0], value: st[i].v, color: i <= 10 || st[i].up !== st[i - 1].up ? "rgba(0,0,0,0)" : st[i].up ? "#4CAF50" : "#FF5252" }; }));
    S.e9 = e9; S.stv = st; S.dp = dp; legend(null); S.dr.update();
    fvp(B);
    if (fit) S.chart.timeScale().setVisibleLogicalRange({ from: Math.max(0, B.length - 160), to: B.length + 45 });   // room on the right for the order block volume, like TradingView
    if (j.mtf) S.mtf = j.mtf;
    var rows = [["30m", "30"], ["1H", "60"], ["4H", "240"]].map(function (r) {
      var t = S.mtf ? trendOf(S.mtf[r[1]]) : 0;
      return "<tr><th>" + r[0] + "</th><td class=\"" + (t > 0 ? "is-up" : t < 0 ? "is-dn" : "") + "\">" + (t > 0 ? "BULLISH" : t < 0 ? "BEARISH" : "—") + "</td></tr>";
    }).join("");
    table.innerHTML = "<table><tbody>" + rows + "</tbody></table>";
    gb.querySelector("[data-gb-src]").textContent = (j.src || "") + (S.ws && S.ws.readyState === 1 ? " · live" : "");
    live(j); tick();
    var srcWrap = gb.querySelector("[data-gb-src-wrap]"); if (srcWrap) srcWrap.hidden = !j.src;
  }
  // TradingView-style legend: market, O H L C, EMA 9, Supertrend, volume (follows the crosshair).
  var leg = document.createElement("div"); leg.className = "se-gb__legend"; gb.appendChild(leg);
  function legend(i) {
    var B = S.B; if (!B || !B.length || !S.stv) { leg.innerHTML = ""; return; }
    if (i === null || i < 0 || i >= B.length) i = B.length - 1;
    var b = B[i], prev = i ? B[i - 1][4] : b[1], ch = b[4] - prev, up = ch >= 0;
    var vol = b[5] >= 1e6 ? (b[5] / 1e6).toFixed(2) + " M" : b[5] >= 1e3 ? (b[5] / 1e3).toFixed(2) + " K" : (+b[5]).toFixed(2);
    var sel = pro.querySelector("[data-pro-symbol]"), opt = sel && sel.selectedOptions && sel.selectedOptions[0];
    var name = opt && opt.value === S.sym ? opt.textContent : S.sym.split(":").pop();
    var c = up ? "is-up" : "is-dn", st = S.stv[i] || S.stv[S.stv.length - 1];
    leg.innerHTML =
      "<div class=\"se-gb__lg1\"><b>" + esc(name) + " · " + (TF[S.iv] || S.iv) + " · Buy and Sell</b></div>" +
      "<div>O<span class=\"" + c + "\">" + fmt(b[1]) + "</span> H<span class=\"" + c + "\">" + fmt(b[2]) + "</span> L<span class=\"" + c + "\">" + fmt(b[3]) + "</span> C<span class=\"" + c + "\">" + fmt(b[4]) + "</span> <span class=\"" + c + "\">" + (up ? "+" : "") + fmt(ch) + " (" + (up ? "+" : "") + (prev ? (ch / prev * 100).toFixed(2) : "0.00") + "%)</span></div>" +
      (IND.ema ? "<div>EMA <i>9 close</i> <span style=\"color:#5b8cff\">" + fmt(S.e9[i] != null ? S.e9[i] : S.e9[S.e9.length - 1]) + "</span></div>" : "") +
      (IND.st && i >= 10 ? "<div>Supertrend <i>10 3</i> <span style=\"color:" + (st.up ? "#4CAF50" : "#FF5252") + "\">" + fmt(st.v) + "</span></div>" : "") +
      (IND.vol && b[5] > 0 ? "<div>Vol <span class=\"" + c + "\">" + vol + "</span></div>" : "") +
      (IND.fvp && S.fvs ? "<div>FVG Indicator <span style=\"color:#1da370\">" + fvpNote() + "</span></div>" : "") +
      (IND.ms || IND.ob || IND.fvg ? "<div>Buy and Sell <i>" + [IND.ms && "BOS · CHoCH", IND.ob && "OB", IND.fvg && "FVG"].filter(Boolean).join(" · ") + "</i></div>" : "");
  }
  // FVG Volume Profile (assets/js/gb-fvgvp.js, MPL-2.0 port of ChartPrime's indicator). Volume comes from
  // candles about 10 times smaller (e.g. 1m for a 15m chart), fetched at most once a minute.
  var SEC = { "1": 60, "5": 300, "15": 900, "30": 1800, "60": 3600, "240": 14400, "D": 86400 };
  var LOWER = { "15": "1", "30": "1", "60": "5", "240": "15", "D": "60" };
  function setFv(list) { S.fv.set(list); S.fvs = list; legend(null); }
  function fvp(B) {
    if (!S.fv) return;
    if (!IND.fvp) { S.fv.set(null); S.fvs = null; legend(null); return; }
    var lo = LOWER[S.iv], key = S.sym + "|" + lo, have = S.fvLow && S.fvLow.key === key ? S.fvLow.bars : null;
    setFv(window.QA_FVGVP.compute(B, SEC[S.iv] || 60, have));
    if (!lo || (S.fvLow && S.fvLow.key === key && Date.now() - S.fvLow.at < 60000) || S.fvBusy) return;
    S.fvBusy = true;
    fetch(API + "?s=" + encodeURIComponent(S.sym) + "&i=" + lo, { headers: { Accept: "application/json" } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j || !j.ok || key !== S.sym + "|" + LOWER[S.iv]) return;
        S.fvLow = { key: key, at: Date.now(), bars: j.bars };
        if (S.B && IND.fvp) setFv(window.QA_FVGVP.compute(S.B, SEC[S.iv] || 60, j.bars));
      })
      .catch(function () {})
      .then(function () { S.fvBusy = false; });
  }
  // "2 gaps · 1 below the screen": where the open gaps are compared with the visible prices.
  function fvpNote() {
    var n = S.fvs.length; if (!n) return "no open gaps on this time frame";
    var r = S.chart && S.chart.timeScale().getVisibleLogicalRange(), B = S.B, lo = Infinity, hi = -Infinity;
    if (r) for (var i = Math.max(0, Math.floor(r.from)); i <= Math.min(B.length - 1, Math.ceil(r.to)); i++) { lo = Math.min(lo, B[i][3]); hi = Math.max(hi, B[i][2]); }
    var below = S.fvs.filter(function (f) { return f.top < lo; }).length, above = S.fvs.filter(function (f) { return f.bot > hi; }).length;
    return n + (n === 1 ? " gap" : " gaps") + (below ? " · " + below + " below the screen" : "") + (above ? " · " + above + " above the screen" : "");
  }
  function esc(t) { return String(t).replace(/[&<>"]/g, function (m) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;" }[m]; }); }
  /* Live like TradingView: Binance's public streams (no key, no login): every trade moves the last candle
     and the price label, the kline stream keeps open/high/low/volume exact, and a countdown under the
     price shows when the candle closes. Indicators are redrawn with the 15-second data. If the stream
     can't connect, the chart simply keeps the 15-second updates. */
  var WSIV = { "1": "1m", "5": "5m", "15": "15m", "30": "30m", "60": "1h", "240": "4h", "D": "1d" };
  var clock = document.createElement("div"); clock.className = "se-gb__clock"; clock.hidden = true; stage.appendChild(clock);
  function draw() {
    S.raf = 0;
    var B = S.B; if (!B || !B.length || !S.main) return;
    var bar = B[B.length - 1];
    S.main.update(S.type === "line" ? { time: bar[0], value: bar[4] } : { time: bar[0], open: bar[1], high: bar[2], low: bar[3], close: bar[4] });
    if (S.hasVol) S.vol.update({ time: bar[0], value: bar[5], color: bar[4] >= bar[1] ? "rgba(8,153,129,.3)" : "rgba(242,54,69,.3)" });
    legend(null); tick();
  }
  function later() { if (!S.raf) S.raf = (window.requestAnimationFrame || setTimeout)(draw); }
  function tick() {   // countdown to the candle close, under the last price (like TradingView)
    var B = S.B, live = S.ws && S.ws.readyState === 1 && !S.closed && S.main && B && B.length && SEC[S.iv];
    if (!live) { clock.hidden = true; return; }
    var bar = B[B.length - 1], left = Math.max(0, bar[0] + SEC[S.iv] - Math.floor(Date.now() / 1000));
    var y = S.main.priceToCoordinate(bar[4]), w = S.chart.priceScale("right").width(), h = stage.clientHeight - 28;
    if (y == null || y < 0 || y > h || !w) { clock.hidden = true; return; }
    var hh = Math.floor(left / 3600), mm = Math.floor(left % 3600 / 60), ss = left % 60, p2 = function (n) { return (n < 10 ? "0" : "") + n; };
    clock.textContent = (hh ? (S.iv === "D" ? hh + "h " + p2(mm) + "m" : p2(hh) + ":" + p2(mm) + ":" + p2(ss)) : p2(mm) + ":" + p2(ss));
    clock.style.cssText = "top:" + Math.round(y + 10) + "px;width:" + w + "px;background:" + (bar[4] >= bar[1] ? "#089981" : "#F23645");
    clock.hidden = false;
  }
  setInterval(function () { if (!document.hidden) tick(); }, 1000);
  function onTick(d) {
    if (S.wsKey !== S.sym + "|" + S.iv || !S.B || !S.B.length) return;
    var B = S.B, last = B[B.length - 1], len = SEC[S.iv];
    if (d.e === "markPriceUpdate") {   // spot index (US dollars), every second
      if (!S.idxK || !(+d.i > 0)) return;
      S.closed = spotClosed(d.E);
      if (S.closed) { tick(); return; }
      d = { e: "aggTrade", T: d.E, p: Math.round(+d.i * S.idxK * 1000) / 1000, q: 0 };
    } else if (d.e === "kline" && d.k && S.idxK) {   // index mode: the futures candle only gives the volume
      if (Math.floor(d.k.t / 1000) === last[0]) { last[5] = +d.k.v; later(); }
      return;
    }
    if (d.e === "kline" && d.k) {
      var k = d.k, bar = [Math.floor(k.t / 1000), +k.o, +k.h, +k.l, +k.c, +k.v];
      if (bar[0] < last[0]) return;
      if (bar[0] === last[0]) { bar[2] = Math.max(bar[2], last[2]); bar[3] = Math.min(bar[3], last[3]); B[B.length - 1] = bar; } else B.push(bar);
    } else if (d.e === "aggTrade") {
      var t = Math.floor(d.T / 1000), p = +d.p, q = +d.q;
      if (!(p > 0) || t < last[0]) return;
      if (t >= last[0] + len) {   // a new candle starts before the kline stream says so
        var open = last[0] + Math.floor((t - last[0]) / len) * len;
        B.push([open, p, p, p, p, q]);
      } else { last[4] = p; if (p > last[2]) last[2] = p; if (p < last[3]) last[3] = p; }
    } else return;
    S.lb = B[B.length - 1].slice(); S.lbKey = S.wsKey;
    later();
    // Indicators follow the live price like on TradingView: at once when a new candle starts, otherwise every 2 seconds.
    if (B.length !== S.rcN || Date.now() - (S.rcAt || 0) > 2000) recalc();
  }
  function recalc() {
    if (!S.last || !S.B || S.rcBusy) return;
    S.rcN = S.B.length; S.rcAt = Date.now(); S.rcBusy = true;
    var j = {}; for (var k in S.last) j[k] = S.last[k];
    j.bars = S.B; j.mtf = null;
    try { render(j, false); } finally { S.rcBusy = false; }
  }
  // OANDA markets: the latest OANDA price from our server every second (same feed as TradingView's OANDA charts).
  function poll(key, sym) {
    var fails = 0, busy = false, api = API.replace("candles.php", "live-price.php");
    var p = { readyState: 1, close: function () { clearInterval(p.t); p.readyState = 3; } };
    p.t = setInterval(function () {
      if (busy || document.hidden || S.wsKey !== key) return;
      busy = true;
      fetch(api + "?s=" + encodeURIComponent(sym), { cache: "no-store", headers: { Accept: "application/json" } })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d || !d.ok) { if (++fails > 20) p.close(); return; }
          fails = 0; S.closed = !d.open;
          if (d.open) onTick({ e: "aggTrade", T: d.t * 1000, p: d.p, q: 0 });
          else tick();
        })
        .catch(function () { if (++fails > 20) p.close(); })
        .then(function () { busy = false; });
    }, 1000);
    S.ws = p;
    var el = gb.querySelector("[data-gb-src]"); if (el && !/ · live$/.test(el.textContent)) el.textContent += " · live";
  }
  // Spot gold and silver don't trade Friday 17:00 to Sunday 18:00 and 17:00–18:00 on weekdays (New York time).
  var NY = window.Intl && Intl.DateTimeFormat ? new Intl.DateTimeFormat("en-US", { timeZone: "America/New_York", weekday: "short", hour: "numeric", hourCycle: "h23" }) : null;
  function spotClosed(ms) {
    if (!NY) return false;
    var parts = {}; NY.formatToParts(new Date(ms)).forEach(function (x) { parts[x.type] = x.value; });
    var w = parts.weekday, h = +parts.hour;
    return w === "Sat" || (w === "Fri" && h >= 17) || (w === "Sun" && h < 18) || (w !== "Sun" && h === 17);
  }
  function live(j) {
    var key = j.live && WSIV[S.iv] && window.WebSocket ? S.sym + "|" + S.iv : "";
    S.hasVol = j.bars.some(function (b) { return b[5] > 0; });
    if (key && S.wsKey === key && S.ws && S.ws.readyState <= 1) return;
    if (S.ws) { S.ws.onclose = null; try { S.ws.close(); } catch (e) {} S.ws = null; }
    clearTimeout(S.wsRetry); S.wsKey = key; S.closed = false; clock.hidden = true;
    S.idxK = key && j.live.ex === "bi" ? +j.live.k || 1 : 0;
    if (!key) return;
    if (j.live.ex === "oa") { poll(key, j.live.sym); return; }
    var s = String(j.live.sym).toLowerCase();
    var url = j.live.ex === "bi" ? "wss://fstream.binance.com/market/stream?streams=" + s + "@markPrice@1s/" + s + "@kline_" + WSIV[S.iv]
      : (j.live.ex === "bf" ? "wss://fstream.binance.com/market/stream?streams=" : "wss://data-stream.binance.vision/stream?streams=") + s + "@kline_" + WSIV[S.iv] + "/" + s + "@aggTrade";
    var ws; try { ws = new WebSocket(url); } catch (e) { return; }
    S.ws = ws; S.wsFails = S.wsFails || 0;
    ws.onopen = function () { S.wsFails = 0; var el = gb.querySelector("[data-gb-src]"); if (el && S.last && !/ · live$/.test(el.textContent)) el.textContent += " · live"; tick(); };
    ws.onmessage = function (m) { var d; try { d = JSON.parse(m.data); } catch (e) { return; } if (d && d.data) onTick(d.data); };
    ws.onclose = function () {
      clock.hidden = true;
      var el = gb.querySelector("[data-gb-src]"); if (el) el.textContent = el.textContent.replace(/ · live$/, "");
      if (S.ws !== ws || ++S.wsFails > 5) return;   // gave up: the 15-second updates carry on
      S.wsRetry = setTimeout(function () { if (S.ws === ws && S.last) { S.ws = null; S.wsKey = ""; live(S.last); } }, 3000 * S.wsFails);
    };
  }
  function fetchNow(fit) {
    var sym = S.sym, iv = S.iv;
    if (S.busy && !fit) return; S.busy = true;
    var part = !fit && S.B && S.B.length > 20 && S.bKey === sym + "|" + iv;   // updates: only the newest candles, joined onto the history
    if (fit) say("Loading the Buy and Sell chart…");
    return fetch(API + "?s=" + encodeURIComponent(sym) + "&i=" + iv + (part ? "&n=5" : ""), { headers: { Accept: "application/json" } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (sym !== S.sym || iv !== S.iv) return;
        if (!j.ok) { S.ok = false; say(j.error || "Prices could not be loaded."); if (fit) noData(j); return; }
        if (part) j.bars = join(S.B, j.bars); else S.bKey = sym + "|" + iv;
        S.ok = true; say(""); render(j, fit);
        if (fit || Date.now() - S.mtfAt > 300000) fetchMtf(sym, iv);   // the trend table comes afterwards, so the candles never wait for it
      })
      .catch(function (e) { if (window.console) console.error("Buy and Sell chart:", e); if (fit) say("Prices could not be loaded. Please check your internet."); })
      .then(function () { S.busy = false; });
  }
  // Trend table (15m / 30m / 1H / 4H) and the day high / low: asked for on its own, after the candles are on screen.
  function fetchMtf(sym, iv) {
    if (S.mtfBusy) return; S.mtfBusy = true; S.mtfAt = Date.now();
    fetch(API + "?s=" + encodeURIComponent(sym) + "&i=" + iv + "&n=1&mtf=1", { headers: { Accept: "application/json" } })
      .then(function (r) { return r.json(); })
      .then(function (j) { if (j && j.ok && j.mtf && sym === S.sym) { S.mtf = j.mtf; recalc(); } else S.mtfAt = 0; })
      .catch(function () { S.mtfAt = 0; })
      .then(function () { S.mtfBusy = false; });
  }
  // Newest candles from an update put onto the history: same time replaces, newer is added.
  function join(old, add) {
    var B = old.slice();
    add.forEach(function (b) {
      for (var i = B.length - 1; i >= 0 && B[i][0] > b[0]; i--);
      if (i >= 0 && B[i][0] === b[0]) B[i] = b; else if (i === B.length - 1) B.push(b); else B.splice(i + 1, 0, b);
    });
    return B.length > 1500 ? B.slice(-1500) : B;
  }
  // No data for this market: the message is already on the chart; there is no other chart to fall back to.
  function noData() {}
  function markTf() { Array.prototype.forEach.call(gb.querySelectorAll("[data-gb-tf]"), function (b) { b.setAttribute("aria-pressed", b.getAttribute("data-gb-tf") === S.iv ? "true" : "false"); }); }
  function follow() {
    var sym = tv.getAttribute("data-symbol") || "OANDA:XAUUSD", iv = tv.getAttribute("data-interval") || "30"; if (!TF[iv]) iv = "30";
    if (sym === S.sym && iv === S.iv) return;
    var symChanged = sym !== S.sym;
    S.sym = sym; S.iv = iv; S.mtfAt = 0; S.lb = null; markTf();
    if (symChanged) { S.mtf = null; dLoad(); }
    if (S.chart) { S.markers.setMarkers([]); S.ov.set(null); S.B = null; S.last = null; legend(null); S.dr.update(); fetchNow(true); }
  }
  function start() {
    if (S.lib) return S.lib;
    say("Loading the Buy and Sell chart…");
    S.lib = load(LIB).then(function () { build(); follow(); fetchNow(true); })
      .catch(function () { say("The chart could not be loaded. Please refresh the page."); });
    clearInterval(S.timer);
    S.timer = setInterval(function () { if (!document.hidden && S.chart && !gb.hidden && !pro.hidden) fetchNow(false); }, 15000);
    return S.lib;
  }
  function show(which, remember) {
    var isGb = which === "gb";
    gb.hidden = !isGb; tv.hidden = isGb; pro.classList.toggle("is-gb", isGb);
    // One line: on the Gold Bank chart the market list sits at the start of the chart's own toolbar.
    var mk = pro.querySelector(".se-pro__market"), bar = pro.querySelector(".se-pro__bar");
    if (mk && bar) {
      if (isGb && mk.parentNode !== top) top.insertBefore(mk, top.firstChild);
      if (!isGb && mk.parentNode !== bar) bar.insertBefore(mk, bar.firstChild);
    }
    Array.prototype.forEach.call(tabs, function (b) { b.setAttribute("aria-pressed", b.getAttribute("data-gb-tab") === which ? "true" : "false"); });
    if (remember) { S.userPicked = true; try { localStorage.setItem(PREF, which); } catch (e) {} }
    if (isGb) { start(); if (S.chart) fetchNow(!S.ok); }
  }

  /* ---------- buttons ---------- */
  Array.prototype.forEach.call(tabs, function (b) { b.addEventListener("click", function () { show(b.getAttribute("data-gb-tab"), true); }); });
  gb.addEventListener("click", function (e) {
    var b = e.target.closest("button"); if (!b) return;
    if (b.hasAttribute("data-gb-tf")) {
      var v = b.getAttribute("data-gb-tf"), twin = pro.querySelector('[data-pro-tf="' + v + '"]');
      if (twin) twin.click();   // keeps the 1m / 15m / 1H buttons and the TradingView tab in step
      else { Array.prototype.forEach.call(pro.querySelectorAll("[data-pro-tf]"), function (x) { x.setAttribute("aria-pressed", "false"); }); tv.setAttribute("data-interval", v); }
    } else if (b.hasAttribute("data-gb-type")) {
      S.type = b.getAttribute("data-gb-type"); try { localStorage.setItem("qaGbType", S.type); } catch (x) {}
      if (S.chart) { makeMain(); if (S.last) render(S.last, false); }
    } else if (b.hasAttribute("data-gb-indbtn")) {
      var m = gb.querySelector("[data-gb-menu]"); m.hidden = !m.hidden; b.setAttribute("aria-expanded", m.hidden ? "false" : "true");
    } else if (b.hasAttribute("data-gb-tool")) setTool(b.getAttribute("data-gb-tool"));
    else if (b.hasAttribute("data-gb-zoom")) zoom(b.getAttribute("data-gb-zoom"));
    else if (b.hasAttribute("data-gb-clear")) {
      if (D.items.length && window.confirm("Remove all your drawings on this market?")) { D.items = []; dSave(); }
      D.temp = null; D.first = null; if (S.dr) S.dr.update();
    } else if (b.hasAttribute("data-gb-full")) {
      var fsEl = document.fullscreenElement || document.webkitFullscreenElement;
      if (fsEl) (document.exitFullscreen || document.webkitExitFullscreen).call(document);
      else if (pro.classList.contains("is-full")) setFull(false);
      else if (pro.requestFullscreen) pro.requestFullscreen().catch(function () { setFull(true); });
      else if (pro.webkitRequestFullscreen) pro.webkitRequestFullscreen();
      else setFull(true);
    } else if (b.hasAttribute("data-gb-cam") && S.chart) {
      var cv = S.chart.takeScreenshot(), a = document.createElement("a");
      a.download = "buy-and-sell-" + S.sym.replace(/[^A-Z0-9]+/gi, "-").toLowerCase() + "-" + (TF[S.iv] || S.iv) + ".png";
      a.href = cv.toDataURL("image/png"); document.body.appendChild(a); a.click(); a.remove();
    }
  });
  gb.addEventListener("change", function (e) {
    var x = e.target.closest("[data-gb-ind]"); if (!x) return;
    IND[x.getAttribute("data-gb-ind")] = x.checked;
    try { localStorage.setItem(IND_KEY, JSON.stringify(IND)); } catch (er) {}
    applyInd();
  });
  document.addEventListener("click", function (e) {
    var m = gb.querySelector("[data-gb-menu]");
    if (m && !m.hidden && !e.target.closest(".se-gb__ind") && !e.target.closest("[data-gb-menu]")) { m.hidden = true; gb.querySelector("[data-gb-indbtn]").setAttribute("aria-expanded", "false"); }
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && pro.classList.contains("is-full") && !document.fullscreenElement) setFull(false);
    if (e.key === "Escape" && (D.first || D.temp || D.tool !== "cursor")) { setTool("cursor"); }
  });
  // Zoom buttons: in / out keep the newest candle where it is (like TradingView); "fit" goes back to the normal view.
  function zoom(how) {
    if (!S.chart) return;
    var ts = S.chart.timeScale(), r = ts.getVisibleLogicalRange(), n = S.B ? S.B.length : 0;
    if (how === "fit" || !r) {
      ts.setVisibleLogicalRange({ from: Math.max(0, n - 160), to: n + 45 });
      S.chart.priceScale("right").applyOptions({ autoScale: true });
      return;
    }
    var w = r.to - r.from, nw = Math.max(12, Math.min(3000, how === "in" ? w * 0.7 : w / 0.7));
    ts.setVisibleLogicalRange({ from: r.to - nw, to: r.to });
  }
  // Phones without the Fullscreen API: move the chart box to the top of the page (outside boxes that would trap it) and back.
  var holder = null;
  function setFull(on) {
    if (on && !holder) { holder = document.createComment("gold-bank-chart"); pro.parentNode.insertBefore(holder, pro); document.body.appendChild(pro); }
    if (!on && holder) { holder.parentNode.insertBefore(pro, holder); holder.remove(); holder = null; }
    pro.classList.toggle("is-full", on); document.documentElement.classList.toggle("se-noscroll", on); fullBtn(on);
  }
  function fullBtn(on) {
    var b = gb.querySelector("[data-gb-full]"); if (!b) return;
    b.innerHTML = svg(on ? "exit" : "full") + "<span>" + (on ? "Exit full screen" : "Full screen") + "</span>";
    b.setAttribute("aria-label", on ? "Exit full screen" : "Full screen"); b.title = on ? "Exit full screen" : "Full screen";
  }
  ["fullscreenchange", "webkitfullscreenchange"].forEach(function (ev) {
    document.addEventListener(ev, function () { fullBtn(!!(document.fullscreenElement || document.webkitFullscreenElement) || pro.classList.contains("is-full")); });
  });

  new MutationObserver(follow).observe(tv, { attributes: true, attributeFilter: ["data-symbol", "data-interval"] });
  S.sym = tv.getAttribute("data-symbol") || "OANDA:XAUUSD"; S.iv = tv.getAttribute("data-interval") || "30"; if (!TF[S.iv]) S.iv = "30";
  markTf(); dLoad(); setTool("cursor"); applyInd();
  show("gb", false);   // only the Buy and Sell chart (the OANDA / TradingView chart was taken off)
})();
