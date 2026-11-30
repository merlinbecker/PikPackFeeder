# Contract: Geräte-API v1

Basis: `https://<domain>/api/device/v1`. Nur HTTPS. Alle Antworten setzen
`Cache-Control: no-store`.

## `GET /api/device/v1/frame`

Ein Abruf pro Aufwachen. Liefert das aktuelle Bild des Rahmens im Panel-Format.

### Request-Header

| Header | Pflicht | Inhalt |
|---|---|---|
| `Authorization` | ja | `Bearer ppk_<43 Zeichen base64url>` |
| `If-None-Match` | nein | ETag der aktuell angezeigten Version (`"<64 hex>"`) |
| `X-Battery-mV` | nein | Ganzzahl 0–10 000 |
| `X-Firmware-Version` | nein | max. 32 Zeichen `[A-Za-z0-9._+-]` |

Ungültige optionale Header werden ignoriert (nicht abgewiesen).

### Antworten

| Status | Wann | Body | Header |
|---|---|---|---|
| `200` | neues/anderes Bild | genau 30 000 Byte, `Content-Type: application/octet-stream` | `ETag`, `X-Next-Wake-Seconds`, `Content-Length: 30000` |
| `304` | `If-None-Match` = aktueller ETag | leer | `ETag`, `X-Next-Wake-Seconds` |
| `204` | Playlist leer (Modus `push`: noch kein Live-Bild) | leer | `X-Next-Wake-Seconds` |
| `401` | Key fehlt/ungültig/widerrufen/Rahmen gelöscht | `{"error":"unauthorized"}` | `X-Next-Wake-Seconds: 3600`, `WWW-Authenticate: Bearer` |
| `429` | zu viele Fehlversuche von dieser IP | `{"error":"rate_limited"}` | `X-Next-Wake-Seconds: 3600`, `Retry-After` |
| `500` | Serverfehler | `{"error":"server_error"}` | `X-Next-Wake-Seconds: 900` |

- `X-Next-Wake-Seconds`: Ganzzahl **60 … 86 400** (FR-023), in jeder Antwort.
- `401` ist für alle Ursachen identisch (FR-007) – keine Unterscheidung „unbekannt/widerrufen".
- Spec 008: Im Rahmenmodus `push` („Concierge“) ist das aktuelle Bild der Live-Bildplatz aus der Push-API
  ([`specs/008-push-upload-api/contracts/push-api.md`](../../008-push-upload-api/contracts/push-api.md)); die Playlist
  wird dann weder ausgeliefert noch weitergeschaltet. Format, ETag und Header bleiben gleich.
- Seiteneffekte bei gültigem Key (auch bei 304/204): `last_seen_at`, `last_ip`, Telemetrie und
  `expected_next_at` werden aktualisiert; ein fälliger Bildwechsel wird ausgeführt.

### Frame-Format (Body bei 200)

- 400 × 300 Pixel, 2 Bit/Pixel, 4 Pixel/Byte, linkes Pixel in Bits 7–6 (MSB zuerst).
- Codes: `0` Schwarz, `1` Weiß, `2` Gelb, `3` Rot.
- Zeilenreihenfolge vertikal gespiegelt: Byte-Zeile 0 enthält Bildzeile 299.
- Byte-Offset von Pixel (x, y): `((299 − y) × 400 + x) / 4`, Bit-Shift `6 − 2 × (x mod 4)`.

### Firmware-Erwartung (Abhängigkeit, separat umzusetzen)

1. Key + Server-URL in NVS (über USB-Konsole gesetzt).
2. `Authorization`, `If-None-Match`, `X-Battery-mV`, `X-Firmware-Version` senden.
3. `200` + 30 000 Byte → anzeigen und ETag speichern; `304`/`204`/Fehler → altes Bild behalten.
4. Immer `X-Next-Wake-Seconds` als Schlafdauer verwenden (bereits implementiert).
