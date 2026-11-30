# 2. Randbedingungen

> Teil der [Architektur nach arc42](README.md).

## Technisch

| Randbedingung | Folge |
| --- | --- |
| Zielgerät PicPak 4,2″: ESP32-C3, 400×300, exakt 4 Farben (Schwarz, Weiß, Gelb, Rot), voller Refresh ca. 19 s, Akku | Server rechnet alles ins native Panel-Format (30 000 Byte); das Gerät rechnet nichts |
| Firmware open-picpak (MPL-2.0), wenig RAM, eingeschränkte HTTP-Fähigkeiten | Ein `GET` je Aufwachen, Header statt Body für Metadaten, `X-Next-Wake-Seconds` wertet die Firmware schon aus |
| Hosting: Shared Hosting bei all-inkl.com, PHP 8.5, MariaDB, Apache mit FastCGI | Kein Node/Go/Python, kein Docker, keine Hintergrundprozesse; `Authorization`-Header per `.htaccess` durchreichen |
| Kein Composer, keine Laufzeit-Abhängigkeiten | Eigener Autoloader, Router, Templates; Bildbearbeitung mit GD und eigener Quantisierung |
| Keine lokale Entwicklungsumgebung | Tests auf der Stage dev und in GitHub Actions |
| Deploy ohne SSH aus GitHub | FTPS-Upload und Migrations-Endpunkt (Spec 010) |

## Organisatorisch

| Randbedingung | Folge |
| --- | --- |
| Hobbyprojekt, eine Person | Einfachheit vor Flexibilität (Verfassung IV), ein Admin |
| Öffentliches Repository (seit Spec 012) | MIT-Lizenz, `THIRD_PARTY.md`, nie Geheimnisse im Repo; Domains und Konto-Nummer gelten nicht als geheim |
| Spec Kit als Arbeitsweise | Jede Änderung mit Spec, Plan und Tasks unter `specs/`; Verfassung als oberste Regel |
| Doku-Regel für alle Repos des Eigentümers (Spec 013) | arc42 je Kapitel eine Datei; Diagramme nur als PlantUML C4 im Markdown, DIN A4 hochkant, lokal gerendert, kein Mermaid |
| Sprache | Doku und Specs Deutsch, Code-Bezeichner Englisch |
