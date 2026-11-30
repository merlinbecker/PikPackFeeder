# Feature Specification: Repo-Regel – Spec Kit, arc42 und Diagramme als PlantUML C4

**Feature Branch**: `013-repo-regel-doku` | **Created**: 2026-11-30 | **Status**: Umgesetzt

## Ziel

Für alle Repos des Eigentümers gilt dieselbe Doku-Regel: Spec Kit, arc42 mit einer Markdown-Datei je Kapitel und alle
Grafiken als PlantUML mit C4-PlantUML direkt im Markdown. PikPackFeeder hat Spec Kit und arc42 schon (Spec 012), die
Diagramme sind aber Mermaid. Diese Spec nimmt die Regel in die Verfassung auf, übernimmt das Prüfwerkzeug aus dem
Vorbild-Repo (Pocket Concierge, `tools/plantuml/`) samt CI „Docs“ und stellt alle Diagramme um.

## User Story 1 – Regel in der Verfassung (P1)

Als Mitwirkender finde ich die Diagramm-Regel in der Verfassung, im README unter „Mitarbeit“ und kann sie lokal prüfen.

**Akzeptanz**: Verfassung 1.4.0 (MINOR) mit Abschnitt „Spec Kit, arc42 und Diagramme“ und Sync-Impact-Report; README
nennt Regel und Prüfbefehl. Eine `CLAUDE.md` gibt es im Repo nicht, also nur README.

## User Story 2 – Prüfwerkzeug und CI „Docs“ (P1)

Als Mitwirkender sehe ich bei jedem Push, ob alle Diagramme lokal renderbar sind, auf DIN A4 hochkant passen
(≤ 800 × 1200 px) und kein Mermaid mehr vorkommt.

**Akzeptanz**: `tools/plantuml/` (pumldoc.py, Tests, `c4/` mit LICENSE und VERSION, `stil.puml`, `plantuml.lock`) mit
Herkunftshinweis; Workflow `.github/workflows/docs.yml` rendert alles mit der gepinnten MIT-Variante von PlantUML
(SHA-256 geprüft) und führt die pumldoc-Tests aus. `tools/` geht beim FTPS-Deploy nicht mit (Positivliste unverändert,
Test `DeployScriptTest::testUploadListIsAllowlistOnly` deckt `tools/` schon ab). CI (PHPUnit) und Deploy bleiben
unverändert grün.

## User Story 3 – Diagramme umgestellt und verdichtet (P1)

Als Leser der arc42-Doku sehe ich wenige, vertikale Diagramme, die zeigen, warum das System so gebaut ist; Details
stehen in Tabellen und Text.

**Akzeptanz**: Alle 8 Mermaid-Diagramme (Kapitel 3, 5, 6, 7) sind PlantUML: Strukturen als C4 (Kontext, Container,
Komponente, Verteilung), Abläufe als Sequenz. `pumldoc.py check --require-render` meldet 0 Fehler und kein Mermaid.
ADR 21 in Kapitel 9.

## Annahmen

- Der PlantUML-Jar liegt auf dem Server unter `/usr/local/lib/pocket-concierge/plantuml/`; in der CI wird er wie im
  Vorbild aus Maven Central geladen und per SHA-256 geprüft. Kein fremder Online-Renderer.
- `/tools/` stand in `.gitignore` (lokaler PHPUnit-PHAR aus `bin/run-tests.sh`). Ignoriert bleibt alles in `tools/`
  außer `tools/plantuml/`.
- Specs älterer Features enthalten keine Mermaid-Blöcke; README auch nicht. Umgestellt wird nur `docs/arc42/`.
- Die Docs-CI ist kein Tor für den Deploy (der hängt nur an „CI“).
