# CI und Deployment über GitHub Actions

Specs: [`specs/009-ci-deploy/`](../specs/009-ci-deploy/) (CI), [`specs/010-deploy-ftps/`](../specs/010-deploy-ftps/)
(FTPS, Migrations-Endpunkt), [`specs/011-prod-deploy-manuell/`](../specs/011-prod-deploy-manuell/) (prod nur manuell). Workflows: [`.github/workflows/ci.yml`](../.github/workflows/ci.yml),
[`.github/workflows/deploy.yml`](../.github/workflows/deploy.yml).

**Einrichtung Schritt für Schritt (FTP-Benutzer, Environments, Secrets, Deploy-Token, erster Deploy):
[`docs/anleitung-deploy.md`](anleitung-deploy.md).**

## Überblick

| Workflow | Auslöser | Was passiert |
|---|---|---|
| **CI** | jeder Push, jeder Pull Request, manuell | PHP 8.5, frische MariaDB, `php -l`, Migrationen, alle PHPUnit-Tests |
| **Deploy → dev** | automatisch nach grüner CI auf `main`; manuell („Run workflow“, Stage `dev`) | `bin/deploy-ftps.sh dev` (FTPS), `bin/deploy-migrate.sh` (Migrationen über den Endpunkt), Smoke-Test |
| **Deploy → prod** | **nur manuell**: „Run workflow“, Branch `main`, Ziel `prod`, Bestätigung | Job „prod prüfen“ (Eigentümer, Bestätigung, Commit, CI), dann wie dev |

Warum dev automatisch: dev ist die Test-Stage, ein Fehler dort trifft keine echten Rahmen-Nutzer, und so läuft auf
dev immer genau der Stand, den du danach für prod startest.

## Environments

`dev` und `production` halten nur Secrets und Variables getrennt, beide mit Branch-Regel `main`. **Keine Required
reviewers**: Die gibt es in privaten Repositories nur mit GitHub Pro, und der Workflow braucht sie nicht.

## prod deployen

Actions → **Deploy** → **Run workflow**:

| Eingabe | Wert |
|---|---|
| Use workflow from | `main` |
| Ziel | `prod` |
| Commit | leer = aktueller Stand von `main`; sonst Commit-Hash (7–40 Zeichen) eines älteren Stands |
| Bestätigung | `prod deployen` oder der Kurz-Hash des Commits; bei einem älteren Commit nur der Kurz-Hash |

prod wird nur deployt, wenn alle Bedingungen erfüllt sind (sonst Abbruch mit Begründung, prod bleibt unverändert):

1. Gestartet vom Repo-Eigentümer (`github.actor` und bei „Re-run“ `github.triggering_actor` gleich
   `github.repository_owner`).
2. Die Bestätigung passt zum Commit.
3. Der Commit liegt auf `main` und ist der Merge-Commit eines gemergten Pull Requests (kein Direkt-Push).
4. Die CI für diesen Commit war grün (per API geprüft).
5. `main` ist zwischen Start und Upload nicht weitergezogen.

Die Punkte 1 bis 4 prüft der Job „prod prüfen“ **ohne** Environment, also ohne Zugriff auf die prod-Secrets. Findet er
kein dev-Deployment des Commits, gibt er nur eine Warnung aus.

## Risiken

- Jeder mit Schreibrechten am Repository kann `deploy.yml` ändern und damit alle Prüfungen umgehen und die Secrets
  lesen. Für ein privates Ein-Personen-Repository ist das hinnehmbar. Bekommen weitere Personen Schreibrechte, braucht
  es einen Schutz außerhalb des Workflows (Required reviewers mit GitHub Pro, Branch-Schutz für `main`).
- Ein älterer Commit auf prod läuft gegen das neuere Datenbankschema (Migrationen nur vorwärts).

## Ablauf eines Deploys

1. **Vorabprüfung** (`bin/deploy-ftps.sh`): FTPS-Verbindung mit Zertifikatsprüfung, im Ziel liegt `config/config.php`,
   eine Prüfdatei mit Zufallsinhalt ist nach dem Ablegen per FTP unter `PPF_BASE_URL` abrufbar (FTP-Ordner gehört zur
   Stage-URL). Erst dann wird etwas überschrieben oder gelöscht.
2. **Upload**: nur `src/`, `public/`, `templates/`, `migrations/`, `bin/*.php`, `config/config.example.php`, zuletzt
   `VERSION`. `--delete` nur innerhalb dieser Code-Ordner; `config/config.php` und `storage/` werden nie angefasst.
3. **Migrationen** (`bin/deploy-migrate.sh`): `POST /internal/deploy/v1/migrate` mit dem Deploy-Token; der Server
   meldet angewendete Migrationen, Schema-Stand und Code-Version, die mit dem Commit übereinstimmen muss.
4. **Smoke-Test** (`bin/smoke-test.sh`).

## Secrets und Variables je Environment

| Name | Art | Inhalt |
|---|---|---|
| `FTP_HOST` | Secret | `<kas-konto>.kasserver.com` |
| `FTP_USER` | Secret | FTP-Benutzer der Stage |
| `FTP_PASSWORD` | Secret | Passwort des FTP-Benutzers |
| `DEPLOY_TOKEN` | Secret | Deploy-Token der Stage (Web-Oberfläche → Deploy) |
| `FTP_REMOTE_DIR` | Variable | Stage-Ordner relativ zum FTP-Startordner, meist `.` |
| `PPF_BASE_URL` | Variable | `https://<dev-domain>` bzw. `https://<prod-domain>` |
| `FTP_PORT` | Variable, optional | nur falls nicht `21` |

Die früheren SSH-Einträge (`ALLINKL_*`) werden nicht mehr verwendet.

## Migrations-Endpunkt

`POST /internal/deploy/v1/migrate` ([Contract](../specs/010-deploy-ftps/contracts/deploy-api.md)): nur mit gültigem
Deploy-Token (`Authorization: Bearer ppd_…`), sonst dieselbe 404 wie eine unbekannte Seite. Parallele Läufe → 409,
Fehler → 500 ohne Details (Details im Server-Log). Fehlversuche werden wie Admin-Logins gedrosselt.

## Lokal

- `bin/deploy.sh dev|prod [--migrate]` funktioniert wie bisher per SSH (rsync).
- `bin/deploy-ftps.sh dev|prod` und `bin/deploy-migrate.sh https://<dev-domain>` funktionieren mit denselben
  Umgebungsvariablen wie in GitHub.
- `bin/smoke-test.sh https://<dev-domain>` prüft ohne Zugangsdaten: Geräte-API 401 mit `X-Next-Wake-Seconds`, Push-API
  401 ohne diesen Header, Migrations-Endpunkt ohne Token 404.
