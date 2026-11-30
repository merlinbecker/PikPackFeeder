# Tasks: Deploy per FTPS und Migrations-Endpunkt

**Spec**: [spec.md](spec.md) | **Plan**: [plan.md](plan.md)

## Phase 1 – Server (US2, US3)

- [ ] T001 `src/Auth/DeployToken.php`, `src/Deploy/DeployTokenStore.php`, `src/Deploy/DeploySettings.php`
- [ ] T002 `src/Db/Migrator.php`: Sperre (`GET_LOCK`), `MigrationLocked`, `latest()`; `bin/migrate.php` nutzt die Sperre
- [ ] T003 `Throttle::deploy()`; `src/Deploy/MigrateEndpoint.php`; Einbindung in `src/App.php` (alle Methoden)
- [ ] T004 Admin: `src/Admin/DeployController.php`, `templates/deploy/*.php`, Routen, Navigation
- [ ] T005 [P] Tests `tests/Integration/DeployMigrateTest.php`, `tests/Integration/DeployTokenAdminTest.php`,
      `tests/Unit/Auth/DeployTokenTest.php`; neue Tabelle(n) in `IntegrationTestCase` nicht nötig

## Phase 2 – Deploy (US1)

- [ ] T006 `bin/deploy-ftps.sh` (Vorabprüfung, Positivliste, lftp/FTPS, `--print-script`)
- [ ] T007 `bin/deploy-migrate.sh` (Aufruf, Wiederholung bei 409, Versionsabgleich)
- [ ] T008 `.github/workflows/deploy.yml` auf FTPS umstellen; `.gitignore` um `/VERSION`
- [ ] T009 [P] Tests `tests/Unit/DeployScriptTest.php` (lftp-Skript, Workflow)

## Phase 3 – Doku und Platzhalter (US4)

- [ ] T010 `docs/anleitung-deploy.md`; `docs/deploy-ci.md` anpassen und verweisen; README-Hinweis
- [ ] T011 Platzhalter: `bin/smoke-test.sh`, `templates/frames/upload-key-once.php` (Host aus dem Request)
- [ ] T012 Constitution 1.2.1 (PATCH): Deploy per FTPS, Migrations-Endpunkt
- [ ] T013 CI grün (`gh run watch`), PR auf `main`
- [ ] T014 Nutzer: Einrichtung nach `docs/anleitung-deploy.md`, erster dev-Deploy nach Merge
