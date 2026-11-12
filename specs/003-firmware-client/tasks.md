---

description: "Task list for 003-firmware-client"
---

# Tasks: Firmware-Client für PicPakFeeder

**Input**: `specs/003-firmware-client/` (plan.md, spec.md, research.md, contracts/, quickstart.md)

**Tests**: Host-Unit-Test für die Kernlogik zuerst (Constitution V); Hardware-Abnahme laut Quickstart.

Pfade mit `fw:` liegen im Fork `merlinbecker/open-picpak` (lokal `~/coding/open-picpak`, Branch
`picpakfeeder`), alle anderen im PicPakFeeder-Repo.

## Phase 1: Setup

- [ ] T001 Fork `gottz/open-picpak` → `merlinbecker/open-picpak` (Nutzer, GitHub-Weboberfläche)
- [ ] T002 Fork nach `~/coding/open-picpak` klonen, Branch `picpakfeeder` anlegen, `upstream`-Remote setzen
- [ ] T003 [P] Create `fw:PICPAKFEEDER.md` (Zweck des Forks, Verweis auf PicPakFeeder, Lizenz MPL-2.0)
- [ ] T004 [P] Set `fw:firmware/version.txt` auf `0.6.2-ppf.1`

## Phase 2: Foundational – CI-Build (US4, blockiert alles Weitere)

- [ ] T005 [US4] Create `fw:.github/workflows/firmware.yml`: Container `espressif/idf:v5.5.3`, Setup-Skripte, Pillow, 4 Generatoren, `idf.py set-target esp32c3 build`, Host-Tests (`cc` je `firmware/test/test_*.c` außer `test_policy.c`), Artefakt `picpak-ppf-<version>` (bootloader.bin, partition-table.bin, ota_data_initial.bin, picpak_fw.bin, flasher_args.json, SHA256SUMS, VERSION)
- [ ] T006 [US4] Push, Build der **unveränderten** Firmware grün bekommen (Baseline), Artefakt prüfen

## Phase 3: User Story 1 – Sicher flashen & wiederherstellen (P1)

- [x] T007 [P] [US1] Create `bin/frame-backup.sh` laut contracts (read-flash ALL, verify-flash, meta.txt mit MAC/Größe/SHA-256, Ablage `~/picpak-backups/<mac>/`)
- [x] T008 [P] [US1] Create `bin/frame-flash.sh` (Paket entpacken, SHA256SUMS prüfen, MAC lesen, verifiziertes Backup verlangen, write-only 0x0/0x8000/0x10000/0x20000, kein erase)
- [x] T009 [P] [US1] Create `bin/frame-restore.sh` (MAC-Abgleich mit meta.txt, Rückfrage, write-flash 0)
- [x] T010 [P] [US1] Create `bin/frame-console.sh` (miniterm 115200 via `uvx --from pyserial`)
- [x] T011 [US1] Skripte ohne Gerät prüfen: `bash -n`, Hilfetexte, Abbruch ohne Port/Backup

## Phase 4: User Story 2 – Einrichten & Bild anzeigen (P1) 🎯 MVP

- [ ] T012 [P] [US2] Write `fw:firmware/test/test_feeder.c` (zuerst, muss fehlschlagen): Wake-Header-Parsing („900"→900, „30"→60, „999999"→86400, „", „abc", „-5"→Fallback), Aktion (200+30000→SHOW, 200+29999→KEEP, 304/204/401/429/500/-1→KEEP), Key-Format (`ppk_`+43 Base64url), ETag-Säuberung (Anführungszeichen erlaubt, Steuerzeichen/zu lang → leer)
- [ ] T013 [US2] Create `fw:firmware/main/feeder_core.h` – macht T012 grün
- [ ] T014 [US2] Create `fw:firmware/main/feeder.h` + `feeder.c`: NVS-Zugriff (`ppf_key`, `ppf_etag`), `feeder_enabled()`, `feeder_fetch(url, uint8_t *out30000, uint32_t *wake_s, char *etag_out)` mit esp_http_client (Zertifikats-Bundle, Header laut research F4, ETag/Wake aus Antwort), Puffer separat, `feeder_commit_etag()`
- [ ] T015 [US2] Register `feeder.c` in `fw:firmware/main/CMakeLists.txt`
- [ ] T016 [US2] Extend `fw:firmware/main/console.c`: `SETKEY`, `CLRKEY`, `INFO`-Zeilen (Key gekürzt), `SETURL` löscht `ppf_etag`
- [ ] T017 [US2] Extend `fw:firmware/main/main.c` `run_cycle_inner`: Feeder-Zweig (Feld- und USB-Pfad) statt C2+Berry, nur bei SHOW `memcpy` → `fb_writable()` → `display_framebuffer_if_changed()` → `feeder_commit_etag()`; Log-Zeilen laut contracts
- [ ] T018 [US2] Push → CI grün (Build + test_feeder)

## Phase 5: User Story 3 – Schlafdauer & Taste (P2)

- [ ] T019 [US3] Rückgabe von `run_cycle_inner` im Feeder-Zweig = geklemmte Server-Schlafdauer, Fallback `cfg_wake_s(DEFAULT_WAKE_S)`; Taste-Wake unverändert nutzen (Verifikation im Code + Log)
- [ ] T020 [US3] Push → CI grün

## Phase 6: Hardware-Abnahme (Nutzer + Claude)

- [ ] T021 [US1] Rahmen 1: Backup + Verifikation (Quickstart Schritt 2)
- [ ] T022 [US1] Rahmen 1: Flashen (Schritt 3), Konsole erreichbar
- [ ] T023 [US2] Rahmen 1: Einrichtung gegen dev, corners.png pixelgenau (Schritte 4–6)
- [ ] T024 [US3] Rahmen 1: Akku-Betrieb, Schlafdauer laut Server (Schritt 7) + Fehlerfälle
- [ ] T025 Rahmen 2: T021–T023 wiederholen
- [ ] T026 Beide Rahmen auf prod umstellen, 24 h beobachten (SC-006)

## Phase 7: Polish

- [ ] T027 [P] Update `docs/firmware-requirements.md` auf finalen Stand (SETKEY, NVS-Namen, Werkzeuge)
- [ ] T028 [P] README: Abschnitt „Rahmen flashen & einrichten"
- [ ] T029 Spec 003 schließen, Commit + Push (beide Repos)

## Dependencies

T001 → T002 → T005/T006 → T012–T020 → T021ff. T007–T011 parallel zu Phase 2–5.
Hardware-Phase braucht den Nutzer (Rahmen anschließen, Taste, Sichtprüfung).
