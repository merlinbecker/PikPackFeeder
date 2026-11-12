# Data Model: Kachel-Pixel-Editor

Migration `002_tiles.sql`:

## images (erweitert)

| Feld | Typ | Regeln |
|---|---|---|
| tileset | BLOB NULL | n × 100 Byte (1 ≤ n ≤ 300, Kachel 20×20 px, 2 bpp), kanonisch normalisiert; NULL = noch nicht erzeugt |
| tilemap | BLOB NULL | genau 600 Byte (300 × uint16 LE, 20 Zellen pro Zeile, 15 Zeilen) |
| edited | TINYINT(1) NOT NULL DEFAULT 0 | 1 nach Speichern im Editor; „Neu aufbereiten" setzt 0 (nach Bestätigung) |

Invariante (FR-002/FR-005): `compose(tileset, tilemap)` = Codes von `frames/<id>.bin`; jede Kachel
kommt in `tilemap` vor; keine zwei Kacheln gleich; Nummerierung = erstes Vorkommen zeilenweise.

## pool_tiles (neu)

| Feld | Typ | Regeln |
|---|---|---|
| owner_id | BIGINT FK → users ON DELETE CASCADE | |
| slot | TINYINT | 1–16, PK (owner_id, slot) |
| data | BINARY(100) | gepackte Kachel (20×20 px, 2 bpp) |
| created_at | DATETIME(3) | |

UNIQUE(owner_id, data) – identische Kachel nur einmal.

## Zustände eines Bildes

`hochgeladen (edited=0, tileset NULL bis erster Editor-Aufruf)` → `in Kacheln zerlegt (edited=0)` →
`bearbeitet (edited=1)` → („Neu aufbereiten" + Bestätigung) → `in Kacheln zerlegt (edited=0)`.
