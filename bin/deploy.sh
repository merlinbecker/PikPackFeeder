#!/usr/bin/env bash
# Deployt den Code per rsync über SSH auf eine all-inkl-Stage.
# Nutzung: bin/deploy.sh dev|prod [--migrate]
#
# Lokal: SSH-Host-Alias "allinkl" in ~/.ssh/config, sonst nichts nötig.
# CI (.github/workflows/deploy.yml, docs/deploy-ci.md): Ziel und Zugang über Umgebungsvariablen:
#   PPF_SSH_TARGET        user@host oder Alias (Standard: allinkl)
#   PPF_SSH_KEY_FILE      privater Deploy-Key (optional)
#   PPF_KNOWN_HOSTS_FILE  known_hosts mit dem Host-Key des Servers (optional, dann StrictHostKeyChecking=yes)
#   PPF_SSH_PORT          SSH-Port (optional)
#   PPF_REMOTE_DIR        Zielordner relativ zum Home-Verzeichnis (Standard: je Stage, siehe unten)
#   PPF_PHP               PHP-CLI auf dem Server für --migrate (Standard: php85)
# --migrate: nach dem Übertragen bin/migrate.php auf dem Server ausführen.
set -euo pipefail

stage="${1:-}"
migrate=false
case "${2:-}" in
  "") ;;
  --migrate) migrate=true ;;
  *) echo "Nutzung: $0 dev|prod [--migrate]" >&2; exit 1 ;;
esac
case "$stage" in
  dev)  default_dir="www/htdocs/w0145839/picpack-dev.meconbe.de" ;;
  prod) default_dir="www/htdocs/w0145839/picpack.meconbe.de" ;;
  *) echo "Nutzung: $0 dev|prod [--migrate]" >&2; exit 1 ;;
esac

remote_dir="${PPF_REMOTE_DIR:-$default_dir}"
# rsync --delete auf einen falschen Ordner wäre fatal: nur relative, einfache Pfade ohne ".." zulassen
if [[ ! "$remote_dir" =~ ^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)+$ ]] || [[ "$remote_dir" =~ (^|/)\.\.?(/|$) ]]; then
  echo "Abbruch: ungültiger Zielordner '$remote_dir' (relativ zum Home, mind. zwei Ebenen, ohne '..')." >&2
  exit 1
fi

target="${PPF_SSH_TARGET:-allinkl}"
php_bin="${PPF_PHP:-php85}"
if [[ ! "$php_bin" =~ ^[A-Za-z0-9._/-]+$ ]]; then
  echo "Abbruch: ungültiges PHP-Binary '$php_bin'." >&2
  exit 1
fi

ssh_cmd=(ssh)
if [[ -n "${PPF_SSH_KEY_FILE:-}" ]]; then
  # CI: nur dieser Schlüssel, nie interaktiv nachfragen
  ssh_cmd+=(-i "$PPF_SSH_KEY_FILE" -o IdentitiesOnly=yes -o BatchMode=yes)
fi
if [[ -n "${PPF_KNOWN_HOSTS_FILE:-}" ]]; then
  ssh_cmd+=(-o "UserKnownHostsFile=$PPF_KNOWN_HOSTS_FILE" -o StrictHostKeyChecking=yes)
fi
if [[ -n "${PPF_SSH_PORT:-}" ]]; then
  ssh_cmd+=(-p "$PPF_SSH_PORT")
fi
# rsync -e erwartet eine Befehlszeile; Pfade mit Leerzeichen sind hier nicht vorgesehen
rsync_rsh="${ssh_cmd[*]}"

root="$(cd "$(dirname "$0")/.." && pwd)"

if [[ "$stage" == "prod" ]] && [[ -n "$(git -C "$root" status --porcelain)" ]]; then
  echo "Abbruch: uncommittete Änderungen – prod wird nur aus sauberem Stand deployt." >&2
  exit 1
fi

extra=()
if [[ "$stage" == "prod" ]]; then
  # Auf prod keine Tests, Fixtures oder Entwickler-Skripte
  extra=(--exclude '/tests/' --exclude '/phpunit.xml' --exclude '/bin/run-tests.sh'
         --exclude '/bin/test.sh' --exclude '/bin/simulate-device.sh' --exclude '/bin/smoke-test.sh' --exclude '/README.md')
fi

rsync -az --delete -e "$rsync_rsh" \
  --exclude '/.git/' --exclude '/.github/' --exclude '/.claude/' --exclude '/.specify/' --exclude '/specs/' \
  --exclude '/config/config.php' --exclude '/config/config.ci.php' --exclude '/storage/' --exclude '/tools/' \
  --exclude '/index.htm' --exclude '/.sim-state/' --exclude '/docs/' \
  "${extra[@]}" \
  "$root/" "$target:$remote_dir/"

# Laufzeitverzeichnisse anlegen (außerhalb des Webroots)
"${ssh_cmd[@]}" "$target" "cd $remote_dir && mkdir -p storage/logs storage/originals storage/frames storage/previews && chmod 750 storage"

if [[ "$migrate" == true ]]; then
  "${ssh_cmd[@]}" "$target" "cd $remote_dir && $php_bin bin/migrate.php"
fi

echo "Deployt nach $stage ($remote_dir) – $(git -C "$root" rev-parse --short HEAD 2>/dev/null || echo 'ohne git')"
