# Tasks: prod-Deploy nur per manuellem Start

**Spec**: [spec.md](spec.md) | **Plan**: [plan.md](plan.md)

## Phase 1 – Workflow (US1, US2)

- [x] T001 `.github/workflows/deploy.yml`: Eingaben `commit`, `bestaetigung`; `resolve` ohne prod aus `workflow_run`
- [x] T002 Job `check-prod` (Eigentümer, Bestätigung, auf `main`, PR-Merge-Commit, CI grün, Hinweis dev);
      `check-approval` entfernen
- [x] T003 `deploy-prod`: `main` unverändert seit Start, Abhängigkeit auf `check-prod`
- [x] T004 [P] `tests/Unit/DeployScriptTest.php`: neue Workflow-Tests (FR-011)

## Phase 2 – Doku (US3)

- [x] T005 `docs/anleitung-deploy.md`: Environments ohne Reviewer, prod per „Run workflow“, Risiken
- [x] T006 `docs/deploy-ci.md`: Überblick, Bedingungen, Risiken; README-Abschnitt CI & Deployment
- [x] T007 Constitution 1.2.2 (PATCH)

## Phase 3 – Abschluss

- [ ] T008 CI grün, PR auf `main` (nicht mergen)
- [ ] T009 Nutzer: nach Merge prod per „Run workflow“ deployen
