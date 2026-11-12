# Implementation Plan: Rahmen pausieren

**Spec**: [spec.md](spec.md) | **Date**: 2026-11-12

- **DB**: Migration `004_pause.sql`: `frames.paused_until DATETIME(3) NULL` (UTC).
- **Weckzeit**: `NextWakeCalculator::secondsUntilNextWake(Schedule, now, ?pausedUntil)` – aktive Pause hat Vorrang vor dem Wochenplan.
- **Bildwechsel**: `PlaylistService::currentEntry` wechselt während einer aktiven Pause nicht.
- **Admin**: `POST /frames/{id}/pause` (Feld `until`, `datetime-local` in Rahmen-Zeitzone), `POST /frames/{id}/pause/clear`.
- **UI**: Karte „Pause“ auf der Rahmenseite, Hinweis in der Rahmenliste.
- **Constitution**: Geräte-API-Vertrag unverändert (II), deterministisch per FixedClock testbar (V), keine neue Abhängigkeit (IV).
