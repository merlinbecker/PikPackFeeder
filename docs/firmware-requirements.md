# Firmware-Anforderungen: open-picpak → PicPakFeeder

Was die Firmware auf den PicPak-Rahmen können muss, damit sie mit PicPakFeeder zusammenarbeitet.
Grundlage: [open-picpak](https://github.com/gottz/open-picpak) (MPL-2.0), Stand Commit `7b76daab`
(2026-07-14). Server-Seite: [`specs/001-frame-management/contracts/device-api.md`](../specs/001-frame-management/contracts/device-api.md).

## Ausgangslage in open-picpak

| Baustein | Vorhanden? | Fundstelle |
|---|---|---|
| WLAN-Verbindung, Deep-Sleep-Zyklus | ✅ | `firmware/main/main.c` (`run_cycle_inner`) |
| HTTP-Abruf eines 30 000-Byte-Frames inkl. Auswertung `X-Next-Wake-Seconds` | ⚠️ Code vorhanden, **wird aber nicht mehr aufgerufen** | `firmware/main/net.c` (`net_http_fetch_frame`) |
| Beschreibbarer Framebuffer (30 000 Byte, gleiches Format wie unser Server) | ✅ | `firmware/main/fb.h` (`fb_writable()`) |
| Panel nur bei Änderung neu zeichnen | ✅ | `display_framebuffer_if_changed()` in `main.c` |
| Konsole über USB: `SETWIFI`, `SETURL`, `SETWAKE`, `NVSSET`, `INFO`, `REFRESH` | ✅ | `firmware/main/console.c` |
| Server-Vorgabe der Schlafdauer | ✅ (Rückgabewert von `run_cycle_inner`, max. 24 h) | `main.c` |
| `Authorization`-Header, `If-None-Match`, Telemetrie-Header | ❌ | – |

Der Feld-Zyklus zeichnet heute das Bild **auf dem Gerät** per Berry-Skript (`render.be`). Für
PicPakFeeder brauchen wir stattdessen: Frame vom Server holen → in den Framebuffer → anzeigen.

## Benötigte Änderungen (klein, ca. 100 Zeilen C)

1. **Konfiguration** (NVS, Namespace `picpak`):
   - Server-URL: vorhandenes `SETURL` → `https://picpack.meconbe.de/api/device/v1/frame`
   - neuer Schlüssel `feeder_key` (≤ 64 Zeichen), gesetzt per `NVSSET picpak feeder_key ppk_…`
     (oder neuer Konsolenbefehl `SETKEY <key>`). Der Key darf in `INFO` nur gekürzt erscheinen.
   - neuer Schlüssel `feeder_etag` (≤ 70 Zeichen), von der Firmware selbst gepflegt.
2. **Abruf** – neue Funktion (z. B. `feeder_fetch()` in `net.c`, auf Basis von
   `net_http_fetch_frame`):
   - `GET <url>` mit Headern
     `Authorization: Bearer <feeder_key>`,
     `If-None-Match: <feeder_etag>` (falls gespeichert),
     `X-Battery-mV: <dev_batt_mv()>`,
     `X-Firmware-Version: <Version>`.
   - Ziel-Puffer: `fb_writable()` (genau 30 000 Byte); bei Fehler/Teilantwort darf der
     Framebuffer **nicht** halb beschrieben angezeigt werden (in separaten Puffer laden oder nach
     Fehler nicht präsentieren).
   - Antwort-Header `ETag` lesen und nach erfolgreichem `200` in NVS `feeder_etag` speichern.
   - `X-Next-Wake-Seconds` lesen (bereits implementiert).
3. **Zyklus** in `run_cycle_inner` (Feld-/Akku-Pfad), wenn `feeder_key` gesetzt ist:
   - nach dem WLAN-Connect `feeder_fetch()` aufrufen, **vor** `net_wifi_stop()`;
   - `200` → Berry-Rendering überspringen, `display_framebuffer_if_changed()`;
   - `304` / `204` / `401` / Fehler → nichts zeichnen (E-Paper behält das Bild);
   - Rückgabewert = `X-Next-Wake-Seconds` (Server liefert immer 60 … 86 400; Fallback bei
     fehlendem Header: `cfg_wake_s(DEFAULT_WAKE_S)`).
4. **Optional**: Taste kurz drücken = sofortiger Abruf (ist über den Button-Wake bereits gegeben).

## Server-Verhalten, auf das sich die Firmware verlassen kann

| Status | Bedeutung | Firmware-Reaktion |
|---|---|---|
| `200` + 30 000 Byte | neues Bild | anzeigen, ETag speichern |
| `304` | Bild unverändert | nichts zeichnen |
| `204` | Playlist leer | nichts zeichnen |
| `401` | Key ungültig/widerrufen | nichts zeichnen; Server schickt 3600 s Schlafdauer |
| `429` | zu viele Fehlversuche | nichts zeichnen; 3600 s |
| `5xx` / Timeout | Serverproblem | nichts zeichnen; Header oder Fallback-Schlafdauer |

Frame-Format: 2 bpp, MSB zuerst, Codes 0 = Schwarz, 1 = Weiß, 2 = Gelb, 3 = Rot, Zeilen vertikal
gespiegelt – identisch zu `fb.c` (`px()`), also direkt nach `fb_writable()` kopierbar.

## Einrichtung eines Rahmens (nach dem Flashen)

Über die USB-Konsole (z. B. `picpak-ops` oder ein serielles Terminal, 115200 Baud):

```text
SETWIFI ADD <ssid> <passwort>
SETURL https://picpack.meconbe.de/api/device/v1/frame
NVSSET picpak feeder_key ppk_…            # Key aus der Web-Oberfläche (einmalig angezeigt)
INFO                                       # Kontrolle
REFRESH                                    # sofortiger Abruf
```

## Test ohne Hardware

`bin/simulate-device.sh` verhält sich wie die angepasste Firmware (gleiche Header, ETag-Speicherung,
Auswertung von `X-Next-Wake-Seconds`) und dient als Referenz für die Umsetzung.

## Lizenz

Änderungen an open-picpak-Dateien bleiben unter MPL-2.0 und behalten deren Copyright-Hinweise
(Constitution VI). Am besten als Fork bzw. Patch-Serie pflegen und ggf. upstream anbieten.
