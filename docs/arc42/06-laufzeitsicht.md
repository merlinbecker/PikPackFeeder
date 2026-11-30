# 6. Laufzeitsicht

> Teil der [Architektur nach arc42](README.md).

## Rahmen holt Bild (ETag, 304, Wake)

```mermaid
sequenceDiagram
    participant R as Rahmen (Firmware)
    participant D as Device/FrameEndpoint
    participant T as Throttle
    participant DB as MariaDB
    participant S as Playlist bzw. Live-Bild
    R->>D: GET /api/device/v1/frame<br/>Authorization: Bearer ppk_…, If-None-Match, X-Battery-mV
    D->>T: IP gesperrt? (≥ 5 Fehlversuche / 15 min)
    alt gesperrt
        D-->>R: 429, X-Next-Wake-Seconds: 3600
    end
    D->>DB: Rahmen per SHA-256(Schlüssel) suchen
    alt unbekannt oder widerrufen
        D->>T: Fehlversuch zählen
        D-->>R: 401, X-Next-Wake-Seconds: 3600
    end
    D->>D: Schlafdauer aus Zeitplan und Pause (60 s … 24 h)
    D->>DB: letzte Meldung, Telemetrie, erwartete nächste Meldung
    D->>S: aktuelles Bild (Modus „Bilder“: Playlist, ggf. weiterschalten; „Concierge“: Live-Bild)
    alt kein Bild
        D-->>R: 204, X-Next-Wake-Seconds
    else ETag gleich
        D-->>R: 304, ETag, X-Next-Wake-Seconds
    else neues Bild
        D-->>R: 200, 30 000 Byte, ETag, X-Next-Wake-Seconds
        R->>R: zeichnen, ETag in NVS speichern
    end
    D->>DB: Meldung in frame_contacts
    R->>R: schlafen für X-Next-Wake-Seconds
```

Bei 304, 204 und Fehlern behält der Rahmen sein altes Bild. Ein Tastendruck weckt ihn sofort für einen Abruf.

## Push-Upload

```mermaid
sequenceDiagram
    participant A as Externer Dienst
    participant P as Push/PushEndpoint
    participant DB as MariaDB
    participant I as Image (PushConverter)
    participant FS as storage/
    A->>P: PUT /api/push/v1/frames/{id}/image?dither=none<br/>Authorization: Bearer ppu_…, Body PNG/JPEG
    P->>P: Drosselung je IP
    P->>DB: Schlüssel-Hash suchen
    alt Schlüssel ungültig
        P-->>A: 401
    else gehört zu anderem Rahmen
        P-->>A: 404
    else < 60 s seit letztem Erfolg
        P-->>A: 429, Retry-After
    end
    P->>P: dither, Größe ≤ 2 MB, PNG/JPEG, genau 400×300
    P->>I: Farbreduktion ohne Skalierung (optional Atkinson), packen
    I->>FS: Live-Bildplatz: Original, Frame, Vorschau
    P->>DB: ETag, last_used_at
    P-->>A: 200 {etag, applied_at, next_poll_eta}
    Note over P,A: Sichtbar erst bei der nächsten Meldung, und nur im Modus „Concierge“
```

## Admin-Upload mit Zuschnitt

```mermaid
sequenceDiagram
    participant B as Browser (Cropper.js)
    participant C as Admin/ImageController
    participant I as Image-Pipeline
    participant FS as storage/
    participant DB as MariaDB
    B->>B: Datei wählen, Ausschnitt per Pinch-Zoom (Seitenverhältnis 4:3)
    B->>C: POST /images (Datei, crop_x/y/w/h, dither, CSRF-Token)
    C->>C: Session, CSRF, Größe ≤ 20 MB
    C->>I: Dekodieren (GD), EXIF-Drehung, Pixelgrenze
    I->>I: Ausschnitt, Ränder weiß, auf 400×300 skalieren
    I->>I: Farbreduktion BT.601, Atkinson oder ohne, packen
    I->>FS: Original, Frame (.bin), Vorschau (.png)
    C->>DB: Bild mit Zuschnitt, Dithering, ETag
    C-->>B: Weiterleitung zur Bildliste
    Note over B,C: Später: GET/POST /images/{id}/crop ändert den Ausschnitt aus dem Original
```

## Deploy mit Migration

```mermaid
sequenceDiagram
    participant G as GitHub Actions (deploy.yml)
    participant F as FTP-Server (FTPS)
    participant W as Stage (HTTPS)
    actor O as Eigentümer (Required Reviewer)
    G->>G: CI grün auf main (workflow_run)
    G->>F: Vorabprüfung: TLS, config/config.php vorhanden, Prüfdatei ablegen
    G->>W: Prüfdatei unter PPF_BASE_URL abrufbar?
    G->>F: Upload src/, public/, templates/, migrations/, bin/*.php, zuletzt VERSION
    G->>W: POST /internal/deploy/v1/migrate (Bearer ppd_…)
    W-->>G: angewendete Migrationen, Schema-Stand, Code-Version
    G->>G: Code-Version = Commit?
    G->>W: Smoke-Test (401/404 ohne Zugangsdaten)
    Note over G: dev fertig
    G->>G: prod prüfen: Reviewer-Regel per API, PR-Merge-Commit, Stand von main
    G-->>O: Waiting for review (Environment production)
    O->>G: Approve and deploy
    G->>G: main unverändert?
    G->>F: wie dev, mit prod-Zugang
    G->>W: Migrationen und Smoke-Test auf prod
```

Ohne gültigen Deploy-Token antwortet der Endpunkt mit derselben 404 wie eine unbekannte Seite; ein paralleler Lauf
bekommt 409. Optional startet der Eigentümer prod per „Run workflow“ mit Bestätigung; auch dann wartet der Job auf die
Freigabe.
