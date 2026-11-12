# Feature Specification: Pixel-Editor

**Feature Branch**: `002-pixel-editor`

**Created**: 2026-11-12

**Status**: Platzhalter – wird nach Abschluss von Spec 001 mit `/speckit-specify` ausgearbeitet

**Input**: User description: "Pixel-Editor mit den 4 Farben des PicPak (Schwarz, Weiß, Rot, Gelb)
in der Panel-Auflösung 400×300. Man kann hineinzoomen und den Ausschnitt verschieben, im Kern aber
nur einzelne Pixel in einer der 4 Farben setzen und wieder wegnehmen."

## Notizen für die spätere Ausarbeitung

- Arbeitet auf der Panel-Version eines Bildes aus Spec 001 (oder auf einer leeren Fläche).
- Werkzeuge: Pixel setzen in Farbe X, Pixel „wegnehmen" (= Hintergrundfarbe, vermutlich Weiß),
  Zoom, Verschieben (Pan).
- Offene Fragen: Speichern als neues Bild oder Überschreiben? Rückgängig/Wiederholen?
  Bedienung auf dem Handy (Touch)? Bleibt das Original erhalten, wenn ein Bild bearbeitet wurde?
- Abhängigkeit: Spec 001 (Bildbibliothek, Panel-Format, Vorschau).
