# Plan Spec 015
- `src/Config.php`: `withPullSecret()` beim Laden, Vorrang für `config.php`.
- `bin/deploy-ftps.sh`: `PULL_SECRET` prüfen, Datei mit umask 077 im Temp-Ordner, `put … -o config/pull_secret.php`.
- `.github/workflows/deploy.yml`: `PULL_SECRET` aus den Environment-Secrets an beide Deploy-Schritte.
- `.github/workflows/ci.yml`, `.gitignore`: Datei nie im Repo.
- Tests: `ConfigPullSecretTest`, `DeployScriptTest` (Upload, kein Wert in der Ausgabe, Ablehnung).
- Doku: `docs/anleitung-deploy.md`, `docs/betrieb.md`.
