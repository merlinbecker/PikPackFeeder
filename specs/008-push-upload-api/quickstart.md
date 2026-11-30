# Quickstart: Push-Upload

1. Admin-Oberfläche → Rahmen öffnen → Karte „Modus & Concierge“ → **Upload-Schlüssel erzeugen**.
   Den angezeigten `ppu_…`-Schlüssel sofort sicher ablegen (er wird nur einmal gezeigt).
   Alternativ auf dem Server: `php85 bin/create-upload-key.php <frame_public_id>`.
2. Die Rahmen-ID steht in der URL der Rahmenseite (`/frames/<frame_public_id>`) und auf der Schlüssel-Seite.
3. Test-Upload (PNG, genau 400×300):
   ```bash
   curl -sS -X PUT -H "Authorization: Bearer $PPU_KEY" -H "Content-Type: image/png" \
     --data-binary @bild.png "https://<host>/api/push/v1/frames/<frame_public_id>/image"
   ```
   Antwort 200 mit `etag`, `applied_at`, `next_poll_eta`. Die Vorschau erscheint auf der Rahmenseite.
4. Auf der Rahmenseite Modus **Concierge** wählen und speichern. Ab der nächsten Meldung zeigt der Rahmen das Live-Bild.
5. Zurück zur Playlist: Modus **Bilder**.
6. Schlüssel kompromittiert? **Upload-Schlüssel neu erzeugen** oder **widerrufen** – wirkt sofort.

Auf dev lässt sich der Rahmen mit `bin/simulate-device.sh --stage dev --key ppk_…` abfragen.
