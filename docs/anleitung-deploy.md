# Anleitung: Deploy über GitHub einrichten (FTPS)

Diese Anleitung richtet den automatischen Deploy von PicPakFeeder auf die beiden Stages bei all-inkl ein:

- **dev** (`https://<dev-domain>`) wird nach jedem Merge auf `main` automatisch aktualisiert.
- **prod** (`https://<prod-domain>`) wird danach automatisch vorbereitet, aber erst aktualisiert, wenn du in GitHub
  **„Approve“** klickst (Required Reviewer im Environment `production`). Alternativ startest du prod selbst per
  „Run workflow“ mit Bestätigung; auch dann wartet der Lauf auf deine Freigabe.

Du brauchst dafür kein SSH und keinen Schlüssel. GitHub lädt den Code per **FTPS** (verschlüsseltes FTP) hoch und stößt
danach die Datenbank-Migrationen über eine geschützte Adresse auf dem Server an. Alles in spitzen Klammern
(`<…>`) ist ein Platzhalter für deine eigenen Werte. Echte Passwörter oder Tokens gehören nie in Dateien, Chats oder
E-Mails, nur in die GitHub-Secrets.

Technische Details: [`specs/010-deploy-ftps/`](../specs/010-deploy-ftps/) und
[`specs/011-prod-deploy-manuell/`](../specs/011-prod-deploy-manuell/) sowie
[`specs/012-oeffentlich-doku-deploy/`](../specs/012-oeffentlich-doku-deploy/), Überblick über die Workflows:
[`docs/deploy-ci.md`](deploy-ci.md).

**Voraussetzung:** Beide Stages laufen schon, das heißt, auf dem Server liegt je Stage eine `config/config.php` und du
kannst dich in der Web-Oberfläche anmelden. Der Deploy legt keine neue Stage an und verändert `config/config.php` und
den Ordner `storage/` nie.

---

## Schritt 1: FTP-Benutzer bei all-inkl anlegen (einmal je Stage)

Empfohlen ist **ein eigener FTP-Benutzer pro Stage**, der nur den Ordner dieser Stage sieht. Falls der Zugang einmal
in falsche Hände gerät oder der Workflow einen Fehler hat, ist dann höchstens diese eine Stage betroffen.

1. Öffne <https://kas.all-inkl.com> und melde dich mit deinen KAS-Zugangsdaten (`<kas-konto>`) an.
2. Klicke links im Menü auf **FTP**. Du siehst die Liste der vorhandenen FTP-Benutzer.
3. Klicke oben rechts auf **Neuen FTP-Nutzer anlegen**.
4. Fülle das Formular aus:
   - **Beschreibung** (manchmal „Kommentar“): z. B. `PicPakFeeder dev – GitHub Deploy`.
   - **Pfad**: der Ordner der Stage, also das Verzeichnis, in dem `config/`, `public/` und `src/` liegen
     (`<ftp-verzeichnis-dev>`). Über das Ordnersymbol neben dem Feld kannst du ihn auswählen.
     **Nicht** leer lassen und **nicht** `/` eintragen, sonst sieht der Benutzer alle Ordner.
   - **Passwort**: ein langes Zufallspasswort (z. B. aus deinem Passwortmanager, mindestens 20 Zeichen).
     Speichere es im Passwortmanager; du brauchst es gleich in Schritt 3.
   - **Zugriffsberechtigung** und **Virenschutz**: unverändert lassen (Lesen und Schreiben wird gebraucht).
5. Klicke auf **Speichern**. Der **Benutzername** wird automatisch vergeben (z. B. `f0…`) und steht danach in der
   FTP-Liste. Notiere ihn als `<ftp-benutzer-dev>`.
6. Wiederhole 3. bis 5. für prod mit dem prod-Ordner (`<ftp-verzeichnis-prod>`) → `<ftp-benutzer-prod>`.

**Servername (FTP-Host):** Er lautet `<kas-konto>.kasserver.com` und steht im KAS auf der Startseite bzw. in den
FTP-Zugangsdaten unter **FTP**. Verwende genau diesen Namen und **nicht** deine eigene Domain: Das TLS-Zertifikat des
Servers lautet auf den `kasserver.com`-Namen, und der Deploy prüft das Zertifikat.

