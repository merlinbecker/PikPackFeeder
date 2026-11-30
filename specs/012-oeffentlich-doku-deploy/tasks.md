# Tasks: Öffentliches Repo – Lizenz, Doku, prod-Freigabe per Required Reviewer

**Spec**: [spec.md](spec.md) | **Plan**: [plan.md](plan.md)

## Phase 1 – Lizenz und README (US1, US2)

- [x] T001 [P] `LICENSE` (MIT)
- [x] T002 [P] `THIRD_PARTY.md` (Cropper.js, Spec Kit, open-picpak-Bezug, Testdaten)
- [x] T003 `README.md` neu für Außenstehende; interne Betriebsdetails nach `docs/betrieb.md`

## Phase 2 – prod-Freigabe (US3)

- [x] T004 `.github/workflows/deploy.yml`: prod nach dev aus `workflow_run`, Reviewer-Prüfung in `check-prod`
- [x] T005 [P] `tests/Unit/DeployScriptTest.php` an FR-011 anpassen
- [x] T006 `docs/anleitung-deploy.md`, `docs/deploy-ci.md`: Required Reviewer, Approve, manueller Start als Option

## Phase 3 – arc42 und Verfassung (US4, US5)

- [x] T007 `docs/arc42/` README und Kapitel 1–12
- [x] T008 Constitution 1.3.0 (MINOR) mit Sync-Impact-Report

## Phase 4 – Abschluss

- [x] T009 Geheimnis-Prüfung (`git grep`), CI grün, PR auf `main` (nicht mergen)
- [ ] T010 Nutzer: Required Reviewer im Environment `production` prüfen; nach Merge Approve
