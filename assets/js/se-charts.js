/* ==========================================================================
   Stock exchange page — illustrative trading charts (no libraries).
   The drawn charts are illustrative only: they are NOT live or
   historical market data. Live prices come from TradingView widgets ([data-tv]).
     [data-se-chart]      main chart (candles / line / area, volume, 20-day average)
     [data-se-mini="…"]   small teaching charts: candle, ma, sr, volume, trend
   ========================================================================== */
(function () {
  "use strict";
  var NS = "http://www.w3.org/2000/svg";
  var UP = "#22C55E", DOWN = "#EF4444", MA = "#60A5FA", GRID = "rgba(255,255,255,.07)";

  function rng(seed) { return function () { seed |= 0; seed = seed + 0x6D2B79F5 | 0; var t = Math.imul(seed ^ seed >>> 15, 1 | seed); t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t; return ((t ^ t >>> 14) >>> 0) / 4294967296; }; }
  function gauss(r) { return (r() + r() + r() + r() - 2) / 1.15; }
  function series(n, seed, drift, vol) {
    var r = rng(seed), out = [], c = 100;
    for (var i = 0; i < n; i++) {
      var o = c, ch = drift + vol * gauss(r);
      c = Math.max(5, o * (1 + ch));
      var hi = Math.max(o, c) * (1 + Math.abs(gauss(r)) * vol * .6), lo = Math.min(o, c) * (1 - Math.abs(gauss(r)) * vol * .6);
      out.push({ o: o, h: hi, l: lo, c: c, v: .35 + r() * .65 + Math.abs(ch) * 18 });
    }
    return out;
  }
  function ma(d, k) { return d.map(function (x, i) { if (i < k - 1) return null; var s = 0; for (var j = i - k + 1; j <= i; j++) s += d[j].c; return s / k; }); }
  function el(tag, attrs, parent) { var e = document.createElementNS(NS, tag); for (var a in attrs) e.setAttribute(a, attrs[a]); if (parent) parent.appendChild(e); return e; }
  function svg(w, h, label) { var s = el("svg", { viewBox: "0 0 " + w + " " + h, role: "img", "aria-label": label, preserveAspectRatio: "none" }); return s; }
  function path(pts) { return pts.map(function (p, i) { return (i ? "L" : "M") + p[0].toFixed(1) + " " + p[1].toFixed(1); }).join(" "); }

  /* ---------- Main chart ---------- */
  var RANGES = { "1m": [24, 11, .004, .018], "3m": [48, 23, .003, .016], "1y": [80, 37, .0025, .014] };
  function mainChart(box) {
    var W = 640, H = 300, top = 14, ph = 200, vy = 228, vh = 60, pad = 6;
    var type = "candle", range = "3m";
    var term = box.closest(".se-term"), read = term && term.querySelector(".se-term__read");
    function draw() {
      var cfg = RANGES[range], d = series(cfg[0], cfg[1], cfg[2], cfg[3]), avg = ma(d, Math.min(20, Math.round(d.length / 3)));
      var hi = Math.max.apply(null, d.map(function (x) { return x.h; })), lo = Math.min.apply(null, d.map(function (x) { return x.l; }));
      var vmax = Math.max.apply(null, d.map(function (x) { return x.v; }));
      var step = (W - pad * 2) / d.length, cw = Math.max(3, step * .62);
      var y = function (p) { return top + (hi - p) / (hi - lo) * ph; };
      var x = function (i) { return pad + step * i + step / 2; };
      var s = svg(W, H, "Illustrative " + (type === "candle" ? "candlestick" : type) + " chart with volume and moving average");
      var defs = el("defs", {}, s), g = el("linearGradient", { id: "seArea", x1: 0, y1: 0, x2: 0, y2: 1 }, defs);
      el("stop", { offset: 0, "stop-color": UP, "stop-opacity": .32 }, g); el("stop", { offset: 1, "stop-color": UP, "stop-opacity": 0 }, g);
      for (var k = 0; k <= 4; k++) el("line", { x1: 0, x2: W, y1: top + ph / 4 * k, y2: top + ph / 4 * k, stroke: GRID }, s);
      el("line", { x1: 0, x2: W, y1: vy - 6, y2: vy - 6, stroke: "rgba(255,255,255,.12)" }, s);
      // volume
      d.forEach(function (c, i) { var h = c.v / vmax * vh; el("rect", { x: x(i) - cw / 2, y: vy + vh - h, width: cw, height: h, rx: 1, fill: c.c >= c.o ? UP : DOWN, opacity: .35 }, s); });
      // price
      var plot = el("g", { class: "se-plot" }, s);
      if (type === "candle") {
        d.forEach(function (c, i) {
          var col = c.c >= c.o ? UP : DOWN;
          el("line", { x1: x(i), x2: x(i), y1: y(c.h), y2: y(c.l), stroke: col, "stroke-width": 1.2 }, plot);
          el("rect", { x: x(i) - cw / 2, y: y(Math.max(c.o, c.c)), width: cw, height: Math.max(1.2, Math.abs(y(c.o) - y(c.c))), rx: 1, fill: col }, plot);
        });
      } else {
        var pts = d.map(function (c, i) { return [x(i), y(c.c)]; });
        if (type === "area") el("path", { d: path(pts) + " L" + x(d.length - 1) + " " + (top + ph) + " L" + x(0) + " " + (top + ph) + " Z", fill: "url(#seArea)" }, plot);
        el("path", { d: path(pts), fill: "none", stroke: UP, "stroke-width": 2.2, "stroke-linejoin": "round", class: "se-draw", pathLength: 1 }, plot);
      }
      var mpts = []; avg.forEach(function (m, i) { if (m != null) mpts.push([x(i), y(m)]); });
      el("path", { d: path(mpts), fill: "none", stroke: MA, "stroke-width": 1.6, "stroke-dasharray": "5 4", opacity: .9 }, s);
      // last price marker
      var last = d[d.length - 1];
      el("line", { x1: 0, x2: W, y1: y(last.c), y2: y(last.c), stroke: last.c >= last.o ? UP : DOWN, "stroke-dasharray": "2 4", opacity: .6 }, s);
      // crosshair
      var cross = el("g", { class: "se-cross", opacity: 0 }, s);
      var vline = el("line", { y1: 0, y2: H, stroke: "rgba(255,255,255,.35)", "stroke-dasharray": "3 3" }, cross);
      var hline = el("line", { x1: 0, x2: W, stroke: "rgba(255,255,255,.2)", "stroke-dasharray": "3 3" }, cross);
      var dot = el("circle", { r: 4, fill: "#fff" }, cross);
      var hit = el("rect", { x: 0, y: 0, width: W, height: H, fill: "transparent" }, s);
      function at(evt) {
        var b = s.getBoundingClientRect(), cx = ((evt.touches ? evt.touches[0].clientX : evt.clientX) - b.left) / b.width * W;
        var i = Math.max(0, Math.min(d.length - 1, Math.floor((cx - pad) / step))), c = d[i], m = avg[i];
        cross.setAttribute("opacity", 1);
        vline.setAttribute("x1", x(i)); vline.setAttribute("x2", x(i));
        hline.setAttribute("y1", y(c.c)); hline.setAttribute("y2", y(c.c));
        dot.setAttribute("cx", x(i)); dot.setAttribute("cy", y(c.c));
        if (read) {
          var up = c.c >= c.o, wick = (c.h - c.l) / Math.max(1e-6, Math.abs(c.c - c.o));
          read.innerHTML = '<span class="se-term__pill se-term__pill--' + (up ? "up" : "down") + '">' + (up ? "Bullish candle" : "Bearish candle") + "</span>" +
            (up ? "Closed higher than it opened." : "Closed lower than it opened.") +
            (m != null ? " Price is " + (c.c >= m ? "<b>above</b>" : "<b>below</b>") + " the moving average" + (c.c >= m ? " — a sign of an uptrend." : " — a sign of weakness.") : "") +
            (wick > 3 ? " Long wicks show buyers and sellers fighting." : "");
        }
      }
      hit.addEventListener("mousemove", at); hit.addEventListener("touchstart", at, { passive: true }); hit.addEventListener("touchmove", at, { passive: true });
      hit.addEventListener("mouseleave", function () { cross.setAttribute("opacity", 0); });
      box.innerHTML = ""; box.appendChild(s);
    }
    draw();
    if (term) {
      term.addEventListener("click", function (e) {
        var b = e.target.closest("button[data-type],button[data-range]"); if (!b) return;
        var grp = b.parentNode.querySelectorAll("button");
        Array.prototype.forEach.call(grp, function (x) { x.setAttribute("aria-pressed", x === b ? "true" : "false"); });
        if (b.dataset.type) type = b.dataset.type; else range = b.dataset.range;
        draw();
      });
    }
  }

  /* ---------- Teaching mini charts ---------- */
  var MINI = {
    candle: function (s) {
      // One bullish and one bearish candle, labelled.
      [[70, UP, 40, 110, 25, 130, "Bullish"], [190, DOWN, 45, 105, 20, 135, "Bearish"]].forEach(function (c) {
        el("line", { x1: c[0], x2: c[0], y1: c[4], y2: c[5], stroke: c[1], "stroke-width": 2 }, s);
        el("rect", { x: c[0] - 18, y: c[2], width: 36, height: c[3] - c[2], rx: 3, fill: c[1] }, s);
        var t = el("text", { x: c[0], y: 152, "text-anchor": "middle", fill: "rgba(255,255,255,.75)", "font-size": 12, "font-weight": 600 }, s); t.textContent = c[6];
      });
      [["High", 25], ["Close", 40], ["Open", 110], ["Low", 130]].forEach(function (l) {
        el("line", { x1: 92, x2: 112, y1: l[1], y2: l[1], stroke: "rgba(255,255,255,.3)", "stroke-dasharray": "2 2" }, s);
        var t = el("text", { x: 116, y: l[1] + 4, fill: "rgba(255,255,255,.6)", "font-size": 11 }, s); t.textContent = l[0];
      });
    },
    ma: function (s) {
      var d = series(40, 5, .003, .02), a = ma(d, 8), hi = Math.max.apply(null, d.map(function (x) { return x.c; })), lo = Math.min.apply(null, d.map(function (x) { return x.c; }));
      var X = function (i) { return 10 + i * 240 / 39; }, Y = function (p) { return 15 + (hi - p) / (hi - lo) * 125; };
      el("path", { d: path(d.map(function (c, i) { return [X(i), Y(c.c)]; })), fill: "none", stroke: "rgba(255,255,255,.55)", "stroke-width": 1.5 }, s);
      var m = []; a.forEach(function (v, i) { if (v != null) m.push([X(i), Y(v)]); });
      el("path", { d: path(m), fill: "none", stroke: MA, "stroke-width": 2.5 }, s);
    },
    sr: function (s) {
      el("line", { x1: 0, x2: 260, y1: 30, y2: 30, stroke: DOWN, "stroke-dasharray": "6 4", "stroke-width": 1.5 }, s);
      el("line", { x1: 0, x2: 260, y1: 125, y2: 125, stroke: UP, "stroke-dasharray": "6 4", "stroke-width": 1.5 }, s);
      el("path", { d: "M10 110 L40 34 L70 120 L100 38 L130 122 L160 33 L190 118 L220 40 L250 70", fill: "none", stroke: "rgba(255,255,255,.75)", "stroke-width": 2, "stroke-linejoin": "round" }, s);
      var a = el("text", { x: 256, y: 24, "text-anchor": "end", fill: DOWN, "font-size": 11, "font-weight": 700 }, s); a.textContent = "Resistance";
      var b = el("text", { x: 256, y: 145, "text-anchor": "end", fill: UP, "font-size": 11, "font-weight": 700 }, s); b.textContent = "Support";
    },
    volume: function (s) {
      var d = series(30, 9, .002, .025), vmax = Math.max.apply(null, d.map(function (x) { return x.v; }));
      var hi = Math.max.apply(null, d.map(function (x) { return x.c; })), lo = Math.min.apply(null, d.map(function (x) { return x.c; }));
      d.forEach(function (c, i) { var h = c.v / vmax * 55; el("rect", { x: 10 + i * 8.2, y: 150 - h, width: 6, height: h, rx: 1, fill: c.c >= c.o ? UP : DOWN, opacity: .6 }, s); });
      el("path", { d: path(d.map(function (c, i) { return [13 + i * 8.2, 15 + (hi - c.c) / (hi - lo) * 70]; })), fill: "none", stroke: "rgba(255,255,255,.75)", "stroke-width": 2 }, s);
    },
    trend: function (s) {
      el("path", { d: "M10 140 L45 105 L70 118 L110 78 L135 92 L175 52 L200 66 L245 22", fill: "none", stroke: UP, "stroke-width": 2.5, "stroke-linejoin": "round" }, s);
      el("line", { x1: 10, y1: 148, x2: 250, y2: 52, stroke: MA, "stroke-width": 1.5, "stroke-dasharray": "6 4" }, s);
      [[45, 105], [110, 78], [175, 52], [245, 22]].forEach(function (p) { el("circle", { cx: p[0], cy: p[1], r: 3.5, fill: UP }, s); });
      [[70, 118], [135, 92], [200, 66]].forEach(function (p) { el("circle", { cx: p[0], cy: p[1], r: 3.5, fill: MA }, s); });
    }
  };

  /* ---------- Live market widgets (TradingView, loaded when scrolled into view) ---------- */
  var TV = "https://s3.tradingview.com/external-embedding/embed-widget-";
  var GREEN = "rgba(34, 197, 94, 1)", RED = "rgba(239, 68, 68, 1)";
  var US = [{ s: "NASDAQ:AAPL", d: "Apple" }, { s: "NASDAQ:MSFT", d: "Microsoft" }, { s: "NASDAQ:NVDA", d: "Nvidia" }, { s: "NASDAQ:AMZN", d: "Amazon" }, { s: "NASDAQ:GOOGL", d: "Alphabet" }, { s: "NASDAQ:TSLA", d: "Tesla" }];
  var INDICES = [{ s: "FOREXCOM:SPXUSD", d: "S&P 500" }, { s: "FOREXCOM:NSXUSD", d: "NASDAQ 100" }, { s: "FOREXCOM:DJI", d: "Dow 30" }, { s: "FOREXCOM:UKXGBP", d: "FTSE 100" }];
  var FX = [{ s: "FX:GBPUSD", d: "GBP / USD" }, { s: "FX:EURUSD", d: "EUR / USD" }, { s: "FX:USDJPY", d: "USD / JPY" }, { s: "OANDA:XAUUSD", d: "Gold" }];
  var WIDGETS = {
    tape: function () {
      return ["ticker-tape", { symbols: INDICES.concat(US.slice(0, 4), FX.slice(0, 2), [FX[3]]).map(function (x) { return { proName: x.s, title: x.d }; }), showSymbolLogo: true, isTransparent: true, displayMode: "adaptive", colorTheme: "dark", locale: "en" }];
    },
    chart: function (box) {
      return ["advanced-chart", { autosize: true, symbol: box.getAttribute("data-symbol") || "FOREXCOM:SPXUSD", interval: "D", timezone: "Etc/UTC", theme: "dark", style: "1", locale: "en", backgroundColor: "rgba(9, 16, 30, 1)", gridColor: "rgba(255, 255, 255, 0.06)", hide_side_toolbar: true, allow_symbol_change: true, calendar: false, support_host: "https://www.tradingview.com" }];
    },
    overview: function () {
      return ["market-overview", { colorTheme: "dark", dateRange: "12M", showChart: true, locale: "en", width: "100%", height: "100%", isTransparent: true, showSymbolLogo: true, showFloatingTooltip: true,
        plotLineColorGrowing: GREEN, plotLineColorFalling: RED, gridLineColor: "rgba(255, 255, 255, 0.06)", scaleFontColor: "rgba(180, 192, 211, 1)",
        belowLineFillColorGrowing: "rgba(34, 197, 94, 0.12)", belowLineFillColorFalling: "rgba(239, 68, 68, 0.12)", belowLineFillColorGrowingBottom: "rgba(34, 197, 94, 0)", belowLineFillColorFallingBottom: "rgba(239, 68, 68, 0)", symbolActiveColor: "rgba(34, 197, 94, 0.12)",
        tabs: [{ title: "Indices", symbols: INDICES }, { title: "US stocks", symbols: US }, { title: "Currencies & gold", symbols: FX }] }];
    },
    movers: function () {
      return ["hotlists", { colorTheme: "dark", dateRange: "1D", exchange: "US", showChart: true, locale: "en", width: "100%", height: "100%", isTransparent: true, showSymbolLogo: true, showFloatingTooltip: true,
        plotLineColorGrowing: GREEN, plotLineColorFalling: RED, gridLineColor: "rgba(255, 255, 255, 0.06)", scaleFontColor: "rgba(180, 192, 211, 1)",
        belowLineFillColorGrowing: "rgba(34, 197, 94, 0.12)", belowLineFillColorFalling: "rgba(239, 68, 68, 0.12)", belowLineFillColorGrowingBottom: "rgba(34, 197, 94, 0)", belowLineFillColorFallingBottom: "rgba(239, 68, 68, 0)", symbolActiveColor: "rgba(34, 197, 94, 0.12)" }];
    },
    alert: function () {
      var syms = [{ s: "FOREXCOM:SPXUSD", d: "S&P 500" }, { s: "FOREXCOM:NSXUSD", d: "NASDAQ 100" }, { s: "FOREXCOM:DJI", d: "Dow 30" }, { s: "FOREXCOM:UKXGBP", d: "FTSE 100" },
        { s: "OANDA:XAUUSD", d: "Gold" }, { s: "BLACKBULL:WTI", d: "Crude oil" }, { s: "BINANCE:BTCUSDT", d: "Bitcoin" }, { s: "FX:EURUSD", d: "EUR/USD" }, { s: "FX:GBPUSD", d: "GBP/USD" }];
      return ["ticker-tape", { symbols: syms.map(function (x) { return { proName: x.s, title: x.d }; }), showSymbolLogo: true, isTransparent: true, displayMode: "adaptive", colorTheme: "dark", locale: "en" }];
    },
    // Big chart with the free TradingView tools: time frames, chart types, indicators, drawing tools, legend and volume,
    // opened with three built-in indicators.
    // The market list stays ours (plan-based), so TradingView's own symbol search is off.
    pro: function (box) {
      return ["advanced-chart", { autosize: true, symbol: box.getAttribute("data-symbol") || "OANDA:XAUUSD", interval: box.getAttribute("data-interval") || "15", timezone: "Etc/UTC", theme: "dark", style: "1", locale: "en",
        backgroundColor: "rgba(9, 16, 30, 1)", gridColor: "rgba(255, 255, 255, 0.05)", hide_top_toolbar: false, hide_side_toolbar: false, hide_legend: false, hide_volume: false, allow_symbol_change: false,
        save_image: true, withdateranges: true, details: false, hotlist: false, calendar: false,
        // Built-in TradingView indicators: swing highs/lows (structure), trend direction, and a moving average.
        studies: ["PivotPointsHighLow@tv-basicstudies", "MAExp@tv-basicstudies", "STD;Supertrend"], support_host: "https://www.tradingview.com" }];
    },
    // Weekly Buy/Sell gauge (technical rating).
    gauge: function (box) {
      // Live rating: one meter on the cards (data-mode="single"), all three in the popup (Oscillators · Summary · Moving averages).
      return ["technical-analysis", { interval: box.getAttribute("data-interval") || "15m", width: "100%", height: "100%", isTransparent: true, symbol: box.getAttribute("data-symbol"), showIntervalTabs: false, displayMode: box.getAttribute("data-mode") || "multiple", locale: "en", colorTheme: "dark" }];
    },
    quote: function (box) {
      return ["single-quote", { symbol: box.getAttribute("data-symbol"), width: "100%", isTransparent: true, colorTheme: "dark", locale: "en", largeChartUrl: "" }];
    },
    calendar: function (box) {
      return ["events", { colorTheme: box.getAttribute("data-theme") || "dark", isTransparent: true, width: "100%", height: "100%", locale: "en", importanceFilter: "-1,0,1", countryFilter: "us,eu,gb,de,fr,jp,cn,ca,au,nz,ch" }];
    },
    mini: function (box) {
      return ["mini-symbol-overview", { symbol: box.getAttribute("data-symbol"), width: "100%", height: "100%", locale: "en", dateRange: "1D", colorTheme: "dark", isTransparent: true, autosize: true, largeChartUrl: "", chartOnly: false, noTimeScale: false }];
    },
    heatmap: function () {
      return ["stock-heatmap", { exchanges: [], dataSource: "SPX500", grouping: "sector", blockSize: "market_cap_basic", blockColor: "change", locale: "en", symbolUrl: "", colorTheme: "dark", hasTopBar: false, isDataSetEnabled: false, isZoomEnabled: true, hasSymbolTooltip: true, isMonoSize: false, width: "100%", height: "100%" }];
    }
  };
  function loadWidget(box) {
    var make = WIDGETS[box.getAttribute("data-tv")]; if (!make) return;
    var w = make(box);
    box.innerHTML = '<div class="tradingview-widget-container"><div class="tradingview-widget-container__widget"></div><div class="tradingview-widget-copyright"><a href="https://www.tradingview.com/" rel="noopener nofollow" target="_blank">Market data by TradingView</a></div></div>';
    var sc = document.createElement("script");
    sc.src = TV + w[0] + ".js"; sc.async = true; sc.textContent = JSON.stringify(w[1]);
    sc.onerror = function () { box.classList.add("is-failed"); };
    box.firstChild.appendChild(sc);
    box.classList.add("is-loaded");
    // The static tape stays visible until the live one has drawn.
    var tape = box.closest(".se-tape");
    if (tape) { var tries = 0, t = setInterval(function () { if (box.querySelector("iframe")) { tape.classList.add("is-live"); clearInterval(t); } else if (++tries > 40) clearInterval(t); }, 250); }
  }
  // The strip stands still while its cards load (TradingView fails to draw cards that load
  // while sliding off-screen), then starts scrolling once every card has loaded (8 s at most).
  // TradingView stalls some charts when many start at the same moment, so page widgets
  // start one after another (a short gap each) instead of all together.
  var tvQueue = [], tvBusy = false;
  function queueWidget(box) {
    tvQueue.push(box);
    if (tvBusy) return;
    tvBusy = true;
    (function next() {
      var b = tvQueue.shift();
      if (!b) { tvBusy = false; return; }
      loadWidget(b);
      setTimeout(next, 350);
    })();
  }
  function loadRun(wrap) {
    var boxes = wrap.querySelectorAll("[data-tv]"), left = boxes.length, done = false;
    var go = function () { if (done) return; done = true; setTimeout(function () { wrap.classList.remove("se-run--hold"); }, 1200); };
    wrap.classList.add("se-run--hold");
    Array.prototype.forEach.call(boxes, function (b) {
      queueWidget(b);
      var tries = 0, t = setInterval(function () {
        var f = b.querySelector("iframe");
        if (f) { clearInterval(t); f.addEventListener("load", function () { if (--left <= 0) go(); }); }
        else if (++tries > 150) { clearInterval(t); if (--left <= 0) go(); }
      }, 100);
    });
    setTimeout(go, 14000);
  }
  // News bar under the risk warning: own headlines + market headlines from /api/news.php, scrolling.
  // No headlines (or no PHP) → the live price ticker is shown instead, so the bar is never empty.
  function initNewsBar() {
    var bar = document.querySelector("[data-news-bar]"); if (!bar) return;
    var prices = function () { bar.setAttribute("data-tv", bar.getAttribute("data-tv-later")); loadWidget(bar); };
    if (!window.fetch) { prices(); return; }
    var esc = function (t) { var d = document.createElement("div"); d.textContent = t; return d.innerHTML; };
    fetch("/api/news.php", { headers: { Accept: "application/json" } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) {
        if (!j || !j.ok || !j.items || !j.items.length) { prices(); return; }
        var html = j.items.map(function (n) {
          var src = n.s ? '<small>' + esc(n.s) + '</small>' : "";
          var safe = /^(https:\/\/|\/)/i.test(n.u || "");
          var body = '<span class="se-news__dot" aria-hidden="true"></span>' + src + esc(n.t);
          return '<li>' + (safe ? '<a href="' + esc(n.u) + '"' + (/^https/i.test(n.u) ? ' target="_blank" rel="noopener nofollow"' : "") + '>' + body + '</a>' : '<span>' + body + '</span>') + '</li>';
        }).join("");
        bar.classList.add("se-news");
        bar.innerHTML = '<ul class="se-news__track" data-news-track>' + html + '</ul>';
        var track = bar.firstChild, copy = track.cloneNode(true);
        copy.setAttribute("aria-hidden", "true"); copy.removeAttribute("data-news-track");
        Array.prototype.forEach.call(copy.querySelectorAll("a"), function (x) { x.tabIndex = -1; });
        var wrap = document.createElement("div"); wrap.className = "se-news__move";
        wrap.appendChild(track); wrap.appendChild(copy); bar.appendChild(wrap);
        // Same reading speed for any number of headlines (about 70 px a second).
        requestAnimationFrame(function () { wrap.style.animationDuration = Math.max(20, track.scrollWidth / 70) + "s"; });
        var label = document.querySelector("[data-news-label]");
        if (label) { label.querySelector("b").textContent = "Market news"; label.querySelector("small").textContent = "Updated daily"; }
      })
      .catch(prices);
  }
  function initWidgets() {
    var boxes = document.querySelectorAll("[data-tv]");
    if (!boxes.length) return;
    if (!("IntersectionObserver" in window)) { Array.prototype.forEach.call(boxes, loadWidget); return; }
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) {
        if (!e.isIntersecting) return;
        io.unobserve(e.target);
        // A scrolling price strip: its cards sit outside the strip's clipped box, so load them all
        // together when the strip comes near the screen (otherwise they slide in empty).
        if (e.target.hasAttribute("data-run-wrap")) loadRun(e.target);
        else queueWidget(e.target);
      });
    }, { rootMargin: "400px 0px" });
    Array.prototype.forEach.call(boxes, function (b) {
      var run = b.closest("[data-run-track]");
      if (!run) { io.observe(b); return; }
      if (!run.parentNode.hasAttribute("data-run-wrap")) { run.parentNode.setAttribute("data-run-wrap", ""); io.observe(run.parentNode); }
    });
    // Symbol buttons above the live chart
    document.addEventListener("click", function (e) {
      var b = e.target.closest("[data-tv-symbol]"); if (!b) return;
      var panel = b.closest(".se-panel"), box = panel && panel.querySelector('[data-tv="chart"]'); if (!box) return;
      Array.prototype.forEach.call(b.parentNode.querySelectorAll("button"), function (x) { x.setAttribute("aria-pressed", x === b ? "true" : "false"); });
      box.setAttribute("data-symbol", b.getAttribute("data-tv-symbol"));
      loadWidget(box);
    });
    // Big chart: market dropdown + time-frame buttons (the only things visitors can change)
    var pro = document.querySelector("[data-pro]");
    if (pro) {
      var pbox = pro.querySelector('[data-tv="pro"]'), sel = pro.querySelector("[data-pro-symbol]");
      var reload = function () { if (pbox.classList.contains("is-loaded")) loadWidget(pbox); };
      if (sel) sel.addEventListener("change", function () { pbox.setAttribute("data-symbol", sel.value); reload(); });
      pro.addEventListener("click", function (e) {
        var b = e.target.closest("[data-pro-tf]"); if (!b) return;
        Array.prototype.forEach.call(pro.querySelectorAll("[data-pro-tf]"), function (x) { x.setAttribute("aria-pressed", x === b ? "true" : "false"); });
        pbox.setAttribute("data-interval", b.getAttribute("data-pro-tf")); reload();
      });
    }
  }

  // Market outlook: cards with one live meter + "View more" popup with all three meters.
  // ---------------------------------------------------------------------------
  // Hero chart markets by Stock Market Club plan.
  //   Free (no account): 5 · Basic: 10 · Advance: 50 · Premium: 80 + any market.
  //   Members sign in with their Member ID + email (/api/club-access.php); the plan is
  //   checked again by the server on every visit.
  // ---------------------------------------------------------------------------
  var MK_CATS = ["Metals & energy", "Crypto", "Indices", "Currencies", "US shares"];
  var MK_PLANS = [{ k: "free", n: "Free" }, { k: "basic", n: "Basic" }, { k: "advance", n: "Advance" }, { k: "premium", n: "Premium" }];
  // [symbol, name, category index, plan level 0 free · 1 basic · 2 advance · 3 premium]
  // Plans: Free = gold · Basic = + silver · Advance = + oil, Bitcoin, Ethereum, Ethereum Classic, BNB, Airbnb, Coinbase · Premium = every market (and any market in the box under the chart).
  var MARKETS = [
    ["OANDA:XAUUSD", "Gold (XAU/USD)", 0, 0], ["OANDA:XAGUSD", "Silver (XAG/USD)", 0, 1], ["TVC:USOIL", "Crude oil (WTI)", 0, 2],
    ["COINBASE:BTCUSD", "Bitcoin (BTC/USD)", 1, 2], ["COINBASE:ETHUSD", "Ethereum (ETH/USD)", 1, 2],
    ["COINBASE:XRPUSD", "XRP (XRP/USD)", 1, 3], ["FOREXCOM:SPXUSD", "S&P 500 (SPX)", 2, 3], ["NASDAQ:TSLA", "Tesla (TSLA)", 4, 3], ["NASDAQ:AAPL", "Apple (AAPL)", 4, 3], ["NASDAQ:ABNB", "Airbnb (ABNB)", 4, 2],
    ["OANDA:XPTUSD", "Platinum (XPT/USD)", 0, 3], ["OANDA:XPDUSD", "Palladium (XPD/USD)", 0, 3], ["TVC:UKOIL", "Brent oil", 0, 3], ["PEPPERSTONE:NATGAS", "Natural gas", 0, 3], ["CAPITALCOM:COPPER", "Copper", 0, 3],
    ["COINBASE:ETCUSD", "Ethereum Classic (ETC)", 1, 2], ["COINBASE:LTCUSD", "Litecoin (LTC)", 1, 3], ["COINBASE:SOLUSD", "Solana (SOL)", 1, 3], ["COINBASE:ADAUSD", "Cardano (ADA)", 1, 3], ["COINBASE:DOGEUSD", "Dogecoin (DOGE)", 1, 3],
    ["COINBASE:DOTUSD", "Polkadot (DOT)", 1, 3], ["COINBASE:LINKUSD", "Chainlink (LINK)", 1, 3], ["COINBASE:AVAXUSD", "Avalanche (AVAX)", 1, 3], ["BINANCE:BNBUSDT", "BNB", 1, 2],
    ["FOREXCOM:NSXUSD", "Nasdaq 100", 2, 3], ["FOREXCOM:DJI", "Dow 30", 2, 3], ["FOREXCOM:UKXGBP", "FTSE 100", 2, 3], ["XETR:DAX", "DAX 40 (Germany)", 2, 3], ["FOREXCOM:JPXJPY", "Nikkei 225 (Japan)", 2, 3],
    ["FX:EURUSD", "EUR/USD", 3, 3], ["FX:GBPUSD", "GBP/USD", 3, 3], ["FX:USDJPY", "USD/JPY", 3, 3], ["FX:AUDUSD", "AUD/USD", 3, 3], ["FX:USDCAD", "USD/CAD", 3, 3],
    ["FX:USDCHF", "USD/CHF", 3, 3], ["FX:NZDUSD", "NZD/USD", 3, 3], ["FX:EURGBP", "EUR/GBP", 3, 3], ["FX:GBPJPY", "GBP/JPY", 3, 3], ["FX_IDC:USDPKR", "USD/PKR", 3, 3],
    ["NASDAQ:NVDA", "Nvidia (NVDA)", 4, 3], ["NASDAQ:MSFT", "Microsoft (MSFT)", 4, 3], ["NASDAQ:AMZN", "Amazon (AMZN)", 4, 3], ["NASDAQ:GOOGL", "Google (GOOGL)", 4, 3], ["NASDAQ:META", "Meta (META)", 4, 3],
    ["NASDAQ:NFLX", "Netflix (NFLX)", 4, 3], ["NASDAQ:AMD", "AMD", 4, 3], ["NASDAQ:INTC", "Intel (INTC)", 4, 3], ["NASDAQ:COIN", "Coinbase (COIN)", 4, 2], ["NYSE:JPM", "JPMorgan (JPM)", 4, 3], ["NYSE:DIS", "Disney (DIS)", 4, 3],
    ["COINBASE:SHIBUSD", "Shiba Inu (SHIB)", 1, 3], ["COINBASE:UNIUSD", "Uniswap (UNI)", 1, 3], ["COINBASE:ATOMUSD", "Cosmos (ATOM)", 1, 3], ["COINBASE:BCHUSD", "Bitcoin Cash (BCH)", 1, 3], ["COINBASE:XLMUSD", "Stellar (XLM)", 1, 3],
    ["FOREXCOM:HKXHKD", "Hang Seng (Hong Kong)", 2, 3], ["EURONEXT:PX1", "CAC 40 (France)", 2, 3], ["CAPITALCOM:VIX", "VIX (volatility)", 2, 3], ["FOREXCOM:AUXAUD", "ASX 200 (Australia)", 2, 3], ["CAPITALCOM:DXY", "US Dollar index (DXY)", 2, 3],
    ["FX:EURJPY", "EUR/JPY", 3, 3], ["FX:AUDJPY", "AUD/JPY", 3, 3], ["FX:EURCHF", "EUR/CHF", 3, 3], ["FX_IDC:USDINR", "USD/INR", 3, 3], ["FX_IDC:USDAED", "USD/AED", 3, 3],
    ["NYSE:V", "Visa (V)", 4, 3], ["NYSE:MA", "Mastercard (MA)", 4, 3], ["NASDAQ:WMT", "Walmart (WMT)", 4, 3], ["NYSE:KO", "Coca-Cola (KO)", 4, 3], ["NASDAQ:PYPL", "PayPal (PYPL)", 4, 3],
    ["NYSE:BA", "Boeing (BA)", 4, 3], ["NASDAQ:PEP", "PepsiCo (PEP)", 4, 3], ["NASDAQ:COST", "Costco (COST)", 4, 3], ["NYSE:NKE", "Nike (NKE)", 4, 3], ["NYSE:XOM", "Exxon Mobil (XOM)", 4, 3],
    ["NASDAQ:ADBE", "Adobe (ADBE)", 4, 3], ["NYSE:ORCL", "Oracle (ORCL)", 4, 3], ["NYSE:UBER", "Uber (UBER)", 4, 3], ["NASDAQ:EBAY", "eBay (EBAY)", 4, 3], ["NYSE:BABA", "Alibaba (BABA)", 4, 3],
    ["NASDAQ:AVGO", "Broadcom (AVGO)", 4, 3], ["NYSE:BRK.B", "Berkshire Hathaway (BRK.B)", 4, 3], ["NYSE:LLY", "Eli Lilly (LLY)", 4, 3], ["NYSE:UNH", "UnitedHealth (UNH)", 4, 3], ["NYSE:JNJ", "Johnson & Johnson (JNJ)", 4, 3], ["NYSE:PG", "Procter & Gamble (PG)", 4, 3], ["NYSE:HD", "Home Depot (HD)", 4, 3], ["NYSE:CVX", "Chevron (CVX)", 4, 3], ["NYSE:MRK", "Merck (MRK)", 4, 3], ["NYSE:ABBV", "AbbVie (ABBV)", 4, 3], ["NASDAQ:CSCO", "Cisco (CSCO)", 4, 3], ["NYSE:CRM", "Salesforce (CRM)", 4, 3], ["NASDAQ:QCOM", "Qualcomm (QCOM)", 4, 3], ["NYSE:IBM", "IBM", 4, 3], ["NYSE:GS", "Goldman Sachs (GS)", 4, 3], ["NYSE:BAC", "Bank of America (BAC)", 4, 3], ["NYSE:WFC", "Wells Fargo (WFC)", 4, 3], ["NASDAQ:SBUX", "Starbucks (SBUX)", 4, 3], ["NYSE:MCD", "McDonald's (MCD)", 4, 3], ["NYSE:T", "AT&T (T)", 4, 3]
  ];
  function initMarketAccess() {
    var pro = document.querySelector("[data-pro]"), sel = pro && pro.querySelector("[data-pro-symbol]"), acc = document.querySelector("[data-acc]");
    if (!sel || !acc) return;
    var pbox = pro.querySelector('[data-tv="pro"]'), dlg = document.querySelector("[data-acc-dialog]"), form = document.querySelector("[data-acc-form]");
    var txt = acc.querySelector("[data-acc-txt]"), btns = acc.querySelector("[data-acc-btns]"), any = acc.querySelector("[data-acc-any]");
    var KEY = "qaClubAccess", esc = function (t) { var d = document.createElement("div"); d.textContent = t; return d.innerHTML; };
    var count = function (lvl) { return MARKETS.filter(function (m) { return m[3] <= lvl; }).length; };
    var open = function (sym) { pbox.setAttribute("data-symbol", sym); if (pbox.classList.contains("is-loaded")) loadWidget(pbox); };

    var render = function (lvl, who) {
      var cur = sel.value || "OANDA:XAUUSD", html = "";
      MK_CATS.forEach(function (c, ci) {
        var rows = MARKETS.filter(function (m) { return m[2] === ci && m[3] <= lvl; });
        if (rows.length) html += '<optgroup label="' + esc(c) + '">' + rows.map(function (m) { return '<option value="' + m[0] + '">' + esc(m[1]) + "</option>"; }).join("") + "</optgroup>";
      });
      // Markets of the higher plans: shown, locked, so visitors can see what they'd get.
      for (var p = lvl + 1; p <= 3; p++) {
        var more = MARKETS.filter(function (m) { return m[3] === p; });
        html += '<optgroup label="🔒 ' + MK_PLANS[p].n + " plan: +" + more.length + (more.length === 1 ? " market" : " markets") + '">' + more.map(function (m) { return '<option value="' + m[0] + '" disabled>🔒 ' + esc(m[1]) + "</option>"; }).join("") + "</optgroup>";
      }
      sel.innerHTML = html;
      var ok = MARKETS.some(function (m) { return m[0] === cur && m[3] <= lvl; });
      sel.value = ok ? cur : "OANDA:XAUUSD";
      if (!ok && pbox.getAttribute("data-symbol") !== "OANDA:XAUUSD") open("OANDA:XAUUSD");
      any.hidden = lvl < 3;
      if (who) {
        txt.innerHTML = "<b>" + esc(who.planName) + " member</b> · " + (lvl >= 3 ? count(3) + " markets" : count(lvl) === 1 ? "1 market" : count(lvl) + " markets") + ' <span>· Signed in as ' + esc(who.name || who.memberId) + "</span>";
        btns.innerHTML = (lvl < 3 ? '<a class="btn btn--sm btn--primary" href="#pricing">Upgrade for more</a>' : "") + '<button type="button" class="btn btn--sm btn--glass" data-acc-out>Sign out</button>';
      } else {
        txt.innerHTML = "<b>Free:</b> gold. <span>Basic: gold and silver · Advance: " + count(2) + " markets · Premium: " + count(3) + " markets.</span>";
        btns.innerHTML = '<button type="button" class="btn btn--sm btn--glass" data-acc-in>Member sign in</button><a class="btn btn--sm btn--primary" href="#pricing">Unlock more markets</a>';
      }
    };
    var level = function (plan) { for (var i = 0; i < MK_PLANS.length; i++) if (MK_PLANS[i].k === plan) return i; return 0; };
    var apply = function (j) { if (j && j.ok) { render(level(j.plan), j); return true; } render(0, null); return false; };

    render(0, null);
    var saved = null; try { saved = localStorage.getItem(KEY); } catch (e) {}
    if (saved && window.fetch) {
      fetch("/api/club-access.php?t=" + encodeURIComponent(saved), { headers: { Accept: "application/json" } })
        .then(function (r) { return r.json(); })
        .then(function (j) { if (!apply(j)) try { localStorage.removeItem(KEY); } catch (e) {} })
        .catch(function () {});
    }

    acc.addEventListener("click", function (e) {
      if (e.target.closest("[data-acc-in]")) { form.reset(); form.querySelector("[data-acc-err]").hidden = true; if (dlg.showModal) dlg.showModal(); else dlg.setAttribute("open", ""); form.memberId.focus(); }
      if (e.target.closest("[data-acc-out]")) { try { localStorage.removeItem(KEY); } catch (x) {} render(0, null); }
    });
    dlg.addEventListener("click", function (e) { if (e.target === dlg || e.target.closest("[data-acc-close]")) dlg.close(); });
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var err = form.querySelector("[data-acc-err]"), b = form.querySelector('button[type="submit"]');
      err.hidden = true; b.disabled = true; b.textContent = "Checking…";
      fetch("/api/club-access.php", { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify({ memberId: form.memberId.value, email: form.email.value }) })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (j && j.ok) { try { localStorage.setItem(KEY, j.token); } catch (x) {} apply(j); dlg.close(); }
          else { err.textContent = (j && j.error) || "Sign in failed. Please try again."; err.hidden = false; }
        })
        .catch(function () { err.textContent = "Sign in is not available right now. Please try again later."; err.hidden = false; })
        .then(function () { b.disabled = false; b.textContent = "Sign in"; });
    });
    any.addEventListener("submit", function (e) {
      e.preventDefault();
      var v = any.sym.value.trim().toUpperCase();
      if (!/^[A-Z0-9_]{1,20}:[A-Z0-9_!.\-]{1,20}$|^[A-Z0-9.\-]{1,12}$/.test(v)) { any.sym.setCustomValidity("Type a market like NASDAQ:TSLA or BINANCE:PEPEUSDT"); any.sym.reportValidity(); return; }
      any.sym.setCustomValidity("");
      open(v);
    });
    any.sym.addEventListener("input", function () { any.sym.setCustomValidity(""); });
  }

  // Long-term forecast cards (the team's own forecast from the admin). Hidden when nothing is entered.
  function initLongForecast() {
    var sec = document.querySelector("[data-lf]"); if (!sec || !window.fetch) return;
    var esc = function (t) { var d = document.createElement("div"); d.textContent = t; return d.innerHTML; };
    var DIR = { up: ["▲", "Up", "is-up"], down: ["▼", "Down", "is-down"], side: ["◆", "Sideways", "is-side"] };
    fetch("/api/forecast.php", { headers: { Accept: "application/json" } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) {
        if (!j || !j.ok || !j.items || !j.items.length) return;
        sec.querySelector("[data-lf-list]").innerHTML = j.items.map(function (f) {
          var d = DIR[f.dir], rows = "";
          if (f.low || f.high) rows += "<div><dt>Next month</dt><dd>" + esc(f.low || "…") + " – " + esc(f.high || "…") + "</dd></div>";
          if (f.target) rows += "<div><dt>3-month target</dt><dd>" + esc(f.target) + "</dd></div>";
          return '<li class="se-lf__card' + (d ? " " + d[2] : "") + '"><div class="se-lf__top"><b>' + esc(f.name) + "</b><small>" + esc(f.pair) + "</small></div>"
            + (d ? '<p class="se-lf__dir">' + d[0] + " " + d[1] + "</p>" : "")
            + (rows ? '<dl class="se-lf__nums">' + rows + "</dl>" : "")
            + (f.note ? '<p class="se-lf__note">' + esc(f.note) + "</p>" : "") + "</li>";
        }).join("");
        if (j.updated) {
          var dt = new Date(j.updated + "T12:00:00");
          sec.querySelector("[data-lf-date]").textContent = "Last updated " + (isNaN(dt) ? j.updated : dt.toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric" })) + ".";
        }
        sec.hidden = false;
      }).catch(function () {});
  }

  function initForecast() {
    var grid = document.querySelector("[data-fc-grid]"), tf = document.querySelector("[data-fc-tf]"); if (!grid) return;
    var current = "15m";
    var press = function (wrap, attr, val) { Array.prototype.forEach.call(wrap.querySelectorAll("[" + attr + "]"), function (x) { x.setAttribute("aria-pressed", x.getAttribute(attr) === val ? "true" : "false"); }); };
    if (tf) tf.addEventListener("click", function (e) {
      var b = e.target.closest("[data-fc-int]"); if (!b) return;
      current = b.getAttribute("data-fc-int"); press(tf, "data-fc-int", current);
      Array.prototype.forEach.call(grid.querySelectorAll('[data-tv="gauge"]'), function (box) {
        box.setAttribute("data-interval", current);
        if (box.classList.contains("is-loaded")) loadWidget(box);
      });
    });
    var dlg = document.querySelector("[data-fc-modal]"); if (!dlg || typeof dlg.showModal !== "function") return;
    var box = dlg.querySelector("[data-fcm-box]"), mtf = dlg.querySelector("[data-fcm-tf]"), opener = null;
    var draw = function () { box.setAttribute("data-tv", "gauge"); box.setAttribute("data-mode", "multiple"); loadWidget(box); };
    grid.addEventListener("click", function (e) {
      var b = e.target.closest("[data-fc-more]"); if (!b) return;
      opener = b;
      dlg.querySelector("[data-fcm-name]").textContent = b.getAttribute("data-name");
      dlg.querySelector("[data-fcm-desc]").textContent = b.getAttribute("data-desc");
      box.setAttribute("data-symbol", b.getAttribute("data-symbol"));
      box.setAttribute("data-interval", current); press(mtf, "data-fcm-int", current);
      box.innerHTML = '<p class="se-tv__wait">Loading live rating…</p>';
      dlg.showModal(); document.documentElement.classList.add("se-noscroll");
      draw();
    });
    mtf.addEventListener("click", function (e) {
      var b = e.target.closest("[data-fcm-int]"); if (!b) return;
      press(mtf, "data-fcm-int", b.getAttribute("data-fcm-int"));
      box.setAttribute("data-interval", b.getAttribute("data-fcm-int")); draw();
    });
    var close = function () { dlg.close(); };
    dlg.querySelector("[data-fcm-close]").addEventListener("click", close);
    dlg.addEventListener("click", function (e) { if (e.target === dlg) close(); });   // click outside the box
    dlg.addEventListener("close", function () {
      box.innerHTML = ""; box.classList.remove("is-loaded"); document.documentElement.classList.remove("se-noscroll");
      if (opener) opener.focus();
    });
  }

  // Price cards moving right to left: the set is doubled so the loop is seamless.
  function initRun() {
    var track = document.querySelector("[data-run-track]"); if (!track) return;
    Array.prototype.slice.call(track.children).forEach(function (li) { var c = li.cloneNode(true); c.setAttribute("aria-hidden", "true"); track.appendChild(c); });
    track.style.setProperty("--run-n", track.children.length / 2);
  }

  // Blinking ▲ / ▼ arrows.
  //  • Crypto price cards: straight from Coinbase's public market data (no key, works everywhere):
  //    today's change = latest price vs today's daily open (UTC), the same basis as the COINBASE:… cards.
  //  • Company cards: /api/quotes.php (Finnhub, only when a key is saved in the admin).
  function initArrows() {
    var marks = document.querySelectorAll("[data-q-sym]"); if (!marks.length || !window.fetch) return;
    // up: true/false; dp: today's % or null when the arrow was set by hand in the admin.
    var show = function (sym, up, dp) {
      Array.prototype.forEach.call(marks, function (m) {
        if (m.getAttribute("data-q-sym") !== sym) return;
        var run = m.getAttribute("data-q-mode") === "arrow", hasPct = dp !== null && dp !== undefined;
        m.className = "se-arrow" + (run ? " se-arrow--run" : "") + (up ? " is-up" : " is-down");
        m.textContent = run || !hasPct ? (up ? "▲ Up today" : "▼ Down today") : (up ? "▲ +" : "▼ ") + Number(dp).toFixed(2) + "%";
        m.setAttribute("title", hasPct ? (up ? "Up " : "Down ") + Math.abs(Number(dp)).toFixed(2) + "% today" : (up ? "Up today" : "Down today"));
        m.hidden = false;
      });
    };
    var crypto = {}, others = false;
    Array.prototype.forEach.call(marks, function (m) {
      var sym = m.getAttribute("data-q-sym"), x = /^COINBASE:([A-Z]+)USD$/.exec(sym);
      if (x) crypto[sym] = x[1] + "-USD"; else others = true;
    });
    var loadCrypto = function () {
      Object.keys(crypto).forEach(function (sym) {
        fetch("https://api.exchange.coinbase.com/products/" + crypto[sym] + "/candles?granularity=86400", { headers: { Accept: "application/json" } })
          .then(function (r) { return r.ok ? r.json() : null; })
          .then(function (d) { var c = d && d[0]; if (c && c[3] > 0) { var dp = (c[4] - c[3]) / c[3] * 100; show(sym, dp >= 0, dp); } })   // [time, low, high, open, close, volume]
          .catch(function () {});
      });
    };
    var loadOthers = function () {
      fetch("/api/quotes.php", { headers: { Accept: "application/json" } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
        if (!j || !j.ok || !j.quotes) return;
        Object.keys(j.quotes).forEach(function (sym) {
          var q = j.quotes[sym]; if (crypto[sym]) return;
          if (q.m) show(sym, q.dir === "up", null); else show(sym, q.dp >= 0, q.dp);
        });
      }).catch(function () {});
    };
    var load = function () { if (Object.keys(crypto).length) loadCrypto(); if (others) loadOthers(); };
    load(); setInterval(function () { if (!document.hidden) load(); }, 60000);
  }

  // Economic calendar table (Forex Factory-style): /api/calendar.php → grouped by day in the visitor's time zone.
  function initFFCal() {
    var root = document.querySelector("[data-ffcal]"); if (!root || !window.fetch) return;
    var body = root.querySelector("[data-ffc-body]"), nextEl = document.querySelector("[data-ffc-next]");
    var events = [], day = "today";
    var dayKey = function (d) { return d.getFullYear() + "-" + d.getMonth() + "-" + d.getDate(); };
    var fmtTime = function (d) { var h = d.getHours(), m = d.getMinutes(); return ((h % 12) || 12) + ":" + (m < 10 ? "0" : "") + m + (h < 12 ? "am" : "pm"); };
    var fmtDay = function (d) { return d.toLocaleDateString("en-GB", { weekday: "short" }) + "<br>" + d.toLocaleDateString("en-GB", { month: "short", day: "numeric" }); };
    var esc = function (t) { return String(t).replace(/[&<>"]/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]; }); };
    // Markets each currency's news usually moves (shown under the event as a sign of what to watch).
    var MOVES = { USD: "Gold, US shares, Bitcoin, USD pairs", EUR: "EUR/USD, DAX", GBP: "GBP/USD, FTSE 100", JPY: "USD/JPY, Nikkei", CNY: "Oil, copper, AUD", AUD: "AUD/USD, gold", CAD: "USD/CAD, oil", NZD: "NZD/USD", CHF: "USD/CHF, gold", ALL: "All markets" };
    var sign = function (e, past) {
      if (past) return '<span class="ffc-sign ffc-sign--done">Released</span>';
      if (e.i === "High") return '<span class="ffc-sign ffc-sign--High">High alert</span>';
      if (e.i === "Medium") return '<span class="ffc-sign ffc-sign--Medium">Watch</span>';
      if (e.i === "Holiday") return '<span class="ffc-sign ffc-sign--done">Holiday</span>';
      return '<span class="ffc-sign ffc-sign--Low">Low</span>';
    };
    function render() {
      var imp = Array.prototype.map.call(root.querySelectorAll(".ffc__impacts input:checked"), function (i) { return i.value; });
      var today = dayKey(new Date()), now = Date.now() / 1000;
      var list = events.filter(function (e) { return (imp.indexOf(e.i) >= 0 || e.i === "Holiday") && (day === "week" || dayKey(new Date(e.t * 1000)) === today); });
      if (!list.length) { body.innerHTML = '<tr><td colspan="7" class="ffc__msg">' + (events.length ? (day === "today" ? "No events today with these impact levels. Try “This week”." : "No events with these impact levels.") : "The calendar is not available right now. Please try again later.") + "</td></tr>"; return; }
      var nextIdx = -1;
      for (var i = 0; i < list.length; i++) if (list[i].t >= now) { nextIdx = i; break; }
      var html = "", lastDay = "", lastTime = -1;
      list.forEach(function (e, i) {
        var d = new Date(e.t * 1000), k = dayKey(d), newDay = k !== lastDay, sameTime = !newDay && e.t === lastTime;
        if (newDay) html += '<tr class="ffc__dayrow"><td colspan="7">' + d.toLocaleDateString("en-GB", { weekday: "long", day: "numeric", month: "short" }) + "</td></tr>";
        html += '<tr class="' + (newDay ? "ffc__day-start " : "") + (e.t < now ? "is-past " : "") + (i === nextIdx ? "is-next" : "") + '">' +
          '<td class="ffc__date">' + (newDay ? fmtDay(d) : "") + "</td>" +
          '<td class="ffc__time">' + (sameTime ? "" : (i === nextIdx ? '<span class="ffc__nextmark" aria-label="Next">▸</span>' : "") + (e.i === "Holiday" ? "All day" : fmtTime(d))) + "</td>" +
          '<td class="ffc__cur">' + esc(e.c) + "</td>" +
          '<td class="ffc__sign"><i class="ffc__imp ffc__imp--' + esc(e.i) + '" title="' + esc(e.i) + ' impact"></i>' + sign(e, e.t < now) + "</td>" +
          '<td class="ffc__event">' + esc(e.e) + (e.t >= now && (e.i === "High" || e.i === "Medium") && MOVES[e.c] ? '<small class="ffc__moves">May move: ' + esc(MOVES[e.c]) + "</small>" : "") + "</td>" +
          '<td class="ffc__num">' + esc(e.f) + "</td>" +
          '<td class="ffc__num">' + esc(e.p) + "</td></tr>";
        lastDay = k; lastTime = e.t;
      });
      body.innerHTML = html;
    }
    root.addEventListener("click", function (ev) {
      var b = ev.target.closest("[data-ffc-day]"); if (!b) return;
      day = b.getAttribute("data-ffc-day");
      root.querySelectorAll("[data-ffc-day]").forEach(function (x) { x.setAttribute("aria-pressed", x === b ? "true" : "false"); });
      render();
    });
    root.addEventListener("change", render);
    var cdTimer = null;
    function load() {
    fetch(root.getAttribute("data-src"), { headers: { Accept: "application/json" } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) {
        if (!j || !j.events) { if (!events.length) render(); return; }
        events = j.events;
        render();
        // Alert bar: the next high-impact event
        if (nextEl) {
          var now = Date.now() / 1000, n = events.filter(function (e) { return e.i === "High" && e.t >= now; })[0];
          if (n) { var d = new Date(n.t * 1000); nextEl.innerHTML = '<i class="ffc__imp ffc__imp--High"></i>Next: ' + esc(n.c) + " " + esc(n.e) + " · " + (dayKey(d) === dayKey(new Date()) ? "" : d.toLocaleDateString("en-GB", { weekday: "short" }) + " ") + fmtTime(d); }
        }
        // Countdown card: the next high-impact event, ticking every second.
        var cd = document.querySelector("[data-ffc-countdown]");
        if (cd) {
          var nowS = Date.now() / 1000, nx = events.filter(function (e) { return e.i === "High" && e.t >= nowS; })[0];
          if (nx) {
            var dd = new Date(nx.t * 1000), clock = cd.querySelector("[data-ffc-cd-time]");
            cd.querySelector("[data-ffc-cd-event]").textContent = nx.c + " · " + nx.e;
            cd.querySelector("[data-ffc-cd-meta]").textContent = (dayKey(dd) === dayKey(new Date()) ? "Today " : dd.toLocaleDateString("en-GB", { weekday: "long" }) + " ") + fmtTime(dd) + (MOVES[nx.c] ? " · May move: " + MOVES[nx.c] : "") + (nx.f ? " · Forecast " + nx.f : "");
            var pad = function (v) { return (v < 10 ? "0" : "") + v; };
            var tick = function () {
              var left = Math.max(0, Math.round(nx.t - Date.now() / 1000));
              var days = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), m = Math.floor(left % 3600 / 60), sx = left % 60;
              clock.textContent = (days ? days + "d " : "") + pad(h) + ":" + pad(m) + ":" + pad(sx);
              cd.classList.toggle("is-soon", left < 3600);
            };
            clearInterval(cdTimer); tick(); cdTimer = setInterval(tick, 1000);
            cd.hidden = false;
          }
        }
      })
      .catch(function () { if (!events.length) render(); });
    }
    load();
    setInterval(function () { if (!document.hidden) load(); }, 300000);
  }

  // Calendar slider under the alert bar: upcoming events (today first), looping like a news ticker.
  function initFFSlider() {
    var bar = document.querySelector("[data-ffslider]"); if (!bar || !window.fetch) return;
    var track = bar.querySelector("[data-ffs-track]");
    var esc = function (t) { return String(t).replace(/[&<>"]/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]; }); };
    var fmt = function (d) {
      var h = d.getHours(), m = d.getMinutes(), today = new Date();
      var t = ((h % 12) || 12) + ":" + (m < 10 ? "0" : "") + m + (h < 12 ? "am" : "pm");
      return d.toDateString() === today.toDateString() ? "Today " + t : d.toLocaleDateString("en-GB", { weekday: "short" }) + " " + t;
    };
    fetch(bar.getAttribute("data-src"), { headers: { Accept: "application/json" } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) {
        var now = Date.now() / 1000 - 3600;
        var list = ((j && j.events) || []).filter(function (e) { return e.t >= now && (e.i === "High" || e.i === "Medium"); }).slice(0, 24);
        if (!list.length) return;
        var item = function (e) {
          return '<span class="ffs__item" title="' + esc(e.c + " · " + e.e + (e.f ? " · Forecast " + e.f : "") + (e.p ? " · Previous " + e.p : "")) + '"><i class="ffc__imp ffc__imp--' + esc(e.i) + '" title="' + esc(e.i) + ' impact"></i>' +
            '<b class="ffs__cur">' + esc(e.c) + '</b><span class="ffs__time">' + fmt(new Date(e.t * 1000)) + '</span><span class="ffs__ev">' + esc(e.e) + "</span>" +
            (e.f ? '<span class="ffs__num">F: ' + esc(e.f) + "</span>" : "") + (e.p ? '<span class="ffs__num">P: ' + esc(e.p) + "</span>" : "") + "</span>";
        };
        var per = function () { return window.innerWidth < 760 ? 1 : window.innerWidth < 1280 ? 2 : 3; };
        var page = 0, timer = null, count = bar.querySelector("[data-ffs-count]");
        var show = function (p) {
          var n = per(), pages = Math.ceil(list.length / n);
          page = (p + pages) % pages;
          track.classList.remove("is-in");
          track.innerHTML = list.slice(page * n, page * n + n).map(item).join("");
          track.style.setProperty("--ffs-per", n);
          void track.offsetWidth; track.classList.add("is-in");
          if (count) count.textContent = (page + 1) + " / " + pages;
        };
        var play = function () { clearInterval(timer); if (!window.matchMedia("(prefers-reduced-motion: reduce)").matches) timer = setInterval(function () { show(page + 1); }, 6000); };
        bar.querySelector("[data-ffs-prev]").addEventListener("click", function () { show(page - 1); play(); });
        bar.querySelector("[data-ffs-next]").addEventListener("click", function () { show(page + 1); play(); });
        bar.addEventListener("mouseenter", function () { clearInterval(timer); });
        bar.addEventListener("mouseleave", play);
        window.addEventListener("resize", function () { show(0); });
        show(0); play();
        bar.hidden = false;
      })
      .catch(function () {});
  }

  // Live price boxes: All / Commodities / Crypto / Big companies filter.
  function initQuoteFilter() {
    var bar = document.querySelector(".se-qfilter"); if (!bar) return;
    bar.addEventListener("click", function (e) {
      var b = e.target.closest("[data-qf]"); if (!b) return;
      var v = b.getAttribute("data-qf");
      Array.prototype.forEach.call(bar.querySelectorAll("[data-qf]"), function (x) { x.setAttribute("aria-pressed", x === b ? "true" : "false"); });
      Array.prototype.forEach.call(document.querySelectorAll("[data-qgroup]"), function (g) { g.hidden = v !== "all" && g.getAttribute("data-qgroup") !== v; });
    });
  }

  // Club joining fee shown on the page follows Admin → Prices.
  function initClubPrice() {
    if (!document.querySelector("[data-plan-price]") || !window.fetch) return;
    fetch("/api/prices.php", { headers: { Accept: "application/json" } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (p) {
      if (!p || !p.ok || !p.items) return;
      Array.prototype.forEach.call(document.querySelectorAll("[data-plan-price]"), function (el) {
        var v = p.items[el.getAttribute("data-plan-price")];
        if (v != null) el.textContent = "$" + Number(v).toLocaleString("en-US", { minimumFractionDigits: v % 1 ? 2 : 0, maximumFractionDigits: 2 });
      });
      Array.prototype.forEach.call(document.querySelectorAll("[data-plan-day]"), function (el) {   // "About $1.67 a day" (price ÷ 30)
        var v = p.items[el.getAttribute("data-plan-day")];
        if (v != null && v > 0) el.textContent = "About $" + (v / 30).toFixed(2) + " a day";
      });
    }).catch(function () {});
  }

  // Candlestick patterns page: All / Bullish / Bearish / Neutral filter.
  function initPatternFilter() {
    var bar = document.querySelector("[data-cp-filter]"); if (!bar) return;
    bar.addEventListener("click", function (e) {
      var b = e.target.closest("[data-cp]"); if (!b) return;
      var v = b.getAttribute("data-cp");
      Array.prototype.forEach.call(bar.querySelectorAll("[data-cp]"), function (x) { x.setAttribute("aria-pressed", x === b ? "true" : "false"); });
      Array.prototype.forEach.call(document.querySelectorAll(".cp-card"), function (c) { c.hidden = v !== "all" && c.getAttribute("data-bias") !== v; });
      Array.prototype.forEach.call(document.querySelectorAll(".cp-group"), function (g) { g.hidden = !g.querySelector(".cp-card:not([hidden])"); });
    });
  }

  // Live room card: status from /api/live.php; the room itself is the own app at /live.
  function initLiveRoom() {
    var root = document.querySelector("[data-live-card]"); if (!root || !window.fetch) return;
    var state = root.querySelector("[data-lv-state]"), when = root.querySelector("[data-lv-when]");
    var onair = document.querySelector("[data-hero-live]"), mine = document.querySelector("[data-tv-mine]");
    function hero(j) {
      // Red "LIVE now" bar on the hero chart while the host is in the room (or the admin switched "live" on).
      if (onair) {
        onair.hidden = !j.live;
        if (j.live) onair.querySelector("[data-hero-live-text]").textContent = (j.title || "Watch my chart and trades live") + (j.inRoom ? " · " + j.inRoom + " watching" : "");
      }
      // "Open my live chart on TradingView": the shared chart link from Admin → Live room.
      if (mine) {
        var ok = typeof j.tvUrl === "string" && /^https:\/\/(www\.)?tradingview\.com\//.test(j.tvUrl);
        mine.hidden = !ok;
        if (ok) mine.querySelector("[data-tv-mine-link]").href = j.tvUrl;
      }
    }
    function load() {
      fetch("/api/live.php", { headers: { Accept: "application/json" } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
        if (!j) return;
        hero(j);
        root.classList.toggle("is-live", !!j.live);
        if (j.live) { state.textContent = "We're live now"; when.textContent = j.inRoom ? j.inRoom + " in the room" : ""; }
        else if (j.next) { var d = new Date(j.next * 1000); state.textContent = "Next live session"; when.textContent = d.toLocaleDateString("en-GB", { weekday: "long", day: "numeric", month: "short" }) + ", " + d.toLocaleTimeString("en-GB", { hour: "2-digit", minute: "2-digit" }); }
        else { state.textContent = j.inRoom ? "Room open" : "Live sessions are announced here"; when.textContent = j.inRoom ? j.inRoom + " in the room" : ""; }
        var up = root.querySelector("[data-lv-up]"), list = (j.upcoming || []).filter(function (u) { return u.at * 1000 > Date.now(); });
        if (up) {
          up.hidden = !list.length;
          up.innerHTML = list.map(function (u) {
            var d = new Date(u.at * 1000), li = document.createElement("li"), t = document.createElement("time"), b = document.createElement("b");
            t.textContent = d.toLocaleDateString("en-GB", { weekday: "short", day: "numeric", month: "short" }) + " · " + d.toLocaleTimeString("en-GB", { hour: "2-digit", minute: "2-digit" });
            b.textContent = u.title || "Live session"; li.appendChild(t); li.appendChild(b);
            if (u.note) { var n = document.createElement("small"); n.textContent = u.note; li.appendChild(n); }
            return li.outerHTML;
          }).join("");
        }
      }).catch(function () {});
    }
    load(); setInterval(load, 60000);
    // Subscribe to "We're live now" emails (api/live-alerts.php).
    var sub = document.querySelector("[data-lv-subform]");
    if (sub) sub.addEventListener("submit", function (e) {
      e.preventDefault();
      var msg = sub.querySelector(".se-lv__submsg"), b = sub.querySelector("button");
      var show = function (t, ok) { msg.textContent = t; msg.className = "se-lv__submsg" + (ok ? " is-ok" : " is-err"); msg.hidden = false; };
      var name = sub.name.value.trim().replace(/\s+/g, " "), email = sub.email.value.trim();
      if (name.split(" ").length < 2) { show("Please enter your first and last name, e.g. Ali Khan."); sub.name.focus(); return; }
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) { show("Please enter your email address."); sub.email.focus(); return; }
      b.disabled = true;
      fetch("/api/live-alerts.php", { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify({ name: name, email: email }) })
        .then(function (r) { return r.json(); })
        .then(function (j) { if (j.ok) { show("✓ " + j.message, true); sub.reset(); } else { show(j.error || "Sorry, that didn't work. Please try again."); if (j.field && sub[j.field]) sub[j.field].focus(); } })
        .catch(function () { show("Sorry, we couldn't connect. Please try again."); })
        .then(function () { b.disabled = false; });
    });
  }

  // "Show my TradingView": the admin shares their own TradingView window from Admin → Live room;
  // signed-in club members (any plan) watch it here. Video comes straight from the admin's
  // browser (WebRTC); /api/screen.php only passes the connection messages.
  function initMyScreen() {
    var box = document.querySelector("[data-ms]"), cta = document.querySelector("[data-ms-open]");
    if (!box || !cta || !window.fetch) return;
    var API = "/api/screen.php", KEY = "qaClubAccess", noop = function () {};
    var q = function (s) { return box.querySelector(s); };
    var video = q("[data-ms-video]"), msg = q("[data-ms-msg]"), lock = q("[data-ms-lock]"), stage = q("[data-ms-stage]"), paused = q("[data-ms-paused]");
    var pro = document.querySelector("[data-pro]"), dlg = document.querySelector("[data-acc-dialog]");
    var S = { open: false, id: null, secret: null, since: 0, ice: [], host: null, pc: null, pend: [], tries: 0, dismissed: false };
    var post = function (o) {
      return fetch(API, { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify(o) })
        .then(function (r) { return r.json().catch(function () { return { ok: false }; }); });
    };
    var auth = function (o) { o.id = S.id; o.secret = S.secret; return o; };
    var send = function (type, data) { return post(auth({ action: "send", to: S.host, type: type, data: data })); };
    var say = function (t) { msg.textContent = t || ""; msg.hidden = !t; };
    var token = function () { try { return localStorage.getItem(KEY) || ""; } catch (e) { return ""; } };

    function status() {
      if (document.hidden) return;
      fetch(API, { headers: { Accept: "application/json" }, cache: "no-store" }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
        var live = !!(j && j.live);
        // When the screen goes live it opens by itself in the chart's place (unless the visitor went back to the chart).
        if (!live) S.dismissed = false;
        else if (!S.open && !S.dismissed) openPanel();
        cta.hidden = !live || S.open;
        if (live) cta.querySelector("[data-ms-cta]").textContent = "My live screen" + (j.viewers ? " · " + j.viewers + " watching" : "");
      }).catch(noop);
    }
    function closePc() { if (S.pc) { try { S.pc.close(); } catch (e) { /* closed */ } } S.pc = null; S.pend = []; }
    function leave() {
      if (!S.id) return;
      var body = JSON.stringify(auth({ action: "leave" }));
      if (navigator.sendBeacon) navigator.sendBeacon(API, new Blob([body], { type: "application/json" })); else post(JSON.parse(body)).catch(noop);
      S.id = null; closePc(); video.srcObject = null; video.hidden = true;
    }
    function showLock(t) {
      say(""); video.hidden = true; lock.hidden = false;
      if (t) q("[data-ms-lock-txt]").textContent = t;
    }
    function join() {
      lock.hidden = true;
      var t = token();
      if (!window.RTCPeerConnection) return say("Your browser can't show live video. Please use the latest Chrome, Edge, Safari or Firefox.");
      say("Connecting to the live screen…");
      post(t ? { action: "join", dest: "stock", club: t } : { action: "join", dest: "stock" }).then(function (j) {
        if (!S.open) { if (j.ok) { S.id = j.id; S.secret = j.secret; leave(); } return; }
        if (!j.ok) { if (j.signin) return showLock(j.error); if (S.tries) return gone(10000); return say(j.error || "The live screen isn't on right now."); }
        S.id = j.id; S.secret = j.secret; S.since = j.since; S.ice = j.ice || []; S.host = j.hostId; paused.hidden = !j.paused;
        if (pro) pro.hidden = true;
        poll();
      }).catch(function () { say("Couldn't connect. Please check your internet and try again."); });
    }
    // Lost the connection: join again when the screen is back (it may pause for a minute after an internet break).
    function gone(waited) {
      waited = waited || 0;
      if (!waited) { S.id = null; closePc(); video.hidden = true; paused.hidden = true; }
      fetch(API, { headers: { Accept: "application/json" }, cache: "no-store" }).then(function (r) { return r.json(); }).catch(function () { return null; }).then(function (j) {
        if (!S.open || S.id) return;
        if (j && j.live && S.tries++ < 8) { say("Reconnecting…"); setTimeout(function () { if (S.open && !S.id) join(); }, 1500); }
        else if (waited < 120000) { say("The live screen paused. Waiting for it to come back…"); setTimeout(function () { gone(waited + 10000); }, 10000); }
        else { say("The live screen has ended. Back to the chart in a moment."); setTimeout(function () { if (S.open && !S.id) closePanel(); }, 4000); }
      });
    }
    function poll() {
      var me = S.id; if (!me) return;
      post(auth({ action: "poll", since: S.since })).then(function (j) {
        if (S.id !== me) return;
        if (!j.ok) { if (j.gone) gone(); return; }
        S.since = j.next; paused.hidden = !j.paused;
        if (!j.hostId) return gone();
        if (j.hostId !== S.host) { S.host = j.hostId; closePc(); }
        (j.msgs || []).forEach(handle);
      }).catch(noop).then(function () {
        if (S.id === me) setTimeout(poll, S.pc && S.pc.connectionState === "connected" ? 2500 : 900);
      });
    }
    function handle(m) {
      if (m.from !== S.host) return;
      if (m.type === "offer") {
        closePc();
        var pc = new RTCPeerConnection({ iceServers: S.ice });
        S.pc = pc;
        pc.onicecandidate = function (e) { if (e.candidate) send("ice", e.candidate.toJSON()); };
        pc.ontrack = function (e) {
          video.srcObject = e.streams && e.streams[0] ? e.streams[0] : new MediaStream([e.track]);
          video.hidden = false; say("");
          var p = video.play(); if (p && p.catch) p.catch(noop);
        };
        pc.onconnectionstatechange = function () {
          if (S.pc !== pc) return;
          if (pc.connectionState === "connected") { S.tries = 0; say(""); }
          if (pc.connectionState === "failed") { say("Reconnecting…"); send("restart", null); }
        };
        pc.setRemoteDescription(m.data).then(function () { return pc.createAnswer(); })
          .then(function (a) { return pc.setLocalDescription(a); })
          .then(function () {
            send("answer", { type: "answer", sdp: pc.localDescription.sdp });
            S.pend.splice(0).forEach(function (c) { pc.addIceCandidate(c).catch(noop); });
          }).catch(noop);
      } else if (m.type === "ice") {
        if (S.pc && S.pc.remoteDescription) S.pc.addIceCandidate(m.data).catch(noop); else S.pend.push(m.data);
      }
    }
    function closePanel() {
      leave(); S.open = false; box.hidden = true; lock.hidden = true;
      if (pro) pro.hidden = false;
      if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen().catch(noop);
      status();
    }

    function openPanel() { S.open = true; S.tries = 0; box.hidden = false; cta.hidden = true; if (pro) pro.hidden = true; join(); }
    cta.addEventListener("click", function () { S.dismissed = false; openPanel(); });
    q("[data-ms-close]").addEventListener("click", function () { S.dismissed = true; closePanel(); });
    q("[data-ms-full]").addEventListener("click", function () {
      if (stage.requestFullscreen) stage.requestFullscreen().catch(noop);
      else if (video.webkitEnterFullscreen) video.webkitEnterFullscreen();
    });
    q("[data-ms-signin]").addEventListener("click", function () { var b = document.querySelector("[data-acc-in]"); if (b) b.click(); });
    // After signing in from the "Members only" box, start watching straight away.
    if (dlg) dlg.addEventListener("close", function () { if (S.open && !S.id && token()) join(); });
    window.addEventListener("pagehide", leave);
    document.addEventListener("visibilitychange", function () { if (!document.hidden) status(); });
    status(); setInterval(status, 20000);
  }

  // Candlestick patterns: "View more" opens a popup with every pattern.
  function initPatternPopup() {
    var dlg = document.querySelector("[data-cp-modal]"), btn = document.querySelector("[data-cp-open]");
    if (!dlg || !btn) return;
    if (typeof dlg.showModal !== "function") { btn.addEventListener("click", function () { location.href = "/candlestick-patterns"; }); return; }
    btn.addEventListener("click", function () {
      dlg.showModal(); dlg.scrollTop = 0; document.documentElement.classList.add("se-noscroll");
    });
    dlg.querySelector("[data-cp-close]").addEventListener("click", function () { dlg.close(); });
    dlg.addEventListener("click", function (e) { if (e.target === dlg) dlg.close(); });   // click outside the box
    dlg.addEventListener("close", function () { document.documentElement.classList.remove("se-noscroll"); btn.focus(); });
  }

  // Gold forecast (api/gold-forecast.php): first 3 months on the page, every month in the "View more" popup.
  function initGoldForecast() {
    var sec = document.querySelector("[data-gf]"); if (!sec || !window.fetch) return;
    var dlg = document.querySelector("[data-gf-modal]"), data = null, unit = "oz", mk = "gold", cache = {};
    var NAMES = { gold: ["Gold", "ounce"], silver: ["Silver", "ounce"], oil: ["Oil (WTI)", "barrel"], btc: ["Bitcoin", "coin"], eth: ["Ethereum", "coin"], etc: ["Ethereum Classic", "coin"] };
    var MON = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
    var money = function (v) {
      v = unit === "g" && data.gram ? v / data.gram : v;
      var d = v >= 100 ? 2 : v >= 1 ? 3 : 4;
      return "$" + v.toLocaleString("en-US", { minimumFractionDigits: Math.min(d, 2), maximumFractionDigits: d });
    };
    var row = function (r) {
      var p = r.m.split("-"), cls = r.pct > 0 ? "is-up" : r.pct < 0 ? "is-down" : "is-side";
      return "<tr" + (r.now ? ' class="is-now"' : "") + '><th scope="row">' + MON[+p[1] - 1] + " " + p[0] + (r.now ? " <small>this month</small>" : "") + "</th><td>" + money(r.o) + "</td><td>" + money(r.l) + " – " + money(r.h) +
        "</td><td><b>" + money(r.c) + '</b></td><td class="' + cls + '">' + (r.pct > 0 ? "▲ +" : r.pct < 0 ? "▼ " : "◆ ") + r.pct.toFixed(1) + "%</td></tr>";
    };
    var each = function (sel, fn) { Array.prototype.forEach.call(document.querySelectorAll(sel), fn); };
    var draw = function () {
      var nm = NAMES[mk], per = unit === "g" && data.gram ? "gram" : nm[1];
      sec.querySelector("[data-gf-name]").textContent = nm[0];
      sec.querySelector("[data-gf-now]").textContent = money(data.now) + " per " + per;
      sec.querySelector("[data-gf-unit]").hidden = !data.gram;
      sec.querySelector("[data-gf-rows]").innerHTML = data.rows.slice(0, 3).map(row).join("");
      var at = new Date(data.at), when = isNaN(at) ? "" : at.toLocaleString("en-GB", { day: "numeric", month: "long", year: "numeric", hour: "2-digit", minute: "2-digit" });
      var note = "Our own statistical projection for " + ({ gold: "gold", silver: "silver", oil: "WTI oil" }[mk] || nm[0]) + " from " + data.months + " months of prices, last worked out " + when + ". It is not a promise of future prices and not advice to buy or sell.";
      sec.querySelector("[data-gf-note]").textContent = note;
      sec.querySelector("[data-gf-open]").firstChild.textContent = "View all " + data.rows.length + " months";
      if (dlg) {
        dlg.querySelector("[data-gfm-rows]").innerHTML = data.rows.map(row).join("");
        dlg.querySelector("[data-gfm-title]").textContent = nm[0] + " price forecast";
        dlg.querySelector("[data-gfm-note]").textContent = note;
        dlg.querySelector("[data-gfm-sub]").textContent = data.rows.length + " months · per " + per + " · updates automatically";
      }
      each("[data-gf-u]", function (b) { b.setAttribute("aria-pressed", String(b.getAttribute("data-gf-u") === unit)); });
      each("[data-gf-m]", function (b) { b.setAttribute("aria-pressed", String(b.getAttribute("data-gf-m") === mk)); });
    };
    var load = function (m) {
      mk = m; if (unit === "g" && !(NAMES[m][1] === "ounce")) unit = "oz";
      if (cache[m]) { data = cache[m]; draw(); return; }
      sec.classList.add("is-loading");
      fetch("/api/gold-forecast.php?m=" + m, { headers: { Accept: "application/json" } })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (j) {
          if (!j || !j.ok || !j.rows || !j.rows.length) return;
          cache[m] = j; if (m !== mk) return;
          data = j; draw(); sec.hidden = false;
        }).catch(function () {})
        .then(function () { sec.classList.remove("is-loading"); });
    };
    load("gold");
    sec.querySelector("[data-gf-tabs]").addEventListener("click", function (e) {
      var b = e.target.closest("[data-gf-m]"); if (b) load(b.getAttribute("data-gf-m"));
    });
    sec.querySelector("[data-gf-unit]").addEventListener("click", function (e) {
      var b = e.target.closest("[data-gf-u]"); if (!b || !data) return; unit = b.getAttribute("data-gf-u"); draw();
    });
    var btn = sec.querySelector("[data-gf-open]");
    if (!dlg || typeof dlg.showModal !== "function") { btn.hidden = true; return; }
    btn.addEventListener("click", function () { dlg.showModal(); dlg.scrollTop = 0; document.documentElement.classList.add("se-noscroll"); });
    dlg.querySelector("[data-gf-close]").addEventListener("click", function () { dlg.close(); });
    dlg.addEventListener("click", function (e) { if (e.target === dlg) dlg.close(); });
    dlg.addEventListener("close", function () { document.documentElement.classList.remove("se-noscroll"); btn.focus(); });
  }


  function init() {
    initLiveRoom();
    initMyScreen();
    initPatternFilter();
    initClubPrice();
    initRun();
    initNewsBar();
    initMarketAccess();
    initLongForecast();
    initWidgets();
    initForecast();
    initPatternPopup();
    initGoldForecast();
    initArrows();
    initQuoteFilter();
    initFFCal();
    initFFSlider();
    Array.prototype.forEach.call(document.querySelectorAll("[data-se-chart]"), mainChart);
    Array.prototype.forEach.call(document.querySelectorAll("[data-se-mini]"), function (box) {
      var f = MINI[box.getAttribute("data-se-mini")]; if (!f) return;
      var s = svg(260, 160, box.getAttribute("data-label") || "Illustrative chart");
      s.setAttribute("preserveAspectRatio", "xMidYMid meet");
      f(s); box.appendChild(s);
    });
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init); else init();
})();
