#!/usr/bin/env bash
# Deployt den Code per FTPS (lftp, explizites TLS mit Zertifikatsprüfung) auf eine all-inkl-Stage.
# Spec: specs/010-deploy-ftps/, Anleitung: docs/anleitung-deploy.md. Migrationen danach: bin/deploy-migrate.sh.
#
# Nutzung: bin/deploy-ftps.sh dev|prod [--print-script]
#
# Umgebungsvariablen (in der CI aus den Environment-Secrets/-Variables):
#   FTP_HOST        Servername bei all-inkl (<kas-konto>.kasserver.com) – muss zum TLS-Zertifikat passen
#   FTP_USER        FTP-Benutzer
#   FTP_PASSWORD    Passwort; geht nur als LFTP_PASSWORD an lftp, nie auf die Kommandozeile
#   FTP_PORT        optional, Standard 21
#   FTP_REMOTE_DIR  Stage-Ordner relativ zum FTP-Startverzeichnis; "." wenn der FTP-Benutzer auf ihn beschränkt ist
#   PPF_BASE_URL    https://<stage-domain> – Vorabprüfung: Der FTP-Ordner muss unter dieser URL antworten
#   PPF_VERSION     optional, Commit für die Datei VERSION (Standard: git rev-parse HEAD)
#   PULL_SECRET     optional (Spec 015): wird als config/pull_secret.php hochgeladen, nie geloggt
#
# Sicherheit (research.md R4, R5):
#   - Hochgeladen wird nur eine Positivliste: src/ public/ templates/ migrations/ bin/*.php config/config.example.php VERSION
#     und, falls PULL_SECRET gesetzt ist, config/pull_secret.php.
#     config/config.php, storage/, tests/, docs/, .git* usw. verlassen den Rechner nie.
#   - --delete nur innerhalb von src/ public/ templates/ migrations/ bin/; config/ und storage/ werden nie gespiegelt.
#   - Vor dem ersten Löschen: Zielpfad-Format, config/config.php im Ziel, Prüfdatei unter PPF_BASE_URL abrufbar.
# --print-script: nur Dateiliste und lftp-Skripte ausgeben, ohne Verbindung (für Tests).
set -euo pipefail

usage() { echo "Nutzung: $0 dev|prod [--print-script]" >&2; exit 1; }
die() { echo "Abbruch: $*" >&2; exit 1; }

stage="${1:-}"
print=false
case "$stage" in dev|prod) ;; *) usage ;; esac
case "${2:-}" in
  "") ;;
  --print-script) print=true ;;
  *) usage ;;
esac

root="$(cd "$(dirname "$0")/.." && pwd)"
host="${FTP_HOST:-}"
user="${FTP_USER:-}"
port="${FTP_PORT:-}"
[ -n "$port" ] || port=21
remote_dir="${FTP_REMOTE_DIR:-}"
base="${PPF_BASE_URL:-}"
base="${base%/}"

[[ "$host" =~ ^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$ ]] || die "FTP_HOST fehlt oder ist ungültig (nur Servername, ohne ftp:// und Pfad)."
[[ "$user" =~ ^[A-Za-z0-9._@-]+$ ]] || die "FTP_USER fehlt oder ist ungültig."
[[ "$port" =~ ^[0-9]{1,5}$ ]] || die "FTP_PORT ist ungültig."
if [ "$remote_dir" != "." ]; then
  if [[ ! "$remote_dir" =~ ^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$ ]] || [[ "$remote_dir" =~ (^|/)\.\.?(/|$) ]]; then
    die "FTP_REMOTE_DIR '$remote_dir' ist ungültig: '.' oder ein relativer Pfad ohne '..' und ohne führenden '/'."
  fi
