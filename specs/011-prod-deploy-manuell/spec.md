# Feature Specification: prod-Deploy nur per manuellem Start

**Feature Branch**: `011-prod-deploy-manuell` | **Created**: 2026-11-30 | **Status**: In Umsetzung

## Ziel

Der prod-Deploy aus Spec 009/010 setzt eine Freigabe über „Required reviewers“ im Environment `production` voraus. Diese
Einstellung gibt es für **private** Repositories nur mit GitHub Pro/Team/Enterprise; ohne sie bricht jeder prod-Lauf im
Job „Freigaberegel prüfen“ ab. Künftig startet der Repo-Eigentümer den prod-Deploy selbst per „Run workflow“ und
bestätigt ihn durch eine Eingabe. Die übrigen Schutzregeln bleiben, die Reviewer-Prüfung entfällt.

## User Story 1 – prod per „Run workflow“ (P1)

Der Nutzer öffnet Actions → Deploy → „Run workflow“ (Branch `main`), wählt Stage `prod`, lässt `commit` leer (aktueller
`main`) oder trägt einen Commit ein und tippt zur Bestätigung `prod deployen` oder den Kurz-Hash. Der Lauf prüft alle
Bedingungen, bevor er die Secrets des Environments `production` erhält, und deployt dann wie bisher (FTPS, Migrationen,
Smoke-Test).

**Akzeptanz**: falsche oder leere Bestätigung → Abbruch; Start durch jemand anderen als den Eigentümer → Abbruch; Commit
ohne grüne CI, nicht auf `main` oder kein PR-Merge-Commit → Abbruch; `main` zieht während des Laufs weiter → Abbruch vor
dem Upload.

## User Story 2 – kein automatischer prod-Lauf mehr (P1)

Nach grüner CI auf `main` wird nur noch dev deployt. Es entsteht kein wartender oder fehlschlagender prod-Job.

## User Story 3 – Doku (P1)

`docs/anleitung-deploy.md` und `docs/deploy-ci.md` beschreiben Environments ohne Required Reviewers, den prod-Deploy über
„Run workflow“ mit den Eingaben und unter „Risiken“, dass jeder mit Schreibrechten Workflows ändern kann.

## Anforderungen

- **FR-001** Auslöser `workflow_run` (CI auf `main`) deployt nur dev. prod gibt es nur über `workflow_dispatch` auf
  `refs/heads/main`.
- **FR-002** Eingaben: `stage` (`dev`|`prod`, Standard `dev`), `commit` (optional, 7–40 Hex-Zeichen, Standard: aktueller
  `main`-HEAD), `bestaetigung` (nur für prod).
- **FR-003** Bestätigung: Für den aktuellen `main`-HEAD gilt `prod deployen` oder ein Präfix des Commit-Hashs mit
  mindestens 7 Zeichen; für einen älteren Commit (Rückkehr zu einem früheren Stand) nur das Hash-Präfix. Sonst Abbruch.
- **FR-004** Nur der Repo-Eigentümer: `github.actor` und `github.triggering_actor` (Wiederholung eines Laufs) müssen
  `github.repository_owner` sein.
- **FR-005** Der Commit liegt auf `main` (gleich `main`-HEAD oder Vorgänger davon, Compare-API) und ist der Merge-Commit
  eines gemergten Pull Requests mit Basis `main`.
- **FR-006** Für den Commit gibt es einen erfolgreichen CI-Lauf (`ci.yml`, Event `push`, Branch `main`), per API geprüft.
- **FR-007** Alle Prüfungen laufen in einem Job **ohne** Environment (keine prod-Secrets im Prüf-Job). Der Deploy-Job
  prüft unmittelbar vor dem Checkout erneut, dass `main` noch auf dem Stand vom Start steht.
- **FR-008** Benutzereingaben gelangen nur über Umgebungsvariablen in Skripte, nie per `${{ inputs.* }}` in `run:`.
- **FR-009** Der Job „Freigaberegel prüfen“ und jede Abfrage von `required_reviewers` entfallen. Das Environment
  `production` bleibt (Secrets, Variables, Branch-Regel `main`).
- **FR-010** Hinweis (Warnung, kein Abbruch), wenn für den Commit kein erfolgreiches dev-Deployment gefunden wird.
- **FR-011** Tests (`tests/Unit/DeployScriptTest.php`): prod nicht aus `workflow_run`, Eingaben vorhanden,
  Eigentümer- und Bestätigungsprüfung vorhanden, keine Reviewer-Prüfung, keine Eingaben direkt in `run:`.

## Erfolgskriterien

- **SC-001** Ein prod-Deploy läuft in einem privaten Repo ohne GitHub Pro durch.
- **SC-002** Ohne aktive Handlung des Eigentümers (Start plus Bestätigung) wird prod nie verändert.

## Annahmen

- **A-001** Das Repo gehört einem persönlichen Konto; `github.repository_owner` ist dann dessen Login. Bei einer
  Organisation müsste die Prüfung auf eine Liste von Logins umgestellt werden.
- **A-002** Ein älterer Commit darf bewusst deployt werden (Rückkehr), wenn er die Regeln erfüllt. Migrationen laufen
  nur vorwärts; ein älterer Code-Stand muss mit dem neueren Schema zurechtkommen. Deshalb verlangt dieser Fall das
  Hash-Präfix als Bestätigung.
- **A-003** „`main` nicht weitergezogen“ heißt: zwischen Start des Laufs und Upload. Ob der Commit selbst der neueste ist,
  entscheidet die Bestätigung (FR-003).
- **A-004** Wer Schreibrechte am Repo hat, kann Workflows ändern und damit jede Prüfung umgehen. Für ein privates
  Ein-Personen-Repo ist das hinnehmbar und in der Doku unter „Risiken“ beschrieben.
- **A-005** Der dev-Deploy wird nicht hart erzwungen (FR-010), weil die Deployments-API den Commit eines
  `workflow_run`-Laufs nicht verlässlich abbildet.
