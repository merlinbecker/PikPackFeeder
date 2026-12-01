# Feature Specification: Externe Quelle je Rahmen (Bild beim Kontakt abholen)

**Feature Branch**: `014-externe-quelle` | **Created**: 2026-12-01 | **Status**: In Umsetzung

## Ziel

Bisher bekommt ein Rahmen im Modus „Concierge“ sein Bild nur, wenn ein externer Dienst es vorher per Push-API
(Spec 008) hochgeladen hat. Der Dienst weiß aber nicht, wann der Rahmen aufwacht, und muss zu festen Zeiten
schicken. Künftig kann je Rahmen eine **externe Quelle** eingetragen werden: Meldet sich der Rahmen, holt der Feeder
synchron das aktuelle Bild von dieser Quelle ab, legt es in den bestehenden Live-Bildplatz und liefert es aus. Fällt
die Quelle aus, bekommt der Rahmen das zuletzt geholte (oder zuletzt gepushte) Bild.

Die Schnittstelle zur Quelle ist im Vertrag [contracts/picpak-pull.md](contracts/picpak-pull.md) festgelegt. Er ist
die unveränderte Kopie des gemeinsamen Vertrags v1 (Gegenstelle: Spec 039 im Nachbar-Repo pocket-concierge) und gilt
für beide Seiten.

## User Story 1 – Rahmen bekommt beim Kontakt das aktuelle Bild der Quelle (P1)

Als Rahmen im Modus „Concierge“ mit eingetragener Quelle melde ich mich wie bisher an der Geräte-API. Der Feeder fragt
die Quelle mit dem gespeicherten Schlüssel, dem letzten ETag und meiner nächsten Weckzeit, prüft ein neues Bild wie
einen Push-Upload und gibt mir sofort das Ergebnis.

**Akzeptanz**
1. Quelle antwortet 200 mit PNG 400×300 in den vier Farben → Bild landet im Live-Bildplatz, der Rahmen bekommt es in
   derselben Antwort (200, neues ETag). Der Frame ist bitgleich zu einem Push-Upload desselben PNG mit `dither=none`.
2. Die Anfrage an die Quelle enthält `Authorization: Bearer <Schlüssel>`, `If-None-Match` mit dem zuletzt erhaltenen
   ETag (falls vorhanden), `X-Next-Poll-Eta` (nächste Weckzeit, ISO 8601 UTC) und `User-Agent: PicPakFeeder/1`.
3. 304, 204, 401, 404, 429, 5xx, Zeitüberschreitung, Netzfehler, Weiterleitung, zu große oder ungültige Antwort →
   Live-Bildplatz unverändert; der Rahmen bekommt das zuletzt geholte bzw. gepushte Bild (oder 204, wenn es keines gibt).
4. Nach 429 fragt der Feeder bis `Retry-After` nicht erneut; nach jedem anderen Fehler frühestens nach 60 s.
5. Die Antwort an den Rahmen (`ETag`, `X-Next-Wake-Seconds`, 304) folgt unverändert den Regeln der Geräte-API.

## User Story 2 – Quelle einrichten und testen (P1)

Als Admin trage ich auf der Rahmenseite unter „Externe Quelle“ URL und Schlüssel ein, sehe danach nur noch die letzten
vier Zeichen des Schlüssels, kann die Quelle entfernen und mit „Quelle testen“ sofort prüfen, ob sie antwortet.

**Akzeptanz**
1. Nur `https://`-URLs ohne Zugangsdaten in der URL werden angenommen; sonst Fehlermeldung, nichts gespeichert.
2. Der Schlüssel wird verschlüsselt gespeichert (libsodium `secretbox`, Schlüssel aus `config.php`); in der Oberfläche
   und im Log erscheint er nie wieder, nur `…` plus letzte vier Zeichen.
3. Beim Ändern der URL ohne neuen Schlüssel bleibt der alte Schlüssel; ETag und Wartezeit werden zurückgesetzt.
4. „Quelle testen“ fragt die Quelle ohne `If-None-Match`, prüft ein Bild wie beim Abruf und meldet das Ergebnis
   (z. B. „200, Bild gültig“, „401, Schlüssel abgelehnt“). Der Live-Bildplatz bleibt dabei unverändert.
5. Die Seite zeigt den letzten Abruf: Zeit, Status, ETag-Anfang.
6. Fehlt `pull_secret` in `config.php` oder eine nötige PHP-Erweiterung (`sodium`, `curl`), zeigt die Seite das als
   Hinweis; Speichern ist dann nicht möglich und Rahmen verhalten sich wie bisher.

## Anforderungen

- **FR-001** Tabelle `frame_pull_sources` (eine Quelle je Rahmen, siehe [data-model.md](data-model.md)); Löschen des
  Rahmens löscht die Quelle.
- **FR-002** Abgeholt wird nur im Modus `push` mit eingetragener Quelle und nur beim Kontakt des Rahmens an der
  Geräte-API (kein Cron, keine Hintergrundprozesse), höchstens einmal je Kontakt.
