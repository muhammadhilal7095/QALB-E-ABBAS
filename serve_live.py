import urllib.parse
"""Local preview only: an in-memory copy of api/room.php + api/live.php (same protocol), so /live
works with `python3 serve.py` (no PHP on this computer). On the live site PHP handles these.
Any ?host=… value makes you the host locally."""
import json, os, sys, time, secrets, threading, hashlib
MODE = os.environ.get("LIVE_MODE", "show")  # LIVE_MODE=meeting python3 serve.py → everyone on camera
L = threading.Lock()
def fresh(): return {"peers": {}, "msgs": [], "seq": 0, "locked": False, "ended": False, "started": int(time.time()), "kicked": []}
R = fresh()
def pub(p): return {k: p[k] for k in ("id","name","host","speaker","hand","mic","cam","share","joined")}
def push(frm, to, typ, data=None, name=""):
    R["seq"] += 1; R["msgs"].append({"seq": R["seq"], "from": frm, "to": to, "type": typ, "data": data, "name": name, "at": int(time.time())})
    R["msgs"] = R["msgs"][-400:]
def sweep():
    for i, p in list(R["peers"].items()):
        if p["seen"] < time.time() - 20: del R["peers"][i]; push(i, "*", "left", None, p["name"])
def auth(b):
    p = R["peers"].get(str(b.get("id","")))
    return p if p and p["secret"] == hashlib.sha256(str(b.get("secret","")).encode()).hexdigest() else None

def _j(s, code, o):
    d = json.dumps(o).encode(); s.send_response(code); s.send_header("Content-Type", "application/json"); s.send_header("Content-Length", str(len(d))); s.end_headers(); s.wfile.write(d)

def live_status(s):
    with L: n = len(R["peers"]); host = any(p["host"] for p in R["peers"].values())
    return _j(s, 200, {"ok": True, "live": n > 0 and host, "title": "Qalb-E-Abbas Live (local test)", "next": None, "inRoom": n, "mode": MODE})

def room_post(s):
        b = json.loads(s.rfile.read(int(s.headers.get("Content-Length", 0))) or b"{}"); a = b.get("action")
        with L:
            global R
            if a == "join":
                isHost = bool(b.get("host")); sweep()
                if not R["peers"]: R = fresh()
                if not isHost and R["locked"]: return _j(s, 423, {"ok": False, "error": "The host has locked the room. Please try again later."})
                sec = secrets.token_hex(16); i = secrets.token_hex(6); name = b.get("name","")[:40] + (" (Host)" if isHost else "")
                if isHost: R["ended"] = False
                R["peers"][i] = {"id": i, "secret": hashlib.sha256(sec.encode()).hexdigest(), "name": name, "host": isHost, "speaker": isHost or MODE == "meeting", "hand": False, "mic": False, "cam": False, "share": False, "seen": time.time(), "joined": time.time()}
                since = R["seq"] + 1; push(i, "*", "joined", None, name)
                return _j(s, 200, {"ok": True, "id": i, "secret": sec, "host": isHost, "speaker": isHost or MODE == "meeting", "mode": MODE, "title": "Live trading session",
                    "ice": [{"urls": ["stun:stun.l.google.com:19302"]}], "since": since, "chat": [m for m in R["msgs"] if m["type"] == "chat"][-60:],
                    "peers": [pub(p) for p in R["peers"].values()], "locked": R["locked"], "started": R["started"]})
            if a == "poll":
                me = R["peers"].get(str(b.get("id","")))
                if not me: return _j(s, 410, {"ok": False, "gone": True, "kicked": b.get("id") in R["kicked"], "ended": R["ended"]})
                me["seen"] = time.time(); sweep(); since = int(b.get("since", 0))
                msgs = [m for m in R["msgs"] if m["seq"] >= since and m["from"] != me["id"] and m["to"] in ("*", me["id"])]
                return _j(s, 200, {"ok": True, "next": R["seq"] + 1, "msgs": msgs, "peers": [pub(p) for p in R["peers"].values()], "locked": R["locked"], "ended": R["ended"], "mode": MODE})
            p = auth(b)
            if not p: return _j(s, 410, {"ok": False})
            if a == "send":
                t = b.get("type"); to = b.get("to","*")
                if t in ("chat","react"): to = "*"
                if to != "*" and to not in R["peers"]: return _j(s, 410, {"ok": False})
                push(p["id"], to, t, b.get("data"), p["name"]); return _j(s, 200, {"ok": True})
            if a == "state":
                for k in ("hand","mic","cam","share"):
                    if k in b: p[k] = bool(b[k])
                if not p["speaker"]: p["mic"] = p["cam"] = p["share"] = False
                push(p["id"], "*", "state"); return _j(s, 200, {"ok": True})
            if a == "host":
                if not p["host"]: return _j(s, 403, {"ok": False, "error": "Only the host can do this."})
                op = b.get("op"); tg = b.get("target",""); t = R["peers"].get(tg)
                if op in ("mute","camOff") and t: push(p["id"], tg, "cmd", op)
                elif op == "muteAll": [push(p["id"], x, "cmd", "mute") for x in R["peers"] if x != p["id"]]
                elif op == "speaker" and t: t["speaker"] = True; t["hand"] = False; push(p["id"], tg, "cmd", "speaker"); push(p["id"], "*", "state")
                elif op == "viewer" and t: t["speaker"] = False; t["mic"] = t["cam"] = t["share"] = False; push(p["id"], tg, "cmd", "viewer"); push(p["id"], "*", "state")
                elif op == "lowerHand" and t: t["hand"] = False; push(p["id"], "*", "state")
                elif op == "kick" and t: del R["peers"][tg]; R["kicked"].append(tg); push(p["id"], "*", "left", None, t["name"])
                elif op in ("lock","unlock"): R["locked"] = op == "lock"; push(p["id"], "*", "state")
                elif op == "end": R["ended"] = True; R["peers"] = {}; push(p["id"], "*", "ended")
                return _j(s, 200, {"ok": True})
            if a == "leave": del R["peers"][p["id"]]; push(p["id"], "*", "left", None, p["name"]); return _j(s, 200, {"ok": True})
        return _j(s, 400, {"ok": False})


