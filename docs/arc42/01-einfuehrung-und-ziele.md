# 1. Einführung und Ziele

> Teil der [Architektur nach arc42](README.md).

## Aufgabenstellung

PikPackFeeder (im Code `PicPakFeeder`) beliefert E-Ink-Bilderrahmen vom Typ PicPak 4,2″ mit Bildern. Die Rahmen laufen
mit einem Fork der freien Firmware [open-picpak](https://github.com/gottz/open-picpak), wachen in Abständen auf, holen
per HTTPS ihr Bild und schlafen wieder. Der Server entscheidet, welches Bild ein Rahmen zeigt und wann er sich wieder
melden soll.

Wesentliche Funktionen (Specs in Klammern):

| Funktion | Spec |
| --- | --- |
| Rahmen, Geräteschlüssel, Bilder, Playlist, Zeitplan, Geräte-API | [001](../../specs/001-frame-management/) |
| Kachel-Pixel-Editor | [002](../../specs/002-pixel-editor/) |
| Firmware-Client (Fork, eigenes Repo) und Werkzeuge zum Flashen | [003](../../specs/003-firmware-client/) |
| Mobile Oberfläche im Hochformat | [004](../../specs/004-mobile-ui/) |
| Ausschnitt beim Hochladen, Bildversionen | [005](../../specs/005-upload-crop/) |
| Rahmen pausieren | [006](../../specs/006-frame-pause/) |
| Batterie- und Meldungsverlauf | [007](../../specs/007-battery-history/) |
| Push-Upload-API, Modus „Bilder“/„Concierge“ je Rahmen | [008](../../specs/008-push-upload-api/) |
| CI und Deploy, FTPS, Migrations-Endpunkt, prod-Freigabe | [009](../../specs/009-ci-deploy/), [010](../../specs/010-deploy-ftps/), [011](../../specs/011-prod-deploy-manuell/), [012](../../specs/012-oeffentlich-doku-deploy/) |

## Qualitätsziele

| Priorität | Ziel | Bedeutung |
| --- | --- | --- |
| 1 | Sicherheit | Öffentlich erreichbarer Dienst; ein kompromittierter Schlüssel betrifft genau einen Rahmen; keine Geheimnisse im öffentlichen Repo |
| 2 | Batterieschonung | Ein Request pro Aufwachen, unveränderte Bilder nicht erneut übertragen, Schlafdauer vom Server |
| 3 | Bildtreue | Was die Vorschau zeigt, zeigt der Rahmen; Umrechnung bitgenau deterministisch |
| 4 | Einfachheit | Läuft auf gewöhnlichem Shared Hosting, ohne Abhängigkeiten, wartbar von einer Person |
| 5 | Testbarkeit ohne Hardware | Simulator, Golden-Files, Integrationstests; nur zwei echte Rahmen |

## Stakeholder

| Rolle | Erwartung |
| --- | --- |
| Admin (Betreiber, heute genau einer) | Rahmen und Bilder mobil verwalten, keine Überraschungen auf prod |
| Rahmen (Gerät mit Firmware) | Kleine, stabile API; immer eine gültige Schlafdauer |
| Externer Dienst (z. B. Pocket Concierge) | Einfache, sichere Push-API für genau einen Rahmen |
| Mitwirkende | Nachvollziehbare Specs, Tests und Architektur; Selbsthosten ohne Vorwissen |
