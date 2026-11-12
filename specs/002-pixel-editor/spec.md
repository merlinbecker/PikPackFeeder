# Feature Specification: Kachel-Pixel-Editor (mobil, Hochformat)

**Feature Branch**: `002-pixel-editor`

**Created**: 2026-11-12

**Status**: Abgeschlossen (2026-11-12, prod)

**Input**: User description: "Pixel-Editor mit den 4 Farben des PicPak, mobil im Hochformat gut
bedienbar. Bilder bestehen aus Kacheln (festgelegt: 20×20 Pixel). Normalmodus: nur ganze Kacheln setzen, ausgewählt aus
einer nummerierten Liste unter dem Editor. Zoom-Modus: ein 10×10-Pixel-Fenster, in 5-Pixel-Schritten
nach oben/unten/links/rechts verschiebbar; Farbe aus den 4 wählen, Tippen setzt das Pixel, erneutes
Tippen entfernt es. Hochgeladene Bilder werden in Kacheln zerlegt; identische Kacheln (Prüfsumme)
werden nur einmal angelegt und per Index wiederverwendet. Das Kachel-Set gilt pro Bild; beim
Verlassen des Zooms wird auf Einzigartigkeit geprüft, sodass das Set nur genutzte Kacheln enthält.
Einzelne Kacheln können in einen globalen Pool (max. 16) gelegt werden, um sie zwischen Bildern
auszutauschen; ist er voll, muss man löschen."

## Clarifications

### Session 2026-11-12

- Q: Kachel-Set global oder pro Bild? → A: **Pro Bild.** Zusätzlich ein globaler Pool mit max. 16
  Kacheln zum Austausch zwischen Bildern; voll → erst löschen.
- Q: Wann wird auf doppelte Kacheln geprüft? → A: **Beim Verlassen des Zoom-Modus**; danach enthält
  das Set nur Kacheln, die im Bild tatsächlich vorkommen.
- Q: Pixel ändern in einer mehrfach vorkommenden Kachel? → A: **Nur diese Stelle** ändert sich.
- Q: „Pixel entfernen"? → A: **Auf Weiß setzen** (erneutes Tippen mit derselben Farbe).
- Q: Mobile UI? → A: **Editor mobil in dieser Spec**, übrige Seiten in Spec 004.
- Q: Kachelgröße? → A: **Kacheln 20×20 px** (Raster 20×15 = 300 Zellen), **Zoom-Fenster bleibt
  10×10 px** und wird in 5-px-Schritten verschoben (unabhängig von den Kachelgrenzen). Dithering ist
  davon unabhängig (passiert vorher auf dem ganzen Bild).

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Bild im Zoom pixelgenau nachbessern (Priority: P1)

Der Nutzer öffnet ein Bild aus der Bibliothek auf dem Handy im Hochformat, wechselt in den Zoom-Modus
und sieht einen 10×10-Pixel-Ausschnitt groß genug zum Antippen. Er wählt eine der 4 Farben, tippt
Pixel an (setzen) oder tippt ein Pixel derselben Farbe erneut an (wird weiß), verschiebt das Fenster
in 5-Pixel-Schritten und speichert. Der Rahmen zeigt danach genau dieses Ergebnis.

**Why this priority**: Kern des Wunsches „Finetuning oben im Backend".

**Independent Test**: Bild öffnen, im Zoom einige Pixel ändern, speichern → Vorschau und das vom
Rahmen abgerufene Bild enthalten exakt diese Pixel.

**Acceptance Scenarios**:

1. **Given** ein Bild im Editor, **When** der Nutzer in den Zoom-Modus wechselt, **Then** sieht er
   10×10 Pixel als gut antippbares Raster, die 4 Farben zur Auswahl und vier Pfeile zum Verschieben.
2. **Given** Farbe Rot gewählt, **When** er ein weißes Pixel antippt, **Then** wird es rot.
3. **Given** Farbe Rot gewählt, **When** er ein rotes Pixel antippt, **Then** wird es weiß.
4. **Given** Farbe Gelb gewählt, **When** er ein rotes Pixel antippt, **Then** wird es gelb.
5. **Given** das Fenster steht bei x=0, **When** er „rechts" tippt, **Then** steht es bei x=5; am
   Bildrand lässt es sich nicht weiter verschieben (x max. 390, y max. 290).
6. **Given** Änderungen, **When** er speichert, **Then** erhält der Rahmen beim nächsten Abruf das
   geänderte Bild; ohne Speichern bleibt das alte Bild aktiv.

---

### User Story 2 - Bilder aus Kacheln zusammensetzen (Priority: P1)

