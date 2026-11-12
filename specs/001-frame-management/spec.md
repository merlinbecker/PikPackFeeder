# Feature Specification: Rahmen-Verwaltung und Bildauslieferung

**Feature Branch**: `001-frame-management`

**Created**: 2026-11-12

**Status**: Abgeschlossen (2026-11-12, live auf picpack.meconbe.de)

**Input**: User description: "Rahmen-Verwaltung und Bildauslieferung (Spec 1). Ein einzelner Admin-Nutzer
meldet sich an der öffentlich erreichbaren Web-Oberfläche an. Er kann einen neuen PicPak-Rahmen
registrieren; dabei erzeugt der Server einen geräteeigenen API-Key … Bilder hochladen, auf
400×300 / 4 Farben aufbereiten, Rahmen zuordnen inkl. Reihenfolge, Zeitplan für die Meldungen,
Server teilt dem Rahmen die nächste Meldezeit mit … Nicht Teil: Pixel-Editor, Mehrbenutzerbetrieb,
Firmware-Anpassung selbst."

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Rahmen registrieren und sicher verbinden (Priority: P1)

Der Admin meldet sich an der Web-Oberfläche an, legt einen neuen Rahmen mit einem Namen an (z. B.
„Büro") und bekommt dafür einen API-Key angezeigt, den er auf den Rahmen überträgt. Ab dann meldet
sich der Rahmen mit diesem Key beim Server. In der Übersicht sieht der Admin pro Rahmen, wann er sich
zuletzt gemeldet hat und – falls übermittelt – den Batteriestand.

**Why this priority**: Ohne sicher registrierten Rahmen kann nichts ausgeliefert werden; das ist das
Fundament aller weiteren Funktionen und der wichtigste Sicherheitsbaustein.

**Independent Test**: Rahmen anlegen, Key mit dem Geräte-Simulator verwenden, Meldung erscheint in
der Übersicht; mit falschem oder widerrufenem Key wird die Meldung abgewiesen.

**Acceptance Scenarios**:

1. **Given** der Admin ist nicht angemeldet, **When** er eine Verwaltungsseite aufruft, **Then**
   wird er zur Anmeldung geleitet und sieht keine Rahmen- oder Bilddaten.
2. **Given** der Admin ist angemeldet, **When** er einen Rahmen „Büro" anlegt, **Then** wird ein
   neuer API-Key genau einmal im Klartext angezeigt und ist danach nicht mehr abrufbar.
3. **Given** ein registrierter Rahmen, **When** er sich mit seinem gültigen Key meldet, **Then**
   aktualisiert die Übersicht „zuletzt gemeldet" (und Batteriestand, falls übermittelt).
4. **Given** ein Key wurde widerrufen oder neu erzeugt, **When** sich ein Gerät mit dem alten Key
   meldet, **Then** wird die Meldung abgewiesen und es werden keine Bilddaten ausgeliefert.
5. **Given** ein Rahmen wird gelöscht, **When** sich ein Gerät mit dessen Key meldet, **Then** wird
   es abgewiesen.

---

### User Story 2 - Bilder hochladen und als Rahmen-Vorschau sehen (Priority: P1)

Der Admin lädt ein Foto hoch. Der Server bewahrt das Original auf und erzeugt eine Version im
Panel-Format: 400×300 Pixel, ausschließlich Schwarz, Weiß, Rot und Gelb, mit passendem Zuschnitt und
Dithering. Die Vorschau zeigt pixelgenau, was der Rahmen anzeigen wird.

**Why this priority**: Ohne aufbereitete Bilder gibt es nichts zum Ausliefern; die Vorschau
verhindert Überraschungen bei einem Refresh von ~20 Sekunden.

**Independent Test**: Bild hochladen, Vorschau prüfen: exakt 400×300, nur die 4 Palettenfarben;
erneute Konvertierung desselben Originals mit denselben Einstellungen ergibt eine identische Ausgabe.

**Acceptance Scenarios**:

1. **Given** der Admin ist angemeldet, **When** er ein JPEG oder PNG hochlädt, **Then** erscheint es
   in der Bildbibliothek mit einer Vorschau im Panel-Format.
2. **Given** ein hochgeladenes Querformat-Foto mit anderem Seitenverhältnis, **When** es aufbereitet
   wird, **Then** wird es mittig auf 4:3 zugeschnitten und füllt die Fläche ohne Verzerrung.
3. **Given** ein Hochformat-Foto, **When** es aufbereitet wird, **Then** kann der Admin zwischen
   „zuschneiden" und „einpassen mit Rand (weiß)" wählen.
4. **Given** eine Datei, die kein unterstütztes Bild ist oder das Größenlimit überschreitet,
   **When** sie hochgeladen wird, **Then** wird sie mit einer verständlichen Meldung abgelehnt.
5. **Given** ein Bild in der Bibliothek, **When** der Admin es löscht, **Then** verschwindet es aus
   allen Playlists und wird keinem Rahmen mehr ausgeliefert.

---

### User Story 3 - Bilder Rahmen zuordnen und Reihenfolge festlegen (Priority: P2)

Der Admin wählt für jeden Rahmen, welche Bilder er zeigen soll, und in welcher Reihenfolge. Ein Bild
kann mehreren Rahmen zugeordnet sein. Der Rahmen zeigt die Bilder der Reihe nach und beginnt nach dem
letzten wieder von vorn.

**Why this priority**: Das ist der eigentliche Nutzen für zwei und mehr Rahmen, setzt aber Story 1
und 2 voraus.

**Independent Test**: Zwei Rahmen mit unterschiedlichen Playlists anlegen; der Simulator ruft für
jeden Rahmen die Bilder ab und erhält jeweils genau dessen Bilder in der festgelegten Reihenfolge.

**Acceptance Scenarios**:

1. **Given** Rahmen „Büro" mit Playlist [A, B, C] und Wechselintervall „stündlich", **When** sich
   der Rahmen innerhalb derselben Stunde mehrfach meldet, **Then** wird A nicht erneut übertragen;
   **When** die Stunde um ist und ein Bildwechsel fällig ist, **Then**
   bekommt der Rahmen das nächste Bild in dieser Reihenfolge; nach C folgt wieder A.
2. **Given** der Admin ändert die Reihenfolge, **When** sich der Rahmen das nächste Mal meldet,
   **Then** gilt die neue Reihenfolge.
3. **Given** das aktuell angezeigte Bild hat sich seit der letzten Meldung nicht geändert,
   **When** sich der Rahmen meldet, **Then** werden keine Bilddaten erneut übertragen.
4. **Given** ein Rahmen mit leerer Playlist, **When** er sich meldet, **Then** bekommt er kein neues
   Bild und behält das zuletzt angezeigte.
5. **Given** Rahmen „Büro" und „Küche", **When** sich „Küche" meldet, **Then** kann es niemals ein
   Bild erhalten, das nur „Büro" zugeordnet ist.
6. **Given** Wechselintervall „nur manuell", **When** der Admin „nächstes Bild" auslöst, **Then**
   bekommt der Rahmen bei seiner nächsten Meldung das nächste Bild.

---

### User Story 4 - Zeitplan für Meldungen (Batterie sparen) (Priority: P2)

Der Admin legt pro Rahmen fest, zu welchen Zeiten sich der Rahmen meldet, z. B. werktags 7–19 Uhr
alle 15 Minuten und sonst gar nicht. Der Server sagt dem Rahmen bei jeder Meldung, in wie vielen
Sekunden er sich das nächste Mal melden soll. Außerhalb der aktiven Zeiten schläft der Rahmen bis
zum Beginn des nächsten aktiven Zeitfensters.

**Why this priority**: Spart Batterie erheblich, ist aber für die Grundfunktion nicht zwingend
(ohne Zeitplan gilt ein Standardintervall).

**Independent Test**: Zeitplan setzen, Simulator mit verschiedenen simulierten Uhrzeiten melden
lassen und den zurückgegebenen Wert für die nächste Meldung prüfen.

**Acceptance Scenarios**:

1. **Given** Zeitplan „Mo–Fr 07:00–19:00 alle 15 min", **When** sich der Rahmen Di 10:00 meldet,
   **Then** lautet die Antwort „nächste Meldung in 900 s".
2. **Given** derselbe Zeitplan, **When** sich der Rahmen Di 18:55 meldet, **Then** wird er zu
   Beginn des nächsten Fensters (Mi 07:00) wieder geweckt – bzw. bei mehr als 24 h Abstand nach
   24 h, wo er erneut auf das nächste Fenster vertröstet wird.
3. **Given** derselbe Zeitplan, **When** sich der Rahmen Fr 19:30 meldet, **Then** liegt keine
   Antwort über 24 h und spätestens Mo 07:00 ist der Rahmen wieder im 15-Minuten-Takt.
4. **Given** kein Zeitplan konfiguriert, **When** sich der Rahmen meldet, **Then** gilt das
   Standardintervall.
5. **Given** jede beliebige Konfiguration, **When** der Server antwortet, **Then** liegt der
   Wert für die nächste Meldung immer zwischen 60 Sekunden und 24 Stunden.

---

### Edge Cases

- Rahmen meldet sich mit fehlendem, falsch formatiertem, unbekanntem oder widerrufenem Key →
  Abweisung ohne Hinweis, ob der Key existiert; es werden keine Bild- oder Rahmendaten offenbart.
- Wiederholte fehlgeschlagene Anmeldeversuche (Admin-Login oder Geräte-Key) → Drosselung.
- Rahmen meldet sich gar nicht mehr (Akku leer, WLAN weg) → die Übersicht macht sichtbar, dass die
  letzte Meldung deutlich länger zurückliegt als erwartet.
- Bild wird gelöscht, während es gerade das „aktuelle" Bild eines Rahmens ist → bei der nächsten
  Meldung bekommt der Rahmen das nächste gültige Bild der Playlist (oder keines bei leerer Playlist).
- Zeitplan mit Mitternachts-Überlauf (z. B. 22:00–02:00) und Umstellung Sommer-/Winterzeit →
  Meldezeiten werden in der eingestellten Zeitzone korrekt berechnet.
- Sehr große oder sehr kleine Bilder (z. B. 50×50 px) → werden trotzdem auf 400×300 gebracht.
- Bild mit Transparenz (PNG) → transparente Bereiche werden als Weiß dargestellt.
- Bild mit EXIF-Drehung (Handyfoto) → wird richtig herum aufbereitet.

## Requirements *(mandatory)*

### Functional Requirements

**Admin-Zugang**

- **FR-001**: Das System MUSS alle Verwaltungsfunktionen hinter einer Admin-Anmeldung schützen.
- **FR-002**: Das System MUSS genau einen Admin-Zugang unterstützen, der bei der Ersteinrichtung
  angelegt wird; Rahmen und Bilder MÜSSEN dennoch einem Eigentümer zugeordnet sein, damit
  Mehrbenutzerbetrieb später möglich bleibt.
- **FR-003**: Das System MUSS fehlgeschlagene Anmeldeversuche drosseln und Sitzungen nach
  Inaktivität beenden.

**Rahmen & Schlüssel**

- **FR-004**: Der Admin MUSS Rahmen anlegen, umbenennen und löschen können.
- **FR-005**: Beim Anlegen MUSS das System einen zufälligen, rahmeneigenen API-Key erzeugen, der
  genau einmal im Klartext angezeigt wird; gespeichert wird nur ein nicht umkehrbarer Hash.
- **FR-006**: Der Admin MUSS den Key eines Rahmens widerrufen und einen neuen erzeugen können; der
  alte Key MUSS danach sofort ungültig sein.
- **FR-007**: Das System MUSS Gerätemeldungen ohne gültigen Key abweisen, ohne preiszugeben, ob ein
  Key existiert oder widerrufen wurde.
- **FR-008**: Das System MUSS je Rahmen den Zeitpunkt der letzten Meldung speichern und anzeigen,
  außerdem Batteriestand und Firmware-Version, falls der Rahmen sie übermittelt.
- **FR-009**: Die Übersicht MUSS kennzeichnen, wenn ein Rahmen sich deutlich später als erwartet
  meldet (überfällig), basierend auf seinem Zeitplan.

**Bilder**

- **FR-010**: Der Admin MUSS JPEG- und PNG-Dateien bis zu einer festgelegten Maximalgröße hochladen
  können; andere Dateien MÜSSEN abgelehnt werden.
- **FR-011**: Das System MUSS das Original aufbewahren und daraus eine Panel-Version mit exakt
  400×300 Pixeln und ausschließlich den Farben Schwarz, Weiß, Rot und Gelb erzeugen.
- **FR-012**: Die Aufbereitung MUSS EXIF-Drehung berücksichtigen, Transparenz als Weiß behandeln,
  mittig auf 4:3 zuschneiden (Standard) oder wahlweise mit weißem Rand einpassen und ein Dithering
  anwenden.
- **FR-013**: Die Aufbereitung MUSS deterministisch sein: gleiches Original und gleiche Einstellungen
  ergeben eine bitgleiche Panel-Version.
- **FR-014**: Die Vorschau in der Web-Oberfläche MUSS exakt die Panel-Version zeigen
  (pixelgenau, ohne Glättung).
- **FR-015**: Der Admin MUSS Bilder löschen können; gelöschte Bilder werden keinem Rahmen mehr
  ausgeliefert.

**Zuordnung & Auslieferung**

- **FR-016**: Der Admin MUSS pro Rahmen eine geordnete Liste von Bildern (Playlist) pflegen können:
  hinzufügen, entfernen, umsortieren. Ein Bild KANN in mehreren Playlists vorkommen.
- **FR-017**: Ist ein Bildwechsel fällig, MUSS der Rahmen das nächste Bild seiner Playlist erhalten;
  nach dem letzten folgt wieder das erste.
- **FR-018**: Der Bildwechsel MUSS nach einem pro Rahmen einstellbaren Wechselintervall erfolgen
  (z. B. stündlich, täglich oder „nur manuell"), unabhängig vom Meldeintervall. Meldungen zwischen
  zwei Wechseln liefern nur dann neue Bilddaten, wenn sich das aktuelle Bild geändert hat (z. B.
  durch Umsortieren oder Löschen). Der Admin MUSS einen Rahmen zusätzlich manuell zum nächsten Bild
  weiterschalten können; das wirkt bei der nächsten Meldung.
- **FR-019**: Hat sich das für den Rahmen bestimmte Bild seit seiner letzten Meldung nicht geändert,
  MUSS das System auf eine erneute Übertragung der Bilddaten verzichten.
- **FR-020**: Ein Rahmen DARF ausschließlich Bilder seiner eigenen Playlist erhalten.
- **FR-021**: Die ausgelieferten Bilddaten MÜSSEN im nativen Panel-Format vorliegen, sodass der
  Rahmen sie ohne Umrechnung anzeigen kann.

**Zeitplan**

- **FR-022**: Der Admin MUSS pro Rahmen einen Wochen-Zeitplan festlegen können: aktive Zeitfenster
  je Wochentag (auch über Mitternacht) und ein Meldeintervall innerhalb der Fenster.
- **FR-023**: Jede Antwort an einen Rahmen MUSS die Anzahl Sekunden bis zur nächsten Meldung
  enthalten, begrenzt auf 60 Sekunden bis 24 Stunden.
- **FR-024**: Außerhalb aktiver Zeitfenster MUSS die nächste Meldung auf den Beginn des nächsten
  Fensters gelegt werden (bzw. 24 h, falls dieser weiter entfernt ist).
- **FR-025**: Ohne Zeitplan MUSS ein Standardintervall von 15 Minuten gelten.
- **FR-026**: Zeitpläne MÜSSEN in einer einstellbaren Zeitzone (Standard: Europe/Berlin) inkl.
  Sommer-/Winterzeit ausgewertet werden.

### Key Entities

- **Nutzer (Admin)**: Person, die sich an der Web-Oberfläche anmeldet; besitzt Rahmen und Bilder.
  Vorerst genau einer.
- **Rahmen**: ein physischer PicPak; Name, Eigentümer, Key-Hash, Status des Keys, letzte Meldung,
  Batteriestand, Firmware-Version, Zeitplan, Wechselintervall, aktuelle Position in der Playlist,
  Zeitpunkt des letzten Bildwechsels.
- **API-Key**: Geheimnis eines Rahmens; nur als Hash gespeichert; aktiv oder widerrufen.
- **Bild**: Original (hochgeladene Datei), Aufbereitungs-Einstellungen (Zuschnitt/Einpassen),
  Panel-Version (400×300, 4 Farben), Eigentümer, Hochladezeitpunkt.
- **Playlist-Eintrag**: Verknüpfung Rahmen ↔ Bild mit Position in der Reihenfolge.
- **Zeitplan**: je Rahmen; aktive Zeitfenster pro Wochentag, Meldeintervall, Zeitzone.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Der Admin kann einen neuen Rahmen in unter 2 Minuten anlegen und hat danach den Key
  zur Übertragung vorliegen.
- **SC-002**: 100 % der Meldungen mit ungültigem, widerrufenem oder fremdem Key erhalten keine
  Bilddaten (durch automatisierte Tests belegt).
- **SC-003**: Ein hochgeladenes Foto ist innerhalb von 10 Sekunden als Vorschau sichtbar.
- **SC-004**: Jede Panel-Version enthält exakt 400×300 Pixel und ausschließlich die 4 Panel-Farben
  (durch automatisierte Tests belegt).
- **SC-005**: Die Vorschau stimmt in 100 % der Pixel mit dem überein, was der Rahmen anzeigt.
- **SC-006**: Mit dem Zeitplan „werktags 7–19 Uhr alle 15 min" meldet sich ein Rahmen pro Woche
  höchstens ca. 250-mal statt 672-mal (Dauerbetrieb) – entsprechend weniger Batterieverbrauch.
- **SC-007**: Mindestens 10 Rahmen können parallel betrieben werden, ohne dass sich einer
  verspätet bedient fühlt (Antwort auf eine Meldung in unter 2 Sekunden).
- **SC-008**: Nach einer Änderung der Playlist zeigt der Rahmen spätestens bei der übernächsten
  Meldung im aktiven Zeitfenster die neue Reihenfolge.

## Assumptions

- Die Rahmen laufen mit der open-picpak-Firmware und haben WLAN-Zugang. **Abhängigkeit
  (außerhalb dieser Spec):** Die Firmware muss angepasst werden, sodass sie den API-Key im Header
  `Authorization` mitsendet, ein fertiges Panel-Bild (30 000 Byte, 2 Bit pro Pixel) abruft und den
  Wert für die nächste Meldung (`X-Next-Wake-Seconds`, bereits unterstützt) beachtet.
- Der Key wird beim Einrichten über die USB-Konsole des Rahmens eingetragen (zusammen mit WLAN-
  Daten und Server-Adresse); eine komfortablere Kopplung ist späteren Specs vorbehalten.
- Der Rahmen kann Batteriestand und Firmware-Version bei der Meldung mitschicken; fehlen sie, wird
  „unbekannt" angezeigt.
- Maximale Upload-Größe: 20 MB pro Datei; Bilder werden dauerhaft aufbewahrt, bis der Admin sie löscht.
- Standard-Zeitzone Europe/Berlin; Standard-Meldeintervall 15 Minuten; Standard-Wechselintervall
  stündlich. Ein fälliger Wechsel wird bei der nächsten Meldung im aktiven Zeitfenster ausgeführt.
- Der Server läuft öffentlich erreichbar und ausschließlich über HTTPS.
- Nicht Teil dieser Spec: Pixel-Editor (Spec 002), Mehrbenutzerbetrieb, Firmware-Anpassung,
  Inhalte wie Uhrzeit/Wetter, Kopplung per QR-Code/Bluetooth.
