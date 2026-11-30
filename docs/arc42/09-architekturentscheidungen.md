# 9. Architekturentscheidungen

> Teil der [Architektur nach arc42](README.md).

Datum = Tag der Entscheidung laut Spec bzw. Git-Historie. Neue Entscheidungen werden unten angefügt; abgelöste bleiben
stehen und verweisen auf die neue.

| ADR | Datum | Entscheidung | Begründung | Verworfen |
| --- | --- | --- | --- | --- |
| 1 | 2026-11-12 | Shared Hosting bei all-inkl mit PHP und MariaDB ([001 R1](../../specs/001-frame-management/research.md)) | Vorhanden, günstig, HTTPS inklusive | VPS/Docker, PaaS (Nutzerwunsch); Node/Go/Python (dort nicht lauffähig) |
| 2 | 2026-11-12 | PHP ohne Framework und ohne Abhängigkeiten, kein Composer (001 R2) | Kleiner Umfang, Shared Hosting, wenig Angriffsfläche, nichts zu aktualisieren | Laravel/Symfony (zu groß), Slim (sinnvoll, aber Abhängigkeit) |
| 3 | 2026-11-12 | Pull statt Push zum Rahmen: ein `GET` je Aufwachen, Server bestimmt die Schlafdauer (001 R8, Verfassung II) | Rahmen schläft fast immer und ist nicht erreichbar; Firmware wertet `X-Next-Wake-Seconds` schon aus | Push zum Gerät (unmöglich im Tiefschlaf); open-picpak-Berry-Skripte mit `http_get` (keine Header) |
| 4 | 2026-11-12 | Bearer-Schlüssel mit 256 Bit, nur SHA-256 gespeichert (001 R4) | Lookup ohne Durchprobieren, Zufall macht langsamen Hash überflüssig | bcrypt je Rahmen (langsam, Key-ID nötig); ECDSA/HOTP von open-picpak (für das Bedrohungsmodell zu komplex) |
| 5 | 2026-11-12 | ETag (SHA-256 des Frames) und 304 statt erneutem Download (Verfassung II) | Spart Funkzeit und Batterie | Versionszähler (weniger robust bei Kopien und Neuberechnung) |
| 6 | 2026-11-12 | Zweistufige Bildpipeline: GD plus eigene ganzzahlige Quantisierung, Atkinson, an die Hersteller-App angeglichen (001 R6) | Deterministisch, mit Golden-Files testbar, sieht aus wie das Original | Imagick (nicht garantiert vorhanden); Floyd-Steinberg (stärkeres Bluten bei 4 Farben); `imagetruecolortopalette` (nicht deterministisch) |
| 7 | 2026-11-12 | Bildwechsel und Zeitplan beim Abruf berechnen (001 R9) | Kein Hintergrundprozess auf Shared Hosting nötig | Cronjob |
| 8 | 2026-11-12 | Dateien in `storage/` außerhalb des Webroots, Metadaten in MariaDB (001 R10) | Backups und Größe; nichts direkt abrufbar | BLOBs in der DB; Dateien im Webroot |
| 9 | 2026-11-12 | Keine lokale Entwicklungsumgebung, Tests auf der Stage dev (001 R11, Verfassung 1.1.0) | Gleiche PHP-Version und DB wie prod | Lokale distrobox/podman-Umgebung (Nutzerwunsch) |
| 10 | 2026-11-12 | Firmware als Fork von open-picpak mit Feeder-Modus, Build in GitHub Actions (Spec 003) | Bewährte WLAN- und Panel-Logik, MPL-Code bleibt im eigenen Repo | Eigene Firmware; lokale Toolchain |
| 11 | 2026-11-12 | Cropper.js 1.6.2 eingebettet für den Zuschnitt, Zuschnitt serverseitig aus dem Original (Spec 005) | Ausgereift, MIT, keine Build-Kette; Original bleibt für spätere Änderungen | Eigenes Zuschneide-UI; Zuschnitt im Browser |
| 12 | 2026-11-12 | Kachel-Editor mit 20×20-Kacheln und Pool (Spec 002) | Mobil im Hochformat bedienbar, wiederverwendbare Kacheln | Freier Pixel-Editor über das ganze Bild |
| 13 | 2026-11-30 | Eigener Upload-Endpunkt (Push-API) mit Schlüssel je Rahmen statt Automatisierung der Admin-Oberfläche (Spec 008) | Kein Admin-Login und kein CSRF-Umweg für Dienste; ein kompromittierter Schlüssel betrifft einen Rahmen | Dienst meldet sich als Admin an und nutzt Formulare; Umweg über die Bildbibliothek |
| 14 | 2026-11-30 | Modus je Rahmen („Bilder“ oder „Concierge“), ein Live-Bildplatz, kein automatisches Abwechseln (Spec 008) | Einfach und vorhersehbar; Playlist bleibt unberührt | Live-Bild als Eintrag in der Playlist; Verlauf von Push-Bildern; Mischbetrieb |
| 15 | 2026-11-30 | CI mit GitHub Actions bei jedem Push und PR, dev automatisch nach grüner CI (Spec 009, Verfassung 1.2.0) | Tests nicht nur manuell auf dev; dev zeigt immer den Stand, der als Nächstes nach prod geht | Nur manuelle Tests auf dev |
| 16 | 2026-11-30 | Deploy per FTPS mit `lftp` statt rsync über SSH aus GitHub (Spec 010, Verfassung 1.2.1). Löst den SSH-Deploy aus Spec 009 ab | Kein SSH-Schlüssel in GitHub; Zertifikat geprüft; FTP-Benutzer je Stage begrenzt; Vorbild HansDither | SSH-Deploy-Key mit rsync (Schlüssel mit Shell-Zugang in GitHub); unverschlüsseltes FTP |
| 17 | 2026-11-30 | Migrationen über geschützten Endpunkt mit Deploy-Token, Token-Hash in `storage/` (Spec 010 R1/R2) | Läuft genau einmal nach dem letzten Upload, Ergebnis im Workflow sichtbar | Migration per SSH (kein SSH mehr); automatisch beim ersten Request nach Versionswechsel (halbfertiger Upload, Fehler träfe Rahmen); Token-Hash in `config.php` oder Tabelle (Henne-Ei) |
| 18 | 2026-11-30 | prod nur per manuellem Start des Eigentümers mit Bestätigung (Spec 011, Verfassung 1.2.2). Abgelöst durch ADR 19 | Required Reviewers gab es im damals privaten Repo nur mit GitHub Pro | Required Reviewer (damals nicht verfügbar) |
| 19 | 2026-11-30 | prod automatisch nach dev, Freigabe per Required Reviewer im Environment `production`; Workflow prüft per API, dass genau der Eigentümer Reviewer ist; manueller Start bleibt als Option (Spec 012, Verfassung 1.3.0) | Repo jetzt öffentlich, Reviewer ohne Pro verfügbar; Freigabe liegt außerhalb des Workflows und schützt die prod-Secrets auch bei geändertem Workflow | Nur manueller Start (ADR 18: Schutz nur im Workflow selbst); prod ohne Freigabe |
| 20 | 2026-11-30 | Repository öffentlich unter MIT, fremde Teile in `THIRD_PARTY.md`; Domains und Konto-Nummer dürfen im Repo stehen, Geheimnisse nie (Spec 012) | Nachnutzung und Mitarbeit; Domains sind ohnehin öffentlich | GPL/MPL für den Server (unnötig streng für eine Web-App ohne übernommenen Code); privat bleiben |
