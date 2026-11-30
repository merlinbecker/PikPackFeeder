# PicPakFeeder

Web-App, die PicPak-E-Ink-Rahmen (4,2″, 400×300, Schwarz/Weiß/Rot/Gelb) mit eigenen Bildern
beliefert. Die Rahmen laufen mit der [open-picpak](https://github.com/gottz/open-picpak)-Firmware,
melden sich per WLAN mit einem eigenen API-Key und bekommen vom Server ein fertig aufbereitetes Bild
sowie die Zeit bis zur nächsten Meldung.

- **Spezifikation & Plan**: [`specs/001-frame-management/`](specs/001-frame-management/) (Spec-Kit), Push-API & Modus
  [`specs/008-push-upload-api/`](specs/008-push-upload-api/), CI & Deploy [`specs/009-ci-deploy/`](specs/009-ci-deploy/),
  Pixel-Editor [`specs/002-pixel-editor/`](specs/002-pixel-editor/), Firmware-Client
  [`specs/003-firmware-client/`](specs/003-firmware-client/), Ausschnitt beim Hochladen &
  Bild-Versionen [`specs/005-upload-crop/`](specs/005-upload-crop/)
- **Projektprinzipien**: [`.specify/memory/constitution.md`](.specify/memory/constitution.md)
- **Geräte-API**: [`contracts/device-api.md`](specs/001-frame-management/contracts/device-api.md)
- **Push-API** (Bild direkt auf einen Rahmen, Modus „Concierge“): [`contracts/push-api.md`](specs/008-push-upload-api/contracts/push-api.md)
- **CI & Deployment** (GitHub Actions, Secrets, prod per manuellem Start): [`docs/deploy-ci.md`](docs/deploy-ci.md)
- **Firmware & Rahmen einrichten**: [`docs/firmware-requirements.md`](docs/firmware-requirements.md)
  (Fork [merlinbecker/open-PicPak](https://github.com/merlinbecker/open-PicPak), Branch `picpakfeeder`)

## Stages (all-inkl.com, PHP 8.5, MariaDB)

| Stage | URL | Zweck |
|---|---|---|
| dev | https://picpack-dev.meconbe.de | Entwicklung & alle Tests, Debug-Logs an |
| prod | https://picpack.meconbe.de | Live-Betrieb, Debug aus |

Es gibt **keine lokale PHP-Umgebung**. Lokal werden nur `ssh`, `rsync` und `curl` benötigt, dazu der
SSH-Alias `allinkl` in `~/.ssh/config`. Automatisch getestet wird zusätzlich in GitHub Actions. Auf dem Server heißt die PHP-CLI `php85`.

Ordner je Stage: `~/www/htdocs/w0145839/<subdomain>/`, Document-Root zeigt auf `…/public/`.
`config/config.php` (Zugangsdaten) liegt nur auf dem Server – Vorlage: `config/config.example.php`.

## CI & Deployment

Bei jedem Push und Pull Request laufen alle Tests in GitHub Actions (PHP 8.5, MariaDB). Nach grüner CI auf `main` wird
automatisch nach dev deployt (inkl. Migrationen); prod nur per manuellem Start („Run workflow“) mit Bestätigung durch den Repo-Eigentümer.
Einrichtung (Secrets, Deploy-Key, Environments): [`docs/deploy-ci.md`](docs/deploy-ci.md).

## Push-API (Modus „Concierge“)

Pro Rahmen lässt sich ein Upload-Schlüssel (`ppu_…`) erzeugen (Rahmenseite → „Modus & Concierge“ oder
`php85 bin/create-upload-key.php <frame_public_id>`). Damit schiebt ein externer Dienst ein PNG in genau 400×300:

```bash
curl -X PUT -H "Authorization: Bearer $PPU_KEY" -H "Content-Type: image/png" --data-binary @bild.png \
  "https://picpack.meconbe.de/api/push/v1/frames/<frame_public_id>/image?dither=none"
```

Steht der Rahmen im Modus „Concierge“, zeigt er bei seiner nächsten Meldung dieses Live-Bild statt der Playlist.

## Häufige Befehle

```bash
bin/deploy.sh dev                     # Code auf dev übertragen (bin/deploy.sh dev --migrate: mit Migrationen)
bin/test.sh                           # deployen + alle Tests auf dev (Unit + Integration, test_db)
bin/test.sh --filter DeviceAuth       # einzelne Tests
bin/deploy.sh prod                    # nur aus sauberem Git-Stand (regulär über GitHub Actions, „Run workflow“)
bin/smoke-test.sh https://picpack-dev.meconbe.de   # Smoke-Test nach einem Deploy

ssh allinkl 'cd www/htdocs/w0145839/picpack-dev.meconbe.de && php85 bin/migrate.php'         # Migrationen
ssh allinkl 'cd www/htdocs/w0145839/picpack-dev.meconbe.de && php85 bin/check-db.php'        # DB-Verbindung
ssh -t allinkl 'cd www/htdocs/w0145839/picpack-dev.meconbe.de && php85 bin/create-admin.php admin'

# Logs (Debug-Ausgaben nur hier, nie in HTTP-Antworten)
ssh allinkl 'tail -f www/htdocs/w0145839/picpack-dev.meconbe.de/storage/logs/app-$(date -u +%F).log'

# Geräte-Simulator (verhält sich wie die angepasste Firmware)
bin/simulate-device.sh --stage dev --key ppk_… --battery 3900
bin/simulate-device.sh --stage dev --key ppk_… --now "+61 minutes"   # Zeitsprung, nur auf dev
```

## Rahmen flashen & einrichten

Kurzfassung (Details und Stolperfallen in [`docs/firmware-requirements.md`](docs/firmware-requirements.md)):
nur einen Rahmen anstecken, jeweils **Download-Modus** (Taste halten beim Einstecken), dann

```bash
bin/frame-backup.sh                               # Vollbackup, Pflicht
bin/frame-flash.sh ~/Downloads/picpak-ppf-*.zip   # Firmware aus GitHub Actions
bin/frame-setup.sh --stage prod                   # WLAN, URL, API-Key
```

## Aufbau

```text
public/        Webroot: index.php (Front-Controller), .htaccess, assets/
src/           PHP-Code (Namespace PicPakFeeder\, eigener Autoloader, keine Abhängigkeiten)
  Admin/       Controller der Web-Oberfläche
  Auth/        Admin-Login, Geräte-Keys, Drosselung
  Device/      Geräte-API (GET /api/device/v1/frame), Modusweiche images/push
  Push/        Push-API (PUT /api/push/v1/frames/{id}/image, Spec 008)
  Image/       Bildpipeline: Dekodieren → Zuschnitt → Atkinson-Dithering → 2-bpp-Frame
  Playlist/    Bildwechsel-Logik
  Schedule/    Zeitfenster und Berechnung der nächsten Meldung
  Db/          Repositories, Migrator
templates/     PHP-Templates
migrations/    SQL-Migrationen
bin/           deploy.sh, test.sh, run-tests.sh, smoke-test.sh, migrate.php, create-admin.php,
               create-upload-key.php, reconvert.php,
               simulate-device.sh, frame-backup/flash/restore/setup/console.sh
tests/         PHPUnit (Unit, Integration) + Fixtures/Golden-Files
storage/       (nur Server) Originale, Frames, Vorschauen, Logs
```
