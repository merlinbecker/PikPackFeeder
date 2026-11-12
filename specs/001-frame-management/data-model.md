# Data Model: Rahmen-Verwaltung und Bildauslieferung

MySQL/MariaDB, InnoDB, `utf8mb4`. Zeitstempel in UTC (`DATETIME(3)`), Zeitzonen-Logik im Code.
IDs: `BIGINT UNSIGNED AUTO_INCREMENT` intern; nach außen (URLs, Dateinamen) zufällige
`public_id CHAR(22)` (Base64url von 16 Zufallsbytes), damit IDs nicht erratbar sind.

## users

| Feld | Typ | Regeln |
|---|---|---|
| id | BIGINT PK | |
| username | VARCHAR(64) UNIQUE | 3–64 Zeichen |
| password_hash | VARCHAR(255) | `password_hash()` (Argon2id oder bcrypt) |
| created_at | DATETIME(3) | |

Vorerst genau ein Datensatz (FR-002). Alle anderen Tabellen tragen `owner_id` → Mehrbenutzer später.

## frames

| Feld | Typ | Regeln |
|---|---|---|
| id | BIGINT PK | |
| public_id | CHAR(22) UNIQUE | |
| owner_id | BIGINT FK → users | |
| name | VARCHAR(64) | 1–64 Zeichen, pro Eigentümer eindeutig |
| key_hash | CHAR(64) UNIQUE NULL | SHA-256 hex; NULL = kein aktiver Key (widerrufen) |
| key_hint | VARCHAR(12) NULL | erste Zeichen des Keys zur Wiedererkennung |
| key_created_at | DATETIME(3) NULL | |
| timezone | VARCHAR(64) | IANA, Standard `Europe/Berlin` |
| poll_interval_s | INT | 60–86 400, Standard 900 (FR-025) |
| switch_mode | ENUM('interval','manual') | Standard `interval` |
| switch_interval_s | INT | ≥ 60, Standard 3 600 |
| current_entry_id | BIGINT NULL FK → playlist_entries ON DELETE SET NULL | aktuelles Bild |
| last_switch_at | DATETIME(3) NULL | |
| advance_requested | BOOL | manuelles „nächstes Bild" (FR-018) |
| last_seen_at | DATETIME(3) NULL | FR-008 |
| last_ip | VARCHAR(45) NULL | |
| battery_mv | INT NULL | |
| firmware_version | VARCHAR(32) NULL | |
| expected_next_at | DATETIME(3) NULL | aus letzter Antwort, für „überfällig" (FR-009) |
| created_at | DATETIME(3) | |

**Zustände des Keys**: `aktiv` (key_hash gesetzt) → `widerrufen` (key_hash = NULL) →
`aktiv` (neu erzeugt). Löschen des Rahmens entfernt Zeile + Playlist + Zeitfenster (CASCADE).

## schedule_windows

| Feld | Typ | Regeln |
|---|---|---|
| id | BIGINT PK | |
| frame_id | BIGINT FK → frames ON DELETE CASCADE | |
| weekday | TINYINT | 1 = Mo … 7 = So (ISO) |
| start_minute | SMALLINT | 0–1439 |
| end_minute | SMALLINT | 1–1440; `end ≤ start` = über Mitternacht |

Keine Zeile für einen Rahmen = „immer aktiv" (Standardintervall, FR-025).

## images

| Feld | Typ | Regeln |
|---|---|---|
| id | BIGINT PK | |
| public_id | CHAR(22) UNIQUE | auch Dateiname-Stamm in `storage/` |
| owner_id | BIGINT FK → users | |
| title | VARCHAR(128) | Standard: Original-Dateiname (nur Anzeige, escaped) |
| original_mime | ENUM('image/jpeg','image/png') | per Inhaltsprüfung, nicht Dateiendung |
| original_bytes | INT | ≤ 20 MB |
| original_width / original_height | INT | ≤ 40 Megapixel |
| fit_mode | ENUM('crop','contain') | FR-012, Standard `crop` |
| dither | ENUM('atkinson','none') | Standard `atkinson` |
| frame_sha256 | CHAR(64) | Hash der 30 000-Byte-Panel-Version → ETag |
| pipeline_version | SMALLINT | erhöht sich bei Algorithmus-Änderung |
| created_at | DATETIME(3) | |

Dateien: `storage/originals/<public_id>`, `storage/frames/<public_id>.bin`,
`storage/previews/<public_id>.png`.

## playlist_entries

| Feld | Typ | Regeln |
|---|---|---|
| id | BIGINT PK | |
| frame_id | BIGINT FK → frames ON DELETE CASCADE | |
| image_id | BIGINT FK → images ON DELETE CASCADE | Bild und Rahmen müssen denselben owner haben |
| position | INT | 0-basiert, lückenlos je Rahmen (beim Umsortieren neu durchnummeriert) |
| UNIQUE(frame_id, image_id) | | ein Bild höchstens einmal pro Rahmen |

## login_attempts / device_auth_failures

| Feld | Typ |
|---|---|
| id | BIGINT PK |
| ip | VARCHAR(45) |
| at | DATETIME(3) |

Drosselung (FR-003, Edge Case): ≥ 5 Fehlversuche/15 min → Sperre 15 min (Login) bzw. sofortige
`429` (Gerät). Alte Zeilen werden beim Schreiben opportunistisch gelöscht (kein Cron nötig).

## Ableitungen (keine Tabellen)

- **Aktuelles Bild** eines Rahmens: `current_entry_id`; ist es NULL oder verweist ins Leere →
  Eintrag mit kleinster `position`; leere Playlist → kein Bild.
- **ETag** = `"<frame_sha256>"` des aktuellen Bildes.
- **Überfällig**: `now > expected_next_at + max(600 s, 2 × poll_interval_s)`.
