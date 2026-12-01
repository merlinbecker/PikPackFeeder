# 11. Risiken und technische Schulden

> Teil der [Architektur nach arc42](README.md).

## Risiken

| Nr. | Risiko | Auswirkung | Maßnahme / Stand |
| --- | --- | --- | --- |
| R1 | Schreibrechte am Repo erlauben Änderungen an Workflows | Prüfungen im Workflow umgehbar | Freigabe per Required Reviewer im Environment (ADR 19); niemandem ungeprüft Schreibrechte geben; Branch-Schutz für `main`, sobald weitere Personen mitarbeiten |
| R2 | Migrationen nur vorwärts | Älterer Code auf prod trifft neueres Schema | Rückkehr nur bewusst per manuellem Start mit Kurz-Hash; Migrationen abwärtsverträglich halten |
| R3 | Öffentliches Repository | Geheimnis versehentlich committet | `.gitignore`, `git grep` vor jedem Push, CI prüft `config/config.php`; Geheimnisse nur in GitHub-Secrets |
| R4 | Shared Hosting | Keine Kontrolle über PHP-, GD- und MariaDB-Versionen; GD-Ergebnisse können sich ändern | Fertige Frames gespeichert (ADR 6); dev vor prod; CI mit gleicher PHP-Version |
| R5 | FTP-Upload nicht atomar | Kurzzeitig gemischter Code-Stand während des Uploads | `VERSION` zuletzt, Migration erst danach; kurze Uploads |
| R6 | Lizenzlage open-picpak | Einschätzung „nur Fakten übernommen“ könnte bestritten werden | In `THIRD_PARTY.md` offen benannt; Quellen im Code genannt |
| R7 | Firmware-Fehler am USB | Panel zeichnet nur einmal, ETag trotzdem gespeichert | Nur bei USB-Datenverbindung; Fix offen (siehe `docs/firmware-requirements.md`) |
| R8 | Ein Admin, kein Zurücksetzen | Passwort verloren | Heute nur direkt in der Datenbank lösbar (`bin/create-admin.php` legt nur einen ersten Admin an); CLI zum Zurücksetzen fehlt (siehe S6) |
| R9 | Externe Quelle antwortet langsam (Spec 014) | Antwort an den Rahmen bis zu 4 s später, längere Funkzeit | Timeouts 2 s/4 s, Wartezeit nach Fehlern; Quelle entfernen schaltet den Abruf ab |
| R10 | Schlüssel externer Quellen liegen entschlüsselbar auf dem Server | Wer `config.php` und Datenbank zugleich hat, kennt die Schlüssel | Geheimnis nur in `config.php`, je Stage eigenes; Schlüssel der Quelle gilt nur für das Bild eines Geräts und ist dort widerrufbar |
| R11 | Admin trägt beliebige https-URL ein | Feeder ruft auch interne Ziele auf (SSRF) | Nur der angemeldete Admin; nur `https`, keine Weiterleitungen, Antwort nur als geprüftes Bild verwendet, nie ausgegeben |

## Technische Schulden

| Nr. | Schuld | Folge | Idee |
| --- | --- | --- | --- |
| S1 | `bin/deploy.sh` (SSH, rsync) und `bin/test.sh` setzen den Zugang des Maintainers voraus | Für andere nicht nutzbar | Als „Betrieb dieser Instanz“ gekennzeichnet ([`docs/betrieb.md`](../betrieb.md)); eventuell auf FTPS-Skripte vereinheitlichen |
| S2 | Hinweis auf dev-Deployment beim manuellen prod-Start nur als Warnung | prod ohne Test auf dev möglich | Beim automatischen Lauf erzwungen (dev vor prod); manuell bewusst offen |
| S3 | Firmware: ETag wird vor erfolgreichem Refresh gespeichert | Bild bleibt in Sonderfällen alt | Fix im Firmware-Fork |
| S4 | Keine Screenshots in der Doku | Außenstehende sehen die Oberfläche nicht | Screenshots ergänzen (Platzhalter im README) |
| S5 | Zweiter Rahmen meldet keine Batteriespannung | Verlauf unvollständig | In Beobachtung |
| S6 | Kein Werkzeug zum Zurücksetzen des Admin-Passworts | Aussperren möglich | CLI-Befehl ergänzen (eigene Spec) |