# ---- /api/news.php for the local preview: latest Yahoo Finance headlines (title + link) from
# Google News' public RSS feed, cached 15 minutes. Same output as api/news.php on the live site.
import time as _t, urllib.request as _u, xml.etree.ElementTree as _ET, email.utils as _eu, re as _re
_NEWS = {"at": 0, "items": []}
def news(s):
    if _t.time() - _NEWS["at"] > 900:
        try:
            req = _u.Request("https://news.google.com/rss/search?q=site:finance.yahoo.com+when:1d&hl=en-US&gl=US&ceid=US:en", headers={"User-Agent": "qalbeabbas-site/1.0"})
            root = _ET.fromstring(_u.urlopen(req, timeout=8).read())
            rows = []
            for it in root.iter("item"):
                t = _re.sub(r"\s+-\s+Yahoo!?(\s+Finance)?(\s+[A-Z][A-Za-z]+)?\s*$", "", (it.findtext("title") or "").strip())
                u = it.findtext("link") or ""
                try: at = _eu.parsedate_to_datetime(it.findtext("pubDate")).timestamp()
                except Exception: at = 0
                if t and u.startswith("https://") and at > _t.time() - 2 * 86400: rows.append((at, {"t": t[:160], "u": u, "s": ""}))
            rows.sort(key=lambda r: -r[0])
            if rows: _NEWS.update(at=_t.time(), items=[r[1] for r in rows[:15]])
        except Exception: _NEWS["at"] = _t.time() - 780
    return _j(s, 200, {"ok": bool(_NEWS["items"]), "items": _NEWS["items"]})


# ---- /api/club-access.php for the local preview (no PHP): test members only.
#   Member ID DEMO-BASIC, DEMO-ADVANCE or DEMO-PREMIUM with email demo@example.com
def club_access_get(s):
    q = urllib.parse.parse_qs(urllib.parse.urlsplit(s.path).query); t = (q.get("t") or [""])[0]
    plan = t[5:] if t.startswith("demo.") else ""
    if plan not in ("basic", "advance", "premium"): return _j(s, 200, {"ok": False})
    return _j(s, 200, {"ok": True, "plan": plan, "planName": plan.title(), "name": "Demo", "memberId": "DEMO-" + plan.upper(), "token": t})
def club_access_post(s):
    b = json.loads(s.rfile.read(int(s.headers.get("Content-Length", 0))) or b"{}")
    mid = str(b.get("memberId", "")).strip().upper(); em = str(b.get("email", "")).strip().lower()
    plan = mid[5:].lower() if mid.startswith("DEMO-") else ""
    if plan not in ("basic", "advance", "premium") or em != "demo@example.com":
        return _j(s, 200, {"ok": False, "error": "Local preview: use Member ID DEMO-BASIC, DEMO-ADVANCE or DEMO-PREMIUM with demo@example.com."})
    return _j(s, 200, {"ok": True, "plan": plan, "planName": plan.title(), "name": "Demo", "memberId": mid, "token": "demo." + plan})


# ---- /api/forecast.php for the local preview (no PHP): sample cards so the layout can be checked.
# On the live site the team enters the real forecast in Admin → Members → Long-term forecast.
def forecast(s):
    items = [
        {"k": "gold", "name": "Gold", "pair": "XAU / USD", "dir": "up", "low": "SAMPLE", "high": "SAMPLE", "target": "SAMPLE", "note": "Local preview sample. Enter the real forecast in the admin on the live site."},
        {"k": "btc", "name": "Bitcoin", "pair": "BTC / USD", "dir": "down", "low": "SAMPLE", "high": "SAMPLE", "target": "", "note": "Local preview sample."},
        {"k": "oil", "name": "Crude oil", "pair": "OIL / USD", "dir": "side", "low": "", "high": "", "target": "SAMPLE", "note": ""},
    ]
    return _j(s, 200, {"ok": True, "updated": "", "items": items})