fi
[[ "$base" =~ ^https://[A-Za-z0-9.-]+(:[0-9]+)?$ ]] || die "PPF_BASE_URL fehlt oder ist ungültig (https://<domain>, ohne Pfad)."

version="${PPF_VERSION:-}"
if [ -z "$version" ]; then
  version="$(git -C "$root" rev-parse HEAD 2>/dev/null || true)"
fi
[[ "$version" =~ ^[0-9a-f]{7,40}$ ]] || die "Commit unbekannt (PPF_VERSION setzen oder aus einem git-Checkout deployen)."

if [ "$print" = false ]; then
  [ -n "${FTP_PASSWORD:-}" ] || die "FTP_PASSWORD fehlt."
  command -v lftp >/dev/null || die "lftp fehlt (Ubuntu: sudo apt-get install lftp, macOS: brew install lftp)."
  command -v curl >/dev/null || die "curl fehlt."
  if [ "$stage" = prod ] && [ -n "$(git -C "$root" status --porcelain 2>/dev/null)" ]; then
    die "uncommittete Änderungen – prod wird nur aus sauberem Stand deployt."
  fi
fi

# --- Positivliste in ein temporäres Verzeichnis kopieren ---
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
site="$tmp/site"
mkdir -p "$site/bin" "$site/config"
for d in src public templates migrations; do
  cp -R "$root/$d" "$site/$d"
done
cp "$root"/bin/*.php "$site/bin/"
cp "$root/config/config.example.php" "$site/config/"
printf '%s\n' "$version" > "$site/VERSION"

# Spec 015: pull_secret aus dem Environment-Secret PULL_SECRET als config/pull_secret.php (nie geloggt).
# Nur [A-Za-z0-9_-], mindestens 32 Zeichen, damit der Wert ohne Escaping in PHP passt.
secret_file=""
if [ -n "${PULL_SECRET:-}" ]; then
  [[ "$PULL_SECRET" =~ ^[A-Za-z0-9_-]{32,256}$ ]] || die "PULL_SECRET muss 32–256 Zeichen aus A-Z, a-z, 0-9, _ und - sein."
  secret_file="$tmp/pull_secret.php"
  ( umask 077; printf "<?php\nreturn '%s';\n" "$PULL_SECRET" > "$secret_file" )
fi

# Sicherheitsnetz: nichts Server-Eigenes oder Geheimes in der Upload-Liste
if [ -e "$site/config/config.php" ] || [ -e "$site/storage" ] || [ -n "$(find "$site" -name '.git*' -print -quit)" ]; then
  die "Upload-Liste enthält config.php, storage/ oder .git* – Skript prüfen."
fi

nonce="$(od -An -N24 -tx1 /dev/urandom | tr -d ' \n')"
check_name="ppf-deploy-check-$(od -An -N8 -tx1 /dev/urandom | tr -d ' \n').txt"
printf '%s' "$nonce" > "$tmp/$check_name"

# Gemeinsamer Kopf: FTPS erzwingen (Steuer- und Datenkanal), Zertifikat und Hostnamen prüfen
lftp_head() {
  cat <<LFTP
set cmd:fail-exit true
set ftp:ssl-force true
set ftp:ssl-protect-data true
set ftp:ssl-auth TLS
set ssl:verify-certificate yes
set ssl:check-hostname yes
set ftp:passive-mode true
set net:timeout 30
set net:max-retries 3
set net:reconnect-interval-base 5
set xfer:use-temp-file yes
open --env-password -u $user -p $port $host
cd $remote_dir
LFTP
}

# 1) Vorabprüfung: eingerichtete Stage? Prüfdatei ablegen
preflight_script() {
  lftp_head
  cat <<LFTP
cls -1 config/
put -O public $tmp/$check_name
bye
LFTP
}

# 2) Upload: Prüfdatei entfernen, Code-Ordner spiegeln, VERSION zuletzt
deploy_script() {
  lftp_head
  echo "rm public/$check_name"
  echo "mirror --reverse --delete --no-perms --parallel=2 --exclude-glob .well-known/ --exclude-glob .user.ini --exclude-glob php.ini --exclude-glob \"ppf-deploy-check-*\" $site/public public"
  for d in src templates migrations bin; do
    echo "mirror --reverse --delete --no-perms --parallel=2 $site/$d $d"
  done
  echo "put -O config $site/config/config.example.php"
  [ -z "$secret_file" ] || echo "put $secret_file -o config/pull_secret.php"
  echo "put $site/VERSION -o VERSION"
  echo "bye"
}

cleanup_script() {
  lftp_head
  printf 'rm public/%s\nbye\n' "$check_name"
}

if [ "$print" = true ]; then
  echo "## Dateien"
  (cd "$site" && find . -type f | sed 's#^\./##' | LC_ALL=C sort)
  echo "## Vorabprüfung"
  preflight_script
  echo "## Upload"
  deploy_script
  exit 0
fi

export LFTP_PASSWORD="$FTP_PASSWORD"

echo "Vorabprüfung ($stage): FTPS-Verbindung, Stage-Ordner, Prüfdatei …"
listing="$(preflight_script | lftp)" || die "FTPS-Verbindung oder Vorabprüfung fehlgeschlagen (Zugangsdaten, Zertifikat, FTP_REMOTE_DIR, public/ vorhanden?)."
if ! grep -Eq '(^|/)config\.php$' <<<"$listing"; then
  cleanup_script | lftp >/dev/null 2>&1 || true
  die "Im Ziel fehlt config/config.php – FTP_REMOTE_DIR zeigt nicht auf eine eingerichtete Stage."
fi
got="$(curl -fsS --max-time 30 --proto =https "$base/$check_name" 2>/dev/null || true)"
if [ "$got" != "$nonce" ]; then
  cleanup_script | lftp >/dev/null 2>&1 || true
  die "Die Prüfdatei ist unter $base nicht abrufbar: FTP_REMOTE_DIR gehört nicht zu PPF_BASE_URL (falsche Stage oder falscher Ordner)."
fi
echo "Vorabprüfung ok: FTP-Ordner gehört zu $base."

echo "Upload nach $stage …"
deploy_script | lftp || die "Upload fehlgeschlagen."
echo "Deployt nach $stage – Version $version. Als Nächstes: bin/deploy-migrate.sh $base"
