# Quickstart: Firmware-Client (Abnahme mit echter Hardware)

Voraussetzungen: Fork-Build grün (GitHub Actions → Artefakt `picpak-ppf-<version>.zip` geladen),
Rahmen „Büro"/„Küche" in PicPakFeeder **dev** angelegt (Keys notiert), Testbild `corners.png`
zugeordnet. Details: [research.md](research.md), [contracts/console-and-tools.md](contracts/console-and-tools.md).

## Je Rahmen

1. Rahmen per USB-C anschließen → `ls /dev/ttyACM*` zeigt einen neuen Port.
2. **Backup** (dauert einige Minuten):
   `bin/frame-backup.sh` → `~/picpak-backups/<mac>/…bin`, „verify OK".
3. **Flashen**: `bin/frame-flash.sh ~/Downloads/picpak-ppf-<version>.zip`
   → Skript findet das Backup zur MAC, prüft Prüfsummen, schreibt 4 Bereiche, Neustart.
4. **Konsole**: `bin/frame-console.sh`, dann
   ```text
   SETWIFI ADD <ssid> <passwort>
   SETURL https://picpack-dev.meconbe.de/api/device/v1/frame
   SETKEY ppk_…
   INFO
   REFRESH
   ```
   Erwartet im Log: `ppf: GET → 200 30000 B, wake 900 s, shown`; nach ~20 s zeigt das Panel
   `corners.png` – Eckmarkierungen an den richtigen Ecken, alle 4 Farben (SC-002).
5. `REFRESH` erneut → `304 … unchanged`, Panel flackert nicht (SC-003).
6. In der Web-Oberfläche: „zuletzt gemeldet" + Batterie sichtbar; „Nächstes Bild" → Taste drücken →
   neues Bild (FR-013).
7. USB abziehen, Akku-Betrieb: nach der vorgegebenen Schlafdauer neue Meldung in der Übersicht
   (SC-004).

## Fehlerfälle prüfen (ein Rahmen genügt)

- Key in der Web-Oberfläche widerrufen → Log `401`, Bild bleibt (FR-010).
- WLAN-Name falsch → kein Abruf, Bild bleibt, Fallback-Schlafdauer.
- `CLRKEY` → Firmware zeichnet wieder ihr Berry-Demo-Bild (FR-007), danach `SETKEY` erneut.

## Umstellen auf prod

`SETURL https://picpack.meconbe.de/api/device/v1/frame` + `SETKEY <prod-key>` → 24 h Beobachtung
(SC-006).

## Notfall: Originalzustand

`bin/frame-restore.sh ~/picpak-backups/<mac>/full-<datum>.bin`
