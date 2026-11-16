# Feature Specification: Batterie- und Meldungsverlauf

**Feature Branch**: `007-battery-history` | **Created**: 2026-11-16 | **Status**: In Umsetzung

## Ziel

Jede Meldung eines Rahmens wird dauerhaft gespeichert (Zeit, Antwort, vereinbarte Schlafdauer, Batterie,
Firmware). Damit lassen sich Akkulaufzeit und tatsächliches Aufwachverhalten (z. B. während einer Pause)
nachvollziehen.

## User Story 1 – Verlauf speichern (P1)

Jeder authentifizierte Abruf erzeugt einen Eintrag (Zeitpunkt UTC, HTTP-Status 200/204/304, `X-Next-Wake-Seconds`,
Batterie mV oder leer, Firmware). Einträge älter als 400 Tage werden beim nächsten Abruf des Rahmens gelöscht.
Unbekannte Keys erzeugen keinen Eintrag (kein Speicher-Missbrauch von außen).

## User Story 2 – Verlauf anzeigen (P1)

Rahmenseite, Abschnitt „Akku & Meldungen“:
- Liniendiagramm Batterie in % (7 bzw. 30 Tage, umschaltbar), ohne JavaScript.
- Meldungen der letzten 24 h (Anzahl, davon neues Bild), letzte 10 Meldungen als Tabelle.
- Verbrauch in %/Tag und grobe Restlaufzeit bis 10 % – nur, wenn mindestens 2 Tage Messwerte ohne
  Ladevorgang vorliegen; sonst „noch zu wenig Daten“.

## User Story 3 – Warnung bei niedrigem Akku (P2)

Liegt der letzte Batteriewert bei ≤ 15 %, zeigen Rahmenliste und Rahmenseite „Akku bald leer – bitte laden“.
Bei ≤ 10 % zusätzlich: „Der Rahmen meldet sich ggf. erst nach dem Laden wieder“ (Low-Battery-Gate der Firmware,
per Konsole `BATT ON`, Schwelle 3300 mV).

## Annahmen

- Akku-Prozent wie bisher aus der Firmware-Kurve (`Battery::percent`).
- Ladevorgänge (Spannungssprung > +40 mV zwischen zwei Meldungen) beenden das Auswertungsfenster für den Verbrauch.
