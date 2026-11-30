# Research: Deploy per FTPS und Migrations-Endpunkt

## R1 – Migrationen ohne SSH: Endpunkt oder automatisch beim ersten Request?

**Entscheidung**: geschützter Endpunkt `POST /internal/deploy/v1/migrate`, vom Workflow nach dem Upload aufgerufen.

**Alternative „automatisch beim ersten Request nach Versionswechsel“** (Front-Controller vergleicht `VERSION` mit dem
zuletzt migrierten Stand und migriert bei Abweichung):

- Der Upload per FTP dauert und ist nicht atomar. Ein Request mitten im Upload sähe eine neue `VERSION` bzw. neue
  Migrationsdateien, aber noch alten Code – oder umgekehrt – und würde in einem halbfertigen Zustand migrieren.
- Die Migration liefe im Request eines Rahmens oder Besuchers. Rahmen haben kurze Timeouts; ein Fehler träfe Endnutzer
  statt den Deploy.
- Der Workflow bekäme kein Ergebnis: Deploy grün, Migration womöglich gescheitert. Mit dem Endpunkt schlägt der Lauf rot
  fehl und zeigt, was angewendet wurde.
- Jeder Request bräuchte eine zusätzliche Versionsprüfung (Datei + DB), auch wenn nie etwas zu tun ist.

**Vorteile des Endpunkts**: Migration genau einmal, zum richtigen Zeitpunkt (nach dem letzten Datei-Upload), Ergebnis
im Workflow sichtbar, `app_version` belegt gleichzeitig, dass der Upload unter der Stage-URL angekommen ist.
**Risiko** ist ein zusätzlicher öffentlicher Pfad; Gegenmaßnahmen: 256-Bit-Token, Hash-Vergleich in konstanter Zeit,
Drosselung, 404 statt 401 (nicht von einer unbekannten URL unterscheidbar), keine Fehlerdetails, keine Parameter.

## R2 – Wo liegt der Token-Hash? (Henne-Ei)

Optionen:

1. **Hash in `config/config.php`** – der Nutzer müsste `config.php` per KAS-Dateimanager bzw. FTP herunterladen,
   bearbeiten und wieder hochladen und dabei einen SHA-256-Hash selbst berechnen. Fehleranfällig; ein Tippfehler im
   PHP-Array legt die ganze Stage lahm.
2. **Tabelle per Migration 007 + Bootstrap** – Henne-Ei: Die Tabelle entsteht erst durch eine Migration, die der
   Endpunkt anstoßen soll. Bräuchte einen Sonderweg für den ersten Lauf (z. B. Token ohne Prüfung annehmen, solange die
   Tabelle fehlt) – genau die Lücke, die man nicht will.
3. **Datei `storage/deploy-token.json`, erzeugt in der Admin-Oberfläche** – `storage/` liegt außerhalb des Webroots,
   wird vom Deploy nie angefasst und existiert auf jeder Stage. Die Admin-Seite braucht nur Login (Tabellen aus
   Migration 001), funktioniert also auch, wenn neuere Migrationen noch ausstehen.

**Entscheidung**: Option 3. Ablauf beim ersten Mal: Workflow lädt den Code hoch → Migrationsaufruf scheitert mit 404,
weil noch kein Token eingerichtet ist (der Workflow erklärt den nächsten Schritt) → Nutzer meldet sich an, erzeugt unter
„Deploy“ den Token, trägt ihn als Secret `DEPLOY_TOKEN` ein → „Re-run failed jobs“. Kein Datei-Zugriff, kein SSH, keine
Ausnahme im Endpunkt.

Auch die Drosselung darf keine neue Tabelle brauchen: Fehlversuche zählen in `login_attempts` (Migration 001), gemeinsam
mit dem Admin-Login. Das ist bewusst: Wer den Deploy-Token rät, soll auch beim Login gebremst werden.

Format des Tokens wie die Upload-Schlüssel: `ppd_` + 32 Zufallsbytes Base64url (256 Bit); gespeichert wird SHA-256 (hex).
Ein langsamer Hash ist bei 256 Bit Zufall unnötig.

## R3 – Sperre gegen parallele Läufe

`GET_LOCK('ppf_migrate:' || DATABASE(), timeout)` ist an die Verbindung gebunden und wird bei Verbindungsabbruch
automatisch frei – keine verwaisten Sperrdateien nach einem Abbruch. Der Name enthält den Datenbanknamen, weil
`GET_LOCK` serverweit gilt (geteilter MariaDB-Server, Stages und Test-DB). Der Endpunkt wartet nicht (Timeout 0, Antwort
409, der Workflow wiederholt), `bin/migrate.php` wartet bis 30 s.

## R4 – Upload: was, wohin, was darf gelöscht werden

