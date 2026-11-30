#!/usr/bin/env bash
# Stößt nach dem Upload die Migrationen über den geschützten Endpunkt an (Spec 010, contracts/deploy-api.md).
# Nutzung: bin/deploy-migrate.sh https://<stage-domain>
#   DEPLOY_TOKEN  Deploy-Token der Stage (Admin-Oberfläche → Deploy), Pflicht
#   PPF_VERSION   optional: erwarteter Commit; weicht die vom Server gemeldete Version ab, schlägt der Lauf fehl
# Braucht curl und jq. Der Token geht über eine Header-Datei an curl, nicht über die Kommandozeile.
set -euo pipefail

die() { echo "::error::$*" >&2; exit 1; }

base="${1:-}"
base="${base%/}"
[[ "$base" =~ ^https://[A-Za-z0-9.-]+(:[0-9]+)?$ ]] || die "Nutzung: $0 https://<domain> (PPF_BASE_URL fehlt oder ist ungültig)"
token="${DEPLOY_TOKEN:-}"
if [ -z "$token" ]; then
  die "Secret DEPLOY_TOKEN fehlt. Der Code ist hochgeladen; jetzt in der Admin-Oberfläche ($base/deploy) den Deploy-Token erzeugen, als Environment-Secret DEPLOY_TOKEN eintragen und diesen Job erneut ausführen (docs/anleitung-deploy.md, Schritt 4)."
fi
[[ "$token" =~ ^ppd_[A-Za-z0-9_-]{43}$ ]] || die "DEPLOY_TOKEN hat nicht das Format ppd_… (43 Zeichen nach dem Präfix). Token neu kopieren."
command -v jq >/dev/null || die "jq fehlt."

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
( umask 077; printf 'Authorization: Bearer %s\n' "$token" > "$tmp/auth" )

code=000
for attempt in 1 2 3 4 5 6; do
  code="$(curl -sS --max-time 120 --proto =https -X POST -H @"$tmp/auth" -H 'Accept: application/json' \
    -o "$tmp/body" -w '%{http_code}' "$base/internal/deploy/v1/migrate" 2>"$tmp/err" || true)"
  case "$code" in
    200) break ;;
    409) echo "Anderer Migrationslauf aktiv – neuer Versuch in 10 s ($attempt/6)."; sleep 10 ;;
    000) echo "Keine Antwort ($(head -c 200 "$tmp/err")) – neuer Versuch in 10 s ($attempt/6)."; sleep 10 ;;
    *) break ;;
  esac
done

case "$code" in
  200) ;;
  404) die "Migrations-Endpunkt antwortet 404. Ursachen: Deploy-Token auf dem Server noch nicht erzeugt bzw. widerrufen ($base/deploy), Secret DEPLOY_TOKEN gehört zu einer anderen Stage, oder zu viele Fehlversuche (15 min warten). Siehe docs/anleitung-deploy.md, Schritt 4." ;;
  409) die "Migrationen sind seit über einer Minute gesperrt (anderer Lauf). Später erneut ausführen." ;;
  500) die "Migration fehlgeschlagen (HTTP 500). Details stehen im Server-Log storage/logs/ der Stage." ;;
  *) die "Migrations-Endpunkt antwortet HTTP $code." ;;
esac

applied="$(jq -r '(.applied // []) | if length == 0 then "keine" else join(", ") end' "$tmp/body")"
schema="$(jq -r '.schema_version // "–"' "$tmp/body")"
server_version="$(jq -r '.app_version // ""' "$tmp/body")"
echo "Migrationen angewendet: $applied"
echo "Schema-Stand: $schema"
echo "Code-Version auf dem Server: ${server_version:-unbekannt}"

if [ -n "${PPF_VERSION:-}" ] && [ "$server_version" != "$PPF_VERSION" ]; then
  die "Server meldet Version '${server_version:-unbekannt}' statt '$PPF_VERSION' – Upload unvollständig oder falscher Ordner."
fi
