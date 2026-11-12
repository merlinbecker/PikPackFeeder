# Research: Rahmen-Verwaltung und Bildauslieferung

Ergebnisse der Phase 0. Format je Thema: Entscheidung / Begründung / Verworfene Alternativen.

## R1 – Hosting & Laufzeit

- **Entscheidung**: Shared Hosting bei all-inkl.com, PHP 8.2+ (im KAS pro Domain wählbar),
  MySQL/MariaDB (InnoDB, `utf8mb4`), Apache mit `.htaccess`. Keine dauerhaft laufenden Prozesse.
- **Begründung**: Vorgabe des Nutzers; vorhandener Vertrag; HTTPS per Let's Encrypt im KAS.
- **Konsequenzen**: Alles muss im Request-/Response-Zyklus passieren. Bildwechsel und Zeitplan
  werden **beim Abruf des Rahmens berechnet** (lazy), nicht per Hintergrundjob. Cron wird nicht
  benötigt (optional später für Aufräumarbeiten).
- **Verworfen**: VPS/Docker, PaaS (Nutzerwunsch), Node/Go/Python (auf all-inkl nicht lauffähig).

## R2 – Framework & Abhängigkeiten

- **Entscheidung**: Kein Framework, **keine Abhängigkeiten, kein Composer**. Eigener
  Mini-Router (~100 Zeilen), eigener PSR-4-Autoloader, PDO für die Datenbank, PHP-Templates mit
  konsequentem Escaping. PHPUnit nur als `phpunit.phar` für Tests auf dem Server (siehe R11).
- **Begründung**: Constitution IV (YAGNI); Deployment per rsync ohne Build-Schritt; kleine Angriffsfläche; nur ~10 Seiten/Endpunkte.
- **Verworfen**: Laravel/Symfony (zu groß für Shared Hosting und den Umfang), Slim (sinnvoll, aber
  für diesen Umfang verzichtbar – kann bei Bedarf später nachgerüstet werden).

## R3 – `Authorization`-Header auf Apache/FastCGI

- **Problem**: Bei PHP als CGI/FastCGI (bei all-inkl üblich) entfernt Apache den
  `Authorization`-Header oft, bevor PHP ihn sieht.
- **Entscheidung**: In `public/.htaccess`:
  `CGIPassAuth On` und zusätzlich als Fallback
  `RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]`.
  Der Code liest `$_SERVER['HTTP_AUTHORIZATION']` bzw. `REDIRECT_HTTP_AUTHORIZATION`.
  Ein Smoke-Test im Quickstart prüft das auf dem echten Hosting.
- **Verworfen**: Key in der URL (landet in Access-Logs; Constitution II verbietet es).

## R4 – Geräte-Key

- **Entscheidung**: 32 Byte aus `random_bytes()`, Base64url, Präfix `ppk_` (≈ 47 Zeichen).
  Gespeichert wird `SHA-256(key)` (hex) mit Unique-Index; Vergleich über Lookup + `hash_equals`.
  Zusätzlich die ersten 8 Zeichen als „Key-Hinweis" zur Anzeige.
- **Begründung**: Bei 256 Bit Zufall ist ein schneller Hash sicher (kein Wörterbuch-Angriff
  möglich) und erlaubt Lookup ohne Durchprobieren aller Rahmen. Argon2/bcrypt ist für
  menschliche Passwörter nötig, nicht für Zufallsschlüssel.
- **Verworfen**: bcrypt pro Rahmen (zwingt zu Lookup über Key-ID + langsamer pro Abruf),
  ECDSA/HOTP von open-picpak (siehe Constitution II, Begründung).

## R5 – Admin-Login & Web-Sicherheit

- **Entscheidung**: `password_hash()` mit `PASSWORD_ARGON2ID`, falls verfügbar, sonst
  `PASSWORD_DEFAULT` (bcrypt). PHP-Session mit Cookie `Secure; HttpOnly; SameSite=Lax`,
  Session-ID-Wechsel nach Login, Idle-Timeout 60 min. CSRF-Token für alle POST-Formulare.
  Login-Drosselung: Tabelle `login_attempts` (IP + Zeit), nach 5 Fehlversuchen in 15 min →
  15 min Sperre. Security-Header (CSP ohne Inline-Skripte, `X-Frame-Options: DENY`, HSTS).
  Admin wird per CLI-/Installationsskript angelegt (kein öffentliches Registrieren).
