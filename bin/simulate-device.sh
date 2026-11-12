#!/usr/bin/env bash
# Geräte-Simulator (lokal, nur curl): verhält sich wie die angepasste Rahmen-Firmware.
# Nutzung:
#   bin/simulate-device.sh --stage dev --key ppk_... [--battery 3900] [--fw 1.0.0] [--now "+61 minutes"]
#   --now wird als X-Debug-Now gesendet und nur auf Stages mit debug=true ausgewertet.
set -euo pipefail

stage="dev"; key=""; battery=""; fw="sim-1.0"; now=""; reset_etag=0
while [[ $# -gt 0 ]]; do
  case "$1" in
    --stage) stage="$2"; shift 2 ;;
    --key) key="$2"; shift 2 ;;
    --battery) battery="$2"; shift 2 ;;
    --fw) fw="$2"; shift 2 ;;
    --now) now="$2"; shift 2 ;;
    --reset) reset_etag=1; shift ;;
    -h|--help) sed -n '2,6p' "$0"; exit 0 ;;
    *) echo "Unbekannte Option: $1" >&2; exit 1 ;;
  esac
done

case "$stage" in
  dev) base="https://picpack-dev.meconbe.de" ;;
  prod) base="https://picpack.meconbe.de" ;;
  http*) base="$stage" ;;
  *) echo "--stage dev|prod|<url>" >&2; exit 1 ;;
esac
[[ -n "$key" ]] || { echo "--key fehlt" >&2; exit 1; }

state_dir="$(cd "$(dirname "$0")/.." && pwd)/.sim-state"
mkdir -p "$state_dir"
hint="${key:0:12}"
etag_file="$state_dir/$hint.etag"
frame_file="$state_dir/$hint.frame.bin"
[[ $reset_etag -eq 1 ]] && rm -f "$etag_file"

args=(-sS -o "$state_dir/body.tmp" -D "$state_dir/headers.tmp" -w '%{http_code}'
      -H "Authorization: Bearer $key" -H "X-Firmware-Version: $fw")
[[ -n "$battery" ]] && args+=(-H "X-Battery-mV: $battery")
[[ -n "$now" ]] && args+=(-H "X-Debug-Now: $now")
[[ -f "$etag_file" ]] && args+=(-H "If-None-Match: $(cat "$etag_file")")

status=$(curl "${args[@]}" "$base/api/device/v1/frame")
header() { { grep -i "^$1:" "$state_dir/headers.tmp" || true; } | head -1 | cut -d' ' -f2- | tr -d '\r'; }
wake=$(header 'X-Next-Wake-Seconds')
etag=$(header 'ETag')
size=$(stat -c %s "$state_dir/body.tmp" 2>/dev/null || echo 0)

echo "Status:              $status"
echo "X-Next-Wake-Seconds: ${wake:-(fehlt!)}  (~$(( ${wake:-0} / 60 )) min)"
echo "ETag:                ${etag:-–}"
echo "Body:                $size Byte"

case "$status" in
  200)
    if [[ "$size" -ne 30000 ]]; then echo "FEHLER: erwartet 30000 Byte" >&2; exit 2; fi
    mv "$state_dir/body.tmp" "$frame_file"
    echo "$etag" > "$etag_file"
    echo "→ Neues Bild angezeigt (gespeichert: $frame_file)" ;;
  304) echo "→ Bild unverändert, nichts zu tun" ;;
  204) echo "→ Playlist leer, altes Bild bleibt" ;;
  401) echo "→ Key ungültig oder widerrufen" ;;
  429) echo "→ Gedrosselt (zu viele Fehlversuche)" ;;
  *) echo "→ Unerwartet:"; cat "$state_dir/body.tmp"; echo ;;
esac
rm -f "$state_dir/body.tmp"
