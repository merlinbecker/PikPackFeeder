# Contract: Konsole & Flash-Werkzeuge

## USB-Konsole (Firmware, 115200 Baud, Zeilenende CR/LF)

Neu (alles andere wie open-picpak):

| Befehl | Wirkung | Antwort |
|---|---|---|
| `SETKEY <key>` | speichert API-Key in NVS `picpak/ppf_key`, löscht `ppf_etag` | `OK   key set (ppk_Ab3x…)` / `ERR  usage: SETKEY ppk_<43 chars>` |
| `CLRKEY` | löscht Key und ETag → Firmware verhält sich wie open-picpak | `OK   key cleared` |
| `INFO` (erweitert) | zusätzlich `ppf key : ppk_Ab3x… / (none)` und `ppf etag: <8 Zeichen>… / (none)` | – |

Vorhanden und genutzt: `SETWIFI ADD <ssid> <pass>`, `SETURL <url>` (löscht künftig auch
`ppf_etag`), `SETWAKE <s>` (Fallback-Schlafdauer), `REFRESH` (sofortiger Zyklus).

Log-Zeilen pro Zyklus (Tag `ppf`):
`ppf: GET → 200 30000 B, wake 900 s, shown` / `ppf: GET → 304, wake 900 s, unchanged` /
`ppf: GET → 401 (key rejected), wake 3600 s` / `ppf: fetch failed (<err>), wake <fallback> s`.

## Lokale Werkzeuge (PicPakFeeder-Repo, `bin/`)

| Skript | Zweck | Sicherheitsregeln |
|---|---|---|
| `frame-backup.sh [--port P]` | Vollbackup nach `~/picpak-backups/<mac>/full-<datum>.bin` + `meta.txt` (MAC, Größe, SHA-256) + `verify-flash` | bricht ab, wenn Verifikation fehlschlägt |
| `frame-flash.sh <paket.zip\|ordner> [--port P]` | flasht write-only 0x0/0x8000/0x10000/0x20000 | verweigert ohne verifiziertes Backup für diese MAC; prüft `SHA256SUMS`; nie `erase` |
| `frame-restore.sh <backup.bin> [--port P]` | schreibt Backup zurück | nur wenn MAC des Geräts = MAC in `meta.txt`; Rückfrage |
| `frame-console.sh [--port P]` | serielle Konsole | – |

Alle nutzen `uvx esptool` bzw. `uvx --from pyserial`; keine Systeminstallation.