- **Verworfen**: HTTP Basic Auth (kein Logout, kein CSRF-Schutz bei Formularen nötig, aber
  schlechte UX), OAuth (Overkill für einen Nutzer).

## R6 – Bildpipeline & Determinismus

- **Entscheidung**: Zweistufig.
  1. **Dekodieren & Vorverkleinern mit GD**: `imagecreatefromstring`, EXIF-Orientierung
     (`exif_read_data`, falls die Extension fehlt: ohne Drehung + Hinweis), Alpha auf Weiß
     legen, Zuschnitt/Einpassen auf 4:3, mit `imagecopyresampled` auf **genau 400×300 RGB**.
  2. **Eigene Quantisierung in reinem PHP mit Ganzzahl-Arithmetik**, angeglichen an die
     Hersteller-App (open-picpak `documentation/image-pipeline.md`, Pipeline-Version 2):
     Nächste-Farbe per **BT.601-gewichtetem** quadratischem RGB-Abstand
     (299·ΔR² + 587·ΔG² + 114·ΔB², Gleichstand → niedrigster Code), Atkinson-Dithering mit
     **ungeklemmtem** Fehler. Logische Palette für die Umrechnung:
     0 = Schwarz (0,0,0), 1 = Weiß (255,255,255), 2 = Gelb (255,255,0), 3 = Rot (255,0,0).
     Vorschau in den **gemessenen Panel-Farben** (`device.md` §4.3): #121412, #CDCEC6, #CAAE3E,
     #A43F37 – gleiche Codes wie der Frame, nur realistischer dargestellt.
- **Determinismus**: Stufe 2 ist bitgenau deterministisch und wird mit Golden-Files getestet
  (Eingabe: festes 400×300-RGB-Fixture). Stufe 1 hängt von der GD-Version ab; deshalb wird das
  Ergebnis von Stufe 1 **nicht** neu berechnet, sondern die fertige Panel-Version gespeichert.
  Neu-Konvertierung passiert nur bei geänderten Einstellungen.
- **Leistung**: 120 000 Pixel in PHP-Schleifen ≈ 0,1–0,3 s. Großes Original (z. B. 4000×3000)
  benötigt in GD ≈ 4 Byte/Pixel → ~48 MB; Limit daher 20 MB Datei **und** 40 Megapixel,
  `memory_limit` ≥ 256 MB (per `.user.ini` bzw. KAS einstellbar).
- **Verworfen**: Imagick (nicht garantiert vorhanden), Floyd-Steinberg (bei 4 harten Farben
  stärkeres „Bluten"; Atkinson wirkt auf E-Ink kontrastreicher – kann später als Option kommen),
  `imagetruecolortopalette` (nicht deterministisch über Versionen, keine Kontrolle über Palette).

## R7 – Panel-Frame-Format (aus open-picpak übernommen)

- **Entscheidung**: 30 000 Byte; 2 Bit pro Pixel, 4 Pixel pro Byte, **MSB zuerst** (linkes Pixel
  in Bits 7–6); Zeilen **vertikal gespiegelt** (Ausgabezeile y = Quellzeile 299−y), Codes wie R6.
  Quelle: `open-picpak/backend/internal/bwry/pack.go`, `firmware/main/fb.c`.
- **Begründung**: Der Rahmen schreibt den Puffer ohne Umrechnung ins Display (Constitution II/III).
- **Risiko**: Muss mit dem ersten echten Rahmen verifiziert werden (Testbild mit Eck-Markierungen
  und allen 4 Farben im Quickstart).

## R8 – Geräteprotokoll & Firmware-Abhängigkeit

- **Entscheidung**: Ein Endpunkt `GET /api/device/v1/frame` (siehe `contracts/device-api.md`).
  Antworten: `200` + 30 000 Byte + `ETag`; `304` wenn `If-None-Match` passt; immer
  `X-Next-Wake-Seconds`. Telemetrie per Request-Header (`X-Battery-mV`, `X-Firmware-Version`).
- **Firmware**: Die vorhandene Funktion `net_http_fetch_frame` liest `X-Next-Wake-Seconds` bereits
  und prüft „HTTP 200 und genau 30 000 Byte". Nötige Anpassung (eigenes Arbeitspaket, nicht Teil
  dieser Spec): `Authorization`- und Telemetrie-Header senden, ETag in NVS merken und als
  `If-None-Match` senden, `304` als „nichts zu tun" behandeln, Key per USB-Konsole setzbar.
