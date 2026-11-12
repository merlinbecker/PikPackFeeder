#!/usr/bin/env bash
# Serielle Konsole des PicPak (115200 Baud). Beenden mit Strg+X (deutsche Tastatur: Strg+] geht schlecht).
# Nutzung: bin/frame-console.sh [--port /dev/ttyACM1]
set -euo pipefail
source "$(dirname "$0")/frame-common.sh"
parse_port_arg "$@"
need_uvx
find_port
echo "Beenden mit Strg+X. Konsole auf $PORT – Befehle z. B. INFO, SETWIFI ADD <ssid> <pass>, SETURL <url>, SETKEY <key>, REFRESH"
exec uvx --from pyserial==3.5 pyserial-miniterm --exit-char 24 --eol CRLF --raw "$PORT" 115200
