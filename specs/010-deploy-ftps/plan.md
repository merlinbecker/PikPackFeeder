# Implementation Plan: Deploy per FTPS und Migrations-Endpunkt

**Branch**: `010-deploy-ftps` | **Date**: 2026-11-30 | **Spec**: [spec.md](spec.md) | **Research**: [research.md](research.md)

## Summary

CI-Deploy ohne SSH: `bin/deploy-ftps.sh` spiegelt eine Positivliste per `lftp` über FTPS in den Stage-Ordner (nach
Vorabprüfung, dass FTP-Verzeichnis und Stage-URL zusammengehören), `bin/deploy-migrate.sh` ruft danach
`POST /internal/deploy/v1/migrate` mit dem Deploy-Token auf und gleicht die gemeldete Version mit dem Commit ab. Den Token
erzeugt der Admin in der Web-Oberfläche (`/deploy`); auf dem Server liegt nur der Hash in `storage/deploy-token.json`.

## Technical Context

- **Sprache**: PHP 8.5, Bash; **Abhängigkeiten**: keine neuen im Code. Im Workflow `lftp` (apt, Ubuntu-Runner) und
  `curl`/`jq` (vorinstalliert). Begründung (Constitution IV): FTPS ist der einzige Zugang ohne SSH-Schlüssel; lftp ist
  das Werkzeug aus dem HansDither-Deploy.
- **Speicher**: MariaDB (bestehende Tabellen `schema_migrations`, `login_attempts`), Datei `storage/deploy-token.json`,
  Datei `VERSION` im Stage-Ordner (außerhalb des Webroots, gitignored).
- **Tests**: PHPUnit (Integration gegen test_db wie bisher), CI in GitHub Actions.

## Design

- `src/Auth/DeployToken.php` – Format `ppd_` + 43 Zeichen, `generate()`, `hash()`, `fromAuthorizationHeader()`.
- `src/Deploy/DeployTokenStore.php` – liest/schreibt `storage/deploy-token.json` (Hash, Kürzel, `created_at`), atomar
  (temporäre Datei + `rename`), Rechte 0600; `verify(string $plain): bool` mit `hash_equals`; `revoke()`.
- `src/Deploy/DeploySettings.php` – Pfade (Token-Datei, `VERSION`, Migrationsordner); Standard unter `PPF_ROOT`,
  in Tests temporär.
- `src/Deploy/MigrateEndpoint.php` – Reihenfolge: Methode POST? → Drosselung → Token → Sperre → Migrationen. Alles vor
  der Sperre endet in derselben 404-Antwort wie der Router (`Nicht gefunden`, `text/plain`). Ausnahmen → 500 JSON ohne
  Details, Log mit Details.
- `src/Db/Migrator.php` – `migrate(int $lockWaitSeconds = 30)` unter `GET_LOCK`, `MigrationLocked`-Ausnahme,
  `latest()` für `schema_version`, Migrationsordner im Konstruktor (gibt es schon).
- `src/Auth/Throttle.php` – `Throttle::deploy()` auf `login_attempts`.
- `src/Admin/DeployController.php` + `templates/deploy/index.php`, `templates/deploy/token-once.php`; Routen
  `GET /deploy`, `POST /deploy/token`, `POST /deploy/token/revoke`; Link „Deploy“ in der Navigation.
- `src/App.php` – Pfad `/internal/deploy/v1/migrate` wird vor dem Router für jede Methode an den Endpunkt gegeben (sonst
  verriete der Router mit 405, dass es den Pfad gibt).
- `bin/deploy-ftps.sh`, `bin/deploy-migrate.sh`; `bin/deploy.sh` bleibt (lokal, SSH).
- `.github/workflows/deploy.yml` – SSH-Schritte ersetzt; Jobs `resolve`, `check-approval`, Prüfungen für prod unverändert.
- Platzhalter statt fester Domains: `templates/frames/upload-key-once.php` nimmt den Host aus dem Request,
  `bin/smoke-test.sh` und `docs/deploy-ci.md` nur Platzhalter.

## Constitution Check

- **I Security First**: Token 256 Bit, nur Hash auf dem Server, Einmal-Anzeige, widerrufbar; Vergleich in konstanter
  Zeit; Drosselung; 404 ohne Hinweis; keine Fehlerdetails in Antworten; FTPS mit Zertifikatsprüfung; Zugangsdaten nur als
  GitHub-Secrets; `config.php` und `storage/` werden nie übertragen. ✅
- **II Geräte-API**: unberührt (eigener Pfad `/internal/`, kein `X-Next-Wake-Seconds`). ✅
- **IV Einfachheit**: keine neue Tabelle, keine neue Laufzeit-Abhängigkeit; lftp nur im Workflow (begründet). ✅
- **V Testbarkeit**: Endpunkt, Admin-Seite, Deploy-Skript und Workflow automatisiert getestet. ✅
- **Qualitätstore**: Constitution 1.2.1 (PATCH): Deploy per FTPS, Migrationen über geschützten Endpunkt, statt SSH. ✅
