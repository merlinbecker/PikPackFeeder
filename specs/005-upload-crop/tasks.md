---

description: "Task list for 005-upload-crop"
---

# Tasks: Bildausschnitt beim Hochladen wählen

**Tests**: zuerst, auf dev via `bin/test.sh`. Plan: [plan.md](plan.md), Contract: [contracts/crop.md](contracts/crop.md).

## Phase 1: Foundational

- [x] T001 Cropper.js 1.6.2 lokal ablegen (`public/assets/vendor/cropperjs-1.6.2/`: min.js, min.css, LICENSE, SHA256SUMS)
- [x] T002 Create `migrations/003_crop.sql` (images `crop_x`, `crop_y`, `crop_w`, `crop_h` DOUBLE NULL), dev + test migrieren

## Phase 2: US1+US2 – Server-Pipeline (P1)

- [x] T003 [P] Write `tests/Unit/Image/CropRectTest.php` (Validierung laut Contract, Standard aus fit_mode crop/contain, Parsing aus Formularfeldern inkl. „alle fehlen" vs. „teilweise")
- [x] T004 [P] Write `tests/Unit/Image/FitterRectTest.php` (Rechteck = ganzes Bild 4:3 → identisch zu fit crop; Rechteck größer als Bild → Bild mittig/an Position, Rest weiß; Maske korrekt; negatives x/y; Teilüberlappung)
- [x] T005 [P] Write `tests/Unit/Image/ImageConverterCropTest.php` (Füllfläche nach Atkinson exakt Code 1; Ergebnis mit Standard-Rechteck == bisheriges Ergebnis für crop/contain bis auf Maskenregel; Version 3)
- [x] T006 Create `src/Image/CropRect.php`; extend `src/Image/Fitter.php` (`fitRect` + Maske) und `src/Image/ImageConverter.php` (CropRect, Maske → Weiß, PIPELINE_VERSION 3) – macht T003–T005 grün; Golden-Tests ggf. anpassen
- [x] T007 Extend `src/Db/ImageRepository.php` (crop_* speichern/lesen)
- [x] T008 [P] Write `tests/Integration/UploadCropTest.php` (Upload mit gültigem/ungültigem/teilweisem/fehlendem crop; Neu-aufbereiten behält crop; GET original nur mit Sitzung & Owner; POST crop bei edited ohne/mit confirm; Ergebnis-Frame entspricht Rechteck)
- [x] T009 Update `src/Admin/ImageController.php` + Routen in `src/App.php` (Upload mit crop, settings behält crop, `/images/{id}/original`, `/images/{id}/crop` GET/POST) – macht T008 grün
- [x] T010 `bin/reconvert.php`: gespeicherten Ausschnitt verwenden (sonst Standard aus fit_mode)

## Phase 3: US1–US4 – Dialog im Browser (P1/P2)

- [x] T011 Create `templates/partials/crop-dialog.php` (Vollbild-Dialog: Rahmen-Fläche, Buttons Füllen/Einpassen/Abbrechen/Übernehmen, Zoom-Regler für Desktop) und `public/assets/crop.css`
- [x] T012 Create `public/assets/crop.js` (Cropper.js-Setup laut plan.md R1; Dateiauswahl → Dialog → versteckte Felder → Submit; Füllen/Einpassen; Overlay verdeckter Rand; Regler/Mausrad; Grenzen laut Contract; Ladeanzeige beim Upload)
- [x] T013 Update `templates/images/index.php` (Upload: fit_mode-Auswahl entfernen, versteckte crop-Felder, Dialog einbinden; pro Bild „Ausschnitt ändern") und create `templates/images/crop.php` (Dialog vorbelegt, `confirm`-Checkbox bei edited)
- [x] T014 Deploy dev, `bin/test.sh` grün, Smoke-Test (Assets 200, Seiten 200/303)

## Phase 3b: US5 – Duplizieren & Umbenennen (P2, nach Abschluss von T002–T010)

- [x] T017 Write `tests/Integration/ImageCopyTest.php` (Duplizieren: neue public_id, Titel „… (Kopie)", Dateien kopiert und unabhängig, crop/tiles/edited übernommen, keine Playlist; Umbenennen 1–128 Zeichen, leer → Fehler, fremde ID 404; Editor „als Kopie speichern" → neues Bild mit gesendetem Stand, Ausgangsbild unverändert)
- [x] T018 Implement `POST /images/{id}/duplicate`, `POST /images/{id}/rename`, `POST /images/{id}/tiles` mit `{"as_copy": true}` (Antwort enthält `edit_url` der Kopie) in `src/Admin/ImageController.php`, `src/Admin/EditorController.php`, `src/Db/ImageRepository.php`, `src/Image/ImageStore.php` (copy), Routen in `src/App.php`
- [x] T019 UI: `templates/images/index.php` (Name ändern, „Duplizieren"), `templates/images/edit.php` + `public/assets/editor.js` („Als Kopie speichern" → Weiterleitung in den Editor der Kopie)

## Phase 4: Abnahme

- [ ] T015 Nutzer-Test am Handy (zusammen mit Spec 002), Rückmeldungen einarbeiten
- [ ] T016 Doku, prod-Rollout (Migrationen 002+003), Spec 005 schließen, Commit + Push
