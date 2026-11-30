# Vertrag: Push-API v1

```
PUT /api/push/v1/frames/{frame_public_id}/image?dither=none|atkinson
Authorization: Bearer ppu_<43 Zeichen base64url>
Content-Type: image/png            (informativ; maßgeblich ist der Inhalt)
<Body: PNG oder JPEG, genau 400×300, höchstens 2 MB (2 097 152 Byte)>
```

`dither` ist optional, Standard `none`. Bei `none` wird jedes Pixel auf die nächste Ankerfarbe gesetzt
(Schwarz `#000000`, Weiß `#FFFFFF`, Gelb `#FFFF00`, Rot `#FF0000`; Abstand BT.601-gewichtet). Ein Bild, das nur
aus diesen vier Farben besteht, wird bitgenau übernommen.

## Antworten

Alle Antworten: `Content-Type: application/json`, `Cache-Control: no-store`. Kein `X-Next-Wake-Seconds`.

| Status | Body | Wann |
|---|---|---|
| 200 | `{"etag":"<sha256 hex>","applied_at":"2026-11-30T09:00:00Z","next_poll_eta":"2026-11-30T09:15:00Z"}` | Bild übernommen. `next_poll_eta` ist `null`, wenn der Rahmen sich noch nie gemeldet hat. |
| 400 | `{"error":"invalid_dither"}` | `dither` weder `none` noch `atkinson` |
| 401 | `{"error":"unauthorized"}` + `WWW-Authenticate: Bearer` | Schlüssel fehlt, falsches Format, unbekannt oder widerrufen |
| 404 | `{"error":"not_found"}` | Schlüssel gültig, gehört aber nicht zu dieser Rahmen-ID (oder es gibt sie nicht) |
| 413 | `{"error":"payload_too_large"}` | Body > 2 MB (per `Content-Length` oder beim Lesen) |
| 415 | `{"error":"unsupported_media_type"}` | Inhalt weder PNG noch JPEG (auch leerer Body) |
| 422 | `{"error":"invalid_dimensions"}` / `{"error":"invalid_image"}` | Maße ≠ 400×300 / Bild unlesbar |
| 429 | `{"error":"rate_limited"}` + `Retry-After: <s>` | ≥ 5 Fehlversuche/15 min von dieser IP (Retry-After 900) oder < 60 s seit dem letzten erfolgreichen Upload dieses Schlüssels (Retry-After = Restsekunden) |
| 500 | `{"error":"server_error"}` | interner Fehler (Details nur im Server-Log) |

Prüfreihenfolge: Drosselung → Schlüssel → Rahmen-ID → Rate-Limit → `dither` → Größe → Typ → Maße.

## Wirkung

- Erster erfolgreicher Upload legt den Bildplatz „Live“ des Rahmens an, jeder weitere überschreibt ihn.
- `etag` entspricht dem `ETag`, den die Geräte-API für dieses Bild sendet (dort in Anführungszeichen).
- Sichtbar wird das Bild nur, wenn der Rahmen im Modus „Concierge“ (`push`) steht, bei seiner nächsten Meldung.

## Beispiel

```bash
curl -sS -X PUT \
  -H "Authorization: Bearer $PPU_KEY" \
  -H "Content-Type: image/png" \
  --data-binary @bild-400x300.png \
  "https://<host>/api/push/v1/frames/<frame_public_id>/image?dither=none"
```
