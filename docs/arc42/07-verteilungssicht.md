# 7. Verteilungssicht

> Teil der [Architektur nach arc42](README.md).

```mermaid
flowchart TB
    subgraph GitHub
        repo[(Repository merlinbecker/PikPackFeeder)]
        ci[Actions: CI<br/>PHP 8.5 + MariaDB 10.11 als Service]
        dep[Actions: Deploy<br/>Environments dev, production]
    end
    subgraph allinkl[all-inkl.com Shared Hosting]
        subgraph devst[Stage dev]
            devweb[Apache/PHP 8.5<br/>Document-Root public/]
            devdb[(MariaDB dev + test_db)]
            devsto[(storage/, config/config.php)]
        end
        subgraph prodst[Stage prod]
            prodweb[Apache/PHP 8.5<br/>Document-Root public/]
            proddb[(MariaDB prod)]
            prodsto[(storage/, config/config.php)]
        end
        ftps[FTP-Server, explizites TLS<br/>ein FTP-Benutzer je Stage]
    end
    frames[[Rahmen]]
    repo --> ci --> dep
    dep -- FTPS --> ftps
    ftps --> devst & prodst
    dep -- "HTTPS: Migrationen, Smoke-Test" --> devweb & prodweb
    frames -- HTTPS --> prodweb
```

| Knoten | Inhalt |
| --- | --- |
| Stage dev | Entwicklung und Tests, Debug-Logs an, Zeitsprung für den Simulator erlaubt; eigene DB und eine Test-DB |
| Stage prod | Live-Betrieb, Debug aus; die Rahmen zeigen hierhin |
| Stage-Ordner | `config/` und `storage/` liegen neben `public/`, also außerhalb des Webroots; der Deploy fasst beide nie an |
| FTP-Benutzer | Einer je Stage, nur auf den Stage-Ordner beschränkt |
| GitHub Environments | `dev` und `production` mit getrennten Secrets (`FTP_HOST`, `FTP_USER`, `FTP_PASSWORD`, `DEPLOY_TOKEN`) und Variables (`FTP_REMOTE_DIR`, `PPF_BASE_URL`, `FTP_PORT`); `production` mit Required Reviewer |
| CI | Wegwerf-MariaDB, `config/config.ci.php`, PHPUnit-PHAR mit SHA-256-Prüfung |

Was hochgeladen wird: `src/`, `public/`, `templates/`, `migrations/`, `bin/*.php`, `config/config.example.php`,
`VERSION`. Gelöscht wird nur innerhalb dieser Code-Ordner. Details: [`docs/deploy-ci.md`](../deploy-ci.md),
Einrichtung: [`docs/anleitung-deploy.md`](../anleitung-deploy.md), Betrieb: [`docs/betrieb.md`](../betrieb.md).

Wer selbst hostet, braucht nur einen Webserver mit PHP 8.5 und eine MariaDB; die GitHub-Teile sind optional.
