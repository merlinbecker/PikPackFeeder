# 8. Querschnittliche Konzepte

> Teil der [Architektur nach arc42](README.md).

## Authentisierung und Schlüssel

| Zugang | Wer | Verfahren | Gespeichert |
| --- | --- | --- | --- |
| Admin-Session | Admin im Browser | Benutzername und Passwort (mindestens 12 Zeichen), Session-Cookie `ppf_session` mit `Secure`, `HttpOnly`, `SameSite=Lax`, neue Session-ID nach Login, Idle-Timeout 60 min | Argon2id-Hash (`password_hash`) |
| Geräteschlüssel `ppk_…` | Rahmen | `Authorization: Bearer`, nie in der URL | SHA-256 (hex), Hinweis aus den ersten 8 Zeichen |
| Upload-Schlüssel `ppu_…` | Externer Dienst, genau ein Rahmen | `Authorization: Bearer` | SHA-256 (hex), letzte Nutzung |
| Deploy-Token `ppd_…` | GitHub Actions, genau eine Stage | `Authorization: Bearer` am Migrations-Endpunkt | SHA-256 (hex) in `storage/deploy-token.json` |
| Schlüssel einer externen Quelle (ausgehend, Spec 014) | Feeder gegenüber der Quelle, genau ein Rahmen | `Authorization: Bearer` beim Abruf | verschlüsselt (libsodium secretbox, Schlüssel aus `pull_secret` in `config.php`), Hinweis aus den letzten 4 Zeichen |

Alle Schlüssel sind 32 Zufallsbytes (256 Bit), Base64url, mit Präfix je Zweck; ein Schlüssel wird an keinem anderen
Eingang akzeptiert. Weil sie zufällig sind, genügt ein schneller Hash mit Lookup über einen Unique-Index; der Vergleich
läuft mit `hash_equals`. Klartext wird genau einmal angezeigt (Seite mit `Cache-Control: no-store`). Neu erzeugen
ersetzt, Widerrufen sperrt sofort.

Der Schlüssel einer externen Quelle ist der einzige, den der Feeder im Klartext braucht, weil er ihn selbst sendet.
Er liegt darum verschlüsselt in der Datenbank; ein Datenbankabzug allein verrät ihn nicht. Er wird nach dem Speichern
nie wieder angezeigt und nie geloggt. Wer `pull_secret` ändert, muss die Schlüssel der Quellen neu eintragen.

**Einheitliche Fehler:** Die Geräte-API antwortet für unbekannte, widerrufene oder gelöschte Schlüssel gleich (401).
Die Push-API unterscheidet nicht, ob eine fremde Rahmen-ID existiert (404). Der Migrations-Endpunkt antwortet ohne
gültigen Token wie eine unbekannte Seite (404, auch für andere Methoden).

## CSRF und Web-Härtung

- CSRF-Token in der Session, Pflichtfeld `_csrf` in jedem POST der Oberfläche; JSON-Requests des Editors senden es
  im Header `X-CSRF-Token`.
- Security-Header: CSP `default-src 'self'` ohne Inline-Skripte und -Styles, `frame-ancestors 'none'`,
  `X-Content-Type-Options: nosniff`, HSTS; `.htaccess` erzwingt HTTPS und sperrt versteckte Dateien.
- Uploads werden nach Inhalt geprüft (Typ, Größe, Pixelzahl), nie direkt ausgeliefert; alle Dateien liegen außerhalb
  des Webroots unter zufälligen IDs.

## Drosselung (Throttle)

| Eingang | Tabelle | Regel |
| --- | --- | --- |
| Admin-Login und Migrations-Endpunkt | `login_attempts` | 5 Fehlversuche je IP in 15 min → 15 min gesperrt |
| Geräte-API | `device_auth_failures` | wie oben, Antwort 429 mit `X-Next-Wake-Seconds: 3600` |
| Push-API | `push_auth_failures` | wie oben, zusätzlich höchstens ein erfolgreicher Upload je Schlüssel und Minute |

## Ausgehende Abrufe (externe Quelle, Spec 014)

- Nur beim Kontakt eines Rahmens im Modus „Concierge“ mit eingetragener Quelle, höchstens einmal je Kontakt, synchron.
- curl mit `https` als einzigem Protokoll, Zertifikatsprüfung, keine Weiterleitungen, Verbindungsaufbau 2 s, gesamt
  4 s, Körper höchstens 2 MB (Abbruch beim Überschreiten).
