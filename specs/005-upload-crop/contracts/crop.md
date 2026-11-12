# Contract: Ausschnitt (Upload & Ausschnitt ändern)

## Formularfelder (Multipart `POST /images` bzw. `POST /images/{id}/crop`)

| Feld | Typ | Bedeutung |
|---|---|---|
| `image` | Datei | nur bei `POST /images` (JPEG/PNG, ≤ 20 MB, ≤ 40 MP) |
| `crop_x`, `crop_y` | Dezimalzahl (Punkt), darf negativ sein | linke obere Ecke des Rahmens in Pixeln des **richtig gedrehten** Originals |
| `crop_w`, `crop_h` | Dezimalzahl > 0 | Größe des Rahmens in Originalpixeln, Verhältnis 4:3 (± 1 %) |
| `dither` | `atkinson` \| `none` | wie bisher |
| `confirm` | `1` | nur `POST /images/{id}/crop` bei `edited=1` Pflicht |

Fehlen alle `crop_*` → Standard „Füllen, mittig". Teilweise vorhanden oder ungültig → Flash-Fehler
„Ungültiger Bildausschnitt.", kein Upload/keine Änderung.

Gültig, wenn: `w ≥ 50`, `w ≤ 10 · max(W, H · 4/3)`, `|w/h − 4/3| ≤ 0.0134`, Rechteck schneidet das
Bild (`x < W, y < H, x + w > 0, y + h > 0`); W/H = Maße des gedrehten Originals.

## Endpunkte (Admin, Sitzung + CSRF)

| Methode | Pfad | Zweck |
|---|---|---|
| GET | `/images/{id}/original` | Original (mit `Content-Type` aus `original_mime`, `Cache-Control: private, no-store`) |
| GET | `/images/{id}/crop` | Seite „Ausschnitt ändern" (Dialog vorbelegt mit gespeichertem Ausschnitt; `data-crop="x,y,w,h"`) |
| POST | `/images/{id}/crop` | neuen Ausschnitt übernehmen → neu aufbereiten, `edited=0`, Redirect `/images#img-{id}` |

## Ergebnis

400×300; Bildinhalt = Schnittmenge Rahmen ∩ Original, skaliert mit Faktor 400 / w; Rest Code 1 (Weiß),
auch nach dem Dithering.

## Server-Details (Umsetzung T002–T010)

- Leere Felder zählen als fehlend (`crop_x=""` usw. → Standard), damit ein Formular mit versteckten,
  ungefüllten Feldern ohne JS funktioniert. Fehlt `dither`, bleibt beim Ändern das gespeicherte Dithering.
- Upload ohne `crop_*`: Standard aus `fit_mode` (falls von alten Formularen gesendet), sonst „Füllen".
  Gespeichert wird immer das tatsächlich verwendete Rechteck.
- Standard-Rechtecke des Servers („Füllen"/„Einpassen" eines Bildes) gelten immer als gültig, auch
  wenn sie die Grenzen verletzen (z. B. Bilder < 50 px breit; Ganzzahl-Rundung bei sehr kleinen Bildern).
  Sie reproduzieren bitgleich die früheren Modi `crop`/`contain`.
- Skalierung: x mit 400 / w, y mit 300 / h (bei ≤ 1 % Verhältnis-Abweichung minimal verzerrt, dafür
  füllt das Rechteck den Rahmen exakt).
- `POST /images/{id}/settings` („Neu aufbereiten") ändert nur `dither`; `fit_mode` wird ignoriert,
  der gespeicherte Ausschnitt (bzw. bei `NULL` der Standard aus `fit_mode`) bleibt.
- `POST /images/{id}/crop` bei Fehler (ungültiger Ausschnitt, fehlende Bestätigung): Flash-Fehler und
  Redirect auf `/images/{id}/crop`; nichts wird geändert.
- `GET /images/{id}/crop` rendert `images/crop` mit `image` (Zeile aus `images`) und `crop`
  (`CropRect`: `x`, `y`, `w`, `h` als float; `csv()` → `"x,y,w,h"` mit ≤ 4 Nachkommastellen).

