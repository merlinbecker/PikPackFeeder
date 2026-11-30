# 3. Kontextabgrenzung

> Teil der [Architektur nach arc42](README.md).

## Fachlicher Kontext

```mermaid
flowchart LR
    admin([Admin im Browser, mobil])
    frame[[E-Ink-Rahmen mit open-picpak-Fork]]
    agent[Externer Dienst / Agent, z. B. Pocket Concierge]
    gha[GitHub Actions]
    ppf((PikPackFeeder))
    admin -- "Rahmen, Bilder, Playlist, Zeitplan, Schlüssel" --> ppf
    frame -- "GET Bild (ETag, Batterie)" --> ppf
    ppf -- "Panel-Frame, X-Next-Wake-Seconds" --> frame
    agent -- "PUT 400×300-Bild mit Upload-Schlüssel" --> ppf
    gha -- "Upload per FTPS, Migrationen, Smoke-Test" --> ppf
```

| Nachbar | Eingabe an PikPackFeeder | Ausgabe |
| --- | --- | --- |
| Rahmen | `GET /api/device/v1/frame` mit Geräteschlüssel, `If-None-Match`, Batteriespannung, Firmware-Version | 200 mit Frame, 304, 204 oder Fehler; immer `X-Next-Wake-Seconds` |
| Admin | Web-Oberfläche: Login, Formulare, Uploads, Editor | HTML, Vorschau-PNGs, einmalig angezeigte Schlüssel |
| Externer Dienst (Karten- bzw. Agentendienst wie Pocket Concierge) | `PUT /api/push/v1/frames/{id}/image` mit Upload-Schlüssel | JSON mit ETag und voraussichtlicher nächster Meldung |
| GitHub Actions | Code per FTPS, `POST /internal/deploy/v1/migrate` mit Deploy-Token, Smoke-Test-Requests | Migrationsergebnis, Code-Version |
| Firmware (Fork von open-picpak) | NVS-Werte `url`, `ppf_key`, `ppf_etag` über die USB-Konsole (`bin/frame-setup.sh`) | – |

## Technischer Kontext

```mermaid
flowchart LR
    subgraph Haushalt
        frame[[Rahmen ESP32-C3]]
        phone([Handy/Browser])
    end
    subgraph all-inkl.com
        apache[Apache + PHP 8.5 FastCGI]
        db[(MariaDB)]
        fs[(storage/)]
        ftp[FTP-Server, explizites TLS]
    end
    subgraph GitHub
        ci[Actions: CI, Deploy]
    end
    agent[Externer Dienst]
    frame -- "HTTPS, WLAN 2,4 GHz" --> apache
    phone -- HTTPS --> apache
    agent -- HTTPS --> apache
    ci -- "FTPS (lftp, Zertifikat geprüft)" --> ftp
    ci -- HTTPS --> apache
    apache --> db
    apache --> fs
    ftp --> fs2[(Code-Ordner der Stage)]
```

Alle Verbindungen von außen laufen über HTTPS (`.htaccess` erzwingt es, HSTS). Der Server baut selbst keine
Verbindungen nach außen auf; er wird nur angefragt.
