# Implementation Plan: CI und Deploy-Workflow

**Spec**: [spec.md](spec.md) | **Date**: 2026-11-30

- **CI** `.github/workflows/ci.yml`: `actions/checkout` und `shivammathur/setup-php` auf Commit-SHA gepinnt
  (v7.0.1 `3d3c42e…`, 2.40.0 `eb7c497…`), PHP `8.5` (laut setup-php stabil verfügbar), Extensions gd, exif, mbstring,
  pdo_mysql. Service `mariadb:10.11`. `config/config.ci.php` (liest `PPF_TEST_DB_*` aus der Umgebung) wird zu
  `config/config.php` kopiert. Tests über `PHP=php bin/run-tests.sh` (lädt das PHPUnit-Phar mit SHA-256-Prüfung wie auf dev).
- **deploy.sh**: Umgebungsvariablen `PPF_SSH_TARGET` (Standard `allinkl`), `PPF_SSH_KEY_FILE`, `PPF_KNOWN_HOSTS_FILE`,
  `PPF_SSH_PORT`, `PPF_REMOTE_DIR` (validiert: relativ, ohne `..`), `PPF_PHP` (Standard `php85`); Option `--migrate`.
  Schließt `.github/` und `config/config.ci.php` vom Upload aus.
- **Deploy** `.github/workflows/deploy.yml`: Job `resolve` (SHA, Ziel, CI-Status), `deploy-dev` (Environment `dev`),
  `check-approval` (Environment `production` hat genau einen Required Reviewer = Repo-Eigentümer, wie HansDither),
  `deploy-prod` (Environment `production`; prüft Merge-Commit eines PR und aktuellen `main`).
- **Constitution** 1.2.0 (MINOR): Abschnitt Qualitätstore um CI und Deploy-Workflow ergänzt.
- **Constitution Check**: I (Secrets nur in GitHub, Deploy-Key statt Passwort, `StrictHostKeyChecking`), IV (keine
  Laufzeit-Abhängigkeit; Actions sind Infrastruktur, begründet: automatische Tests und kontrollierte Freigabe), V (Tests
  automatisch). ✅