Im Normalmodus sieht der Nutzer das ganze Bild mit einem Raster aus 20×15 Kacheln (je 20×20 px). Unter dem Editor
steht die nummerierte Kachelliste des Bildes. Er wählt eine Kachel aus und tippt eine Rasterzelle an –
die Zelle zeigt nun diese Kachel. Pixel ändern kann er im Normalmodus nicht.

**Why this priority**: Das Kachelprinzip ist das Bedienkonzept für kleine Bildschirme.

**Independent Test**: Kachel Nr. 3 auswählen, zwei Zellen antippen, speichern → beide Zellen zeigen
pixelgleich Kachel 3, das Set enthält Kachel 3 nur einmal.

**Acceptance Scenarios**:

1. **Given** ein hochgeladenes Bild, **When** es geöffnet wird, **Then** ist es in 300 Zellen
   (20×15) zu je 20×20 Pixel zerlegt, und gleiche Kacheln erscheinen in der Liste nur einmal.
2. **Given** die Kachelliste, **When** der Nutzer sie ansieht, **Then** ist jede Kachel nummeriert,
   vergrößert dargestellt und mit ihrer Häufigkeit im Bild versehen.
3. **Given** Kachel 7 ausgewählt, **When** er eine Zelle antippt, **Then** zeigt die Zelle Kachel 7.
4. **Given** eine Kachel kommt nach einer Änderung nirgends mehr vor, **When** das Set aktualisiert
   wird, **Then** verschwindet sie aus der Liste.
5. **Given** ein neues leeres Bild, **When** es angelegt wird, **Then** besteht es aus einer einzigen
   weißen Kachel in allen 300 Zellen.

---

### User Story 3 - Kacheln eindeutig halten (Priority: P1)

Ändert der Nutzer im Zoom-Modus Pixel, betrifft das nur die Zellen unter dem Fenster (bis zu 4
Kacheln, da das 10×10-Fenster in 5-Pixel-Schritten über Kachelgrenzen verschoben werden kann). Beim
Verlassen des Zooms prüft das System die geänderten Zellen: Gleicht eine geänderte Kachel einer
vorhandenen, wird diese wiederverwendet; sonst entsteht eine neue. Ungenutzte Kacheln werden entfernt.

**Why this priority**: Garantiert das Prinzip „nur verwendete, eindeutige Kacheln".

**Independent Test**: In einer weißen Fläche ein Pixel setzen und wieder entfernen, Zoom verlassen
→ Set unverändert (keine neue Kachel). Ein Pixel setzen, Zoom verlassen → genau eine neue Kachel.

**Acceptance Scenarios**:

1. **Given** die weiße Kachel kommt 120-mal vor, **When** der Nutzer an einer Stelle ein Pixel ändert
   und den Zoom verlässt, **Then** ändert sich nur diese eine Zelle; die anderen 119 bleiben weiß.
2. **Given** die geänderte Zelle gleicht nun Kachel 12, **When** der Zoom verlassen wird, **Then**
   verweist die Zelle auf Kachel 12, und es entsteht keine neue Kachel.
3. **Given** nach dem Verlassen des Zooms ist eine Kachel nirgends mehr verwendet, **Then** wird sie
   aus dem Set entfernt.

---

### User Story 4 - Kacheln zwischen Bildern austauschen (Priority: P2)

Der Nutzer legt besonders nützliche Kacheln (z. B. ein Herz, ein Buchstabe) in einen globalen Pool mit
höchstens 16 Plätzen und setzt sie in anderen Bildern wie normale Kacheln ein.

**Why this priority**: Komfort; setzt Story 2 voraus.

**Independent Test**: Kachel aus Bild A in den Pool legen, Bild B öffnen, Pool-Kachel in eine Zelle
setzen, speichern → Zelle in B zeigt die Kachel; B's Set enthält sie danach als eigene Kachel.

**Acceptance Scenarios**:

1. **Given** der Pool hat freie Plätze, **When** der Nutzer eine Kachel „in den Pool legt", **Then**
   erscheint sie im Pool (eine identische Kachel wird nicht doppelt abgelegt).
2. **Given** der Pool ist voll (16), **When** er eine weitere ablegen will, **Then** erhält er den
   Hinweis, zuerst eine Pool-Kachel zu löschen.
3. **Given** eine Pool-Kachel, **When** er sie in einem Bild einsetzt, **Then** wird sie Teil des
   Kachel-Sets dieses Bildes (bzw. wiederverwendet, falls dort schon identisch vorhanden).
4. **Given** eine Pool-Kachel wird gelöscht, **Then** bleiben Bilder, die sie verwenden, unverändert.

---

### User Story 5 - Mobil im Hochformat bedienbar (Priority: P1)

Der gesamte Editor ist auf einem Smartphone im Hochformat ohne seitliches Scrollen bedienbar: Bild
oben, Modus-Umschalter und Werkzeuge in Daumenreichweite, Kachelliste darunter.

