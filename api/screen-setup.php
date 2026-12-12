<?php
/* Setup for "your own cloud screen server" (Admin → Live room → Your own cloud screen server).
   curl -fsSL "https://www.qalbeabbas.com/api/screen-setup.php?k=KEY" | sudo bash
   Turns a fresh Ubuntu cloud server into the always-on screen computer: a virtual screen (Xvfb),
   Chrome/Chromium showing TradingView, and the live-screen page sharing that screen to the website.
   Everything restarts by itself (systemd). The TradingView login is done once by the owner through
   a private remote view (noVNC over an SSH tunnel); no TradingView password ever reaches this website. */
declare(strict_types=1);
require __DIR__ . '/_lib.php';

qa_rate_limit('screen-setup', 20, 3600);
$k = (string)($_GET['k'] ?? '');
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
if (!qa_screen_key_ok($k)) { http_response_code(403); echo "echo 'This setup link is not valid any more. Copy a new command from Admin → Live room.' >&2; exit 1\n"; exit; }
$link = QA_SITE . '/admin/screen-host#key=' . $k;
$script = <<<'BASH'
#!/bin/bash
# Qalb-E-Abbas cloud screen server. Ubuntu 22.04 / 24.04 (x86 or ARM). Run as root.
set -euo pipefail
LINK="__LINK__"
[ "$(id -u)" = 0 ] || { echo "Please run with sudo."; exit 1; }
export DEBIAN_FRONTEND=noninteractive
echo "== 1/5 Installing the virtual screen and remote view…"
apt-get update -q
apt-get install -y -q xvfb x11vnc openbox novnc websockify dbus-x11 curl ca-certificates openssl fonts-noto fonts-noto-color-emoji >/dev/null
echo "== 2/5 Installing the browser…"
ARCH=$(dpkg --print-architecture)
if [ "$ARCH" = amd64 ]; then
  curl -fsSL -o /tmp/chrome.deb https://dl.google.com/linux/direct/google-chrome-stable_current_amd64.deb
  apt-get install -y -q /tmp/chrome.deb >/dev/null; BROWSER=/usr/bin/google-chrome
else
  snap install chromium >/dev/null; BROWSER=/snap/bin/chromium
