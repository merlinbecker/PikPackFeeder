# Tasks: Batterie- und Meldungsverlauf

- [x] T001 Migration `migrations/005_frame_contacts.sql`, dev + test
- [x] T002 [P] Unit-Tests `tests/Unit/Device/BatteryTrendTest.php`, `tests/Unit/Admin/BatteryChartTest.php`
- [x] T003 [P] Integration `tests/Integration/ContactHistoryTest.php`
- [x] T004 `FrameRepository::logContact/contactsSince`, `FrameEndpoint` (alle Antworten mit Frame), Aufräumen > 400 Tage
- [x] T005 `src/Device/BatteryTrend.php`, `src/Admin/BatteryChart.php` (SVG), `FrameController::show`, `templates/frames/show.php`, Warnung in `frames/index.php`
- [x] T006 Tests grün, dev, prod (Migration 005)
- [ ] T007 Rahmen: `BATT ON`, `BATT ARM 3300` per Konsole (mit Nutzer, Hardware)
