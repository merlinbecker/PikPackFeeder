#!/usr/bin/env bash
# Smoke-Test nach einem Deploy (lokal oder in .github/workflows/deploy.yml). Braucht nur curl.
# Nutzung: bin/smoke-test.sh https://<dev-domain>
# Prüft ohne Zugangsdaten: Geräte-API und Push-API antworten mit 401; nur die Geräte-API sendet X-Next-Wake-Seconds.
# Der Migrations-Endpunkt (Spec 010) antwortet ohne Token 404 wie eine unbekannte Seite.
set -euo pipefail

base="${1:-}"
if [[ ! "$base" =~ ^https://[A-Za-z0-9.-]+(:[0-9]+)?$ ]]; then
  echo "Nutzung: $0 https://<host>" >&2
  exit 1
fi

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
fail=0

check() { # name method path erwarteter_status wake(yes|no)
  local name="$1" method="$2" path="$3" want="$4" wake="$5" status
  status=$(curl -sS --max-time 30 -o /dev/null -D "$tmp/h" -w '%{http_code}' -X "$method" "$base$path")
  if [[ "$status" != "$want" ]]; then
    echo "FEHLER $name: HTTP $status statt $want"; fail=1; return
  fi
  if [[ "$wake" == yes ]] && ! grep -qi '^x-next-wake-seconds:' "$tmp/h"; then
    echo "FEHLER $name: X-Next-Wake-Seconds fehlt"; fail=1; return
  fi
  if [[ "$wake" == no ]] && grep -qi '^x-next-wake-seconds:' "$tmp/h"; then
    echo "FEHLER $name: unerwarteter Header X-Next-Wake-Seconds"; fail=1; return
  fi
  echo "ok     $name: HTTP $status"
}

check "Geräte-API ohne Key" GET /api/device/v1/frame 401 yes
check "Push-API ohne Schlüssel" PUT /api/push/v1/frames/AAAAAAAAAAAAAAAAAAAAAA/image 401 no
check "Migrations-Endpunkt ohne Token" POST /internal/deploy/v1/migrate 404 no
exit "$fail"
