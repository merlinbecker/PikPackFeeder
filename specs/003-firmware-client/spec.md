# Feature Specification: Firmware-Client für PicPakFeeder

**Feature Branch**: `003-firmware-client` (Code im Fork `merlinbecker/open-picpak`, Branch `picpakfeeder`)

**Created**: 2026-11-12

**Status**: Abgeschlossen (2026-11-16; offene Firmware-Fehler siehe docs/firmware-requirements.md)

**Input**: User description: "Die open-picpak-Firmware wird so angepasst, dass ein geflashter
PicPak-Rahmen bei jedem Aufwachen per WLAN sein fertiges Bild vom PicPakFeeder-Server abruft und
unverändert anzeigt, statt selbst zu zeichnen. API-Key per USB-Konsole, Abruf mit Key, ETag,
Batterie und Firmware-Version; nur vollständige Bilder anzeigen; Schlafdauer vom Server; Taste weckt
sofort. Builds über GitHub Actions im Fork, Flashen per esptool vom Steam Deck nach vollständigem
Backup. Abnahme an zwei echten Rahmen gegen dev, danach prod."

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Rahmen sicher flashen und wiederherstellbar halten (Priority: P1)

Der Nutzer schließt einen PicPak per USB an das Steam Deck an, sichert zuerst den kompletten
Speicher des Rahmens und spielt dann die angepasste Firmware auf. Geht etwas schief, lässt sich der
Rahmen aus dem Backup in den Originalzustand zurückversetzen.

**Why this priority**: Ohne sicheres Flashen gibt es keinen Firmware-Client; ein Rahmen mit
zerstörten Werksdaten (Funk-Kalibrierung, Seriennummer) wäre unbrauchbar.

**Independent Test**: Backup erstellen, Prüfsumme der Backup-Datei mit erneutem Auslesen
vergleichen, Firmware flashen, Rahmen startet und meldet sich auf der USB-Konsole.

**Acceptance Scenarios**:

1. **Given** ein Rahmen mit Hersteller-Firmware am USB-Port, **When** der Nutzer das Backup-Skript
   ausführt, **Then** liegt eine vollständige Speicherkopie samt Prüfsumme vor, und ein zweites
   Auslesen ergibt dieselbe Prüfsumme.
2. **Given** ein gesichertes Backup, **When** der Nutzer die Firmware flasht, **Then** bleiben die
   Werksdaten des Rahmens unverändert, und der Rahmen startet mit der neuen Firmware.
3. **Given** kein gültiges Backup für diesen Rahmen, **When** der Nutzer flashen will, **Then**
   verweigert das Flash-Skript den Vorgang mit einem Hinweis.
4. **Given** ein geflashter Rahmen, **When** der Nutzer das Backup zurückspielt, **Then** läuft
   der Rahmen wieder mit der Hersteller-Firmware.

---

### User Story 2 - Rahmen einrichten und Bild vom Server anzeigen (Priority: P1)

Der Nutzer trägt über die USB-Konsole WLAN, Server-Adresse und den API-Key aus der
PicPakFeeder-Oberfläche ein. Ab dann holt der Rahmen bei jedem Aufwachen sein Bild vom Server und
zeigt es pixelgenau so an wie die Vorschau in der Web-Oberfläche.

**Why this priority**: Das ist der eigentliche Zweck des Projekts.

**Independent Test**: Rahmen einrichten, in der Web-Oberfläche ein Testbild mit Eckmarkierungen
zuordnen, Rahmen wecken → Bild erscheint richtig herum und in den richtigen Farben; die
Web-Oberfläche zeigt „zuletzt gemeldet" und Batteriestand.

**Acceptance Scenarios**:

1. **Given** ein geflashter Rahmen, **When** der Nutzer WLAN, Server-Adresse und Key per Konsole
   setzt, **Then** bestätigt die Konsole jede Einstellung und zeigt den Key nur gekürzt an.
2. **Given** ein eingerichteter Rahmen mit zugeordnetem Bild, **When** er aufwacht, **Then** zeigt
   er dieses Bild an (Ausrichtung, Farben und Pixel identisch zur Vorschau).
3. **Given** der Rahmen hat das aktuelle Bild bereits, **When** er erneut aufwacht, **Then** wird
   das Bild nicht erneut übertragen und das Display nicht neu gezeichnet.
4. **Given** die Playlist des Rahmens ist leer, der Key widerrufen oder der Server nicht erreichbar,
   **When** der Rahmen aufwacht, **Then** bleibt das zuletzt angezeigte Bild stehen.
