# CI und Deployment über GitHub Actions

Spec: [`specs/009-ci-deploy/`](../specs/009-ci-deploy/). Workflows: [`.github/workflows/ci.yml`](../.github/workflows/ci.yml),
[`.github/workflows/deploy.yml`](../.github/workflows/deploy.yml).

## Überblick

| Workflow | Auslöser | Was passiert |
|---|---|---|
| **CI** | jeder Push, jeder Pull Request, manuell | PHP 8.5, frische MariaDB, `php -l`, Migrationen, alle PHPUnit-Tests |
| **Deploy → dev** | automatisch nach grüner CI auf `main`; manuell („Run workflow“, Stage `dev`) | `bin/deploy.sh dev --migrate` per rsync/SSH, danach Smoke-Test |
| **Deploy → prod** | nach dem dev-Deploy eines `main`-Stands; manuell (Stage `prod`) | wartet auf **deine Freigabe** im Environment `production`, prüft Reviewer-Regel, Merge-Commit und aktuellen `main`, dann `bin/deploy.sh prod --migrate` und Smoke-Test |

Warum dev automatisch: dev ist die Test-Stage, ein Fehler dort trifft keine echten Rahmen-Nutzer, und so läuft auf
dev immer genau der Stand, der danach für prod zur Freigabe ansteht.

prod wird nur deployt, wenn alle Bedingungen erfüllt sind:

1. Das Environment `production` hat **genau einen** Required Reviewer, und zwar den Repo-Eigentümer (Job „Freigaberegel prüfen“).
2. Du hast das Deployment freigegeben („Review deployments“ → „Approve and deploy“).
3. Der Commit ist der Merge-Commit eines gemergten Pull Requests auf `main` (kein Direkt-Push).
4. `main` ist seit diesem Merge nicht weitergezogen (sonst Abbruch; der neuere Stand bekommt einen eigenen Lauf).
5. Die CI für diesen Commit war grün.

Lokal funktioniert alles wie bisher: `bin/deploy.sh dev|prod` mit dem SSH-Alias `allinkl`, `bin/test.sh` für Tests auf dev.

## 1. Deploy-Key erzeugen und bei all-inkl eintragen

Ein eigener Schlüssel nur für GitHub Actions (nicht dein persönlicher), damit er sich unabhängig widerrufen lässt:

```bash
ssh-keygen -t ed25519 -N "" -C "github-actions PikPackFeeder" -f ~/.ssh/ppf-deploy
```

Öffentlichen Teil auf dem Server eintragen (bestehender Zugang über den Alias `allinkl`):

```bash
ssh allinkl 'mkdir -p ~/.ssh && chmod 700 ~/.ssh && cat >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys' < ~/.ssh/ppf-deploy.pub
```

(Alternativ `ssh-copy-id -i ~/.ssh/ppf-deploy.pub allinkl`.) Test: `ssh -i ~/.ssh/ppf-deploy -o IdentitiesOnly=yes <user>@<host> 'echo ok'`.

Host-Key für `ALLINKL_KNOWN_HOSTS` (Fingerprint mit deinem bekannten Eintrag vergleichen):

```bash
ssh-keyscan -t ed25519,rsa <host> > /tmp/ppf-known_hosts
ssh-keygen -lf /tmp/ppf-known_hosts          # Fingerprint
ssh-keygen -lF <host>                        # Vergleich mit ~/.ssh/known_hosts
```

Widerrufen: die Zeile mit `github-actions PikPackFeeder` aus `~/.ssh/authorized_keys` auf dem Server löschen.

## 2. Environments anlegen

GitHub → Repository → **Settings → Environments → New environment**:

- **`dev`**: keine Reviewer nötig. Empfohlen: „Deployment branches and tags“ → „Selected branches“ → `main`.
- **`production`**:
  - „Required reviewers“ aktivieren und **nur dich** eintragen (genau ein Reviewer, sonst bricht der Workflow ab).
  - „Prevent self-review“ **aus** lassen: Du bist der einzige Reviewer und löst die Merges selbst aus.
  - „Deployment branches and tags“ → „Selected branches“ → `main`.

Hinweis: Required Reviewers für Environments in **privaten** Repositories gibt es nur mit GitHub Pro/Team. Fehlt die
Regel, schlägt der Job „Freigaberegel prüfen“ fehl und prod wird **nicht** deployt (sicherer Ausfall).

