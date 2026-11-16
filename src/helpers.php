<?php
declare(strict_types=1);

/** HTML-Escaping für Templates. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Verstecktes CSRF-Feld für Formulare (erwartet $csrf im Template-Scope). */
function csrf_field(string $token): string
{
    return '<input type="hidden" name="_csrf" value="' . e($token) . '">';
}

/** Zeitpunkt in Ortszeit formatieren. */
function fmt_time(?DateTimeImmutable $t, string $tz = 'Europe/Berlin'): string
{
    return $t === null ? '–' : $t->setTimezone(new DateTimeZone($tz))->format('d.m.Y H:i');
}

/** URL einer Datei unter public/ mit Versions-Parameter (Änderungszeit), damit Browser nach Deploys neu laden. */
function asset(string $path): string
{
    $file = PPF_ROOT . '/public' . $path;
    $v = is_file($file) ? (string) filemtime($file) : '0';
    return htmlspecialchars($path . '?v=' . $v, ENT_QUOTES);
}
