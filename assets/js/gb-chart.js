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
  function pattern(k) {
    var n = k.c.length, i = n - 2; if (i < 3) return null;
    var o = k.o, c = k.c, h = k.h, l = k.l, e = ema(c, 50);
    var body = function (j) { return Math.abs(c[j] - o[j]); }, rng = function (j) { return Math.max(h[j] - l[j], 1e-9); };
    var up = function (j) { return h[j] - Math.max(o[j], c[j]); }, dn = function (j) { return Math.min(o[j], c[j]) - l[j]; };
    var avg = 0; for (var q = i - 13; q <= i; q++) avg += body(Math.max(q, 0)); avg /= 14;
    var bull = function (j) { return c[j] > o[j]; }, bear = function (j) { return c[j] < o[j]; };
    var low = c[i] < e[i], high = c[i] > e[i];
    if (bear(i - 2) && body(i - 1) < body(i - 2) * 0.5 && bull(i) && c[i] > (o[i - 2] + c[i - 2]) / 2 && body(i) > avg) return ["Morning Star", true];
    if (bull(i - 2) && body(i - 1) < body(i - 2) * 0.5 && bear(i) && c[i] < (o[i - 2] + c[i - 2]) / 2 && body(i) > avg) return ["Evening Star", false];
    if (bull(i) && bull(i - 1) && bull(i - 2) && c[i] > c[i - 1] && c[i - 1] > c[i - 2] && body(i) > avg * 0.7 && body(i - 1) > avg * 0.7) return ["Three White Soldiers", true];
    if (bear(i) && bear(i - 1) && bear(i - 2) && c[i] < c[i - 1] && c[i - 1] < c[i - 2] && body(i) > avg * 0.7 && body(i - 1) > avg * 0.7) return ["Three Black Crows", false];
    if (bear(i - 1) && bull(i) && c[i] >= o[i - 1] && o[i] <= c[i - 1] && body(i) > body(i - 1)) return ["Bullish Engulfing", true];
    if (bull(i - 1) && bear(i) && o[i] >= c[i - 1] && c[i] <= o[i - 1] && body(i) > body(i - 1)) return ["Bearish Engulfing", false];
    if (bear(i - 1) && bull(i) && c[i] <= o[i - 1] && o[i] >= c[i - 1] && body(i) < body(i - 1) * 0.6) return ["Bullish Harami", true];
    if (bull(i - 1) && bear(i) && o[i] <= c[i - 1] && c[i] >= o[i - 1] && body(i) < body(i - 1) * 0.6) return ["Bearish Harami", false];
    if (body(i) <= rng(i) * 0.1) return ["Doji", null];
    if (dn(i) >= body(i) * 2 && up(i) <= body(i) * 0.5 && low) return ["Hammer", true];
    if (up(i) >= body(i) * 2 && dn(i) <= body(i) * 0.5 && low) return ["Inverted Hammer", true];
    if (dn(i) >= body(i) * 2 && up(i) <= body(i) * 0.5 && high) return ["Hanging Man", false];
    if (up(i) >= body(i) * 2 && dn(i) <= body(i) * 0.5 && high) return ["Shooting Star", false];
    if (up(i) <= rng(i) * 0.05 && dn(i) <= rng(i) * 0.05 && body(i) > avg) return [bull(i) ? "Bullish Marubozu" : "Bearish Marubozu", bull(i)];
    return null;
  }
  function analyse(B) {
    var k = cols(B), a = atr(k, 14);
    var inner = structure(k, INTERNAL, a), swing = structure(k, SWING, null);
    var obs = alive(inner.obs, k, KEEP_OB, true);
    // Overlapping blocks of the same side: keep the older one.
    obs = obs.filter(function (z, idx) {
      return !obs.some(function (y, j) { return j < idx && y.bull === z.bull && y.i < z.i && z.bot < y.top && z.top > y.bot; });
    });
    return { k: k, inner: inner, swing: swing, obs: obs, fvg: alive(gaps(k, a), k, KEEP_FVG, true), pat: pattern(k) };
  }
  function trendOf(B) { if (!B || B.length < 20) return 0; return structure(cols(B), INTERNAL, null).trend; }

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
      var zone = function (z, fill, line, label) {
        var x1 = x(z.i), y1 = y(z.top), y2 = y(z.bot); if (x1 === null || y1 === null || y2 === null) return;
        x1 = Math.max(0, x1);
        ctx.fillStyle = fill; ctx.fillRect(x1, y1, W - x1, y2 - y1);
        if (line) { ctx.strokeStyle = line; ctx.lineWidth = Math.max(1, hr); ctx.setLineDash([4 * hr, 3 * hr]); ctx.beginPath(); ctx.moveTo(x1, (y1 + y2) / 2); ctx.lineTo(W, (y1 + y2) / 2); ctx.stroke(); ctx.setLineDash([]); }
        if (label) { ctx.font = Math.round(10 * vr) + "px sans-serif"; ctx.fillStyle = line || "#ccc"; ctx.textAlign = "left"; ctx.textBaseline = "middle"; ctx.fillText(label, x1 + 6 * hr, (y1 + y2) / 2 - 7 * vr); }
      };
      d.fvg.forEach(function (z) { zone(z, z.bull ? "rgba(8,153,129,.10)" : "rgba(242,54,69,.10)", null, null); });
      d.obs.forEach(function (z) { zone(z, z.bull ? "rgba(8,153,129,.18)" : "rgba(242,54,69,.18)", z.bull ? "rgba(8,153,129,.9)" : "rgba(242,54,69,.9)", z.bull ? "Bullish OB" : "Bearish OB"); });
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
        var col = e.t === "BOS" ? (e.bull ? UP : DN) : (e.bull ? "#26c6a6" : "#ff6b7a");
        ctx.strokeStyle = col; ctx.lineWidth = (solid ? 1.6 : 1) * hr; ctx.setLineDash(solid ? [] : [5 * hr, 4 * hr]);
        ctx.beginPath(); ctx.moveTo(x1, yy); ctx.lineTo(x2, yy); ctx.stroke(); ctx.setLineDash([]);
        ctx.font = (solid ? "bold " : "") + Math.round(10 * vr) + "px sans-serif"; ctx.fillStyle = col; ctx.textAlign = "center";
        ctx.textBaseline = e.bull ? "bottom" : "top"; ctx.fillText(e.t, (x1 + x2) / 2, yy + (e.bull ? -3 : 3) * vr);
      };
      d.inner.ev.forEach(function (e) { seg(e, false); });
      d.swing.ev.forEach(function (e) { seg(e, true); });
    });
  };

  /* ---------- the chart ---------- */
  var S = { lib: null, chart: null, candles: null, vol: null, markers: null, ov: null, sym: "", iv: "", timer: null, mtfAt: 0, mtf: null, ok: false, busy: false };
  function load(src) { return new Promise(function (res, rej) { var s = document.createElement("script"); s.src = src; s.async = true; s.onload = res; s.onerror = rej; document.head.appendChild(s); }); }
  function say(t) { note.textContent = t || ""; note.hidden = !t; }
  function build() {
    var L = window.LightweightCharts;
    S.chart = L.createChart(stage, {
      autoSize: true,
      layout: { background: { type: "solid", color: "#09101E" }, textColor: "#9AA7BA", fontSize: 11, attributionLogo: true },
      grid: { vertLines: { color: "rgba(255,255,255,.04)" }, horzLines: { color: "rgba(255,255,255,.04)" } },
      rightPriceScale: { borderColor: "rgba(255,255,255,.1)" },
      timeScale: { borderColor: "rgba(255,255,255,.1)", timeVisible: true, secondsVisible: false, rightOffset: 8 },
      crosshair: { mode: 0 },
      localization: { locale: "en-GB" }
    });
    S.candles = S.chart.addSeries(L.CandlestickSeries, { upColor: UP, downColor: DN, borderUpColor: UP, borderDownColor: DN, wickUpColor: UP, wickDownColor: DN });
    S.vol = S.chart.addSeries(L.HistogramSeries, { priceScaleId: "vol", priceFormat: { type: "volume" }, lastValueVisible: false, priceLineVisible: false });
    S.chart.priceScale("vol").applyOptions({ scaleMargins: { top: 0.85, bottom: 0 } });
    var line = { lineWidth: 1, priceLineVisible: false, crosshairMarkerVisible: false };
    S.ema = S.chart.addSeries(L.LineSeries, Object.assign({ color: "#2962FF" }, line));
    S.st = S.chart.addSeries(L.LineSeries, Object.assign({}, line, { color: "#4CAF50", lineWidth: 2, lastValueVisible: true }));
    S.markers = L.createSeriesMarkers(S.candles, []);
    S.chart.subscribeCrosshairMove(function (p) { legend(p && p.logical !== undefined && p.logical !== null ? Math.round(p.logical) : null); });
    S.ov = new Overlay(); S.candles.attachPrimitive(S.ov);
  }
  function digits(p) { return p >= 1000 ? 2 : p >= 10 ? 3 : p >= 1 ? 4 : 6; }
  function render(j, fit) {
    var B = j.bars, A = analyse(B);
    var dp = digits(B[B.length - 1][4]);
    S.candles.applyOptions({ priceFormat: { type: "price", precision: dp, minMove: Math.pow(10, -dp) } });
    S.candles.setData(B.map(function (b) { return { time: b[0], open: b[1], high: b[2], low: b[3], close: b[4] }; }));
    var hasVol = B.some(function (b) { return b[5] > 0; });
    S.vol.setData(hasVol ? B.map(function (b) { return { time: b[0], value: b[5], color: b[4] >= b[1] ? "rgba(8,153,129,.35)" : "rgba(242,54,69,.35)" }; }) : []);
    S.markers.setMarkers(A.obs.map(function (z) {
      return { time: B[z.i][0], position: z.bull ? "belowBar" : "aboveBar", color: z.bull ? UP : DN, shape: z.bull ? "arrowUp" : "arrowDown", text: z.bull ? "BUY" : "SELL" };
    }).sort(function (a, b) { return a.time - b.time; }));
    S.ov.set(A);
    var e9 = ema(A.k.c, 9), st = supertrend(A.k, 10, 3);
    S.ema.setData(B.map(function (b, i) { return { time: b[0], value: e9[i] }; }));
    // One line; the jump where the trend flips is drawn see-through.
    S.st.setData(B.map(function (b, i) { return { time: b[0], value: st[i].v, color: i <= 10 || st[i].up !== st[i - 1].up ? "rgba(0,0,0,0)" : st[i].up ? "#4CAF50" : "#FF5252" }; }));
    S.B = B; S.e9 = e9; S.stv = st; S.dp = dp; legend(null);
    if (fit) S.chart.timeScale().setVisibleLogicalRange({ from: Math.max(0, B.length - 150), to: B.length + 8 });
    if (j.mtf) S.mtf = j.mtf;
    var rows = [["15m", "15"], ["1H", "60"], ["4H", "240"], ["1D", "1D"]].map(function (r) {
      var t = S.mtf ? trendOf(S.mtf[r[1]]) : 0;
      return "<tr><th>" + r[0] + "</th><td class=\"" + (t > 0 ? "is-up" : t < 0 ? "is-dn" : "") + "\">" + (t > 0 ? "BULLISH" : t < 0 ? "BEARISH" : "—") + "</td></tr>";
    }).join("");
    var pat = A.pat ? "<tr><td colspan=\"2\" class=\"" + (A.pat[1] === true ? "is-up" : A.pat[1] === false ? "is-dn" : "") + "\">" + A.pat[0] + "</td></tr>" : "<tr><td colspan=\"2\">None</td></tr>";
    table.innerHTML = "<table><tbody>" + rows + "<tr><th colspan=\"2\" class=\"gb-tab__h\">Detected pattern</th></tr>" + pat + "</tbody></table>";
    gb.querySelector("[data-gb-src]").textContent = j.src;
  }
  // TradingView-style legend: market, O H L C, EMA 9, Supertrend, volume (follows the crosshair).
  var leg = document.createElement("div"); leg.className = "se-gb__legend"; gb.appendChild(leg);
  var TF = { "1": "1m", "15": "15m", "60": "1H" };
  function legend(i) {
    var B = S.B; if (!B || !B.length) { leg.innerHTML = ""; return; }
    if (i === null || i < 0 || i >= B.length) i = B.length - 1;
    var b = B[i], prev = i ? B[i - 1][4] : b[1], ch = b[4] - prev, up = ch >= 0, dp = S.dp;
    var f = function (v) { return Number(v).toLocaleString("en-US", { minimumFractionDigits: dp, maximumFractionDigits: dp }); };
    var vol = b[5] >= 1e6 ? (b[5] / 1e6).toFixed(2) + " M" : b[5] >= 1e3 ? (b[5] / 1e3).toFixed(2) + " K" : (+b[5]).toFixed(2);
    var sel = pro.querySelector("[data-pro-symbol]"), opt = sel && sel.selectedOptions && sel.selectedOptions[0];
    var name = opt && opt.value === S.sym ? opt.textContent : S.sym.split(":").pop();
    var c = up ? "is-up" : "is-dn", st = S.stv[i];
    leg.innerHTML =
      "<div class=\"se-gb__lg1\"><b>" + esc(name) + " · " + (TF[S.iv] || S.iv) + " · Gold Bank</b></div>" +
      "<div>O<span class=\"" + c + "\">" + f(b[1]) + "</span> H<span class=\"" + c + "\">" + f(b[2]) + "</span> L<span class=\"" + c + "\">" + f(b[3]) + "</span> C<span class=\"" + c + "\">" + f(b[4]) + "</span> <span class=\"" + c + "\">" + (up ? "+" : "") + f(ch) + " (" + (up ? "+" : "") + (prev ? (ch / prev * 100).toFixed(2) : "0.00") + "%)</span></div>" +
      "<div>EMA <i>9 close</i> <span style=\"color:#5b8cff\">" + f(S.e9[i]) + "</span></div>" +
      (i >= 10 ? "<div>Supertrend <i>10 3</i> <span style=\"color:" + (st.up ? "#4CAF50" : "#FF5252") + "\">" + f(st.v) + "</span></div>" : "") +
      (b[5] > 0 ? "<div>Vol <span class=\"" + c + "\">" + vol + "</span></div>" : "") +
      "<div>Gold Bank <i>BOS · CHoCH · OB · FVG</i></div>";
  }
  function esc(t) { return String(t).replace(/[&<>"]/g, function (m) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;" }[m]; }); }
  function fetchNow(fit) {
    var sym = S.sym, iv = S.iv, mtf = Date.now() - S.mtfAt > 300000 || fit;
    if (S.busy && !fit) return; S.busy = true;
    if (fit) say("Loading the Gold Bank chart…");
    return fetch(API + "?s=" + encodeURIComponent(sym) + "&i=" + iv + (mtf ? "&mtf=1" : ""), { headers: { Accept: "application/json" } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (sym !== S.sym || iv !== S.iv) return;
        if (!j.ok) { S.ok = false; say(j.error || "Prices could not be loaded."); if (fit) noData(j); return; }
        if (mtf && j.mtf) S.mtfAt = Date.now();
        S.ok = true; say(""); render(j, fit);
      })
      .catch(function (e) { if (window.console) console.error("Gold Bank chart:", e); if (fit) say("Prices could not be loaded. Please check your internet."); })
      .then(function () { S.busy = false; });
  }
  // No data for this market: the first time, quietly show the TradingView chart instead.
  function noData() { if (!S.userPicked) show("tv", false); }
  function follow() {
    var sym = tv.getAttribute("data-symbol") || "OANDA:XAUUSD", iv = tv.getAttribute("data-interval") || "15";
    if (sym === S.sym && iv === S.iv) return;
    S.sym = sym; S.iv = iv; S.mtfAt = 0; S.mtf = null;
    if (S.chart) { S.markers.setMarkers([]); S.ov.set(null); S.B = null; legend(null); fetchNow(true); }
  }
  function start() {
    if (S.lib) return S.lib;
    say("Loading the Gold Bank chart…");
    S.lib = load(LIB).then(function () { build(); follow(); fetchNow(true); })
      .catch(function () { say("The chart could not be loaded. Please refresh the page."); });
    clearInterval(S.timer);
    S.timer = setInterval(function () { if (!document.hidden && S.chart && !gb.hidden && !pro.hidden) fetchNow(false); }, S.iv === "1" ? 30000 : 60000);
    return S.lib;
  }
  function show(which, remember) {
    var isGb = which === "gb";
    gb.hidden = !isGb; tv.hidden = isGb;
    Array.prototype.forEach.call(tabs, function (b) { b.setAttribute("aria-pressed", b.getAttribute("data-gb-tab") === which ? "true" : "false"); });
    if (remember) { S.userPicked = true; try { localStorage.setItem(PREF, which); } catch (e) {} }
    if (isGb) { start(); if (S.chart) fetchNow(!S.ok); }
  }

  Array.prototype.forEach.call(tabs, function (b) { b.addEventListener("click", function () { show(b.getAttribute("data-gb-tab"), true); }); });
  new MutationObserver(follow).observe(tv, { attributes: true, attributeFilter: ["data-symbol", "data-interval"] });
  var pref = null; try { pref = localStorage.getItem(PREF); } catch (e) {}
  if (pref) S.userPicked = true;
  S.sym = tv.getAttribute("data-symbol") || "OANDA:XAUUSD"; S.iv = tv.getAttribute("data-interval") || "15";
  show(pref === "tv" ? "tv" : "gb", false);
})();
