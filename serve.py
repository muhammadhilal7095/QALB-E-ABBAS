"""Local preview server with clean URLs: python3 serve.py  →  http://localhost:8080
/services serves services.html, and /services.html redirects to /services (like the live site)."""
import http.server, os, re, socketserver, urllib.parse
import serve_live  # /live room server for local testing when PHP is not installed
import atexit, http.client, shutil, subprocess

# If PHP is installed, the admin and /api pages run for real on a private PHP server (port 8081)
# behind this one. Local data (orders, settings, live sessions…) is kept in .qa-local/.
PHP = next((p for p in [shutil.which("php"), "/opt/homebrew/bin/php", "/usr/local/bin/php", os.path.expanduser("~/.qa-php/php")] if p and os.path.isfile(p)), None)
PHP_PORT = 8081
if PHP:
    _php = subprocess.Popen([PHP, "-S", f"127.0.0.1:{PHP_PORT}", "-t", os.path.dirname(os.path.abspath(__file__))],
                            env={**os.environ, "QA_LOCAL_DATA": os.path.join(os.path.dirname(os.path.abspath(__file__)), ".qa-local")},
                            stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    atexit.register(_php.terminate)

ROOT = os.path.dirname(os.path.abspath(__file__))

class Handler(http.server.SimpleHTTPRequestHandler):
    def __init__(self, *a, **k): super().__init__(*a, directory=ROOT, **k)
    def do_GET(self):
        url = urllib.parse.urlsplit(self.path)
        path = url.path
        if PHP and (path.rstrip("/") == "/admin" or path.startswith("/admin/") and (path.endswith("/") or path.endswith(".php")) or path.endswith(".php")):
            return self.to_php()
        if PHP and path.rstrip("/") == "/free-tools":   # like the live site: the cards are added by api/page.php
            self.path = "/api/page.php?p=free-tools"; return self.to_php()
        m = re.match(r"^/blog-img/([a-z0-9.-]+)$", path)
        if PHP and m:   # like the live .htaccess rule
            self.path = "/api/blog-image.php?f=" + m.group(1); return self.to_php()
        if path == "/api/live.php": return serve_live.live_status(self)
        if path == "/api/news.php": return serve_live.news(self)
        if path == "/api/forecast.php": return serve_live.forecast(self)
        if path == "/api/club-access.php": return serve_live.club_access_get(self)
        if path == "/api/screen.php": return serve_live.screen_get(self)
        if path.rstrip("/") == "/admin" or path.endswith(".php"):
            # The admin and the other PHP pages need PHP, which only runs on the live site (Hostinger).
            body = ("<!doctype html><meta charset=utf-8><title>Admin: live site only</title>"
                    "<body style='font:16px/1.6 system-ui;max-width:560px;margin:80px auto;padding:0 20px;color:#0B1B36'>"
                    "<h1>Install PHP to use the admin locally</h1>"
                    "<p>The admin is written in PHP, and PHP isn't installed on this Mac yet. Do this once in Terminal:</p>"
                    "<pre style='background:#0B1B36;color:#fff;padding:14px;border-radius:10px;white-space:pre-wrap'>/bin/bash -c \"$(curl -fsSL https://raw.githubusercontent.com/Homebrew/install/HEAD/install.sh)\"\nbrew install php</pre>"
                    "<p>Then stop the preview (Ctrl+C) and start it again with <code>python3 serve.py</code>. This page becomes the admin.</p>"
                    "<p><a href='https://www.qalbeabbas.com/admin/' style='color:#1F55E0;font-weight:700'>Open the admin on the live site &rarr;</a></p>"
                    "<p style='color:#64748B'>New admin changes appear there after you push and deploy.<br>"
                    "Locally you can still test the website and the live room: <a href='/live?host=1'>/live?host=1</a> (host) and <a href='/live'>/live</a> (viewer).</p></body>").encode()
            self.send_response(200); self.send_header("Content-Type", "text/html; charset=utf-8")
            self.send_header("Content-Length", str(len(body))); self.end_headers(); self.wfile.write(body); return
        if path.endswith(".html") and not re.match(r"^/(google[0-9a-f]+|yandex_[0-9a-f]+)\.html$", path) and os.path.isfile(os.path.join(ROOT, path.lstrip("/"))):
            clean = "/" if path in ("/index.html",) else path[:-5]
            self.send_response(301); self.send_header("Location", clean + (f"?{url.query}" if url.query else "")); self.end_headers(); return
        if path != "/" and "." not in os.path.basename(path) and os.path.isfile(os.path.join(ROOT, path.strip("/") + ".html")):
            self.path = path.rstrip("/") + ".html" + (f"?{url.query}" if url.query else "")
        target = os.path.join(ROOT, urllib.parse.unquote(self.path.split("?")[0]).lstrip("/"))
        if self.path.split("?")[0] != "/" and not os.path.exists(target):
            # Unknown page: show the custom 404 page with a real 404 status (like the live site).
            body = open(os.path.join(ROOT, "404.html"), "rb").read()
            self.send_response(404); self.send_header("Content-Type", "text/html; charset=utf-8")
            self.send_header("Content-Length", str(len(body))); self.end_headers(); self.wfile.write(body); return
        return super().do_GET()

    def to_php(self):
        """Pass this request to PHP's built-in server and send its answer back."""
        url = urllib.parse.urlsplit(self.path)
        path = url.path
        if path.rstrip("/") == "/admin": path = "/admin/index.php"
        target = path + (f"?{url.query}" if url.query else "")
        body = self.rfile.read(int(self.headers.get("Content-Length") or 0)) if self.command == "POST" else None
        headers = {k: v for k, v in self.headers.items() if k.lower() not in ("host", "connection", "accept-encoding")}
        headers["Host"] = self.headers.get("Host", "localhost:8080")
        try:
            c = http.client.HTTPConnection("127.0.0.1", PHP_PORT, timeout=60)
            c.request(self.command, target, body=body, headers=headers)
            r = c.getresponse(); data = r.read()
        except OSError:
            self.send_error(502, "PHP is starting, refresh in a second"); return
        self.send_response(r.status)
        for k, v in r.getheaders():
            if k.lower() not in ("transfer-encoding", "connection", "content-length", "server", "date"): self.send_header(k, v)
        self.send_header("Content-Length", str(len(data))); self.end_headers(); self.wfile.write(data)

    def do_POST(self):
        path = urllib.parse.urlsplit(self.path).path
        if PHP and (path.endswith(".php") or path.rstrip("/") == "/admin" or path.startswith("/admin/")): return self.to_php()
        if path == "/api/room.php": return serve_live.room_post(self)
        if path == "/api/club-access.php": return serve_live.club_access_post(self)
        if path == "/api/screen.php": return serve_live.screen_post(self)
        self.send_error(501, "Local preview has no PHP")

# Threaded, so one slow or stuck browser connection can't block every other request.
socketserver.ThreadingTCPServer.allow_reuse_address = True
socketserver.ThreadingTCPServer.daemon_threads = True
with socketserver.ThreadingTCPServer(("", 8080), Handler) as httpd:
    print("Serving http://localhost:8080 (clean URLs)")
    print(f"Admin + PHP pages: http://localhost:8080/admin (PHP: {PHP})" if PHP else "PHP not installed: /admin works on the live site only (brew install php)")
    httpd.serve_forever()
