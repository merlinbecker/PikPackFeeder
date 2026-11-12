# Research: Firmware-Client für PicPakFeeder

Basis: open-picpak Commit `7b76daab` (2026-07-14), Firmware-Version 0.6.2, ESP-IDF v5.5.3.

## F1 – Wo der Abruf in den Zyklus gehört

- **Entscheidung**: In `run_cycle_inner()` (`firmware/main/main.c`) wird, wenn ein Feeder-Key in NVS
  steht, **statt** C2-Poll + `berry_render()` der Feeder-Abruf ausgeführt – im Feld-Pfad
  (`keep_online=false`) nach dem WLAN-Connect und **vor** `net_wifi_stop()` (Brownout-Entkopplung bleibt
  erhalten), im USB-Pfad (`keep_online=true`) analog. Der Rückgabewert von `run_cycle_inner` ist die
  Schlafdauer → dort wird `X-Next-Wake-Seconds` zurückgegeben.
- **Begründung**: Kleinster Eingriff; WLAN, Tiefschlaf, Taste (GPIO2-Wake), Recovery-Guard und
  Niedrig-Akku-Gate (`lowbatt_gate` vor dem Zyklus) bleiben unverändert (Spec: Assumptions).
- **Verworfen**: Berry-Skript, das per `http_get` lädt (kein Header-Support, `HTTP_GET_MAX` begrenzt,
  Bild müsste in Berry entpackt werden); C2-Kanal (ECDSA/HOTP, siehe Constitution II).

## F2 – Nie ein halbes Bild

- **Entscheidung**: Download in einen separaten Heap-Puffer (30 000 Byte, ESP32-C3 hat genug SRAM);
  nur bei HTTP 200 **und** exakt 30 000 Byte per `memcpy` nach `fb_writable()` und anschließend
  `display_framebuffer_if_changed()`. Sonst Puffer verwerfen, nichts präsentieren.
- **Hinweis**: `s_fb` ist `.bss` und nach Tiefschlaf genullt – deshalb darf bei 304/204/Fehler
  **nicht** präsentiert werden (E-Paper behält das Bild physisch).

## F3 – ETag & Einstellungen in NVS

- **Entscheidung**: Namespace `picpak`, Schlüssel `ppf_key` (≤ 64 Zeichen), `ppf_etag` (≤ 72 Zeichen).
  Server-URL über das vorhandene `SETURL` (Feld `url`, 128 Zeichen – unsere URL hat 51).
  Neuer Konsolenbefehl `SETKEY <key>` (Format `ppk_` + 43 Zeichen wird geprüft) und `CLRKEY`;
  `INFO` zeigt `ppf_key` nur als `ppk_Ab3x…`. `SETKEY`/`SETURL` löschen `ppf_etag`.
- **ETag nur nach erfolgreichem Anzeigen speichern** – sonst würde ein Abbruch beim Refresh das Bild
  dauerhaft als „schon angezeigt" markieren.

## F4 – Header & Telemetrie

- `Authorization: Bearer <ppf_key>`, `If-None-Match: <ppf_etag>` (falls vorhanden),
  `X-Battery-mV: <dev_batt_mv()>` (nur wenn ≥ 0), `X-Firmware-Version: <esp_app_get_description()->version>`.
  Version wird `0.6.2-ppf.N` (aus `version.txt`).
- Die vorhandenen Diagnose-Header `X-Picpak-Log`/`X-Picpak-Diag` werden **nicht** an unseren Server
  geschickt (Datenminimierung; Log kann WLAN-Namen enthalten).

## F5 – Testbare Kernlogik

- **Entscheidung**: Reine Entscheidungslogik in `firmware/main/feeder_core.h` (ohne ESP-IDF, wie die
  vorhandenen `*_core.h`): Wake-Header parsen + auf 60…86 400 begrenzen, Aktion aus (Status, Länge)
  ableiten (`SHOW` / `KEEP`), Key-Format prüfen, ETag-Header säubern (nur druckbares ASCII, ≤ 72).
  Host-Test `firmware/test/test_feeder.c` im Stil der vorhandenen Tests; läuft in CI.

## F6 – Build in GitHub Actions

- **Entscheidung**: Workflow `.github/workflows/firmware.yml` im Fork, Container
  `espressif/idf:v5.5.3`: Setup-Skripte (Berry, littlefs, qrcodegen), Pillow installieren,
  Generatoren (`gen_screens.py`, `gen_font16.py`, `gen_render.py`, `gen_policy.py`),
  `idf.py set-target esp32c3 build`, Host-Tests (`cc` für alle `test_*.c` außer `test_policy.c`),
  Artefakt `picpak-ppf-<version>` mit `bootloader.bin`, `partition-table.bin`,
  `ota_data_initial.bin`, `picpak_fw.bin`, `flasher_args.json`, `SHA256SUMS`, `VERSION`.
  Der vorhandene `airgap`-Workflow (Schutz vor echten Geräte-Kennungen) bleibt aktiv.
