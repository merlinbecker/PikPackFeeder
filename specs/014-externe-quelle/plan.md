# Implementation Plan: Externe Quelle je Rahmen

**Branch**: `014-externe-quelle` | **Date**: 2026-12-01 | **Spec**: [spec.md](spec.md)

## Summary

Je Rahmen eine optionale externe Quelle (URL, verschlüsselter Bearer-Schlüssel). `PullFrameSource` sitzt als Dekorator
vor `ModeFrameSource`: Im Modus `push` mit Quelle holt er beim Kontakt synchron das Bild (curl, 2 s/4 s, kein
Redirect, ≤ 2 MB), prüft es mit `PushConverter` und schreibt es über den aus `PushEndpoint` herausgelösten Dienst
`LiveSlot` in den Live-Bildplatz. Danach liefert `ModeFrameSource` wie bisher den Live-Bildplatz aus, bei jedem Fehler
also das zuletzt geholte Bild. Vertrag: [contracts/picpak-pull.md](contracts/picpak-pull.md).

## Technical Context

**Language/Version**: PHP 8.5 (all-inkl `php85`), keine neuen Bibliotheken; PHP-Erweiterungen `curl` und `sodium`
(Standard, Annahme A-001)
**Storage**: MariaDB, Migration `007_pull_source.sql`; Bilder wie bisher über `ImageStore`
**Testing**: PHPUnit 12, Unit + Integration; die Quelle wird durch eine Attrappe (`PullHttp`) ersetzt, kein Netz
**Constraints**: Shared Hosting ohne Hintergrundprozesse → nur synchron beim Kontakt; Antwortzeit an den Rahmen
höchstens 4 s länger als bisher

## Constitution Check

| Prinzip | Bewertung |
|---|---|
| I Security First | Schlüssel der Quelle muss im Klartext gesendet werden, daher kein Hash: verschlüsselt mit secretbox, Schlüssel nur in `config.php` (nicht im Repo, nicht in der DB); in UI nur letzte 4 Zeichen, nie im Log. Nur `https` mit Zertifikatsprüfung, keine Redirects, Größenlimit, Bild wird wie ein Push-Upload geprüft. Admin-Routen mit Login und CSRF. ✅ |
| II Versionierte API | Geräte-API `/api/device/v1` unverändert (Kopfzeilen, Codes); höchstens 4 s längere Antwortzeit. Ausgehender Vertrag v1 versioniert. ✅ |
| III 400×300, 4 Farben | Gleiche Pipeline wie die Push-API (`dither=none`), kein Skalieren. ✅ |
| IV Einfachheit | Keine neue Bibliothek; `curl`/`sodium` sind PHP-Standard. Eine Tabelle, ein Dekorator, kein Cron. ✅ |
| V Testbarkeit | Attrappe der Quelle, Integrationstests aller Vertragsfälle, Unit-Tests für Client und Verschlüsselung. ✅ |
| VI open-picpak | Firmware unverändert. ✅ |

**arc42**: betroffen sind Kapitel 3 (Quelle als Nachbarsystem), 5 (Bausteine `PullFrameSource`, `PullClient`,
`LiveSlot`, `SecretBox`, Tabelle), 6 (Sequenz „Rahmen holt Bild mit externer Quelle“), 7 (`pull_secret` in
`config.php`), 8 (Schlüssel der Quelle, ausgehende Anfragen), 9 (ADR 22), 11 (Risiken: Antwortzeit, Schlüssel im Feeder,
SSRF durch Admin) sowie `docs/betrieb.md`.

## Entscheidungen (research)

- **R1 Ort des Abrufs**: Dekorator `Device\PullFrameSource` vor `ModeFrameSource` statt Logik in `FrameEndpoint`:
  Endpunkt bleibt schlank, `ModeFrameSource` unverändert zuständig für die Auswahl.
- **R2 Weckzeit**: `FrameSource::currentFrame(array $frame, DateTimeImmutable $now, ?DateTimeImmutable $nextWake = null)`;
  `FrameEndpoint` übergibt `now + X-Next-Wake-Seconds` (dieselbe Zeit, die er als `expected_next_at` speichert).
