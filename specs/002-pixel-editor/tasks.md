---

description: "Task list for 002-pixel-editor"
---

# Tasks: Kachel-Pixel-Editor (mobil, Hochformat)

**Tests**: zuerst (Constitution V), auf dev via `bin/test.sh`.

## Phase 1: Foundational – Kachelmodell (blockiert alles)

- [x] T001 Write `tests/Unit/Image/TileSetTest.php`: zerlegen 120 000 Codes → Set+Map; compose bitgleich (corners, gradient-Golden, weiß); Nummerierung = erstes Vorkommen zeilenweise; keine Duplikate; normalize entfernt ungenutzte/doppelte Kacheln; pack/unpack 100 Byte (20×20); leeres Bild = 1 Kachel; Validierung (Map 600 Byte, Index < n, 1 ≤ n ≤ 300); Kachelgröße als Konstante `TileSet::SIZE = 20`
- [x] T002 Create `src/Image/TileSet.php` (`fromCodes`, `compose`, `normalize`, `packTile`, `unpackTile`, `encodeMap`, `decodeMap`, `blank`) – macht T001 grün
- [x] T003 Create `migrations/002_tiles.sql` (images.tileset BLOB NULL, tilemap BLOB NULL, edited TINYINT(1) DEFAULT 0; pool_tiles laut data-model.md), auf dev + test migrieren
- [x] T004 Create `src/Image/TileStore.php`: Kachelstand laden (lazy aus frames/<id>.bin erzeugen), speichern = normalisieren → Frame + Vorschau + frame_sha256 neu schreiben, `edited` setzen
- [x] T005 Extend `src/Db/ImageRepository.php` um tileset/tilemap/edited

## Phase 2: US2+US3 – Editor-API (P1)

- [x] T006 [P] Write `tests/Integration/EditorApiTest.php`: GET tiles.json (lazy, Format laut Contract, fremde ID 404); POST speichern (normalisiert, neuer ETag, edited=1, Panel-Bild = compose, Gerät bekommt 200 mit neuem Bild); Validierungsfehler 422/413; CSRF fehlt → 403; POST /images/new → weißes Bild; Upload erzeugt Kacheln; Neu-aufbereiten bei edited=1 ohne Bestätigung → abgelehnt, mit Bestätigung → edited=0
- [x] T007 Create `src/Admin/EditorController.php` + Routen in `src/App.php` (`/images/{id}/edit`, `/images/{id}/tiles.json`, `/images/{id}/tiles`, `/images/new`); CSRF auch per Header `X-CSRF-Token` in `src/App.php` akzeptieren
- [x] T008 Update `src/Admin/ImageController.php`: Upload/Neu-aufbereiten erzeugen Kacheln; Bestätigung bei edited; `templates/images/index.php`: „Bearbeiten", „Neues leeres Bild", Badge „bearbeitet"

## Phase 3: US4 – Pool (P2)

- [x] T009 [P] Write `tests/Integration/PoolApiTest.php` (hinzufügen, Duplikat → gleicher Slot, 17. → 409, löschen, Owner-Trennung)
- [x] T010 Create `src/Db/PoolRepository.php`, `src/Admin/PoolController.php`, Routen `/pool.json`, `/pool`, `/pool/{slot}/delete`

## Phase 4: US1+US2+US5 – Mobiler Editor (P1)

- [x] T011 Create `templates/images/edit.php` (Hochformat-Layout: Canvas oben, Modus-Umschalter, Werkzeugleiste, Kachelliste, Pool, Speichern/Rückgängig) + `public/assets/editor.css`
- [x] T012 Create `public/assets/editor.js` – Zustand, Laden/Speichern (fetch + X-CSRF-Token), Rendern in Panel-Farben, verdeckte Ränder schraffiert
- [x] T013 editor.js Normalmodus: Skalierung 1×/2×/3× + Wischen/Tippen-Unterscheidung, Zelle setzen mit gewählter Kachel/Pool-Kachel, Kachelliste (Canvas, nummeriert, Häufigkeit, sortiert, paginiert)
- [x] T014 editor.js Zoom-Modus: 10×10-Pixel-Fenster (unabhängig von 20×20-Kacheln), 4 Farb-Buttons, Pfeile (5 px, Randbegrenzung), Mini-Übersicht, Tippen setzt/entfernt; beim Verlassen: Zellen normalisieren (wie TileSet::normalize)
- [x] T015 editor.js Rückgängig/Wiederholen (100 Schritte), Warnung bei ungespeichertem Verlassen, Pool-Aktionen (in Pool legen, löschen, einsetzen)
- [x] T016 Deploy dev, `bin/test.sh` grün, Seiten-Smoke-Test (curl: Editor-Seite 200, JS/CSS ausgeliefert, CSP ohne Verstöße)

## Phase 5: Abnahme & Polish

- [x] T017 Nutzer-Test am Handy laut quickstart.md (dev), Rückmeldungen einarbeiten
- [x] T018 Bestehende Bilder: bei Bedarf `bin/reconvert.php` um Kachel-Erzeugung ergänzen (lazy reicht laut E5)
- [x] T019 README/Doku, prod-Rollout (Migration 002), Spec 002 schließen, Commit + Push
