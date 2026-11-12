# Contract: Editor-Endpunkte (Admin, Sitzung erforderlich)

Alle Routen hinter dem Admin-Login; POSTs mit CSRF (Formularfeld `_csrf` oder Header `X-CSRF-Token`).
Fremde oder unbekannte `public_id` → 404.

| Methode | Pfad | Zweck |
|---|---|---|
| GET | `/images/{id}/edit` | Editor-Seite (mobil, Hochformat) |
| GET | `/images/{id}/tiles.json` | Kachelstand laden (erzeugt ihn bei Bedarf aus dem Panel-Bild) |
| POST | `/images/{id}/tiles` | Kachelstand speichern (JSON-Body) |
| POST | `/images/new` | leeres weißes Bild anlegen → Redirect in den Editor |
| GET | `/pool.json` | globaler Pool (max. 16) |
| POST | `/pool` | Kachel in den Pool legen (JSON `{ "tile": "<base64 25 B>" }`) |
| POST | `/pool/{slot}/delete` | Pool-Platz leeren |

## Kachelformat (JSON)

```json
{
  "tiles": ["<base64 von 25 Byte>", "..."],   // Kachel n = Index n; 100 Pixel, 2 bpp, MSB zuerst, zeilenweise
  "map":   "<base64 von 2400 Byte>",          // 1200 × uint16 LE, Zellen zeilenweise (40 pro Zeile)
  "edited": false,
  "etag": "<frame_sha256>"
}
```

Codes wie im Panel: 0 Schwarz, 1 Weiß, 2 Gelb, 3 Rot. Kachel-Nummer in der UI = Index + 1.

## Speichern

`POST /images/{id}/tiles` mit `{ "tiles": [...], "map": "..." }`

| Prüfung | Fehler |
|---|---|
| 1 ≤ Anzahl Kacheln ≤ 1200, jede genau 25 Byte | 422 `invalid_tiles` |
| `map` genau 2400 Byte, jeder Index < Anzahl Kacheln | 422 `invalid_map` |
| Body > 64 KB | 413 |

Erfolg `200`: normalisierter Stand (gleiches Format wie GET) mit neuem `etag`; Bild ist `edited=true`;
Panel-Bild und Vorschau neu geschrieben → Rahmen erhält es beim nächsten Abruf.

## Pool

`POST /pool`: `201` mit `{ "slot": n }`; identische Kachel schon vorhanden → `200` mit vorhandenem
Slot; voll → `409 pool_full` (Meldung: „Pool ist voll (16). Bitte zuerst eine Kachel löschen.").
