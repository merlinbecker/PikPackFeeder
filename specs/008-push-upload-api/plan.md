# Implementation Plan: Push-Upload-API und Modus je Rahmen

**Branch**: `008-push-upload-api` | **Date**: 2026-11-30 | **Spec**: [spec.md](spec.md)

## Summary

Neue, eigenständig versionierte Push-API (`PUT /api/push/v1/frames/{id}/image`) mit rahmengebundenem
Upload-Schlüssel `ppu_…`. Das Bild (genau 400×300) läuft ohne Skalierung direkt durch Quantizer →
FramePacker und landet im festen Bildplatz „Live“ des Rahmens. Ein neuer Rahmenmodus `push` lässt die
Geräte-API ausschließlich diesen Bildplatz ausliefern.

## Technical Context

**Language/Version**: PHP 8.5 (all-inkl `php85`), keine Abhängigkeiten
**Storage**: MariaDB (Migration `006_push_upload.sql`), Dateien wie bisher über `ImageStore`
**Testing**: PHPUnit 12 (Phar), Unit + Integration gegen `test_db`; neu zusätzlich in GitHub Actions (Spec 009)
**Target Platform**: Apache/FastCGI bei all-inkl
**Constraints**: Body ≤ 2 MB, Lesen aus `php://input` mit Längengrenze; deterministische Pipeline

## Constitution Check

| Prinzip | Bewertung |
|---|---|
| I Security First | Schlüssel 256 Bit, nur SHA-256 gespeichert, einmalige Anzeige, einzeln widerrufbar, rahmengebunden; Bearer im Header; IP-Drosselung; Typ am Inhalt, Größen- und Maßgrenzen vor dem Dekodieren. ✅ |
| II Versionierte API | Neue API `/api/push/v1`; Geräte-API `/api/device/v1` unverändert (nur ETag/Inhalt im Modus push). `X-Next-Wake-Seconds` bleibt auf der Geräte-API. ✅ |
| III 400×300, 4 Farben | Kein Skalieren, exakt 400×300; gleiche Quantizer/FramePacker; Golden-Test bitgleich. ✅ |
| IV Einfachheit | Keine neue Abhängigkeit; ein Bildplatz pro Rahmen statt Verlauf; Rate-Limit über `last_used_at` ohne Zusatztabelle. ✅ |
| V Testbarkeit | Integrationstests für alle Fehlerfälle, Golden-Test mit unabhängig erzeugter Fixture. ✅ |
| VI open-picpak | Firmware unverändert. ✅ |

## Entscheidungen (research)

- **R1 Body lesen**: `Request` bekommt `rawBody(int $max)`: in Tests der übergebene Body, im Web-Betrieb
  `php://input` mit `$max + 1` Byte; `Content-Length` wird vorher geprüft (413 ohne Lesen). Gelesen wird erst nach
  erfolgreicher Authentisierung.
- **R2 Typ**: PNG-Signatur `\x89PNG\r\n\x1a\n`, JPEG `\xFF\xD8\xFF` → sonst 415. Maße per `getimagesizefromstring`
  (vor dem Dekodieren), danach `Decoder::decode` (Alpha auf Weiß, EXIF) und erneute Maßprüfung → sonst 422.
- **R3 Pixel**: RGB direkt per `imagecolorat` (kein `imagecopyresampled`, damit Ankerfarben exakt bleiben), dann
  `Quantizer::quantize`, `FramePacker::pack`, `PreviewRenderer::render`, `TileStore::fromFrame` (Editor-Kacheln).
  Klasse `Image\PushConverter`, Ergebnis `ConversionResult` (Crop = volles Bild).
- **R4 Bildplatz**: `images.source ENUM('upload','push')`, `images.frame_id` (NULL bei normalen Bildern, UNIQUE,
  FK auf frames mit CASCADE). Erster Upload → INSERT, danach UPDATE derselben Zeile, Dateien unter derselben public_id
  überschrieben (atomares rename im `ImageStore`).
- **R5 Rate-Limit**: `frame_upload_keys.last_used_at` = Zeit des letzten erfolgreichen Uploads; < 60 s → 429,
  `Retry-After` = 60 − Abstand (mind. 1).
- **R6 Drosselung**: `Throttle::push()` auf Tabelle `push_auth_failures`; 401 und 404 zählen als Fehlversuch.
- **R7 Modus**: `frames.mode ENUM('images','push') DEFAULT 'images'`. `Device\ModeFrameSource` (implementiert
  `FrameSource`) wählt zwischen `PlaylistService` und Live-Bild (`ImageRepository::findLiveForFrame`).
- **R8 `X-Next-Wake-Seconds`**: In `App::handle` nur noch für Pfade unter `/api/device/` (auch im 500-Fall);
  `no-store` weiterhin für alle `/api/`.
- **R9 Bibliothek**: `ImageRepository::listByOwner` blendet `source='push'` aus; Vorschau/Editor über
  `findByPublicId` funktionieren weiter. Das Hinzufügen eines Push-Bilds zur Playlist wird abgelehnt.

## Project Structure

```text
migrations/006_push_upload.sql
src/Auth/UploadKey.php               ppu_-Schlüssel (generate/hash/hint/fromAuthorizationHeader)
src/Auth/Throttle.php                + push()
src/Db/UploadKeyRepository.php       create (widerruft alte), revokeAll, findActiveByHash, activeForFrame, markUsed
src/Db/ImageRepository.php           + findLiveForFrame, createLive, replaceLive; listByOwner ohne push
src/Db/FrameRepository.php           + setMode
src/Image/PushConverter.php          Bytes → ConversionResult (ohne Skalierung)
src/Push/PushEndpoint.php            PUT /api/push/v1/frames/{id}/image
src/Device/ModeFrameSource.php       Modusweiche für die Geräte-API
src/Http/Request.php                 + rawBody(), Content-Length
src/App.php                          Routen, X-Next-Wake-Seconds nur /api/device/
src/Admin/FrameController.php        uploadKey, revokeUploadKey, setMode, delete räumt Live-Dateien
templates/frames/show.php            Karte „Modus & Concierge“
templates/frames/upload-key-once.php
bin/create-upload-key.php
tests/Unit/Auth/UploadKeyTest.php, tests/Unit/Image/PushConverterTest.php (Golden)
tests/Integration/PushUploadTest.php, tests/Integration/FrameModeTest.php
tests/fixtures/push/anchors.png, tests/fixtures/golden/push-anchors.frame (unabhängig per Python erzeugt)
```

Weitere Artefakte: [data-model.md](data-model.md), [contracts/push-api.md](contracts/push-api.md), [quickstart.md](quickstart.md).

## Complexity Tracking

Keine Verstöße.