Das bisherige rsync lud alles außer `.git/`, `.github/`, `.claude/`, `.specify/`, `specs/`, `config/config.php`,
`config/config.ci.php`, `storage/`, `tools/`, `index.htm`, `.sim-state/`, `docs/` (auf prod zusätzlich `tests/`,
`phpunit.xml`, Test-/Simulator-Skripte, `README.md`) – mit `--delete` auf den ganzen Stage-Ordner.

Ohne SSH laufen auf dem Server keine Tests und keine Shell-Skripte mehr. Daher eine **Positivliste** statt Ausschlüssen:
`src/`, `public/`, `templates/`, `migrations/`, `bin/*.php` (CLI-Werkzeuge wie `create-admin.php`, falls später doch
SSH), `config/config.example.php`, `VERSION`. Die Positivliste wird lokal in ein temporäres Verzeichnis kopiert und
ordnerweise gespiegelt. `--delete` wirkt nur innerhalb der gespiegelten Code-Ordner; `config/`, `storage/` und der
Stage-Ordner selbst werden nie gespiegelt, also nie aufgeräumt. In `public/` sind `.well-known/` (Zertifikate),
`.user.ini` und `php.ini` (PHP-Einstellungen im KAS) vom Spiegeln ausgenommen und damit auch vor dem Löschen geschützt.

## R5 – Passt das FTP-Verzeichnis zur Stage?

Das bisherige `deploy.sh` prüfte nur das Format des Pfads (relativ, ohne `..`). Bei einem auf den Stage-Ordner
beschränkten FTP-Benutzer ist der Pfad `.` – das Format sagt dann nichts. Deshalb:

1. Format: `.` oder relativ ohne `.`/`..`-Segmente.
2. `config/config.php` muss im Ziel liegen (also eine eingerichtete Stage, nicht der leere Account-Root).
3. Prüfdatei `public/ppf-deploy-check-<zufall>.txt` mit Zufallsinhalt hochladen, per HTTPS unter `PPF_BASE_URL` abrufen
   und vergleichen. Nur wenn der Inhalt stimmt, gehört das FTP-Verzeichnis zur Stage-URL des Environments. Danach wird
   die Datei gelöscht.
4. Nach dem Upload bestätigt `app_version` aus dem Migrations-Endpunkt den Commit.

## R6 – FTPS mit lftp

Wie HansDither: `set ftp:ssl-force true`, `set ftp:ssl-protect-data true`, `set ssl:verify-certificate yes`; zusätzlich
`ssl:check-hostname yes`, `ftp:ssl-auth TLS`, Passiv-Modus, Timeouts, `xfer:use-temp-file yes` (jede Datei wird erst
vollständig hochgeladen und dann umbenannt). Passwort über `open --env-password` aus `LFTP_PASSWORD` – nicht in
Prozessliste, Skript oder Log. Das Zertifikat von all-inkl lautet auf den Servernamen (`*.kasserver.com`), daher muss
`FTP_HOST` dieser Servername sein, nicht die eigene Domain.

## R7 – `bin/deploy.sh` (SSH) behalten oder umbauen?

**Entscheidung**: behalten. Lokal mit SSH-Alias ist rsync schneller und `--migrate` läuft direkt per PHP-CLI.
`bin/deploy-ftps.sh` funktioniert ebenso lokal (gleiche Umgebungsvariablen wie in der CI). Die CI nutzt nur FTPS.

## R8 – KAS-Bezeichnungen (Quellen)

Die genauen Beschriftungen der KAS-Oberfläche sind öffentlich nur teilweise dokumentiert:

- all-inkl, FileZilla-Anleitung: FTP-Zugangsdaten stehen im KAS (technische Verwaltung) unter **FTP**; Server und
  Benutzer nach dem Muster `<Ihr-Login>`.
  https://all-inkl.com/wichtig/anleitungen/programme/ftp/filezilla-version-3/verbinden-und-dateien-hochladen_27.html
- wp-ninjas.de: KAS → **FTP** → oben rechts **„Neuen FTP-Nutzer anlegen“**, Felder **Beschreibung**, **Pfad** (leer oder
  `/` = alle Ordner), **Passwort**, **Zugriffsberechtigung** und **Virenschutz** unverändert lassen, **Speichern**.
  https://wp-ninjas.de/wordpress-ftp-zugang-einrichten/
- webhosting.de: Pfad auf das Zielverzeichnis der Website setzen, Benutzername wird automatisch vergeben, FTPS
  explizit über Port 21. https://webhosting.de/en/all-incl-ftp-access-setup-instructions-data-management/

Die Anleitung nennt diese Bezeichnungen und weist darauf hin, dass sie im aktuellen KAS leicht abweichen können.
