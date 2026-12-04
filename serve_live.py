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
