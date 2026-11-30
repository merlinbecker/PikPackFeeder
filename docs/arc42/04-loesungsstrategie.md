# 4. Lösungsstrategie

> Teil der [Architektur nach arc42](README.md).

| Ziel | Strategie |
| --- | --- |
| Einfach auf Shared Hosting | PHP ohne Framework und ohne Abhängigkeiten; Front-Controller, eigener Router, PHP-Templates; MariaDB plus Dateien in `storage/` |
| Batterie schonen | Pull-Modell: Rahmen fragt, Server antwortet mit ETag/304 und bestimmt die Schlafdauer aus dem Zeitplan (60 s … 24 h) |
| Kein Hintergrundprozess | Bildwechsel und Zeitplan werden beim Abruf berechnet, nicht per Cron |
| Bildtreue | Zweistufige Pipeline: GD für Dekodieren, Drehen, Zuschnitt und Skalierung; eigene ganzzahlige Quantisierung (BT.601, Atkinson) mit Golden-Files; gespeicherte fertige Frames statt Neuberechnung |
| Sicherheit | Zufallsschlüssel mit 256 Bit je Zweck (`ppk_`, `ppu_`, `ppd_`), nur SHA-256 gespeichert, Admin mit Argon2id, CSRF, Drosselung, einheitliche Fehlerantworten |
| Externe Bildquellen | Eigene Push-API mit Schlüssel je Rahmen; Modus je Rahmen entscheidet, ob Playlist oder Live-Bild |
| Sicherer Betrieb | CI bei jedem Push; dev automatisch, prod erst nach Freigabe durch den Required Reviewer; Deploy per FTPS, Migrationen über geschützten Endpunkt |
| Testbar ohne Hardware | Geräte-Simulator, Uhr injizierbar (`Clock`, `FixedClock`), Integrationstests gegen echte Test-DB |
