/* Admin → Live room → "Show my TradingView on the website".
   Shares one window (the admin's own logged-in TradingView) to signed-in club members on
   /stock-exchange. The video goes straight from this browser to each member (WebRTC);
   /api/screen.php only passes the connection messages. Nothing about the TradingView
   login is read or sent: it is a live picture of the window. */
(function () {
  "use strict";
  var box = document.querySelector("[data-ss]"); if (!box) return;
  var API = "/api/screen.php", TOKEN = box.getAttribute("data-ss-token");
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
    badge.textContent = S.on ? "Live" : "Off"; badge.className = "badge" + (S.on ? " badge--green" : "");
    if (S.on) say((n ? n + (n === 1 ? " member is" : " members are") + " watching" + (names.length ? ": " + names.slice(0, 8).join(", ") + (names.length > 8 ? " …" : "") : "") : "You're live. Waiting for members to open /stock-exchange…") + " Keep this page open.");
  }

  $("[data-ss-tv]").addEventListener("click", function () {
    window.open("https://www.tradingview.com/chart/", "qa-tradingview", "noopener,popup,width=1400,height=900");
  });

  startBtn.addEventListener("click", function () {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia || !window.RTCPeerConnection) { say("This browser can't share the screen. Please use Chrome or Edge on a computer."); return; }
    startBtn.disabled = true;
    navigator.mediaDevices.getDisplayMedia({ video: { frameRate: { ideal: 15, max: 20 }, width: { max: 1920 }, height: { max: 1080 } }, audio: false, selfBrowserSurface: "exclude", surfaceSwitching: "include" })
      .then(function (stream) {
        var track = stream.getVideoTracks()[0];
        if ("contentHint" in track) track.contentHint = "detail";   // sharp text and candles
        track.addEventListener("ended", stop);
        S.stream = stream; video.srcObject = stream; video.hidden = false;
        say("Connecting…");
        return post({ action: "join", host: TOKEN }).then(function (j) {
          if (!j.ok) throw new Error(j.error || "Couldn't start. Please reload this page and try again.");
          S.id = j.id; S.secret = j.secret; S.since = j.since; S.ice = j.ice || []; S.on = true;
          startBtn.hidden = true; stopBtn.hidden = false; show(); poll();
          window.addEventListener("pagehide", beacon);
        });
      })
      .catch(function (e) {
        if (S.stream) S.stream.getTracks().forEach(function (t) { t.stop(); });
        S.stream = null; video.hidden = true;
        say(e && e.name === "NotAllowedError" ? "Sharing was cancelled. Press Start again and choose the TradingView window." : (e && e.message) || "Couldn't start sharing.");
      })
      .then(function () { startBtn.disabled = false; });
  });
  stopBtn.addEventListener("click", stop);

  function beacon() { if (S.on && navigator.sendBeacon) navigator.sendBeacon(API, new Blob([JSON.stringify(auth({ action: "stop" }))], { type: "application/json" })); }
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
  }

  function poll() {
    if (!S.on) return;
    post(auth({ action: "poll", since: S.since })).then(function (j) {
      if (!S.on) return;
      if (!j.ok) { if (j.gone) { say("Another admin page took over the live screen, or the connection dropped. Press Start again."); S.on = true; stop(); } return; }
      S.since = j.next;
      var want = {};
      (j.viewers || []).forEach(function (v) { want[v.id] = 1; S.names[v.id] = v.name; if (!S.pcs[v.id]) connect(v.id); });
      Object.keys(S.pcs).forEach(function (id) { if (!want[id]) closePc(id); });
      (j.msgs || []).forEach(handle);
      show();
    }).catch(function () {}).then(function () { if (S.on) setTimeout(poll, 1200); });
  }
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
