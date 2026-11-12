# Contract: Admin-Web-Oberfläche

Serverseitig gerenderte Seiten. Alle Routen außer `/login` erfordern eine Admin-Sitzung, sonst
Redirect auf `/login` (FR-001). Alle zustandsändernden Aktionen sind `POST` mit CSRF-Token.
IDs in URLs sind `public_id`s.

| Methode | Pfad | Zweck | FR |
|---|---|---|---|
| GET/POST | `/login` | Anmeldung (gedrosselt) | 001, 003 |
| POST | `/logout` | Abmelden | 001 |
| GET | `/` | Übersicht Rahmen: Name, zuletzt gemeldet, Batterie, FW, „überfällig", aktuelles Bild | 008, 009 |
| POST | `/frames` | Rahmen anlegen → Seite zeigt Key **einmalig** | 004, 005 |
| GET | `/frames/{id}` | Detail: Playlist, Zeitplan, Wechselmodus, Key-Status | 016, 022 |
| POST | `/frames/{id}/rename` | umbenennen | 004 |
| POST | `/frames/{id}/delete` | löschen (mit Bestätigung) | 004 |
| POST | `/frames/{id}/key` | Key neu erzeugen (alter sofort ungültig) → einmalige Anzeige | 006 |
| POST | `/frames/{id}/key/revoke` | Key widerrufen | 006 |
| POST | `/frames/{id}/playlist` | Bild hinzufügen / entfernen / Reihenfolge setzen | 016 |
| POST | `/frames/{id}/advance` | „Nächstes Bild" | 018 |
| POST | `/frames/{id}/settings` | Meldeintervall, Wechselmodus/-intervall, Zeitzone, Zeitfenster | 018, 022–026 |
| GET | `/images` | Bildbibliothek mit Vorschauen | 011, 014 |
| POST | `/images` | Upload (multipart; JPEG/PNG; ≤ 20 MB, ≤ 40 MP) | 010–013 |
| POST | `/images/{id}/settings` | Zuschnitt/Einpassen, Dithering → neu konvertieren | 012 |
| POST | `/images/{id}/delete` | löschen (entfernt aus allen Playlists) | 015 |
| GET | `/images/{id}/preview.png` | Panel-Vorschau 400×300, nur mit Sitzung | 014 |

Vorschau-Darstellung: `image-rendering: pixelated`, Skalierung nur ganzzahlig (1×, 2×), Farben
exakt der Palette (FR-014, SC-005).

Anzeige des Keys: einmalig nach Erzeugen, mit Kopier-Button und Hinweis auf den
Einrichtungsbefehl für die USB-Konsole; danach nur noch `key_hint` (z. B. `ppk_Ab3x…`).
