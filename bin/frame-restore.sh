#!/usr/bin/env bash
# Spielt ein Vollbackup zurück (Originalzustand). Nur auf genau dem Rahmen, von dem es stammt.
# Nutzung: bin/frame-restore.sh ~/picpak-backups/<mac>/full-<zeit>.bin [--port /dev/ttyACM1]
set -euo pipefail
source "$(dirname "$0")/frame-common.sh"
parse_port_arg "$@"
[[ ${#ARGS[@]} -eq 1 ]] || die "Nutzung: $0 <backup.bin> [--port P]"
need_uvx

file="${ARGS[0]}"
[[ -f "$file" && -f "$file.meta" ]] || die "Backup oder .meta fehlt: $file"
grep -q '^verified=yes$' "$file.meta" || die "Backup ist nicht als verifiziert markiert"
want_mac=$(grep '^mac=' "$file.meta" | cut -d= -f2)
want_sha=$(grep '^sha256=' "$file.meta" | cut -d= -f2)
[[ "$(sha256sum "$file" | cut -d' ' -f1)" == "$want_sha" ]] || die "Backup-Datei beschädigt (SHA-256 weicht ab)"

find_port
mac=$(read_mac)
[[ "$mac" == "$want_mac" ]] || die "Falscher Rahmen: angeschlossen $mac, Backup gehört zu $want_mac"

read -r -p "Rahmen $mac komplett mit dem Backup überschreiben? [ja/NEIN] " answer
[[ "$answer" == "ja" ]] || die "Abgebrochen"
esptool --before default-reset --after hard-reset write-flash 0 "$file"
echo "OK: Originalzustand wiederhergestellt."
