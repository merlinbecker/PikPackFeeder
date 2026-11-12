# Tasks: Rahmen pausieren

- [x] T001 Migration `migrations/004_pause.sql`, dev + test migrieren
- [x] T002 [P] Tests `tests/Unit/Schedule/NextWakeCalculatorTest.php` (Pause: Obergrenze, Rest bis Ende, abgelaufen, Vorrang vor Plan)
- [x] T003 [P] Tests `tests/Integration/FramePauseTest.php` (setzen/validieren/beenden, Weckzeiten, kein Bildwechsel, Anzeige)
- [x] T004 `NextWakeCalculator`, `FrameEndpoint`, `PlaylistService`, `FrameRepository::setPausedUntil`
- [x] T005 `FrameController::pause/clearPause`, Routen in `src/App.php`, Templates `frames/show.php`, `frames/index.php`
- [x] T006 `bin/test.sh` grün, dev Smoke-Test
- [x] T007 prod: Deploy + Migration 004, beide Rahmen bis So 15.11. 18:00 pausieren (mit Nutzer)
