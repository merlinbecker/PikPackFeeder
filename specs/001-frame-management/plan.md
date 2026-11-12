# Implementation Plan: Rahmen-Verwaltung und Bildauslieferung

**Branch**: `001-frame-management` | **Date**: 2026-11-12 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `specs/001-frame-management/spec.md`

## Summary

Öffentlich erreichbare PHP/MySQL-Web-App auf Shared Hosting (all-inkl.com). Ein Admin verwaltet
mehrere PicPak-Rahmen: Rahmen registrieren mit eigenem API-Key, Bilder hochladen und
serverseitig in das native Panel-Format (400×300, 2 bpp BWRY, 30 000 Byte) konvertieren,
Playlists mit Wechselintervall pflegen, Wochen-Zeitpläne für Meldungen festlegen. Rahmen rufen
`GET /api/device/v1/frame` mit `Authorization: Bearer` ab und erhalten Bild (oder `304`) plus
`X-Next-Wake-Seconds`. Bildwechsel und Zeitplan werden beim Abruf berechnet – es gibt keine
Hintergrundprozesse.

## Technical Context

**Language/Version**: PHP 8.5 (im KAS für beide Subdomains eingestellt); Code kompatibel ab 8.2

**Primary Dependencies**: Laufzeit: keine (PHP-Extensions `gd`, `pdo_mysql`, optional `exif`).
Tests: `phpunit.phar` auf dem Server. Kein Composer.

**Storage**: MySQL/MariaDB (InnoDB, utf8mb4) für Metadaten; Dateisystem außerhalb des Webroots
für Originale, Panel-Frames, Vorschauen.

**Testing**: Ausschließlich auf all-inkl (Stage dev, per SSH): PHPUnit (Unit + Integration gegen
eine Test-DB), Golden-Files für die Bildpipeline; lokaler `curl`-Simulator
`bin/simulate-device.sh` gegen `https://picpack-dev.meconbe.de`. Debug nur in Logdateien.

**Target Platform**: Apache + PHP 8.5 (FastCGI) auf all-inkl Shared Hosting; Stages
`picpack-dev.meconbe.de` (dev) und `picpack.meconbe.de` (prod). Lokal nur Editor, ssh, rsync, curl.

**Project Type**: Web-Anwendung (serverseitig gerendert) + Geräte-HTTP-API

**Performance Goals**: Geräteabruf < 2 s (SC-007), typischerweise < 100 ms (Frame liegt fertig
vor); Upload-Konvertierung < 10 s (SC-003).

**Constraints**: Keine dauerhaften Prozesse/Worker; `memory_limit` ≥ 256 MB für Uploads;
`Authorization`-Header muss durch FastCGI gereicht werden (R3); Upload ≤ 20 MB / ≤ 40 MP.

**Scale/Scope**: 1 Admin, ~2–20 Rahmen, einige hundert Bilder; ~15 Seiten/Endpunkte.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Prinzip | Umsetzung im Plan | Status |
|---|---|---|
| I. Security First | Key 256 Bit, nur SHA-256 gespeichert, widerrufbar; identische 401; Argon2id/bcrypt für Admin; CSRF; Session-Härtung; Login- und Geräte-Drosselung; HTTPS + HSTS; `config.php` und `storage/` außerhalb Webroot und Git; Upload-Prüfung per Inhalt | ✅ |
| II. Schlanke, versionierte Geräte-API | `/api/device/v1/frame`, ein Request pro Wake, ETag/304, `X-Next-Wake-Seconds` 60…86 400 aus Zeitplan, Key im Header | ✅ |
| III. Hardware-Wahrheit | 400×300, 4 Codes, Frame-Format aus open-picpak; Quantisierung in Ganzzahl-PHP, Golden-Tests; Vorschau aus derselben Panel-Version | ✅ |
| IV. Einfachheit / YAGNI | Keine Laufzeit-Abhängigkeiten, kein Framework, kein Cron; `owner_id` überall für späteren Mehrbenutzerbetrieb | ✅ |
| V. Testbarkeit ohne Hardware | PHPUnit auf dev-Stage, Golden-Files, curl-Simulator, Sicherheitstests explizit | ✅ |
| VI. open-picpak & Lizenz | Nur das Frame-Format (Schnittstellenwissen) wird übernommen, kein MPL-Code; Firmware-Anpassung als separates Paket dokumentiert | ✅ |

