# Feature Specification: Öffentliches Repo – Lizenz, Doku, prod-Freigabe per Required Reviewer

**Feature Branch**: `012-oeffentlich-doku-deploy` | **Created**: 2026-11-30 | **Status**: In Umsetzung

## Ziel

Das Repository ist jetzt öffentlich. Außenstehende sollen verstehen, was PikPackFeeder ist, es selbst hosten und
mitarbeiten können, und die Lizenzlage soll klar sein. Weil öffentliche Repositories „Required reviewers“ ohne
GitHub Pro nutzen können, kehrt der prod-Deploy zur Freigabe im Environment `production` zurück (wie bei HansDither):
Nach dem Merge läuft dev automatisch, prod wird danach automatisch angelegt und wartet auf „Approve“. Der manuelle
Start aus Spec 011 bleibt als Option. Die Architektur wird als arc42 unter `docs/arc42/` beschrieben.

## User Story 1 – Lizenz und fremde Teile (P1)

Als Außenstehender sehe ich, unter welcher Lizenz der Code steht (MIT) und welche fremden Teile mit welcher Lizenz
enthalten sind.

**Akzeptanz**: `LICENSE` (MIT, „Copyright (c) 2026 Merlin Becker“) im Wurzelverzeichnis; `THIRD_PARTY.md` nennt jede
eingebettete Bibliothek, übernommene Spezifikation, Schrift, Bild und Testdatei fremder Herkunft mit Lizenz oder hält
fest, dass sie selbst erzeugt ist.

## User Story 2 – README für Außenstehende (P1)

Als Außenstehender verstehe ich aus dem README Zweck, Zielgruppe, Funktionsumfang und Architektur, kann die App mit
PHP 8.5 und MariaDB selbst hosten und finde Geräte-API, Push-API, Mitarbeit und Lizenz. Interne Betriebsdetails (Stages,
Deploy, Rahmen flashen) stehen am Ende oder in `docs/` mit Verweis.

## User Story 3 – prod mit Freigabe per Required Reviewer (P1)

Nach dem Merge eines Pull Requests auf `main` und grüner CI deployt der Workflow automatisch nach dev. Danach wird der
prod-Job automatisch angelegt und wartet im Environment `production`, bis der Repo-Eigentümer als Required Reviewer
„Approve“ klickt. Alternativ startet der Eigentümer prod weiterhin per „Run workflow“ mit Bestätigung (Spec 011); auch
dann greift die Freigabe im Environment.

**Akzeptanz**: Environment `production` ohne genau einen Required Reviewer vom Typ User (= Repo-Eigentümer) → Abbruch
vor dem prod-Job; Direkt-Push statt PR-Merge, CI nicht grün oder `main` inzwischen weitergezogen → kein prod-Deploy;
dev fehlgeschlagen → kein prod-Job.

## User Story 4 – arc42 (P2)

Als Mitarbeitender finde ich unter `docs/arc42/` die Architektur nach arc42, ein Dokument je Kapitel plus Index, mit
Kontext, Bausteinen, Laufzeit (Mermaid), Verteilung, Querschnitt, ADRs mit Datum und verworfenen Alternativen,
Qualitätsszenarien, Risiken und Glossar.

## User Story 5 – Verfassung (P2)

Die Verfassung verlangt, dass arc42 bei jeder Architekturänderung aktuell gehalten wird.

## Anforderungen

- **FR-001** `LICENSE` mit MIT-Text, Copyright-Zeile wie oben.
- **FR-002** `THIRD_PARTY.md`: Cropper.js 1.6.2 (MIT, Lizenzdatei liegt bei), GitHub Spec Kit (Vorlagen und Skripte
  unter `.specify/`, `.claude/skills/`), Bezug zu open-picpak (MPL-2.0: Frame-Format, Palette und Pipeline nach deren
  Dokumentation nachimplementiert, kein Code übernommen; Firmware-Fork liegt in eigenem Repo), Testdaten (selbst
  erzeugt per Skript). Unklarheiten werden dort benannt.
