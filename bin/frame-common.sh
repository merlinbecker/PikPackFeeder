# Gemeinsame Funktionen für frame-*.sh (wird per `source` geladen).
# Werkzeuge kommen per uvx (keine Systeminstallation): esptool, pyserial.

export PATH="$HOME/.local/bin:$PATH"
BACKUP_ROOT="${PICPAK_BACKUP_ROOT:-$HOME/picpak-backups}"

die() { echo "FEHLER: $*" >&2; exit 1; }

need_uvx() {
  command -v uvx >/dev/null || die "uvx fehlt (uv installieren: curl -LsSf https://astral.sh/uv/install.sh | sh)"
}

# Standard: Gerät bleibt nach jedem Aufruf im Download-Modus (sonst startet die Hersteller-Firmware
# und der Rahmen schläft wieder ein). Nur der letzte Schritt (Flashen/Restore) setzt AFTER=hard-reset.
AFTER="${AFTER:-no-reset}"
esptool() { uvx esptool@5.6.0 --chip esp32c3 --port "$PORT" --after "$AFTER" "$@"; }

# Port finden: erstes ttyACM-Gerät mit Espressif-USB-Kennung 303a (nicht den Steam-Deck-Controller)
find_port() {
  if [[ -n "${PORT:-}" ]]; then return; fi
  local dev
  for dev in /dev/ttyACM*; do
    [[ -e "$dev" ]] || continue
    if udevadm info -q property "$dev" 2>/dev/null | grep -q '^ID_VENDOR_ID=303a$' || false; then
      PORT="$dev"; return
    fi
  done
  die "Kein PicPak gefunden. Rahmen per USB anschließen (ggf. Taste gedrückt halten beim Einstecken) oder --port angeben."
}

parse_port_arg() {
  ARGS=()
  while [[ $# -gt 0 ]]; do
    case "$1" in
      --port) PORT="$2"; shift 2 ;;
      *) ARGS+=("$1"); shift ;;
    esac
  done
}

# MAC des angeschlossenen Geräts (Kleinbuchstaben, ohne Doppelpunkte)
read_mac() {
  esptool read-mac 2>&1 | grep -m1 -oiE 'MAC: *([0-9a-f]{2}:){5}[0-9a-f]{2}' | awk '{print tolower($2)}' | tr -d ':' || true
}

# Backup-Größe in Byte. Der ESP32-C3 adressiert per SPI nur 16 MB (3-Byte-Adressen); der PicPak hat
# physisch 32 MB, Hersteller- und open-picpak-Firmware nutzen aber nur die ersten 16 MB
# (open-picpak device.md). Deshalb: min(erkannte Größe, 16 MB).
read_flash_bytes() {
  local mb
  mb=$(esptool flash-id 2>&1 | grep -m1 -oE 'Detected flash size: *[0-9]+MB' | grep -oE '[0-9]+' || true)
  [[ -n "$mb" ]] || die "Flash-Größe nicht erkannt"
  (( mb > 16 )) && mb=16
  echo $(( mb * 1024 * 1024 ))
}

# Neuestes verifiziertes Backup für eine MAC (Pfad) oder leer
latest_verified_backup() {
  local dir="$BACKUP_ROOT/$1"
  [[ -d "$dir" ]] || return 0
  local f
  for f in $(ls -1t "$dir"/full-*.bin 2>/dev/null || true); do
    if [[ -f "$f.meta" ]] && grep -q '^verified=yes$' "$f.meta"; then echo "$f"; return 0; fi
  done
  return 0
}
