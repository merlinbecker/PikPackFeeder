#!/usr/bin/env bash
# Richtet einen geflashten PicPak ein (WLAN, Server-URL, API-Key) – ohne Tastendruck-Akrobatik.
# Die open-picpak-Konsole nimmt nach dem Start nur ein kurzes Fenster lang Befehle an; dieses
# Skript wartet auf das Einstecken, fängt das Fenster ab und sendet die Befehle nacheinander.
#
# Nutzung: bin/frame-setup.sh [--stage dev|prod] [--port /dev/ttyACM1]
# Ablauf:  Skript starten → Eingaben → Rahmen im Download-Modus einstecken (Taste halten).
#          Das Skript startet ihn per esptool neu; nur nach einem echten Neustart öffnet die
#          Firmware die Konsole (Aufwachen aus dem Tiefschlaf per Taste reicht nicht).
set -euo pipefail
source "$(dirname "$0")/frame-common.sh"

stage="dev"
args=()
while [[ $# -gt 0 ]]; do
  case "$1" in
    --stage) stage="$2"; shift 2 ;;
    *) args+=("$1"); shift ;;
  esac
done
parse_port_arg "${args[@]+"${args[@]}"}"
case "$stage" in
  dev) url="https://picpack-dev.meconbe.de/api/device/v1/frame" ;;
  prod) url="https://picpack.meconbe.de/api/device/v1/frame" ;;
  *) die "--stage dev|prod" ;;
esac
need_uvx

read -r -p "WLAN-Name (2,4 GHz): " ssid
read -r -s -p "WLAN-Passwort: " pass; echo
read -r -s -p "API-Key des Rahmens (ppk_…, leer = nicht ändern): " key; echo
[[ "$ssid" != *" "* && "$pass" != *" "* ]] || die "Leerzeichen in WLAN-Name/Passwort werden von der Firmware-Konsole nicht unterstützt"
[[ -z "$key" || "$key" =~ ^ppk_[A-Za-z0-9_-]{43}$ ]] || die "Key hat nicht das Format ppk_ + 43 Zeichen"

echo
echo "Jetzt: Kabel ab, TASTE GEDRÜCKT HALTEN, Kabel einstecken, nach 2–3 s loslassen (Download-Modus) …"

PPF_SSID="$ssid" PPF_PASS="$pass" PPF_KEY="$key" PPF_URL="$url" PPF_PORT="${PORT:-}" \
  exec uvx --from pyserial==3.5 python -u - <<'PY'
import os, re, sys, time, glob, subprocess
import serial

ssid, pw, key, url = (os.environ[k] for k in ("PPF_SSID", "PPF_PASS", "PPF_KEY", "PPF_URL"))
secrets = [s for s in (pw, key) if s]

def mask(text):
    for s in secrets:
        text = text.replace(s, s[:4] + "***" if s.startswith("ppk_") else "***")
    return text

def picpak_ports():
    ports = []
    for dev in glob.glob("/dev/ttyACM*"):
        props = subprocess.run(["udevadm", "info", "-q", "property", dev], capture_output=True, text=True).stdout
        if "ID_VENDOR_ID=303a" in props:
            ports.append(dev)
    return ports

fixed = os.environ.get("PPF_PORT") or None
deadline = time.time() + 180
port = None
while time.time() < deadline:
    p = [fixed] if fixed and os.path.exists(fixed) else picpak_ports()
    if p:
        port = p[0]; break
    time.sleep(0.2)
if not port:
    sys.exit("FEHLER: kein PicPak innerhalb von 3 Minuten gefunden (Download-Modus: Taste halten beim Einstecken)")
print(f"Rahmen erkannt auf {port} – starte ihn neu, damit sich die Konsole öffnet …")
# 1) Echter Neustart aus dem Download-Modus heraus (hard reset über USB-Serial-JTAG)
subprocess.run(["uvx", "esptool@5.6.0", "--chip", "esp32c3", "--port", port, "--after", "hard-reset", "read-mac"],
               stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
# nach dem Reset meldet sich das Gerät neu am USB an
time.sleep(1.5)
t0 = time.time()
while time.time() - t0 < 20:
    p = [fixed] if fixed and os.path.exists(fixed) else picpak_ports()
    if p:
        port = p[0]; break
    time.sleep(0.1)
print(f"Firmware startet auf {port} (Startbildschirm kann ~20 s dauern) …")

# 2) Port öffnen, sobald möglich, und so lange Enter senden, bis der Prompt erscheint
s = None
for _ in range(100):
    try:
        s = serial.Serial(port, 115200, timeout=0.2, write_timeout=1); break
    except Exception:
        time.sleep(0.1)
if s is None:
    sys.exit("FEHLER: Port ließ sich nicht öffnen")

buf = ""
start = time.time()
while time.time() - start < 90:
    try:
        s.write(b"\r\n")
    except Exception:
        pass
    chunk = s.read(4096).decode(errors="replace")
    buf += chunk
    if "> " in buf or "\n>" in buf:
        break
    time.sleep(0.3)
else:
    print(mask(buf[-1500:]))
    sys.exit("FEHLER: Konsole hat sich nicht gemeldet. Rahmen erneut ab- und einstecken und Skript neu starten.")
print("Konsole offen.\n")

def cmd(line, wait_for=(r"\nOK", r"\nERR", r"connected", r"failed"), timeout=40):
    s.reset_input_buffer()
    s.write((line + "\r\n").encode())
    out, t0 = "", time.time()
    while time.time() - t0 < timeout:
        out += s.read(4096).decode(errors="replace")
        if any(re.search(p, out, re.I) for p in wait_for) and out.rstrip().endswith(">"):
            break
    shown = mask(out).replace("\r", "")
    print(f"$ {mask(line)}\n{shown.strip()}\n")
    return out

r = cmd(f"NET TRY {ssid} {pw}", timeout=60)
if "connected" not in r:
    reasons = re.findall(r"reason=\d+", r)
    print("WLAN-Test fehlgeschlagen.", "Gründe: " + ", ".join(reasons) if reasons else "")
    print("Häufig: 15/204 = Passwort falsch, 201 = Netz nicht gefunden, 2/202 = Anmeldung abgelehnt.")
    sys.exit(1)
cmd(f"SETWIFI ADD {ssid} {pw}")
cmd(f"SETURL {url}")
if key:
    cmd(f"SETKEY {key}")
cmd("INFO", wait_for=(r"config",), timeout=10)
print("Starte ersten Abruf (REFRESH) – Log der nächsten 60 s:\n")
s.write(b"REFRESH\r\n")
t0, log = time.time(), ""
while time.time() - t0 < 60:
    log += s.read(4096).decode(errors="replace")
for l in mask(log).splitlines():
    if re.search(r"ppf|wifi_try|reason|POLICY|connected|keep-awake", l):
        print(l.strip()[:200])
PY