fi
echo "== 3/5 Creating the screen user…"
id -u qascreen >/dev/null 2>&1 || useradd -m -s /bin/bash qascreen
H=/home/qascreen
mkdir -p /etc/qa-screen && chmod 700 /etc/qa-screen
[ -s /etc/qa-screen/vncpass ] || openssl rand -base64 24 | tr -dc 'A-Za-z0-9' | cut -c1-8 > /etc/qa-screen/vncpass
VNCPASS=$(cat /etc/qa-screen/vncpass)
sudo -u qascreen mkdir -p $H/.vnc $H/screen-profile
sudo -u qascreen x11vnc -storepasswd "$VNCPASS" $H/.vnc/passwd >/dev/null
echo "${LINK##*#key=}" > /etc/qa-screen/key; chmod 600 /etc/qa-screen/key
# Certificate for the encrypted (https) screen view: a real one from Let's Encrypt for <ip>.sslip.io (no browser
# warning, so it opens inside the admin), otherwise one made here (the browser then shows a warning).
IP=$(curl -fsS https://api.ipify.org 2>/dev/null || hostname -I | awk '{print $1}')
TLSHOST="$(echo "$IP" | tr . -).sslip.io"
if command -v ufw >/dev/null && ufw status 2>/dev/null | grep -q "Status: active"; then ufw allow 80/tcp >/dev/null; ufw allow 6443/tcp >/dev/null; fi
if [ ! -s "/etc/letsencrypt/live/$TLSHOST/fullchain.pem" ]; then
  apt-get install -y -q certbot >/dev/null 2>&1 || true
  certbot certonly --standalone -d "$TLSHOST" --non-interactive --agree-tos --register-unsafely-without-email -q >/dev/null 2>&1 || true
fi
if [ -s "/etc/letsencrypt/live/$TLSHOST/fullchain.pem" ]; then
  ln -sf "/etc/letsencrypt/live/$TLSHOST/fullchain.pem" /etc/qa-screen/cert.pem
  ln -sf "/etc/letsencrypt/live/$TLSHOST/privkey.pem" /etc/qa-screen/key.pem
  echo "$TLSHOST" > /etc/qa-screen/tlshost; echo 1 > /etc/qa-screen/trusted
else
  [ -s /etc/qa-screen/cert.pem ] || openssl req -x509 -newkey rsa:2048 -nodes -days 3650 -subj "/CN=qa-screen" -keyout /etc/qa-screen/key.pem -out /etc/qa-screen/cert.pem >/dev/null 2>&1
  echo "$IP" > /etc/qa-screen/tlshost; echo 0 > /etc/qa-screen/trusted
fi
cat > /usr/local/bin/qa-screen-browser <<EOS
#!/bin/bash
# Opens the live-screen page, then TradingView in front of it. Restarted by systemd if it closes.
B="$BROWSER"
P="$H/screen-profile"
F="--user-data-dir=\$P --auto-select-desktop-capture-source=Entire\ screen --password-store=basic --no-first-run --no-default-browser-check --disable-dev-shm-usage --disable-background-timer-throttling --disable-renderer-backgrounding --disable-backgrounding-occluded-windows --window-position=0,0 --window-size=1920,1080 --start-maximized"
rm -f "\$P/SingletonLock" "\$P/SingletonSocket" "\$P/SingletonCookie"
eval "\"\$B\" \$F --new-window \"$LINK\"" &
MAIN=\$!
sleep 10
eval "\"\$B\" \$F --new-window https://www.tradingview.com/chart/"
wait \$MAIN
EOS
chmod 755 /usr/local/bin/qa-screen-browser
echo "== 4/5 Setting up services (they start by themselves after a restart)…"
unit() { cat > /etc/systemd/system/$1.service; }
unit qa-xvfb <<EOS
[Unit]
Description=Qalb-E-Abbas virtual screen
[Service]
User=qascreen
ExecStart=/usr/bin/Xvfb :1 -screen 0 1920x1080x24 -nolisten tcp
Restart=always
[Install]
WantedBy=multi-user.target
EOS
unit qa-desktop <<EOS
[Unit]
Description=Qalb-E-Abbas window manager
After=qa-xvfb.service
Requires=qa-xvfb.service
[Service]
User=qascreen
Environment=DISPLAY=:1
ExecStartPre=/bin/sleep 2
ExecStart=/usr/bin/openbox
Restart=always
[Install]
WantedBy=multi-user.target
EOS
unit qa-browser <<EOS
[Unit]
Description=Qalb-E-Abbas TradingView live screen
After=qa-desktop.service network-online.target
Requires=qa-xvfb.service
[Service]
User=qascreen
Environment=DISPLAY=:1
Environment=HOME=$H
ExecStartPre=/bin/sleep 4
ExecStart=/usr/local/bin/qa-screen-browser
Restart=always
RestartSec=15
[Install]
WantedBy=multi-user.target
EOS
unit qa-vnc <<EOS
[Unit]
Description=Qalb-E-Abbas private remote view (this server only)
After=qa-xvfb.service
[Service]
User=qascreen
ExecStart=/usr/bin/x11vnc -display :1 -rfbauth $H/.vnc/passwd -localhost -forever -shared -quiet
Restart=always
RestartSec=5
[Install]
WantedBy=multi-user.target
EOS
unit qa-novnc <<EOS
[Unit]
Description=Qalb-E-Abbas remote view in the browser (through an SSH tunnel only)
After=qa-vnc.service
[Service]
User=qascreen
ExecStart=/usr/bin/websockify --web /usr/share/novnc 127.0.0.1:6080 127.0.0.1:5900
Restart=always
RestartSec=5
[Install]
WantedBy=multi-user.target
EOS
# The remote-view page has a different name on some Ubuntu versions: open it at http://localhost:6080/ on every version.
NOVNC_PAGE=vnc.html
for f in vnc.html vnc_lite.html vnc_auto.html; do [ -f /usr/share/novnc/$f ] && { NOVNC_PAGE=$f; break; }; done
ln -sf /usr/share/novnc/$NOVNC_PAGE /usr/share/novnc/index.html
# qa-screen-view (backup): opens the screen view on the internet for 30 minutes with a new password, then closes it.
cat > /usr/local/bin/qa-screen-view <<'EOS'
#!/bin/bash
MIN=${1:-30}
HOST=$(cat /etc/qa-screen/tlshost 2>/dev/null || hostname -I | awk '{print $1}')
PASS=$(openssl rand -hex 4)
echo "$PASS" > /etc/qa-screen/vncpass
x11vnc -storepasswd "$PASS" /home/qascreen/.vnc/passwd >/dev/null 2>&1; chown qascreen: /home/qascreen/.vnc/passwd
systemctl restart qa-vnc; sleep 1
pkill -f "websockify.*0.0.0.0:6443" 2>/dev/null || true
nohup timeout "${MIN}m" websockify --cert /etc/qa-screen/cert.pem --key /etc/qa-screen/key.pem --ssl-only --web /usr/share/novnc 0.0.0.0:6443 127.0.0.1:5900 >/dev/null 2>&1 &
echo
echo "  Open in any browser:  https://$HOST:6443/"
[ "$(cat /etc/qa-screen/trusted 2>/dev/null)" = 1 ] || echo "  (Certificate warning: click the page and type  thisisunsafe  or press Advanced → Proceed.)"
echo "  Press Connect. Password:  $PASS"
echo "  Closes by itself in $MIN minutes. (Easier: Admin → Live room → TradingView → Open TradingView here.)"
echo
EOS
chmod 755 /usr/local/bin/qa-screen-view
# qa-screen-agent: checks in with the website every ~10 s. Opens this server's screen inside Admin → Live room →
# TradingView when asked (new password each time; closed again afterwards) and restarts the browser when asked.
cat > /usr/local/bin/qa-screen-agent <<'EOS'
#!/bin/bash
API="https://www.qalbeabbas.com/api/screen.php"
KEY=$(cat /etc/qa-screen/key)
LASTR=""; OPEN=0; EXTRA=""
open_view() {
  PASS=$(openssl rand -hex 4)
  echo "$PASS" > /etc/qa-screen/vncpass
  x11vnc -storepasswd "$PASS" /home/qascreen/.vnc/passwd >/dev/null 2>&1; chown qascreen: /home/qascreen/.vnc/passwd
  systemctl restart qa-vnc; sleep 1
  pkill -f "websockify.*0.0.0.0:6443" 2>/dev/null
  setsid websockify --cert /etc/qa-screen/cert.pem --key /etc/qa-screen/key.pem --ssl-only --web /usr/share/novnc 0.0.0.0:6443 127.0.0.1:5900 </dev/null >/dev/null 2>&1 &
  TR=false; [ "$(cat /etc/qa-screen/trusted 2>/dev/null)" = 1 ] && TR=true
  EXTRA=",\"viewUrl\":\"https://$(cat /etc/qa-screen/tlshost):6443/\",\"viewPass\":\"$PASS\",\"trusted\":$TR"
  OPEN=1
}
close_view() {
  pkill -f "websockify.*0.0.0.0:6443" 2>/dev/null
  x11vnc -storepasswd "$(openssl rand -hex 8)" /home/qascreen/.vnc/passwd >/dev/null 2>&1; systemctl restart qa-vnc
  EXTRA=",\"viewClosed\":true"; OPEN=0
}
while true; do
  BR=$(systemctl is-active qa-browser 2>/dev/null)
  R=$(curl -fsS -m 15 -H "Content-Type: application/json" -H "Origin: https://www.qalbeabbas.com" -d "{\"action\":\"agent\",\"host\":\"$KEY\",\"browser\":\"$BR\"$EXTRA}" "$API" 2>/dev/null) && EXTRA=""
  if [ -n "$R" ]; then
    RS=$(echo "$R" | grep -o '"restart":[0-9]*' | cut -d: -f2)
    if [ -z "$LASTR" ]; then LASTR="$RS"
    elif [ "$RS" != "$LASTR" ]; then LASTR="$RS"; systemctl restart qa-xvfb; sleep 2; systemctl restart qa-desktop qa-vnc; sleep 2; systemctl restart qa-browser; fi
    if echo "$R" | grep -q '"view":true'; then
      if [ $OPEN = 0 ] || ! pgrep -f "websockify.*0.0.0.0:6443" >/dev/null; then open_view; fi
    elif [ $OPEN = 1 ]; then close_view; fi
  fi
  sleep 8
done
EOS
chmod 755 /usr/local/bin/qa-screen-agent
unit qa-agent <<EOS
[Unit]
Description=Qalb-E-Abbas screen helper (admin controls)
After=network-online.target qa-xvfb.service
[Service]
ExecStart=/usr/local/bin/qa-screen-agent
Restart=always
RestartSec=10
[Install]
WantedBy=multi-user.target
EOS
# Restart the browser every night at 04:30 (server time) to keep it fresh.
echo "30 4 * * * root systemctl restart qa-browser" > /etc/cron.d/qa-screen
systemctl daemon-reload
systemctl enable qa-xvfb qa-desktop qa-vnc qa-novnc qa-browser qa-agent >/dev/null 2>&1
systemctl restart qa-xvfb; sleep 2; systemctl restart qa-desktop qa-vnc qa-novnc; sleep 3; systemctl restart qa-browser qa-agent
echo "== 5/5 Done. The live screen is starting."
echo
echo "LAST STEP (once): log in to TradingView from your admin."
echo "  Open  www.qalbeabbas.com/admin  → Live room → TradingView → press  Open TradingView here."
echo "  This server's screen opens inside the admin: press Sign in in TradingView and log in with your account."
echo "  Then press Close. It keeps running 24/7 and shows live on your website."
if [ "$(cat /etc/qa-screen/trusted)" = 1 ]; then echo "  (Secure certificate: OK)"; else echo "  (Note: no secure certificate yet, so the admin opens the screen in a new tab with a browser warning; type  thisisunsafe  there.)"; fi
BASH;
echo str_replace('__LINK__', $link, $script);