**Why this priority**: Ausdrücklicher Nutzerwunsch; Grundlage der Bedienung.

**Independent Test**: Auf einem 360 px breiten Bildschirm alle Aufgaben aus Story 1–4 ausführen,
ohne zu zoomen (Browser-Zoom) oder horizontal zu scrollen.

**Acceptance Scenarios**:

1. **Given** ein 360–430 px breiter Bildschirm im Hochformat, **When** der Editor geöffnet wird,
   **Then** passt er in die Breite; antippbare Elemente sind mindestens ca. 40 px groß.
2. **Given** Normalmodus auf dem Handy, **When** der Nutzer eine Zelle treffen will, **Then** kann er
   den Bildausschnitt vergrößern/verschieben, sodass Zellen gut antippbar sind.
3. **Given** der Zoom-Modus, **Then** sind die 100 Pixel als Raster von mindestens ca. 30 px je Pixel
   dargestellt.
4. **Given** der Desktop, **Then** ist der Editor ebenfalls nutzbar (Maus statt Finger).

---

### Edge Cases

- Fenster am Rand: x ∈ {0, 5, …, 390}, y ∈ {0, 5, …, 290}; Pfeile am Rand deaktiviert.
- Fenster über 4 Kacheln (z. B. x=5, y=5): Änderungen verteilen sich korrekt auf 4 Zellen.
- Gehäuse verdeckt links und rechts je ca. 10 px (Spec 003, F9): die äußere Hälfte der Kachelspalten
  1 und 20 (x 0–9, 390–399) wird als „vom Rahmen verdeckt" markiert, bleibt aber bearbeitbar.
- „Neu aufbereiten" (Zuschnitt/Dithering ändern) eines bearbeiteten Bildes würde Änderungen
  überschreiben → Warnung mit Bestätigung.
- Verlassen des Editors mit ungespeicherten Änderungen → Rückfrage.
- Rückgängig: versehentliches Tippen auf dem Handy ist häufig → Rückgängig/Wiederholen.
- Pool-Kachel einsetzen, die im Bild schon identisch existiert → vorhandene Kachel wiederverwenden.
- Ein Bild ist mehreren Rahmen zugeordnet → alle bekommen nach dem Speichern das neue Bild.

## Requirements *(mandatory)*

### Functional Requirements

**Kachelmodell**

- **FR-001**: Jedes Bild MUSS als Raster von 20×15 Zellen zu je 20×20 Pixeln (4 Farbcodes)
  vorliegen; jede Zelle verweist auf eine Kachel aus dem Kachel-Set des Bildes.
- **FR-002**: Das Kachel-Set eines Bildes MUSS genau die Kacheln enthalten, die im Bild vorkommen,
  jede genau einmal (Gleichheit über den vollständigen Pixelinhalt/Prüfsumme).
- **FR-003**: Kacheln MÜSSEN innerhalb eines Bildes fortlaufend nummeriert sein (Reihenfolge des
  ersten Vorkommens, zeilenweise von oben links); nach jeder Bereinigung wird neu nummeriert.
- **FR-004**: Beim Hochladen MUSS das aufbereitete Bild in Kacheln zerlegt und dedupliziert werden.
- **FR-005**: Das aus den Kacheln zusammengesetzte Bild MUSS pixelgleich dem gespeicherten Panel-Bild
  sein, das der Rahmen abruft.

**Normalmodus**

- **FR-006**: Im Normalmodus DÜRFEN nur ganze Kacheln gesetzt werden: Kachel aus der Liste (oder dem
  Pool) wählen, Zelle antippen.
- **FR-007**: Die Kachelliste MUSS unter dem Editor stehen, nummeriert, vergrößert, mit Häufigkeit,
  und die gewählte Kachel hervorheben.

**Zoom-Modus**

- **FR-008**: Der Zoom-Modus MUSS ein 10×10-Pixel-Fenster zeigen (unabhängig von der Kachelgröße), verschiebbar in 5-Pixel-Schritten
  in 4 Richtungen, begrenzt auf die Bildfläche; die Lage des Fensters ist im Gesamtbild erkennbar.
- **FR-009**: Eine der 4 Farben MUSS wählbar sein; Tippen auf ein Pixel anderer Farbe setzt die
  gewählte Farbe, Tippen auf ein Pixel der gewählten Farbe setzt es auf Weiß.
- **FR-010**: Pixeländerungen DÜRFEN nur die betroffenen Zellen ändern, nie andere Zellen mit
  derselben Kachel.
- **FR-011**: Beim Verlassen des Zoom-Modus MUSS das Kachel-Set bereinigt werden (FR-002): geänderte
  Zellen auf vorhandene identische Kacheln abbilden, sonst neue anlegen, ungenutzte entfernen.

