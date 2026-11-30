# Feature Specification: Push-Upload-API und Modus je Rahmen („Bilder“ / „Concierge“)

**Feature Branch**: `008-push-upload-api` | **Created**: 2026-11-30 | **Status**: In Umsetzung

## Ziel

Ein externer Dienst (z. B. ein Assistent, der Tagesinfos rendert) soll einem Rahmen direkt ein fertiges
400×300-Bild schicken können, ohne Admin-Login und ohne den Umweg über die Bildbibliothek. Der Rahmen
zeigt dieses Bild bei seiner nächsten Meldung. Pro Rahmen wird festgelegt, ob er seine Playlist zeigt
(Modus „Bilder“) oder ausschließlich das gepushte Bild (Modus „Concierge“).

## User Story 1 – Bild per API auf einen Rahmen schieben (P1)

Als externer Dienst sende ich mit einem Upload-Schlüssel, der nur für einen Rahmen gilt, ein PNG in
genau 400×300 an `PUT /api/push/v1/frames/{frame_public_id}/image`. Der Server bereitet es wie jedes
andere Bild auf (Farbreduktion, Panel-Format) und legt es im festen Bildplatz „Live“ des Rahmens ab.
Die Antwort sagt mir, welche Version (ETag) jetzt gilt und wann der Rahmen sich voraussichtlich meldet.

**Akzeptanz**
1. Gültiger Schlüssel, passende Rahmen-ID, PNG 400×300 → 200 mit JSON `{etag, applied_at, next_poll_eta}`.
2. Ein PNG, das nur aus den vier Ankerfarben (Schwarz, Weiß, Gelb, Rot) besteht, ergibt bei
   `dither=none` einen Frame, der bitgleich dem erwarteten Panel-Frame entspricht (Golden-Test).
3. Der erste Upload legt den Bildplatz „Live“ an, jeder weitere überschreibt Frame, Vorschau und Original;
   der ETag ändert sich, sobald sich der Frame-Inhalt ändert.
4. Fehlender, unbekannter oder widerrufener Schlüssel → 401. Gültiger Schlüssel, aber andere oder
   unbekannte Rahmen-ID → 404 (nach außen nicht unterscheidbar, ob der Rahmen existiert).
5. Body größer als 2 MB → 413; Inhalt weder PNG noch JPEG → 415; Maße ≠ 400×300 oder unlesbares Bild → 422.
6. Mehr als 5 Fehlversuche (401/404) von einer IP in 15 Minuten → 429 mit `Retry-After`.
7. Zweiter erfolgreicher Upload mit demselben Schlüssel innerhalb von 60 s → 429 mit `Retry-After`
   (Restsekunden); danach wieder 200.

## User Story 2 – Upload-Schlüssel verwalten (P1)

Als Admin erzeuge ich auf der Rahmenseite einen Upload-Schlüssel, sehe ihn genau einmal im Klartext,
kann ihn neu erzeugen (der alte wird sofort ungültig) und widerrufen. Er ist unabhängig vom
Geräteschlüssel des Rahmens: Neu erzeugen/Widerrufen des einen berührt den anderen nicht.

**Akzeptanz**
1. „Upload-Schlüssel erzeugen“ zeigt `ppu_…` einmalig (Seite mit `Cache-Control: no-store`); danach nur noch
   der Hinweis (erste 8 Zeichen), Erstellzeit und letzte Nutzung.
2. Gespeichert wird nur der SHA-256 des Schlüssels.
3. Neu erzeugen → alter Schlüssel liefert 401; Widerrufen → 401.
4. Ein Upload-Schlüssel wird an der Geräte-API nicht akzeptiert und umgekehrt.

## User Story 3 – Modus je Rahmen (P1)

Als Admin stelle ich je Rahmen den Modus um: „Bilder“ (bisheriges Playlist-Verhalten, Standard) oder
„Concierge“ (nur der Live-Bildplatz aus dem Push). Es gibt kein automatisches Abwechseln.

**Akzeptanz**
1. Neue und bestehende Rahmen stehen auf „Bilder“; die Geräte-API verhält sich unverändert.
2. Im Modus „Concierge“ liefert die Geräte-API den Live-Frame (200/304 mit ETag), solange noch keiner
   hochgeladen wurde 204; die Playlist wird ignoriert und nicht weitergeschaltet.
3. Zurück auf „Bilder“ → wieder Playlist.
4. Zeitplan, Pause und `X-Next-Wake-Seconds` gelten in beiden Modi unverändert.
5. Uploads sind in beiden Modi möglich; im Modus „Bilder“ wird das Live-Bild nur gespeichert, nicht gezeigt.

## Anforderungen

- **FR-001** Endpunkt `PUT /api/push/v1/frames/{frame_public_id}/image`, Authentisierung ausschließlich über
  `Authorization: Bearer ppu_<43 Zeichen base64url>` (256 Bit Zufall), nie in der URL.
- **FR-002** Upload-Schlüssel gelten für genau einen Rahmen, werden nur als SHA-256 gespeichert (eigene Tabelle mit
  frame_id, key_hash UNIQUE, key_hint, created_at, last_used_at, revoked) und sind vom Geräteschlüssel `ppk_` getrennt.
