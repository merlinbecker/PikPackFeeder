# Tasks: Push-Upload-API und Modus je Rahmen

**Input**: [spec.md](spec.md), [plan.md](plan.md), [data-model.md](data-model.md), [contracts/push-api.md](contracts/push-api.md)

## Phase 1: Grundlagen

- [x] T001 Migration `migrations/006_push_upload.sql` (frames.mode, images.source/frame_id, frame_upload_keys, push_auth_failures); Tabellenliste in `tests/Integration/IntegrationTestCase.php`
- [x] T002 [P] `src/Auth/UploadKey.php` + `tests/Unit/Auth/UploadKeyTest.php`
- [x] T003 [P] `src/Auth/Throttle.php`: `push()`
- [x] T004 `src/Db/UploadKeyRepository.php`; `ImageRepository` (findLiveForFrame, createLive, replaceLive, listByOwner ohne push); `FrameRepository::setMode`
- [x] T005 `src/Http/Request.php`: `rawBody()`, `Content-Length`; `tests/Unit/Http/RequestTest.php` ergänzen

## Phase 2: US1 Push-Upload (P1)

- [x] T006 [P] Golden-Fixture `tests/fixtures/push/anchors.png` + `tests/fixtures/golden/push-anchors.frame` (unabhängig erzeugt, `tests/fixtures/make-push-fixtures.py`)
- [x] T007 [P] `src/Image/PushConverter.php` + `tests/Unit/Image/PushConverterTest.php` (Golden, 422-Fälle, Alpha, atkinson)
- [x] T008 `src/Push/PushEndpoint.php`, Route in `src/App.php`, `X-Next-Wake-Seconds` nur für `/api/device/`
- [x] T009 `tests/Integration/PushUploadTest.php`: 200/JSON, Golden über Geräte-API, ETag-Wechsel, Überschreiben, 401 (fehlend/falsch/widerrufen/ppk), 404 (fremder Rahmen/unbekannte ID), 413, 415, 422, 400, 429 (Drosselung, Rate-Limit), kein X-Next-Wake-Seconds

## Phase 3: US2 Schlüsselverwaltung (P1)

- [x] T010 `FrameController::createUploadKey/revokeUploadKey`, Routen, `templates/frames/upload-key-once.php`, Karte in `templates/frames/show.php`
- [x] T011 `bin/create-upload-key.php`
- [x] T012 Tests (in `PushUploadTest`): einmalige Anzeige, nur Hash gespeichert, neu erzeugen/widerrufen, Unabhängigkeit vom Geräteschlüssel

## Phase 4: US3 Modus je Rahmen (P1)

- [x] T013 `src/Device/ModeFrameSource.php`, Einbindung in `App`, `FrameController::setMode`, Umschalter in `show.php`, Hinweis in `frames/index.php`
- [x] T014 `tests/Integration/FrameModeTest.php`: Standard images, push → 204 ohne Live-Bild, Live-Frame 200/304, Playlist ignoriert, zurück auf images, Zeitplan unverändert, Playlist-Auswahl ohne Live-Bild, Rahmen löschen räumt auf

## Phase 5: Abschluss

- [x] T015 README (Push-API, Befehle), `specs/001-frame-management/contracts/device-api.md` Hinweis auf Modus
- [ ] T016 CI grün (Spec 009) ✔; offen: nach Merge: dev-Deploy mit Migration 006, Smoke-Test mit `curl`
