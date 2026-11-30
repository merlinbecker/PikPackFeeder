# Feature Specification: Deploy per FTPS und Migrations-Endpunkt

**Feature Branch**: `010-deploy-ftps` | **Created**: 2026-11-30 | **Status**: In Umsetzung

## Ziel

Die GitHub-CI deployt ohne SSH-Schlüssel: Der Code geht per FTPS (explizites TLS, Zertifikat geprüft) auf die
all-inkl-Stage, Datenbank-Migrationen stößt der Workflow danach über einen geschützten HTTP-Endpunkt an. Vorbild ist der
Deploy von HansDither (`lftp mirror --reverse` über FTPS). Der Nutzer richtet alles ohne Vorwissen anhand einer
Schritt-für-Schritt-Anleitung ein; die erste Einrichtung des Deploy-Tokens braucht weder SSH noch Datei-Zugriff.

## User Story 1 – Upload per FTPS (P1)

Nach grüner CI auf `main` lädt der Workflow den Code per FTPS in das Verzeichnis der Stage. `config/config.php`,
`storage/` und alles, was nicht auf den Server gehört (Tests, Doku, Specs, `.git*`, Werkzeuge), wird nie hochgeladen und
nie gelöscht. Vor dem Upload prüft der Workflow, dass das FTP-Verzeichnis wirklich die Stage ist, die unter
`PPF_BASE_URL` antwortet.

**Akzeptanz**: falscher Zielordner → Abbruch vor dem ersten Löschen; ungültiges Zertifikat → Abbruch; `config.php` und
`storage/` bleiben unverändert.

## User Story 2 – Migrationen ohne SSH (P1)

Nach dem Upload ruft der Workflow `POST /internal/deploy/v1/migrate` mit dem Deploy-Token auf. Der Server spielt
ausstehende Migrationen ein und antwortet mit den angewendeten Migrationen, dem Schema-Stand und der Code-Version. Der
Workflow prüft, dass die gemeldete Code-Version dem deployten Commit entspricht.

**Akzeptanz**: ohne bzw. mit falschem Token 404 (wie eine unbekannte Seite); zweiter Aufruf wendet nichts erneut an;
paralleler Lauf → 409; Fehler ohne Details in der Antwort.

## User Story 3 – Deploy-Token in der Admin-Oberfläche (P1)

Der Admin erzeugt den Deploy-Token unter „Deploy“ in der Web-Oberfläche. Der Token wird genau einmal angezeigt; auf dem
Server liegt nur sein SHA-256-Hash. Neu erzeugen ersetzt den alten Token, Widerrufen sperrt den Endpunkt.

**Akzeptanz**: Seite funktioniert auch, wenn Migrationen noch ausstehen; Token nicht ein zweites Mal abrufbar.

## User Story 4 – Anleitung (P1)

`docs/anleitung-deploy.md` führt ohne Vorwissen durch: FTP-Benutzer im KAS, GitHub-Environments, Secrets und
Variables, Deploy-Token, erster Deploy, Prüfung, Upload-Schlüssel für den Concierge.

## Anforderungen

- **FR-001** `bin/deploy-ftps.sh dev|prod`: Upload per `lftp` über FTPS (`ftp:ssl-force`, `ftp:ssl-protect-data`,
  `ssl:verify-certificate yes`, `ssl:check-hostname yes`), Passwort nur über die Umgebung (`LFTP_PASSWORD`), nie auf der
  Kommandozeile oder in Dateien.
- **FR-002** Hochgeladen wird nur eine Positivliste: `src/`, `public/`, `templates/`, `migrations/`, `bin/*.php`,
  `config/config.example.php`, dazu die Datei `VERSION` (Commit). `--delete` gilt nur innerhalb von `src/`, `public/`,
  `templates/`, `migrations/` und `bin/`; `config/`, `storage/` und alle anderen Dateien im Stage-Ordner werden nie
  gelöscht. In `public/` sind `.well-known/`, `.user.ini` und `php.ini` zusätzlich geschützt.
- **FR-003** Vorabprüfung vor jedem Löschen: (a) Zielpfad ist `.` oder ein relativer Pfad ohne `..`; (b) im Ziel liegt
  `config/config.php` (eingerichtete Stage); (c) eine Prüfdatei mit Zufallsinhalt, per FTP in `public/` abgelegt, ist
  unter `PPF_BASE_URL` abrufbar – FTP-Verzeichnis und Stage-URL gehören also zusammen. Die Prüfdatei wird danach entfernt.
- **FR-004** `VERSION` wird als letzte Datei hochgeladen; der Migrations-Endpunkt meldet ihren Inhalt als `app_version`.
- **FR-005** `POST /internal/deploy/v1/migrate` mit `Authorization: Bearer ppd_…`: Vergleich des SHA-256-Hashs in
  konstanter Zeit; ohne gültigen Token, ohne eingerichteten Token, bei anderer Methode und bei Drosselung exakt dieselbe
  404-Antwort wie für eine unbekannte Seite.
