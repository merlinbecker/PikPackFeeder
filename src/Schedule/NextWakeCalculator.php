<?php
declare(strict_types=1);

namespace PicPakFeeder\Schedule;

/**
 * Sekunden bis zur nächsten Meldung des Rahmens (FR-023, FR-024, research.md R9).
 */
final class NextWakeCalculator
{
    public const int MIN = 60;
    public const int MAX = 86400;

    public static function secondsUntilNextWake(Schedule $s, \DateTimeImmutable $now): int
    {
        $candidate = $now->modify('+' . $s->pollIntervalS . ' seconds');
        if ($s->isActiveAt($candidate)) {
            $seconds = $s->pollIntervalS;
        } else {
            $next = $s->nextWindowStartAfter($now);
            $seconds = $next === null
                ? $s->pollIntervalS
                : $next->getTimestamp() - $now->getTimestamp();
        }
        return max(self::MIN, min(self::MAX, $seconds));
    }
}
