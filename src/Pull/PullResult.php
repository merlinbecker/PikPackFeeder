<?php
declare(strict_types=1);

namespace PicPakFeeder\Pull;

/**
 * Spec 014: ausgewertete Antwort der Quelle. $status ist der Kurzstatus aus data-model.md: HTTP-Code als Text
 * ('200', '304', '204', '401', '404', '429', '503' …) oder 'timeout', 'network', 'too_large', 'redirect',
 * 'bad_status', 'bad_url'.
 */
final class PullResult
{
    public function __construct(
        public readonly string $status,
        public readonly ?string $body = null,
        public readonly ?string $etag = null,
        public readonly ?int $retryAfterS = null,
    ) {
    }

    /** 200, 204 und 304 sind reguläre Antworten; alles andere zählt als Fehler (Wartezeit vor dem nächsten Abruf). */
    public static function isError(string $status): bool
    {
        return !in_array($status, ['200', '204', '304'], true);
    }
}
