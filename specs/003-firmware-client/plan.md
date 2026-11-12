# Implementation Plan: Firmware-Client für PicPakFeeder

**Branch**: Fork `merlinbecker/open-picpak`, Branch `picpakfeeder` | **Date**: 2026-11-12 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `specs/003-firmware-client/spec.md`

## Summary

Die open-picpak-Firmware bekommt einen „Feeder-Modus": Ist ein API-Key gesetzt, holt der Rahmen pro
Aufwachen per HTTPS ein fertiges 30 000-Byte-Bild von PicPakFeeder (Key, ETag, Batterie, Version im
Header), zeigt es nur bei vollständigem Empfang an und schläft so lange wie vom Server vorgegeben.
Ohne Key bleibt alles wie bisher. Builds laufen in GitHub Actions im Fork; Backup/Flash/Restore
erledigen kleine `esptool`-Skripte im PicPakFeeder-Repo.

## Technical Context

**Language/Version**: C (ESP-IDF v5.5.3, Target esp32c3); Bash für lokale Werkzeuge

**Primary Dependencies**: vorhandene open-picpak-Bausteine (net.c HTTP-Client mit Zertifikats-Bundle,
fb.c Framebuffer, epd.c, NVS, Konsole); lokal `uvx esptool`, `uvx --from pyserial`

**Storage**: NVS-Namespace `picpak` (`ppf_key`, `ppf_etag`, vorhandenes `url`, `wake_s`)

**Testing**: Host-Unit-Test `test/test_feeder.c` (reine Kernlogik), vorhandene Host-Tests, CI-Build;
Abnahme an echter Hardware (Quickstart)

**Target Platform**: PicPak 4,2″ (ESP32-C3, 400 KB SRAM, Panel 0x060401); Steam Deck als Flash-Host

**Project Type**: Embedded-Firmware (Fork) + lokale Werkzeug-Skripte

**Performance Goals**: Abruf inkl. TLS < 10 s pro Zyklus; kein Refresh bei unverändertem Bild

**Constraints**: NVS 0x9000 nie löschen; Flash nur write-only; keine Geräte-Kennungen im Repo
(open-picpak „airgap"); MPL-2.0

**Scale/Scope**: 2 Rahmen; ~150 Zeilen C, 1 Workflow, 4 Skripte

## Constitution Check

| Prinzip | Umsetzung | Status |
|---|---|---|
| I. Security First | Key nur in NVS, in Konsole/Log gekürzt; HTTPS mit Zertifikatsprüfung (vorhandenes Bundle); keine Diagnose-Logs an den Server | ✅ |
| II. Geräte-API | exakt Contract v1: ein GET pro Wake, Bearer, If-None-Match, Wake-Header | ✅ |
| III. Hardware-Wahrheit | Frame ohne Umrechnung in den Framebuffer; Abnahme mit corners.png am Gerät | ✅ |
| IV. Einfachheit | kleinster Eingriff in `run_cycle_inner`, Rest der Firmware unverändert | ✅ |
| V. Testbarkeit | Kernlogik als `feeder_core.h` host-getestet in CI; Simulator von Spec 001 als Referenz | ✅ |
| VI. open-picpak & Lizenz | Fork, MPL-Header bleiben, airgap-Workflow bleibt aktiv, Backups nie im Repo | ✅ |

## Project Structure

### Documentation (this feature)

```text
specs/003-firmware-client/
├── plan.md, research.md, quickstart.md
├── contracts/console-and-tools.md
└── tasks.md
```

### Source Code

```text
# Fork merlinbecker/open-picpak (Branch picpakfeeder)
firmware/main/feeder_core.h     # reine Logik (Wake-Parsing, Aktion, Key-/ETag-Prüfung)
firmware/main/feeder.c/.h       # Abruf über esp_http_client, NVS, Übergabe an den Framebuffer
firmware/main/main.c            # Feeder-Zweig in run_cycle_inner
firmware/main/console.c         # SETKEY, CLRKEY, INFO-Erweiterung
firmware/main/CMakeLists.txt    # feeder.c registrieren
firmware/test/test_feeder.c     # Host-Test
firmware/version.txt            # 0.6.2-ppf.1
.github/workflows/firmware.yml  # Build + Host-Tests + Artefakt
PICPAKFEEDER.md                 # kurze Beschreibung des Forks

# PicPakFeeder-Repo
bin/frame-backup.sh, bin/frame-flash.sh, bin/frame-restore.sh, bin/frame-console.sh
docs/firmware-requirements.md   # auf finalen Stand bringen (SETKEY statt NVSSET)
```

**Structure Decision**: Firmware-Code im Fork (Lizenz/Upstream sauber getrennt), Spec und
Bediener-Werkzeuge hier.

## Complexity Tracking

Keine Verstöße.
