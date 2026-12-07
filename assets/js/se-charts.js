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
    // Big clean chart: no toolbars, indicators, legend or volume; market and time frame come from our own controls.
    pro: function (box) {
      return ["advanced-chart", { autosize: true, symbol: box.getAttribute("data-symbol") || "OANDA:XAUUSD", interval: box.getAttribute("data-interval") || "15", timezone: "Etc/UTC", theme: "dark", style: "1", locale: "en",
        backgroundColor: "rgba(9, 16, 30, 1)", gridColor: "rgba(255, 255, 255, 0.05)", hide_top_toolbar: true, hide_side_toolbar: true, hide_legend: true, hide_volume: true, allow_symbol_change: false,
        save_image: false, withdateranges: false, details: false, hotlist: false, calendar: false, studies: [], support_host: "https://www.tradingview.com" }];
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
  }

  function init() {
    initLiveRoom();
    initPatternFilter();
    initClubPrice();
    initRun();
    initWidgets();
    initForecast();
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
