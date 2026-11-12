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
