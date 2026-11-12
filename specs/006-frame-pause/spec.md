# Feature Specification: Rahmen pausieren („Pause bis …“)

**Feature Branch**: `006-frame-pause` | **Created**: 2026-11-12 | **Status**: In Umsetzung

## Ziel

Rahmen sollen für eine Weile (z. B. Wochenende, Urlaub) nicht alle 15 Minuten aufwachen, sondern
schlafen, bis ein frei wählbarer Zeitpunkt erreicht ist – ohne den Wochenplan anzufassen.

## User Story 1 – Pause bis Datum/Uhrzeit (P1)

Als Admin wähle ich auf der Rahmenseite „Pausieren bis“ (Datum + Uhrzeit in der Rahmen-Zeitzone).
Bei seiner nächsten Meldung erfährt der Rahmen, dass er bis dahin schlafen soll; danach läuft er
wieder nach Wochenplan.

**Akzeptanz**
1. Pause bis So 18:00, Rahmen meldet sich Do 20:00 → Antwort `X-Next-Wake-Seconds` 86400 (Obergrenze);
   Fr 20:00 → 86400; Sa 20:00 → Sekunden bis So 18:00; So 18:00 → wieder normal nach Wochenplan.
2. Während der Pause wechselt das Bild nicht (Intervall und „Nächstes Bild“ warten bis nach der Pause).
3. Die Rahmenliste und die Rahmenseite zeigen „pausiert bis …“; ein pausierter Rahmen gilt nicht als überfällig,
   solange er sich zu den berechneten Zeiten meldet.

## User Story 2 – Pause vorzeitig beenden (P1)

„Pause beenden“ löscht die Pause sofort in der Datenbank. Hinweis in der Oberfläche: Der Rahmen
schläft bis zu seiner bereits vereinbarten nächsten Meldung (bis zu 24 h) und übernimmt es dann.

## Anforderungen

- **FR-001** Pause-Ende muss in der Zukunft liegen und höchstens 60 Tage entfernt sein; sonst Fehlermeldung, nichts geändert.
- **FR-002** Weckzeit während der Pause = Sekunden bis Pause-Ende, begrenzt auf 60…86400.
- **FR-003** Abgelaufene Pausen wirken nicht mehr (kein Aufräumen nötig).
- **FR-004** Eingabe in der Zeitzone des Rahmens (Sommerzeit korrekt), Speicherung in UTC.
- **FR-005** Geräte-API unverändert (nur der Wert von `X-Next-Wake-Seconds`).

## Annahmen

- Der Rahmen kann nur zu seinen Meldezeiten Neues erfahren; eine Pause wirkt also erst ab der nächsten Meldung.
- Telemetrie (Batterie) wird auch bei den Zwischenmeldungen während der Pause gespeichert.