**Re-Check nach Phase 1**: Datenmodell, Contracts und Quickstart verletzen kein Prinzip. Keine
Einträge in Complexity Tracking nötig.

## Project Structure

### Documentation (this feature)

```text
specs/001-frame-management/
├── plan.md              # dieses Dokument
├── research.md          # Phase 0: Entscheidungen R1–R12
├── data-model.md        # Phase 1: Tabellen, Zustände, Ableitungen
├── quickstart.md        # Phase 1: Validierungsleitfaden
├── contracts/
│   ├── device-api.md    # Geräte-API v1 + Frame-Format
│   └── admin-ui.md      # Routen der Admin-Oberfläche
└── tasks.md             # Phase 2 (/speckit-tasks)
```

### Source Code (repository root)

```text
public/                  # → Document-Root auf all-inkl
├── index.php            # Front-Controller (Router)
├── .htaccess            # Rewrite, CGIPassAuth, HTTPS-Redirect, Security-Header
└── assets/              # CSS, kleines Vanilla-JS (Playlist-Sortierung, Kopier-Button)

src/                     # Namespace PicPakFeeder\
├── Http/                # Router, Request/Response, Session, Csrf, SecurityHeaders
├── Auth/                # AdminAuth, LoginThrottle, DeviceKey (erzeugen/hashen/prüfen)
├── Device/              # FrameEndpoint (Contract v1), Telemetry
├── Image/               # Decoder (GD+EXIF), Fitter (crop/contain), Quantizer (Atkinson),
│                        # FramePacker (2bpp, Flip), PreviewRenderer, ImageStore
├── Playlist/            # PlaylistService (Reihenfolge, Vorrücken, aktuelles Bild)
├── Schedule/            # Schedule (Zeitfenster), NextWakeCalculator, OverdueCalculator
├── Db/                  # Pdo-Factory, Repositories (Users, Frames, Images, Playlist, Windows)
├── Admin/               # Controller der Admin-Seiten
└── Clock.php            # Uhr-Abstraktion (Tests/Simulator-Zeit-Override)

templates/               # PHP-Templates (escaped Ausgabe via e()-Helper)
migrations/              # 001_init.sql, …
bin/                     # migrate.php, create-admin.php, run-tests.sh (Server),
                         # deploy.sh, simulate-device.sh (lokal)
tools/                   # phpunit.phar (gitignored, auf dem Server)
config/                  # config.example.php (config.php ist gitignored)
storage/                 # originals/, frames/, previews/, logs/ (gitignored, außerhalb Webroot)

tests/
├── Unit/                # Quantizer, FramePacker, NextWakeCalculator, DeviceKey, Playlist
├── Integration/         # Geräte-API & Admin-Flows gegen Test-DB (auf dev-Stage)
└── fixtures/            # Testbilder, golden/*.bin
```

**Structure Decision**: Einzelnes PHP-Projekt mit `public/` als einzigem Web-Verzeichnis. Auf
all-inkl liegt das Projekt je Stage in `/<subdomain>/`, der Document-Root zeigt auf
`/<subdomain>/public/`; alles andere ist nicht per URL erreichbar.

## Phasen-Ausblick (für /speckit-tasks)

0. all-inkl-Setup: SSH-Key, Stage-Ordner, Document-Root → `public/`, Datenbanken, SSL,
   `config.php` je Stage, Deploy-Skript, „Hallo Welt" + Header-Test (R3) auf dev.
1. Grundgerüst: Projektstruktur, Autoloader, PHPUnit-Phar, Config, Logger, DB + Migrationen, Router.
2. Bildpipeline (reine Logik, testgetrieben): Quantizer, FramePacker, Golden-Files.
3. US1: Admin-Login + Rahmen/Keys + Geräte-Endpunkt (statisches Testbild) + Simulator.
4. US2: Upload, Konvertierung, Bibliothek, Vorschau.
5. US3: Playlists, Wechselintervall, „nächstes Bild", ETag/304.
6. US4: Zeitplan-Editor, NextWakeCalculator, „überfällig".
7. Härtung & Deployment: Security-Header, Drosselung, `.htaccess`, Deploy-Anleitung, Smoke-Test.

## Complexity Tracking

Keine Verstöße gegen die Constitution – Abschnitt entfällt.
