# 6. Laufzeitsicht

> Teil der [Architektur nach arc42](README.md).

## Rahmen holt Bild (ETag, 304, Wake)

```plantuml
@startuml
!include stil.puml
autonumber
participant "Rahmen\n(Firmware)" as R
participant "Geräte-API" as D
database "MariaDB,\nstorage/" as DB
R -> D: GET /api/device/v1/frame\nGeräteschlüssel, If-None-Match, Batterie
alt IP gesperrt oder Schlüssel unbekannt
  D --> R: 429 bzw. 401, Wake 1 h
  note right: Fehlversuche je IP gedrosselt,\nRahmen versucht es später wieder
end
D -> DB: Rahmen, Zeitplan, Playlist bzw. Live-Bild
note right of D: Der Server rechnet beim Abruf:\nwelches Bild, wie lange schlafen.\nKein Cronjob, kein Push zum Gerät.
alt ETag gleich
  D --> R: 304 + X-Next-Wake-Seconds
  note right: spart Funkzeit und Batterie
else neues Bild
  D --> R: 200, 30 000 Byte, ETag,\nX-Next-Wake-Seconds
  R -> R: zeichnen, ETag merken
end
D -> DB: Meldung und Batterie speichern
R -> R: schlafen (60 s … 24 h)
@enduml
```

Bei 304, 204 und Fehlern behält der Rahmen sein altes Bild. Ein Tastendruck weckt ihn sofort für einen Abruf.

## Push-Upload

```plantuml
@startuml
!include stil.puml
autonumber
participant "Externer\nDienst" as A
participant "Push-API" as P
database "MariaDB,\nstorage/" as DB
A -> P: PUT /api/push/v1/frames/{id}/image\nUpload-Schlüssel, PNG/JPEG 400×300
P -> DB: Schlüssel-Hash prüfen
alt falscher Schlüssel, fremder Rahmen oder < 60 s
  P --> A: 401, 404 bzw. 429
  note right: ein Schlüssel je Rahmen:\nein Leck betrifft nur diesen
end
P -> P: prüfen, auf 4 Farben reduzieren,\nnicht skalieren
P -> DB: Live-Bildplatz überschreiben, ETag
P --> A: 200 {etag, next_poll_eta}
note over A, DB: Sichtbar erst beim nächsten Abruf des Rahmens und nur im Modus „Concierge“.\nDie Playlist bleibt unberührt.
@enduml
```

## Rahmen holt Bild mit externer Quelle (Spec 014)

```plantuml
@startuml
!include stil.puml
autonumber
participant "Rahmen" as R
participant "Geräte-API" as D
participant "Externe\nQuelle" as Q
database "MariaDB,\nstorage/" as DB
R -> D: GET /api/device/v1/frame
D -> DB: Rahmen (Modus Concierge), Quelle,\nWartezeit, letztes ETag
D -> Q: GET, Bearer-Schlüssel, If-None-Match,\nX-Next-Poll-Eta
note right of D: synchron, höchstens 4 s:\nShared Hosting kennt\nkeine Hintergrundprozesse
alt 200 mit gültigem Bild
  Q --> D: PNG 400×300, ETag
  D -> DB: wie Push prüfen, Live-Bildplatz\nüberschreiben
else 304, 204, Fehler, Timeout
  Q --> D: kein neues Bild
  D -> DB: Status, bei Fehler Wartezeit\n(429: Retry-After, sonst 60 s)
end
D --> R: Live-Bild wie bisher\n(200/304/204, X-Next-Wake-Seconds)
note over R, DB: Fällt die Quelle aus, sieht der Rahmen das zuletzt geholte Bild.
@enduml
```

Die Weckzeit in `X-Next-Poll-Eta` ist dieselbe, die der Rahmen als `X-Next-Wake-Seconds` bekommt; die Quelle kann damit
entscheiden, welches Bild bis zum nächsten Aufwachen passt. „Quelle testen“ in der Oberfläche schickt dieselbe Anfrage
ohne `If-None-Match` und ändert weder Live-Bild noch Status.

## Admin-Upload mit Zuschnitt

```plantuml
@startuml
!include stil.puml
autonumber
participant "Browser\n(Cropper.js)" as B
participant "Admin-\nOberfläche" as C
database "MariaDB,\nstorage/" as DB
B -> B: Bild wählen, Ausschnitt 4:3\nper Pinch-Zoom
B -> C: POST /images: Datei, Ausschnitt,\nDithering, CSRF-Token
C -> C: Session, CSRF, Größe prüfen;\nzuschneiden, 400×300, 4 Farben
C -> DB: Original, Frame, Vorschau, ETag
C --> B: zur Bildliste
note over B, DB: Das Original bleibt: Ausschnitt und Dithering lassen sich später\nserverseitig neu berechnen, ohne erneuten Upload.
@enduml
```

## Deploy mit Migration

```plantuml
@startuml
!include stil.puml
autonumber
participant "GitHub Actions\n(deploy.yml)" as G
participant "FTP-Server" as F
participant "Stage\n(HTTPS)" as W
actor "Eigentümer" as O
G -> F: Vorabprüfung: TLS, Stage eingerichtet,\nPrüfdatei über HTTPS abrufbar
note right of G: erst prüfen, dann löschen:\nein falscher Zielordner\nbricht vorher ab
G -> F: Code-Ordner spiegeln, VERSION zuletzt
G -> W: Migrationen (Deploy-Token)
W --> G: Schema-Stand, Code-Version
G -> W: Smoke-Test
== dev fertig, prod wartet ==
G --> O: Waiting for review
O -> G: Approve and deploy
note right of G: Freigabe liegt im Environment,\nnicht im Workflow: schützt die\nprod-Secrets auch bei\ngeändertem Workflow
G -> G: main unverändert?
G -> F: wie dev, mit prod-Zugang
G -> W: Migrationen, Smoke-Test
@enduml
```

Ohne gültigen Deploy-Token antwortet der Endpunkt mit derselben 404 wie eine unbekannte Seite; ein paralleler Lauf
bekommt 409. Optional startet der Eigentümer prod per „Run workflow“ mit Bestätigung; auch dann wartet der Job auf die
Freigabe.