- **Verworfen**: open-picpak-C2 mit Berry-Skripten (siehe Constitution II).

## R9 – Bildwechsel & Zeitplan ohne Hintergrundprozess

- **Entscheidung**: Beim Abruf wird geprüft: `jetzt − letzter_wechsel ≥ wechselintervall` oder
  „manuell weiter" angefordert → Position vorrücken. Ist das aktuelle Bild aus der Playlist
  entfernt/gelöscht → nächstes gültiges Bild. Nächste Meldezeit:
  `kandidat = jetzt + meldeintervall`; liegt `kandidat` außerhalb aller Zeitfenster → Beginn des
  nächsten Fensters; Ergebnis auf 60 s … 86 400 s begrenzt. Berechnung in der Zeitzone des
  Rahmens mit `DateTimeImmutable` (Sommerzeit korrekt). Überfällig = keine Meldung seit
  `erwartete_nächste_meldung + max(10 min, 2 × meldeintervall)`.
- **Verworfen**: Cronjob zum Vorrücken (unnötig, da der Rahmen ohnehin nur beim Abruf etwas sieht).

## R10 – Speicherung der Dateien

- **Entscheidung**: Originale, Panel-Frames (`.bin`) und Vorschau-PNGs als Dateien in
  `storage/` **außerhalb des Webroots** (all-inkl erlaubt Verzeichnisse oberhalb des
  Document-Roots). Dateinamen = zufällige IDs, nie Original-Dateinamen. Vorschauen werden über
  einen PHP-Endpunkt mit Login-Prüfung ausgeliefert. Metadaten in MySQL.
- **Verworfen**: BLOBs in MySQL (Backups/Größe bei Originalen), Dateien im Webroot (direkt abrufbar).

## R11 – Entwicklung & Tests direkt auf all-inkl (keine lokale Dev-Umgebung)

- **Entscheidung**: Es wird **keine lokale PHP-/DB-Umgebung** gebaut. Zwei Stages auf all-inkl
  (PHP 8.5):
  - **dev**: `https://picpack-dev.meconbe.de` – eigene Datenbank, Debug-Logging an.
  - **prod**: `https://picpack.meconbe.de` – eigene Datenbank, Debug aus.
  Code wird lokal geschrieben und per `rsync` über SSH auf dev übertragen; Migrationen und
  PHPUnit (`phpunit.phar`, kein Composer auf dem Server nötig) laufen per SSH auf dem Server
  gegen eine separate **Test-Datenbank** bzw. ein Test-Präfix. Der Geräte-Simulator ist ein
  lokales `curl`-Skript (`bin/simulate-device.sh`) gegen die dev-Stage.
- **Debugging**: Debug-Ausgaben gehen **in Logdateien** (`storage/logs/app-YYYY-MM-DD.log`,
  außerhalb des Webroots), die per SSH gelesen werden – nie in HTTP-Antworten, da auch dev
  öffentlich erreichbar ist. Zusätzlich PHP-Fehlerlog der Stage.
- **Kein Verzeichnisschutz (HTTP Basic Auth) auf dev**, weil der `Authorization`-Header für den
  Geräte-Key gebraucht wird; dev ist durch den Admin-Login und fehlende Debug-Ausgaben geschützt.
- **Autoload ohne Composer**: eigener PSR-4-Autoloader (wenige Zeilen), damit weder lokal noch auf
  dem Server Composer nötig ist. PHPUnit als `phpunit.phar` im Ordner `tools/` (gitignored,
  auf dem Server per Skript heruntergeladen).
- **Verworfen**: lokale distrobox/podman-Umgebung (Nutzerwunsch), Tests über eine Web-Seite
  (unnötig, da SSH vorhanden; wäre Angriffsfläche).

## R12 – Datenbank-Migrationen & Deployment

- **Entscheidung**: Nummerierte SQL-Dateien in `migrations/`, ausgeführt per SSH mit
  `php bin/migrate.php`. Deployment per `bin/deploy.sh <dev|prod>` (rsync über SSH, schließt
  `config/config.php`, `storage/`, `.git` aus). Pro Stage liegt das Projekt in
  `/<subdomain>/`, der Document-Root der Subdomain zeigt im KAS auf `/<subdomain>/public/`
  – damit ist alles außer `public/` nicht per URL erreichbar. `config.php` (DB-Zugang, Secrets) liegt nur auf dem
  Server und ist in `.gitignore`.