# ---- /api/screen.php for the local preview: "Show my TradingView" (admin screen share → members).
# Same protocol as api/screen.php. Any host value is the host locally; club token "demo.<plan>" is a member.
SC = {"peers": {}, "msgs": [], "seq": 0}
SCS = {"paused": False, "restartAt": 0}   # local test: POST {action:"test", paused|restart} plays the admin buttons
def _sc_push(frm, to, typ, data=None):
    SC["seq"] += 1; SC["msgs"].append({"seq": SC["seq"], "from": frm, "to": to, "type": typ, "data": data, "name": "", "at": int(time.time())})
    SC["msgs"] = [m for m in SC["msgs"] if m["at"] >= time.time() - 60][-400:]
def _sc_sweep():
    for i, p in list(SC["peers"].items()):
        if p["seen"] < time.time() - 20: del SC["peers"][i]; _sc_push(i, "*", "left")
def _sc_host(): return next((i for i, p in SC["peers"].items() if p["host"]), None)
def screen_get(s):
    with L: _sc_sweep(); h = _sc_host(); n = sum(1 for p in SC["peers"].values() if not p["host"])
    return _j(s, 200, {"ok": True, "live": bool(h), "paused": bool(h) and SCS["paused"], "viewers": n})
def screen_post(s):
    global SC
    b = json.loads(s.rfile.read(int(s.headers.get("Content-Length", 0))) or b"{}"); a = b.get("action")
    with L:
        _sc_sweep()
        if a == "test":
            if "paused" in b: SCS["paused"] = bool(b["paused"])
            if b.get("restart"): SCS["restartAt"] = int(time.time())
            return _j(s, 200, {"ok": True})
        if a == "log": return _j(s, 200, {"ok": True})
        if a == "join":
            isHost = bool(b.get("host")); club = str(b.get("club", "")); dest = str(b.get("dest", "stock"))
            if not isHost and dest != "open" and not (club.startswith("demo.") and club[5:] in ("basic", "advance", "premium")):
                return _j(s, 403, {"ok": False, "signin": True, "error": "Please sign in with your Stock Market Club Member ID to watch."})
            if isHost: SC = {"peers": {}, "msgs": [], "seq": 0}
            elif not _sc_host(): return _j(s, 423, {"ok": False, "error": "The live screen is off right now."})
            sec = secrets.token_hex(16); i = secrets.token_hex(6)
            SC["peers"][i] = {"id": i, "secret": hashlib.sha256(sec.encode()).hexdigest(), "name": "Host" if isHost else ("Guest" if dest == "open" else "Demo · " + club[5:].upper()), "host": isHost, "dest": dest, "seen": time.time()}
            since = SC["seq"] + 1; _sc_push(i, "*", "joined")
            return _j(s, 200, {"ok": True, "id": i, "secret": sec, "host": isHost, "hostId": _sc_host(), "since": since, "ice": [{"urls": ["stun:stun.l.google.com:19302"]}], "paused": SCS["paused"], "restartAt": SCS["restartAt"]})
        p = SC["peers"].get(str(b.get("id", "")))
        if not p or p["secret"] != hashlib.sha256(str(b.get("secret", "")).encode()).hexdigest(): return _j(s, 410, {"ok": False, "gone": True})
        p["seen"] = time.time()
        if a == "poll":
            since = int(b.get("since", 0))
            msgs = [m for m in SC["msgs"] if m["seq"] >= since and m["from"] != p["id"] and m["to"] in ("*", p["id"])]
            out = {"ok": True, "next": SC["seq"] + 1, "msgs": msgs, "hostId": _sc_host(), "paused": SCS["paused"], "restartAt": SCS["restartAt"]}
            if p["host"]: out["viewers"] = [{"id": x["id"], "name": x["name"]} for x in SC["peers"].values() if not x["host"]]
            return _j(s, 200, out)
        if a == "send":
            to = str(b.get("to", ""))
            if b.get("type") not in ("offer", "answer", "ice", "restart") or to not in SC["peers"] or (not p["host"] and to != _sc_host()): return _j(s, 410, {"ok": False})
            _sc_push(p["id"], to, b.get("type"), b.get("data")); return _j(s, 200, {"ok": True})
        if a in ("leave", "stop"):
            if p["host"]: SC = {"peers": {}, "msgs": [], "seq": 0}
            else: del SC["peers"][p["id"]]; _sc_push(p["id"], "*", "left")
            return _j(s, 200, {"ok": True})
    return _j(s, 400, {"ok": False})
