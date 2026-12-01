# 7. Verteilungssicht

> Teil der [Architektur nach arc42](README.md).

```plantuml
@startuml
!include C4_Deployment.puml
!include stil.puml
Deployment_Node(gh, "GitHub", "öffentliches Repository") {
  Container(dep, "Actions: CI, dann Deploy", "Environments dev, production", "dev nach grüner CI, prod erst nach Freigabe")
}
Deployment_Node(hoster, "all-inkl.com Shared Hosting", "je Stage eigener FTP-Benutzer und eigene Domain") {
  Deployment_Node(dev, "Stage dev") {
    Container(devweb, "PikPackFeeder", "Apache, PHP 8.5", "Debug an, Simulator")
    ContainerDb(devdata, "MariaDB, storage/, config.php", "", "plus test_db")
  }
  Deployment_Node(prod, "Stage prod") {
    Container(prodweb, "PikPackFeeder", "Apache, PHP 8.5", "Live-Betrieb")
    ContainerDb(proddata, "MariaDB, storage/, config.php", "", "fasst der Deploy nie an")
  }
}
System_Ext(frames, "Rahmen")
Rel(dep, devweb, "Code per FTPS, Migration, Smoke-Test")
Rel(dep, prodweb, "dasselbe nach Freigabe")
Rel(devweb, devdata, "")
Rel(prodweb, proddata, "")
Rel_U(frames, prodweb, "HTTPS")
Lay_D(proddata, frames)
Lay_R(dev, prod)
@enduml
```

| Knoten | Inhalt |
| --- | --- |
| Stage dev | Entwicklung und Tests, Debug-Logs an, Zeitsprung für den Simulator erlaubt; eigene DB und eine Test-DB |
| Stage prod | Live-Betrieb, Debug aus; die Rahmen zeigen hierhin |
| Stage-Ordner | `config/` und `storage/` liegen neben `public/`, also außerhalb des Webroots; der Deploy fasst beide nie an |
| `config.php` je Stage | Datenbank, Stage, Debug und `pull_secret` (Spec 014, je Stage eigenes Geheimnis für die Schlüssel externer Quellen); PHP-Erweiterungen `curl` und `sodium` werden für die externe Quelle gebraucht |
| FTP-Benutzer | Einer je Stage, nur auf den Stage-Ordner beschränkt |
| GitHub Environments | `dev` und `production` mit getrennten Secrets (`FTP_HOST`, `FTP_USER`, `FTP_PASSWORD`, `DEPLOY_TOKEN`) und Variables (`FTP_REMOTE_DIR`, `PPF_BASE_URL`, `FTP_PORT`); `production` mit Required Reviewer |
| CI | Wegwerf-MariaDB, `config/config.ci.php`, PHPUnit-PHAR mit SHA-256-Prüfung |

Was hochgeladen wird: `src/`, `public/`, `templates/`, `migrations/`, `bin/*.php`, `config/config.example.php`,
`VERSION`. Gelöscht wird nur innerhalb dieser Code-Ordner. Details: [`docs/deploy-ci.md`](../deploy-ci.md),
Einrichtung: [`docs/anleitung-deploy.md`](../anleitung-deploy.md), Betrieb: [`docs/betrieb.md`](../betrieb.md).

Wer selbst hostet, braucht nur einen Webserver mit PHP 8.5 und eine MariaDB; die GitHub-Teile sind optional.
