# Quickstart: Kachel-Pixel-Editor

1. `bin/test.sh` grün (inkl. `TileSetTest`, `EditorApiTest`, `PoolApiTest`).
2. Handy (Hochformat) → https://picpack-dev.meconbe.de/images → Bild → **Bearbeiten**.
3. Normalmodus: Kachelliste unter dem Editor, nummeriert mit Häufigkeit; Kachel wählen, Zelle antippen
   (vorher ggf. 2×/3× vergrößern und wischen). Ränder links/rechts schraffiert.
4. **Zoom**: Fenster per Pfeilen in 5-px-Schritten bewegen; Farbe wählen; Pixel antippen (setzen),
   erneut antippen (weiß). Rückgängig testen. Zoom verlassen → Kachelliste aktualisiert,
   keine Duplikate, ungenutzte Kacheln weg.
5. Kachel in den Pool legen; anderes Bild öffnen; Pool-Kachel einsetzen. 17. Pool-Kachel → Hinweis.
6. **Speichern** → Vorschau aktualisiert, Bild „bearbeitet"; Rahmen (Taste drücken) zeigt die
   Änderung (dev-Rahmen bzw. Simulator: neuer ETag, `200`).
7. „Neues leeres Bild" → weißes Bild mit 1 Kachel (300 Zellen à 20×20); etwas pixeln, speichern, einem Rahmen zuordnen.
8. „Neu aufbereiten" eines bearbeiteten Bildes → Warnung erscheint.
