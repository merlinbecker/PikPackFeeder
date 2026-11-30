# 10. Qualitätsszenarien

> Teil der [Architektur nach arc42](README.md).

| Nr. | Qualität | Szenario | Erwartete Reaktion | Abgesichert durch |
| --- | --- | --- | --- | --- |
| Q1 | Sicherheit | Ein Geräteschlüssel wird bekannt | Nur dieser Rahmen ist betroffen; Neu erzeugen sperrt den alten sofort | Schlüssel je Rahmen, `FrameKeyTest`, `DeviceAuthTest` |
| Q2 | Sicherheit | Angreifer rät Schlüssel an Geräte-, Push- oder Migrations-Endpunkt | Nach 5 Fehlversuchen 15 min gesperrt; keine Hinweise, ob etwas existiert | Throttle, einheitliche 401/404, `PushUploadTest`, `DeployMigrateTest` |
| Q3 | Sicherheit | Jemand ändert `deploy.yml`, um prod ohne Freigabe zu deployen | Job mit Environment `production` wartet trotzdem auf den Required Reviewer | Environment-Regel außerhalb des Workflows, Reviewer-Prüfung in `check-prod` |
| Q4 | Sicherheit | Fremde Seite schickt ein Formular im Namen des Admins | Abgelehnt (CSRF) | `Csrf`, `AdminLoginTest`, `SecurityHeadersTest` |
| Q5 | Batterie | Bild unverändert | 304 ohne Body, Rahmen zeichnet nicht neu | ETag, `DeviceDeliveryTest` |
| Q6 | Batterie | Nachts oder in einer Pause | Schlafdauer bis zum nächsten Fenster bzw. Pausenende, höchstens 24 h | `NextWakeCalculator`, `FramePauseTest`, `ScheduleAdminTest` |
| Q7 | Robustheit | Serverfehler oder Fehlkonfiguration | Rahmen bekommt trotzdem eine gültige Schlafdauer (60 s … 24 h) und behält sein Bild | `X-Next-Wake-Seconds` in jeder Antwort |
| Q8 | Bildtreue | Gleiches Bild, gleiche Einstellungen | Bitgleicher Frame | Golden-Files (`gradient-*.codes`, `push-anchors.frame`) |
| Q9 | Bildtreue | Push-Bild nur aus den 4 Ankerfarben | Wird bitgenau übernommen | Golden-Test mit unabhängig erzeugtem Fixture |
| Q10 | Betrieb | Deploy auf die falsche Stage (vertauschte Zugänge) | Abbruch vor dem ersten Löschen | Prüfdatei unter `PPF_BASE_URL`, `DeployScriptTest` |
| Q11 | Betrieb | Merge während prod auf Freigabe wartet | Veralteter Lauf bricht vor dem Upload ab | Prüfung „main unverändert“ |
| Q12 | Wartbarkeit | Neue PHP-Version beim Hoster | Keine Abhängigkeiten zu aktualisieren; CI mit gleicher PHP-Version | CI mit PHP 8.5 |
