# 5. Bausteinsicht

> Teil der [Architektur nach arc42](README.md).

## Ebene 1

```plantuml
@startuml
!include C4_Component.puml
!include stil.puml
Person(admin, "Admin")
System_Ext(frame, "Rahmen")
System_Ext(agent, "Externer Dienst")
System_Ext(gha, "GitHub Actions")
Container_Boundary(app, "PikPackFeeder (PHP, ohne Framework)") {
  Component(ui, "Admin", "Session, CSRF", "Web-Oberfläche")
  Component(device, "Device", "Geräteschlüssel ppk_", "Geräte-API")
  Component(push, "Push", "Upload-Schlüssel ppu_", "Push-API")
  Component(deploy, "Deploy", "Deploy-Token ppd_", "Migrationen")
  Component(auth, "Auth", "", "Schlüssel nur als Hash, Drosselung je Eingang")
  Component(logic, "Playlist und Schedule", "", "Bild und Schlafdauer beim Abruf berechnen, ohne Cronjob")
  Component(image, "Image", "", "Bildpipeline: 400×300, 4 Farben, Dithering, packen")
  Component(db, "Db", "PDO", "Repositories, Migrator")
}
Rel(admin, ui, "HTTPS")
Rel(frame, device, "HTTPS")
Rel(agent, push, "HTTPS")
Rel_U(device, agent, "holt Bild")
Rel(gha, deploy, "HTTPS")
Rel(ui, auth, "")
Rel(device, auth, "")
Rel(push, auth, "")
Rel(deploy, auth, "")
Rel(ui, image, "Upload, Zuschnitt")
Rel(push, image, "ohne Skalierung")
Rel(device, logic, "was, wie lange schlafen")
Rel(logic, db, "")
Rel(auth, db, "")
Rel(image, db, "")
Lay_R(ui, device)
Lay_R(device, push)
Lay_R(push, deploy)
Lay_D(auth, logic)
Lay_D(logic, db)
@enduml
```

| Baustein | Ort | Verantwortung |
| --- | --- | --- |
| Front-Controller | `public/index.php`, `src/App.php`, `src/Http/Router.php` | Bootstrap, Konfiguration, Routing, Security-Header; der Migrations-Endpunkt wird vor dem Router behandelt, damit jede Methode dieselbe 404 bekommt |
| Admin | `src/Admin/` | Login, Rahmen, Bilder, Playlist, Zeitplan, Pause, Modus, Upload- und Deploy-Schlüssel, Editor-API, Kachel-Pool, Batterie-Diagramm |
| Device | `src/Device/` | `GET /api/device/v1/frame`: Schlüssel prüfen, Zeitplan, Telemetrie, ETag/304/204, Meldungsverlauf; `ModeFrameSource` wählt je Modus Playlist oder Live-Bild; `PullFrameSource` fragt davor die externe Quelle (Spec 014) |
| Push | `src/Push/PushEndpoint.php` | `PUT /api/push/v1/frames/{id}/image`: Drosselung, Schlüssel, Rahmen-ID, Rate-Limit, Validierung, Umrechnung, Live-Bildplatz |
| Pull | `src/Pull/` | Externe Quelle (Spec 014): `PullSettings` (Verfügbarkeit), `PullClient` (Vertrag picpak-pull v1), `CurlPullHttp` (https, kein Redirect, 2 s/4 s, ≤ 2 MB) |
| Deploy | `src/Deploy/` | `POST /internal/deploy/v1/migrate` mit Deploy-Token; Token-Hash in `storage/deploy-token.json`; Admin-Seite „Deploy“ |
| Playlist | `src/Playlist/PlaylistService.php` | Aktuelles Bild bestimmen, bei fälligem Wechsel beim Abruf weiterschalten |
| Schedule | `src/Schedule/` | Zeitfenster je Wochentag, Pause; Sekunden bis zur nächsten Meldung (60 s … 24 h); Überfälligkeit |
| Image | `src/Image/` | Dekodieren (`Decoder`, EXIF), Zuschnitt (`CropRect`, `Fitter`), Farbreduktion und Dithering (`Palette`, `Quantizer`), Packen (`FramePacker`), Vorschau (`PreviewRenderer`), Push ohne Skalierung (`PushConverter`), Live-Bildplatz für Push und Pull (`LiveSlot`), Kacheln (`TileSet`, `TileStore`), Dateien (`ImageStore`) |
| Util | `src/Util/` | Zufalls-IDs, `SecretBox` (libsodium secretbox für Schlüssel externer Quellen) |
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
| `frame_pull_sources` | Externe Quelle je Rahmen: URL, verschlüsselter Schlüssel, Hinweis (letzte 4 Zeichen), letztes ETag, letzter Abruf und Status, Wartezeit |
| `login_attempts`, `device_auth_failures`, `push_auth_failures` | Fehlversuche je IP für die Drosselung (Login und Deploy teilen sich `login_attempts`) |

Dateien in `storage/` (außerhalb des Webroots): `originals/`, `frames/*.bin` (30 000 Byte), `previews/*.png`, Logs,
`deploy-token.json`. Dateinamen sind immer zufällige öffentliche IDs.
