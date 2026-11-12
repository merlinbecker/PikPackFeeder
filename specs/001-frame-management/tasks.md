---

description: "Task list for 001-frame-management"
---

# Tasks: Rahmen-Verwaltung und Bildauslieferung

**Input**: Design documents from `specs/001-frame-management/`

**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/, quickstart.md

**Tests**: Verpflichtend laut Constitution V. Pro Story werden die Tests **zuerst** geschrieben,
auf dev deployt und müssen **fehlschlagen**, bevor implementiert wird.

**Organization**: Tasks are grouped by user story to enable independent implementation and testing of each story.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel (different files, no dependencies)
- **[Story]**: Which user story this task belongs to (US1–US4)

## Konventionen

- Namespace `PicPakFeeder\` → `src/` (Autoloader in `src/bootstrap.php`, kein Composer).
- Server-CLI ist **`php85`** (nicht `php`). Tests laufen **nur auf der dev-Stage** per SSH:
  `bin/test.sh [filter]` = `bin/deploy.sh dev` + `ssh allinkl '… bin/run-tests.sh [filter]'`.
- Debug-Ausgaben nur über `PicPakFeeder\Log` nach `storage/logs/`, nie in HTTP-Antworten.
- Alle Zeiten in der DB in UTC (`DATETIME(3)`); Zeitzonen-Logik nur im Code.

## Bereits erledigt (Phase 0, all-inkl-Setup)

SSH-Alias `allinkl`, `bin/deploy.sh`, `public/.htaccess` (CGIPassAuth verifiziert),
`src/bootstrap.php`, `src/Config.php`, `src/Log.php`, `bin/check-db.php`, `config/config.php` auf
dev (`db` + `test_db`) und prod, alle DB-Verbindungen OK, HTTPS erzwungen.

---

## Phase 1: Setup (Test-Infrastruktur)

**Purpose**: Tests auf der dev-Stage ausführbar machen

- [x] T001 Create `bin/run-tests.sh` (läuft auf dem Server): lädt `phpunit.phar` (PHPUnit 12, feste Version, SHA-256 prüfen) nach `tools/` falls fehlend, führt `php85 tools/phpunit.phar -c phpunit.xml "$@"` aus
- [x] T002 [P] Create `phpunit.xml` (Testsuites `Unit` = `tests/Unit`, `Integration` = `tests/Integration`, bootstrap `tests/bootstrap.php`, `failOnWarning`)
- [x] T003 [P] Create `bin/test.sh` (lokal): `bin/deploy.sh dev` + `ssh allinkl 'cd www/htdocs/w0145839/picpack-dev.meconbe.de && bin/run-tests.sh "$@"'`, Exit-Code durchreichen
- [x] T004 Create `tests/bootstrap.php`: lädt `src/bootstrap.php`, setzt Konstante `PPF_TESTING=true`, damit `Database` immer `test_db` verwendet; bricht ab, wenn `test_db.name` == `db.name`
- [x] T005 Create `tests/Unit/SmokeTest.php` (eine triviale Assertion) und per `bin/test.sh` auf dev verifizieren, dass die Pipeline grün läuft

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: Datenbank, HTTP-Grundgerüst, Sitzungen – Voraussetzung für alle Stories

**⚠️ CRITICAL**: No user story work can begin until this phase is complete

### Tests zuerst

- [x] T006 [P] Write `tests/Unit/Http/RouterTest.php`: Methoden-/Pfad-Matching, Platzhalter `{id}`, 404, 405
- [x] T007 [P] Write `tests/Unit/Http/CsrfTest.php`: Token pro Sitzung, `hash_equals`-Prüfung, fehlendes/falsches Token → abgewiesen
- [x] T008 [P] Write `tests/Unit/Util/RandomIdTest.php`: `public_id` genau 22 Zeichen Base64url, keine Kollision in 10 000 Erzeugungen

### Implementierung

- [x] T009 Create `src/Db/Database.php`: PDO-Factory (`db` bzw. `test_db` wenn `PPF_TESTING`), `utf8mb4`, `ERRMODE_EXCEPTION`, `ATTR_EMULATE_PREPARES=false`, `SET time_zone='+00:00'`
- [x] T010 Create `migrations/001_init.sql` laut `data-model.md`: Tabellen `users`, `frames`, `schedule_windows`, `images`, `playlist_entries`, `login_attempts`, `device_auth_failures` (InnoDB, utf8mb4, FKs inkl. `ON DELETE CASCADE`/`SET NULL` wie dokumentiert; u. a. `frames.key_hash CHAR(64) UNIQUE NULL`, `frames.poll_interval_s` Standard 900, `frames.switch_mode ENUM('interval','manual')` Standard `interval`, `frames.switch_interval_s` Standard 3600, `frames.timezone` Standard `Europe/Berlin`, `images.fit_mode ENUM('crop','contain')`, `images.dither ENUM('atkinson','none')`, `playlist_entries UNIQUE(frame_id, image_id)`, `schedule_windows.weekday` 1–7, `start_minute` 0–1439, `end_minute` 1–1440)
- [x] T011 Create `bin/migrate.php`: Tabelle `schema_migrations`, wendet `migrations/*.sql` sortiert und genau einmal an; Option `--test` für `test_db`
- [x] T012 [P] Create `src/Util/RandomId.php` (16 Zufallsbytes → Base64url, 22 Zeichen)
- [x] T013 [P] Create `src/Clock.php` (Interface) mit `src/SystemClock.php` und `src/FixedClock.php` (für Tests); Override per Request-Header `X-Debug-Now` **nur** wenn `Config::debug()` true ist
- [x] T014 [P] Create `src/Http/Request.php` und `src/Http/Response.php` (Status, Header, Body; `Authorization` aus `HTTP_AUTHORIZATION` oder `REDIRECT_HTTP_AUTHORIZATION`)
- [x] T015 Create `src/Http/Router.php` (GET/POST, Platzhalter `{id}`, 404/405) – macht T006 grün
- [x] T016 [P] Create `src/Http/Session.php`: Cookie `Secure; HttpOnly; SameSite=Lax`, `session_regenerate_id` nach Login, Idle-Timeout 60 min (umgesetzt als `src/Http/NativeSessionStore.php` + `SessionStore`/`ArraySessionStore`; Idle-Timeout in `AdminAuth`)
- [x] T017 [P] Create `src/Http/Csrf.php` – macht T007 grün
- [x] T018 [P] Create `src/Http/SecurityHeaders.php`: CSP `default-src 'self'; img-src 'self' data:; script-src 'self'; style-src 'self'; frame-ancestors 'none'`, plus die Header aus `.htaccess` als Fallback
- [x] T019 [P] Create `src/View.php` (Template-Rendering, `e()`-Helper mit `htmlspecialchars` ENT_QUOTES) und `templates/layout.php`
- [x] T020 Create `src/App.php`: baut Config, Clock, Database, Router und dispatcht `Request` → `Response`; globaler Fehler-Handler loggt Exception und liefert generisches 500 (ohne Details)
- [x] T021 Replace Setup-Probe in `public/index.php` durch Front-Controller (`App::handle(Request::fromGlobals())->send()`)
- [x] T022 Create `tests/Integration/IntegrationTestCase.php`: migriert `test_db`, leert alle Tabellen vor jedem Test, `FixedClock`, In-Process-Aufruf `App::handle()` mit künstlichen Requests (kein HTTP), Helper `loginAsAdmin()`
- [x] T023 Deploy + `php85 bin/migrate.php` auf dev, `bin/test.sh` grün; `curl https://picpack-dev.meconbe.de/` liefert weiterhin 200/Redirect

**Checkpoint**: Fundament steht – Stories können beginnen

---

## Phase 3: User Story 1 – Rahmen registrieren und sicher verbinden (Priority: P1) 🎯 MVP

**Goal**: Admin-Login, Rahmen anlegen/umbenennen/löschen, Key einmalig anzeigen, widerrufen/neu
erzeugen; Rahmen meldet sich mit Key an, Übersicht zeigt letzte Meldung + Telemetrie.

**Independent Test**: Rahmen anlegen, `bin/simulate-device.sh` mit dem Key → `204` + Eintrag in
der Übersicht; falscher/widerrufener Key → `401`.

### Tests für User Story 1 (zuerst schreiben, müssen fehlschlagen)

- [x] T024 [P] [US1] Write `tests/Unit/Auth/DeviceKeyTest.php`: Format `ppk_` + 43 Zeichen Base64url (256 Bit), Hash = SHA-256 hex (64 Zeichen), `key_hint` = erste 8 Zeichen, Parser lehnt falsche Formate ab
- [x] T025 [P] [US1] Write `tests/Integration/AdminLoginTest.php`: ohne Sitzung → Redirect `/login`; korrektes Passwort → Zugang; falsches → Fehlermeldung; nach 5 Fehlversuchen in 15 min → gesperrt (auch mit richtigem Passwort); Logout; POST ohne CSRF-Token → 403; Idle-Timeout 60 min
- [x] T026 [P] [US1] Write `tests/Integration/FrameKeyTest.php`: Rahmen anlegen (Name 1–64 Zeichen, pro Eigentümer eindeutig) → Key genau einmal in der Antwort, danach nur `key_hint`; nur Hash in DB; Key neu erzeugen → alter Key sofort ungültig; widerrufen → `key_hash` NULL; Rahmen löschen
- [x] T027 [P] [US1] Write `tests/Integration/DeviceAuthTest.php` (Contract `contracts/device-api.md`): fehlender, falsch formatierter, unbekannter, widerrufener Key und gelöschter Rahmen → **identische** `401` (Body `{"error":"unauthorized"}`, `WWW-Authenticate: Bearer`, `X-Next-Wake-Seconds: 3600`); ≥ 5 Fehlversuche/15 min von einer IP → `429` mit `Retry-After`; gültiger Key + leere Playlist → `204` mit `X-Next-Wake-Seconds: 900`, `Cache-Control: no-store`; `last_seen_at`, `last_ip`, `battery_mv` (0–10 000), `firmware_version` (max. 32 Zeichen `[A-Za-z0-9._+-]`) gespeichert; ungültige optionale Header werden ignoriert

### Implementierung für User Story 1

- [x] T028 [P] [US1] Create `src/Auth/DeviceKey.php` (generate, hash, hint, parseBearer) – macht T024 grün
- [x] T029 [P] [US1] Create `src/Db/UserRepository.php` und `src/Db/FrameRepository.php` (CRUD, `findByKeyHash`, `updateTelemetry`, alle Abfragen mit `owner_id`)
- [x] T030 [US1] Create `src/Auth/AdminAuth.php`: `password_hash` mit `PASSWORD_ARGON2ID` (Fallback `PASSWORD_DEFAULT`), `password_verify`, Rehash bei Bedarf
- [x] T031 [US1] Create `src/Auth/Throttle.php`: Login (`login_attempts`) und Gerät (`device_auth_failures`), 5 Fehlversuche/15 min, opportunistisches Löschen alter Zeilen
- [x] T032 [US1] Create `bin/create-admin.php <username>`: Passwort zweimal verdeckt abfragen, min. 12 Zeichen; Abbruch, wenn bereits ein Admin existiert (FR-002)
- [x] T033 [US1] Create `src/Admin/AuthController.php` + `templates/login.php` (GET/POST `/login`, POST `/logout`) – macht T025 grün
- [x] T034 [US1] Create `src/Admin/FrameController.php` + `templates/frames/index.php`, `templates/frames/show.php`, `templates/frames/key-once.php` (Routen laut `contracts/admin-ui.md`: `/`, `/frames`, `/frames/{id}`, `/rename`, `/delete`, `/key`, `/key/revoke`; Key-Seite mit Kopier-Button und Konsolen-Einrichtungshinweis, `Cache-Control: no-store`) – macht T026 grün
- [x] T035 [P] [US1] Create `src/Device/Telemetry.php` (Header `X-Battery-mV`, `X-Firmware-Version` validieren)
- [x] T036 [US1] Create `src/Device/FrameEndpoint.php` für `GET /api/device/v1/frame`: Auth, Drosselung, Telemetrie, vorerst `204` mit `X-Next-Wake-Seconds` = `poll_interval_s` (geklemmt 60…86 400); Debug-Log je Abruf – macht T027 grün
- [x] T037 [P] [US1] Create `public/assets/app.css` (schlichtes Layout, mobil nutzbar) und `public/assets/app.js` (Kopier-Button, Lösch-Bestätigung; kein Inline-JS wegen CSP)
- [x] T038 [P] [US1] Create `bin/simulate-device.sh` (lokal, curl): `--stage dev|prod`, `--key`, `--battery`, `--fw`, `--now` (→ `X-Debug-Now`), speichert ETag in `.sim-state/<keyhint>.etag` und Body in `frame.bin`, gibt Status, ETag, `X-Next-Wake-Seconds`, Body-Größe aus
- [x] T039 [US1] Deploy, `bin/test.sh` grün, `php85 bin/create-admin.php` auf dev, Quickstart §3 Schritte 1, 2, 8 und §4 (Smoke-Test) manuell durchführen

**Checkpoint**: Rahmen lassen sich sicher registrieren; Simulator meldet sich erfolgreich

---

## Phase 4: User Story 2 – Bilder hochladen und als Rahmen-Vorschau sehen (Priority: P1)

**Goal**: Upload JPEG/PNG, Original speichern, deterministische Panel-Version 400×300 BWRY,
pixelgenaue Vorschau, Einstellungen Zuschnitt/Einpassen + Dithering, Löschen.

**Independent Test**: Foto hochladen → Vorschau 400×300 nur in 4 Farben; Golden-Tests bitgleich.

### Tests für User Story 2 (zuerst schreiben, müssen fehlschlagen)

- [x] T040 [P] [US2] Create `tests/fixtures/make-fixtures.php` (erzeugt reproduzierbar: Farbverlauf 400×300 als RGB-Rohdaten, Quer-/Hochformat-JPEG, PNG mit Transparenz, JPEG mit EXIF-Orientation 6, 50×50-PNG, Testbild mit Eckmarkierungen) und die erzeugten Dateien in `tests/fixtures/`
- [x] T041 [P] [US2] Write `tests/Unit/Image/QuantizerTest.php`: Ausgabe 120 000 Codes, nur 0–3; reine Palettenfarben → exakt ihr Code; Gleichstand → niedrigster Code; Atkinson und `none` jeweils bitgleich zu `tests/fixtures/golden/gradient-atkinson.codes` bzw. `gradient-none.codes`; zweimal ausführen → identisch
- [x] T042 [P] [US2] Write `tests/Unit/Image/FramePackerTest.php`: genau 30 000 Byte; Pixel (0,0) Code 3 → Byte `((299-0)*400+0)/4`, Bits 7–6; Pixel (399,299) → Byte 99, Bits 1–0; Round-Trip pack/unpack
- [x] T043 [P] [US2] Write `tests/Unit/Image/FitterTest.php`: `crop` schneidet mittig auf 4:3, `contain` mit weißem Rand, Ausgabe immer 400×300, 50×50 wird hochskaliert
- [x] T044 [P] [US2] Write `tests/Unit/Image/DecoderTest.php`: EXIF-Orientation 6 → gedreht; PNG-Transparenz → Weiß; GIF/Text/beschädigt → `InvalidImage`; > 40 Megapixel → abgelehnt (Header-Prüfung vor dem Dekodieren)
- [x] T045 [P] [US2] Write `tests/Integration/ImageUploadTest.php`: JPEG/PNG-Upload → in Bibliothek, Dateien in `storage/` vorhanden, `frame_sha256` gesetzt; > 20 MB, GIF, `.jpg`-Endung mit Textinhalt → verständliche Fehlermeldung; Vorschau ohne Sitzung → Redirect/403; Einstellungen ändern → neu konvertiert; Löschen entfernt Dateien und Playlist-Einträge

### Implementierung für User Story 2

- [x] T046 [P] [US2] Create `src/Image/Palette.php` (Codes 0 = Schwarz (0,0,0), 1 = Weiß (255,255,255), 2 = Gelb (255,255,0), 3 = Rot (255,0,0); `nearest()` mit quadratischem Abstand, Gleichstand → niedrigster Code)
- [x] T047 [US2] Create `src/Image/Quantizer.php`: Atkinson-Dithering (Fehler 1/8 an x+1, x+2, (x−1,y+1), (x,y+1), (x+1,y+1), (x,y+2)) in Ganzzahl-Arithmetik, Modus `none` – macht T041 grün; Golden-Files einmalig erzeugen, Vorschau visuell prüfen, dann committen
- [x] T048 [P] [US2] Create `src/Image/FramePacker.php` (2 bpp, MSB zuerst, vertikal gespiegelt; `pack()` und `unpack()`) – macht T042 grün
- [x] T049 [P] [US2] Create `src/Image/Decoder.php` (Inhaltsprüfung per `getimagesizefromstring`, Megapixel-Limit, GD-Dekodierung, EXIF-Drehung falls `exif` vorhanden, Alpha auf Weiß) – macht T044 grün
- [x] T050 [P] [US2] Create `src/Image/Fitter.php` (`crop`/`contain` mit `imagecopyresampled` auf 400×300) – macht T043 grün
- [x] T051 [P] [US2] Create `src/Image/PreviewRenderer.php` (Codes → PNG 400×300 in exakt den Palettenfarben)
- [x] T052 [US2] Create `src/Image/ImageStore.php` (Dateien `storage/originals/<public_id>`, `storage/frames/<public_id>.bin`, `storage/previews/<public_id>.png`, Rechte 0640) und `src/Image/ImagePipeline.php` (Decoder → Fitter → Quantizer → Packer → Preview; speichert `frame_sha256`, `pipeline_version`) (Pipeline umgesetzt als `src/Image/ImageConverter.php`)
- [x] T053 [US2] Create `src/Db/ImageRepository.php` (`title` max. 128 Zeichen, `original_mime` ENUM('image/jpeg','image/png'), `original_bytes` ≤ 20 MB, Abfragen mit `owner_id`)
- [x] T054 [US2] Create `src/Admin/ImageController.php` + `templates/images/index.php` (Routen `/images` GET/POST, `/images/{id}/settings`, `/images/{id}/delete`, `/images/{id}/preview.png` mit Sitzungsprüfung; Vorschau-CSS `image-rendering: pixelated`, nur ganzzahlige Skalierung) – macht T045 grün
- [x] T055 [US2] Deploy, `bin/test.sh` grün, Quickstart §3 Schritt 3 manuell (drei Fotos, Sichtprüfung der Vorschauen) — vom Nutzer gesichtet 2026-11-12

**Checkpoint**: Bildbibliothek mit korrekter Panel-Vorschau

---

## Phase 5: User Story 3 – Bilder Rahmen zuordnen und Reihenfolge festlegen (Priority: P2)

**Goal**: Playlist pro Rahmen, Wechselintervall bzw. „nur manuell", „Nächstes Bild",
Auslieferung `200`/`304` mit ETag, strikte Trennung zwischen Rahmen.

**Independent Test**: Zwei Rahmen mit verschiedenen Playlists; Simulator erhält je Rahmen nur
dessen Bilder in der richtigen Reihenfolge, zweiter Abruf → `304`.

### Tests für User Story 3 (zuerst schreiben, müssen fehlschlagen)

- [x] T056 [P] [US3] Write `tests/Unit/Playlist/PlaylistServiceTest.php`: [A,B,C] mit Intervall 3600 s → innerhalb der Stunde bleibt A, danach B, nach C wieder A; Modus `manual` wechselt nur bei `advance_requested`; aktuelles Bild entfernt → nächstes gültiges; leere Playlist → kein Bild (Test liegt als `tests/Integration/PlaylistServiceTest.php` vor, da der Service auf PDO-Repositories arbeitet)
- [x] T057 [P] [US3] Write `tests/Integration/DeviceDeliveryTest.php`: `200` mit genau 30 000 Byte, `Content-Type: application/octet-stream`, `ETag` = `"<frame_sha256>"`; `If-None-Match` passend → `304` ohne Body; Rahmen „Küche" erhält nie Bild nur aus „Büro" (SC-002); Bildwechsel nach `FixedClock` +61 min; „Nächstes Bild" wirkt beim nächsten Abruf; gelöschtes aktuelles Bild → nächstes
- [x] T058 [P] [US3] Write `tests/Integration/PlaylistAdminTest.php`: Bild hinzufügen/entfernen/hoch/runter; Positionen bleiben lückenlos 0-basiert; dasselbe Bild in zwei Playlists; doppelt im selben Rahmen → abgelehnt; fremder `public_id` → 404

### Implementierung für User Story 3

- [x] T059 [P] [US3] Create `src/Db/PlaylistRepository.php` (Einträge laden/ändern, Positionen in einer Transaktion neu durchnummerieren, Owner-Prüfung Rahmen = Bild)
- [x] T060 [US3] Create `src/Playlist/PlaylistService.php` (`currentImageFor(frame, now)`: Vorrücken bei fälligem Intervall oder `advance_requested`, setzt `current_entry_id`, `last_switch_at`) – macht T056 grün
- [x] T061 [US3] Extend `src/Device/FrameEndpoint.php`: aktuelles Bild über `PlaylistService`, `200` + Frame-Datei / `304` / `204`, `ETag` – macht T057 grün
- [x] T062 [US3] Create `src/Admin/PlaylistController.php` (`/frames/{id}/playlist`, `/frames/{id}/advance`) und Playlist-Abschnitt in `templates/frames/show.php` (Vorschaubilder, Hoch/Runter-Buttons, Hinzufügen aus Bibliothek) – macht T058 grün
- [x] T063 [US3] Add Wechselmodus/-intervall zu `/frames/{id}/settings` in `src/Admin/FrameController.php` und `templates/frames/show.php` (`switch_mode` `interval`|`manual`, `switch_interval_s` ≥ 60, Auswahl: 15 min, stündlich, 6 h, täglich)
- [x] T064 [US3] Show aktuelles Bild je Rahmen in `templates/frames/index.php`
- [x] T065 [US3] Deploy, `bin/test.sh` grün, Quickstart §3 Schritte 4–7 mit dem Simulator

**Checkpoint**: Mehrere Rahmen werden getrennt mit Playlists beliefert

---

## Phase 6: User Story 4 – Zeitplan für Meldungen (Priority: P2)

**Goal**: Wochen-Zeitplan pro Rahmen; Server berechnet `X-Next-Wake-Seconds`; Übersicht zeigt
überfällige Rahmen.

**Independent Test**: Zeitplan setzen, Simulator mit `--now` zu verschiedenen Zeiten → erwartete
Sekundenwerte.

### Tests für User Story 4 (zuerst schreiben, müssen fehlschlagen)

- [x] T066 [P] [US4] Write `tests/Unit/Schedule/NextWakeCalculatorTest.php` (Europe/Berlin, Fenster Mo–Fr 07:00–19:00, Intervall 900): Di 10:00 → 900; Di 18:55 → Sekunden bis Mi 07:00; Fr 19:30 → 86 400 (Klemmung); Sa 19:30 → Mo 07:00 bzw. 86 400; Fenster 22:00–02:00 über Mitternacht; Sommerzeit-Umstellung (letzter So im März/Oktober) korrekt; keine Fenster → Intervall; Ergebnis immer 60…86 400
- [x] T067 [P] [US4] Write `tests/Unit/Schedule/OverdueCalculatorTest.php`: überfällig, wenn `now > expected_next_at + max(600 s, 2 × poll_interval_s)`; nie gemeldet → „noch nie gemeldet" statt überfällig
- [x] T068 [P] [US4] Write `tests/Integration/ScheduleAdminTest.php`: Fenster speichern/löschen, Validierung (`weekday` 1–7, `start_minute` 0–1439, `end_minute` 1–1440), ungültige Zeitzone abgelehnt, `poll_interval_s` 60–86 400; Geräteabruf liefert danach den berechneten Wert und speichert `expected_next_at`

### Implementierung für User Story 4

- [x] T069 [P] [US4] Create `src/Db/ScheduleRepository.php` (Fenster je Rahmen laden/ersetzen in einer Transaktion)
- [x] T070 [US4] Create `src/Schedule/Schedule.php` und `src/Schedule/NextWakeCalculator.php` (`DateTimeImmutable` in Rahmen-Zeitzone, Kandidat = now + Intervall, außerhalb → nächster Fensterbeginn, Klemmung 60…86 400) – macht T066 grün
- [x] T071 [P] [US4] Create `src/Schedule/OverdueCalculator.php` – macht T067 grün
- [x] T072 [US4] Extend `src/Device/FrameEndpoint.php`: `X-Next-Wake-Seconds` aus `NextWakeCalculator`, `expected_next_at` speichern
- [x] T073 [US4] Add Zeitplan-Editor zu `/frames/{id}/settings` (`src/Admin/FrameController.php`, `templates/frames/schedule.php`: pro Wochentag Von/Bis, Meldeintervall, Zeitzone, Vorlage „werktags 7–19 Uhr") – macht T068 grün (Editor ist Teil von `templates/frames/show.php`, kein eigenes `schedule.php`)
- [x] T074 [US4] Show „überfällig"/„noch nie gemeldet"/„nächste Meldung erwartet um" in `templates/frames/index.php`
- [x] T075 [US4] Deploy, `bin/test.sh` grün, Simulator mit `--now` zu den Zeitpunkten aus T066 gegen dev

**Checkpoint**: Alle User Stories funktionieren unabhängig

---

## Phase 7: Polish & Cross-Cutting Concerns

- [x] T076 [P] Write `tests/Integration/SecurityHeadersTest.php` (CSP, `X-Frame-Options`, `nosniff`, Session-Cookie-Flags; keine Stacktraces in 500-Antworten)
- [x] T077 [P] Create `docs/firmware-requirements.md` (Anforderungen an die open-picpak-Anpassung aus `contracts/device-api.md`: Header, ETag in NVS, 304/204-Verhalten, Key per USB-Konsole)
- [x] T078 [P] Create `README.md` (Überblick, Stages, `bin/deploy.sh`, `bin/test.sh`, Migrationen, Admin anlegen, Simulator)
- [x] T079 Remove Platzhalter `index.htm` in beiden Stage-Ordnern auf dem Server (liegen außerhalb von `public/`, nur Aufräumen)
- [x] T080 Kompletten Quickstart (§2–§4) auf dev durchlaufen und Ergebnis in `specs/001-frame-management/checklists/requirements.md` notieren
- [x] T081 prod-Rollout: sauberer Git-Stand, `bin/deploy.sh prod`, `php85 bin/migrate.php`, `php85 bin/create-admin.php`, Quickstart §4 gegen `picpack.meconbe.de` (Zeit-Override wird ignoriert, keine Debug-Logs) — ausgerollt 2026-11-12 (Commit 8c158ea), Admin legt der Nutzer an

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)** → **Foundational (Phase 2)** → User Stories
- **US1 (Phase 3)**: braucht nur Phase 2 – MVP
- **US2 (Phase 4)**: braucht nur Phase 2 (unabhängig von US1, aber UI erst mit Login sinnvoll → praktisch nach US1)
- **US3 (Phase 5)**: braucht US1 (Rahmen, Geräte-Endpunkt) und US2 (Bilder)
- **US4 (Phase 6)**: braucht US1 (Geräte-Endpunkt); unabhängig von US2/US3
- **Polish (Phase 7)**: nach allen gewünschten Stories

### Within Each User Story

- Tests schreiben → deployen → müssen fehlschlagen → implementieren → `bin/test.sh` grün → manuell auf dev prüfen
- Repositories vor Services, Services vor Controllern/Endpunkten

### Parallel Opportunities

- Phase 2: T006–T008 parallel; T012–T014, T016–T019 parallel
- US1: T024–T027 parallel; T028, T029, T035, T037, T038 parallel
- US2: T040–T045 parallel; T046, T048–T051 parallel (Image-Klassen sind unabhängig)
- US4 kann parallel zu US2/US3 entwickelt werden

## Parallel Example: User Story 2

```bash
# Tests gleichzeitig anlegen:
T041 tests/Unit/Image/QuantizerTest.php
T042 tests/Unit/Image/FramePackerTest.php
T043 tests/Unit/Image/FitterTest.php
T044 tests/Unit/Image/DecoderTest.php

# Danach unabhängige Klassen gleichzeitig:
T046 src/Image/Palette.php
T048 src/Image/FramePacker.php
T049 src/Image/Decoder.php
T050 src/Image/Fitter.php
```

## Implementation Strategy

### MVP First (User Story 1)

1. Phase 1 + 2 abschließen
2. US1 umsetzen → auf dev mit Simulator validieren (Key-Sicherheit ist das Fundament)
3. **STOP & VALIDATE**

### Incremental Delivery

1. US1 → Rahmen registrierbar, Geräte-Auth steht
2. US2 → Bilder + Vorschau (ab hier sinnvoll vorzeigbar)
3. US3 → echte Auslieferung an mehrere Rahmen (**erstes Release auf prod möglich**)
4. US4 → Batterie sparen per Zeitplan
5. Parallel dazu: Firmware-Anpassung nach `docs/firmware-requirements.md` (separates Arbeitspaket)
