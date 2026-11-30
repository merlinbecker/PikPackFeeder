# Contract: Migrations-Endpunkt

`POST /internal/deploy/v1/migrate`

| Anfrage | Antwort |
|---|---|
| Header `Authorization: Bearer ppd_<43 Zeichen>`, Body leer | |
| gültiger Token, Sperre frei | `200 application/json` `{"applied": ["007_….sql"], "schema_version": "007_….sql", "app_version": "<commit>"}` |
| gültiger Token, nichts zu tun | `200` `{"applied": [], "schema_version": "<letzte>", "app_version": …}` |
| gültiger Token, anderer Lauf aktiv | `409` `{"error": "locked"}` + `Retry-After: 10` |
| gültiger Token, Migration scheitert | `500` `{"error": "migration_failed"}` (Details nur im Server-Log) |
| kein/falscher Token, kein Token eingerichtet, gedrosselt, andere Methode | `404 text/plain` `Nicht gefunden` – identisch mit einer unbekannten URL |

Alle JSON-Antworten: `Cache-Control: no-store` (die 404-Antwort bleibt bewusst identisch mit der einer unbekannten URL). `app_version` ist der Inhalt der Datei `VERSION` (Commit-SHA, 7–40 Hex-Zeichen)
oder `null`. `schema_version` ist die zuletzt (alphabetisch) angewendete Migration oder `null`.

Drosselung: jeder Fehlversuch zählt in `login_attempts` (wie der Admin-Login); ab 5 in 15 Minuten wird die IP 15 Minuten
lang ohne Token-Prüfung abgewiesen.
