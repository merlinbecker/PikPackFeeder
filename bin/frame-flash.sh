#!/usr/bin/env bash
# Flasht die PicPakFeeder-Firmware (GitHub-Actions-Artefakt) write-only – NIE erase.
# Nutzung: bin/frame-flash.sh <picpak-ppf-*.zip | entpackter Ordner> [--port /dev/ttyACM1]
# Voraussetzung: verifiziertes Backup dieses Rahmens (bin/frame-backup.sh).
set -euo pipefail
source "$(dirname "$0")/frame-common.sh"
parse_port_arg "$@"
[[ ${#ARGS[@]} -eq 1 ]] || die "Nutzung: $0 <firmware.zip|ordner> [--port P]"
need_uvx

src="${ARGS[0]}"
work=$(mktemp -d); trap 'rm -rf "$work"' EXIT
if [[ -f "$src" && "$src" == *.zip ]]; then
  python3 -c 'import sys,zipfile; zipfile.ZipFile(sys.argv[1]).extractall(sys.argv[2])' "$src" "$work"
elif [[ -d "$src" ]]; then
  cp -r "$src"/. "$work"/
else
  die "Firmware-Paket nicht gefunden: $src"
fi
# Artefakte können eine Ebene tiefer liegen
pkg=$(dirname "$(find "$work" -name SHA256SUMS | head -1)")
[[ -f "$pkg/SHA256SUMS" ]] || die "SHA256SUMS fehlt im Paket"
(cd "$pkg" && sha256sum -c --quiet SHA256SUMS) || die "Prüfsummen stimmen nicht – Paket beschädigt"
for f in bootloader.bin partition-table.bin ota_data_initial.bin picpak_fw.bin; do
  [[ -f "$pkg/$f" ]] || die "$f fehlt im Paket"
done
echo "Firmware: $(cat "$pkg/VERSION" 2>/dev/null || echo unbekannt)"

find_port
mac=$(read_mac); [[ -n "$mac" ]] || die "MAC nicht lesbar"
backup=$(latest_verified_backup "$mac")
[[ -n "$backup" ]] || die "Kein verifiziertes Backup für $mac. Zuerst: bin/frame-backup.sh"
echo "Gerät $PORT (MAC $mac), Backup vorhanden: $(basename "$backup")"

# Write-only an den von open-picpak dokumentierten Adressen; NVS (0x9000) und phy_init (0xf000) bleiben unberührt
esptool --before default-reset --after hard-reset write-flash \
  --flash-mode dio --flash-size 16MB --flash-freq 80m \
  0x0 "$pkg/bootloader.bin" \
  0x8000 "$pkg/partition-table.bin" \
  0x10000 "$pkg/ota_data_initial.bin" \
  0x20000 "$pkg/picpak_fw.bin"

echo "OK: geflasht. Weiter mit bin/frame-console.sh (SETWIFI / SETURL / SETKEY)."
