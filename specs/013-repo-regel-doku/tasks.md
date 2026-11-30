# Tasks: Repo-Regel – Spec Kit, arc42 und Diagramme als PlantUML C4

**Spec**: [spec.md](spec.md) | **Plan**: [plan.md](plan.md)

## Phase 1 – Regel (US1)

- [x] T001 Verfassung 1.4.0: Abschnitt „Spec Kit, arc42 und Diagramme“, Sync-Impact-Report, Versionszeile
- [x] T002 README „Mitarbeit“: Diagramm-Regel und Prüfbefehl

## Phase 2 – Werkzeug und CI (US2)

- [x] T003 `tools/plantuml/` aus dem Vorbild kopieren (ohne `__pycache__`), Herkunftshinweis in pumldoc.py und
  stil.puml, Eintrag in `THIRD_PARTY.md`
- [x] T004 `.gitignore`: `tools/plantuml/` versionieren, PHPUnit-PHAR weiter ignorieren
- [x] T005 `.github/workflows/docs.yml`: Jar aus `plantuml.lock` laden und prüfen, `pumldoc.py check --require-render`,
  pytest für pumldoc
- [x] T006 Deploy prüfen: `bin/deploy-ftps.sh dev --print-script` listet nichts aus `tools/`; PHPUnit-Test deckt es ab

## Phase 3 – Diagramme (US3)

- [x] T007 Kapitel 3: Kontext und technischer Kontext als C4
- [x] T008 Kapitel 5: Ebene 1 als C4-Komponente
- [x] T009 Kapitel 6: vier Abläufe als Sequenz, verdichtet
- [x] T010 Kapitel 7: Verteilung als C4-Deployment
- [x] T011 Kapitel 8 und arc42-README: Doku-Regel, Kapitel 9: ADR 21

## Phase 4 – Abschluss

- [x] T012 `pumldoc.py check --require-render`: 0 Fehler, kein Mermaid; pytest tools/plantuml
- [x] T013 Diff auf Geheimnisse prüfen, Commits, Push, PR
