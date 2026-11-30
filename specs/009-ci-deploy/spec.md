# Feature Specification: CI und Deploy-Workflow (GitHub Actions)

**Feature Branch**: `008-push-upload-api` (gemeinsam mit Spec 008) | **Created**: 2026-11-30 | **Status**: In Umsetzung

## Ziel

Tests laufen automatisch bei jedem Push und Pull Request, nicht nur manuell auf dev. Deployments auf die
all-inkl-Stages laufen reproduzierbar aus GitHub; prod nur nach ausdrücklicher Freigabe durch den Nutzer.

## User Story 1 – CI bei Push und PR (P1)

Bei jedem Push und jedem Pull Request laufen Syntax-Check, Migrationen und alle PHPUnit-Tests (Unit und
Integration) gegen eine frische MariaDB, mit PHP 8.5 wie auf dem Server.

**Akzeptanz**: roter Test → roter Lauf; `bin/test.sh` (Tests auf dev per SSH) funktioniert unverändert.

## User Story 2 – Deploy nach dev (P1)

Nach grüner CI auf `main` wird automatisch nach dev deployt (Code per rsync über SSH, danach Migrationen,
danach Smoke-Test). Manuell auslösbar für den aktuellen Stand von `main`.

## User Story 3 – Deploy nach prod mit Freigabe (P1)

prod wird nur deployt, wenn (a) der Nutzer das Deployment im GitHub-Environment `production` freigibt, (b) das
Environment genau einen Required Reviewer hat (den Repo-Eigentümer), (c) der Commit der Merge-Commit eines
gemergten Pull Requests ist, (d) `main` seitdem nicht weitergezogen ist und (e) die CI für diesen Commit grün war.

## Anforderungen

- **FR-001** Workflow `ci.yml`: Trigger Push (alle Branches) und Pull Request; PHP 8.5 über `setup-php` (auf Commit-SHA
  gepinnt), MariaDB als Service, `php -l`, `bin/migrate.php --test`, `bin/run-tests.sh`.
- **FR-002** Workflow `deploy.yml`: dev automatisch nach grüner CI auf `main` (`workflow_run`) oder manuell; prod nur
  über Environment `production` mit Prüfung der Reviewer-Regel und des Merge-Commits.
- **FR-003** `bin/deploy.sh` funktioniert lokal unverändert (SSH-Alias `allinkl`) und in der CI über Umgebungsvariablen
  (Ziel, Schlüsseldatei, known_hosts, Port, Remote-Pfad, PHP-Binary); optional `--migrate`.
- **FR-004** Keine Secrets im Repository: Zugangsdaten nur als GitHub-Secrets; `config/config.php` bleibt nur auf dem Server.
- **FR-005** Anleitung `docs/deploy-ci.md`: Secrets/Variables je Environment, Deploy-Key bei all-inkl, Environments mit
  Required Reviewer.

## Annahmen

- **A-001** dev wird automatisch deployt: dev ist die Test-Stage (Constitution), ein Fehler dort trifft keine Nutzer;
  so entspricht dev immer `main` und prod wird nur aus einem Stand freigegeben, der auf dev bereits läuft.
- **A-002** Ein prod-Deploy wird nach jedem grünen `main`-Lauf als „wartet auf Freigabe“ angelegt; ältere wartende
  Läufe werden durch neuere ersetzt bzw. brechen nach der Freigabe ab, wenn `main` weitergezogen ist.
- **A-003** Host, User, Schlüssel und known_hosts liegen als Environment-Secrets in `dev` und `production` (gleiche Werte
  erlaubt); der Remote-Pfad und das PHP-Binary als Environment-Variables.
- **A-004** Die CI nutzt eine Wegwerf-Datenbank; deren Passwort im Workflow ist kein Secret.
- **A-005** Migrationen laufen nach dem rsync; sie sind additiv, der kurze Zwischenzustand (neuer Code, altes Schema)
  dauert Sekunden.
