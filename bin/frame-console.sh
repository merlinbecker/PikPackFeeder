#!/usr/bin/env bash
# Serielle Konsole des PicPak (115200 Baud). Beenden mit Strg+].
# Nutzung: bin/frame-console.sh [--port /dev/ttyACM1]
set -euo pipefail
source "$(dirname "$0")/frame-common.sh"
parse_port_arg "$@"
need_uvx
find_port
echo "Konsole auf $PORT – Befehle z. B. INFO, SETWIFI ADD <ssid> <pass>, SETURL <url>, SETKEY <key>, REFRESH"
exec uvx --from pyserial==3.5 pyserial-miniterm --eol CRLF --raw "$PORT" 115200
