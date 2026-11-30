<!--
Sync Impact Report
- Version: 1.3.0 → 1.4.0 (MINOR: Abschnitt „Spec Kit, arc42 und Diagramme“ ergänzt)
- Geänderte Abschnitte: Architekturdokumentation (verweist auf die Diagramm-Regel)
- Neue Abschnitte: Spec Kit, arc42 und Diagramme (Regel des Eigentümers für alle seine Repos: Diagramme nur als
  PlantUML mit C4-PlantUML im Markdown, DIN A4 hochkant, lokal gerendert, kein Mermaid)
- Entfernte Abschnitte: keine
- Vorlagen: .specify/templates/plan-template.md ✅ keine Änderung nötig (Constitution Check verweist allgemein auf
  die Verfassung); spec-template.md ✅; tasks-template.md ✅
- Doku: README.md (Mitarbeit) ✅, docs/arc42/ (Kapitel 2, 3, 5, 6, 7, 8, 9, README) ✅, THIRD_PARTY.md ✅,
  tools/plantuml/ und .github/workflows/docs.yml ✅ (Spec 013)
- Offene TODOs: keine
-->
# PicPakFeeder Constitution

## Core Principles

### I. Security First (öffentlich erreichbar)

Der Server läuft öffentlich im Internet. Daher gilt:

- Jeder Rahmen MUSS einen eigenen API-Key besitzen. Keys werden ausschließlich als Hash
  gespeichert, im Klartext nur einmal bei der Ausstellung angezeigt und sind einzeln widerrufbar.
- Ein Rahmen DARF ausschließlich Daten abrufen, die ihm selbst zugeordnet sind.
- Die Web-Oberfläche MUSS durch einen Admin-Login geschützt sein; Passwörter werden mit einem
  modernen, langsamen Hash (z. B. Argon2id) gespeichert.
- Produktivbetrieb erfolgt ausschließlich über HTTPS.
- Secrets (Keys, Passwörter, Zertifikate, `.env`) DÜRFEN NICHT ins Repository.
- Uploads werden validiert (Typ, Größe) und nie ungeprüft ausgeliefert.

Begründung: Ein öffentlich erreichbarer Dienst wird gescannt und angegriffen; ein kompromittierter
Key darf nur genau einen Rahmen betreffen.

### II. Schlanke, versionierte Geräte-API

- Die Geräte-API MUSS versioniert sein (z. B. `/api/device/v1/...`); inkompatible Änderungen
  erfordern eine neue Version.
- Rahmen melden sich etwa alle 15 Minuten. Pro Aufwachen ist genau ein Abfrage-Request vorgesehen
  (plus ggf. ein Bild-Download), um die Batterie zu schonen.
- Der Server liefert fertig aufbereitete Bilddaten im nativen Panel-Format; das Gerät rechnet nichts.
- Der Server SOLL dem Gerät mitteilen, ob sich etwas geändert hat (z. B. ETag/Versionszähler), damit
  unveränderte Bilder nicht erneut übertragen werden.
- Der Server bestimmt in jeder Antwort, wann sich der Rahmen das nächste Mal melden soll
  (Header `X-Next-Wake-Seconds`, den die open-picpak-Firmware bereits auswertet). Grundlage ist ein
  pro Rahmen einstellbarer Zeitplan (z. B. tagsüber alle 15 Minuten, nachts/abwesend gar nicht).
  Der Wert wird auf 60 s … 24 h begrenzt, damit ein Fehler keinen Rahmen „aussperrt".
- Authentisierung: Der Rahmen sendet seinen API-Key im Header `Authorization: Bearer <key>`,
  nie in der URL (URLs landen in Logs). Keys sind zufällig mit mindestens 256 Bit Entropie.

Begründung: Der Rahmen hat wenig RAM, wenig Strom und eine eingeschränkte Firmware. Die
ECDSA/HOTP-Anmeldung von open-picpak ist kryptografisch stärker, für unser Bedrohungsmodell
(Lesezugriff auf die Bilder eines Rahmens, Transport per HTTPS) aber unverhältnismäßig komplex;
sie bleibt als spätere Option offen.

### III. Hardware-Wahrheit: 400×300, exakt 4 Farben

- Zielformat ist 400×300 Pixel mit genau den Farben Schwarz, Weiß, Rot und Gelb (BWRY).
- Skalierung, Zuschnitt, Farbreduktion und Dithering passieren serverseitig und MÜSSEN
  deterministisch sein (gleiche Eingabe → bitgleiche Ausgabe).
