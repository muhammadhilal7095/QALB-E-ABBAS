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
# Certificate for the encrypted (https) remote view
[ -s /etc/qa-screen/cert.pem ] || openssl req -x509 -newkey rsa:2048 -nodes -days 3650 -subj "/CN=qa-screen" -keyout /etc/qa-screen/key.pem -out /etc/qa-screen/cert.pem >/dev/null 2>&1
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
# qa-screen-view: opens the remote view on the internet for 30 minutes (https + password), then closes it by itself.
cat > /usr/local/bin/qa-screen-view <<'EOS'
#!/bin/bash
MIN=${1:-30}
IP=$(curl -fsS https://api.ipify.org 2>/dev/null || hostname -I | awk '{print $1}')
pkill -f "websockify.*0.0.0.0:6443" 2>/dev/null || true
command -v ufw >/dev/null && ufw status 2>/dev/null | grep -q active && ufw allow 6443/tcp >/dev/null
nohup timeout "${MIN}m" websockify --cert /etc/qa-screen/cert.pem --key /etc/qa-screen/key.pem --ssl-only --web /usr/share/novnc 0.0.0.0:6443 127.0.0.1:5900 >/dev/null 2>&1 &
echo
echo "  Open in any browser:  https://$IP:6443/"
echo "  (The browser warns about the certificate: press Advanced → Proceed / Visit this website.)"
echo "  Press Connect. Password:  $(cat /etc/qa-screen/vncpass)"
echo "  This link closes by itself in $MIN minutes. Run  qa-screen-view  again any time."
echo
EOS
chmod 755 /usr/local/bin/qa-screen-view
# Restart the browser every night at 04:30 (server time) to keep it fresh.
echo "30 4 * * * root systemctl restart qa-browser" > /etc/cron.d/qa-screen
systemctl daemon-reload
systemctl enable qa-xvfb qa-desktop qa-vnc qa-novnc qa-browser >/dev/null 2>&1
systemctl restart qa-xvfb; sleep 2; systemctl restart qa-desktop qa-vnc qa-novnc; sleep 3; systemctl restart qa-browser
echo "== 5/5 Done. The live screen is starting."
echo
echo "LAST STEP (once): log in to TradingView on this server."
echo "  1) Open the link below, press Connect and enter the password."
echo "  2) You see this server's screen. In the TradingView window press Sign in and log in with your account."
echo "  3) Close the browser tab. It keeps running 24/7 (Admin → Live room → Broadcast control shows Live)."
sleep 8
/usr/local/bin/qa-screen-view 30
BASH;
echo str_replace('__LINK__', $link, $script);
