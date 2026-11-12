# Implementation Plan: Kachel-Pixel-Editor (mobil, Hochformat)

**Branch**: `002-pixel-editor` | **Date**: 2026-11-12 | **Spec**: [spec.md](spec.md)

## Summary

Bilder werden zusätzlich als 20×15-Raster aus 20×20-Kacheln mit bildeigenem, eindeutigem
Kachel-Set gespeichert. Ein mobiler Canvas-Editor (Vanilla JS) bietet Normalmodus (Kacheln setzen)
und Zoom-Modus (10×10-Pixelfenster, 5-px-Schritte, 4 Farben, Tippen setzt/entfernt). Speichern
normalisiert serverseitig, erzeugt Panel-Bild und Vorschau neu – die Geräte-API bleibt unverändert.
Globaler Pool mit max. 16 Kacheln zum Austausch zwischen Bildern.

## Technical Context

**Language/Version**: PHP 8.5 (Server), JavaScript ES2020 ohne Build (Browser)
**Primary Dependencies**: keine neuen; Canvas 2D API
**Storage**: MariaDB (images.tileset/tilemap/edited, pool_tiles), Dateien wie bisher
**Testing**: PHPUnit auf dev (Unit + Integration); Editor manuell am Handy (Quickstart)
**Target Platform**: mobile Browser (Hochformat ≥ 360 px), Desktop
**Performance Goals**: Editor-Laden < 2 s auch bei ~1 200 Kacheln; Tippen reagiert < 50 ms
**Constraints**: CSP ohne Inline-Skripte; keine Laufzeit-Abhängigkeiten; Shared Hosting
**Scale/Scope**: ~1 Seite, 7 Endpunkte, 1 JS-Datei (~800 Zeilen), 1 PHP-Kernklasse

## Constitution Check

| Prinzip | Umsetzung | Status |
|---|---|---|
| I. Security | alle Endpunkte hinter Login + CSRF; strikte Validierung von Kacheln/Map; Größenlimits; Owner-Prüfung | ✅ |
| II. Geräte-API | unverändert – Editor erzeugt dasselbe 30 000-Byte-Panel-Bild + neuen ETag | ✅ |
| III. Hardware-Wahrheit | Editor arbeitet direkt auf den 4 Codes; Vorschau in Panel-Farben; verdeckte Ränder markiert | ✅ |
| IV. Einfachheit | kein JS-Framework, BLOBs statt Kacheltabelle, Server normalisiert kanonisch | ✅ |
| V. Testbarkeit | TileSet als reine, getestete Klasse; Integrationstests der API | ✅ |
| VI. Lizenz | keine Fremdbibliotheken | ✅ |

## Project Structure

```text
specs/002-pixel-editor/ plan.md research.md data-model.md contracts/editor-api.md quickstart.md tasks.md

migrations/002_tiles.sql
src/Image/TileSet.php            # zerlegen, packen, zusammensetzen, normalisieren
src/Image/TileStore.php          # Laden/Speichern Kachelstand + Panel-Bild/Vorschau neu erzeugen
src/Db/PoolRepository.php
src/Admin/EditorController.php   # Seite, tiles.json, Speichern, neues Bild
src/Admin/PoolController.php
src/Admin/ImageController.php    # Upload/Neu-aufbereiten: Kacheln erzeugen, edited zurücksetzen (+Bestätigung)
templates/images/edit.php        # Editor-Gerüst (mobil)
templates/images/index.php       # Buttons „Bearbeiten", „Neues leeres Bild", Badge „bearbeitet"
public/assets/editor.js, editor.css
tests/Unit/Image/TileSetTest.php
tests/Integration/EditorApiTest.php, PoolApiTest.php
```

## Complexity Tracking

Keine Verstöße.