- Pixel-Editor und Vorschau arbeiten auf exakt diesem Format und dieser Palette; was die
  Web-Oberfläche zeigt, ist was der Rahmen anzeigt.

Begründung: Abweichungen zwischen Vorschau und Rahmen sind bei 19 s Refresh teuer zu debuggen.

### IV. Einfachheit / YAGNI

- Zunächst gibt es genau einen Nutzer (Admin), der alle Rahmen verwaltet.
- Das Datenmodell DARF Mehrbenutzerfähigkeit nicht verbauen (Rahmen und Bilder haben einen
  Eigentümer), Mehrbenutzer-Features werden aber erst gebaut, wenn sie spezifiziert sind.
- Neue Abhängigkeiten, Dienste oder Infrastruktur brauchen eine Begründung im Plan.

Begründung: Kleines Hobbyprojekt; Komplexität kostet Wartung und Angriffsfläche.

### V. Testbarkeit ohne Hardware

- Bildpipeline und Geräte-API MÜSSEN automatisierte Tests haben (inkl. Golden-Files für die
  Bildkonvertierung).
- Ein Geräte-Simulator (Skript/Testclient) ersetzt die echten Rahmen in Tests und bei der
  Entwicklung.
- Sicherheitsrelevantes Verhalten (ungültiger/widerrufener Key, fremde Bilder) MUSS getestet sein.

Begründung: Es gibt nur zwei physische Rahmen, und Flashen/Refresh ist langsam.

### VI. open-picpak-Kompatibilität & Lizenzhygiene

- Die Rahmen laufen mit der Firmware von open-picpak (MPL-2.0). Die Geräteschnittstelle orientiert
  sich an deren Möglichkeiten; Abweichungen oder Firmware-Anpassungen werden im Plan dokumentiert.
- Übernommener oder angepasster MPL-Code behält Lizenz- und Copyright-Hinweise.
- Hersteller-Firmware, Hersteller-Keys oder Gerätekennungen DÜRFEN NICHT ins Repository.

Begründung: Rechtssicherheit und die Möglichkeit, Verbesserungen upstream zurückzugeben.

## Technische Rahmenbedingungen

- Zielgerät: PicPak 4,2″, ESP32-C3, 400×300 BWRY, voller Refresh ca. 19 s, Akkubetrieb.
- Server: öffentlich gehostet, HTTPS, eine Instanz mit einfacher Persistenz reicht.
- Bilder werden zusätzlich zur aufbereiteten Version im Original gespeichert, damit sie mit
  geänderten Einstellungen neu konvertiert werden können.
- Projekt- und Spezifikationsdokumentation ist auf Deutsch; Code-Bezeichner auf Englisch.

## Entwicklungsablauf & Qualitätstore

- Features durchlaufen den Spec-Kit-Ablauf: specify → (clarify) → plan → tasks → implement.
- Es gibt keine lokale Entwicklungsumgebung. Getestet wird auf der Stage **dev** bei all-inkl
  (`picpack-dev.meconbe.de`, per SSH); Live-Betrieb ist die Stage **prod** (`picpack.meconbe.de`).
  Jede Stage hat eigene Datenbank und eigene `config.php`; Tests nutzen eine eigene Test-Datenbank.
- Zusätzlich laufen alle Tests automatisch in GitHub Actions (CI) bei jedem Push und Pull Request, gegen eine
  Wegwerf-Datenbank. Deployments laufen über einen Workflow: dev automatisch nach grüner CI auf `main`, prod nur nach
  ausdrücklicher Freigabe des Nutzers, nämlich „Approve“ durch den Repo-Eigentümer als einzigen Required Reviewer im
  Environment `production` (Spec 012; der Workflow prüft diese Regel vor jedem prod-Lauf), und nur aus einem
  Merge-Commit auf `main`. Der manuelle Start mit Bestätigung (Spec 011) bleibt als Option und braucht ebenfalls die
  Freigabe.
  Zugangsdaten für das Deployment liegen ausschließlich als GitHub-Secrets vor. Der Workflow lädt per FTPS (TLS mit
  Zertifikatsprüfung) hoch und stößt Migrationen über einen geschützten, nach außen unauffälligen Endpunkt mit eigenem
  Deploy-Token an (Spec 010); auf dem Server liegt davon nur der Hash.
- Debug-Ausgaben landen ausschließlich in Logdateien außerhalb des Webroots, nie in HTTP-Antworten.
- Vor dem Deployment auf prod: CI grün und Stand auf dev deployt, kein Secret im Diff, Constitution-Check im Plan
  bestanden.
