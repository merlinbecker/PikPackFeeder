# Specification Quality Checklist: Rahmen-Verwaltung und Bildauslieferung

**Purpose**: Validate specification completeness and quality before proceeding to planning
**Created**: 2026-11-12
**Feature**: [spec.md](../spec.md)

## Content Quality

- [x] No implementation details (languages, frameworks, APIs)
- [x] Focused on user value and business needs
- [x] Written for non-technical stakeholders
- [x] All mandatory sections completed

## Requirement Completeness

- [x] No [NEEDS CLARIFICATION] markers remain
- [x] Requirements are testable and unambiguous
- [x] Success criteria are measurable
- [x] Success criteria are technology-agnostic (no implementation details)
- [x] All acceptance scenarios are defined
- [x] Edge cases are identified
- [x] Scope is clearly bounded
- [x] Dependencies and assumptions identified

## Feature Readiness

- [x] All functional requirements have clear acceptance criteria
- [x] User scenarios cover primary flows
- [x] Feature meets measurable outcomes defined in Success Criteria
- [x] No implementation details leak into specification

## Notes

- FR-018 geklärt (2026-11-12): eigenes Wechselintervall pro Rahmen + manuelles Weiterschalten.
- Bewusst genannte Geräte-Details (Header-Namen, 30 000 Byte) stehen nur in den Annahmen als
  externe Abhängigkeit zur Firmware, nicht in den Anforderungen.

## Quickstart-Durchlauf auf dev (2026-11-12, T080)

- §2 Automatisierte Tests: `bin/test.sh` → OK, 236 Tests (127 Unit, 109 Integration).
- §3 Simulator gegen `picpack-dev.meconbe.de` mit echtem Rahmen-Key, 3 Testbildern:
  - leere Playlist → `204`, Wake 900 ✔
  - erster Abruf → `200`, 30 000 Byte, ETag ✔; erneut → `304` ✔
  - `+61/+122/+183 min` → Bild 2, 3, wieder 1 (Rotation) ✔
  - Zeitplan Mo–Fr 07–19: Di 10:00 → 900, Di 18:55 → 43 500, Fr 19:30 → 86 400, So 08:00 → 82 800 ✔
  - Key widerrufen → `401`, Wake 3600 ✔; wiederhergestellt → `304` ✔
  - Telemetrie (Batterie, Firmware) gespeichert ✔
- §4 Smoke-Test: HTTP→HTTPS `301`, `config/`, `storage/`, `src/`, `tests/` nicht erreichbar, `.htaccess` `403` ✔
- Offen: Sichtprüfung der Vorschauen durch den Nutzer im Browser (T055); prod-Rollout (T081).
