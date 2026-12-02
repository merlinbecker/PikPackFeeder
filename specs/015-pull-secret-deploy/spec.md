# Spec 015: pull_secret beim Deploy setzen

**Status:** umgesetzt · Stand 2026-12-02 · **Bezug:** Spec 014 (externe Quelle)

## Problem
Die externe Quelle (Spec 014) braucht `pull_secret` in `config/config.php`. Der Nutzer hat keinen Zugriff auf den Server des Feeders; Handarbeit an `config.php` scheidet aus.

## Anforderungen
- FR-1: `pull_secret` darf zusätzlich aus `config/pull_secret.php` kommen (gibt einen String zurück). Ein echter Wert in `config.php` hat Vorrang; der Platzhalter `PULL_SECRET` aus der Vorlage zählt nicht. Fehlt beides, bleibt die externe Quelle aus (wie bisher).
- FR-2: Der Deploy erzeugt die Datei je Environment (dev, production) aus dem Environment-Secret `PULL_SECRET` und lädt sie per FTPS hoch. Ohne Secret wird nichts hochgeladen.
- FR-3: Der Wert erscheint nie in Ausgaben oder Logs; erlaubt sind 32–256 Zeichen aus `A-Z a-z 0-9 _ -` (passt ohne Escaping in PHP), sonst bricht der Deploy ab.
- FR-4: `config/pull_secret.php` steht in `.gitignore` und im Secret-Check der CI.

## Annahmen
- Das Secret setzt der Concierge mit `gh secret set PULL_SECRET --env <stage>`; erzeugt z. B. mit `openssl rand -hex 32`.
- Ändert sich das Secret, müssen die Quellen-Schlüssel im Feeder neu eingetragen werden (wie bei `config.php`).
