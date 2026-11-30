# Specification Quality Checklist: Deploy per FTPS und Migrations-Endpunkt

**Purpose**: Vollständigkeit und Qualität der Spec vor der Planung prüfen
**Created**: 2026-11-30
**Feature**: [spec.md](../spec.md)

## Content Quality

- [x] Fokus auf Nutzen für den Nutzer (Deploy ohne SSH, Einrichtung ohne Vorwissen)
- [x] Alle Pflichtabschnitte ausgefüllt
- [x] Technische Details nur, wo die Vorgabe sie festlegt (FTPS/lftp, Endpunkt-Pfad, Secret-Namen)

## Requirement Completeness

- [x] Keine [NEEDS CLARIFICATION]-Marker (Annahmen A-001 … A-008)
- [x] Anforderungen testbar (FR-011)
- [x] Erfolgskriterien messbar
- [x] Randfälle: falscher Zielordner, ungültiges Zertifikat, fehlender Token, paralleler Lauf, Drosselung
- [x] Abgrenzung: Erst-Setup einer leeren Stage bleibt manuell (A-005), `bin/deploy.sh` bleibt (A-006)

## Feature Readiness

- [x] Jede User Story hat Akzeptanzkriterien
- [x] Keine persönlichen Werte (Domains, Pfade, Konten) in der Spec