- Ein Bild durchläuft dieselbe Prüfung wie bei der Push-API (`dither=none`) und landet über `LiveSlot` im selben
  Live-Bildplatz. Jeder Fehler – auch eine Ausnahme – führt zum bisherigen Verhalten, nie zu einer Fehlerantwort an
  den Rahmen.
- Wartezeit nach Fehlern: 429 → `Retry-After` (60 s … 24 h), sonst 60 s. Log: Rahmen, Status, ETag-Anfang.

## Bildaufbereitung: 4 Farben, Dithering, Packen

1. **Dekodieren** mit GD (PNG, JPEG, …), EXIF-Drehung, Alpha auf Weiß, Grenzen 20 MB und 40 Megapixel.
2. **Zuschnitt** auf 4:3 (Ausschnitt aus dem Browser oder „Füllen, mittig“), Ränder weiß, Skalierung auf genau
   400×300. Die Push-API skaliert nicht, sie verlangt 400×300.
3. **Farbreduktion** in reinem PHP mit Ganzzahlen: Ankerfarben Schwarz (0,0,0), Weiß (255,255,255), Gelb (255,255,0),
   Rot (255,0,0); nächste Farbe nach BT.601-gewichtetem Abstand (299·ΔR² + 587·ΔG² + 114·ΔB²), Gleichstand → niedrigster
   Code. Optional **Atkinson-Dithering** mit ungeklemmtem Fehler, wie die Hersteller-App (nach der
   open-picpak-Dokumentation).
4. **Packen** in das Panel-Format: 2 Bit je Pixel, 4 Pixel je Byte, linkes Pixel in Bits 7–6, Zeilen gespiegelt
   (Byte-Zeile 0 = Bildzeile 299), genau 30 000 Byte. ETag = SHA-256 des Frames.
5. **Vorschau** in den gemessenen Panel-Farben (#121412, #CDCEC6, #CAAE3E, #A43F37), gleiche Codes wie der Frame.

Stufe 3 und 4 sind bitgenau deterministisch (Golden-Files). Stufe 1 und 2 hängen von der GD-Version ab; deshalb wird
der fertige Frame gespeichert und nur bei geänderten Einstellungen neu berechnet (`bin/reconvert.php`).

## Zeit und Zeitplan

- Uhr als Schnittstelle (`Clock`, `SystemClock`, `FixedClock`); in Tests und auf dev per Simulator verschiebbar.
- Schlafdauer: aktive Pause vor Wochenplan, Ergebnis immer auf 60 s … 86 400 s begrenzt.
- Bildwechsel beim Abruf, wenn das Intervall abgelaufen ist; kein Cron.

## Logging und Fehler

Debug-Ausgaben nur in Logdateien unter `storage/logs/`, nie in HTTP-Antworten. Fehlerantworten sind knapp
(`{"error":"…"}`). Auf prod ist Debug aus. Ein Fehler beim Schreiben des Meldungsverlaufs verhindert die Antwort an den
Rahmen nicht.

## Migrationen

Nummerierte SQL-Dateien in `migrations/`, nur vorwärts. Ausgeführt per CLI (`bin/migrate.php`) oder über den
Migrations-Endpunkt; beide nutzen dieselbe Sperre gegen parallele Läufe.

## Konfiguration und Geheimnisse

`config/config.php` (Datenbank, Stage, Debug, `pull_secret`) liegt nur auf dem Server und ist in `.gitignore`; Vorlage
`config/config.example.php`. Deploy-Zugangsdaten nur als GitHub-Secrets je Environment. Das Repository ist öffentlich:
Vor jedem Push wird geprüft, dass keine Schlüssel, Passwörter oder Konfigurationsinhalte im Diff stehen.

## Dokumentation und Diagramme

arc42 unter `docs/arc42/`, ein Kapitel je Datei, im selben Pull Request wie die Änderung aktualisiert. Diagramme stehen
als ```` ```plantuml ````-Blöcke im Markdown und nutzen die lokale Kopie von C4-PlantUML und den gemeinsamen Stil in
`tools/plantuml/` (übernommen aus Pocket Concierge). `tools/plantuml/pumldoc.py check` rendert jeden Block mit einer
lokalen `plantuml.jar` (MIT-Variante, Version und SHA-256 in `plantuml.lock`, Sicherheitsprofil ALLOWLIST), prüft das
Format DIN A4 hochkant (höchstens 800 × 1200 px) und meldet Mermaid als Fehler; die CI „Docs“ führt das bei jeder
Änderung an Markdown aus. `tools/` gehört nicht zur Upload-Liste des Deploys.