**Globaler Pool**

- **FR-012**: Es MUSS einen Pool mit höchstens 16 Kacheln je Nutzer geben; Kacheln können aus einem
  Bild hinzugefügt und gelöscht werden; identische Kacheln nur einmal.
- **FR-013**: Pool-Kacheln MÜSSEN im Normalmodus jedes Bildes wie eigene Kacheln einsetzbar sein.
- **FR-014**: Ist der Pool voll, MUSS das Hinzufügen mit verständlichem Hinweis verweigert werden.

**Speichern & Verwaltung**

- **FR-015**: Änderungen MÜSSEN explizit gespeichert werden; erst dann erhält der Rahmen das neue Bild
  (neuer ETag). Rückgängig/Wiederholen innerhalb der Editiersitzung.
- **FR-016**: Es MUSS möglich sein, ein neues leeres (weißes) Bild anzulegen.
- **FR-017**: Ein bearbeitetes Bild MUSS als „bearbeitet" gekennzeichnet sein; „Neu aufbereiten" aus
  dem Original erfordert eine Bestätigung, da Bearbeitungen verloren gehen.
- **FR-018**: Die vom Gehäuse verdeckten Randspalten MÜSSEN im Editor erkennbar markiert sein.

**Mobil**

- **FR-019**: Der Editor MUSS im Hochformat ab 360 px Breite ohne horizontales Scrollen bedienbar
  sein, mit Touch-Zielen von mindestens ca. 40 px (Zoom-Pixel ≥ ca. 30 px).
- **FR-020**: Im Normalmodus MUSS der Bildausschnitt vergrößer- und verschiebbar sein, damit Zellen
  auf dem Handy treffsicher antippbar sind.

### Key Entities

- **Bild** (erweitert): Original, Kachel-Set, Zellraster (300 Verweise), daraus berechnetes
  Panel-Bild, Kennzeichen „bearbeitet".
- **Kachel**: 20×20 Pixel mit je einem der 4 Farbcodes; gehört zu genau einem Bild; Nummer im Set.
- **Pool-Kachel**: Kopie einer Kachel im globalen Pool des Nutzers; Platz 1–16.
- **Editiersitzung**: ungespeicherter Arbeitsstand mit Rückgängig-Verlauf (nur im Browser).

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Auf einem Handy (360 px Breite, Hochformat) lässt sich ein einzelnes Pixel in unter
  10 Sekunden gezielt ändern, ohne Fehltipp-Korrektur.
- **SC-002**: Nach jedem Verlassen des Zooms enthält das Kachel-Set 0 Duplikate und 0 ungenutzte
  Kacheln (automatisiert geprüft).
- **SC-003**: Gespeicherte Bearbeitungen erscheinen beim nächsten Abruf pixelgleich auf dem Rahmen.
- **SC-004**: Eine Grafik mit großen gleichfarbigen Flächen hat ein Kachel-Set von < 5 % der Zellen;
  der Editor bleibt auch bei Fotos (~300 Kacheln) flüssig (Liste lädt in < 2 s).
- **SC-005**: Der Pool nimmt nie mehr als 16 Kacheln auf.

## Assumptions

- Bestehende Bilder aus Spec 001 werden beim ersten Öffnen (bzw. per Migration) in Kacheln zerlegt;
  ihr Panel-Bild ändert sich dadurch nicht.
- Der Editor läuft im Browser (kein App-Store); Bearbeitung ohne Netz ist nicht nötig, gespeichert
  wird zum Server.
- Hochgeladene Fotos haben praktisch nur einzigartige Kacheln (gemessen bei 10×10: 1 193 von 1 200)
  → bei 20×20 bis 300; die Liste wird nach Häufigkeit sortiert dargestellt.
- Weiß ist die Hintergrundfarbe; ein leeres Bild ist vollständig weiß.
- Nicht Teil: mobile Überarbeitung der übrigen Seiten (Spec 004), Zeichenwerkzeuge wie Linie/Füllen,
  Text-Werkzeug, Ebenen.
- Dithering-Muster benötigen Fläche (≥ 2×2 bis 4×4 px je Mischton) → gefühlte Auflösung gerasterter
  Fotos ≈ 100–200 × 75–150; 20×20-Kacheln und das 10×10-Zoom-Fenster fassen mehrere
  Musterwiederholungen und zerschneiden sie nicht.
- **Spätere Erweiterung (nicht Teil):** Muster-Pinsel im Zoom-Modus (z. B. Orange = Rot/Gelb-Schachbrett,
  Grau 50 %, Hellgrau 25 %), die abhängig von der Pixelposition das passende Musterpixel setzen.