Per CLI (optional, ersetzt die Klicks für `production`):

```bash
id=$(gh api users/<dein-login> --jq .id)
gh api -X PUT repos/<owner>/<repo>/environments/production \
  -F "reviewers[][type]=User" -F "reviewers[][id]=$id" -F prevent_self_review=false \
  -F "deployment_branch_policy[protected_branches]=false" -F "deployment_branch_policy[custom_branch_policies]=true"
gh api -X POST repos/<owner>/<repo>/environments/production/deployment-branch-policies -f name=main
gh api -X PUT repos/<owner>/<repo>/environments/dev
```

## 3. Secrets und Variables je Environment

Alle Werte als **Environment**-Secrets bzw. -Variables, jeweils in `dev` **und** `production` (Settings → Environments →
Environment wählen). Host, User, Schlüssel und known_hosts dürfen in beiden gleich sein.

| Name | Art | dev | production |
|---|---|---|---|
| `ALLINKL_SSH_HOST` | Secret | SSH-Host von all-inkl (wie `HostName` im Alias `allinkl`) | gleich |
| `ALLINKL_SSH_USER` | Secret | SSH-Benutzer (wie `User` im Alias `allinkl`) | gleich |
| `ALLINKL_SSH_KEY` | Secret | Inhalt von `~/.ssh/ppf-deploy` (privater Deploy-Key) | gleich (oder eigener) |
| `ALLINKL_KNOWN_HOSTS` | Secret | Inhalt von `/tmp/ppf-known_hosts` | gleich |
| `ALLINKL_REMOTE_DIR` | Variable | `www/htdocs/w0145839/picpack-dev.meconbe.de` | `www/htdocs/w0145839/picpack.meconbe.de` |
| `ALLINKL_PHP` | Variable | `php85` | `php85` |
| `ALLINKL_SSH_PORT` | Variable, optional | nur falls nicht 22 | nur falls nicht 22 |
| `PPF_BASE_URL` | Variable, optional | `https://picpack-dev.meconbe.de` (Smoke-Test) | `https://picpack.meconbe.de` |

`ALLINKL_REMOTE_DIR` ist relativ zum Home-Verzeichnis des SSH-Users; `bin/deploy.sh` lehnt absolute Pfade und `..` ab,
weil rsync mit `--delete` arbeitet.

Per CLI (Beispiel dev; für prod `--env production` und die prod-Werte):

```bash
gh secret set ALLINKL_SSH_HOST    --env dev --body '<host>'
gh secret set ALLINKL_SSH_USER    --env dev --body '<user>'
gh secret set ALLINKL_SSH_KEY     --env dev < ~/.ssh/ppf-deploy
gh secret set ALLINKL_KNOWN_HOSTS --env dev < /tmp/ppf-known_hosts
gh variable set ALLINKL_REMOTE_DIR --env dev --body 'www/htdocs/w0145839/picpack-dev.meconbe.de'
gh variable set ALLINKL_PHP        --env dev --body 'php85'
gh variable set PPF_BASE_URL       --env dev --body 'https://picpack-dev.meconbe.de'
```

Nichts davon gehört ins Repository. `config/config.php` (Datenbank-Zugang) bleibt wie bisher nur auf dem Server und
wird vom Deploy nicht angefasst.

## 4. Ablauf im Alltag

1. Branch pushen, Pull Request öffnen → CI läuft.
2. PR mergen → CI auf `main` → automatisch Deploy nach dev (inkl. Migrationen und Smoke-Test).
3. Im Lauf „Deploy“ wartet „Deploy prod“ auf dich: **Review deployments → production → Approve and deploy**.
   Nicht freigeben = prod bleibt, wie es ist (ein neuerer Merge ersetzt den wartenden Lauf).
4. Manuell: Actions → Deploy → „Run workflow“ (Branch `main`, Stage `dev` oder `prod`); prod braucht auch hier die Freigabe.

## Smoke-Test

`bin/smoke-test.sh https://<host>` prüft ohne Zugangsdaten: Geräte-API antwortet 401 mit `X-Next-Wake-Seconds`,
Push-API antwortet 401 ohne diesen Header. Lokal nach einem manuellen Deploy ebenso nutzbar.
