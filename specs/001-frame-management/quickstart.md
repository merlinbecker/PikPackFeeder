# Quickstart: Rahmen-Verwaltung und Bildauslieferung

Validierungsleitfaden: beweist, dass Spec 001 Ende-zu-Ende funktioniert. Details zu Endpunkten
siehe [contracts/device-api.md](contracts/device-api.md) und
[contracts/admin-ui.md](contracts/admin-ui.md), Datenmodell siehe [data-model.md](data-model.md).

## 1. Lokale Umgebung (Steam Deck / Linux mit podman)

```bash
# MariaDB
podman run -d --name ppf-db -e MARIADB_ROOT_PASSWORD=dev -e MARIADB_DATABASE=ppf \
  -e MARIADB_USER=ppf -e MARIADB_PASSWORD=dev -p 3306:3306 docker.io/library/mariadb:10.11

# PHP-Entwicklungsbox (PHP 8.2 + gd, exif, pdo_mysql, composer)
distrobox create --name ppf-php --image docker.io/library/php:8.2-cli
distrobox enter ppf-php   # darin: Extensions + composer installieren (siehe README)

composer install
cp config/config.example.php config/config.php   # DB = 127.0.0.1/ppf/ppf/dev
php bin/migrate.php
php bin/create-admin.php admin               # fragt Passwort ab
php -S 127.0.0.1:8080 -t public public/index.php
```

## 2. Automatisierte Tests

```bash
vendor/bin/phpunit
```

Erwartet grün, insbesondere:
- Pipeline: jede Panel-Version 30 000 Byte, nur Codes 0–3, Golden-Files bitgleich (SC-004, FR-013).
- Frame-Packing: Testmuster (Eckpixel, 4 Farben) landen an den Offsets laut Contract.
- Zeitplan: Szenarien aus User Story 4 (Di 10:00 → 900 s, Di 18:55 → Mi 07:00, Fr 19:30 → ≤ 86 400 s,
  Mitternachts-Fenster, Sommerzeit-Umstellung).
- Sicherheit: fehlender/falscher/widerrufener Key und gelöschter Rahmen → identische `401`;
  Rahmen A erhält nie Bilder von Rahmen B (SC-002); Login-Drosselung; CSRF-Abweisung.

## 3. Manueller Ende-zu-Ende-Durchlauf mit Simulator

1. `http://127.0.0.1:8080/` → Redirect auf `/login`; anmelden.
2. Rahmen „Büro" und „Küche" anlegen; beide Keys notieren (werden nur einmal angezeigt).
3. Drei Fotos hochladen (Quer-, Hochformat, PNG mit Transparenz) → Vorschauen in 400×300, nur 4 Farben.
4. „Büro": Playlist [A, B], Wechselintervall „stündlich"; „Küche": [C].
5. Simulator:
   ```bash
   php bin/simulate-device.php --url http://127.0.0.1:8080 --key <KEY_BUERO> --battery 3900
   ```
   Erwartet: `200`, 30 000 Byte, ETag, `X-Next-Wake-Seconds: 900`; Simulator speichert
   `frame.png` zur Sichtkontrolle = Vorschau von A.
6. Simulator erneut → `304`. Mit `--now "+61 minutes"` (Zeit-Override nur in Dev) → `200` mit B.
7. „Nächstes Bild" in der UI → nächster Abruf liefert das nächste Bild.
8. Key von „Büro" neu erzeugen → Abruf mit altem Key `401`, mit neuem `200`.
9. Übersicht zeigt „zuletzt gemeldet" und Batterie 3,9 V; nach Ausbleiben wird „überfällig" angezeigt.

## 4. Smoke-Test auf all-inkl (nach Deployment)

1. HTTPS erzwungen: `curl -I http://<domain>/` → Redirect auf `https://`.
2. Header-Weitergabe (R3):
   `curl -i -H "Authorization: Bearer ppk_invalid" https://<domain>/api/device/v1/frame`
   → `401` mit `X-Next-Wake-Seconds: 3600` (nicht `500`/fehlender Header).
3. `storage/` und `config/` sind nicht per URL erreichbar (`404`/`403`).
4. Simulator gegen die echte Domain → `200`.

## 5. Erste echte Rahmen (nach Firmware-Anpassung)

Testbild mit farbigen Eckmarkierungen hochladen und als einziges Bild zuordnen. Prüfen:
Ausrichtung (oben/unten, links/rechts), alle 4 Farben korrekt, Rahmen schläft laut Zeitplan.
