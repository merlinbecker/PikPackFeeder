#!/usr/bin/env bash
# Vollständiges Flash-Backup eines PicPak (vor dem ersten Flashen PFLICHT).
# Nutzung: bin/frame-backup.sh [--port /dev/ttyACM1]
# Ablage: ~/picpak-backups/<mac>/full-<zeit>.bin + .meta  (außerhalb jedes Repos!)
set -euo pipefail
source "$(dirname "$0")/frame-common.sh"
parse_port_arg "$@"
need_uvx
find_port

echo "Gerät: $PORT"
mac=$(read_mac); [[ -n "$mac" ]] || die "MAC nicht lesbar – ist es ein PicPak?"
bytes=$(read_flash_bytes)
dir="$BACKUP_ROOT/$mac"; mkdir -p "$dir"; chmod 700 "$BACKUP_ROOT" "$dir"
file="$dir/full-$(date +%Y%m%d-%H%M%S).bin"

echo "MAC $mac, sichere $((bytes / 1024 / 1024)) MB (adressierbarer Bereich) → $file"
echo "Lese den kompletten Speicher (das dauert einige Minuten) …"
esptool read-flash 0 "$bytes" "$file"
[[ $(stat -c %s "$file") -eq $bytes ]] || die "Backup unvollständig"

echo "Verifiziere gegen den Chip …"
esptool verify-flash 0 "$file" || die "Verifikation fehlgeschlagen – Backup NICHT verwenden"

cat > "$file.meta" <<EOF
mac=$mac
bytes=$bytes
sha256=$(sha256sum "$file" | cut -d' ' -f1)
created=$(date -Iseconds)
verified=yes
EOF
chmod 600 "$file" "$file.meta"
AFTER=hard-reset esptool read-mac >/dev/null 2>&1 || true   # Rahmen normal neu starten
echo "OK: Backup verifiziert. Gut aufheben – es enthält die Werkskalibrierung dieses Rahmens."
