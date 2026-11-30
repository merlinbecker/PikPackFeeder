# Tasks: Deploy per FTPS und Migrations-Endpunkt

**Spec**: [spec.md](spec.md) | **Plan**: [plan.md](plan.md)

## Phase 1 – Server (US2, US3)

- [x] T001 `src/Auth/DeployToken.php`, `src/Deploy/DeployTokenStore.php`, `src/Deploy/DeploySettings.php`
- [x] T002 `src/Db/Migrator.php`: Sperre (`GET_LOCK`), `MigrationLocked`, `latest()`; `bin/migrate.php` nutzt die Sperre
- [x] T003 `Throttle::deploy()`; `src/Deploy/MigrateEndpoint.php`; Einbindung in `src/App.php` (alle Methoden)
- [x] T004 Admin: `src/Admin/DeployController.php`, `templates/deploy/*.php`, Routen, Navigation
- [x] T005 [P] Tests `tests/Integration/DeployMigrateTest.php`, `tests/Integration/DeployTokenAdminTest.php`,
      `tests/Unit/Auth/DeployTokenTest.php`; neue Tabelle(n) in `IntegrationTestCase` nicht nötig

## Phase 2 – Deploy (US1)

- [x] T006 `bin/deploy-ftps.sh` (Vorabprüfung, Positivliste, lftp/FTPS, `--print-script`)
- [x] T007 `bin/deploy-migrate.sh` (Aufruf, Wiederholung bei 409, Versionsabgleich)
- [x] T008 `.github/workflows/deploy.yml` auf FTPS umstellen; `.gitignore` um `/VERSION`
- [x] T009 [P] Tests `tests/Unit/DeployScriptTest.php` (lftp-Skript, Workflow)

## Phase 3 – Doku und Platzhalter (US4)

- [x] T010 `docs/anleitung-deploy.md`; `docs/deploy-ci.md` anpassen und verweisen; README-Hinweis
- [x] T011 Platzhalter: `bin/smoke-test.sh`, `templates/frames/upload-key-once.php` (Host aus dem Request)
- [x] T012 Constitution 1.2.1 (PATCH): Deploy per FTPS, Migrations-Endpunkt
- [x] T013 CI grün (`gh run watch`), PR auf `main`
- [ ] T014 Nutzer: Einrichtung nach `docs/anleitung-deploy.md`, erster dev-Deploy nach Merge
