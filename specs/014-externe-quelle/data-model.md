# Datenmodell: Spec 014

Migration `migrations/007_pull_source.sql` (rein additiv, Bestandsdaten bleiben gültig).

## frame_pull_sources (neu)

| Spalte | Typ | Bedeutung |
|---|---|---|
| frame_id | BIGINT UNSIGNED PK, FK frames ON DELETE CASCADE | Rahmen, höchstens eine Quelle je Rahmen |
| url | VARCHAR(2048) | `https://…`, ohne Zugangsdaten |
| key_cipher | VARCHAR(1024) | `v1:` + base64(Nonce ‖ secretbox(Schlüssel)) |
| key_hint | VARCHAR(8) | letzte 4 Zeichen des Schlüssels, zur Anzeige |
| upstream_etag | VARCHAR(128) NULL | zuletzt von der Quelle erhaltenes ETag (ohne Anführungszeichen) |
| last_fetch_at | DATETIME(3) NULL | letzter Abruf beim Rahmenkontakt |
| last_status | VARCHAR(32) NULL | Kurzstatus, z. B. `200`, `304`, `429`, `timeout`, `invalid_image` |
| retry_after | DATETIME(3) NULL | vorher nicht erneut fragen (429 bzw. 60 s nach Fehler) |
| created_at | DATETIME(3) | |
| updated_at | DATETIME(3) | letzte Änderung durch den Admin |

## Kurzstatus

| Wert | Bedeutung | Wartezeit |
|---|---|---|
| `200` | neues Bild übernommen | – |
| `304`, `204` | unverändert bzw. noch kein Bild | – |
| `401`, `404`, `5xx` (als Zahl) | abgelehnt bzw. Fehler der Quelle | 60 s |
| `429` | gedrosselt | `Retry-After` (60 s … 24 h) |
| `timeout`, `network`, `redirect`, `too_large`, `invalid_image`, `bad_status` | Fehler beim Abholen | 60 s |
| `key_error` | Schlüssel nicht entschlüsselbar (`pull_secret` geändert) | 60 s |
