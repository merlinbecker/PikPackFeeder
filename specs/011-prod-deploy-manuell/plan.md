# Implementation Plan: prod-Deploy nur per manuellem Start

**Branch**: `011-prod-deploy-manuell` | **Date**: 2026-11-30 | **Spec**: [spec.md](spec.md)

## Summary

`deploy.yml` umbauen: `workflow_run` setzt nur noch dev; prod nur über `workflow_dispatch` mit Eingaben `commit` und
`bestaetigung`. Ein neuer Job `check-prod` (ohne Environment) prüft Eigentümer, Bestätigung, Commit auf `main`,
PR-Merge-Commit und grüne CI und gibt den `main`-HEAD vom Start weiter. `deploy-prod` prüft vor dem Checkout, dass `main`
unverändert ist. `check-approval` entfällt.

## Technical Context

- Bash in GitHub Actions, `gh api` (vorinstalliert), keine neuen Abhängigkeiten.
- Tests: PHPUnit-Unit-Test liest `deploy.yml` als Text (keine YAML-Erweiterung in der CI nötig).

## Design

- `resolve`: bestimmt `sha` (Eingabe `commit` über `gh api commits/<ref>` aufgelöst, vorher Format geprüft), `head`
  (`main`-HEAD), `dev`/`prod`. Für dev-Läufe wie bisher grüne CI erforderlich.
- `check-prod` (needs `resolve`, nur wenn `prod == true`): Schritte Eigentümer → Bestätigung → auf `main` (Compare
  `sha...head`: `identical`|`ahead`) → PR-Merge-Commit → CI grün → Hinweis dev-Deployment.
- `deploy-prod` (needs `resolve`, `check-prod`; Environment `production`): erster Schritt vergleicht `main`-HEAD mit
  `needs.resolve.outputs.head`, Rest unverändert.
- Job-Bedingung zusätzlich `github.actor == github.repository_owner`, damit fremde Starts gar nicht erst an die
  Environment-Secrets kommen; der Schritt im Prüf-Job meldet den Grund lesbar.

## Constitution Check

- **I Security First**: Prüfungen vor Zugriff auf prod-Secrets, Eingaben nur über `env`, Eigentümer-Prüfung,
  Bestätigung; Restrisiko (Schreibrechte ⇒ Workflow änderbar) dokumentiert. ✅
- **IV Einfachheit**: keine neue Abhängigkeit, ein Job weniger kompliziert (Reviewer-Prüfung entfällt). ✅
- **V Testbarkeit**: Workflow-Inhalte im Unit-Test geprüft. ✅
- **Qualitätstore**: Constitution 1.2.2 (PATCH): Freigabe für prod = manueller Start des Eigentümers mit Bestätigung statt
  Environment-Reviewer. ✅