- **FR-006** Drosselung: höchstens 5 Fehlversuche je IP in 15 Minuten (gemeinsam mit dem Admin-Login, Tabelle
  `login_attempts`), danach 404 ohne Prüfung.
- **FR-007** Migrationen laufen unter einer MariaDB-Sperre (`GET_LOCK`, Name je Datenbank); ist sie belegt, antwortet
  der Endpunkt sofort `409 {"error":"locked"}`. `bin/migrate.php` nutzt dieselbe Sperre (wartet bis 30 s).
- **FR-008** Antwort 200: `{"applied": [...], "schema_version": "<letzte Migration>", "app_version": "<commit>|null"}`;
  Fehler 500: `{"error":"migration_failed"}`, Details nur im Server-Log. JSON-Antworten mit `Cache-Control: no-store`.
- **FR-009** Admin-Seite `/deploy`: Status (eingerichtet seit, Kürzel), „Deploy-Token erzeugen“ (Einmal-Anzeige,
  `no-store`), „Widerrufen“. Speicher: `storage/deploy-token.json` (nur Hash, Kürzel, Zeitpunkt; Rechte 0600). Die Seite
  braucht nur die Tabellen aus Migration 001.
- **FR-010** Workflow `deploy.yml`: dev automatisch nach grüner CI auf `main`, prod mit Freigabe im Environment
  `production` (unverändert: Reviewer-Regel, Merge-Commit, aktueller `main`). Schritte: lftp installieren,
  `bin/deploy-ftps.sh`, `bin/deploy-migrate.sh`, Smoke-Test. Secrets `FTP_HOST`, `FTP_USER`, `FTP_PASSWORD`,
  `DEPLOY_TOKEN`; Variables `FTP_REMOTE_DIR`, `PPF_BASE_URL`, optional `FTP_PORT`. Die SSH-Secrets entfallen.
- **FR-011** Tests (PHPUnit): Endpunkt ohne Token, falscher Token, richtiger Token, Idempotenz, Sperre, Drosselung,
  andere Methode, kein Token eingerichtet; Admin-Seite (Erzeugen, Einmal-Anzeige, Widerruf); Deploy-Skript (erzeugtes
  lftp-Skript: TLS-Optionen, Positivliste, kein `config.php`, `--delete` nur in Code-Ordnern) und Workflow (keine
  SSH-Secrets, benötigte Secrets/Variables).
- **FR-012** Anleitung `docs/anleitung-deploy.md`; `docs/deploy-ci.md` verweist darauf. Keine persönlichen Werte
  (Domains, Pfade, Konten) in neuen Dokumenten, nur Platzhalter.

## Erfolgskriterien

- **SC-001** Ein Deploy nach dev läuft ohne SSH vollständig durch (Upload, Migration, Versionsabgleich, Smoke-Test).
- **SC-002** Kein Deploy löscht oder überschreibt `config/config.php` oder Dateien unter `storage/`.
- **SC-003** Der Migrations-Endpunkt ist von außen ohne Token nicht von einer unbekannten URL zu unterscheiden.
- **SC-004** Der Nutzer kommt mit der Anleitung ohne Rückfrage zum ersten erfolgreichen dev-Deploy.

## Annahmen

- **A-001** Migrations-Endpunkt statt „automatisch beim ersten Request nach Versionswechsel“ (Begründung in
  [research.md](research.md) R1).
- **A-002** Token-Speicher ist eine Datei in `storage/`, keine Tabelle: Der Endpunkt muss funktionieren, bevor
  Migrationen gelaufen sind (Henne-Ei, research.md R2). Erzeugt wird der Token in der Admin-Oberfläche; kein Bearbeiten
  von `config.php` nötig.
- **A-003** Je Stage ein eigener FTP-Benutzer, im KAS auf den Stage-Ordner beschränkt (empfohlen); dann ist
  `FTP_REMOTE_DIR` = `.`. Ein FTP-Benutzer mit weiterem Zugriff funktioniert mit relativem Pfad ebenso.
- **A-004** Server-Adresse für FTPS ist der all-inkl-Servername (`<kas-konto>.kasserver.com`), damit das Zertifikat
  zum Hostnamen passt; Port 21 mit explizitem TLS.
- **A-005** Die Stages sind bereits eingerichtet (`config/config.php` vorhanden, Admin angelegt); ein Erst-Setup einer
  leeren Stage bleibt manuell (README).
- **A-006** `bin/deploy.sh` (rsync/SSH) bleibt als lokaler Weg unverändert erhalten; die CI nutzt nur noch FTPS.
- **A-007** Der Upload ist nicht atomar über alle Dateien; jede Datei wird über eine temporäre Datei ersetzt
  (`xfer:use-temp-file`). Der Zwischenzustand dauert Sekunden bis wenige Minuten (wie bisher bei rsync).
- **A-008** Ältere Reste früherer rsync-Deploys außerhalb der Code-Ordner (z. B. `tests/` auf dev) bleiben liegen; sie
  liegen außerhalb des Webroots.
