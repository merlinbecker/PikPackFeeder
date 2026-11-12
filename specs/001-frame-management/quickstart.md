# Quickstart: Rahmen-Verwaltung und Bildauslieferung

Validierungsleitfaden: beweist, dass Spec 001 Ende-zu-Ende funktioniert. Details zu Endpunkten
siehe [contracts/device-api.md](contracts/device-api.md) und
[contracts/admin-ui.md](contracts/admin-ui.md), Datenmodell siehe [data-model.md](data-model.md).

## 1. Voraussetzungen

- Lokal: Editor, `ssh`, `rsync`, `curl` – **keine** lokale PHP-/DB-Umgebung.
- all-inkl: Stages laut [research.md R11](research.md); SSH-Zugang per Key;
  `config/config.php` je Stage auf dem Server (nicht im Repo).

```bash
bin/deploy.sh dev                                   # rsync auf picpack-dev.meconbe.de
ssh <kas-ssh-user>@<kas-host> 'cd picpack-dev.meconbe.de && php bin/migrate.php'
ssh <kas-ssh-user>@<kas-host> 'cd picpack-dev.meconbe.de && php bin/create-admin.php admin'
```

## 2. Automatisierte Tests (auf der dev-Stage)

```bash
bin/deploy.sh dev && ssh <kas-ssh-user>@<kas-host> 'cd picpack-dev.meconbe.de && bin/run-tests.sh'
```

`run-tests.sh` nutzt die Test-Datenbank aus `config.php` (`test_db`), nie die dev-Daten.
Erwartet grün, insbesondere:
- Pipeline: jede Panel-Version 30 000 Byte, nur Codes 0–3, Golden-Files bitgleich (SC-004, FR-013).
- Frame-Packing: Testmuster (Eckpixel, 4 Farben) landen an den Offsets laut Contract.
- Zeitplan: Szenarien aus User Story 4 (Di 10:00 → 900 s, Di 18:55 → Mi 07:00, Fr 19:30 → ≤ 86 400 s,
  Mitternachts-Fenster, Sommerzeit-Umstellung).
- Sicherheit: fehlender/falscher/widerrufener Key und gelöschter Rahmen → identische `401`;
  Rahmen A erhält nie Bilder von Rahmen B (SC-002); Login-Drosselung; CSRF-Abweisung.

Bei Fehlern: `ssh … 'tail -n 100 picpack-dev.meconbe.de/storage/logs/app-$(date +%F).log'`.

## 3. Ende-zu-Ende-Durchlauf auf dev mit Simulator

1. `https://picpack-dev.meconbe.de/` → Redirect auf `/login`; anmelden.
2. Rahmen „Büro" und „Küche" anlegen; beide Keys notieren (werden nur einmal angezeigt).
3. Drei Fotos hochladen (Quer-, Hochformat, PNG mit Transparenz) → Vorschauen in 400×300, nur 4 Farben.
4. „Büro": Playlist [A, B], Wechselintervall „stündlich"; „Küche": [C].
5. Simulator (lokal):
   ```bash
   bin/simulate-device.sh --stage dev --key <KEY_BUERO> --battery 3900
   ```
   Erwartet: `200`, 30 000 Byte, ETag, `X-Next-Wake-Seconds: 900`; das Skript speichert
   `frame.bin` (Sichtkontrolle über die Vorschau in der UI bzw. Hash-Vergleich).
6. Simulator erneut (sendet gespeicherten ETag) → `304`. Mit `--now "+61 minutes"` → `200` mit B
   (Zeit-Override wird **nur** ausgewertet, wenn die Stage `debug=true` hat).
7. „Nächstes Bild" in der UI → nächster Abruf liefert das nächste Bild.
8. Key von „Büro" neu erzeugen → Abruf mit altem Key `401`, mit neuem `200`.
9. Übersicht zeigt „zuletzt gemeldet" und Batterie 3,9 V; nach Ausbleiben wird „überfällig" angezeigt.

## 4. Smoke-Test je Stage (nach jedem Deployment, auch prod)

1. HTTPS erzwungen: `curl -I http://<domain>/` → Redirect auf `https://`.
2. Header-Weitergabe (R3):
   `curl -i -H "Authorization: Bearer ppk_invalid" https://<domain>/api/device/v1/frame`
   → `401` mit `X-Next-Wake-Seconds: 3600` (nicht `500`/fehlender Header).
3. `storage/` und `config/` sind nicht per URL erreichbar (`404`/`403`).
4. Simulator gegen die Stage → `200`.
5. prod: Zeit-Override (`--now`) wird ignoriert; keine Debug-Logs.

## 5. Erste echte Rahmen (nach Firmware-Anpassung)

Testbild mit farbigen Eckmarkierungen hochladen und als einziges Bild zuordnen. Prüfen:
Ausrichtung (oben/unten, links/rechts), alle 4 Farben korrekt, Rahmen schläft laut Zeitplan.