- **R3 HTTP**: Schnittstelle `Pull\PullHttp` mit Implementierung `CurlPullHttp` (`CURLOPT_PROTOCOLS = HTTPS`,
  `FOLLOWLOCATION = false`, `CONNECTTIMEOUT_MS = 2000`, `TIMEOUT_MS = 4000`, `NOSIGNAL`, Schreib-Callback bricht bei mehr
  als 2 MB ab). `Pull\PullClient` baut die Anfrage und bildet Antworten auf `PullResult` ab; Tests ersetzen `PullHttp`.
  Verworfen: Streams (`file_get_contents` mit Kontext) – kein getrennter Verbindungs- und Gesamt-Timeout, Redirect-
  und Größenkontrolle umständlicher.
- **R4 Verschlüsselung**: `Util\SecretBox` mit `sodium_crypto_secretbox`, Schlüssel = BLAKE2b-256 von `pull_secret`
  mit festem Kontext, Zufalls-Nonce je Verschlüsselung, Format `v1:` + base64(Nonce ‖ Chiffrat). Verworfen: OpenSSL
  AES-GCM (mehr Stellschrauben), Klartext in der DB (ein DB-Abzug allein verriete den Schlüssel).
- **R5 LiveSlot**: `Image\LiveSlot::store(ownerId, frameId, bytes, ConversionResult, dither)` = bisheriges
  `PushEndpoint::storeLive` samt Dateien; Push-API ruft es unverändert auf.
- **R6 Prüfung**: `PushConverter::detectMime`, `plausibleSize`, `convert($bytes, 'none')` wie in `PushEndpoint`.
- **R7 Wartezeit**: `retry_after` in der Tabelle; 429 → `Retry-After` (60 s … 24 h), andere Fehler → 60 s.
- **R8 Verfügbarkeit**: `App` baut `SecretBox` nur, wenn `pull_secret` ≥ 32 Zeichen und `sodium` vorhanden ist, und
  `CurlPullHttp` nur mit `curl`. Fehlt etwas, sind Abruf und Speichern aus; die Rahmenseite nennt den Grund.
- **R9 Tests**: `App` bekommt optional eine `PullHttp`-Instanz (wie `DeploySettings`), damit Integrationstests die
  Attrappe einsetzen.

## Project Structure

```text
migrations/007_pull_source.sql
src/Util/SecretBox.php               secretbox mit Schlüssel aus pull_secret
src/Pull/PullHttp.php                Schnittstelle GET mit Kopfzeilen → PullHttpResponse
src/Pull/PullHttpResponse.php        Status, Kopfzeilen, Körper bzw. Fehlerart
src/Pull/CurlPullHttp.php            curl: https, kein Redirect, 2 s/4 s, ≤ 2 MB
src/Pull/PullClient.php              Vertrag v1: Anfrage bauen, Antwort → PullResult
src/Pull/PullResult.php              Kurzstatus, Bild, ETag, Retry-After
src/Pull/PullSettings.php            Verfügbarkeit (Secret, Erweiterungen) und Bausteine
src/Db/PullSourceRepository.php      find, save, delete, recordFetch
src/Image/LiveSlot.php               aus PushEndpoint::storeLive
src/Device/PullFrameSource.php       Dekorator vor ModeFrameSource
src/Device/FrameSource.php           + ?nextWake; ModeFrameSource, PlaylistService angepasst
src/Device/FrameEndpoint.php         reicht nextWake durch
src/Push/PushEndpoint.php            nutzt LiveSlot
src/App.php                          Verdrahtung, Routen /frames/{id}/source…
src/Admin/FrameController.php        saveSource, deleteSource, testSource
templates/frames/show.php            Abschnitt „Externe Quelle“
config/config.example.php            pull_secret (Platzhalter)
.github/workflows/ci.yml             Erweiterungen curl, sodium ausdrücklich
tests/Unit/Util/SecretBoxTest.php, tests/Unit/Pull/PullClientTest.php, tests/Unit/Pull/CurlPullHttpTest.php
tests/Integration/PullSourceTest.php, tests/Integration/FakePullHttp.php
```

## Complexity Tracking

Keine Verstöße.