- **FR-003** Body: Rohdaten des Bildes (`image/png`, optional `image/jpeg`), höchstens 2 MB. Der Typ wird am Inhalt
  erkannt (Signatur), nicht am `Content-Type`-Header.
- **FR-004** Das Bild muss nach dem Dekodieren genau 400×300 Pixel haben; es wird nicht skaliert oder beschnitten.
- **FR-005** Query-Parameter `dither=none|atkinson`, Standard `none`; anderer Wert → 400.
- **FR-006** Pipeline: Pixel → Quantizer (Palette, BT.601) → FramePacker → Ablage (Frame, Vorschau, Original).
- **FR-007** Antwortcodes: 200, 400 (dither), 401, 404, 413, 415, 422, 429 (beide Ursachen, mit `Retry-After`).
  Fehlerantworten sind JSON `{"error": "<code>"}` ohne interne Details; alle mit `Cache-Control: no-store`.
- **FR-008** Pro Rahmen genau ein Bildplatz „Live“ (Bild mit Quelle „push“ und Bezug auf den Rahmen). Er erscheint
  nicht in der Bildbibliothek und nicht in der Playlist-Auswahl, wird aber auf der Rahmenseite als Vorschau gezeigt.
- **FR-009** `X-Next-Wake-Seconds` wird nur an Antworten der Geräte-API (`/api/device/…`) gehängt, nicht an die Push-API.
- **FR-010** Modus je Rahmen (`images` | `push`, Standard `images`), umschaltbar auf der Rahmenseite (mit CSRF).
- **FR-011** Löschen eines Rahmens entfernt seine Upload-Schlüssel und seinen Live-Bildplatz samt Dateien.
- **FR-012** Optional: CLI `bin/create-upload-key.php <frame_public_id>` gibt einen neuen Schlüssel aus (alter wird ungültig).

## Erfolgskriterien

- **SC-001** Golden-Test: Ankerfarben-PNG → bitgleicher Frame (SHA-256 festgeschrieben).
- **SC-002** Alle Fehlerfälle aus US1 sind durch Integrationstests abgedeckt (falscher, widerrufener, fremder Schlüssel,
  falsche Größe, falscher Typ, zu großer Body, beide Rate-Limits, ETag-Wechsel, Moduswechsel, Geräte-Endpunkt im push-Modus).
- **SC-003** Ein Upload ist bei der nächsten Meldung des Rahmens sichtbar (keine zusätzliche Wartezeit durch den Server).

## Randfälle

- Gleiches Bild zweimal hochgeladen → gleicher ETag, der Rahmen bekommt 304.
- JPEG mit EXIF-Drehung, das gedreht nicht 400×300 ist → 422.
- PNG mit Transparenz → wie bei normalen Uploads auf Weiß gelegt.
- Rahmen pausiert → Upload wird gespeichert, angezeigt nach der Pause (bzw. bei der nächsten Meldung).
- Live-Bild im Editor geändert → nächster Push überschreibt die Änderung.

## Annahmen

- **A-001** Rate-Limit „etwa 1 erfolgreicher Upload pro Minute und Schlüssel“ = mindestens 60 s Abstand zwischen zwei
  erfolgreichen Uploads; `Retry-After` = Restsekunden. Fehlgeschlagene Uploads (413/415/422) zählen nicht.
- **A-002** Die IP-Drosselung nutzt die vorhandene Klasse `Throttle` (5 Fehlversuche / 15 min) mit eigener Tabelle;
  sie zählt 401 und 404, nicht 413/415/422.
- **A-003** Die Prüfreihenfolge ist: Drosselung → Schlüssel (401) → Rahmen-ID (404) → Rate-Limit (429) → `dither` (400) → Größe (413)
  → Typ (415) → Maße (422). Unauthentisierte Clients erfahren so nichts über Format-Regeln.
- **A-004** Ungültiger `dither`-Wert → 400 (nicht in der Liste der Vorgaben; 400 ist für fehlerhafte Parameter üblich).
- **A-005** `etag` im JSON ist der SHA-256 des Frames (hex, ohne Anführungszeichen) – derselbe Wert, den die Geräte-API
  in Anführungszeichen als `ETag` sendet. `applied_at` ist die Serverzeit (ISO 8601, UTC), `next_poll_eta` die erwartete
  nächste Meldung des Rahmens (ISO 8601, UTC) oder `null`, wenn er sich noch nie gemeldet hat.
- **A-006** Pro Rahmen ist höchstens ein Upload-Schlüssel aktiv; „neu erzeugen“ widerruft alle vorherigen.
  Widerrufene Schlüssel bleiben als Zeile erhalten (Nachvollziehbarkeit).
- **A-007** Der Live-Bildplatz trägt den Titel „Live“; er bleibt beim Wechsel auf „Bilder“ erhalten.
- **A-008** Die Push-API ist eine neue, eigenständig versionierte API (`/api/push/v1`); die Geräte-API bleibt unverändert
  (Constitution II).
