#!/usr/bin/env bash
# Lokal: deployt auf dev und führt die Tests dort aus.
# Nutzung: bin/test.sh [phpunit-Argumente]   z. B. bin/test.sh --testsuite Unit
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
"$root/bin/deploy.sh" dev >/dev/null
args=$(printf '%q ' "$@")
exec ssh allinkl "cd www/htdocs/w0145839/picpack-dev.meconbe.de && bin/run-tests.sh $args"