5. **Given** die Übertragung bricht mitten im Bild ab, **When** der Rahmen das bemerkt, **Then**
   wird kein halbes Bild angezeigt.
6. **Given** ein Rahmen ohne eingetragenen Key, **When** er aufwacht, **Then** verhält er sich wie
   die unveränderte open-picpak-Firmware.

---

### User Story 3 - Server steuert Schlafdauer, Taste weckt sofort (Priority: P2)

Der Rahmen schläft nach jedem Abruf genau so lange, wie der Server vorgibt (z. B. nachts bis zum
Morgen). Ein Druck auf die Taste weckt ihn sofort für einen Abruf.

**Why this priority**: Spart Batterie und erlaubt sofortige Aktualisierung; setzt Story 2 voraus.

**Independent Test**: Zeitplan in der Web-Oberfläche setzen; Konsolen-Log des Rahmens zeigt die vom
Server vorgegebene Schlafdauer; Tastendruck löst sofort einen Abruf aus.

**Acceptance Scenarios**:

1. **Given** der Server gibt 900 Sekunden vor, **When** der Rahmen fertig ist, **Then** schläft er
   900 Sekunden (± wenige Sekunden).
2. **Given** die Antwort enthält keine gültige Schlafdauer, **When** der Rahmen fertig ist, **Then**
   schläft er die konfigurierte Standarddauer.
3. **Given** der Rahmen schläft, **When** der Nutzer die Taste drückt, **Then** wacht er auf und
   ruft sofort ein Bild ab.

---

### User Story 4 - Firmware ohne lokale Toolchain bauen (Priority: P2)

Jeder Push in den Fork baut die Firmware automatisch; der Nutzer lädt die fertigen Dateien
herunter und flasht sie, ohne eine Entwicklungsumgebung installieren zu müssen.

**Why this priority**: Entspricht der Projektvorgabe „keine lokale Entwicklungsumgebung".

**Independent Test**: Push auf den Branch → Build grün → Download-Paket enthält alle zum Flashen
nötigen Dateien plus Prüfsummen.

**Acceptance Scenarios**:

1. **Given** ein Push auf den Firmware-Branch, **When** der Build durchläuft, **Then** steht ein
   Download-Paket mit allen Flash-Dateien, Prüfsummen und der Firmware-Version bereit.
2. **Given** ein Fehler im Code, **When** der Build läuft, **Then** schlägt er sichtbar fehl, und
   die vorhandenen Host-Unit-Tests laufen mit.

---

### Edge Cases

- WLAN nicht erreichbar → kein Abruf, altes Bild bleibt, Standard-Schlafdauer.
- Server antwortet mit falscher Bildgröße → verwerfen, altes Bild bleibt.
- Schlafdauer außerhalb 60 s … 24 h → auf diesen Bereich begrenzen.
- Batterie fast leer → die vorhandene Niedrig-Akku-Logik der Firmware hat Vorrang.
- Key enthält Tippfehler → Server antwortet „nicht berechtigt", Konsole/Log zeigt das verständlich.
- Rahmen bleibt per USB angeschlossen (Entwicklung) → Abrufe laufen weiter, Konsole bleibt erreichbar.
- Backup-Datei unvollständig oder für einen anderen Rahmen → Wiederherstellung verweigern.

## Requirements *(mandatory)*

### Functional Requirements

**Flashen & Wiederherstellung**

- **FR-001**: Vor dem ersten Flashen MUSS ein vollständiges Backup des Rahmenspeichers erstellt und
  durch zweimaliges Auslesen verifiziert werden.
- **FR-002**: Das Flashen DARF die Werksdaten des Rahmens (Funk-Kalibrierung, MAC, Seriennummer)
  niemals löschen oder überschreiben.
- **FR-003**: Das Flash-Werkzeug MUSS das Flashen verweigern, wenn für den angeschlossenen Rahmen kein
  verifiziertes Backup existiert.
- **FR-004**: Ein Backup MUSS sich nur auf genau den Rahmen zurückspielen lassen, von dem es stammt.

**Einrichtung**

- **FR-005**: Über die USB-Konsole MÜSSEN sich WLAN, Server-Adresse und API-Key setzen lassen; alle
  Werte bleiben über Neustarts und Tiefschlaf erhalten.
- **FR-006**: Der API-Key DARF in Konsolenausgaben und Logs nur gekürzt erscheinen.
- **FR-007**: Ohne gesetzten Key MUSS sich die Firmware wie die unveränderte open-picpak-Firmware
  verhalten.

**Abruf & Anzeige**

