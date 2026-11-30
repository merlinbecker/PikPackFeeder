# 5. Bausteinsicht

> Teil der [Architektur nach arc42](README.md).

## Ebene 1

```mermaid
flowchart TB
    fc[public/index.php + App: Front-Controller, Router]
    subgraph Eingänge
        admin[Admin: Controller der Web-Oberfläche]
        device[Device: Geräte-API]
        push[Push: Push-API]
        deploy[Deploy: Migrations-Endpunkt]
    end
    subgraph Fachlogik
        playlist[Playlist]
        schedule[Schedule]
        image[Image: Bildpipeline und Ablage]
    end
    subgraph Infrastruktur
        auth[Auth: Login, Schlüssel, Drosselung]
        http[Http: Request, Response, Session, CSRF, Security-Header]
        db[Db: Repositories, Migrator]
    end
    fc --> admin & device & push & deploy
    admin --> image & playlist & schedule & auth & db
    device --> playlist & schedule & auth & db
    push --> image & auth & db
    deploy --> auth & db
    playlist & schedule --> db
```

| Baustein | Ort | Verantwortung |
| --- | --- | --- |
| Front-Controller | `public/index.php`, `src/App.php`, `src/Http/Router.php` | Bootstrap, Konfiguration, Routing, Security-Header; der Migrations-Endpunkt wird vor dem Router behandelt, damit jede Methode dieselbe 404 bekommt |
| Admin | `src/Admin/` | Login, Rahmen, Bilder, Playlist, Zeitplan, Pause, Modus, Upload- und Deploy-Schlüssel, Editor-API, Kachel-Pool, Batterie-Diagramm |
| Device | `src/Device/` | `GET /api/device/v1/frame`: Schlüssel prüfen, Zeitplan, Telemetrie, ETag/304/204, Meldungsverlauf; `ModeFrameSource` wählt je Modus Playlist oder Live-Bild |
| Push | `src/Push/PushEndpoint.php` | `PUT /api/push/v1/frames/{id}/image`: Drosselung, Schlüssel, Rahmen-ID, Rate-Limit, Validierung, Umrechnung, Live-Bildplatz |
| Deploy | `src/Deploy/` | `POST /internal/deploy/v1/migrate` mit Deploy-Token; Token-Hash in `storage/deploy-token.json`; Admin-Seite „Deploy“ |
| Playlist | `src/Playlist/PlaylistService.php` | Aktuelles Bild bestimmen, bei fälligem Wechsel beim Abruf weiterschalten |
| Schedule | `src/Schedule/` | Zeitfenster je Wochentag, Pause; Sekunden bis zur nächsten Meldung (60 s … 24 h); Überfälligkeit |
| Image | `src/Image/` | Dekodieren (`Decoder`, EXIF), Zuschnitt (`CropRect`, `Fitter`), Farbreduktion und Dithering (`Palette`, `Quantizer`), Packen (`FramePacker`), Vorschau (`PreviewRenderer`), Push ohne Skalierung (`PushConverter`), Kacheln (`TileSet`, `TileStore`), Dateien (`ImageStore`) |
| Auth | `src/Auth/` | Admin-Passwort (Argon2id), Session-Login mit Idle-Timeout; `DeviceKey` (`ppk_`), `UploadKey` (`ppu_`), `DeployToken` (`ppd_`); `Throttle` je Eingang |
| Http | `src/Http/` | Request/Response, Session-Store (nativ bzw. Array in Tests), CSRF, Security-Header |
| Db | `src/Db/` | PDO-Verbindung, Repositories je Tabelle, `Migrator` mit Sperre (`MigrationLocked`) |
| Views | `templates/`, `src/View.php` | PHP-Templates, escapen per Helfer |
| Werkzeuge | `bin/` | CLI: Migrationen, Admin, Upload-Schlüssel, Neukonvertierung; Tests, Deploy (SSH und FTPS), Smoke-Test, Simulator, Rahmen sichern/flashen/einrichten |

## Daten

| Tabelle | Inhalt |
| --- | --- |
| `users` | Admin (Argon2id-Hash) |
| `frames` | Rahmen: öffentliche ID, Hash des Geräteschlüssels, Modus, Pause, letzte Meldung, Telemetrie, erwartete nächste Meldung |
| `schedule_windows` | Zeitfenster und Intervalle je Rahmen |
| `images` | Bilder mit Zuschnitt, Dithering, ETag (SHA-256 des Frames), Bearbeitungsstand |
| `playlist_entries` | Reihenfolge der Bilder je Rahmen |
| `pool_tiles` | Kachel-Pool des Editors |
| `frame_contacts` | Meldungsverlauf (Status, Batterie, Schlafdauer) |
| `frame_upload_keys` | Hash des Upload-Schlüssels je Rahmen, letzte Nutzung |
| `login_attempts`, `device_auth_failures`, `push_auth_failures` | Fehlversuche je IP für die Drosselung (Login und Deploy teilen sich `login_attempts`) |

Dateien in `storage/` (außerhalb des Webroots): `originals/`, `frames/*.bin` (30 000 Byte), `previews/*.png`, Logs,
`deploy-token.json`. Dateinamen sind immer zufällige öffentliche IDs.
