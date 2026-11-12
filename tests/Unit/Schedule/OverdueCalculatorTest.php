<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Schedule;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Schedule\OverdueCalculator;

final class OverdueCalculatorTest extends TestCase
{
    private static function t(string $s): \DateTimeImmutable
    {
        return new \DateTimeImmutable($s, new \DateTimeZone('Europe/Berlin'));
    }

    public function testNeverSeen(): void
    {
        self::assertSame('never', OverdueCalculator::status(null, null, 900, self::t('2026-11-10 10:00')));
        self::assertSame('never', OverdueCalculator::status(null, self::t('2026-11-01 10:00'), 900, self::t('2026-11-10 10:00')));
    }

    public function testSeenWithoutExpectedNextIsOk(): void
    {
        self::assertSame('ok', OverdueCalculator::status(self::t('2026-01-01 10:00'), null, 900, self::t('2026-11-10 10:00')));
    }

    public function testGraceIsAtLeastTenMinutes(): void
    {
        // Intervall 60 → 2×60 = 120 < 600 → Toleranz 600 s
        $seen = self::t('2026-11-10 10:00');
        $next = self::t('2026-11-10 10:01');
        self::assertSame('ok', OverdueCalculator::status($seen, $next, 60, self::t('2026-11-10 10:11')));
        self::assertSame('overdue', OverdueCalculator::status($seen, $next, 60, self::t('2026-11-10 10:11:01')));
    }

    public function testGraceIsTwiceInterval(): void
    {
        // Intervall 900 → Toleranz 1800 s
        $seen = self::t('2026-11-10 10:00');
        $next = self::t('2026-11-10 10:15');
        self::assertSame('ok', OverdueCalculator::status($seen, $next, 900, self::t('2026-11-10 10:30')));
        self::assertSame('ok', OverdueCalculator::status($seen, $next, 900, self::t('2026-11-10 10:45')));
        self::assertSame('overdue', OverdueCalculator::status($seen, $next, 900, self::t('2026-11-10 10:45:01')));
    }

    public function testBeforeExpectedIsOk(): void
    {
        $seen = self::t('2026-11-10 10:00');
        $next = self::t('2026-11-11 07:00');
        self::assertSame('ok', OverdueCalculator::status($seen, $next, 900, self::t('2026-11-10 23:00')));
    }

    public function testMixedTimezonesCompareAbsoluteInstants(): void
    {
        $seen = self::t('2026-11-10 10:00');
        $next = self::t('2026-11-10 10:15'); // 09:15 UTC
        $now = new \DateTimeImmutable('2026-11-10 09:45:01', new \DateTimeZone('UTC'));
        self::assertSame('overdue', OverdueCalculator::status($seen, $next, 900, $now));
    }
}
