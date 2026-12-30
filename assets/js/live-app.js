/* ==========================================================================
   Qalb-E-Abbas Live — own video room (live.html)
   Video and audio go directly between browsers (WebRTC). /api/room.php only
   passes the connection messages, chat, reactions and host commands.

   Modes (Admin → Members → Live room):
     show    — the host and invited speakers are on camera; everyone else watches,
               chats, reacts and can raise a hand to be invited to speak.
     meeting — everyone can use camera and microphone (best for up to ~8 people).
   Who connects to whom: every pair where at least one person is a speaker
   (in meeting mode: everyone). The person with the smaller id makes the offer.
   ========================================================================== */
(function () {
  "use strict";
  var app = document.getElementById("lv");
  if (!app) return;
  var API = "/api/room.php";
  var q = new URLSearchParams(location.search);
  var hostToken = q.get("host") || "";
  var modToken = hostToken ? "" : (q.get("mod") || "");   // moderator link from Admin → Live room → Moderators
  var savedMod = "";   // a moderator who joined with their email + code before: this browser keeps their key
  try { savedMod = hostToken || modToken ? "" : localStorage.getItem("qa-live-mod") || ""; } catch (x) { /* private mode */ }
  var asGuest = false;
  var $ = function (s, r) { return (r || app).querySelector(s); };
  var esc = function (t) { return String(t == null ? "" : t).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; }); };
  var REDUCED = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  // ---------- icons ----------
  var P = {
    mic: '<path d="M12 3a3 3 0 0 0-3 3v6a3 3 0 0 0 6 0V6a3 3 0 0 0-3-3z"/><path d="M19 11a7 7 0 0 1-14 0"/><path d="M12 18v3"/>',
    micOff: '<path d="M3 3l18 18"/><path d="M9 9v3a3 3 0 0 0 5.1 2.1"/><path d="M15 9.3V6a3 3 0 0 0-5.7-1.3"/><path d="M19 11a7 7 0 0 1-1.2 3.9M5 11a7 7 0 0 0 10.6 6"/><path d="M12 18v3"/>',
    cam: '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="M16 10l5-3v10l-5-3"/>',
    camOff: '<path d="M3 3l18 18"/><path d="M16 16H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h1M10 6h4a2 2 0 0 1 2 2v3l5-3v9"/>',
    screen: '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/><path d="M12 7v6M9.5 9.5L12 7l2.5 2.5"/>',
    hand: '<path d="M8 13V5.5a1.5 1.5 0 0 1 3 0V12M11 5V3.5a1.5 1.5 0 0 1 3 0V12M14 5.5a1.5 1.5 0 0 1 3 0V12M17 8.5a1.5 1.5 0 0 1 3 0V15a7 7 0 0 1-7 7h-1a7 7 0 0 1-5.6-2.8L3.3 16a1.5 1.5 0 0 1 2.3-1.9L8 16"/>',
    smile: '<circle cx="12" cy="12" r="9"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><path d="M9 9h.01M15 9h.01"/>',
    chat: '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.4A8 8 0 1 1 21 12z"/>',
    users: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6.5 6.5 0 0 1 3.5 6"/>',
    rec: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="4" fill="currentColor"/>',
    vol: '<path d="M4 9v6h4l5 4V5L8 9z"/><path d="M16.5 8.5a5 5 0 0 1 0 7M19 6a8.5 8.5 0 0 1 0 12"/>',
    full: '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
    leave: '<path d="M3 13c3-3 6-4 9-4s6 1 9 4l-2.5 2.5-3-1.5v-2.5a10 10 0 0 0-7 0V14l-3 1.5z"/>',
    send: '<path d="M4 12l16-8-6 16-2-7z"/>',
    pin: '<path d="M12 17v5M8 3h8l-1 6 3 4H6l3-4z"/>'
  };
  function ic(n) { return '<svg class="lv-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + P[n] + "</svg>"; }
  function tool(btn, icon, label, on) { btn.innerHTML = ic(icon) + "<span>" + label + "</span>"; btn.setAttribute("aria-label", label); if (on != null) btn.setAttribute("aria-pressed", on ? "true" : "false"); }

  // ---------- state ----------
  var S = {
    me: null, secret: null, since: 0, mode: "show", host: false, speaker: false, ice: [], title: "",
    peers: {},        // id → { pc, stream, tx:{audio,video}, ice:[], initiator, el, analyser }
    info: {},         // id → public info from the server
    local: null, screen: null, mic: true, cam: true, share: false, hand: false,
    joinedAt: 0, pinned: null, side: null, unread: 0, timer: null, locked: false, done: false, rec: null
  };

  // ---------- server ----------
  var OFFLINE = "The live room server isn't reachable right now. Please try again in a minute.";
  function post(o) {
    return fetch(API, { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify(o) })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: OFFLINE }; }); });
  }
  function auth(o) { o.id = S.me; o.secret = S.secret; return o; }
  function send(to, type, data) { return post(auth({ action: "send", to: to, type: type, data: data })); }
  function pushState() { return post(auth({ action: "state", hand: S.hand, mic: S.speaker && S.mic, cam: S.speaker && S.cam && !!camTrack(), share: S.share })); }
  function hostOp(op, target) { return post(auth({ action: "host", op: op, target: target || "" })).then(function (j) { if (!j.ok) toast(j.error || "Couldn't do that."); }); }

  // ---------- local media ----------
  var preview = $("[data-lv-preview]");
  function micTrack() { return S.local && S.local.getAudioTracks()[0] || null; }
  function camTrack() { return S.local && S.local.getVideoTracks()[0] || null; }
  function getMedia(audioId, videoId) {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) return Promise.reject(new Error("unsupported"));
    // Voice: echo cancelling, noise removal and automatic level (so a voice a little away from the mic isn't faint), mono 48 kHz.
    var voice = { echoCancellation: true, noiseSuppression: true, autoGainControl: true, channelCount: { ideal: 1 }, sampleRate: { ideal: 48000 } };
    if (audioId) voice.deviceId = { exact: audioId };
    // Voice-only room: no camera for anyone (the host shows the laptop screen instead).
    return navigator.mediaDevices.getUserMedia({ audio: voice });
  }
  function setLocal(stream) {
    if (S.local) S.local.getTracks().forEach(function (t) { if (stream.getTracks().indexOf(t) < 0) t.stop(); });
    S.local = stream;
    var a = micTrack(); if (a) a.enabled = S.mic;
    watchMic(); watchLocal();
    preview.srcObject = stream;
    refreshPreview();
    applyAll();
    renderLocal();
  }
  // Headphones plugged in or out, a USB mic pulled, Bluetooth dropped: the microphone track ends.
  // Pick up the microphone again by itself and send it to everyone, so the voice doesn't silently stop.
  var micFixing = false;
  function watchMic() {
    var a = micTrack(); if (!a || a.qaWatched) return;
    a.qaWatched = true;
    a.addEventListener("ended", recoverMic);
  }
  function recoverMic() {
    if (micFixing || S.done) return;
    var a = micTrack(); if (a && a.readyState === "live") return;
    micFixing = true;
    var v = camTrack(), cam = v && v.readyState === "live" ? v.getSettings().deviceId : null;
    getMedia(null, cam).then(function (st) {
      setLocal(st); var m = micTrack(); if (m) { m.enabled = S.mic; toast("Microphone reconnected."); } else toast("No microphone found. Check that it is plugged in.");
    }).catch(function () { toast("The microphone stopped. Check it is plugged in and allowed in the browser."); })
      .then(function () { micFixing = false; });
  }
  if (navigator.mediaDevices && navigator.mediaDevices.addEventListener) navigator.mediaDevices.addEventListener("devicechange", function () { if (S.local) setTimeout(recoverMic, 500); });
  function refreshPreview() {
    var hasCam = !!camTrack();
    $("[data-lv-preoff]").hidden = hasCam && S.cam;
    $("[data-lv-preoff] span").textContent = "Voice only";
    var v = camTrack(); if (v) v.enabled = S.cam;
    tool($("[data-lv-pmic]"), S.mic ? "mic" : "micOff", S.mic ? "Mute" : "Unmute", S.mic);
    tool($("[data-lv-pcam]"), S.cam ? "cam" : "camOff", S.cam ? "Stop video" : "Start video", S.cam);
  }
  function listDevices() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return;
    navigator.mediaDevices.enumerateDevices().then(function (list) {
      var cams = list.filter(function (d) { return d.kind === "videoinput"; }), mics = list.filter(function (d) { return d.kind === "audioinput"; });
      var fill = function (sel, arr, cur) { sel.innerHTML = arr.map(function (d, i) { return '<option value="' + esc(d.deviceId) + '"' + (d.deviceId === cur ? " selected" : "") + ">" + esc(d.label || "Device " + (i + 1)) + "</option>"; }).join(""); };
      var vt = camTrack(), at = micTrack();
      fill($("[data-lv-camsel]"), cams, vt && vt.getSettings().deviceId);
      fill($("[data-lv-micsel]"), mics, at && at.getSettings().deviceId);
      $("[data-lv-devices]").hidden = !(cams.length || mics.length);
    }).catch(function () {});
  }
  function startPreview() {
    var hint = $("[data-lv-mediahint]");
    getMedia().then(function (st) { setLocal(st); listDevices(); hint.hidden = true; })
      .catch(function () {
        hint.textContent = "We couldn't use your microphone. You can still join to watch, listen and chat. To speak, allow the microphone in your browser settings, then reload.";
        hint.hidden = false; S.mic = false; S.cam = false; refreshPreview();
      });
  }

  // ---------- pre-join ----------
  var pre = $("[data-lv-pre]"), call = $("[data-lv-call]"), form = $("[data-lv-join]"), err = $(".lv-pre__err"), go = $("[data-lv-go]");
  var roomMode = "show";
  fetch("/api/live.php", { headers: { Accept: "application/json" } }).then(function (r) { return r.ok ? r.json() : null; }).catch(function () { return null; }).then(function (j) {
    if (!j) { $("[data-lv-state]").textContent = hostToken ? "Host mode" : modToken ? "Moderator" : "Live room"; return; }
    roomMode = j.mode || "show";
    if (j.title) { $("[data-lv-title]").textContent = j.title; document.title = j.title + " | Qalb-E-Abbas Live"; }
    var st = $("[data-lv-state]"), when = $("[data-lv-when]");
    app.classList.toggle("is-live", !!j.live);
    if (j.live) { st.textContent = "We're live now"; when.textContent = j.inRoom ? j.inRoom + " in the room" : ""; }
    else if (j.next) { var d = new Date(j.next * 1000); st.textContent = "Next live session"; when.textContent = d.toLocaleDateString("en-GB", { weekday: "long", day: "numeric", month: "short" }) + ", " + d.toLocaleTimeString("en-GB", { hour: "2-digit", minute: "2-digit" }); }
    else { st.textContent = j.inRoom ? "Room open" : "Room open, waiting for the host"; when.textContent = j.inRoom ? j.inRoom + " in the room" : ""; }
    if (hostToken) { st.textContent = "Host mode"; when.textContent = j.inRoom ? j.inRoom + " in the room" : ""; $("[data-lv-lead]").textContent = "You're joining as the host: you can share your screen, mute people, invite viewers to speak, lock the room, record and end the session."; }
    else if (modToken) { st.textContent = "Moderator"; when.textContent = j.inRoom ? j.inRoom + " in the room" : ""; $("[data-lv-lead]").textContent = "You're joining as a moderator: open People in the room to let waiting guests in and to invite viewers to speak."; }
    else if (roomMode === "show") {
      $("[data-lv-lead]").textContent = "You'll join as a viewer: watch the host's screen, listen, chat, react and raise your hand to ask to speak. If the host invites you, you can talk (voice only, no camera).";
    }
  }).catch(function () {});
  if (hostToken) { $("[data-lv-state]").textContent = "Host mode"; app.classList.add("is-host"); }
  // voice-only room: no camera button or camera choice before joining
  $("[data-lv-pcam]").hidden = true;
  var camLabel = $("[data-lv-camsel]").closest("label"); if (camLabel) camLabel.hidden = true;
  try { var saved = localStorage.getItem("qa-live-name"); if (saved) form.name.value = saved; var savedE = localStorage.getItem("qa-live-email"); if (savedE) form.email.value = savedE; } catch (x) { /* private mode */ }
  if (hostToken || modToken) Array.prototype.forEach.call(document.querySelectorAll("[data-lv-guest]"), function (x) { x.hidden = true; });
  // Guests: their own full name (not "iPhone", "Samsung", "User"…) and an email address. The server checks this too.
  var BAD = /^(iphone|ipad|ipod|android|samsung|galaxy|redmi|xiaomi|poco|oppo|vivo|huawei|honor|realme|infinix|tecno|itel|nokia|motorola|moto|pixel|oneplus|sony|xperia|lg|htc|lenovo|dell|hp|asus|acer|macbook|mac|imac|windows|chromebook|phone|mobile|smartphone|tablet|laptop|desktop|pc|computer|device|user|guest|admin|host|test|owner|unknown|anonymous|name|myname|viewer|nobody|someone|abc|xyz|asdf|qwerty)$/i;
  function nameError(n) {
    if (n.length < 4) return "Please enter your full name (first and last name).";
    if (/\d/.test(n)) return "Please enter your own name, without numbers.";
    if (/[!-&(-,\/:-@\[-`{-~_]/.test(n)) return "Please use letters only in your name.";   // ASCII symbols; the server does the full check
    var w = n.split(/\s+/).filter(function (x) { return x.replace(/[.'-]/g, "").length >= 2; });
    if (w.length < 2) return "Please enter your first and last name, e.g. Ali Khan.";
    if (n.split(/\s+/).some(function (x) { return BAD.test(x.replace(/^[.'-]+|[.'-]+$/g, "")); })) return "Please enter your own name, not the name of your phone or computer.";
    return "";
  }
  var okMsg = $(".lv-pre__ok");
  function fail(msg, field) { okMsg.hidden = true; err.textContent = msg; err.hidden = false; if (field && form[field]) form[field].focus(); }
  // Subscribe: "We're live now" emails (api/live-alerts.php). Clicking the button is the visitor's own choice to get them.
  var subBtn = $("[data-lv-sub]");
  if (subBtn) subBtn.addEventListener("click", function () {
    var name = String(form.name.value || "").trim().replace(/\s+/g, " "), email = String(form.email.value || "").trim();
    err.hidden = true; okMsg.hidden = true;
    var ne = nameError(name); if (ne) { fail(ne, "name"); return; }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) { fail("Please enter your email address.", "email"); return; }
    subBtn.disabled = true;
    fetch("/api/live-alerts.php", { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify({ name: name, email: email }) })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j.ok) { fail(j.error || "Sorry, that didn't work. Please try again.", j.field); return; }
        try { localStorage.setItem("qa-live-name", name); localStorage.setItem("qa-live-email", email); } catch (x) { /* private mode */ }
        okMsg.textContent = "✓ " + j.message; okMsg.hidden = false;
      })
      .catch(function () { fail("Sorry, we couldn't connect. Please check your internet and try again."); })
      .then(function () { subBtn.disabled = false; });
  });
  startPreview();
  $("[data-lv-pmic]").addEventListener("click", function () { S.mic = !S.mic; var a = micTrack(); if (a) a.enabled = S.mic; refreshPreview(); });
  $("[data-lv-pcam]").addEventListener("click", function () { S.cam = !S.cam; refreshPreview(); });
  $("[data-lv-camsel]").addEventListener("change", function (e) { var a = micTrack(); getMedia(a && a.getSettings().deviceId, e.target.value).then(setLocal).catch(function () {}); });
  $("[data-lv-micsel]").addEventListener("change", function (e) { var v = camTrack(); getMedia(e.target.value, v && v.getSettings().deviceId).then(setLocal).catch(function () {}); });

  form.addEventListener("submit", function (e) {
    e.preventDefault();
    var name = String(form.name.value || "").trim().replace(/\s+/g, " "), email = String(form.email.value || "").trim();
    err.hidden = true;
    if (name.length < 2) { fail("Please enter your name to join.", "name"); return; }
    if (!hostToken && !modToken) {
      var ne = nameError(name); if (ne) { fail(ne, "name"); return; }
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) { fail("Please enter your email address.", "email"); return; }
    }
    if (!window.RTCPeerConnection) { err.textContent = "Your browser doesn't support live video. Please use the latest Chrome, Edge, Safari or Firefox."; err.hidden = false; return; }
    try { localStorage.setItem("qa-live-name", name); if (email) localStorage.setItem("qa-live-email", email); } catch (x) { /* private mode */ }
    go.disabled = true; go.classList.add("is-loading");
    var codeBox = $("[data-lv-code]"), code = String(form.code.value || "").trim();
    var useSaved = !modToken && !hostToken && savedMod && !asGuest;
    post({ action: "join", name: name, email: email, host: hostToken, mod: modToken || (useSaved ? savedMod : ""), modCode: codeBox.hidden ? "" : code, asGuest: asGuest }).then(function (j) {
      go.disabled = false; go.classList.remove("is-loading");
      if (!j.ok && useSaved && !j.needCode && /moderator link/.test(j.error || "")) {   // the admin made a new link or removed them: forget it and join normally
        savedMod = ""; try { localStorage.removeItem("qa-live-mod"); } catch (x) { /* private mode */ }
        form.requestSubmit ? form.requestSubmit() : go.click(); return;
      }
      if (j.needCode) {
        codeBox.hidden = false;
        if (j.sent) { form.code.value = ""; err.hidden = true; okMsg.textContent = "✓ " + j.error; okMsg.hidden = false; form.code.focus(); }
        else fail(j.error, "code");
        return;
      }
      if (!j.ok) { fail(j.error || "Sorry, we couldn't open the room. Please try again.", j.field); return; }
      if (j.mod && j.modKey) { try { localStorage.setItem("qa-live-mod", j.modKey); } catch (x) { /* private mode */ } }
      if (j.waiting) { startWaiting(j); return; }
      joined(j);
    }).catch(function () { go.disabled = false; go.classList.remove("is-loading"); err.textContent = "Sorry, we couldn't connect. Please check your internet and try again."; err.hidden = false; });
  });
  function joined(j) {
    S.me = j.id; S.secret = j.secret; S.host = j.host; S.mod = !!j.mod; S.speaker = j.speaker; S.mode = j.mode; S.ice = j.ice || []; S.since = j.since; S.title = j.title;
    S.joinedAt = Date.now(); S.locked = j.locked; S.sfuMode = !!j.sfu && !!window.RTCPeerConnection; S.yt = j.yt || ""; S.waiting = j.queue || [];
    enterCall(j);
  }

  // ---------- waiting room: the host or a moderator lets the guest in ----------
  var waitBox = $("[data-lv-wait]"), waitT = null;
  function waitShow(on) { waitBox.hidden = !on; form.querySelector(".lv-pre__btns").hidden = on; form.name.disabled = on; form.email.disabled = on; }
  function startWaiting(j) {
    var W = { id: j.id, secret: j.secret, misses: 0 };
    err.hidden = true; okMsg.hidden = true;
    $("[data-lv-waittext]").textContent = "The host or a moderator will let you in soon. Please keep this page open.";
    waitShow(true);
    function ask() {
      post({ action: "wait", id: W.id, secret: W.secret }).then(function (r) {
        if (waitBox.hidden) return;   // cancelled
        if (r.ok && r.waiting) { if (r.full) $("[data-lv-waittext]").textContent = "You've been let in, but the room is full right now. You'll join as soon as there is space."; waitT = setTimeout(ask, 2000); return; }
        if (r.ok && r.id) { waitShow(false); joined(r); return; }
        waitShow(false);
        fail(r.denied ? "Sorry, the host didn't let you in this time." : r.ended ? "The session has ended. Thanks for your interest!" : r.error || "Sorry, something went wrong. Please try again.");
      }).catch(function () { if (!waitBox.hidden) { W.misses++; waitT = setTimeout(ask, Math.min(10000, 2000 * W.misses)); } });
    }
    waitT = setTimeout(ask, 1500);
  }
  $("[data-lv-asguest]").addEventListener("click", function () { asGuest = true; $("[data-lv-code]").hidden = true; err.hidden = true; go.click(); });
  $("[data-lv-waitcancel]").addEventListener("click", function () { clearTimeout(waitT); waitShow(false); });

  function enterCall(j) {
    pre.hidden = true; call.hidden = false; document.body.classList.add("lv-incall");
    if (actx && actx.state === "suspended") actx.resume().catch(function () {});   // joining was a click: sound may start now
    $("[data-lv-ctitle]").textContent = S.title || "Qalb-E-Abbas Live";
    if (!S.speaker || S.mod) { S.mic = false; S.cam = false; var a = micTrack(); if (a) a.enabled = false; }   // moderators start muted; they unmute with the mic button
    $("[data-lv-rec]").hidden = !S.host;
    (j.chat || []).forEach(function (m) { addChat(m.name, m.data, m.at * 1000, false); });
    var chatIn = $("[data-lv-chatform] input");
    if (chatIn) chatIn.placeholder = S.host ? "Message everyone" : S.mod ? "Message the host and moderators" : "Message the host";
    if (S.mod) sysLine("You are a moderator: you see the guests' chat messages. Your own messages are seen by the host and the other moderators.");
    else if (!S.host) sysLine("Your chat messages are seen by the host and the room's moderators only.");
    if (S.yt) addYt();
    if (S.sfuMode) sfuStart();
    sync(j.peers || []);
    renderTools(); renderLocal(); pushState();
    S.timer = setInterval(tick, 1000);
    poll();
    window.addEventListener("pagehide", beaconLeave);
    if (S.host) toast("You are the host. Use earphones or a headset: without them, when a viewer speaks, one of you cuts the other out.");
    else if (S.mod) toast("You are a moderator: press the microphone to talk. Open People to let guests in and invite them to speak.");
    else if (!S.speaker) toast("You joined as a viewer. Raise your hand to ask to speak.");
  }
  function tick() {
    var s = Math.floor((Date.now() - S.joinedAt) / 1000), h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = s % 60;
    $("[data-lv-timer]").textContent = (h ? h + ":" : "") + (m < 10 ? "0" : "") + m + ":" + (x < 10 ? "0" : "") + x;
  }

  // ---------- polling ----------
  function busy() {
    if (S.sfuMode) return !SF.pc || SF.pc.connectionState !== "connected" || SF.waiting > 0;
    for (var id in S.peers) { var pc = S.peers[id].pc; if (pc && pc.connectionState !== "connected") return true; } return false;
  }
  function poll() {
    if (!S.me || S.done) return;
    post(auth({ action: "poll", since: S.since })).then(function (j) {
      if (!j.ok) { if (j.gone) return finish(j.ended ? "ended" : j.kicked ? "kicked" : "gone"); return; }
      S.since = j.next; S.mode = j.mode || S.mode;
      if (j.locked !== S.locked) { S.locked = j.locked; renderPeople(); }
      if (S.host || S.mod) setWaiting(j.queue || []);
      $("[data-lv-lock]").hidden = !S.locked;
      sync(j.peers);
      (j.msgs || []).forEach(handle);
    }).catch(function () { /* try again */ }).then(function () {
      // Quick while someone is connecting; with the SFU, viewers only need the people list, so they ask less often (keeps the server light with 100+ people).
      if (!S.done) setTimeout(poll, busy() ? 300 : document.hidden ? 2500 : (S.sfuMode || S.yt) && !S.speaker ? 2000 : S.host ? 400 : 1100);
    });
  }

  // ---------- who connects to whom ----------
  function need(p) { if (S.yt) return !!(S.speaker && p.speaker); return S.mode === "meeting" || S.speaker || p.speaker; }
  // Who starts a connection: the person who joined later, straight away (they already have the room list from
  // joining, so nobody waits for the other side's next check). If the other side hasn't started within 5 s
  // (e.g. an older page still open), start anyway.
  var firstSeen = {};
  function starter(id) {
    var p = S.info[id];
    if (!firstSeen[id]) firstSeen[id] = Date.now();
    if (Date.now() - firstSeen[id] > 5000) return true;
    if (!p || S.myJoined == null || p.joined == null || p.joined === S.myJoined) return S.me < id;
    return S.myJoined > p.joined;
  }
  function sync(list) {
    var seen = {};
    list.forEach(function (p) { if (p.id === S.me) S.myJoined = p.joined; });
    list.forEach(function (p) {
      seen[p.id] = 1;
      if (p.id === S.me) {
        // the host may have changed my role
        if (p.speaker !== S.speaker) setSpeaker(p.speaker, true);
        S.hand = p.hand; renderTools();
        return;
      }
      var old = S.info[p.id];
      S.info[p.id] = p;
      var peer = S.peers[p.id];
      if (S.sfuMode) sfuWant(p);
      else if (need(p)) { if (!peer && starter(p.id)) connect(p.id, true); }
      else if (peer) closePeer(p.id);
      if (!old || old.cam !== p.cam || old.share !== p.share || old.mic !== p.mic || old.hand !== p.hand || old.speaker !== p.speaker) updateTile(p.id);
    });
    Object.keys(S.info).forEach(function (id) { if (!seen[id]) { closePeer(id); removeTile(id); delete S.info[id]; } });
    if (S.host && S.speaker) { var talk = othersTalk(); if (talk !== S.othersTalk) { S.othersTalk = talk; applyAll(); } }   // a viewer was invited or made a viewer again: switch the host's voice boost
    if (S.sfuMode) sfuPullNow();
    $("[data-lv-count]").textContent = (list.length) + (list.length === 1 ? " person" : " people");
    $("[data-lv-pcount]").textContent = "(" + list.length + ")";
    renderPeople(); layout();
  }

  // ---------- WebRTC ----------
  // No camera video in this room: the only picture is the host's shared screen.
  function outVideo() { if (!S.speaker || !S.host) return null; return S.share && S.screen ? S.screen.getVideoTracks()[0] || null : null; }
  // Only the host's voice is boosted, and only while nobody else can talk. As soon as a viewer is invited to speak
  // (or in a meeting), both sides send their voice as it is and hear each other at the same normal level: the boosted
  // host voice came out of the viewer's loudspeaker so loud that the viewer's echo cancelling cut the viewer's own
  // voice whenever the host spoke (one side clear, the other cut, then the other way round). Listen-only viewers still
  // hear the host louder through their own 2x playback.
  function othersTalk() { for (var id in S.info) if (id !== S.me && S.info[id].speaker) return true; return false; }
  function outAudio() { if (!S.speaker) return null; return S.host && !othersTalk() ? boosted(micTrack()) : micTrack(); }
  // Voice boost: the voice is made louder before it is sent (gain), and a compressor keeps loud words from
  // distorting, so every viewer hears the host clearly without turning their own volume up. Mute still works
  // (a muted microphone gives silence). Until the browser's sound engine runs, the plain microphone is sent.
  var VB = { raw: null, src: null, gain: null, out: null, waiting: false };
  function boosted(raw) {
    if (!raw) return null;
    try {
      actx = actx || new (window.AudioContext || window.webkitAudioContext)();
      if (actx.state !== "running") { VB.waiting = true; actx.resume().catch(function () {}); return raw; }
      if (!VB.out) {
        VB.gain = actx.createGain(); VB.gain.gain.value = 2.2;
        var c = actx.createDynamicsCompressor();
        c.threshold.value = -22; c.knee.value = 8; c.ratio.value = 10; c.attack.value = 0.004; c.release.value = 0.2;
        var d = actx.createMediaStreamDestination();
        VB.gain.connect(c); c.connect(d); VB.out = d.stream.getAudioTracks()[0];
      }
      if (VB.raw !== raw) {
        if (VB.src) { try { VB.src.disconnect(); } catch (x) { /* gone */ } }
        VB.src = actx.createMediaStreamSource(new MediaStream([raw])); VB.src.connect(VB.gain); VB.raw = raw;
      }
      VB.waiting = false;
      return VB.out;
    } catch (x) { return raw; }
  }
  function apply(peer) {
    if (peer.tx.audio) peer.tx.audio.sender.replaceTrack(outAudio()).catch(function () {});
    if (peer.tx.video) peer.tx.video.sender.replaceTrack(outVideo()).catch(function () {});
  }
  function applyAll() { if (RS && RS.on && RS.node) relayMic(); if (S.sfuMode) return sfuApply(); for (var id in S.peers) apply(S.peers[id]); }
  function bitrate(peer) {
    var t = peer.tx.video; if (!t || !t.sender.getParameters) return;
    // Every viewer gets their own copy from this computer, so the more people, the less each copy may use.
    var n = Object.keys(S.peers).length;
    var max = S.share ? (n > 10 ? 500000 : n > 4 ? 900000 : 2000000) : (n > 10 ? 350000 : n > 4 ? 600000 : 1200000);
    // Slow or weak internet on that person's side (or ours): their copy of the screen is sent smaller (Full HD → 720p →
    // 540p), with fewer pictures a second and fewer bits, so it keeps moving and the voice keeps its room. Text stays
    // readable at 720p; at 540p it is still clear enough to follow a chart.
    var fps = S.share ? 12 : 30, scale = 1, lvl = Math.max(peer.poor || 0, peer.vq || 0);
    if (lvl === 1) { max = Math.min(max, 400000); fps = Math.min(fps, 6); scale = 1.5; }
    if (lvl === 2) { max = Math.min(max, 160000); fps = Math.min(fps, 3); scale = 2; }
    peer.vcap = max;
    var p = t.sender.getParameters(); if (!p.encodings || !p.encodings.length) p.encodings = [{}];
    p.encodings[0].maxBitrate = max;
    p.encodings[0].maxFramerate = fps;
    p.encodings[0].scaleResolutionDownBy = S.share ? scale : 1;
    // Screen: keep text and charts sharp and lower the frame rate instead; camera: keep it smooth.
    p.degradationPreference = S.share ? "maintain-resolution" : "balanced";
    t.sender.setParameters(p).catch(function () {   // older browsers: without the preference
      var q2 = t.sender.getParameters(); if (!q2.encodings || !q2.encodings.length) q2.encodings = [{}];
      q2.encodings[0].maxBitrate = max; q2.encodings[0].maxFramerate = fps; q2.encodings[0].scaleResolutionDownBy = S.share ? scale : 1;
      t.sender.setParameters(q2).catch(function () {});
    });
  }
  // Clearer voice: Opus at up to 64 kb/s (the default is about 32), forward error correction so a lost packet
  // doesn't cut the voice, no silence skipping (it made voices sound far away and choppy).
  function tune(desc) {
    var sdp = desc.sdp, m = sdp.match(/a=rtpmap:(\d+) opus\/48000/i); if (!m) return desc;
    var pt = m[1], want = { maxaveragebitrate: "64000", useinbandfec: "1", usedtx: "0", stereo: "0", "sprop-stereo": "0" };
    var re = new RegExp("a=fmtp:" + pt + " ([^\\r\\n]*)");
    if (re.test(sdp)) sdp = sdp.replace(re, function (all, params) {
      var kv = {}; params.split(";").forEach(function (x) { var i = x.indexOf("="); if (i > 0) kv[x.slice(0, i).trim()] = x.slice(i + 1).trim(); });
      for (var k in want) kv[k] = want[k];
      return "a=fmtp:" + pt + " " + Object.keys(kv).map(function (k) { return k + "=" + kv[k]; }).join(";");
    });
    else sdp = sdp.replace("a=rtpmap:" + pt + " opus/48000/2", "a=rtpmap:" + pt + " opus/48000/2\r\na=fmtp:" + pt + " maxaveragebitrate=64000;useinbandfec=1;usedtx=0;stereo=0");
    return { type: desc.type, sdp: sdp };
  }
  // The voice goes first when the internet is busy; video gives way.
  function voiceFirst(peer) {
    var t = peer.tx.audio; if (!t || !t.sender.getParameters) return;
    var p = t.sender.getParameters(); if (!p.encodings || !p.encodings.length) p.encodings = [{}];
    p.encodings[0].maxBitrate = peer.poor ? 32000 : 64000; p.encodings[0].priority = "high"; p.encodings[0].networkPriority = "high";
    t.sender.setParameters(p).catch(function () {});
  }
  function makePeer(id, initiator) {
    var pc = new RTCPeerConnection({ iceServers: S.ice });
    var peer = { pc: pc, stream: new MediaStream(), tx: {}, ice: [], initiator: initiator };
    S.peers[id] = peer;
    // Stuck on "Connecting…": try again a different way after 10 s (up to 2 times); after 12 s the voice already comes
    // through the website (backup mode) while the direct connection keeps trying in the background.
    S.firstTry = S.firstTry || {}; S.retries = S.retries || {};
    if (!S.firstTry[id]) S.firstTry[id] = Date.now();
    peer.born = Date.now();
    peer.dog = setInterval(function () {
      if (S.peers[id] !== peer) return clearInterval(peer.dog);
      if (pc.connectionState === "connected") { clearInterval(peer.dog); delete S.firstTry[id]; delete S.retries[id]; blocked(id, false); return; }
      if (Date.now() - S.firstTry[id] > 12000) blocked(id, true);
      if (Date.now() - peer.born > 10000 && (S.retries[id] || 0) < 2) {
        S.retries[id] = (S.retries[id] || 0) + 1;
        if (peer.initiator) { closePeer(id); if (S.info[id] && need(S.info[id])) connect(id, true); }
        else { peer.born = Date.now(); send(id, "restart", null); }
      }
    }, 2000);
    pc.onicecandidate = function (e) { if (e.candidate && peer.sent) send(id, "ice", e.candidate.toJSON()); };   // earlier ones travel inside the offer/answer
    pc.ontrack = function (e) {
      peer.stream.getTracks().filter(function (t) { return t.kind === e.track.kind; }).forEach(function (t) { peer.stream.removeTrack(t); });
      peer.stream.addTrack(e.track);
      ensureTile(id); attach(id);
      if (e.track.kind === "audio") { watchAudio(id); playVoice(peer, e.track); }
    };
    pc.onconnectionstatechange = function () {
      var st = pc.connectionState;
      var el = tileEl(id); if (el) el.classList.toggle("is-connecting", st !== "connected");
      if (st === "connected") { clearTimeout(peer.dc); bitrate(peer); voiceFirst(peer); }
      // A short drop (Wi-Fi blip, switching to mobile data): if it hasn't come back by itself after 4 s, connect again
      // at once instead of waiting for the browser to give up (that can take 30 s of silence).
      if (st === "disconnected") { clearTimeout(peer.dc); peer.dc = setTimeout(function () { if (S.peers[id] === peer && pc.connectionState === "disconnected") redo(id, peer); }, 4000); }
      if (st === "failed") redo(id, peer);
    };
    return peer;
  }
  function redo(id, peer) {
    clearTimeout(peer.dc);
    if (peer.initiator) { closePeer(id); if (S.info[id] && need(S.info[id])) connect(id, true); }
    else send(id, "restart", null);
  }
  // ---------- weak or changing internet: keep the voice going ----------
  // Every 3 s each connection is measured (lost packets, how uneven the line is, round trip). On a weak line:
  //  - what we hear from that person waits a little longer (250 ms buffer) so the voice plays smoothly instead of
  //    cutting in and out; back to normal after 30 s of a good line;
  //  - what we send to that person: the screen drops to a few frames a second and the voice to 32 kb/s (still clear),
  //    so the voice gets through; it steps back up after 20 s of a good line.
  function setJitter(peer, ms) {
    if (peer.nqJit === ms) return; peer.nqJit = ms;
    peer.pc.getReceivers().forEach(function (r) {
      if (!r.track || r.track.kind !== "audio") return;
      try { if ("jitterBufferTarget" in r) r.jitterBufferTarget = ms; else if ("playoutDelayHint" in r) r.playoutDelayHint = ms == null ? null : ms / 1000; } catch (x) { /* not supported */ }
    });
  }
  function netCheck() {
    if (S.sfuMode || S.done) return;
    Object.keys(S.peers).forEach(function (id) {
      var peer = S.peers[id], pc = peer.pc;
      if (!pc || pc.connectionState !== "connected" || !pc.getStats) return;
      pc.getStats().then(function (rep) {
        if (S.peers[id] !== peer) return;
        var inA = null, worst = 0, rtt = 0, outV = null, inV = null;
        rep.forEach(function (r) {
          if (r.type === "inbound-rtp" && r.kind === "audio") inA = r;
          if (r.type === "outbound-rtp" && r.kind === "video") outV = r;
          if (r.type === "inbound-rtp" && r.kind === "video") inV = r;
          if (r.type === "remote-inbound-rtp") { worst = Math.max(worst, r.fractionLost || 0); rtt = Math.max(rtt, r.roundTripTime || 0); }
        });
        var now = Date.now();
        if (inA) {
          var pv = peer.nqIn || { lost: inA.packetsLost || 0, got: inA.packetsReceived || 0 };
          var lost = Math.max(0, (inA.packetsLost || 0) - pv.lost), got = Math.max(0, (inA.packetsReceived || 0) - pv.got);
          peer.nqIn = { lost: inA.packetsLost || 0, got: inA.packetsReceived || 0 };
          if ((got + lost > 0 && lost / (got + lost) > 0.03) || (inA.jitter || 0) > 0.03) peer.nqBadAt = now;
          setJitter(peer, peer.nqBadAt && now - peer.nqBadAt < 30000 ? 250 : null);
        }
        var lvl = worst > 0.12 || rtt > 0.8 ? 2 : worst > 0.04 || rtt > 0.4 ? 1 : 0, cur = peer.poor || 0;
        if (lvl > cur || (lvl < cur && now - (peer.poorAt || 0) > 20000)) {
          peer.poor = lvl > cur ? lvl : cur - 1; peer.poorAt = now;
          bitrate(peer); voiceFirst(peer);
        }
        if (S.share && outV) screenFit(peer, outV, now);
        if (!S.host) screenWatch(id, peer, inV, now);
        var el = tileEl(id); if (el) el.classList.toggle("is-weak", !!(peer.poor || (peer.nqBadAt && now - peer.nqBadAt < 8000)));
      }).catch(function () { /* closed meanwhile */ });
    });
  }
  // Host: the browser says when a viewer's copy of the screen is held back by their internet ("bandwidth") and how much
  // actually gets through. Then that viewer's copy steps down one size; it tries one size up again after 30 s of a
  // smooth line, and if that was too much the wait doubles (up to 4 minutes), so the picture doesn't keep jumping.
  function screenFit(peer, o, now) {
    var pv = peer.vqLast; peer.vqLast = { b: o.bytesSent || 0, t: now };
    if (!pv || now - pv.t < 1000) return;
    var kbps = ((o.bytesSent || 0) - pv.b) * 8 / (now - pv.t);   // bits per ms = kb/s
    var held = o.qualityLimitationReason === "bandwidth", cur = peer.vq || 0, cap = (peer.vcap || 2000000) / 1000;
    peer.vqHold = peer.vqHold || 30000;
    // Not in the first 8 s of a share (the browser is still finding out how fast the line is) or 6 s after a change.
    if (now - (S.shareAt || 0) < 8000 || now - (peer.vqAt || 0) < 6000) { peer.vqBad = 0; return; }
    peer.vqBad = held && kbps < cap * 0.6 ? (peer.vqBad || 0) + 1 : 0;
    if (peer.vqBad >= 2 && cur < 2) {
      peer.vqBad = 0;
      if (peer.vqUpAt && now - peer.vqUpAt < 15000) peer.vqHold = Math.min(peer.vqHold * 2, 240000);   // went up too soon
      peer.vq = cur + 1; peer.vqAt = now; bitrate(peer);
    } else if (!held && cur > 0 && !(peer.poor >= cur) && now - (peer.vqAt || 0) > peer.vqHold) {
      peer.vq = cur - 1; peer.vqAt = now; peer.vqUpAt = now; bitrate(peer);
    }
  }
  // Viewer: while the host shares, say what is going on instead of showing a black box: "Loading the screen…" until the
  // first picture arrives, "Slow connection: the screen is catching up…" when no new picture came for 6 s.
  function screenWatch(id, peer, v, now) {
    var info = S.info[id], el = tileEl(id); if (!el) return;
    if (!info || !info.share) { el.classList.remove("is-loadscreen", "is-stall"); peer.vf = null; return; }
    var vid = el.querySelector("video"), got = vid && vid.videoWidth > 0, fd = v ? v.framesDecoded || 0 : 0;
    if (!peer.vf || fd !== peer.vf.n) peer.vf = { n: fd, t: now };
    el.classList.toggle("is-loadscreen", !got);
    el.classList.toggle("is-stall", !!got && now - peer.vf.t > 6000);
    if (got && vid.paused) vid.play().catch(function () {});
  }
  setInterval(netCheck, 3000);
  // Back online or switched network (Wi-Fi ↔ mobile data): reconnect anyone who isn't connected right away.
  function netChanged() {
    if (S.sfuMode || S.done || !S.me) return;
    setTimeout(function () {
      Object.keys(S.peers).forEach(function (id) { var p = S.peers[id]; if (p && p.pc && p.pc.connectionState !== "connected" && p.pc.connectionState !== "new" && p.pc.connectionState !== "connecting") redo(id, p); });
    }, 1500);
  }
  window.addEventListener("online", netChanged);
  if (navigator.connection && navigator.connection.addEventListener) navigator.connection.addEventListener("change", netChanged);
  function connect(id, initiator) {
    var peer = makePeer(id, initiator);
    peer.tx.audio = peer.pc.addTransceiver("audio", { direction: "sendrecv" });
    peer.tx.video = peer.pc.addTransceiver("video", { direction: "sendrecv" });
    apply(peer);
    ensureTile(id);
    peer.pc.createOffer().then(function (o) { return peer.pc.setLocalDescription(tune(o)); })
      .then(function () { return soon(peer.pc); })
      .then(function () { peer.sent = true; send(id, "offer", { type: "offer", sdp: peer.pc.localDescription.sdp }); })
      .catch(function () {});
  }
  // Wait a moment (at most 0.7 s) for this computer's network addresses, so they go inside the offer/answer
  // in one message instead of many separate ones (each one is a trip through the server and a wait).
  function soon(pc) {
    return new Promise(function (res) {
      if (pc.iceGatheringState === "complete") return res();
      var t = setTimeout(done, 700);
      function done() { clearTimeout(t); pc.removeEventListener("icegatheringstatechange", f); res(); }
      function f() { if (pc.iceGatheringState === "complete") done(); }
      pc.addEventListener("icegatheringstatechange", f);
    });
  }
  // The answering side waits for the other side to start the encrypted link (DTLS). Otherwise it starts at once,
  // before the answer has reached the other side through the server; that first packet is dropped and the
  // retry comes 1 + 2 s later, which made "Connecting…" take about 3 s longer than needed.
  function passive(desc) { return { type: desc.type, sdp: desc.sdp.replace(/a=setup:active/g, "a=setup:passive") }; }
  function flushIce(peer) { peer.ice.splice(0).forEach(function (c) { peer.pc.addIceCandidate(c).catch(function () {}); }); }
  var pendingIce = {};
  function onOffer(from, sdp) {
    // Both sides started at the same moment: one side (the smaller id) keeps its own offer and ignores this
    // one; the other gives its own up and answers. So exactly one connection is made.
    var mine = S.peers[from];
    if (mine && mine.initiator && mine.pc && mine.pc.signalingState === "have-local-offer" && S.me < from) return;
    if (mine) closePeer(from);
    var peer = makePeer(from, false);
    if (pendingIce[from]) { peer.ice = pendingIce[from]; delete pendingIce[from]; }
    peer.pc.setRemoteDescription(sdp).then(function () {
      peer.pc.getTransceivers().forEach(function (t) {
        var k = t.receiver && t.receiver.track && t.receiver.track.kind;
        if (k && !peer.tx[k]) { t.direction = "sendrecv"; peer.tx[k] = t; }
      });
      apply(peer);
      return peer.pc.createAnswer();
    }).then(function (a) { return peer.pc.setLocalDescription(tune(passive(a))); })
      .then(function () { return soon(peer.pc); })
      .then(function () { peer.sent = true; send(from, "answer", { type: "answer", sdp: peer.pc.localDescription.sdp }); flushIce(peer); ensureTile(from); })
      .catch(function () {});
  }
  // "Can't connect" on a tile: shown when a direct connection stays blocked (often mobile data / strict networks).
  function blocked(id, on) { var el = tileEl(id); if (el) el.classList.toggle("is-blocked", on); if (on) relayStart(id); else relayStop(id); }
  function closePeer(id) {
    var peer = S.peers[id]; if (!peer) return;
    clearInterval(peer.dog); clearTimeout(peer.dc);
    if (peer.pc) { try { peer.pc.close(); } catch (x) { /* closed */ } }
    if (S.sfuMode) sfuDrop(id);
    voiceOff(peer);
    delete S.peers[id];
    var el = tileEl(id); if (el && !(S.info[id] && tileWanted(S.info[id]))) removeTile(id);
  }

  // ---------- backup mode (/api/relay.php) ----------
  // When the direct connection to a speaker stays blocked (mobile data, strict Wi-Fi) and there is no TURN server,
  // their voice comes through the website instead: 16 kHz μ-law pieces, about a second late. While the host shares
  // the screen, a picture of it comes too (JPEG, about one a second), so the screen doesn't stay black.
  // Speakers only send while someone asks for it.
  var RELAY = "/api/relay.php", RL = {}, MU = new Float32Array(256);
  (function () { for (var i = 0; i < 256; i++) { var u = ~i & 255, x = (((u & 15) << 3) + 0x84 << ((u >> 4) & 7)) - 0x84; MU[i] = (u & 0x80 ? -x : x) / 32768; } })();
  function muEnc(f) {
    var x = Math.round(Math.max(-1, Math.min(1, f)) * 32767), sign = x < 0 ? 0x80 : 0;
    if (x < 0) x = -x; if (x > 32635) x = 32635; x += 0x84;
    for (var e = 7, m = 0x4000; (x & m) === 0 && e > 0; e--, m >>= 1);
    return ~(sign | (e << 4) | ((x >> (e + 3)) & 15)) & 255;
  }
  function relayReq(q, body) {
    return fetch(RELAY + "?" + q, { method: "POST", cache: "no-store", headers: { "X-Lv-Id": S.me, "X-Lv-Secret": S.secret, "Content-Type": "application/octet-stream" }, body: body || null })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }); });
  }
  // the person who can't connect
  function relayStart(id) {
    if (RL[id] || S.sfuMode || S.done || !S.info[id] || !S.info[id].speaker) return;
    RL[id] = { a: 0, v: 0, when: 0, t: 0 };
    sysLine("Backup mode: your internet blocks live video, so " + S.info[id].name + " comes through the website: the voice, and the shared screen as a picture about every second.");
    relayLoop(id);
  }
  function relayStop(id) {
    var r = RL[id]; if (!r) return;
    delete RL[id]; clearTimeout(r.t);
    var el = tileEl(id); if (el) el.classList.remove("is-relay");
    relayImg(id, null);
  }
  // the shared screen in backup mode: a picture over the (blocked) video
  function relayImg(id, b64) {
    var el = tileEl(id); if (!el) return;
    var img = el.querySelector(".lv-tile__img");
    if (!b64) { if (img) img.remove(); el.classList.remove("has-relayimg"); return; }
    if (!img) {
      img = document.createElement("img"); img.className = "lv-tile__img"; img.alt = "The host's screen (backup mode, updates about every second)";
      el.insertBefore(img, el.querySelector(".lv-tile__name"));
    }
    img.src = "data:image/jpeg;base64," + b64;
    el.classList.add("has-relayimg");
  }
  function relayLoop(id) {
    var r = RL[id]; if (!r) return;
    if (S.done || !S.info[id] || !S.info[id].speaker || isConnected(id)) return relayStop(id);
    relayReq("op=get&src=" + id + "&a=" + r.a + "&v=" + r.v).then(function (j) {
      if (RL[id] !== r) return;
      if (!j.ok) { if (j.gone) relayStop(id); return; }
      var el = tileEl(id) || ensureTile(id);
      if (el) el.classList.add("is-relay");
      if (j.au) relayPlay(r, j.au, j.rate || 16000);
      r.a = j.a;
      if (j.img) { relayImg(id, j.img); r.v = j.v; }
      else if (!S.info[id].share) { relayImg(id, null); r.v = 0; }
    }).catch(function () { /* try again */ }).then(function () {
      if (RL[id] === r) r.t = setTimeout(function () { relayLoop(id); }, 350);
    });
  }
  function relayPlay(r, b64, rate) {
    try { actx = actx || new (window.AudioContext || window.webkitAudioContext)(); } catch (x) { return; }
    if (actx.state === "suspended") { actx.resume().catch(function () {}); soundBlocked(); return; }
    var bin = atob(b64), n = bin.length; if (!n) return;
    var b = actx.createBuffer(1, n, rate), d = b.getChannelData(0);
    for (var i = 0; i < n; i++) d[i] = MU[bin.charCodeAt(i)];
    var now = actx.currentTime;
    if (r.when < now + 0.05 || r.when > now + 2.5) r.when = now + 0.4;   // a small buffer against an uneven line; never drift far behind
    var src = actx.createBufferSource(); src.buffer = b; src.connect(outChain()); src.start(r.when); r.when += b.duration;
  }
  // the speaker: send only while someone wants it
  var RS = { on: false, ask: 0, pcm: [], pos: 0, node: null, mic: null, track: null, t: 0 };
  setInterval(function () {
    if (!S.me || S.done || !S.speaker || S.sfuMode) { if (RS.on) relaySend(false); return; }
    if (RS.on || Date.now() - RS.ask < 3000) return;
    RS.ask = Date.now();
    relayReq("op=need").then(function (j) { if (j.ok) relaySend(!!j.need); }).catch(function () {});
  }, 1000);
  function relayMic() {
    var a = outAudio();
    if (RS.track === a) return;
    if (RS.mic) { try { RS.mic.disconnect(); } catch (x) { /* gone */ } RS.mic = null; }
    RS.track = a; if (!a || !RS.node) return;
    try { RS.mic = actx.createMediaStreamSource(new MediaStream([a])); RS.mic.connect(RS.node); } catch (x) { RS.mic = null; }
  }
  function relaySend(on) {
    if (on === RS.on) return;
    RS.on = on;
    if (!on) {
      clearInterval(RS.t); clearInterval(RS.vt); RS.pcm = [];
      if (RS.vid) { RS.vid.srcObject = null; RS.vid = null; }
      if (RS.mic) { try { RS.mic.disconnect(); } catch (x) { /* gone */ } }
      if (RS.node) { try { RS.node.disconnect(); } catch (x) { /* gone */ } }
      RS.mic = RS.node = RS.track = null;
      return;
    }
    try {
      actx = actx || new (window.AudioContext || window.webkitAudioContext)();
      RS.node = actx.createScriptProcessor(4096, 1, 1);
      RS.node.onaudioprocess = function (e) {
        var inp = e.inputBuffer.getChannelData(0), step = actx.sampleRate / 16000;
        for (; RS.pos + step <= inp.length; RS.pos += step) {
          var a0 = Math.max(0, RS.pos | 0), a1 = Math.max(a0 + 1, (RS.pos + step) | 0), sum = 0;
          for (var k = a0; k < a1; k++) sum += inp[k];
          RS.pcm.push(muEnc(sum / (a1 - a0)));
        }
        RS.pos -= inp.length;
      };
      RS.node.connect(actx.destination);   // the node only runs while connected; it outputs silence
    } catch (x) { RS.node = null; }
    RS.vt = setInterval(relayFrame, 1000);   // the shared screen: a picture about every second
    RS.t = setInterval(function () {   // voice every 0.5 s
      if (!S.speaker || S.done) return relaySend(false);
      relayMic();
      if (!RS.pcm.length) return;
      var buf = new Uint8Array(RS.pcm.splice(0, 16000));
      relayReq("op=up&kind=a", buf).then(function (j) { if (j.ok && !j.need) relaySend(false); }).catch(function () {});
    }, 500);
  }
  // Host in backup mode: a JPEG of the shared screen (at most 1280 px wide). Skips a beat while the last one is still uploading.
  function relayFrame() {
    if (!S.host || !S.share || !S.screen || RS.vbusy || document.hidden && !S.screen.getVideoTracks().length) return;
    if (!RS.vid || RS.vid.srcObject !== S.screen) {
      RS.vid = RS.vid || document.createElement("video"); RS.vid.muted = true; RS.vid.playsInline = true;
      RS.vid.srcObject = S.screen; RS.vid.play().catch(function () {});
    }
    var v = RS.vid; if (!v.videoWidth) return;
    var w = Math.min(1280, v.videoWidth), h = Math.round(v.videoHeight * w / v.videoWidth);
    var c = RS.cv || (RS.cv = document.createElement("canvas")); c.width = w; c.height = h;
    try { c.getContext("2d").drawImage(v, 0, 0, w, h); } catch (x) { return; }
    RS.vbusy = true;
    c.toBlob(function (blob) {
      if (!blob || !RS.on) { RS.vbusy = false; return; }
      relayReq("op=up&kind=v", blob).catch(function () {}).then(function () { RS.vbusy = false; });
    }, "image/jpeg", RS.vq || 0.6);
  }
  // ---------- Cloudflare SFU (100+ people) ----------
  // One connection per person to Cloudflare. Speakers send their voice and video once; everyone else pulls them
  // from Cloudflare (/api/sfu.php talks to Cloudflare with the secret). Without the SFU the code above connects
  // people to each other directly, as before.
  var SF = { pc: null, session: null, q: Promise.resolve(), tx: {}, pulled: {}, mids: {}, midPeer: {}, want: {}, waiting: 0, gen: 0 };
  function sfuCall(op, extra) {
    var o = auth({ op: op }); for (var k in extra || {}) o[k] = extra[k];
    return fetch("/api/sfu.php", { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify(o) })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
      .then(function (j) { if (!j.ok) throw new Error(j.error || "The video server didn't answer."); return j; });
  }
  // Run SFU changes one after another (Cloudflare needs each offer/answer finished before the next).
  function sfuQueue(fn) { var g = SF.gen; SF.waiting++; SF.q = SF.q.then(function () { if (g === SF.gen) return fn(); }).catch(function (e) { if (window.console) console.warn("SFU:", e && e.message); }).then(function () { SF.waiting--; }); return SF.q; }
  function gathered(pc) {   // Cloudflare needs the full offer/answer with addresses in it
    return new Promise(function (res) {
      if (pc.iceGatheringState === "complete") return res();
      var t = setTimeout(res, 2500);
      pc.addEventListener("icegatheringstatechange", function f() { if (pc.iceGatheringState === "complete") { clearTimeout(t); pc.removeEventListener("icegatheringstatechange", f); res(); } });
    });
  }
  function isConnected(id) {
    if (S.sfuMode) return !!(SF.pc && SF.pc.connectionState === "connected" && S.peers[id] && S.peers[id].stream.getTracks().length);
    return !!(S.peers[id] && S.peers[id].pc && S.peers[id].pc.connectionState === "connected");
  }
  function sfuPeer(id) { return S.peers[id] || (S.peers[id] = { pc: null, stream: new MediaStream(), tx: {}, ice: [] }); }
  // Speakers with the camera off or no microphone still send a tiny black picture / silence, because Cloudflare
  // drops a track that sends nothing for 30 seconds (viewers would then lose the person until they rejoin).
  var blankV = null, blankA = null;
  function blankVideo() {
    if (blankV && blankV.readyState === "live") return blankV;
    var c = document.createElement("canvas"); c.width = 160; c.height = 90; var x = c.getContext("2d"), f = 0;
    var draw = function () { x.fillStyle = f++ % 2 ? "#000" : "#010101"; x.fillRect(0, 0, 160, 90); };
    draw(); setInterval(draw, 500);
    blankV = c.captureStream(2).getVideoTracks()[0]; return blankV;
  }
  function blankAudio() {
    if (blankA && blankA.readyState === "live") return blankA;
    try { actx = actx || new (window.AudioContext || window.webkitAudioContext)(); var o = actx.createOscillator(), g = actx.createGain(), d = actx.createMediaStreamDestination(); g.gain.value = 0; o.connect(g); g.connect(d); o.start(); blankA = d.stream.getAudioTracks()[0]; } catch (e) { blankA = null; }
    return blankA;
  }
  function sfuOut(kind) { return kind === "audio" ? (outAudio() || blankAudio()) : (outVideo() || blankVideo()); }
  function sfuApply() {
    if (SF.tx.audio) SF.tx.audio.sender.replaceTrack(sfuOut("audio")).catch(function () {});
    if (SF.tx.video) SF.tx.video.sender.replaceTrack(sfuOut("video")).catch(function () {});
    sfuBitrate();
  }
  // Through the SFU the speaker sends one copy only, so it can be good quality.
  function sfuBitrate() {
    var t = SF.tx.video; if (!t || !t.sender.getParameters) return;
    var p = t.sender.getParameters(); if (!p.encodings || !p.encodings.length) p.encodings = [{}];
    p.encodings[0].maxBitrate = S.share ? 2500000 : 1200000; p.encodings[0].maxFramerate = S.share ? 15 : 30;
    p.degradationPreference = S.share ? "maintain-resolution" : "balanced";
    t.sender.setParameters(p).catch(function () { var q2 = t.sender.getParameters(); if (!q2.encodings || !q2.encodings.length) q2.encodings = [{}]; q2.encodings[0].maxBitrate = S.share ? 2500000 : 1200000; t.sender.setParameters(q2).catch(function () {}); });
    voiceFirst({ tx: SF.tx });
  }
  function sfuStart() {
    var gen = ++SF.gen;
    SF.pc = new RTCPeerConnection({ iceServers: S.ice, bundlePolicy: "max-bundle" });
    SF.tx = {}; SF.pulled = {}; SF.mids = {}; SF.midPeer = {}; SF.session = null;
    SF.pc.ontrack = function (e) {
      var who = SF.midPeer[e.transceiver && e.transceiver.mid]; if (!who) return;
      var peer = sfuPeer(who.id);
      peer.stream.getTracks().filter(function (t) { return t.kind === e.track.kind; }).forEach(function (t) { peer.stream.removeTrack(t); });
      peer.stream.addTrack(e.track);
      ensureTile(who.id); attach(who.id);
      var el = tileEl(who.id); if (el) el.classList.remove("is-connecting", "is-blocked");
      if (e.track.kind === "audio") { watchAudio(who.id); playVoice(peer, e.track); }
    };
    SF.pc.onconnectionstatechange = function () {
      if (gen !== SF.gen) return;
      var st = SF.pc.connectionState;
      Object.keys(S.peers).forEach(function (id) { var el = tileEl(id); if (el) el.classList.toggle("is-connecting", !isConnected(id)); });
      if (st === "connected") sfuBitrate();
      if (st === "failed") sfuRestart("The video connection dropped. Reconnecting…");
    };
    sfuQueue(function () {
      return sfuCall("new").then(function (j) { if (gen === SF.gen) SF.session = j.sessionId; });
    });
    if (S.speaker) sfuPublish();
    setTimeout(function () { if (gen === SF.gen && (!SF.pc || SF.pc.connectionState !== "connected") && S.speaker) toast("Still connecting to the video server…"); }, 15000);
  }
  function sfuRestart(why) {
    if (S.done) return;
    if (why) toast(why);
    try { SF.pc.close(); } catch (x) { /* closed */ }
    Object.keys(S.peers).forEach(function (id) { voiceOff(S.peers[id]); delete S.peers[id]; });
    setTimeout(function () { if (!S.done) sfuStart(); }, 1500);   // the next poll pulls everyone again
  }
  function sfuPublish() {
    sfuQueue(function () {
      if (!S.speaker || SF.tx.audio) return;
      var pc = SF.pc;
      SF.tx.audio = pc.addTransceiver(sfuOut("audio") || "audio", { direction: "sendonly" });
      SF.tx.video = pc.addTransceiver(sfuOut("video") || "video", { direction: "sendonly" });
      return pc.createOffer().then(function (o) { return pc.setLocalDescription(tune(o)); })
        .then(function () { return gathered(pc); })
        .then(function () {
          return sfuCall("publish", { sdp: pc.localDescription.sdp, tracks: [{ mid: SF.tx.audio.mid, kind: "a" }, { mid: SF.tx.video.mid, kind: "v" }] });
        })
        .then(function (j) { return pc.setRemoteDescription(tune(j.sessionDescription)); })   // voice settings also on Cloudflare's answer (the encoder follows it)
        .then(function () { sfuApply(); })
        .catch(function (e) { toast((e && e.message) || "Couldn't send your video."); });
    });
  }
  function sfuUnpublish() {
    sfuQueue(function () {
      if (!SF.tx.audio) return;
      var mids = [SF.tx.audio.mid, SF.tx.video && SF.tx.video.mid].filter(Boolean);
      [SF.tx.audio, SF.tx.video].forEach(function (t) { if (t) { try { t.sender.replaceTrack(null); t.direction = "inactive"; } catch (x) { /* closed */ } } });
      SF.tx = {};
      return sfuCall("unpublish", { mids: mids }).catch(function () {});
    });
  }
  // Decide what to receive from one person: their published tracks (or nothing).
  function sfuWant(p) {
    if (S.yt && !S.speaker) return;   // viewers watch the YouTube Live
    var key = p.sfu && p.pub ? p.sfu + "|" + Object.keys(p.pub).map(function (k) { return p.pub[k]; }).join(",") : "";
    if ((SF.pulled[p.id] || "") === key) return;
    if (SF.pulled[p.id]) sfuDrop(p.id, true);
    if (key) SF.want[p.id] = key;
  }
  function sfuPullNow() {
    var ids = Object.keys(SF.want); if (!ids.length) return;
    var keys = {}; ids.forEach(function (id) { keys[id] = SF.want[id]; delete SF.want[id]; SF.pulled[id] = keys[id]; });
    sfuQueue(function () {
      var pc = SF.pc;
      return sfuCall("pull", { peers: ids }).then(function (j) {
        (j.tracks || []).forEach(function (t) { SF.midPeer[t.mid] = { id: t.id, kind: t.kind }; (SF.mids[t.id] = SF.mids[t.id] || []).push(t.mid); sfuPeer(t.id); });
        if (!j.renegotiate || !j.sessionDescription) return;
        return pc.setRemoteDescription(j.sessionDescription)
          .then(function () { return pc.createAnswer(); })
          .then(function (a) { return pc.setLocalDescription(tune(a)); })
          .then(function () { return gathered(pc); })
          .then(function () { return sfuCall("renegotiate", { sdp: pc.localDescription.sdp }); });
      }).catch(function (e) { ids.forEach(function (id) { if (SF.pulled[id] === keys[id]) delete SF.pulled[id]; }); throw e; });
    });
  }
  // Stop receiving someone (they left, stopped sending or re-published).
  function sfuDrop(id, keepTile) {
    var mids = SF.mids[id] || []; delete SF.mids[id]; delete SF.pulled[id]; delete SF.want[id];
    mids.forEach(function (m) { delete SF.midPeer[m]; });
    var pe = S.peers[id]; if (pe) { pe.stream.getTracks().forEach(function (t) { pe.stream.removeTrack(t); }); voiceOff(pe); pe.analyser = null; }
    if (!keepTile) delete S.peers[id];
    if (mids.length && SF.session) sfuQueue(function () { return sfuCall("close", { mids: mids }).catch(function () {}); });
  }

  // ---------- messages ----------
  function handle(m) {
    var from = m.from;
    switch (m.type) {
      case "offer": onOffer(from, m.data); break;
      case "answer": { var p = S.peers[from]; if (p && p.pc.signalingState === "have-local-offer") p.pc.setRemoteDescription(m.data).then(function () { flushIce(p); }).catch(function () {}); break; }
      case "ice": { var pe = S.peers[from]; if (pe && pe.pc.remoteDescription) pe.pc.addIceCandidate(m.data).catch(function () {}); else if (pe) pe.ice.push(m.data); else (pendingIce[from] = pendingIce[from] || []).push(m.data); break; }
      case "restart": if (S.peers[from] && S.peers[from].initiator) { closePeer(from); connect(from, true); } break;
      case "chat": addChat(m.name, m.data, m.at * 1000, true); break;
      case "react": floatReact(from, m.data); break;
      case "joined": sysLine(m.name + " joined"); break;
      case "left": sysLine(m.name + " left"); closePeer(from); removeTile(from); delete S.info[from]; break;
      case "ended": finish("ended"); break;
      case "cmd":
        if (m.data === "mute") { S.mic = false; var a = micTrack(); if (a) a.enabled = false; renderTools(); renderLocal(); pushState(); toast("The host muted your microphone."); }
        if (m.data === "camOff") { S.cam = false; applyAll(); renderTools(); renderLocal(); pushState(); toast("The host turned off your camera."); }
        if (m.data === "speaker") setSpeaker(true, true);
        if (m.data === "viewer") setSpeaker(false, true);
        break;
    }
  }
  function setSpeaker(on, notify) {
    if (S.speaker === on) return;
    S.speaker = on;
    if (on) {
      S.hand = false; S.mic = false; S.cam = !!camTrack();
      var ready = S.local ? Promise.resolve(S.local) : getMedia().then(function (st) { setLocal(st); return st; });   // no microphone yet (it was blocked or not given before joining)
      ready.then(function () { var a = micTrack(); if (a) a.enabled = false; applyAll(); renderLocal(); renderTools(); pushState(); }).catch(function () { toast("Allow your microphone to speak."); });
      if (notify) toast("You were invited to speak. Use earphones so you both hear each other clearly, then unmute.");
    } else {
      S.mic = false; S.cam = false; if (S.share) stopShare();
      var mt = micTrack(); if (mt) mt.enabled = false;
      applyAll(); pushState();
      if (notify) toast("You're now a viewer.");
    }
    // roles changed: connect or disconnect as needed
    if (S.sfuMode) { if (on) sfuPublish(); else sfuUnpublish(); }
    else Object.keys(S.info).forEach(function (id) { var p = S.info[id]; if (need(p)) { if (!S.peers[id] && starter(id)) connect(id, true); } else closePeer(id); });
    renderTools(); renderLocal(); layout();
  }

  // ---------- tiles ----------
  var grid = $("[data-lv-grid]");
  function tileEl(id) { return grid.querySelector('[data-tile="' + id + '"]'); }
  function initials(n) { return String(n || "?").replace(/\((Host|Moderator)\)/, "").trim().split(/\s+/).slice(0, 2).map(function (w) { return w.charAt(0).toUpperCase(); }).join(""); }
  function tileWanted(p) { if (S.yt && !S.speaker) return false; return p.speaker || S.mode === "meeting"; }
  function ensureTile(id) {
    var el = tileEl(id);
    if (el) return el;
    var p = S.info[id] || { name: "Guest" };
    if (S.info[id] && !tileWanted(p) && !S.peers[id]) return null;
    el = document.createElement("div");
    el.className = "lv-tile" + (isConnected(id) ? "" : " is-connecting");
    el.setAttribute("data-tile", id);
    el.innerHTML = '<video autoplay playsinline muted></video><div class="lv-tile__av"><span></span></div><div class="lv-tile__name"><i class="lv-tile__mic"></i><b></b></div><span class="lv-tile__hand" hidden>✋</span><button type="button" class="lv-tile__pin" aria-label="Pin">' + ic("pin") + '</button><div class="lv-tile__fx"></div>';
    grid.appendChild(el);
    updateTile(id);
    return el;
  }
  function attach(id) { var el = tileEl(id), peer = S.peers[id]; if (!el || !peer) return; var v = el.querySelector("video"); if (v.srcObject !== peer.stream) { v.srcObject = peer.stream; v.play().catch(function () {}); } }
  function updateTile(id) {
    var p = S.info[id]; if (!p) return;
    var el = tileEl(id);
    if (!el) { if (tileWanted(p)) el = ensureTile(id); if (!el) return; }
    if (!tileWanted(p) && !(S.peers[id] && S.peers[id].stream.getVideoTracks().length && (p.cam || p.share))) { removeTile(id); return; }
    el.querySelector(".lv-tile__name b").textContent = p.name;
    el.querySelector(".lv-tile__av span").textContent = initials(p.name);
    el.querySelector(".lv-tile__mic").innerHTML = ic(p.mic ? "mic" : "micOff");
    el.classList.toggle("is-muted", !p.mic);
    el.classList.toggle("has-video", !!(p.cam || p.share));
    el.classList.toggle("is-share", !!p.share);
    el.classList.toggle("is-host", !!p.host);
    el.querySelector(".lv-tile__hand").hidden = !p.hand;
    attach(id);
  }
  // Big sessions: the host's YouTube Live, big in the middle of the room.
  function addYt() {
    if (tileEl("yt")) return;
    var el = document.createElement("div");
    el.className = "lv-tile is-yt has-video"; el.setAttribute("data-tile", "yt");
    el.innerHTML = '<iframe src="' + esc(S.yt) + '" title="Live on YouTube" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>';
    grid.insertBefore(el, grid.firstChild);
    S.pinned = "yt"; layout();
  }
  function removeTile(id) { var el = tileEl(id); if (el) el.remove(); if (S.pinned === id) S.pinned = null; layout(); }
  function renderLocal() {
    var el = tileEl("me");
    if (!S.speaker) { if (el) el.remove(); layout(); return; }
    if (!el) {
      el = document.createElement("div");
      el.className = "lv-tile is-me";
      el.setAttribute("data-tile", "me");
      el.innerHTML = '<video autoplay playsinline muted></video><div class="lv-tile__av"><span></span></div><div class="lv-tile__name"><i class="lv-tile__mic"></i><b></b></div><span class="lv-tile__hand" hidden>✋</span><button type="button" class="lv-tile__pin" aria-label="Pin">' + ic("pin") + '</button><div class="lv-tile__fx"></div>';
      grid.insertBefore(el, grid.firstChild);
    }
    var v = el.querySelector("video"), src = S.share && S.screen ? S.screen : S.local;
    if (v.srcObject !== src) v.srcObject = src || null;
    el.classList.toggle("is-mirror", !(S.share && S.screen));
    el.classList.toggle("has-video", !!outVideo());
    el.classList.toggle("is-share", !!S.share);
    el.classList.toggle("is-muted", !S.mic);
    el.querySelector(".lv-tile__name b").textContent = "You" + (S.host ? " (Host)" : "");
    el.querySelector(".lv-tile__av span").textContent = initials(form.name.value);
    el.querySelector(".lv-tile__mic").innerHTML = ic(S.mic ? "mic" : "micOff");
    el.querySelector(".lv-tile__hand").hidden = !S.hand;
    layout();
  }
  function layout() {
    var tiles = grid.querySelectorAll(".lv-tile"), n = tiles.length;
    var spot = S.pinned && tileEl(S.pinned) ? tileEl(S.pinned) : grid.querySelector(".lv-tile.is-share:not(.is-me)") || grid.querySelector(".lv-tile.is-share");
    Array.prototype.forEach.call(tiles, function (t) { t.classList.toggle("is-spot", t === spot); });
    grid.classList.toggle("is-spotlight", !!spot && n > 1);
    var cols = n <= 1 ? 1 : n <= 4 ? 2 : n <= 9 ? 3 : 4;
    if (window.innerWidth < 700) cols = n <= 1 ? 1 : 2;
    grid.style.setProperty("--cols", cols);
    grid.style.setProperty("--rows", Math.max(1, Math.ceil(n / cols)));
    $("[data-lv-viewer]").hidden = n > 0;
  }
  window.addEventListener("resize", layout);
  grid.addEventListener("click", function (e) {
    var b = e.target.closest(".lv-tile__pin"); if (!b) return;
    var id = b.closest(".lv-tile").getAttribute("data-tile");
    S.pinned = S.pinned === id ? null : id; layout();
  });

  // Each person's voice plays on its own hidden audio element, so it keeps playing whatever happens to the
  // video tiles (layout changes, camera off). The tile videos stay muted so nobody is heard twice.
  var soundBtn = soundBtn || null;   // (these may already be set by the preview before this line runs)
  function playVoice(peer, track) {
    if (!peer.voice) { peer.voice = document.createElement("audio"); peer.voice.autoplay = true; peer.voice.setAttribute("playsinline", ""); peer.voice.hidden = true; document.body.appendChild(peer.voice); }
    peer.voice.srcObject = new MediaStream([track]);
    peer.voice.muted = false; peer.loud = null;
    var pr = peer.voice.play(); if (pr && pr.catch) pr.catch(soundBlocked);
    louder(peer);
  }
  // Louder on every laptop and phone: each voice is also played through a gain (2x) and a limiter, so quiet
  // voices come out clearly and loud ones don't distort. The hidden <audio> keeps the sound flowing (Chrome
  // needs it) but is muted while the louder path plays; if the browser's sound engine isn't running, the
  // <audio> plays the voice as before, so nobody is ever left without sound.
  var OUT = null, VOLS = [0.5, 1, 1.5, 2], VOL = 1;
  try { var sv = parseFloat(localStorage.getItem("qa-live-vol")); if (VOLS.indexOf(sv) >= 0) VOL = sv; } catch (x) { /* private mode */ }
  // Volume button: everyone can make the room louder or quieter for themselves (50–200 %), remembered next time.
  function setVol(v) {
    VOL = v;
    try { localStorage.setItem("qa-live-vol", String(v)); } catch (x) { /* private mode */ }
    if (OUT) { OUT.gain.value = 2 * VOL; OUT.post.gain.value = Math.min(1, VOL); }
    for (var id in S.peers) if (S.peers[id].voice && !S.peers[id].loud) S.peers[id].voice.volume = Math.min(1, VOL);   // plain playback can only go down
    renderTools();
  }
  function outChain() {
    if (OUT) return OUT;
    // gain (2x × volume) → limiter that only catches the loudest peaks → turn-down for volumes under 100 %
    var g = actx.createGain(); g.gain.value = 2 * VOL;
    var c = actx.createDynamicsCompressor(); c.threshold.value = -10; c.knee.value = 4; c.ratio.value = 20; c.attack.value = 0.002; c.release.value = 0.2;
    var post = actx.createGain(); post.gain.value = Math.min(1, VOL);
    g.connect(c); c.connect(post); post.connect(actx.destination);
    g.post = post;
    return (OUT = g);
  }
  // People who can talk (the host, invited viewers) hear the others through the plain <audio> only, at normal
  // level: the browser's echo cancellation only "hears" sound played that way. Played through the louder path
  // (and twice as loud), the other voice came back into their microphone as echo, and the echo canceller then
  // cut one side down while the other talked (one side clear, the other not, then the other way round).
  // Listen-only viewers have no open microphone, so they keep the louder path.
  function plain(peer) {
    if (peer.loudSrc) { try { peer.loudSrc.disconnect(); } catch (x) { /* gone */ } peer.loudSrc = null; }
    peer.loud = null;
    if (peer.voice) { peer.voice.muted = false; peer.voice.volume = Math.min(1, VOL); var pr = peer.voice.play(); if (pr && pr.catch) pr.catch(function () {}); }
  }
  function louder(peer) {
    if (S.speaker) { if (peer.loud || (peer.voice && (peer.voice.muted || peer.voice.volume !== Math.min(1, VOL)))) plain(peer); return; }
    var tr = peer.voice && peer.voice.srcObject && peer.voice.srcObject.getAudioTracks()[0];
    if (!tr || peer.loud === tr) return;
    try {
      actx = actx || new (window.AudioContext || window.webkitAudioContext)();
      if (actx.state !== "running") return;
      if (peer.loudSrc) { try { peer.loudSrc.disconnect(); } catch (x) { /* gone */ } }
      peer.loudSrc = actx.createMediaStreamSource(new MediaStream([tr])); peer.loudSrc.connect(outChain());
      peer.loud = tr; peer.voice.muted = true;
    } catch (x) { peer.voice.muted = false; }
  }
  function voiceOff(pe) {
    if (!pe) return;
    if (pe.loudSrc) { try { pe.loudSrc.disconnect(); } catch (x) { /* gone */ } pe.loudSrc = null; }
    pe.loud = null;
    if (pe.voice) { pe.voice.srcObject = null; pe.voice.remove(); pe.voice = null; }
  }
  // The browser didn't allow sound to start by itself: one tap turns it on for everyone in the call.
  function soundBlocked() {
    if (soundBtn) { soundBtn.hidden = false; return; }
    soundBtn = document.createElement("button"); soundBtn.type = "button"; soundBtn.className = "lv-sound"; soundBtn.textContent = "🔊 Tap to turn on sound";
    soundBtn.addEventListener("click", function () {
      for (var id in S.peers) if (S.peers[id].voice) S.peers[id].voice.play().catch(function () {});
      if (actx && actx.state === "suspended") actx.resume().catch(function () {});
      soundBtn.hidden = true;
    });
    document.body.appendChild(soundBtn);
  }
  // Your own tile lights up while you speak, so you can see your microphone works.
  var meAn = meAn || null;
  function watchLocal() {
    var a = micTrack(); if (!a) return;
    try {
      actx = actx || new (window.AudioContext || window.webkitAudioContext)();
      if (actx.state === "suspended") actx.resume().catch(function () {});
      var src = actx.createMediaStreamSource(new MediaStream([a]));
      meAn = actx.createAnalyser(); meAn.fftSize = 512; src.connect(meAn);
    } catch (x) { meAn = null; }
  }

  // Who is talking: highlight the tile.
  var actx = actx || null;
  function watchAudio(id) {
    var peer = S.peers[id]; if (!peer || peer.analyser) return;
    try {
      actx = actx || new (window.AudioContext || window.webkitAudioContext)();
      var src = actx.createMediaStreamSource(new MediaStream(peer.stream.getAudioTracks()));
      var an = actx.createAnalyser(); an.fftSize = 512; src.connect(an); peer.analyser = an;
    } catch (x) { /* not supported */ }
  }
  // How loud the sound is right now (RMS of the waveform, 0–128): works for any voice or sound, not just broad noise.
  var buf = new Uint8Array(512);
  function loud(an) { an.getByteTimeDomainData(buf); var q = 0; for (var i = 0; i < buf.length; i++) { var d = buf[i] - 128; q += d * d; } return Math.sqrt(q / buf.length); }
  setInterval(function () {
    for (var id in S.peers) {
      var p = S.peers[id], el = tileEl(id); if (!p.analyser || !el) continue;
      el.classList.toggle("is-talking", loud(p.analyser) > 4);
    }
    // Browsers keep sound analysis asleep until the person has clicked something; wake it as soon as they have.
    if (actx && actx.state === "suspended" && (!navigator.userActivation || navigator.userActivation.hasBeenActive)) actx.resume().catch(function () {});
    if (VB.waiting && actx && actx.state === "running" && S.speaker) applyAll();
    for (var vid in S.peers) { var vp = S.peers[vid]; if (vp.voice && (S.speaker ? vp.loud : !vp.loud && actx && actx.state === "running")) louder(vp); }   // role changed: plain (can talk) or louder (listen only)   // switch voices to the louder path   // sound engine is up: switch to the boosted voice
    var me = tileEl("me");
    if (me && meAn) me.classList.toggle("is-talking", S.mic && loud(meAn) > 4);
  }, 300);

  // ---------- toolbar ----------
  var bMic = $("[data-lv-mic]"), bCam = $("[data-lv-cam]"), bShare = $("[data-lv-share]"), bHand = $("[data-lv-hand]"), bChat = $("[data-lv-chat]"), bPeople = $("[data-lv-peoplebtn]"), bRec = $("[data-lv-rec]"), bFull = $("[data-lv-full]"), bVol = $("[data-lv-vol]"), bLeave = $("[data-lv-leave]"), bReact = $("[data-lv-reactbtn]");
  function renderTools() {
    tool(bMic, S.mic && S.speaker ? "mic" : "micOff", S.mic && S.speaker ? "Mute" : "Unmute", S.mic && S.speaker);
    tool(bCam, S.cam && S.speaker && camTrack() ? "cam" : "camOff", S.cam && S.speaker && camTrack() ? "Stop video" : "Start video", S.cam && S.speaker);
    tool(bShare, "screen", S.share ? "Stop sharing" : "Share screen", S.share);
    [bMic, bCam, bShare].forEach(function (b) { b.hidden = !S.speaker; b.classList.toggle("is-off", b !== bShare && b.getAttribute("aria-pressed") === "false"); });
    bCam.hidden = true;   // voice only: no camera
    if (!S.host || !navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia) bShare.hidden = true;   // only the host shares the screen
    tool(bHand, "hand", S.hand ? "Lower hand" : "Raise hand", S.hand);
    tool(bReact, "smile", "React");
    tool(bChat, "chat", "Chat" + (S.unread ? " (" + S.unread + ")" : ""), S.side === "chat");
    bChat.classList.toggle("has-unread", S.unread > 0);
    tool(bPeople, "users", "People", S.side === "people");
    tool(bRec, "rec", S.rec ? "Stop recording" : "Record", !!S.rec);
    bRec.classList.toggle("is-rec", !!S.rec);
    tool(bVol, "vol", "Volume " + Math.round(VOL * 100) + "%");
    tool(bFull, "full", document.fullscreenElement ? "Exit full screen" : "Full screen");
    tool(bLeave, "leave", "Leave");
  }
  bMic.addEventListener("click", function () {
    if (!S.speaker) return;
    if (!micTrack()) { getMedia().then(function (st) { setLocal(st); S.mic = true; var a = micTrack(); if (a) a.enabled = true; renderTools(); renderLocal(); pushState(); }).catch(function () { toast("Allow your microphone in the browser settings."); }); return; }
    S.mic = !S.mic; micTrack().enabled = S.mic; renderTools(); renderLocal(); pushState();
  });
  bCam.addEventListener("click", function () {
    if (!S.speaker) return;
    if (!camTrack()) { getMedia().then(function (st) { setLocal(st); S.cam = !!camTrack(); applyAll(); renderTools(); renderLocal(); pushState(); if (!camTrack()) toast("No camera found."); }).catch(function () { toast("Allow your camera in the browser settings."); }); return; }
    S.cam = !S.cam; camTrack().enabled = S.cam; applyAll(); renderTools(); renderLocal(); pushState();
  });
  function stopShare() {
    if (S.screen) S.screen.getTracks().forEach(function (t) { t.stop(); });
    S.screen = null; S.share = false; applyAll(); renderTools(); renderLocal(); pushState();
    for (var id in S.peers) bitrate(S.peers[id]);
  }
  bShare.addEventListener("click", function () {
    if (!S.host) return;   // only the host shares the screen
    if (!S.speaker) return;
    if (S.share) return stopShare();
    // At most Full HD (a Retina screen would otherwise be sent at 3K and more, which makes everything lag).
    navigator.mediaDevices.getDisplayMedia({ video: { frameRate: { ideal: 12, max: 15 }, width: { max: 1920 }, height: { max: 1080 } }, audio: false }).then(function (st) {
      var vt = st.getVideoTracks()[0];
      if (vt && "contentHint" in vt) vt.contentHint = "detail";   // tell the encoder it's text / charts, not a film
      S.screen = st; S.share = true; S.shareAt = Date.now();
      st.getVideoTracks()[0].onended = stopShare;
      applyAll(); renderTools(); renderLocal(); pushState();
      for (var id in S.peers) bitrate(S.peers[id]);
    }).catch(function () {});
  });
  bHand.addEventListener("click", function () { S.hand = !S.hand; renderTools(); renderLocal(); pushState(); if (S.hand) toast("Your hand is raised. The host can see it."); });
  var reactPop = $("[data-lv-reactpop]");
  reactPop.innerHTML = ["👍", "👏", "❤️", "😂", "😮", "🎉", "🔥", "🙏"].map(function (e) { return '<button type="button" data-emoji="' + e + '">' + e + "</button>"; }).join("");
  bReact.addEventListener("click", function () { reactPop.hidden = !reactPop.hidden; });
  reactPop.addEventListener("click", function (e) {
    var b = e.target.closest("[data-emoji]"); if (!b) return;
    var emo = b.getAttribute("data-emoji");
    send("*", "react", emo); floatReact("me", emo); reactPop.hidden = true;
  });
  function floatReact(id, emo) {
    var el = tileEl(id) || tileEl("me") || grid;
    var fx = el.querySelector ? el.querySelector(".lv-tile__fx") || el : el;
    var who = id === "me" ? "You" : (S.info[id] && S.info[id].name) || "";
    var s = document.createElement("span"); s.className = "lv-float"; s.innerHTML = esc(emo) + (who && !tileEl(id) ? "<small>" + esc(who) + "</small>" : "");
    s.style.left = (15 + Math.random() * 60) + "%";
    (tileEl(id) ? fx : $(".lv-stage")).appendChild(s);
    setTimeout(function () { s.remove(); }, REDUCED ? 1500 : 3000);
  }
  bVol.addEventListener("click", function () {
    setVol(VOLS[(VOLS.indexOf(VOL) + 1) % VOLS.length]);
    if (actx && actx.state === "suspended") actx.resume().catch(function () {});
    toast("Volume " + Math.round(VOL * 100) + "%" + (VOL > 1.5 ? ". If there's an echo, turn it down or use earphones." : ""));
  });
  bFull.addEventListener("click", function () {
    if (document.fullscreenElement) document.exitFullscreen(); else if (call.requestFullscreen) call.requestFullscreen(); else if (call.webkitRequestFullscreen) call.webkitRequestFullscreen();
  });
  document.addEventListener("fullscreenchange", renderTools);

  // ---------- side panel: chat + people ----------
  var side = $("[data-lv-side]"), chatList = $("[data-lv-chatlist]");
  function openSide(which) {
    S.side = S.side === which ? null : which;
    side.hidden = !S.side;
    app.classList.toggle("has-side", !!S.side);
    Array.prototype.forEach.call(side.querySelectorAll("[data-lv-tab]"), function (t) { t.setAttribute("aria-selected", t.getAttribute("data-lv-tab") === S.side ? "true" : "false"); });
    $("[data-lv-panel=chat]").hidden = S.side !== "chat";
    $("[data-lv-panel=people]").hidden = S.side !== "people";
    if (S.side === "chat") { S.unread = 0; chatList.scrollTop = chatList.scrollHeight; setTimeout(function () { $("[data-lv-chatform] input").focus(); }, 50); }
    renderTools(); layout();
  }
  bChat.addEventListener("click", function () { openSide("chat"); });
  bPeople.addEventListener("click", function () { openSide("people"); });
  $("[data-lv-close]").addEventListener("click", function () { openSide(S.side); });
  side.addEventListener("click", function (e) { var t = e.target.closest("[data-lv-tab]"); if (t && t.getAttribute("data-lv-tab") !== S.side) openSide(t.getAttribute("data-lv-tab")); });
  function addChat(name, text, at, fresh) {
    var li = document.createElement("li");
    var t = new Date(at || Date.now());
    li.innerHTML = '<div class="lv-chat__meta"><b>' + esc(name) + "</b><time>" + t.toLocaleTimeString("en-GB", { hour: "2-digit", minute: "2-digit" }) + '</time></div><p>' + esc(text) + "</p>";
    chatList.appendChild(li);
    chatList.scrollTop = chatList.scrollHeight;
    if (fresh && S.side !== "chat") { S.unread++; renderTools(); toast(name + ": " + String(text).slice(0, 60)); }
  }
  function sysLine(text) { var li = document.createElement("li"); li.className = "lv-chat__sys"; li.textContent = text; chatList.appendChild(li); chatList.scrollTop = chatList.scrollHeight; }
  $("[data-lv-chatform]").innerHTML = '<input name="msg" maxlength="500" placeholder="Message everyone" autocomplete="off"><button type="submit" class="lv-btn lv-btn--send" aria-label="Send">' + ic("send") + "</button>";
  $("[data-lv-chatform]").addEventListener("submit", function (e) {
    e.preventDefault();
    var inp = e.target.msg, text = String(inp.value || "").trim(); if (!text) return;
    inp.value = "";
    addChat("You", text, Date.now(), false);
    send("*", "chat", text).then(function (j) { if (!j.ok) sysLine("Message not sent. Please try again."); });
  });

  // Host and moderators: the people waiting to be let in (from every poll). A toast when someone new is waiting.
  function setWaiting(list) {
    var old = {}, fresh = [];
    (S.waiting || []).forEach(function (w) { old[w.id] = 1; });
    list.forEach(function (w) { if (!old[w.id]) fresh.push(w.name); });
    var changed = list.length !== (S.waiting || []).length || fresh.length > 0;
    S.waiting = list;
    if (fresh.length) toast(fresh.length === 1 ? fresh[0] + " is waiting to join. Open People to let them in." : fresh.length + " people are waiting to join. Open People to let them in.");
    if (changed) renderPeople();
  }
  function renderPeople() {
    var list = Object.keys(S.info).map(function (id) { return S.info[id]; });
    list.sort(function (a, b) { return (b.host - a.host) || ((b.mod || 0) - (a.mod || 0)) || (b.hand - a.hand) || (b.speaker - a.speaker) || (a.joined - b.joined); });
    var me = { id: "me", name: "You" + (S.host ? " (Host)" : S.mod ? " (Moderator)" : ""), host: S.host, mod: S.mod, speaker: S.speaker, hand: S.hand, mic: S.mic && S.speaker };
    var row = function (p) {
      var tags = (p.host ? '<span class="lv-tag lv-tag--host">Host</span>' : "") + (p.mod ? '<span class="lv-tag lv-tag--mod">Moderator</span>' : "") + (!p.host && p.speaker && S.mode === "show" ? '<span class="lv-tag">Speaker</span>' : "") + (p.hand ? '<span class="lv-tag lv-tag--hand">✋ Hand raised</span>' : "");
      var acts = "";
      if (S.mod && !S.host && p.id !== "me" && !p.host && !p.mod) {   // moderators: speaking and hands only
        acts = '<div class="lv-people__acts">' +
          (S.mode === "show" ? (p.speaker ? '<button type="button" data-op="viewer" data-id="' + p.id + '">Make viewer</button>' : '<button type="button" data-op="speaker" data-id="' + p.id + '">Invite to speak</button>') : "") +
          (p.hand ? '<button type="button" data-op="lowerHand" data-id="' + p.id + '">Lower hand</button>' : "") + "</div>";
      }
      if (S.host && p.id !== "me" && !p.host) {
        acts = '<div class="lv-people__acts">' +
          (p.mic ? '<button type="button" data-op="mute" data-id="' + p.id + '">Mute</button>' : "") +
          (p.cam ? '<button type="button" data-op="camOff" data-id="' + p.id + '">Stop video</button>' : "") +
          (S.mode === "show" ? (p.speaker ? '<button type="button" data-op="viewer" data-id="' + p.id + '">Make viewer</button>' : '<button type="button" data-op="speaker" data-id="' + p.id + '">Invite to speak</button>') : "") +
          (p.hand ? '<button type="button" data-op="lowerHand" data-id="' + p.id + '">Lower hand</button>' : "") +
          '<button type="button" class="is-danger" data-op="kick" data-id="' + p.id + '">Remove</button></div>';
      }
      return '<li><span class="lv-people__av">' + esc(initials(p.name)) + '</span><div class="lv-people__main"><b>' + esc(p.name) + "</b>" + tags + acts + '</div><i class="lv-people__mic">' + ic(p.mic ? "mic" : "micOff") + "</i></li>";
    };
    var wl = (S.host || S.mod) ? (S.waiting || []) : [], wait = "";
    if (wl.length) {
      wait = '<li class="lv-wait"><b>Waiting to join (' + wl.length + ')</b>' + (wl.length > 1 ? '<button type="button" data-op="admitAll">Let everyone in</button>' : "") + "</li>" +
        wl.map(function (w) {
          return '<li class="lv-wait__p"><span class="lv-people__av">' + esc(initials(w.name)) + '</span><div class="lv-people__main"><b>' + esc(w.name) + '</b><span class="lv-tag lv-tag--wait">Waiting</span>' +
            '<div class="lv-people__acts"><button type="button" class="is-ok" data-op="admit" data-id="' + esc(w.id) + '">Let in</button><button type="button" class="is-danger" data-op="deny" data-id="' + esc(w.id) + '">Turn away</button></div></div></li>';
        }).join("");
    }
    $("[data-lv-people]").innerHTML = wait + row(me) + list.map(row).join("");
    var hb = $("[data-lv-hostbar]");
    hb.hidden = !S.host;
    if (S.host) hb.innerHTML = '<button type="button" data-op="muteAll">Mute everyone</button><button type="button" data-op="lowerAll">Lower all hands</button><button type="button" data-op="' + (S.locked ? "unlock" : "lock") + '">' + (S.locked ? "Unlock room" : "Lock room") + "</button>";
    var hands = list.filter(function (p) { return p.hand; }).length;
    bPeople.classList.toggle("has-unread", (S.host || S.mod) && (hands > 0 || wl.length > 0));
  }
  $("[data-lv-panel=people]").addEventListener("click", function (e) {
    var b = e.target.closest("[data-op]"); if (!b) return;
    var op = b.getAttribute("data-op"), id = b.getAttribute("data-id");
    if (op === "kick" && !window.confirm("Remove " + ((S.info[id] && S.info[id].name) || "this person") + " from the room?")) return;
    if (op === "admit" || op === "deny" || op === "admitAll") {   // take them off the list straight away; the next poll confirms
      S.waiting = (S.waiting || []).filter(function (w) { return op !== "admitAll" && w.id !== id; }); renderPeople();
    }
    hostOp(op, id);
  });

  // ---------- recording (host): records this browser tab with sound ----------
  bRec.addEventListener("click", function () {
    if (S.rec) { S.rec.stop(); return; }
    if (!navigator.mediaDevices.getDisplayMedia || !window.MediaRecorder) { toast("Recording needs Chrome or Edge on a computer."); return; }
    toast("Choose “This tab” and tick “Share tab audio” to record the session.");
    navigator.mediaDevices.getDisplayMedia({ video: { frameRate: 30 }, audio: true, preferCurrentTab: true, selfBrowserSurface: "include" }).then(function (disp) {
      var ctx = new (window.AudioContext || window.webkitAudioContext)(), dest = ctx.createMediaStreamDestination();
      if (disp.getAudioTracks().length) ctx.createMediaStreamSource(new MediaStream(disp.getAudioTracks())).connect(dest);
      if (micTrack()) ctx.createMediaStreamSource(new MediaStream([micTrack()])).connect(dest);
      var mixed = new MediaStream(disp.getVideoTracks().concat(dest.stream.getAudioTracks()));
      var type = ["video/webm;codecs=vp9,opus", "video/webm;codecs=vp8,opus", "video/webm", "video/mp4"].filter(function (t) { return MediaRecorder.isTypeSupported(t); })[0];
      var rec = new MediaRecorder(mixed, type ? { mimeType: type, videoBitsPerSecond: 2500000 } : undefined), chunks = [];
      rec.ondataavailable = function (e) { if (e.data && e.data.size) chunks.push(e.data); };
      rec.onstop = function () {
        disp.getTracks().forEach(function (t) { t.stop(); }); ctx.close();
        var blob = new Blob(chunks, { type: rec.mimeType || "video/webm" }), a = document.createElement("a"), d = new Date();
        a.href = URL.createObjectURL(blob);
        a.download = "qalbeabbas-live-" + d.toISOString().slice(0, 16).replace(/[-:T]/g, "") + (String(rec.mimeType).indexOf("mp4") >= 0 ? ".mp4" : ".webm");
        document.body.appendChild(a); a.click(); a.remove();
        S.rec = null; renderTools(); toast("Recording saved to your computer.");
      };
      disp.getVideoTracks()[0].onended = function () { if (S.rec) S.rec.stop(); };
      rec.start(1000); S.rec = rec; renderTools(); toast("Recording started.");
    }).catch(function () {});
  });

  // ---------- leave / end ----------
  var leavePop = $("[data-lv-leavepop]");
  bLeave.addEventListener("click", function () { if (S.host) leavePop.hidden = !leavePop.hidden; else leave(); });
  $("[data-lv-justleave]").addEventListener("click", leave);
  $("[data-lv-end]").addEventListener("click", function () { hostOp("end").then(function () { finish("ended-host"); }); });
  document.addEventListener("click", function (e) {
    if (!e.target.closest(".lv-react")) reactPop.hidden = true;
    if (!e.target.closest(".lv-leave")) leavePop.hidden = true;
  });
  function beaconLeave() {
    if (!S.me || S.done) return;
    var body = JSON.stringify(auth({ action: "leave" }));
    if (navigator.sendBeacon) navigator.sendBeacon(API, new Blob([body], { type: "application/json" }));
  }
  function leave() { post(auth({ action: "leave" })).catch(function () {}); finish("left"); }
  function finish(why) {
    if (S.done) return;
    S.done = true;
    if (S.rec) S.rec.stop();
    Object.keys(S.peers).forEach(closePeer);
    if (SF.pc) { try { SF.pc.close(); } catch (x) { /* closed */ } SF.pc = null; }
    if (S.local) S.local.getTracks().forEach(function (t) { t.stop(); });
    if (S.screen) S.screen.getTracks().forEach(function (t) { t.stop(); });
    clearInterval(S.timer);
    if (document.fullscreenElement) document.exitFullscreen();
    document.body.classList.remove("lv-incall");
    call.hidden = true; pre.hidden = true; $("[data-lv-done]").hidden = false;
    var T = { ended: ["The session has ended", "The host ended the live session. Thanks for joining!"], "ended-host": ["You ended the session", "Everyone has left the room."],
      kicked: ["You were removed from the room", "The host removed you from this session."], gone: ["You were disconnected", "Your connection dropped. You can join again."], left: ["You left the room", "Thanks for joining Qalb-E-Abbas Live."] }[why] || ["You left the room", ""];
    $("[data-lv-donetitle]").textContent = T[0]; $("[data-lv-donetext]").textContent = T[1];
  }

  // ---------- toast ----------
  var toastEl = $("[data-lv-toast]"), toastT = null;
  function toast(t) { toastEl.textContent = t; toastEl.classList.add("is-on"); clearTimeout(toastT); toastT = setTimeout(function () { toastEl.classList.remove("is-on"); }, 3500); }

  renderTools();
})();
