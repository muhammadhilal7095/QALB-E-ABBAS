/* /live-screen?d=ID — viewer for the live TradingView screen (destination player, also embedded on
   other websites). Same connection as the /stock-exchange viewer: video comes straight from the
   sharing browser (WebRTC); /api/screen.php only passes the connection messages. */
(function () {
  "use strict";
  var box = document.querySelector("[data-sv]"); if (!box || !window.fetch) return;
  var API = "/api/screen.php", KEY = "qaClubAccess", DEST = box.getAttribute("data-dest"), OPEN = box.getAttribute("data-access") === "everyone";
  var noop = function () {}, q = function (s) { return document.querySelector(s); };
  var video = q("[data-sv-video]"), msg = q("[data-sv-msg]"), form = q("[data-sv-signin]"), paused = q("[data-sv-paused]"), bar = q("[data-sv-bar]"), state = q("[data-sv-state]");
  var S = { id: null, secret: null, since: 0, ice: [], host: null, pc: null, pend: [], tries: 0, wait: 0 };
  function post(o) {
    return fetch(API, { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify(o) })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }); });
  }
  function auth(o) { o.id = S.id; o.secret = S.secret; return o; }
  function send(type, data) { return post(auth({ action: "send", to: S.host, type: type, data: data })); }
  function say(t) { msg.textContent = t || ""; msg.hidden = !t; }
  function token() { try { return localStorage.getItem(KEY) || S.memberToken || ""; } catch (e) { return S.memberToken || ""; } }
  function live(on) { bar.classList.toggle("live", on); state.textContent = on ? "LIVE" : "OFFLINE"; }
  function setPaused(p) { paused.hidden = !p; }
  // Screen off: show TradingView's official live chart (public widget) so the page is never empty.
  var fb = q("[data-sv-fallback]"), CHART = box.getAttribute("data-chart") || "OANDA:XAUUSD";
  function fallback(on) {
    if (!on) { if (!fb.hidden) { fb.hidden = true; q("[data-sv-chart]").innerHTML = ""; } return; }
    if (!fb.hidden) return;
    fb.hidden = false; say(""); form.hidden = true;
    var c = q("[data-sv-chart]");
    c.innerHTML = '<div class="tradingview-widget-container"><div class="tradingview-widget-container__widget"></div></div>';
    var sc = document.createElement("script");
    sc.src = "https://s3.tradingview.com/external-embedding/embed-widget-advanced-chart.js"; sc.async = true;
    sc.textContent = JSON.stringify({ autosize: true, symbol: CHART, interval: "15", timezone: "Etc/UTC", theme: "dark", style: "1", locale: "en", backgroundColor: "rgba(5, 8, 15, 1)",
      hide_side_toolbar: true, allow_symbol_change: true, save_image: false, calendar: false, support_host: "https://www.tradingview.com" });
    c.firstChild.appendChild(sc);
  }
  function closePc() { if (S.pc) { try { S.pc.close(); } catch (e) { /* closed */ } } S.pc = null; S.pend = []; }
  if (!DEST) return;

  // Not live yet: check every 20 s and start by itself when the screen comes on.
  function check() {
    if (S.id) return;
    fetch(API, { headers: { Accept: "application/json" }, cache: "no-store" }).then(function (r) { return r.json(); }).catch(function () { return null; }).then(function (j) {
      if (S.id) return;
      live(!!(j && j.live));
      if (j && j.live) return join();
      fallback(true);
      setTimeout(check, 5000);   // shows the screen within 5 seconds of going live
    });
  }
  function join() {
    form.hidden = true;
    if (!OPEN && !token()) { fallback(false); say(""); form.hidden = false; return; }
    if (!window.RTCPeerConnection) return say("Your browser can't show live video. Please use the latest Chrome, Edge, Safari or Firefox.");
    say("Connecting to the live screen…");
    post({ action: "join", dest: DEST, club: token() }).then(function (j) {
      if (!j.ok) {
        if (j.signin) { try { localStorage.removeItem(KEY); } catch (e) { /* private mode */ } say(""); form.hidden = false; return; }
        say(j.error || "The live screen isn't on right now."); setTimeout(check, 5000); return;
      }
      S.id = j.id; S.secret = j.secret; S.since = j.since; S.ice = j.ice || []; S.host = j.hostId; setPaused(!!j.paused); live(true); fallback(false);
      poll();
    }).catch(function () { say("Couldn't connect. Trying again…"); setTimeout(check, 10000); });
  }
  function gone() {
    S.id = null; closePc(); video.hidden = true; setPaused(false);
    if (S.tries++ < 8) { say("Reconnecting…"); setTimeout(check, 3000); } else { S.tries = 0; live(false); fallback(true); setTimeout(check, 20000); }
  }
  function poll() {
    var me = S.id; if (!me) return;
    post(auth({ action: "poll", since: S.since })).then(function (j) {
      if (S.id !== me) return;
      if (!j.ok) { if (j.gone) gone(); return; }
      S.since = j.next; setPaused(!!j.paused);
      if (!j.hostId) return gone();
      if (j.hostId !== S.host) { S.host = j.hostId; closePc(); }
      (j.msgs || []).forEach(handle);
    }).catch(noop).then(function () { if (S.id === me) setTimeout(poll, S.pc && S.pc.connectionState === "connected" ? 2500 : 350); });   // quick while connecting
  }
  function handle(m) {
    if (m.from !== S.host) return;
    if (m.type === "offer") {
      closePc();
      var pc = new RTCPeerConnection({ iceServers: S.ice }); S.pc = pc;
      pc.onicecandidate = function (e) { if (e.candidate) send("ice", e.candidate.toJSON()); };
      pc.ontrack = function (e) { /* lowest delay */ try { if ("jitterBufferTarget" in e.receiver) e.receiver.jitterBufferTarget = 0; else if ("playoutDelayHint" in e.receiver) e.receiver.playoutDelayHint = 0; } catch (x) { /* not supported */ } video.srcObject = e.streams && e.streams[0] ? e.streams[0] : new MediaStream([e.track]); video.hidden = false; say(""); var p = video.play(); if (p && p.catch) p.catch(noop); };
      pc.onconnectionstatechange = function () {
        if (S.pc !== pc) return;
        if (pc.connectionState === "connected") { S.tries = 0; say(""); }
        if (pc.connectionState === "failed") { say("Reconnecting…"); send("restart", null); }
      };
      pc.setRemoteDescription(m.data).then(function () { return pc.createAnswer(); }).then(function (a) { return pc.setLocalDescription(a); })
        .then(function () { send("answer", { type: "answer", sdp: pc.localDescription.sdp }); S.pend.splice(0).forEach(function (c) { pc.addIceCandidate(c).catch(noop); }); }).catch(noop);
    } else if (m.type === "ice") {
      if (S.pc && S.pc.remoteDescription) S.pc.addIceCandidate(m.data).catch(noop); else S.pend.push(m.data);
    }
  }

  form.addEventListener("submit", function (e) {
    e.preventDefault();
    var err = q("[data-sv-err]"), b = form.querySelector("button");
    err.hidden = true; b.disabled = true;
    fetch("/api/club-access.php", { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify({ memberId: form.memberId.value, email: form.email.value }) })
      .then(function (r) { return r.json(); })
      .then(function (j) { if (j && j.ok) { try { localStorage.setItem(KEY, j.token); } catch (x) { /* private mode */ } S.memberToken = j.token; join(); } else { err.textContent = (j && j.error) || "Sign in failed."; err.hidden = false; } })
      .catch(function () { err.textContent = "Sign in is not available right now."; err.hidden = false; })
      .then(function () { b.disabled = false; });
  });
  q("[data-sv-full]").addEventListener("click", function () {
    var el = document.documentElement;
    if (el.requestFullscreen) el.requestFullscreen().catch(noop); else if (video.webkitEnterFullscreen) video.webkitEnterFullscreen();
  });
  window.addEventListener("pagehide", function () {
    if (S.id && navigator.sendBeacon) navigator.sendBeacon(API, new Blob([JSON.stringify(auth({ action: "leave" }))], { type: "application/json" }));
  });
  check();
})();
