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

    /** @param ?\DateTimeImmutable $pausedUntil aktive Pause (Spec 006) hat Vorrang vor dem Wochenplan */
    public static function secondsUntilNextWake(Schedule $s, \DateTimeImmutable $now, ?\DateTimeImmutable $pausedUntil = null): int
    {
        if ($pausedUntil !== null && $pausedUntil > $now) {
            return max(self::MIN, min(self::MAX, $pausedUntil->getTimestamp() - $now->getTimestamp()));
        }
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
