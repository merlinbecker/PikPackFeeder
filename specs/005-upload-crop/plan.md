# Implementation Plan: Bildausschnitt beim Hochladen wählen

**Branch**: `005-upload-crop` | **Date**: 2026-11-12 | **Spec**: [spec.md](spec.md)

## Summary

Nach der Dateiauswahl öffnet sich ein Ausschnitt-Dialog (Cropper.js 1.6.2, lokal ausgeliefert) mit
festem 4:3-Rahmen; Bild per Pinch/Mausrad zoomen und verschieben, auch kleiner als der Rahmen.
Der Browser schickt Original + Ausschnitt-Rechteck (Original-Pixelkoordinaten, darf über das Bild
hinausragen) im bestehenden Upload-Formular. Der Server schneidet aus dem richtig gedrehten
Original, füllt Freiflächen weiß, quantisiert/dithert und erzwingt danach reines Weiß in der
Füllfläche. Das Rechteck wird gespeichert (Neu-aufbereiten behält es; „Ausschnitt ändern").

## Technical Context

**Language/Version**: PHP 8.5; JavaScript ES2017 ohne Build
**Primary Dependencies**: Cropper.js 1.6.2 (MIT, 41 KB, `public/assets/vendor/cropperjs-1.6.2/`, Lizenz + SHA256SUMS)
**Storage**: images + `crop_x, crop_y, crop_w, crop_h` (DOUBLE NULL), Migration 003
**Testing**: PHPUnit auf dev; Dialog manuell am Handy
**Constraints**: CSP unverändert (`script-src 'self'`, `img-src 'self' data:`); Upload-Limits 20 MB / 40 MP

## Entscheidungen (Research)

- **R1 Komponente**: Cropper.js v1 statt Eigenbau – Pinch-Zoom, Ziehen, festes Seitenverhältnis,
  `viewMode: 0` erlaubt Bild kleiner als Rahmen, `getData()` liefert Rechteck in Originalpixeln.
  Geprüft: keine Inline-`style=`-Attribute, kein `eval`, Hintergrundraster als `data:`-PNG (CSP ok).
  Optionen: `aspectRatio 4/3, viewMode 0, dragMode 'move', autoCropArea 1, cropBoxMovable false,
  cropBoxResizable false, toggleDragModeOnDblclick false, checkOrientation false` (Browser zeigt EXIF
  bereits richtig gedreht; `naturalWidth/Height` sind dann die gedrehten Maße = Server-Decoder-Maße).
  Verworfen: v2 (Web-Components, größer, Shadow-DOM-Styles), Eigenbau (Gestenlogik fehleranfällig).
- **R2 Koordinaten**: Rechteck `{x, y, w, h}` in Pixeln des **richtig gedrehten** Originals, Floats.
  Server prüft: `w,h > 0`, `|w/h − 4/3| ≤ 1 %`, `w ≥ 50` (max. ≈ 8× Vergrößerung), `w ≤ 10 × max(W, H·4/3)`,
  Rechteck überlappt das Bild. Sonst 422 / Flash-Fehler.
- **R3 Pipeline**: `Fitter::fitRect(img, x, y, w, h)` → 400×300 weiß, Schnittmenge von Rechteck und
  Bild per `imagecopyresampled` an die passende Zielstelle; liefert RGB + **Maske** (Zielrechteck mit
  Bildinhalt). `ImageConverter::convert(bytes, crop, dither)`; nach dem Quantisieren werden Pixel
  außerhalb der Maske auf Weiß gesetzt (FR-006, keine Dithering-Ausreißer). `PIPELINE_VERSION = 3`.
- **R4 Bestandsdaten**: `crop_* = NULL` → Standard-Rechteck aus `fit_mode` (crop = Füllen mittig,
  contain = Einpassen mittig) – identisches Ergebnis wie bisher.
- **R5 Ablauf im Browser**: Upload-Formular bekommt versteckte Felder `crop_x/y/w/h`; Dateiauswahl
  öffnet Dialog (Objekt-URL), „Übernehmen" füllt die Felder und sendet das normale Multipart-Formular.
  Ohne JS (Fallback) fehlen die Felder → Server nimmt „Füllen mittig".
- **R6 Ausschnitt ändern**: `GET /images/{id}/crop` (Seite mit Dialog, lädt `GET /images/{id}/original`
  mit Sitzungsprüfung), `POST /images/{id}/crop` (Felder + `dither` + bei `edited` `confirm=1`).
- **R7 Sichtbarer Bereich**: Overlay im Rahmen: links/rechts je 2,5 % (10/400) abgedunkelt.

## Constitution Check

| Prinzip | Umsetzung | Status |
|---|---|---|
| I. Security | Original-Auslieferung nur mit Sitzung + Owner; Ausschnitt-Werte serverseitig geprüft; Bibliothek lokal (keine Fremd-Server), Prüfsummen | ✅ |
| II. Geräte-API | unverändert | ✅ |
| III. Hardware-Wahrheit | Server schneidet deterministisch aus dem Original; Weiß bleibt reines Weiß; verdeckter Rand markiert | ✅ |
| IV. Einfachheit | eine begründete Abhängigkeit (Cropper.js, MIT, ohne Build); bestehender Upload-Weg | ✅ (Begründung R1) |
| V. Testbarkeit | Fitter/Maske/Validierung per PHPUnit | ✅ |
| VI. Lizenz | MIT-Lizenztext mitgeliefert | ✅ |

## Project Structure

```text
migrations/003_crop.sql
src/Image/CropRect.php            # Wertobjekt + Validierung + Standard aus fit_mode
src/Image/Fitter.php              # + fitRect() mit Maske
src/Image/ImageConverter.php      # convert(bytes, CropRect|null, dither), Maske → Weiß, Version 3
src/Admin/ImageController.php     # Upload mit crop_*, settings behält crop, crop-Seite/-POST, original
src/App.php                       # Routen /images/{id}/crop (GET/POST), /images/{id}/original
src/Db/ImageRepository.php        # crop_* lesen/schreiben
templates/images/index.php        # Upload ohne fit_mode-Auswahl, Felder crop_*, „Ausschnitt ändern"
templates/images/crop.php         # Seite „Ausschnitt ändern"
templates/partials/crop-dialog.php
public/assets/crop.js, crop.css   # Dialog (Cropper.js), Füllen/Einpassen, Overlay, Desktop-Regler
public/assets/vendor/cropperjs-1.6.2/  (bereits abgelegt)
tests/Unit/Image/CropRectTest.php, FitterRectTest.php, ImageConverterCropTest.php
tests/Integration/UploadCropTest.php
```

## Complexity Tracking

| Abweichung | Warum nötig | Einfachere Alternative verworfen, weil |
|---|---|---|
| Erste Laufzeit-Abhängigkeit (Cropper.js) | Nutzerwunsch nach fertiger Komponente; robuste Touch-Gesten | Eigenbau der Pinch-/Pan-Logik fehleranfällig und ohne JS-Testumgebung schwer abzusichern |
