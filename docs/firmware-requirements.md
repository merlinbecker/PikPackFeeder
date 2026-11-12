# Firmware: open-picpak im PicPakFeeder-Modus

Die Rahmen laufen mit einem Fork der [open-picpak](https://github.com/gottz/open-picpak)-Firmware
(MPL-2.0): **[merlinbecker/open-PicPak](https://github.com/merlinbecker/open-PicPak), Branch
`picpakfeeder`**. Spezifikation: [`specs/003-firmware-client/`](../specs/003-firmware-client/),
Server-Schnittstelle: [`contracts/device-api.md`](../specs/001-frame-management/contracts/device-api.md).

## Was die Firmware im Feeder-Modus tut

Ist ein API-Key gesetzt (`SETKEY`), passiert pro Aufwachen genau das:

1. WLAN verbinden (vorhandene open-picpak-Logik, nur 2,4 GHz, WPA2/WPA3-Personal).
2. `GET <url>` mit `Authorization: Bearer <key>`, `If-None-Match: <gespeicherter ETag>`,
   `X-Battery-mV`, `X-Firmware-Version`.
3. Nur bei `200` **und** genau 30 000 Byte: Bild in den Framebuffer, WLAN aus, Panel zeichnen,
   danach ETag in NVS speichern. Bei `304`/`204`/`401`/`429`/Fehler bleibt das alte Bild stehen.
4. Schlafen für `X-Next-Wake-Seconds` (60 s … 24 h), sonst `SETWAKE`-Standard (3600 s).
5. Die Taste weckt sofort für einen Abruf.

Ohne Key verhält sich die Firmware exakt wie open-picpak (Berry-Rendering, C2).

| NVS (`picpak`) | Inhalt |
|---|---|
| `url` | Server-URL (`SETURL`) |
| `ppf_key` | API-Key (`SETKEY`), in Konsole/Log nur gekürzt |
| `ppf_etag` | ETag des zuletzt angezeigten Bildes; `SETKEY`/`SETURL`/`CLRKEY` löschen ihn |

## Build

Jeder Push auf `picpakfeeder` baut in GitHub Actions (Container `espressif/idf:v5.5.3`) und führt
die Host-Tests aus. Das Artefakt `picpak-ppf-<version>` (Actions-Lauf → „Artifacts") enthält
`bootloader.bin`, `partition-table.bin`, `ota_data_initial.bin`, `picpak_fw.bin`, `SHA256SUMS`,
`VERSION`. Keine lokale Toolchain nötig.

## Rahmen flashen und einrichten (Steam Deck / Linux)

Werkzeuge in `bin/`, laufen über `uvx` (esptool 5.6.0, pyserial 3.5) ohne Systeminstallation.
**Immer nur einen Rahmen anstecken.**

**Download-Modus** (vor Backup, Flashen und Einrichten): Kabel ab, Taste gedrückt halten,
Kabel einstecken, nach 2–3 s loslassen. Ohne das schläft der Rahmen und ist am USB unsichtbar.

```bash
bin/frame-backup.sh                                  # 1. Vollbackup (16 MB) → ~/picpak-backups/<mac>/
bin/frame-flash.sh ~/Downloads/picpak-ppf-*.zip      # 2. write-only, nur mit verifiziertem Backup
bin/frame-setup.sh --stage prod                      # 3. WLAN, URL, Key – fängt das Konsolenfenster ab
```

Danach: Kabel ab, Taste drücken → Bild nach ca. 40 s. Notfall: `bin/frame-restore.sh <backup.bin>`
(nur auf dem Rahmen mit derselben MAC). Konsole manuell: `bin/frame-console.sh` (Beenden: Strg+X).

## Bekannte Eigenheiten und Stolperfallen

| Beobachtung | Ursache / Lösung |
|---|---|
| Rahmen nicht am USB sichtbar | schläft → Download-Modus; oder reines Ladekabel |
| Konsole reagiert nicht | nimmt nur kurz nach echtem Neustart Befehle an → `frame-setup.sh` |
| Backup-Fehler bei 32 MB | ESP32-C3 adressiert nur 16 MB → Skript sichert 16 MB |
| Hersteller-Partitionstabelle anders als in open-picpak dokumentiert | Werksdaten liegen nur in NVS-Seiten 0x9000/0xA000 → Flashen unschädlich (vor dem ersten Flash eines neuen Geräts prüfen) |
| **Am Rechner (USB-Datenverbindung) zeichnet das Panel nur einmal** | open-picpak-Re-Init nach `epd_sleep()` → `BUSY timeout`. Am Akku/Netzteil kein Problem. Fix offen |
| ETag gespeichert, obwohl nicht gezeichnet (Folge der Zeile oben) | Server-Bild ändern oder `SETKEY` erneut; Fix offen: ETag nur nach erfolgreichem Refresh speichern |
| Ränder links/rechts abgeschnitten | Gehäuse verdeckt je ~10 px → sichtbar ≈ 380×300 |
| Zweiter Rahmen sendet keinen Batteriewert | in Beobachtung |

## Lizenz

Änderungen am Fork stehen unter MPL-2.0; Backups und Geräte-Kennungen gehören nie in ein Repository.
