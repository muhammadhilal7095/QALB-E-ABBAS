/*! @license MPL-2.0
 * FVG Volume Profile: JavaScript port for the Gold Bank chart (Lightweight Charts).
 *
 * Ported from the Pine Script indicator "FVG Volume Profile [ChartPrime]", © ChartPrime.
 * The original is subject to the Mozilla Public License 2.0, https://mozilla.org/MPL/2.0/
 * This file is a port of that code and is likewise licensed under the Mozilla Public License 2.0.
 * Source of this file: https://www.qalbeabbas.com/assets/js/gb-fvgvp.js
 *
 * Changes from the original: written in JavaScript for a web chart; when no lower time frame
 * candles are available for a gap, the middle candle's own path (open, low, high, close) is used
 * as an estimate of where its volume traded.
 */
(function () {
  "use strict";
  var BINS = 15, GAP_FILTER = 0.5, LEN = 200, MAX = 10, EXT = 25;
  var BULL = [29, 163, 112], BEAR = [188, 37, 214];   // #1da370, #bc25d6

  // ta.stdev (population) of the last LEN values ending at i, or null before LEN values exist.
  function stdev(a, i) {
    if (i - LEN + 1 < 2) return null;
    var s = 0, q = 0;
    for (var j = i - LEN + 1; j <= i; j++) s += a[j];
    var m = s / LEN;
    for (j = i - LEN + 1; j <= i; j++) q += (a[j] - m) * (a[j] - m);
    return Math.sqrt(q / LEN);
  }

  // Closes and volumes of the lower time frame candles inside chart candle `b` (lasting `sec` seconds).
  function inside(b, sec, lower) {
    var c = [], v = [];
    if (lower) for (var i = 0; i < lower.length; i++) { var t = lower[i][0]; if (t >= b[0] && t < b[0] + sec) { c.push(lower[i][4]); v.push(lower[i][5]); } }
    if (c.length) return { c: c, v: v, est: false };
    // Estimate: ten points along open → low → high → close (or open → high → low → close), equal volume.
    var up = b[4] >= b[1], path = up ? [b[1], b[3], b[2], b[4]] : [b[1], b[2], b[3], b[4]];
    for (var k = 0; k < 10; k++) { var f = k / 9 * 3, s = Math.min(2, Math.floor(f)), r = f - s; c.push(path[s] + (path[s + 1] - path[s]) * r); v.push(b[5] / 10); }
    return { c: c, v: v, est: true };
  }

  function profile(lo, hi, cls) {
    var size = (hi - lo) / BINS, p = [];
    for (var k = 0; k < BINS; k++) {
      var mid = lo + size * k + size / 2, sum = 0;
      for (var i = 0; i < cls.c.length; i++) if (Math.abs(cls.c[i] - mid) <= size) sum += cls.v[i];
      p.push(sum);
    }
    return p;
  }

  // B: chart candles [time, open, high, low, close, volume]; sec: seconds per chart candle; lower: lower time frame candles or null.
  function compute(B, sec, lower) {
    var n = B.length, bullD = [], bearD = [], fvgs = [];
    for (var i = 0; i < n; i++) { bullD.push(i >= 2 ? B[i][3] - B[i - 2][2] : 0); bearD.push(i >= 2 ? B[i - 2][3] - B[i][2] : 0); }
    for (i = 2; i < n; i++) {
      var sb = stdev(bullD, i), sr = stdev(bearD, i);
      var bullSize = sb ? bullD[i] / sb : null, bearSize = sr ? bearD[i] / sr : null;
      var bullGap = B[i][3] > B[i - 2][2] && B[i - 1][2] > B[i - 2][2] && bullSize !== null && bullSize > GAP_FILTER;
      var bearGap = B[i][2] < B[i - 2][3] && B[i - 1][3] < B[i - 2][3] && bearSize !== null && bearSize > GAP_FILTER;
      if (bullGap || bearGap) {
        var cls = inside(B[i - 1], sec, lower);
        if (bullGap) fvgs.push({ bull: true, left: i - 1, top: B[i][3], bot: B[i - 2][2], vp: profile(B[i - 2][2], B[i][3], cls), est: cls.est });
        if (bearGap) fvgs.push({ bull: false, left: i - 1, top: B[i - 2][3], bot: B[i][2], vp: profile(B[i][2], B[i - 2][3], cls), est: cls.est });
        while (fvgs.length > MAX) fvgs.shift();
      }
      fvgs = fvgs.filter(function (f) { return f.bull ? !(B[i][3] < f.bot) : !(B[i][2] > f.top); });   // filled gaps go away
    }
    var right = n - 1 + EXT;
    fvgs.forEach(function (f) { f.right = right; f.sum = f.vp.reduce(function (a, b) { return a + b; }, 0); f.max = Math.max.apply(null, f.vp); f.poc = f.vp.indexOf(f.max); });
    return fvgs;
  }

  function fmtVol(v) {
    var a = Math.abs(v), s = v < 0 ? "-" : "";
    return s + (a >= 1e9 ? (a / 1e9).toFixed(3) + "B" : a >= 1e6 ? (a / 1e6).toFixed(3) + "M" : a >= 1e3 ? (a / 1e3).toFixed(3) + "K" : a.toFixed(2));
  }
  var rgba = function (c, a) { return "rgba(" + c[0] + "," + c[1] + "," + c[2] + "," + a + ")"; };

  // Lightweight Charts series primitive that draws the gaps, their volume profile, POC line and labels.
  function Primitive() { this.d = null; this.p = null; var me = this; this.views = [{ zOrder: function () { return "normal"; }, renderer: function () { return me; } }]; }
  Primitive.prototype.attached = function (p) { this.p = p; };
  Primitive.prototype.detached = function () { this.p = null; };
  Primitive.prototype.updateAllViews = function () {};
  Primitive.prototype.paneViews = function () { return this.views; };
  Primitive.prototype.set = function (d) { this.d = d; if (this.p) this.p.requestUpdate(); };
  Primitive.prototype.draw = function (target) {
    var d = this.d, p = this.p; if (!d || !d.length || !p) return;
    target.useBitmapCoordinateSpace(function (s) {
      var ctx = s.context, hr = s.horizontalPixelRatio, vr = s.verticalPixelRatio, ts = p.chart.timeScale();
      var X = function (i) { var v = ts.logicalToCoordinate(i); return v === null ? null : v * hr; };
      var Y = function (pr) { var v = p.series.priceToCoordinate(pr); return v === null ? null : v * vr; };
      d.forEach(function (f) {
        var col = f.bull ? BULL : BEAR, x1 = X(f.left), x2 = X(f.right), yt = Y(f.top), yb = Y(f.bot);
        if (x1 === null || x2 === null || yt === null || yb === null) return;
        var w = x2 - x1, top = Math.min(yt, yb), h = Math.max(1, Math.abs(yb - yt));
        ctx.fillStyle = rgba(col, 0.3); ctx.fillRect(x1, top, w, h);
        // Volume profile bars from the left edge (bullish: up to half the width, bearish: up to 1 / 2.5).
        var bh = h / BINS;
        for (var k = 0; k < BINS; k++) {
          if (!f.max) break;
          var r = f.vp[k] / f.max, bw = r * w / (f.bull ? 2 : 2.5);
          if (bw < 1) continue;
          ctx.fillStyle = rgba(col, r);
          ctx.fillRect(x1, top + h - (k + 1) * bh, bw, Math.max(1, bh));
        }
        // POC: line at the busiest level with its volume on the right.
        if (f.max) {
          var py = top + h - (f.poc + 0.5) * bh;
          ctx.strokeStyle = rgba(col, 1); ctx.lineWidth = Math.max(1, hr); ctx.beginPath(); ctx.moveTo(x1, py); ctx.lineTo(x2, py); ctx.stroke();
          var t = fmtVol(f.bull ? f.max : -f.max);
          ctx.font = Math.round(11 * vr) + "px sans-serif";
          var tw = ctx.measureText(t).width + 10 * hr, th = 16 * vr;
          ctx.fillStyle = rgba(col, 1); ctx.beginPath(); ctx.moveTo(x2, py); ctx.lineTo(x2 + 6 * hr, py - th / 2); ctx.lineTo(x2 + 6 * hr + tw, py - th / 2); ctx.lineTo(x2 + 6 * hr + tw, py + th / 2); ctx.lineTo(x2 + 6 * hr, py + th / 2); ctx.closePath(); ctx.fill();
          ctx.fillStyle = "#fff"; ctx.textAlign = "left"; ctx.textBaseline = "middle"; ctx.fillText(t, x2 + 11 * hr, py + 0.5 * vr);
        }
        // Name, so it is clear which indicator drew the box.
        ctx.font = "bold " + Math.round(10 * vr) + "px sans-serif";
        var nm = "FVG Volume Profile", nw = ctx.measureText(nm).width + 10 * hr, nh = 15 * vr, ny = f.bull ? top - nh : top + h;
        ctx.fillStyle = rgba(col, 1); ctx.fillRect(x1, ny, nw, nh);
        ctx.fillStyle = "#fff"; ctx.textAlign = "left"; ctx.textBaseline = "middle"; ctx.fillText(nm, x1 + 5 * hr, ny + nh / 2 + 0.5 * vr);
        // Total volume of the gap, right-aligned inside the box (bottom for bullish, top for bearish).
        ctx.font = Math.round(12 * vr) + "px sans-serif"; ctx.fillStyle = "#131722"; ctx.textAlign = "right";
        ctx.textBaseline = f.bull ? "bottom" : "top";
        ctx.fillText(fmtVol(f.sum) + (f.est ? " ~" : ""), x2 - 4 * hr, f.bull ? top + h - 2 * vr : top + 2 * vr);
      });
    });
  };

  window.QA_FVGVP = { compute: compute, Primitive: Primitive };
})();
