# Research: Kachel-Pixel-Editor

## E1 – Messung: Kacheln pro Bild (dev, 2026-11-12)

| Bild | verschiedene Kacheln (gemessen mit 10×10) |
|---|---|
| corners.png (Grafik) | 18 |
| tiny.png | 4 |
| landscape.jpg (einfarbig) | 1 |
| Foto mit Atkinson-Dithering | 1 193 von 1 200 |

→ **Entscheidung Kachelgröße 20×20** (Raster 20×15 = 300 Zellen; Fotos ≤ 300 Kacheln; Normalmodus
auf dem Handy treffbar). Zoom-Fenster 10×10 bleibt (≈ 34 px pro Pixel). Kachelliste muss bis 300 Einträge flüssig bleiben (Canvas-Rendering, nicht 1 200 `<img>`),
sortiert nach Häufigkeit, Nummer = Reihenfolge des ersten Vorkommens.

## E2 – Speicherung

- **Entscheidung**: In `images` zwei BLOBs: `tileset` (n × 100 Byte, je Kachel 400 Pixel 2 bpp,
  MSB zuerst, zeilenweise) und `tilemap` (300 × uint16 LE = 600 Byte, Index ins Set, Zellen
  zeilenweise). Plus `edited` (Bool). Pool: Tabelle `pool_tiles(owner_id, slot 1–16, data 100 B,
  created_at)`. Das Panel-Bild (`frames/<id>.bin`, `previews/<id>.png`, `frame_sha256`) wird wie bisher
  daraus erzeugt → **Geräte-API und Rahmen unverändert**.
- **Verworfen**: Tabelle mit einer Zeile pro Kachel (bis 300 Zeilen je Bild, viele Roundtrips auf
  Shared Hosting) und globale Kacheltabelle (Nutzerentscheidung: Set pro Bild).

## E3 – Eindeutigkeit (kanonische Form)

- `TileSet::fromCodes(codes120000)`: Zellen zeilenweise lesen, Kachel = 400 Codes, Schlüssel = die
  100 gepackten Bytes (exakter Vergleich, kein Hash-Risiko); erstes Vorkommen bekommt die nächste
  Nummer. `normalize(tileset, tilemap)` = `fromCodes(compose(...))` → automatisch ohne Duplikate,
  ohne ungenutzte Kacheln, deterministisch nummeriert (FR-002/FR-003).
- **Server ist maßgeblich**: Der Browser bereinigt beim Verlassen des Zooms dieselbe Art (für die
  Anzeige), beim Speichern normalisiert der Server erneut und lehnt ungültige Daten ab.

## E4 – Editor im Browser

- **Vanilla JS + Canvas**, eine Datei `public/assets/editor.js` (CSP `script-src 'self'`, kein Build,
  kein Framework). Zustand: `tiles: Uint8Array[]` (je 400 Codes), `map: Uint16Array(300)`,
  Rückgängig-Stapel mit Zell-Snapshots (max. 100 Schritte).
- **Normalmodus**: Canvas 400×300, Anzeige-Skalierung 1×/2×/3× in einem scrollbaren Container
  (Wischen = Verschieben, Tippen = Zelle setzen; Unterscheidung über Bewegungsschwelle ~8 px).
- **Zoom-Modus**: 10×10-Pixel-Fenster (unabhängig von den 20×20-Kacheln) als Canvas in voller Breite (≥ 30 px pro Pixel bei 360 px),
  Farbwahl als 4 große Buttons, Pfeil-Buttons (5 px), Mini-Übersicht mit Rahmen um das Fenster.
- **Kachelliste**: ein Canvas-Raster (z. B. 6 Kacheln pro Zeile à 50 px mit Nummer), nach
  Häufigkeit sortiert.
- Speichern per `fetch` POST JSON mit CSRF-Header; Antwort enthält normalisierten Stand + neuen ETag.
- Verdeckte Randstreifen (x 0–9, 390–399 = halbe äußere Kachelspalten) als schraffiertes Overlay.

## E5 – Bestehende Bilder

- Lazy: Hat ein Bild noch keine `tilemap`, wird sie beim Öffnen des Editors aus `frames/<id>.bin`
  erzeugt und gespeichert. Upload und „Neu aufbereiten" erzeugen Kacheln sofort (`edited=0`).

## E6 – Tests

- PHPUnit (dev-Stage): `TileSetTest` (Zerlegen/Zusammensetzen bitgleich, Nummerierung, Duplikate,
  ungenutzte Kacheln, Pack/Unpack), Integration Editor-API (Speichern, Validierung, Fremdzugriff,
  ETag-Wechsel, Pool-Limit 16, Warnung bei Neu-aufbereiten).
- JS hat keine lokale Testumgebung (Projektvorgabe): Logik minimal halten, Server ist maßgeblich;
  manueller Test am Handy durch den Nutzer (Quickstart).