- **FR-008**: Bei jedem Aufwachen mit Netzverbindung MUSS der Rahmen genau einen Bildabruf beim
  Server durchführen und dabei Key, Kennung des zuletzt angezeigten Bildes, Batteriespannung und
  Firmware-Version mitsenden (gemäß `specs/001-frame-management/contracts/device-api.md`).
- **FR-009**: Nur ein vollständig und fehlerfrei empfangenes Bild (genau 30 000 Byte) DARF angezeigt
  werden; danach MUSS sich der Rahmen dessen Kennung dauerhaft merken.
- **FR-010**: Bei „unverändert", „kein Bild", „nicht berechtigt", „gedrosselt" oder Fehlern MUSS das
  zuletzt angezeigte Bild unverändert stehen bleiben.
- **FR-011**: Die empfangenen Bilddaten MÜSSEN ohne Umrechnung angezeigt werden.

**Schlaf & Wecken**

- **FR-012**: Der Rahmen MUSS die vom Server vorgegebene Schlafdauer verwenden, begrenzt auf
  60 Sekunden bis 24 Stunden; ohne gültige Vorgabe gilt die konfigurierte Standarddauer.
- **FR-013**: Die Taste MUSS den Rahmen aus dem Schlaf wecken und einen sofortigen Abruf auslösen.

**Build & Lizenz**

- **FR-014**: Jeder Push auf den Firmware-Branch MUSS automatisch bauen, die vorhandenen Host-Tests
  ausführen und ein Download-Paket mit Flash-Dateien, Prüfsummen und Version bereitstellen.
- **FR-015**: Geänderte und neue Firmware-Dateien MÜSSEN unter MPL-2.0 bleiben, Copyright-Hinweise
  erhalten; keine Hersteller-Firmware, Backups oder Geräte-Kennungen im Repository.

### Key Entities

- **Rahmen-Backup**: vollständige Speicherkopie eines bestimmten Rahmens, mit Prüfsumme und
  Gerätekennung (MAC); liegt nur lokal beim Nutzer.
- **Firmware-Paket**: Flash-Dateien eines Builds, Prüfsummen, Versionsnummer.
- **Rahmen-Einstellungen**: WLAN, Server-Adresse, API-Key, Kennung des zuletzt angezeigten Bildes,
  Standard-Schlafdauer (im Rahmen dauerhaft gespeichert).

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Beide Rahmen sind geflasht, und für jeden existiert ein verifiziertes Backup; kein
  Rahmen verliert seine Werksdaten.
- **SC-002**: Ein in der Web-Oberfläche zugeordnetes Testbild erscheint auf dem Rahmen pixelgenau
  wie in der Vorschau (Ausrichtung, alle 4 Farben, Eckmarkierungen).
- **SC-003**: Bei unverändertem Bild findet kein Neuzeichnen statt (kein ~20-s-Flackern).
- **SC-004**: Die Schlafdauer des Rahmens weicht höchstens 5 % von der Server-Vorgabe ab.
- **SC-005**: Ein Rahmen ist in unter 10 Minuten vom Auspacken bis zum ersten Server-Bild
  eingerichtet (Backup, Flashen, Konsole), sobald die Anleitung vorliegt.
- **SC-006**: Nach Abnahme auf dev laufen beide Rahmen 24 Stunden gegen prod ohne Hänger, und die
  Web-Oberfläche zeigt für beide „in Ordnung".

## Assumptions

- Beide Rahmen sind PicPak 4,2″ mit ESP32-C3 und Panel `0x060401`, wie in open-picpak dokumentiert.
- Der Nutzer kann am Steam Deck per USB auf den Rahmen zugreifen (Zugriffsrechte auf serielle Geräte
  sind vorhanden); das Flash-Werkzeug wird ohne Systemänderung installiert.
- Builds laufen ausschließlich in GitHub Actions; lokal gibt es keine Firmware-Toolchain.
- Backups bleiben lokal beim Nutzer (außerhalb jedes Repositorys), da sie gerätespezifische Daten
  enthalten.
- Server-Seite ist fertig (Spec 001) und unverändert; die Firmware richtet sich nach deren Contract.
- Die vorhandenen open-picpak-Funktionen (WLAN-Verbindung, Tiefschlaf, Taste, Recovery-Schutz,
  Niedrig-Akku-Logik, Konsole) werden weiterverwendet und nicht neu gebaut.
- Nicht Teil: Over-the-Air-Updates, Pixel-Editor (Spec 002), Einrichtung per Bluetooth/QR-Code.
