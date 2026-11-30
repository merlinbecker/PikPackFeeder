# Implementation Plan: Repo-Regel – Spec Kit, arc42 und Diagramme als PlantUML C4

**Branch**: `013-repo-regel-doku` | **Date**: 2026-11-30 | **Spec**: [spec.md](spec.md)

## Summary

Verfassung 1.3.0 → 1.4.0 um den Abschnitt „Spec Kit, arc42 und Diagramme“ ergänzen, `tools/plantuml/` aus dem Vorbild
(Pocket Concierge, Stand `c35a1b3`) übernehmen, CI „Docs“ anlegen und die 8 Mermaid-Diagramme in `docs/arc42/` als
PlantUML neu zeichnen, dabei verdichten. Kein PHP-Code betroffen.

## Technical Context

- **Werkzeug**: Python 3 (nur Standardbibliothek) für `pumldoc.py`, pytest für dessen Tests; Java, Graphviz,
  `plantuml-mit-1.2026.10.jar` (Version und SHA-256 in `tools/plantuml/plantuml.lock`).
- **C4-PlantUML**: lokale Kopie v2.14.0 (MIT) in `tools/plantuml/c4/`, Includes nur über Namen.
- **CI**: neuer Workflow `docs.yml`; Actions per Commit-Hash gepinnt wie in `ci.yml`. Den Jar lädt ein kurzer
  Shell-Schritt aus `plantuml.lock` (im Vorbild steckt das in `host/lib/architektur.sh`, das es hier nicht gibt).
- **Deploy**: Positivliste in `bin/deploy-ftps.sh` enthält `tools/` nicht; keine Änderung am Deploy.
- **.gitignore**: `/tools/` → `/tools/*` mit Ausnahme `!/tools/plantuml/`, dazu `__pycache__/`.

## Diagramme (vorher → nachher)

| Kapitel | Mermaid | PlantUML | Warum-Fokus |
| --- | --- | --- | --- |
| 3 fachlich | Flowchart | C4 Kontext | Wer spricht mit dem Server und mit welchem Schlüssel; der Server fragt nie selbst an |
| 3 technisch | Flowchart | C4 Container | Shared Hosting: alles über HTTPS bzw. FTPS, Daten außerhalb des Webroots |
| 5 | Flowchart, 11 Knoten | C4 Komponente, 6 Elemente | Drei Eingänge mit je eigenem Schlüssel, gemeinsame Fachlogik |
| 6 Abruf | Sequenz, 5 Teilnehmer | Sequenz, 3 Teilnehmer | Server bestimmt die Schlafdauer, ETag spart Funkzeit |
| 6 Push | Sequenz, 5 | Sequenz, 3 | Schlüssel je Rahmen, sichtbar erst beim nächsten Abruf |
| 6 Admin-Upload | Sequenz, 5 | Sequenz, 3 | Original bleibt, Zuschnitt serverseitig |
| 6 Deploy | Sequenz, 4 | Sequenz, 4 | Prüfungen vor dem Löschen, Freigabe außerhalb des Workflows |
| 7 | Flowchart | C4 Verteilung | Zwei getrennte Stages, Konfiguration und Daten fasst der Deploy nie an |

## Constitution Check

- I Security First: keine Geheimnisse; Workflow mit `permissions: contents: read`, PlantUML mit Sicherheitsprofil
  ALLOWLIST, nur lokale Includes. ✅
- IV Einfachheit: ein Werkzeug ohne Abhängigkeiten zur Laufzeit; nichts davon geht auf den Server. ✅
- VI Lizenzhygiene: C4-PlantUML (MIT) mit LICENSE und VERSION, Eintrag in `THIRD_PARTY.md`; PlantUML wird nur in der
  CI geladen (MIT-Variante). ✅
- Architekturdokumentation: betroffen sind Kapitel 3, 5, 6, 7 (Diagramme), 8 (Doku-Konzept), 9 (ADR 21) und das
  arc42-README. ✅
