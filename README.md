# PikPackFeeder

PikPackFeeder ist eine Web-App, die E-Ink-Bilderrahmen mit [open-picpak](https://github.com/gottz/open-picpak)-Firmware
mit Bildern beliefert. Die Rahmen (PicPak 4,2″, 400×300 Pixel, Schwarz/Weiß/Rot/Gelb) wachen regelmäßig auf, holen
per WLAN ihr nächstes Bild ab und schlafen wieder. Was sie zeigen und wann sie sich melden, bestimmst du in einer
mobilen Web-Oberfläche. Im Code heißt das Projekt `PicPakFeeder`.

<!-- Screenshot-Platzhalter: Rahmenübersicht und Pixel-Editor auf dem Handy -->
> _Screenshots folgen: Rahmenübersicht, Zuschnitt beim Hochladen, Pixel-Editor._

## Für wen

- Für Besitzer von PicPak-Rahmen, die die Herstellerdienste nicht nutzen wollen und ihre Rahmen mit open-picpak
  selbst betreiben.
- Für alle, die ein kleines PHP-Projekt ohne Abhängigkeiten auf gewöhnlichem Webhosting betreiben möchten.
- Für Dienste und Agenten, die Tagesinfos, Karten oder Termine als Bild auf einen Rahmen schicken wollen
  (Push-API, z. B. [Pocket Concierge](https://github.com/merlinbecker/pocket-concierge)).

## Funktionen

- **Rahmenverwaltung:** Rahmen anlegen, umbenennen, löschen; je Rahmen ein eigener Geräteschlüssel (`ppk_…`), nur
  einmal im Klartext angezeigt, einzeln widerrufbar. Letzte Meldung, Batteriestand mit Verlauf und Verbrauchstrend,
  Warnung bei schwacher Batterie und überfälligen Rahmen.
- **Playlist und Zeitplan:** mehrere Bilder je Rahmen, Wechselintervall, Zeitfenster (z. B. tagsüber alle 15 Minuten,
  nachts gar nicht), Pause bis zu einem Zeitpunkt. Der Server sagt dem Rahmen bei jeder Antwort, wann er sich wieder
  melden soll.
- **Zuschnitt:** Beim Hochladen wählst du per Pinch-Zoom den Ausschnitt; der Server schneidet zu und füllt Ränder weiß.
  Das Original bleibt erhalten, der Ausschnitt lässt sich später ändern.
- **4-Farben-Aufbereitung:** Farbwahl nach BT.601-gewichtetem Abstand, wahlweise mit Atkinson-Dithering, deterministisch
  und mit Golden-Files getestet. Die Vorschau zeigt die gemessenen Panel-Farben.
- **Pixel-Editor:** Kachel-Editor (20×20-Kacheln, 10×10-Zoom), mobil im Hochformat bedienbar, mit Kachel-Pool und
  „Speichern als Kopie“.
- **Push-Upload-API:** Ein externer Dienst schiebt mit einem Upload-Schlüssel (`ppu_…`) je Rahmen ein fertiges
  400×300-Bild direkt auf einen Rahmen.
- **Modus „Concierge“:** Je Rahmen umschaltbar zwischen Playlist („Bilder“) und dem zuletzt gepushten Live-Bild.
- **Externe Quelle:** Optional holt der Feeder beim Kontakt eines Rahmens im Modus „Concierge“ das aktuelle Bild selbst
  bei einer Quelle ab (Bearer-Schlüssel, verschlüsselt gespeichert); fällt sie aus, bleibt das letzte Bild.

## Architektur in drei Sätzen

PikPackFeeder ist eine PHP-8.5-Anwendung ohne Framework und ohne Composer-Abhängigkeiten mit einem Front-Controller
(`public/index.php`), MariaDB als Datenbank und Bilddateien in `storage/` außerhalb des Webroots. Die Rahmen holen ihr
Bild per Pull über eine versionierte Geräte-API (ETag, 304, `X-Next-Wake-Seconds`), externe Dienste liefern Bilder per
Push-API, und die Bildpipeline rechnet alles serverseitig in das native 2-Bit-Panel-Format um. Ausführlich:
[`docs/arc42/`](docs/arc42/README.md).

## Selbst hosten (Quickstart)

Voraussetzungen: PHP 8.5 mit `gd`, `pdo_mysql` (optional `exif` für die Drehung von Handyfotos, `curl` und `sodium`
für die externe Quelle), MariaDB 10.11
oder neuer, Apache mit `mod_rewrite` (oder ein Webserver mit gleichwertigen Regeln), HTTPS.

1. Code auf den Server bringen, **Document-Root auf `public/`** setzen. `storage/` und `config/` liegen eine Ebene
   darüber und sind damit nicht direkt abrufbar.
2. Datenbank anlegen. `config/config.example.php` nach `config/config.php` kopieren und ausfüllen (Stage, Zeitzone,
   Datenbank; `test_db` nur, wenn du die Tests auf dem Server laufen lässt). `config/config.php` gehört nie ins
   Repository.
3. Migrationen ausführen: `php bin/migrate.php` (prüfen vorher: `php bin/check-db.php`).
4. Admin anlegen: `php bin/create-admin.php <benutzername>` (Passwort wird verdeckt abgefragt, mindestens 12 Zeichen).
5. Im Browser anmelden, einen Rahmen anlegen und den angezeigten Geräteschlüssel (`ppk_…`) notieren.
6. Rahmen mit der Feeder-Firmware flashen und URL plus Schlüssel setzen:
   [`docs/firmware-requirements.md`](docs/firmware-requirements.md).
7. Bilder hochladen, der Playlist des Rahmens zuordnen, Zeitplan einstellen.

Ohne Hardware testen: `bin/simulate-device.sh` verhält sich wie die Firmware.

## Geräte-API (kurz)

```
GET /api/device/v1/frame
Authorization: Bearer ppk_…
If-None-Match: "<etag>"          (optional)
X-Battery-mV, X-Firmware-Version (optional)
```

`200` mit genau 30 000 Byte (400×300, 2 Bit je Pixel) und `ETag`, `304` wenn unverändert, `204` wenn es nichts zu
zeigen gibt. Jede Antwort trägt `X-Next-Wake-Seconds` (60 s bis 24 h). Vertrag:
[`specs/001-frame-management/contracts/device-api.md`](specs/001-frame-management/contracts/device-api.md).

## Push-API (kurz)

Upload-Schlüssel auf der Rahmenseite unter „Modus & Concierge“ erzeugen (oder `php bin/create-upload-key.php
<frame_public_id>`). Dann:

```bash
curl -X PUT -H "Authorization: Bearer $PPU_KEY" -H "Content-Type: image/png" --data-binary @bild.png \
  "https://<host>/api/push/v1/frames/<frame_public_id>/image?dither=none"
```

PNG oder JPEG in genau 400×300, höchstens 2 MB. Antwort: `{"etag", "applied_at", "next_poll_eta"}`. Steht der Rahmen
im Modus „Concierge“, zeigt er das Bild bei seiner nächsten Meldung. Vertrag:
[`specs/008-push-upload-api/contracts/push-api.md`](specs/008-push-upload-api/contracts/push-api.md).

## Externe Quelle (kurz)

Auf der Rahmenseite unter „Externe Quelle“ URL und Schlüssel eintragen (braucht `pull_secret` in `config/config.php`).
Bei jeder Meldung des Rahmens im Modus „Concierge“ fragt der Feeder:

```
GET https://example.org/pfad/zum/bild
Authorization: Bearer <Schlüssel der Quelle>
If-None-Match: "<letztes ETag der Quelle>"   (optional)
X-Next-Poll-Eta: 2026-12-02T13:35:00Z       (nächste Weckzeit des Rahmens)
```

Erwartet wird `200` mit PNG 400×300 (sonst `304`, `204`, `429` mit `Retry-After`). Höchstens 4 s, keine Weiterleitungen,
höchstens 2 MB. Vertrag: [`specs/014-externe-quelle/contracts/picpak-pull.md`](specs/014-externe-quelle/contracts/picpak-pull.md).

## Aufbau

```text
public/        Webroot: index.php (Front-Controller), .htaccess, assets/
src/           PHP-Code (Namespace PicPakFeeder\, eigener Autoloader, keine Abhängigkeiten)
  Admin/       Controller der Web-Oberfläche
  Auth/        Admin-Login, Geräte-, Upload- und Deploy-Schlüssel, Drosselung
  Device/      Geräte-API, Modusweiche Bilder/Concierge, Telemetrie
  Push/        Push-API
  Pull/        Externe Quelle: Abruf nach Vertrag picpak-pull v1 (curl)
  Deploy/      Migrations-Endpunkt für den Deploy
  Image/       Bildpipeline: Dekodieren → Zuschnitt → Farbreduktion/Dithering → 2-bpp-Frame
  Playlist/    Bildwechsel
  Schedule/    Zeitfenster und nächste Meldung
  Http/, Db/   Router, Sessions, CSRF, Security-Header; Repositories, Migrator
templates/     PHP-Templates
migrations/    SQL-Migrationen
bin/           CLI-Werkzeuge (Migrationen, Admin, Tests, Deploy, Simulator, Rahmen flashen)
tests/         PHPUnit (Unit, Integration) mit Fixtures und Golden-Files
storage/       (nur auf dem Server) Originale, Frames, Vorschauen, Logs
```

## Mitarbeit

- **Spec Kit:** Jedes Feature hat eine Spezifikation unter [`specs/`](specs/) (spec → plan → tasks → implement).
  Grundsätze in der [Verfassung](.specify/memory/constitution.md), Architektur in [`docs/arc42/`](docs/arc42/README.md).
  Größere Änderungen bitte zuerst als Issue oder Spec vorschlagen.
- **Tests:** PHPUnit, Unit und Integration gegen eine Test-Datenbank (`bin/run-tests.sh`). Bildpipeline und Geräte-API
  haben Golden-Files bzw. Integrationstests; sicherheitsrelevantes Verhalten wird immer getestet.
- **CI:** GitHub Actions bei jedem Push und Pull Request: PHP 8.5, frische MariaDB, `php -l`, Migrationen, alle Tests.
- **Keine Geheimnisse:** Passwörter, Schlüssel und `config/config.php` gehören nie ins Repository.
- **Diagramme:** nur als PlantUML mit C4-PlantUML direkt im Markdown (```` ```plantuml ````-Blöcke), keine Bilder,
  keine `.puml`-Dateien, kein Mermaid. DIN A4 hochkant (höchstens 800 × 1200 px), wenige Elemente, Fokus auf das
  Warum. Includes nur über Namen der lokalen Kopie in [`tools/plantuml/`](tools/plantuml/):
  `!include C4_Container.puml` (bzw. `C4_Context`, `C4_Component`, `C4_Deployment`, `C4_Sequence`) und
  `!include stil.puml`. Prüfen mit `PLANTUML_JAR=<plantuml-mit.jar> python3 tools/plantuml/pumldoc.py check`
  (ohne Jar nur Syntax und Mermaid; Version und SHA-256 des Jars in `tools/plantuml/plantuml.lock`). Die CI „Docs“
  rendert alles; gerendert wird nur lokal, nie über einen Online-Dienst.
- Doku und Specs auf Deutsch, Code-Bezeichner auf Englisch.

## Lizenz

[MIT](LICENSE), Copyright (c) 2026 Merlin Becker. Fremde Bestandteile (Cropper.js, Spec Kit) und der Bezug zu
open-picpak (MPL-2.0) stehen in [`THIRD_PARTY.md`](THIRD_PARTY.md).

## Betrieb dieser Instanz

Stages bei all-inkl, Deploy per GitHub Actions mit Freigabe für prod, Werkzeuge zum Flashen der Rahmen:
[`docs/betrieb.md`](docs/betrieb.md), [`docs/deploy-ci.md`](docs/deploy-ci.md),
[`docs/anleitung-deploy.md`](docs/anleitung-deploy.md).