- **FR-003** README neu gegliedert: Was, Für wen, Funktionen, Architektur in drei Sätzen, Screenshot-Platzhalter,
  Quickstart Selbsthosten, Geräte-API kurz, Push-API kurz, Mitarbeit, Lizenz; Betrieb dieser Instanz am Ende.
- **FR-004** `deploy.yml`: `workflow_run` (CI auf `main`, Event `push`, Erfolg) setzt dev **und** prod. prod hängt
  von einem erfolgreichen dev-Deploy ab (beim manuellen prod-Start entfällt dev).
- **FR-005** Job `check-prod` (ohne Environment) prüft in jedem prod-Lauf per API
  (`GET /repos/{repo}/environments/production`), dass es genau eine Schutzregel `required_reviewers` mit genau einem
  Reviewer vom Typ `User` gibt, dessen Login der Repo-Eigentümer ist. Sonst Abbruch.
- **FR-006** Weiter gelten: Merge-Commit eines gemergten PR auf `main`, CI grün, Commit liegt auf `main`; beim
  automatischen Lauf ist der Commit der aktuelle `main`-HEAD; beim manuellen Start Eigentümer und Bestätigung (FR-003/004
  aus Spec 011). Der prod-Job prüft nach der Freigabe und vor dem Checkout, dass `main` nicht weitergezogen ist.
- **FR-007** Token-Rechte: `GITHUB_TOKEN` mit `actions: read` (und `contents: read`) reicht für die Environment-Abfrage
  in einem öffentlichen Repo; keine zusätzlichen Secrets.
- **FR-008** `docs/anleitung-deploy.md` und `docs/deploy-ci.md` beschreiben Required Reviewer (sich selbst eintragen,
  „Prevent self-review“ aus, Branch-Regel `main`), Approve-Ablauf und manuellen Start als Option.
- **FR-009** `docs/arc42/` mit README und Kapiteln 1–12 (Kapitel 12 Glossar; Meilensteine und offene Fragen entfallen,
  offene Punkte stehen in Kapitel 11).
- **FR-010** Verfassung MINOR 1.3.0: arc42 aktuell halten; Qualitätstor prod-Freigabe = Required Reviewer, manueller
  Start optional; Sync-Impact-Report.
- **FR-011** Tests in `tests/Unit/DeployScriptTest.php` angepasst: Reviewer-Prüfung vorhanden, prod aus `workflow_run`
  nach dev, manueller Start weiterhin mit Eigentümer und Bestätigung.

## Erfolgskriterien

- **SC-001** Nach einem PR-Merge steht ein prod-Job „Waiting“ im Lauf, ohne dass jemand „Run workflow“ startet.
- **SC-002** Ohne Approve des Eigentümers wird prod nie verändert.
- **SC-003** `git grep` findet keine Geheimnisse; Domains und Kontonummer dürfen bleiben (Nutzerentscheidung).

## Annahmen

- **A-001** Domains und die all-inkl-Kontonummer sind keine Geheimnisse und dürfen im Repo stehen (Entscheidung des
  Nutzers, 2026-11-30).
- **A-002** Die Reviewer-Regel im Environment richtet der Nutzer im UI ein; laut API ist sie bereits gesetzt
  (Reviewer = Eigentümer, „Prevent self-review“ aus).
- **A-003** Die Abfrage eines Environments ist für jeden mit Lesezugriff erlaubt; in einem öffentlichen Repo genügt
  `GITHUB_TOKEN` mit `contents: read` und `actions: read`. HansDither nutzt dieselbe Abfrage mit `contents: read`.
- **A-004** Ein Direkt-Push auf `main` deployt weiter nach dev; der prod-Teil bricht dann in `check-prod` ab (roter Lauf
  als Hinweis).
- **A-005** Die Palette und das Frame-Format sind Fakten aus der open-picpak-Dokumentation und wurden in eigenem Code
  umgesetzt; der PHP-Code steht deshalb unter MIT. Diese Einschätzung ist keine Rechtsberatung und steht als offener
  Punkt in `THIRD_PARTY.md`.
- **A-006** Der Produktname im Code bleibt `PicPakFeeder` (Namespace), das Repo heißt `PikPackFeeder`; die Doku nennt
  beide.