- **FR-003** HTTP-Client: nur `https`, keine Weiterleitungen, Verbindungsaufbau höchstens 2 s, gesamt höchstens 4 s,
  Körper höchstens 2 MB (Abbruch beim Überschreiten), Zertifikatsprüfung an.
- **FR-004** Ein Bild aus der Quelle durchläuft dieselbe Prüfung wie die Push-API (Signatur PNG/JPEG, Maße
  400×300, Dekodieren, Quantizer mit `dither=none`) und wird über denselben Dienst `LiveSlot` gespeichert.
- **FR-005** Der Status jedes Abrufs (Zeit, Kurzstatus, ETag der Quelle, Wartezeit bis) wird gespeichert und im
  Log mit Rahmen-ID, Status und ETag-Anfang vermerkt, nie mit Schlüssel oder Bildinhalt.
- **FR-006** `FrameSource::currentFrame()` erhält die nächste Weckzeit als optionalen dritten Parameter; die
  Geräte-API reicht sie durch.
- **FR-007** Jeder Fehler beim Abholen (auch Ausnahmen) führt zum bisherigen Verhalten; die Geräte-API antwortet nie
  wegen der Quelle mit 5xx.
- **FR-008** Admin-Routen mit Login und CSRF: speichern, entfernen, testen.
- **FR-009** Die Push-API bleibt unverändert und darf parallel in denselben Live-Bildplatz schreiben (der neuere Stand
  gewinnt).

## Erfolgskriterien

- **SC-001** Integrationstests gegen eine Attrappe der Quelle decken 200, 304, 204, 401, 429 (mit `Retry-After`),
  Zeitüberschreitung, kaputtes PNG und falsche Maße ab; bei allen Fehlern bekommt der Rahmen das letzte Bild.
- **SC-002** Die bestehenden Tests (Push-API, Modus, Geräte-API) bleiben unverändert grün.
- **SC-003** Unit-Tests für `SecretBox` (Rundlauf, falscher Schlüssel, manipulierter Text) und `PullClient`
  (Kopfzeilen, Statusauswertung, `http://` abgelehnt).

## Randfälle

- Live-Bildplatz fehlt (z. B. noch nie ein Bild), ETag aber gespeichert → ohne `If-None-Match` fragen.
- Quelle liefert dasselbe Bild mit neuem ETag → gleicher Frame-SHA, der Rahmen bekommt 304.
- `pull_secret` wird geändert → gespeicherte Schlüssel sind nicht mehr lesbar; Status „key_error“, Hinweis in der UI,
  Schlüssel neu eintragen.
- Rahmen im Modus „Bilder“ mit Quelle → keine Abfrage, Quelle bleibt gespeichert.
- Rahmen pausiert → er meldet sich selten; abgeholt wird bei diesen seltenen Meldungen wie sonst.

## Annahmen

- **A-001** `ext-sodium` und `ext-curl` sind bei PHP 8.5 beim Hoster vorhanden (Standard-Builds). Fehlt eine, ist die
  Funktion aus und die Rahmenseite nennt die fehlende Erweiterung; es gibt keinen Rückfall auf Streams, weil diese
  keinen getrennten Verbindungs- und Gesamt-Timeout bieten.
- **A-002** `pull_secret` ist eine beliebige Zeichenkette mit mindestens 32 Zeichen (Empfehlung: 64 Hex-Zeichen aus
  `random_bytes(32)`). Der secretbox-Schlüssel wird daraus mit BLAKE2b (`sodium_crypto_generichash`) abgeleitet.
  Ohne Wert ist die Funktion aus.
- **A-003** Der Vertrag nennt den Schlüssel `pkd_…`; der Feeder prüft das Präfix nicht, damit auch andere Quellen
  mit eigenem Bearer-Schlüssel funktionieren. Angenommen werden 8–512 druckbare ASCII-Zeichen ohne Leerzeichen.
- **A-004** Ein JPEG von der Quelle wird wie bei der Push-API angenommen (der Vertrag nennt nur PNG); die Kopfzeile
  `Content-Type` ist nicht maßgeblich, nur der Inhalt.
- **A-005** `X-PKK-Ansicht` wird nicht ausgewertet (nur Information der Gegenstelle).
- **A-006** Status 404 der Quelle (Endpunkt abgeschaltet) zählt als Fehler: frühestens nach 60 s erneut.
- **A-007** „Quelle testen“ ändert den Live-Bildplatz und den gespeicherten Abrufstatus nicht; das Ergebnis erscheint als
  Hinweis auf der Seite.
- **A-008** `Retry-After` wird als Sekundenzahl gelesen (HTTP-Datum wird wie fehlend behandelt) und auf 60 s bis 24 h
  begrenzt.
- **A-009** Die URL wird nur vom angemeldeten Admin eingetragen. Ziele im internen Netz werden nicht gesperrt
  (Shared Hosting, ein Admin); das Risiko steht in arc42 Kapitel 11.
