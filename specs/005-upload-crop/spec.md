# Feature Specification: Bildausschnitt beim Hochladen wählen

**Feature Branch**: `005-upload-crop`

**Created**: 2026-11-12

**Status**: Abgeschlossen (2026-11-12, prod)

**Input**: User description: "Beim Hochladen eines Bildes einen Ausschnitt im Seitenverhältnis des
Rahmens bestimmen: per Pinch-Zoom die Zoomstufe und per Verschieben die Position, damit Bilder
ausgerichtet werden können, weil die meisten Bilder nicht passen. Gern mit einer vorgefertigten
Komponente. Das passiert vor dem Dithering; man kann auch einpassen, der Rest wird weiß aufgefüllt
(und kann danach im Editor gestaltet werden)."

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Ausschnitt per Finger festlegen (Priority: P1)

Der Nutzer wählt auf dem Handy ein Foto aus. Statt sofort hochzuladen, öffnet sich eine Ansicht mit
einem festen Rahmen im Seitenverhältnis des Displays (4:3). Mit zwei Fingern zoomt er hinein oder
heraus, mit einem Finger verschiebt er das Bild, bis der gewünschte Ausschnitt im Rahmen liegt. Erst
mit „Übernehmen" wird das Bild hochgeladen und genau dieser Ausschnitt aufbereitet (Farben, Dithering).

**Why this priority**: Kern des Wunsches; die meisten Fotos haben ein anderes Seitenverhältnis.

**Independent Test**: Hochformat-Foto wählen, auf ein Gesicht im oberen Drittel zoomen und
verschieben, übernehmen → die Vorschau zeigt genau diesen Ausschnitt.

**Acceptance Scenarios**:

1. **Given** der Nutzer hat ein Bild gewählt, **When** die Ausschnitt-Ansicht erscheint, **Then** ist
   das Bild so groß dargestellt, dass es den 4:3-Rahmen gerade ausfüllt, und mittig ausgerichtet.
2. **Given** die Ausschnitt-Ansicht, **When** der Nutzer mit zwei Fingern spreizt/zusammenzieht,
   **Then** ändert sich die Zoomstufe flüssig um den Mittelpunkt der Finger.
3. **Given** die Ausschnitt-Ansicht, **When** er mit einem Finger zieht, **Then** verschiebt sich das
   Bild unter dem Rahmen.
4. **Given** ein gewählter Ausschnitt, **When** er „Übernehmen" tippt, **Then** entspricht das
   aufbereitete Bild (400×300) genau dem Inhalt des Rahmens.
5. **Given** die Ausschnitt-Ansicht, **When** er „Abbrechen" tippt, **Then** wird nichts hochgeladen.

---

### User Story 2 - Einpassen mit weißem Rand (Priority: P1)

Der Nutzer möchte das ganze Bild sehen statt eines Ausschnitts. Er zoomt heraus, bis das Bild
kleiner als der Rahmen ist; die freien Bereiche erscheinen weiß. Optional tippt er „Einpassen", um
das Bild automatisch vollständig und mittig in den Rahmen zu setzen.

