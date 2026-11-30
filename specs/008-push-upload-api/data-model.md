# Datenmodell: Spec 008

Migration `migrations/006_push_upload.sql` (rein additiv, Bestandsdaten bleiben gültig).

## frames (geändert)

| Spalte | Typ | Bedeutung |
|---|---|---|
| mode | ENUM('images','push') NOT NULL DEFAULT 'images' | `images` = Playlist, `push` = nur Live-Bildplatz |

## frame_upload_keys (neu)

| Spalte | Typ | Bedeutung |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| frame_id | BIGINT UNSIGNED, FK frames ON DELETE CASCADE | Rahmen, für den der Schlüssel gilt |
| key_hash | CHAR(64) UNIQUE | SHA-256 (hex) von `ppu_…` |
| key_hint | VARCHAR(12) | erste 8 Zeichen, zur Anzeige |
| created_at | DATETIME(3) | |
| last_used_at | DATETIME(3) NULL | letzter **erfolgreicher** Upload (Rate-Limit) |
| revoked | TINYINT(1) DEFAULT 0 | 1 = widerrufen / ersetzt |

Regel: Pro Rahmen höchstens eine Zeile mit `revoked = 0` (vom Repository sichergestellt).

## push_auth_failures (neu)

Wie `device_auth_failures` (`ip`, `at`); Fehlversuche an der Push-API (401/404), Grundlage für `Throttle::push()`.

## images (geändert)

| Spalte | Typ | Bedeutung |
|---|---|---|
| source | ENUM('upload','push') NOT NULL DEFAULT 'upload' | Herkunft |
| frame_id | BIGINT UNSIGNED NULL, UNIQUE, FK frames ON DELETE CASCADE | nur bei `push`: zugehöriger Rahmen |

Der Live-Bildplatz eines Rahmens ist die Zeile mit `source = 'push' AND frame_id = <Rahmen>`; `title = 'Live'`,
`fit_mode = 'crop'`, Ausschnitt = (0, 0, 400, 300), `dither` = beim letzten Upload gewählt.
