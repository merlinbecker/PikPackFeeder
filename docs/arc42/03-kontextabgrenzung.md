# 3. Kontextabgrenzung

> Teil der [Architektur nach arc42](README.md).

## Fachlicher Kontext

```plantuml
@startuml
!include C4_Context.puml
!include stil.puml
Person(admin, "Admin", "Browser am Handy")
System_Ext(agent, "Externer Dienst", "z. B. Pocket Concierge")
System(ppf, "PikPackFeeder", "entscheidet, was jeder Rahmen zeigt und wann er wieder aufwacht")
System_Ext(frame, "E-Ink-Rahmen", "open-picpak-Fork, schläft fast immer")
System_Ext(gha, "GitHub Actions", "CI und Deploy")
Rel(admin, ppf, "Bilder, Playlist, Zeitplan", "Login")
Rel_D(agent, ppf, "fertiges 400×300-Bild", "Upload-Schlüssel")
Rel(frame, ppf, "holt Bild beim Aufwachen", "Geräteschlüssel")
Rel_U(gha, ppf, "Code, Migrationen", "Deploy-Token")
Lay_D(admin, ppf)
Lay_D(ppf, frame)
note right of ppf
  Jeder Eingang hat
  seinen eigenen Schlüssel.
  Der Server fragt nie
  selbst an: Der Rahmen
  ist im Tiefschlaf nicht
  erreichbar.
end note
@enduml
```

| Nachbar | Eingabe an PikPackFeeder | Ausgabe |
| --- | --- | --- |
| Rahmen | `GET /api/device/v1/frame` mit Geräteschlüssel, `If-None-Match`, Batteriespannung, Firmware-Version | 200 mit Frame, 304, 204 oder Fehler; immer `X-Next-Wake-Seconds` |
| Admin | Web-Oberfläche: Login, Formulare, Uploads, Editor | HTML, Vorschau-PNGs, einmalig angezeigte Schlüssel |
| Externer Dienst (Karten- bzw. Agentendienst wie Pocket Concierge) | `PUT /api/push/v1/frames/{id}/image` mit Upload-Schlüssel | JSON mit ETag und voraussichtlicher nächster Meldung |
| GitHub Actions | Code per FTPS, `POST /internal/deploy/v1/migrate` mit Deploy-Token, Smoke-Test-Requests | Migrationsergebnis, Code-Version |
| Firmware (Fork von open-picpak) | NVS-Werte `url`, `ppf_key`, `ppf_etag` über die USB-Konsole (`bin/frame-setup.sh`) | – |

## Technischer Kontext

```plantuml
@startuml
!include C4_Container.puml
!include stil.puml
System_Ext(frame, "Rahmen", "ESP32-C3, WLAN")
Person(phone, "Admin", "Handy/Browser")
System_Ext(agent, "Externer Dienst")
System_Boundary(hoster, "all-inkl.com Shared Hosting") {
  Container(web, "Web-App", "Apache, PHP 8.5 FastCGI", "Webroot nur public/")
  ContainerDb(db, "MariaDB", "Metadaten")
  ContainerDb(fs, "storage/", "Dateien", "außerhalb des Webroots")
  Container(ftp, "FTP-Server", "explizites TLS", "legt Code in die Stage, ein Benutzer je Stage")
}
System_Ext(ci, "GitHub Actions", "Deploy")
Rel(frame, web, "HTTPS")
Rel(phone, web, "HTTPS")
Rel(agent, web, "HTTPS")
Rel(web, db, "PDO")
Rel(web, fs, "liest, schreibt")
Rel_U(ci, ftp, "Code", "FTPS")
Rel_U(ci, web, "Migration, Smoke-Test", "HTTPS")
Lay_D(web, db)
Lay_D(db, fs)
@enduml
```

Alle Verbindungen von außen laufen über HTTPS (`.htaccess` erzwingt es, HSTS). Der Server baut selbst keine
Verbindungen nach außen auf; er wird nur angefragt.
