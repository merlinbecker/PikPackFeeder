# Implementation Plan: Öffentliches Repo – Lizenz, Doku, prod-Freigabe per Required Reviewer

**Branch**: `012-oeffentlich-doku-deploy` | **Date**: 2026-11-30 | **Spec**: [spec.md](spec.md)

## Summary

Nur Doku, Lizenz und Workflow, kein Anwendungscode. `deploy.yml`: `resolve` setzt beim `workflow_run` dev und prod;
`check-prod` prüft zuerst die Reviewer-Regel des Environments `production` (wie HansDither `check-approval`), danach
Eigentümer und Bestätigung nur beim manuellen Start, Merge-Commit immer, beim automatischen Lauf `sha == main`-HEAD.
`deploy-prod` braucht zusätzlich `deploy-dev` (Erfolg oder beim manuellen prod-Start übersprungen). Dazu `LICENSE`,
`THIRD_PARTY.md`, README neu, `docs/betrieb.md` für die interne Instanz, `docs/arc42/`, Verfassung 1.3.0.

## Technical Context

- Bash in GitHub Actions, `gh api`; keine neuen Abhängigkeiten.
- Tests: `tests/Unit/DeployScriptTest.php` liest `deploy.yml` als Text.
- Token: `permissions` bleibt `contents: read`, `actions: read`, `pull-requests: read`, `deployments: read`.
  `GET /repos/{o}/{r}/environments/{name}` braucht Lesezugriff (fine-grained: „Actions“ read bzw. Metadaten bei
  öffentlichen Repos); HansDither kommt mit `contents: read` aus.

## Design `deploy.yml`

| Job | Bedingung | Inhalt |
|---|---|---|
| `resolve` | wie bisher | `workflow_run` → `dev=true`, `prod=true`, `auto=true`; Dispatch wie Spec 011, `auto=false` |
| `deploy-dev` | `dev == true` | unverändert |
| `check-prod` | `prod == true` | Reviewer-Regel → (Dispatch) Eigentümer, Bestätigung → (auto) `sha == head` → Merge-Commit → Hinweis dev |
| `deploy-prod` | `always()` und `check-prod` Erfolg und (`deploy-dev` Erfolg oder übersprungen beim Dispatch) | Environment `production` (wartet auf Approve), `main` unverändert, Upload, Migrationen, Smoke-Test |

`deploy-prod` behält die Eigentümer-Bedingung nur für den Dispatch-Fall (`github.event_name != 'workflow_dispatch' ||
github.actor == github.repository_owner`); beim automatischen Lauf ist die Freigabe der Reviewer.

## Constitution Check

- **I Security First**: Freigabe durch Required Reviewer außerhalb des Workflows; Prüfungen vor Zugriff auf
  prod-Secrets; Geheimnis-Prüfung vor jedem Push (`git grep`). ✅
- **IV Einfachheit**: keine neue Abhängigkeit. ✅
- **V Testbarkeit**: Workflow-Inhalte im Unit-Test. ✅
- **VI Lizenzhygiene**: `THIRD_PARTY.md`, MPL-Bezug dokumentiert. ✅
- **Qualitätstore**: Constitution 1.3.0 (MINOR): arc42 aktuell halten; prod-Freigabe per Required Reviewer. ✅
