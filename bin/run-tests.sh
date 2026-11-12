#!/usr/bin/env bash
# Läuft AUF DEM SERVER (dev-Stage). Lädt PHPUnit bei Bedarf und führt die Tests aus.
# Nutzung: bin/run-tests.sh [phpunit-Argumente, z. B. --filter Quantizer oder --testsuite Unit]
set -euo pipefail
cd "$(dirname "$0")/.."

PHP="${PHP:-php85}"
VERSION="12.5.43"
SHA256="55350db3736f8d42170d9f7989ccd8b8e19ab4ba6be96e8c1c9cbcad430cb6d5"
PHAR="tools/phpunit-$VERSION.phar"

if [[ ! -f "$PHAR" ]]; then
  mkdir -p tools
  curl -sSLo "$PHAR.tmp" "https://phar.phpunit.de/phpunit-$VERSION.phar"
  echo "$SHA256  $PHAR.tmp" | sha256sum -c --quiet -
  mv "$PHAR.tmp" "$PHAR"
fi

exec "$PHP" "$PHAR" -c phpunit.xml "$@"
