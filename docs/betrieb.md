# Betrieb der Instanz des Maintainers

Dieses Dokument beschreibt, wie die Instanz des Maintainers betrieben wird: zwei Stages bei all-inkl.com, Deploy über
GitHub Actions, Werkzeuge für die Rahmen. Wer PikPackFeeder selbst hostet, braucht das nicht; dort reicht der
[Quickstart im README](../README.md#selbst-hosten-quickstart).

## Stages (all-inkl.com, PHP 8.5, MariaDB)

| Stage | URL | Zweck |
|---|---|---|
| dev | https://picpack-dev.meconbe.de | Entwicklung und alle Tests, Debug-Logs an |
| prod | https://picpack.meconbe.de | Live-Betrieb, Debug aus |

Es gibt **keine lokale PHP-Umgebung**. Lokal werden nur `ssh`, `rsync` und `curl` benötigt, dazu der SSH-Alias
`allinkl` in `~/.ssh/config`. Automatisch getestet wird zusätzlich in GitHub Actions. Auf dem Server heißt die PHP-CLI
`php85`.

Ordner je Stage: `~/www/htdocs/w0145839/<subdomain>/`, Document-Root zeigt auf `…/public/`. `config/config.php`
(Zugangsdaten) liegt nur auf dem Server, Vorlage: `config/config.example.php`.

## CI und Deployment

Bei jedem Push und Pull Request laufen alle Tests in GitHub Actions (PHP 8.5, MariaDB). Nach grüner CI auf `main` wird
automatisch nach dev deployt (mit Migrationen). Danach wartet der prod-Deploy im Environment `production` auf die
Freigabe durch den Required Reviewer (den Repo-Eigentümer); alternativ startet der Eigentümer prod per „Run workflow“
mit Bestätigung.

- Überblick und Prüfregeln: [`deploy-ci.md`](deploy-ci.md)
- Einrichtung Schritt für Schritt (FTP-Benutzer, Environments, Required Reviewer, Secrets, Deploy-Token):
  [`anleitung-deploy.md`](anleitung-deploy.md)

## Häufige Befehle

```bash
bin/deploy.sh dev                     # Code auf dev übertragen (bin/deploy.sh dev --migrate: mit Migrationen)
bin/test.sh                           # deployen + alle Tests auf dev (Unit + Integration, test_db)
bin/test.sh --filter DeviceAuth       # einzelne Tests
bin/deploy.sh prod                    # nur aus sauberem Git-Stand (regulär über GitHub Actions)
bin/smoke-test.sh https://picpack-dev.meconbe.de   # Smoke-Test nach einem Deploy

ssh allinkl 'cd www/htdocs/w0145839/picpack-dev.meconbe.de && php85 bin/migrate.php'         # Migrationen
ssh allinkl 'cd www/htdocs/w0145839/picpack-dev.meconbe.de && php85 bin/check-db.php'        # DB-Verbindung
ssh -t allinkl 'cd www/htdocs/w0145839/picpack-dev.meconbe.de && php85 bin/create-admin.php admin'

# Logs (Debug-Ausgaben nur hier, nie in HTTP-Antworten)
ssh allinkl 'tail -f www/htdocs/w0145839/picpack-dev.meconbe.de/storage/logs/app-$(date -u +%F).log'

# Geräte-Simulator (verhält sich wie die angepasste Firmware)
bin/simulate-device.sh --stage dev --key ppk_… --battery 3900
bin/simulate-device.sh --stage dev --key ppk_… --now "+61 minutes"   # Zeitsprung, nur auf dev
```

## Rahmen flashen und einrichten

Kurzfassung (Details und Stolperfallen in [`firmware-requirements.md`](firmware-requirements.md)): nur einen Rahmen
anstecken, jeweils **Download-Modus** (Taste halten beim Einstecken), dann

```bash
bin/frame-backup.sh                               # Vollbackup, Pflicht
bin/frame-flash.sh ~/Downloads/picpak-ppf-*.zip   # Firmware aus GitHub Actions
bin/frame-setup.sh --stage prod                   # WLAN, URL, API-Key
```