Hinweis: Die Bezeichnungen der KAS-Oberfläche können sich leicht ändern. Diese Anleitung stützt sich auf die
all-inkl-Anleitung zum FTP-Zugang ([all-inkl.com, FileZilla](https://all-inkl.com/wichtig/anleitungen/programme/ftp/filezilla-version-3/verbinden-und-dateien-hochladen_27.html))
sowie auf [wp-ninjas.de](https://wp-ninjas.de/wordpress-ftp-zugang-einrichten/) und
[webhosting.de](https://webhosting.de/en/all-incl-ftp-access-setup-instructions-data-management/). Ein neuer
FTP-Benutzer kann ein paar Minuten brauchen, bis er funktioniert.

**Optional testen:** In FileZilla Server `<kas-konto>.kasserver.com`, Verschlüsselung „Explizites FTP über TLS
erfordern“, Benutzer und Passwort aus 4./5. Du solltest direkt die Ordner `config`, `public`, `src` … sehen.

## Schritt 2: Environments in GitHub anlegen

1. Öffne das Repository auf GitHub → **Settings** (oben rechts im Repo) → links **Environments**.
2. **New environment** → Name `dev` → **Configure environment**.
   - Unter **Deployment branches and tags**: **Selected branches and tags** → **Add deployment branch or tag rule** →
     `main` → **Add rule**.
   - Keine Reviewer nötig.
3. Zurück zu **Environments** → **New environment** → Name `production` → **Configure environment**
   (gibt es das Environment schon: in der Liste auf `production` klicken).
   - Haken bei **Required reviewers** setzen. Ins Suchfeld darunter deinen GitHub-Benutzernamen eintippen und dich
     selbst auswählen. **Nur dich**, keine weiteren Personen oder Teams.
   - **Prevent self-review**: **aus** lassen (kein Haken). Sonst dürftest du deinen eigenen Merge nicht freigeben.
   - **Wait timer**: aus.
   - **Allow administrators to bypass configured protection rules**: aus, damit die Freigabe immer nötig ist.
   - **Save protection rules** klicken.
   - **Deployment branches and tags**: **Selected branches and tags** → **Add deployment branch or tag rule** →
     `main` → **Add rule**.

**Warum Required reviewers:** Das Repository ist öffentlich; dort gibt es Required reviewers auch ohne GitHub Pro. Die
Freigabe liegt damit außerhalb des Workflows: Selbst wer `deploy.yml` ändern könnte, kommt ohne deinen Klick nicht an
die prod-Secrets. Der Workflow prüft vor jedem prod-Lauf per API, dass `production` **genau einen** Required Reviewer
hat und dass das du (der Eigentümer des Repos) bist. Fehlt die Regel oder steht jemand anderes drin, bricht der Lauf im
Job **„prod prüfen“** ab, bevor er die prod-Zugangsdaten bekommt.

## Schritt 3: Secrets und Variables eintragen (je Environment)

Pfad: Repository → **Settings** → **Environments** → `dev` (danach dasselbe für `production`).

- **Secrets**: im Abschnitt **Environment secrets** → **Add environment secret** (bei manchen Ansichten
  „Add secret“) → Name und Wert → **Add secret**.
- **Variables**: im Abschnitt **Environment variables** → **Add environment variable** → Name und Wert →
  **Add variable**.

| Name | Art | Wert in `dev` (Beispielformat) | Wert in `production` |
|---|---|---|---|
| `FTP_HOST` | Secret | `<kas-konto>.kasserver.com` | gleich |
| `FTP_USER` | Secret | `<ftp-benutzer-dev>` | `<ftp-benutzer-prod>` |
| `FTP_PASSWORD` | Secret | Passwort aus Schritt 1 (dev) | Passwort aus Schritt 1 (prod) |
| `DEPLOY_TOKEN` | Secret | kommt in Schritt 4 | kommt in Schritt 4 |
| `PULL_SECRET` | Secret, optional | 32–256 Zeichen `A-Z a-z 0-9 _ -`, z. B. `openssl rand -hex 32` | eigener Wert |
| `FTP_REMOTE_DIR` | Variable | `.` | `.` |
| `PPF_BASE_URL` | Variable | `https://<dev-domain>` | `https://<prod-domain>` |
| `FTP_PORT` | Variable, optional | nur falls nicht `21` | nur falls nicht `21` |

Erläuterungen:

- **`FTP_REMOTE_DIR`** ist der Stage-Ordner **relativ zum Startordner des FTP-Benutzers**. Mit einem auf die Stage
  beschränkten Benutzer (Schritt 1) ist das einfach `.` (ein Punkt). Nur wenn du einen FTP-Benutzer mit weiterem
  Zugriff verwendest, trägst du den relativen Pfad ein, z. B. `<ordner>/<unterordner>` (ohne `/` am Anfang, ohne `..`).
- **`PPF_BASE_URL`** ohne `/` am Ende und ohne Pfad. Der Deploy legt vor dem Upload eine Prüfdatei per FTP ab und ruft
  sie unter dieser Adresse auf. Nur wenn beide zusammenpassen, wird hochgeladen. So kann ein vertauschter Zugang nie
  die falsche Stage überschreiben.
- **`PULL_SECRET`** (Spec 015) schaltet die externe Quelle (Spec 014) frei, ohne `config.php` anzufassen: Der Deploy
  legt daraus `config/pull_secret.php` an und lädt sie hoch. Ein Wert in `config.php` hat Vorrang. Der Wert erscheint
  nie im Log. Nicht nachträglich ändern, sonst müssen die Quellen-Schlüssel neu eingetragen werden.
- Die alten SSH-Einträge (`ALLINKL_SSH_HOST`, `ALLINKL_SSH_USER`, `ALLINKL_SSH_KEY`, `ALLINKL_KNOWN_HOSTS`,
  `ALLINKL_REMOTE_DIR`, `ALLINKL_PHP`, `ALLINKL_SSH_PORT`) werden nicht mehr gebraucht und können gelöscht werden.

Per Kommandozeile geht es auch (statt der Klicks; `gh` fragt den Wert verdeckt ab, wenn du `--body` weglässt):

```bash
gh secret set FTP_HOST --env dev
gh secret set FTP_USER --env dev
gh secret set FTP_PASSWORD --env dev
gh variable set FTP_REMOTE_DIR --env dev --body '.'
gh variable set PPF_BASE_URL --env dev --body 'https://<dev-domain>'
```

## Schritt 4: Deploy-Token einrichten (je Stage)

Der Deploy-Token erlaubt GitHub, nach dem Upload die Migrationen anzustoßen, und nichts anderes. Du erzeugst ihn in der
Web-Oberfläche der jeweiligen Stage. Dateizugriff oder SSH brauchst du dafür nicht.

**Henne-Ei beim ersten Mal:** Die Seite „Deploy“ gibt es erst, wenn dieser Code auf der Stage liegt. Deshalb:

1. Lass `DEPLOY_TOKEN` zunächst leer und löse den ersten Deploy aus (Schritt 5). Der Upload läuft durch, der Schritt
   **„Migrationen“** schlägt mit dem Hinweis „Secret DEPLOY_TOKEN fehlt“ fehl. Das ist beim ersten Mal so gewollt.
2. Öffne `https://<dev-domain>/deploy` (oder oben im Menü **Deploy**) und melde dich an.
3. Klicke **Deploy-Token erzeugen**. Der Token (`ppd_…`) wird **genau einmal** angezeigt. Klicke **Kopieren**.
4. Trage ihn in GitHub im Environment `dev` als Secret **`DEPLOY_TOKEN`** ein (Schritt 3, „Add environment secret“).
5. Im fehlgeschlagenen Lauf: Actions → Lauf öffnen → **Re-run jobs** → **Re-run failed jobs**. Jetzt laufen die
   Migrationen und der Smoke-Test durch.
6. Für prod dasselbe mit `https://<prod-domain>/deploy` und dem Environment `production`. Jede Stage hat einen
   **eigenen** Token.

Auf dem Server wird nur ein Fingerabdruck (Hash) des Tokens gespeichert (`storage/deploy-token.json`, außerhalb des
Webroots). Verlierst du den Token, erzeugst du einfach einen neuen und ersetzt das Secret. **Widerrufen** auf derselben
Seite sperrt den Migrations-Zugang sofort.

Ab dem zweiten Deploy läuft alles ohne diesen Zwischenschritt.

## Schritt 5: Ersten Deploy auslösen

**dev** startet automatisch, sobald ein Pull Request auf `main` gemergt ist und die CI grün ist. Manuell: Repository
→ **Actions** → links **Deploy** → **Run workflow** → Branch `main`, Stage `dev` → **Run workflow**.

**prod** läuft nach jedem Merge automatisch an und wartet auf dich:

1. Pull Request mergen. Die **CI** läuft, danach startet **Deploy**: erst **„Deploy dev“**, dann **„prod prüfen“**.
2. Kurz auf dev prüfen, ob alles läuft.
3. Repository → **Actions** → den Lauf **Deploy** öffnen. Oben steht ein gelber Hinweis „Waiting for review“
   beim Job **„Deploy prod“**. Auf **Review deployments** klicken, Haken bei `production`, optional einen Kommentar,
   dann **Approve and deploy**. GitHub schickt dir dazu auch eine Benachrichtigung bzw. E-Mail.
4. Willst du diesen Stand nicht auf prod: **Reject** klicken oder einfach nichts tun (der Job verfällt nach 30 Tagen).

**Manueller Start (Option)**, z. B. um einen älteren Stand zurückzuholen oder einen abgelehnten Stand später doch zu
deployen:

1. Repository → **Actions** → links **Deploy** → rechts **Run workflow**.
2. Eingaben:
   - **Use workflow from**: `main` (anders bricht der Lauf ab).
   - **Ziel**: `prod`.
   - **Commit**: leer lassen. Dann wird der aktuelle Stand von `main` deployt. Nur wenn du bewusst einen älteren Stand
     zurückholen willst, trägst du hier dessen Commit-Hash ein.
   - **Bestätigung**: `prod deployen` eintippen. Alternativ den Kurz-Hash des Commits (die ersten 7 Zeichen, z. B.
     `<kurz-hash>`, steht unter **Code** neben dem letzten Commit). Für einen älteren Commit geht **nur** der Kurz-Hash.
3. **Run workflow** klicken. Auch dieser Lauf wartet danach auf **Approve and deploy**.

Der Lauf prüft zuerst im Job **„prod prüfen“**, noch ohne Zugriff auf die prod-Zugangsdaten:

- das Environment `production` hat genau einen Required Reviewer, nämlich dich,
- der Commit ist der Merge-Commit eines gemergten Pull Requests (kein Direkt-Push) und die CI dafür war grün,
- beim automatischen Lauf: der Commit ist noch der aktuelle Stand von `main`,
- beim manuellen Start: gestartet hast du selbst (Eigentümer des Repos, auch beim „Re-run“), die Bestätigung passt
  und der Commit liegt auf `main`.

Automatisch kommt prod erst nach einem erfolgreichen dev-Deploy. Unmittelbar vor dem Upload, also nach deiner
Freigabe, prüft **„Deploy prod“**, dass `main` seit dem Start nicht weitergezogen ist. Schlägt eine Prüfung fehl,
passiert auf prod nichts, und der Lauf nennt den Grund. Ohne deine Freigabe passiert auf prod nie etwas.

## Schritt 6: Prüfen, dass es läuft

Im Lauf sollten alle Schritte grün sein. Im Schritt **„Migrationen“** steht z. B.:

```text
Migrationen angewendet: keine
Schema-Stand: 006_push_upload.sql
Code-Version auf dem Server: <commit>
```

Die Code-Version muss dem Commit des Laufs entsprechen (sonst schlägt der Schritt fehl). Der **Smoke-Test** prüft ohne
Zugangsdaten, dass Geräte-API, Push-API und Migrations-Adresse richtig antworten.

Zusätzlich von Hand:

1. `https://<dev-domain>/` aufrufen → Anmeldeseite erscheint → anmelden.
2. Rahmenübersicht und ein Rahmen öffnen sich ohne Fehler.
3. Lokal (optional): `bin/smoke-test.sh https://<dev-domain>`.

Häufige Fehler:

| Meldung im Lauf | Ursache und Lösung |
|---|---|
| `FTP_… fehlt im Environment` | Secret oder Variable fehlt bzw. ist im falschen Environment (Schritt 3). |
| `FTPS-Verbindung oder Vorabprüfung fehlgeschlagen` | Benutzer/Passwort falsch, FTP-Benutzer noch nicht aktiv, `FTP_HOST` ist nicht der `kasserver.com`-Name (Zertifikat) oder `FTP_REMOTE_DIR` falsch. |
| `Im Ziel fehlt config/config.php` | `FTP_REMOTE_DIR` bzw. der Pfad des FTP-Benutzers zeigt nicht auf den Stage-Ordner. |
| `Die Prüfdatei ist unter … nicht abrufbar` | FTP-Ordner und `PPF_BASE_URL` gehören nicht zusammen (z. B. dev-Zugang mit prod-URL). |
| `Migrations-Endpunkt antwortet 404` | Deploy-Token noch nicht erzeugt, widerrufen oder von der anderen Stage; nach mehreren Fehlversuchen 15 Minuten warten. |
| `Environment production muss genau einen Required Reviewer haben` | Schritt 2: dich selbst (und nur dich) als Required reviewer in `production` eintragen und speichern, dann „Re-run failed jobs“. |
| `dieser Lauf gehört zu …` | Nach diesem Merge wurde schon wieder gemergt; prod kommt mit dem neueren Lauf. |
| `prod darf nur … starten` | Lauf wurde nicht vom Eigentümer des Repos gestartet oder wiederholt. |
| `Bestätigung passt nicht` | Feld **Bestätigung** leer oder vertippt; neu starten mit `prod deployen` bzw. dem angezeigten Kurz-Hash. |
| `… liegt nicht auf main` / `keinen grünen CI-Lauf` / `nicht der Merge-Commit` | Falscher Commit eingetragen, CI noch nicht fertig oder rot, oder Stand kam per Direkt-Push. |
| `main steht inzwischen auf …` | Während des Laufs wurde gemergt. Lauf neu starten. |
| `Migration fehlgeschlagen (HTTP 500)` | Details stehen im Server-Log `storage/logs/` der Stage (KAS-Dateimanager oder FTP). |

## Schritt 7: Upload-Schlüssel für den Concierge erzeugen

Damit der Concierge Bilder auf einen Rahmen schicken kann, braucht er einen Upload-Schlüssel für genau diesen Rahmen.

1. In der Web-Oberfläche (prod) den Rahmen öffnen → Karte **„Modus & Concierge“** → **Upload-Schlüssel erzeugen**.
2. Der Schlüssel (`ppu_…`) wird **nur einmal** angezeigt. Kopiere ihn direkt in deinen Passwortmanager.
3. Später trägst du ihn in den **Rechte-Broker des Concierge** ein. **Nicht** in einen Chat, eine E-Mail oder eine
   Datei im Repository kopieren.
4. Den Modus **„Concierge“** erst einschalten, wenn das erste Bild angekommen ist (in der Karte erscheint dann das
   Live-Bild). Bis dahin zeigt der Rahmen weiter seine Playlist.

Ein neuer Schlüssel ersetzt den alten sofort; **Upload-Schlüssel widerrufen** sperrt ihn.

---

## Was der Deploy hochlädt und was nicht

- **Hochgeladen** werden nur `src/`, `public/`, `templates/`, `migrations/`, die PHP-Werkzeuge aus `bin/`,
  `config/config.example.php`, die Datei `VERSION` (Commit) und, falls `PULL_SECRET` gesetzt ist,
  `config/pull_secret.php`.
- **Nie hochgeladen und nie gelöscht**: `config/config.php`, `storage/` (Bilder, Logs, Deploy-Token), alles andere im
  Stage-Ordner. In `public/` bleiben `.well-known/`, `.user.ini` und `php.ini` unangetastet.
- Innerhalb der hochgeladenen Code-Ordner werden alte Dateien gelöscht, die es im Repository nicht mehr gibt.

Lokal deployen geht weiterhin mit `bin/deploy.sh` (SSH) oder mit `bin/deploy-ftps.sh` und denselben
Umgebungsvariablen wie in GitHub (`FTP_HOST`, `FTP_USER`, `FTP_PASSWORD`, `FTP_REMOTE_DIR`, `PPF_BASE_URL`), danach
`DEPLOY_TOKEN=… bin/deploy-migrate.sh https://<dev-domain>`.

## Risiken

- **Schreibrechte = Workflow-Rechte.** Wer Schreibrechte am Repository hat, kann `.github/workflows/deploy.yml`
  ändern und damit die Prüfungen im Workflow umgehen. Die Freigabe per Required Reviewer liegt aber in den
  Einstellungen des Environments: Ohne deinen Klick bekommt kein Job die prod-Secrets. Gib trotzdem niemandem
  Schreibrechte, dem du nicht vertraust, und schütze `main` mit einer Branch-Regel, wenn weitere Personen mitarbeiten.
- **Älterer Commit auf prod:** Datenbank-Migrationen laufen nur vorwärts. Ein älterer Code-Stand trifft dann auf das
  neuere Schema. Nur nutzen, wenn du weißt, dass der ältere Stand damit zurechtkommt.
- **Freigabe ohne Blick auf dev:** Der automatische Lauf kommt nur nach einem erfolgreichen dev-Deploy zu prod, der
  Smoke-Test ersetzt aber keinen kurzen Blick auf dev vor dem Approve.