- Änderungen an der Geräte-API werden mit dem Geräte-Simulator getestet, bevor sie auf echte
  Rahmen gehen.

## Architekturdokumentation

- Die Architektur ist nach arc42 unter `docs/arc42/` beschrieben, ein Dokument je Kapitel. Sie MUSS immer aktuell
  sein: Jede Spec, die Bausteine, Schnittstellen, Abläufe, Verteilung, Sicherheitskonzepte oder Entscheidungen ändert,
  aktualisiert die betroffenen Kapitel im selben Pull Request; neue Entscheidungen kommen als ADR mit Datum und
  verworfenen Alternativen in Kapitel 9. Diagramme folgen dem Abschnitt „Spec Kit, arc42 und Diagramme“.
- Jeder Plan nennt im Constitution Check, welche arc42-Kapitel betroffen sind (oder dass keines betroffen ist).
- Das Repository ist öffentlich. Geheimnisse (Passwörter, Schlüssel, Tokens, Inhalte von `config/config.php`) DÜRFEN
  NIE hinein; vor jedem Push wird der Diff darauf geprüft.

Begründung: Außenstehende und künftige Mitwirkende verstehen das System nur, wenn Doku und Code übereinstimmen.

## Spec Kit, arc42 und Diagramme

Regel des Eigentümers für alle seine Repositories (Vorbild: Pocket Concierge, Prinzip VIII):

- Jede Änderung läuft über Spec Kit (spec → plan → tasks → implement, eine Spec je Feature unter `specs/`); die
  Architektur steht als arc42 unter `docs/arc42/`, ein Kapitel je Markdown-Datei.
- Alle Grafiken MÜSSEN als PlantUML mit C4-PlantUML direkt im Markdown stehen, als ```` ```plantuml ````-Block.
  Bilder, eigene `.puml`-Dateien und Mermaid DÜRFEN NICHT eingecheckt werden. Strukturen als C4 (Kontext, Container,
  Komponente, Verteilung), Abläufe als Sequenz. Includes nur über Namen der lokalen Kopie in `tools/plantuml/`
  (`!include C4_Container.puml` usw., dazu `!include stil.puml`).
- Jedes Diagramm passt auf DIN A4 hochkant (höchstens 800 × 1200 px), ist eher vertikal, hat wenige Elemente und
  zeigt das Warum; Details gehören in Tabellen und Text.
- Gerendert wird nur lokal (Werkzeug `tools/plantuml/pumldoc.py`, CI „Docs“), nie über einen fremden Online-Renderer.
  Die CI prüft Renderbarkeit, Format und dass kein Mermaid vorkommt.

Begründung: Diagramme als Text lassen sich im Pull Request prüfen und veralten nicht unbemerkt; eine Regel für alle
Repos spart Umgewöhnung, und lokales Rendern gibt keine Inhalte an Dritte.

## Governance

Diese Constitution hat Vorrang vor anderen Konventionen im Projekt. Änderungen erfolgen über
`/speckit-constitution`, werden mit Begründung dokumentiert und nach Semantic Versioning
versioniert (MAJOR: Prinzip entfernt/umdefiniert, MINOR: Prinzip/Abschnitt ergänzt,
PATCH: Klarstellungen). Jeder Plan prüft die Einhaltung im Abschnitt „Constitution Check";
Verstöße müssen dort begründet werden.

**Version**: 1.4.0 | **Ratified**: 2026-11-12 | **Last Amended**: 2026-11-30

<!-- 1.4.0 (MINOR, Spec 013): Abschnitt Spec Kit, arc42 und Diagramme (PlantUML C4 im Markdown, kein Mermaid). -->

<!-- 1.3.0 (MINOR, Spec 012): Abschnitt Architekturdokumentation (arc42 aktuell halten), prod-Freigabe per Required Reviewer, Repo öffentlich. -->

<!-- 1.2.2 (PATCH, Spec 011): Freigabe für prod = manueller Start des Eigentümers mit Bestätigung statt Required Reviewer. -->
<!-- 1.2.1 (PATCH, Spec 010): Deploy per FTPS statt SSH, Migrationen über geschützten Endpunkt mit Deploy-Token. -->
<!-- 1.2.0 (MINOR, Spec 009): Qualitätstore um CI (GitHub Actions) und Deploy-Workflow mit Freigabe für prod ergänzt. -->
