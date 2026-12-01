# Tasks: Externe Quelle je Rahmen

**Input**: [spec.md](spec.md), [plan.md](plan.md), [data-model.md](data-model.md), [contracts/picpak-pull.md](contracts/picpak-pull.md)
(Teil B, B001–B008 aus Spec 039 von pocket-concierge)

## Phase 1: Grundlagen

- [x] T001 (B001) Spec, Plan, Datenmodell, Vertrag `contracts/picpak-pull.md` übernommen
- [x] T002 (B002) Migration `migrations/007_pull_source.sql`, `src/Db/PullSourceRepository.php`; Tabellenliste in
  `tests/Integration/IntegrationTestCase.php`
- [x] T003 (B003) [P] `src/Util/SecretBox.php` + `tests/Unit/Util/SecretBoxTest.php`; `pull_secret` in
  `config/config.example.php` (Platzhalter) und `src/Pull/PullSettings.php` (ohne Wert aus)
- [x] T004 (B004) `src/Image/LiveSlot.php` aus `PushEndpoint::storeLive`; `PushUploadTest` unverändert grün

## Phase 2: US1 Abholen beim Kontakt (P1)

- [x] T005 (B005) [P] `src/Pull/PullHttp.php`, `PullHttpResponse.php`, `CurlPullHttp.php`, `PullClient.php`,
  `PullResult.php`; `tests/Unit/Pull/PullClientTest.php` (Kopfzeilen, Statusauswertung, `Retry-After`, ETag),
  `tests/Unit/Pull/CurlPullHttpTest.php` (`http://` abgelehnt, Netzfehler ohne Ausnahme)
- [x] T006 (B006) `src/Device/PullFrameSource.php`; `FrameSource::currentFrame` mit optionaler Weckzeit,
  `ModeFrameSource`, `PlaylistService`, `FrameEndpoint`; Verdrahtung in `src/App.php`
- [x] T007 (B006) `tests/Integration/PullSourceTest.php`: 200 (bitgleich zu Push), Kopfzeilen inkl. `X-Next-Poll-Eta`,
  304, 204, 401, 429 + `Retry-After`, Wartezeit nach Fehler, Zeitüberschreitung, kaputtes PNG, falsche Maße,
  Modus „Bilder“ fragt nicht, Ausnahme in der Quelle → letztes Bild

## Phase 3: US2 Einrichten und Testen (P1)

- [x] T008 (B007) `FrameController::saveSource/deleteSource/testSource`, Routen, Abschnitt „Externe Quelle“ in
  `templates/frames/show.php` (CSRF wie bestehende Formulare)
- [x] T009 (B007) Tests: Speichern nur `https`, Schlüssel verschlüsselt und nie in der Seite, Hinweis letzte 4 Zeichen,
  URL ändern behält Schlüssel, Entfernen, „Quelle testen“ ändert Live-Bildplatz nicht, ohne `pull_secret` gesperrt

## Phase 4: Abschluss

- [x] T010 (B008) arc42 Kapitel 3, 5, 6, 7, 8, 9 (ADR 22), 11; `docs/betrieb.md`; README; Log ohne Schlüssel
- [x] T011 CI: Erweiterungen `curl`, `sodium` in `.github/workflows/ci.yml` ausdrücklich
- [ ] T012 CI grün; offen nach Merge: dev-Deploy mit Migration 007, `pull_secret` setzen, Quelle eintragen,
  „Quelle testen“
