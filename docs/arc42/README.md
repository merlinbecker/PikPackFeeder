# Architektur von PikPackFeeder nach arc42

Ein Dokument pro Kapitel. Diagramme sind PlantUML-Blöcke (C4 bzw. Sequenz), Regel und Prüfung in Kapitel 8
„Dokumentation und Diagramme“. Wird etwas gebaut oder entschieden, kommt es ins passende Kapitel: Bausteine nach 5, Abläufe
nach 6, Entscheidungen als ADR nach 9, neue Risiken nach 11. Die Verfassung
([`.specify/memory/constitution.md`](../../.specify/memory/constitution.md)) verlangt, dass diese Dokumente mit jeder
Architekturänderung aktuell bleiben.

Quellen: Specs [`001`–`013`](../../specs/), Verfassung, Code, Geräte-API
([Vertrag](../../specs/001-frame-management/contracts/device-api.md)), Push-API
([Vertrag](../../specs/008-push-upload-api/contracts/push-api.md)), Deploy-Workflows
([`.github/workflows/`](../../.github/workflows/)), Firmware-Anforderungen
([`docs/firmware-requirements.md`](../firmware-requirements.md)). Letzter Gesamtdurchgang: 2026-11-30 (Spec 012), Diagramme auf PlantUML umgestellt in Spec 013.

| Kapitel | Inhalt |
| --- | --- |
| 1 | [Einführung und Ziele](01-einfuehrung-und-ziele.md) |
| 2 | [Randbedingungen](02-randbedingungen.md) |
| 3 | [Kontextabgrenzung](03-kontextabgrenzung.md) |
| 4 | [Lösungsstrategie](04-loesungsstrategie.md) |
| 5 | [Bausteinsicht](05-bausteinsicht.md) |
| 6 | [Laufzeitsicht](06-laufzeitsicht.md) |
| 7 | [Verteilungssicht](07-verteilungssicht.md) |
| 8 | [Querschnittliche Konzepte](08-querschnittliche-konzepte.md) |
| 9 | [Architekturentscheidungen](09-architekturentscheidungen.md) |
| 10 | [Qualitätsszenarien](10-qualitaetsszenarien.md) |
| 11 | [Risiken und technische Schulden](11-risiken.md) |
| 12 | [Glossar](12-glossar.md) |
