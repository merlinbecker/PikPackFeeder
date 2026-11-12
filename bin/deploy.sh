#!/usr/bin/env bash
# Deployt den Code per rsync auf eine all-inkl-Stage.
# Nutzung: bin/deploy.sh dev|prod
# Voraussetzung: SSH-Host-Alias "allinkl" in ~/.ssh/config.
set -euo pipefail

stage="${1:-}"
case "$stage" in
  dev)  remote_dir="www/htdocs/w0145839/picpack-dev.meconbe.de" ;;
  prod) remote_dir="www/htdocs/w0145839/picpack.meconbe.de" ;;
  *) echo "Nutzung: $0 dev|prod" >&2; exit 1 ;;
esac

root="$(cd "$(dirname "$0")/.." && pwd)"

if [[ "$stage" == "prod" ]] && [[ -n "$(git -C "$root" status --porcelain)" ]]; then
  echo "Abbruch: uncommittete Änderungen – prod wird nur aus sauberem Stand deployt." >&2
  exit 1
fi

extra=()
if [[ "$stage" == "prod" ]]; then
  # Auf prod keine Tests, Fixtures oder Entwickler-Skripte
  extra=(--exclude '/tests/' --exclude '/phpunit.xml' --exclude '/bin/run-tests.sh'
         --exclude '/bin/test.sh' --exclude '/bin/simulate-device.sh' --exclude '/README.md')
fi

rsync -az --delete \
  --exclude '/.git/' --exclude '/.claude/' --exclude '/.specify/' --exclude '/specs/' \
  --exclude '/config/config.php' --exclude '/storage/' --exclude '/tools/' \
  --exclude '/index.htm' --exclude '/.sim-state/' --exclude '/docs/' \
  "${extra[@]}" \
  "$root/" "allinkl:$remote_dir/"

# Laufzeitverzeichnisse anlegen (außerhalb des Webroots)
ssh allinkl "cd $remote_dir && mkdir -p storage/logs storage/originals storage/frames storage/previews && chmod 750 storage"

echo "Deployt nach $stage ($remote_dir) – $(git -C "$root" rev-parse --short HEAD 2>/dev/null || echo 'ohne git')"
