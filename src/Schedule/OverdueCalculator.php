<?php
declare(strict_types=1);

namespace PicPakFeeder\Schedule;

/**
 * Überfällig-Status eines Rahmens (research.md R9):
 * überfällig, wenn now > expectedNext + max(600 s, 2 × pollInterval).
 */
final class OverdueCalculator
{
    public const string NEVER = 'never';
    public const string OK = 'ok';
    public const string OVERDUE = 'overdue';

    private const int MIN_GRACE_S = 600;

    public static function status(
        ?\DateTimeImmutable $lastSeen,
        ?\DateTimeImmutable $expectedNext,
        int $pollIntervalS,
        \DateTimeImmutable $now,
    ): string {
        if ($lastSeen === null) {
            return self::NEVER;
        }
        if ($expectedNext === null) {
            return self::OK;
        }
        $grace = max(self::MIN_GRACE_S, 2 * $pollIntervalS);
        return $now->getTimestamp() > $expectedNext->getTimestamp() + $grace ? self::OVERDUE : self::OK;
    }
}
