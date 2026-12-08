/* Admin → Live room → "Show my TradingView on the website".
   Shares one window (the admin's own logged-in TradingView) to signed-in club members on
   /stock-exchange. The video goes straight from this browser to each member (WebRTC);
   /api/screen.php only passes the connection messages. Nothing about the TradingView
   login is read or sent: it is a live picture of the window. */
(function () {
  "use strict";
  var box = document.querySelector("[data-ss]"); if (!box) return;
  var API = "/api/screen.php";
  // Admin page: short host token in the page. Screen computer (admin/screen-host.html): key in the link after #key=
  var TOKEN = box.getAttribute("data-ss-token") || (location.hash.match(/key=([A-Za-z0-9.]+)/) || [])[1] || "";
  var AUTO = box.hasAttribute("data-ss-auto");   // start by itself, and start again after any problem
  var retry = null, lock = null;
  // Timers from a worker: they keep running when this page is hidden behind the TradingView window.
  var tickW = null, tickN = 0, ticks = {};
  try { tickW = new Worker("/admin/screen-tick.js"); tickW.onmessage = function (e) { var f = ticks[e.data.id]; delete ticks[e.data.id]; if (f) f(); }; } catch (e) { tickW = null; }
  function wait(fn, ms) { if (!tickW) return setTimeout(fn, ms); var id = ++tickN; ticks[id] = fn; tickW.postMessage({ id: id, ms: ms }); return id; }
  var $ = function (s) { return box.querySelector(s); };
  var startBtn = $("[data-ss-start]"), stopBtn = $("[data-ss-stop]"), video = $("[data-ss-video]"), status = $("[data-ss-status]"), badge = $("[data-ss-badge]");
  var S = { id: null, secret: null, since: 0, ice: [], stream: null, pcs: {}, on: false, names: {} };

  function post(o) {
    return fetch(API, { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify(o) })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }); });
  }
  function auth(o) { o.id = S.id; o.secret = S.secret; return o; }
  function send(to, type, data) { return post(auth({ action: "send", to: to, type: type, data: data })); }
  function say(t) { status.textContent = t; }
  function show() {
    var n = Object.keys(S.pcs).length, names = Object.keys(S.pcs).map(function (id) { return S.names[id]; }).filter(Boolean);
    badge.textContent = !S.on ? "Off" : S.paused ? "Paused" : "Live";
    var view = $("[data-ss-view]"); if (view) view.hidden = !S.on; badge.className = "badge" + (S.on ? " badge--green" : "");
    if (S.on) say((n ? n + (n === 1 ? " person is" : " people are") + " watching" + (names.length ? ": " + names.slice(0, 8).join(", ") + (names.length > 8 ? " …" : "") : "") : "You're live. Waiting for viewers…") + " Keep this page open.");
  }

  var tv = $("[data-ss-tv]");
  if (tv) tv.addEventListener("click", function () {
    // TradingView's own sign-in page in its own window (TradingView can't open inside other websites).
    // The email and password are typed there, on tradingview.com; this portal never sees them.
    var w = Math.min(1400, screen.availWidth), h = Math.min(900, screen.availHeight);
    window.open("https://www.tradingview.com/accounts/signin/", "qa-tradingview", "noopener,popup,width=" + w + ",height=" + h + ",left=0,top=0");
    say("Log in in the TradingView window (email, password, code). Then open your chart there and come back here to press 2. Start showing my screen.");
  });

  function later(ms, why) {
    if (!AUTO) return;
    say(why + " Trying again in " + Math.round(ms / 1000) + " seconds…");
    var mine = retry = {};
    // Still sharing (only the connection dropped or broadcasting was stopped in the admin): join again, no new picker.
    wait(function () { if (retry === mine) { if (S.stream && S.stream.active && !S.on) rejoin(); else start(); } }, ms);
  }
  function awake() { try { if (navigator.wakeLock && !lock) navigator.wakeLock.request("screen").then(function (l) { lock = l; l.addEventListener("release", function () { lock = null; }); }).catch(function () {}); } catch (e) { /* not supported */ } }
  startBtn.addEventListener("click", start);
  function start() {
    retry = null;
    if (S.on) return;
    if (!TOKEN) { say("This link has no key. Copy the link again from Admin → Live room."); return; }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia || !window.RTCPeerConnection) { say("This browser can't share the screen. Please use Chrome or Edge on a computer."); return; }
    startBtn.disabled = true;
    navigator.mediaDevices.getDisplayMedia({ video: { displaySurface: AUTO ? "monitor" : "window", frameRate: { ideal: 15, max: 20 }, width: { max: 1920 }, height: { max: 1080 } }, audio: false, selfBrowserSurface: "exclude", surfaceSwitching: "include" })
      .then(function (stream) {
        var track = stream.getVideoTracks()[0];
        if ("contentHint" in track) track.contentHint = "detail";   // sharp text and candles
        track.addEventListener("ended", stop);
        S.stream = stream; video.srcObject = stream; video.hidden = false;
        say("Connecting…");
        return post({ action: "join", host: TOKEN }).then(function (j) {
          if (!j.ok) { var er = new Error(j.error || "Couldn't start. Please reload this page and try again."); er.off = !!j.off; throw er; }
          S.id = j.id; S.secret = j.secret; S.since = j.since; S.ice = j.ice || []; S.on = true; S.restartAt = j.restartAt || 0; pause(!!j.paused);
          startBtn.hidden = true; stopBtn.hidden = false; show(); poll(); awake();
          window.addEventListener("pagehide", beacon);
        });
      })
      .catch(function (e) {
        if (S.stream) S.stream.getTracks().forEach(function (t) { t.stop(); });
        S.stream = null; video.hidden = true; S.on = false;
        // Normal Chrome needs one click on Start sharing (then it keeps going by itself).
        if (e && e.name === "InvalidStateError") { say("Press “Start sharing” once and choose Entire screen → Share. After that it keeps going by itself."); return; }
        var msg = e && e.name === "NotAllowedError" ? "Sharing was cancelled or not allowed." + (AUTO ? " On a Mac, allow Chrome in System Settings → Privacy & Security → Screen Recording." : " Press Start again and choose the TradingView window.") : (e && e.message) || "Couldn't start sharing.";
        if (AUTO) { if (!e.off) report(msg); later(e.off ? 20000 : 30000, msg); } else say(msg);
      })
      .then(function () { startBtn.disabled = false; });
  }
  stopBtn.addEventListener("click", function () { AUTO = false; retry = null; stop(); });
  // Screen computer: start as soon as the page opens; if the screen sharing ends by itself, start it again.
  if (AUTO) {
    document.addEventListener("visibilitychange", function () { if (!document.hidden) awake(); });
    wait(start, 1500);
  }

  // Screen computer: say nothing when the window closes, so the team gets the "stopped" email.
  function beacon() { if (S.on && !AUTO && navigator.sendBeacon) navigator.sendBeacon(API, new Blob([JSON.stringify(auth({ action: "stop" }))], { type: "application/json" })); }
  function stop() {
    if (!S.on) return;
    post(auth({ action: "stop" })).catch(function () {});
    S.on = false;
    Object.keys(S.pcs).forEach(closePc);
    if (S.stream) S.stream.getTracks().forEach(function (t) { t.stop(); });
    S.stream = null; video.srcObject = null; video.hidden = true;
    startBtn.hidden = false; stopBtn.hidden = true;
    window.removeEventListener("pagehide", beacon);
    show(); say("Stopped. Members now see the normal chart again.");
    if (AUTO) later(8000, "Sharing stopped.");
  }

  function poll() {
    if (!S.on) return;
    post(auth({ action: "poll", since: S.since })).then(function (j) {
      if (!S.on) return;
      if (!j.ok) {
        if (j.gone) {
          // Dropped (internet break) or another page took over. The screen computer rejoins; the admin page stops.
          if (AUTO) { S.on = false; Object.keys(S.pcs).forEach(closePc); S.id = null; rejoin(); }
          else { S.on = true; stop(); say(j.off ? "Broadcasting was stopped in the admin (Broadcast → Stop). Press Start there, then Start here." : "Another page took over the live screen (for example the screen computer), or the connection dropped. Press Start again if needed."); }
        }
        return;
      }
      S.since = j.next;
      pause(!!j.paused);
      // "Restart" pressed in the admin: connect everyone again.
      if (j.restartAt && j.restartAt !== S.restartAt) { S.restartAt = j.restartAt; Object.keys(S.pcs).forEach(closePc); }
      var want = {};
      (j.viewers || []).forEach(function (v) { want[v.id] = 1; S.names[v.id] = v.name; if (!S.pcs[v.id]) connect(v.id); });
      Object.keys(S.pcs).forEach(function (id) { if (!want[id]) closePc(id); });
      (j.msgs || []).forEach(handle);
      show();
    }).catch(function () {}).then(function () { if (S.on) wait(poll, 1200); });
  }
  // Screen computer: join again with the same screen share (no new picker needed).
  function rejoin() {
    if (!S.stream || !S.stream.active) { S.stream = null; return later(5000, "Connection dropped."); }
    say("Reconnecting…");
    post({ action: "join", host: TOKEN }).then(function (j) {
      if (!j.ok) { if (!j.off) report(j.error || "Couldn't reconnect."); return later(j.off ? 20000 : 15000, j.error || "Couldn't reconnect."); }
      S.id = j.id; S.secret = j.secret; S.since = j.since; S.ice = j.ice || []; S.on = true; S.restartAt = j.restartAt || 0; pause(!!j.paused); show(); poll();
    }).catch(function () { wait(rejoin, 10000); say("No internet. Trying again in 10 seconds…"); });
  }
  // Pause from the admin: members see "Paused" and no picture is sent.
  function pause(p) {
    S.paused = p;
    if (S.stream) S.stream.getVideoTracks().forEach(function (t) { t.enabled = !p; });
    badge.textContent = !S.on ? "Off" : p ? "Paused" : "Live";
  }
  // Problems on the screen computer go to Admin → Live room → Broadcast log.
  function report(text) { post({ action: "log", host: TOKEN, text: String(text).slice(0, 240) }).catch(function () {}); }
  function handle(m) {
    var p = S.pcs[m.from];
    if (m.type === "answer" && p && p.pc.signalingState === "have-local-offer") p.pc.setRemoteDescription(m.data).then(function () { p.ice.splice(0).forEach(function (c) { p.pc.addIceCandidate(c).catch(function () {}); }); }).catch(function () {});
    else if (m.type === "ice" && p) { if (p.pc.remoteDescription) p.pc.addIceCandidate(m.data).catch(function () {}); else p.ice.push(m.data); }
    else if (m.type === "restart") { closePc(m.from); connect(m.from); }
  }
  function bitrate(sender) {
    var n = Object.keys(S.pcs).length, max = n <= 3 ? 2500000 : n <= 8 ? 1400000 : 800000;
    var prm = sender.getParameters(); if (!prm.encodings || !prm.encodings.length) prm.encodings = [{}];
    prm.encodings[0].maxBitrate = max; prm.degradationPreference = "maintain-resolution";
    sender.setParameters(prm).catch(function () {});
  }
  function connect(id) {
    if (!S.stream) return;
    var pc = new RTCPeerConnection({ iceServers: S.ice }), entry = { pc: pc, ice: [] };
    S.pcs[id] = entry;
    pc.onicecandidate = function (e) { if (e.candidate) send(id, "ice", e.candidate.toJSON()); };
    var sender = pc.addTrack(S.stream.getVideoTracks()[0], S.stream);
    pc.onconnectionstatechange = function () {
      if (pc.connectionState === "connected") Object.keys(S.pcs).forEach(function (k) { var s = S.pcs[k].pc.getSenders()[0]; if (s) bitrate(s); });
      if (pc.connectionState === "failed" && S.pcs[id] === entry) { closePc(id); setTimeout(function () { if (S.on && !S.pcs[id]) connect(id); }, 1500); }
    };
    pc.createOffer().then(function (o) { return pc.setLocalDescription(o); })
      .then(function () { send(id, "offer", { type: "offer", sdp: pc.localDescription.sdp }); bitrate(sender); })
      .catch(function () {});
  }
  function closePc(id) { var e = S.pcs[id]; if (!e) return; try { e.pc.close(); } catch (x) { /* closed */ } delete S.pcs[id]; }
})();
