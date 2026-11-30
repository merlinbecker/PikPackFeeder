# Fremde Bestandteile und Lizenzen

PikPackFeeder selbst steht unter der [MIT-Lizenz](LICENSE). Dieses Dokument listet alles, was nicht im Projekt
entstanden ist oder sich auf fremde Arbeit stützt. Stand: 2026-11-30 (Spec 013).

## Im Repository enthalten

| Bestandteil | Ort | Herkunft | Lizenz |
|---|---|---|---|
| Cropper.js 1.6.2 (JavaScript und CSS, unverändert, minifiziert) | `public/assets/vendor/cropperjs-1.6.2/` | <https://github.com/fengyuanchen/cropperjs>, Copyright 2015-present Chen Fengyuan | MIT, Lizenztext liegt bei (`LICENSE`), Prüfsummen in `SHA256SUMS` |
| C4-PlantUML v2.14.0 (Makros, nur drei Schalter umbenannt, siehe `VERSION`) | `tools/plantuml/c4/` | <https://github.com/plantuml-stdlib/C4-PlantUML> | MIT, Lizenztext liegt bei (`LICENSE`) |
| Prüfwerkzeug `pumldoc.py`, Tests, `stil.puml`, `plantuml.lock` | `tools/plantuml/` | übernommen aus <https://github.com/merlinbecker/pocket-concierge> (Spec 019 dort), vom selben Autor | MIT |
| Vorlagen, Skripte und Skills von GitHub Spec Kit | `.specify/`, `.claude/skills/speckit-*` | <https://github.com/github/spec-kit>, Copyright GitHub, Inc. | MIT |

Die Lizenzhinweise im Kopf von `cropper.min.js` und `cropper.min.css` bleiben erhalten. Die Spec-Kit-Dateien wurden mit
`specify init` erzeugt und teils an das Projekt angepasst (Verfassung, Specs); sie tragen keinen eigenen Lizenzkopf.

## Bezug zu open-picpak (nicht enthalten)

[open-picpak](https://github.com/gottz/open-picpak) ist eine freie Firmware für die PicPak-E-Ink-Rahmen und steht unter
der **Mozilla Public License 2.0** (MPL-2.0).

- **Kein Code übernommen.** Der Server ist eigener PHP-Code. Aus der open-picpak-Dokumentation stammen Fakten zur
  Hardware: das Panel-Format (400×300, 2 Bit je Pixel, Zeilen gespiegelt), die Ankerfarben und die gemessenen
  Panel-Farben, die BT.601-Gewichtung der Farbwahl und das ungeklemmte Atkinson-Dithering der Hersteller-App
  (`src/Image/Palette.php`, `src/Image/Quantizer.php`, `src/Image/FramePacker.php`, Quellenangaben im Code).
- **Die Firmware für den Feeder-Modus** liegt in einem eigenen Fork
  ([merlinbecker/open-PicPak](https://github.com/merlinbecker/open-PicPak), Branch `picpakfeeder`) und bleibt dort
  unter MPL-2.0. Dieses Repository enthält nur Werkzeuge zum Sichern, Flashen und Einrichten (`bin/frame-*.sh`), die
  die Firmware als ZIP aus GitHub Actions erwarten.
- **Keine Hersteller-Firmware, keine Hersteller-Schlüssel, keine Geräte-Backups** im Repository (Verfassung, Prinzip VI).

## Werkzeuge zur Laufzeit (nicht enthalten)

Werden bei Bedarf geladen bzw. vorausgesetzt, aber nicht mitgeliefert:

| Werkzeug | Wofür | Lizenz |
|---|---|---|
| PHPUnit (PHAR, Version und SHA-256 in `bin/run-tests.sh`) | Tests in CI und auf dev | BSD-3-Clause |
| esptool und pyserial (über `uvx`) | `bin/frame-*.sh` | GPL-2.0-or-later bzw. BSD-3-Clause |
| lftp | Deploy per FTPS (`bin/deploy-ftps.sh`) | GPL-3.0-or-later |
| GitHub Actions (`actions/checkout`, `actions/setup-python`, `actions/cache`, per Commit-Hash gepinnt) | CI, Docs und Deploy | MIT |
| PlantUML, MIT-Variante (`plantuml-mit-*.jar`, Version und SHA-256 in `tools/plantuml/plantuml.lock`), dazu Java und Graphviz | Diagramme rendern (CI „Docs“, lokal) | MIT bzw. GPL-2.0 mit Classpath-Ausnahme (OpenJDK), EPL-1.0 (Graphviz) |

## Testdaten

Alle Bilder und Golden-Files unter `tests/fixtures/` sind synthetisch und werden reproduzierbar von
`tests/fixtures/make-fixtures.php` bzw. `tests/fixtures/make-push-fixtures.py` erzeugt (Farbflächen, Verläufe,
Markierungen). Es gibt keine Fotos oder Bilder Dritter. Sie fallen unter die MIT-Lizenz des Projekts.

## Schriften und Grafiken

Keine eingebetteten Schriften (die Oberfläche nutzt `system-ui`) und keine fremden Grafiken. Die einzige eingebettete
Grafik ist das Hintergrundraster in `cropper.min.css` (Teil von Cropper.js, MIT).

## Offene Punkte

- Die Einschätzung, dass die aus der open-picpak-Dokumentation übernommenen Werte (Palette, Frame-Format,
  Pipeline-Beschreibung) Fakten bzw. Schnittstellenwissen sind und den eigenen Code nicht unter die MPL-2.0 stellen,
  ist keine Rechtsberatung. Soll das sicher sein, kann man die open-picpak-Autoren um Bestätigung bitten.
- Die Spec-Kit-Dateien tragen keinen eigenen Lizenzkopf; maßgeblich ist die MIT-Lizenz von GitHub Spec Kit.