**Why this priority**: Ausdrücklicher Wunsch („einpassen, Rest weiß"); Grundlage für Gestaltung im Editor.

**Independent Test**: Hochformat-Foto, „Einpassen" → aufbereitetes Bild zeigt das ganze Foto mittig,
links und rechts weiße Streifen; danach im Editor die Streifen mit Kacheln gestalten.

**Acceptance Scenarios**:

1. **Given** die Ausschnitt-Ansicht, **When** der Nutzer weiter herauszoomt als „Rahmen gefüllt",
   **Then** ist das erlaubt, und die freie Fläche wird weiß dargestellt.
2. **Given** „Einpassen" wird getippt, **Then** ist das ganze Bild sichtbar, mittig, maximal groß.
3. **Given** „Füllen" wird getippt, **Then** füllt das Bild den Rahmen wieder vollständig (mittig).
4. **Given** ein Bild mit weißen Rändern, **When** es übernommen wird, **Then** sind die Ränder im
   Ergebnis reines Weiß (kein Rauschen durch das Dithering).

---

### User Story 3 - Sichtbaren Bereich berücksichtigen (Priority: P2)

Im Rahmen der Ausschnitt-Ansicht ist markiert, welche Randstreifen der Gehäuserahmen des PicPak
verdeckt (links und rechts je ca. 10 px von 400), damit wichtige Motivteile nicht dort landen.

**Why this priority**: Erkenntnis aus der Hardware-Abnahme (Spec 003); verbessert das Ergebnis, ist
aber nicht zwingend.

**Independent Test**: Ansicht öffnen → schmale Streifen links/rechts sind abgedunkelt beschriftet.

**Acceptance Scenarios**:

1. **Given** die Ausschnitt-Ansicht, **Then** sind die verdeckten Randstreifen erkennbar markiert.

---

### User Story 4 - Ausschnitt nachträglich ändern (Priority: P2)

In der Bildbibliothek kann der Nutzer bei einem Bild „Ausschnitt ändern" wählen; die Ansicht öffnet
sich mit dem Originalbild und dem zuletzt gewählten Ausschnitt. Nach „Übernehmen" wird neu aufbereitet.

**Why this priority**: Korrekturen ohne erneutes Hochladen; setzt Story 1 voraus.

**Independent Test**: Bild mit Ausschnitt hochladen, „Ausschnitt ändern", leicht verschieben,
übernehmen → Vorschau entsprechend geändert; Original unverändert gespeichert.

**Acceptance Scenarios**:

1. **Given** ein hochgeladenes Bild, **When** „Ausschnitt ändern" geöffnet wird, **Then** zeigt die
   Ansicht das Original mit dem bisherigen Ausschnitt.
2. **Given** ein im Editor bearbeitetes Bild, **When** ein neuer Ausschnitt übernommen werden soll,
   **Then** wird vorher gewarnt, dass die Bearbeitungen verloren gehen, und erst nach Bestätigung
   neu aufbereitet.

---

### User Story 5 - Bilder duplizieren und umbenennen (Priority: P2)

Damit der Nutzer verschiedene Versionen eines Bildes aufbewahren kann (z. B. anderer Ausschnitt,
andere Pixel-Bearbeitung), kann er jedes Bild in der Bibliothek duplizieren und umbenennen. Im
Editor kann er den aktuellen Stand außerdem „als Kopie speichern", ohne das Ausgangsbild zu ändern.

**Why this priority**: Nutzerwunsch vor dem Gesamttest; ergänzt Editor (Spec 002) und Ausschnitt.

**Independent Test**: Bild duplizieren → zweites Bild „… (Kopie)" mit identischer Vorschau, eigenem
Ausschnitt und eigenen Kacheln; Kopie umbenennen, bearbeiten → Ausgangsbild unverändert.

**Acceptance Scenarios**:

1. **Given** ein Bild, **When** der Nutzer „Duplizieren" wählt, **Then** entsteht ein neues Bild mit
   Titel „<Titel> (Kopie)", gleichem Original, Ausschnitt, Dithering, Kachelstand und Kennzeichen
   „bearbeitet"; es ist keinem Rahmen zugeordnet.
2. **Given** ein Bild, **When** der Nutzer einen neuen Namen speichert (1–128 Zeichen), **Then**
   erscheint er überall (Bibliothek, Playlists, Editor); leere Namen werden abgelehnt.
3. **Given** ungespeicherte Änderungen im Editor, **When** er „Als Kopie speichern" wählt, **Then**
   entsteht ein neues Bild mit genau diesem Stand, das Ausgangsbild bleibt unverändert, und der
   Editor arbeitet danach mit der Kopie weiter.
4. **Given** Kopie und Ausgangsbild, **When** eines davon gelöscht oder geändert wird, **Then** bleibt
   das andere unverändert (keine gemeinsam genutzten Dateien).

### Edge Cases

- Sehr großes Foto (z. B. 48 MP vom Handy) → die Ansicht bleibt flüssig; das Upload-Limit (20 MB,
  40 MP) gilt weiter, mit verständlicher Meldung.
- Handyfoto mit Drehungs-Info (EXIF) → die Ansicht zeigt das Bild richtig herum, und der gewählte
  Ausschnitt bezieht sich auf das richtig gedrehte Bild.
- Bild komplett aus dem Rahmen geschoben → erlaubt, Ergebnis ist entsprechend weiß; oder Verhinderung,
  dass das Bild den Rahmen ganz verlässt (mindestens ein Teil bleibt sichtbar).
- Extreme Zoomstufen → Grenzen: maximal 1 Bildpixel auf ≈ 8 Rahmenpixel vergrößert, minimal so klein,
  dass das ganze Bild 10 % der Rahmenbreite einnimmt.
- Desktop ohne Touch → Mausrad/Regler zum Zoomen, Ziehen mit der Maus.
- Abbruch oder Seitenwechsel während des Uploads → kein halbes Bild in der Bibliothek.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: Nach der Dateiauswahl MUSS vor dem Hochladen eine Ausschnitt-Ansicht mit festem Rahmen im
  Seitenverhältnis 4:3 erscheinen.
- **FR-002**: Zoom MUSS per Zwei-Finger-Geste (und am Desktop per Mausrad oder Regler), Verschieben
  per Ziehen möglich sein.
- **FR-003**: Die Ansicht MUSS mit „Rahmen füllen, mittig" starten und Schaltflächen „Füllen" und
  „Einpassen" anbieten.
- **FR-004**: Herauszoomen unter „Rahmen füllen" MUSS erlaubt sein; nicht vom Bild bedeckte Fläche
  wird im Ergebnis reines Weiß.
- **FR-005**: Der gewählte Ausschnitt MUSS vor Farbreduktion und Dithering angewendet werden; das
  Ergebnis (400×300) entspricht dem Rahmeninhalt.
- **FR-006**: Weiße Füllflächen DÜRFEN im Ergebnis keine Dithering-Störpixel enthalten.
- **FR-007**: Das Original und der gewählte Ausschnitt MÜSSEN gespeichert werden, sodass der Ausschnitt
  später geändert und ein Bild mit anderem Dithering neu aufbereitet werden kann, ohne den Ausschnitt
  zu verlieren.
- **FR-008**: Die vom Gehäuse verdeckten Randstreifen MÜSSEN in der Ansicht markiert sein.
- **FR-009**: „Ausschnitt ändern" MUSS für jedes Bild mit Original verfügbar sein; bei bearbeiteten
  Bildern nur nach Bestätigung (Bearbeitungen gehen verloren).
- **FR-010**: Die Ansicht MUSS auf dem Handy im Hochformat (ab 360 px Breite) ohne horizontales
  Scrollen bedienbar sein; Bedienelemente ≥ ca. 40 px.
- **FR-011**: Ausschnitt-Werte MÜSSEN serverseitig geprüft werden (gültiger Bereich, Grenzen aus den
  Edge Cases); ungültige Werte werden abgelehnt.
- **FR-012**: Die Auswahl der Dithering-Art bleibt beim Hochladen erhalten; die bisherige Auswahl
  „zuschneiden/einpassen" wird durch die Ausschnitt-Ansicht ersetzt.
- **FR-013**: Jedes Bild MUSS duplizierbar sein (vollständige, unabhängige Kopie inkl. Original,
  Ausschnitt, Kachelstand, Kennzeichen „bearbeitet"; ohne Rahmen-Zuordnung).
- **FR-014**: Jedes Bild MUSS umbenennbar sein (1–128 Zeichen, sicher angezeigt).
- **FR-015**: Der Editor MUSS „Als Kopie speichern" anbieten; das Ausgangsbild bleibt unverändert.

### Key Entities

- **Bild** (erweitert): zusätzlich der gewählte Ausschnitt (Position und Zoomstufe bezogen auf das
  richtig gedrehte Original).
- **Ausschnitt**: Rechteck im Seitenverhältnis 4:3 relativ zum Original; darf über das Original
  hinausragen (→ Weiß).

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Ein Foto lässt sich auf dem Handy in unter 30 Sekunden auswählen, ausrichten und
  hochladen.
- **SC-002**: Das aufbereitete Bild weicht in Lage und Größe des Motivs höchstens 1 Pixel (bei
  400×300) vom gewählten Rahmeninhalt ab.
- **SC-003**: Weiße Füllflächen enthalten 0 nicht-weiße Pixel.
- **SC-004**: Die Ausschnitt-Ansicht reagiert auf Gesten ohne spürbare Verzögerung, auch bei
  Handyfotos mit 12–48 MP.
- **SC-005**: „Ausschnitt ändern" stellt den zuletzt gewählten Ausschnitt exakt wieder her.

## Assumptions

- Für die Ausschnitt-Ansicht wird – wie vom Nutzer gewünscht – bevorzugt eine bewährte, frei
  lizenzierte Komponente verwendet, sofern sie die Projektregeln (keine externen Server zur Laufzeit,
  strenge Sicherheitsrichtlinie, kleine Abhängigkeiten) erfüllt; sonst eine schlanke Eigenlösung.
- Kein Drehen und kein freies Seitenverhältnis: der Rahmen ist immer 4:3 (Panelformat).
- Bestehende Bilder ohne gespeicherten Ausschnitt bekommen den Ausschnitt, der ihrem bisherigen
  Modus entspricht („zuschneiden" = Füllen mittig, „einpassen" = Einpassen mittig).
- Der Server schneidet aus dem Original (nicht der Browser), damit Qualität und Ergebnis
  reproduzierbar sind; der Browser überträgt nur das Original und die Ausschnitt-Werte.
- Gestaltung der weißen Flächen erfolgt danach im Pixel-Editor (Spec 002); nicht Teil dieser Spec.
