# 12. Glossar

> Teil der [Architektur nach arc42](README.md).

| Begriff | Bedeutung |
| --- | --- |
| Ankerfarben | Die vier logischen Farben der Umrechnung: Schwarz, Weiß, Gelb, Rot |
| Atkinson-Dithering | Fehlerverteilung auf Nachbarpixel (6/8 des Fehlers), wirkt auf E-Ink kontrastreich |
| BWRY | Schwarz, Weiß, Rot, Gelb: die Farben des Panels |
| Concierge (Modus) | Rahmenmodus `push`: der Rahmen zeigt nur das zuletzt per Push-API gelieferte Live-Bild |
| Bilder (Modus) | Rahmenmodus `images`: der Rahmen zeigt seine Playlist (Standard) |
| Deploy-Token `ppd_…` | Schlüssel, mit dem GitHub Actions Migrationen auf einer Stage anstößt |
| dev / prod | Die beiden Stages bei all-inkl: Test und Live-Betrieb |
| ETag | SHA-256 des Panel-Frames; der Rahmen sendet ihn als `If-None-Match` zurück |
| Externe Quelle | Optionaler Dienst je Rahmen, bei dem der Feeder beim Kontakt das aktuelle Bild abholt (Spec 014, Vertrag picpak-pull v1) |
| Feeder-Modus | Betriebsart der Firmware, wenn ein Geräteschlüssel gesetzt ist: Bild vom Server holen statt Berry-Rendering |
| Frame (Panel-Frame) | 30 000 Byte im Panel-Format: 400×300, 2 Bit je Pixel, Zeilen gespiegelt |
| FTPS | FTP mit explizitem TLS; Deploy-Weg zu all-inkl |
| Geräteschlüssel `ppk_…` | Schlüssel eines Rahmens für die Geräte-API |
| Live-Bildplatz | Der eine Bildplatz je Rahmen, den die Push-API und die externe Quelle überschreiben |
| NVS | Non-Volatile Storage des ESP32; dort liegen URL, Schlüssel und ETag |
| open-picpak | Freie Firmware (MPL-2.0) für PicPak-Rahmen; Basis des Firmware-Forks |
| PicPak | E-Ink-Bilderrahmen 4,2″ mit ESP32-C3 |
| Pool | Gemeinsame Sammlung von Kacheln im Pixel-Editor |
| Required Reviewer | Schutzregel eines GitHub-Environments: ein Job startet erst nach „Approve“ |
| Spec Kit | Arbeitsweise mit Spezifikation, Plan und Tasks je Feature (`specs/`, `.specify/`) |
| Upload-Schlüssel `ppu_…` | Schlüssel eines externen Dienstes für die Push-API, gilt für genau einen Rahmen |
| `X-Next-Wake-Seconds` | Antwort-Header: Sekunden bis zur nächsten Meldung (60 … 86 400) |