- **Verworfen**: lokale Toolchain/podman (Nutzerentscheidung).

## F7 – Backup, Flashen, Wiederherstellen (lokal, Steam Deck)

- **Werkzeug**: `uvx esptool` (uv ist bereits installiert, keine Systemänderung). Port
  `/dev/ttyACM*` (USB-Serial-JTAG `303a:1001`, Zugriff per uaccess-ACL vorhanden).
- **Backup**: `esptool read-flash 0 ALL backup.bin` (liest die erkannte Chipgröße, 32 MB), danach
  `esptool verify-flash 0 backup.bin` (vergleicht MD5 auf dem Chip – schneller als zweites Auslesen);
  Metadaten-Datei mit MAC (`esptool read-mac`), Chipgröße, SHA-256, Datum. Ablage
  `~/picpak-backups/<mac>/` – **außerhalb jedes Repos** (gerätespezifische Daten).
- **Flashen** (write-only, nie erase, Adressen laut open-picpak README):
  `0x0` bootloader, `0x8000` partition-table, `0x10000` ota_data_initial, `0x20000` picpak_fw.
  NVS (`0x9000`) und phy_init (`0xf000`) werden nie berührt. Skript prüft vorher: Backup für die MAC
  des angeschlossenen Geräts vorhanden und verifiziert, `SHA256SUMS` des Firmware-Pakets stimmt.
- **Wiederherstellen**: `write-flash 0 backup.bin` nur, wenn MAC des Geräts = MAC im Backup.
- Skripte im PicPakFeeder-Repo: `bin/frame-backup.sh`, `bin/frame-flash.sh`,
  `bin/frame-restore.sh`, `bin/frame-console.sh` (serielle Konsole via `python -m serial.tools.miniterm`
  aus `uvx --from pyserial`).

## F8 – Risiken

- **Hardware-Wahrheit**: Byte-Layout und Farben sind nur am Gerät beweisbar (open-picpak:
  „Build green ist kein Display-Beweis"). Abnahme mit `corners.png` (Spec 001 Quickstart §5).
- **Brownout** bei WLAN-TX + EPD-Refresh: Reihenfolge Abruf → `net_wifi_stop()` → Settle → Refresh
  beibehalten.
- **Erster Flash**: Gerät mit Hersteller-Firmware hat noch keine `fs`-Partition; die Partitionstabelle
  wird mitgeflasht (additiv hinter den OTA-Slots, NVS bleibt).

## F9 – Erkenntnisse aus der Hardware-Abnahme (2026-11-12, Rahmen 1 = „Kueche")

- **Hersteller-Partitionstabelle** weicht von der open-picpak-Doku ab (NVS 0x9000–0x49000, App ab
  0x50000). Werksdaten liegen aber nur in den NVS-Seiten 0x9000/0xA000; 0xF000–0x49000 war leer →
  Flashen des open-picpak-Layouts ist unschädlich. `frame-flash.sh` sollte das künftig vor dem
  Schreiben automatisch prüfen (belegte NVS-Seiten < 0xF000).
- **ESP32-C3 adressiert nur 16 MB** (Chip meldet 32 MB) → Backup = 16 MB.
- **Konsole** nimmt nur direkt nach einem echten Neustart Befehle an (3 s, bzw. dauerhaft im
  Setup-Modus). Aus dem Tiefschlaf weckt nur die Taste, Ab-/Anstecken nicht. Einrichtung daher per
  `bin/frame-setup.sh` (Download-Modus → esptool-Reset → Konsolenfenster abfangen).
- **Akkubetrieb funktioniert Ende-zu-Ende**: Abruf 200 → Anzeige → ETag → danach 304; Ausrichtung
  und alle 4 Farben am Gerät bestätigt (corners.png). Batterie-Telemetrie kommt an (4176 mV).
- **Bekannter Fehler im USB-Wachmodus** (Gerät an einem Rechner): Das zweite Zeichnen innerhalb
  derselben Laufzeit scheitert – `epd: reset/refresh/power_off: BUSY timeout (level=0)`, Panel bleibt
  unverändert. Ursache liegt in open-picpaks Re-Init-Pfad (`epd_init()` → nur `epd_init_panel()` nach
  `epd_sleep()`), nicht in der Feeder-Logik. Betrifft nicht den Betrieb mit Akku oder USB-Netzteil
  (kein USB-Datenhost → normaler Tiefschlaf → jedes Zeichnen ist ein Erst-Init).
- **Sichtbarer Bereich** (gemessen an Rahmen 1): oben/unten vollständig sichtbar, **links und rechts
  verdeckt der Gehäuserahmen je ca. 10 px** (halbes 20-px-Eckquadrat) → sichtbar ≈ 380×300 px,
  x = 10…389. Für Spec 002 (Pixel-Editor) und ggf. die Bildaufbereitung (Zuschnitt auf den
  sichtbaren Bereich) berücksichtigen.
