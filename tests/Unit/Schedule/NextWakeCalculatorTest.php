<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Schedule;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Schedule\NextWakeCalculator;
use PicPakFeeder\Schedule\Schedule;
use PicPakFeeder\Schedule\ScheduleWindow;

final class NextWakeCalculatorTest extends TestCase
{
    private static function tz(): \DateTimeZone
    {
        return new \DateTimeZone('Europe/Berlin');
    }

    private static function at(string $local): \DateTimeImmutable
    {
        return new \DateTimeImmutable($local, self::tz());
    }

    /** @param list<int> $days */
    private static function schedule(array $days, int $start, int $end, int $interval = 900): Schedule
    {
        $windows = [];
        foreach ($days as $d) {
            $windows[] = new ScheduleWindow($d, $start, $end);
        }
        return new Schedule($windows, $interval, self::tz());
    }

    /** Mo–Fr 07:00–19:00, Intervall 900 */
    private static function weekdays(int $interval = 900): Schedule
    {
        return self::schedule([1, 2, 3, 4, 5], 7 * 60, 19 * 60, $interval);
    }

    /** Tatsächlich vergangene Sekunden zwischen zwei absoluten Zeitpunkten (mit expliziten Offsets). */
    private static function elapsed(string $from, string $to): int
    {
        return (new \DateTimeImmutable($to))->getTimestamp() - (new \DateTimeImmutable($from))->getTimestamp();
    }

    public function testConstants(): void
    {
        self::assertSame(60, NextWakeCalculator::MIN);
        self::assertSame(86400, NextWakeCalculator::MAX);
    }

    public function testInsideWindowReturnsInterval(): void
    {
        // Di 2026-11-10 10:00
        self::assertSame(900, NextWakeCalculator::secondsUntilNextWake(self::weekdays(), self::at('2026-11-10 10:00')));
    }

    public function testCandidateStillInsideWindowReturnsInterval(): void
    {
        // 18:44 + 15 min = 18:59 → noch im Fenster
        self::assertSame(900, NextWakeCalculator::secondsUntilNextWake(self::weekdays(), self::at('2026-11-10 18:44')));
    }

    public function testCandidateLeavesWindowWakesAtNextWindowStart(): void
    {
        // Di 18:55 → Kandidat 19:10 außerhalb → Mi 07:00 = 12 h 05 min
        self::assertSame(43500, NextWakeCalculator::secondsUntilNextWake(self::weekdays(), self::at('2026-11-10 18:55')));
        // Intervall 3600: Di 18:30 → Kandidat 19:30 außerhalb → Mi 07:00 = 12 h 30 min
        self::assertSame(45000, NextWakeCalculator::secondsUntilNextWake(self::weekdays(3600), self::at('2026-11-10 18:30')));
    }

    public function testFridayEveningClampedToMax(): void
    {
        // Fr 19:30 → Mo 07:00 wären 59,5 h
        self::assertSame(86400, NextWakeCalculator::secondsUntilNextWake(self::weekdays(), self::at('2026-11-13 19:30')));
    }

    public function testSaturdayEveningClampedToMax(): void
    {
        // Sa 19:30 → Mo 07:00 wären 35,5 h
        self::assertSame(86400, NextWakeCalculator::secondsUntilNextWake(self::weekdays(), self::at('2026-11-14 19:30')));
    }

    public function testSundayMorningWakesMondayAtSeven(): void
    {
        // So 08:00 → Mo 07:00 = 23 h
        $s = NextWakeCalculator::secondsUntilNextWake(self::weekdays(), self::at('2026-11-15 08:00'));
        self::assertSame(82800, $s);
        self::assertLessThan(86400, $s);
    }

    public function testNoWindowsReturnsInterval(): void
    {
        $s = new Schedule([], 900, self::tz());
        self::assertSame(900, NextWakeCalculator::secondsUntilNextWake($s, self::at('2026-11-15 03:00')));
        $s = new Schedule([], 86400, self::tz());
        self::assertSame(86400, NextWakeCalculator::secondsUntilNextWake($s, self::at('2026-11-15 03:00')));
    }

    public function testShortDistanceClampedToMin(): void
    {
        // Kurzes Fenster 07:00–07:05: Di 06:59:30 → Kandidat 07:14:30 außerhalb → Beginn in 30 s → 60
        $s = self::schedule([1, 2, 3, 4, 5], 7 * 60, 7 * 60 + 5);
        self::assertSame(60, NextWakeCalculator::secondsUntilNextWake($s, self::at('2026-11-10 06:59:30')));
        self::assertSame(60, NextWakeCalculator::secondsUntilNextWake($s, self::at('2026-11-10 06:59:59')));
        // Mo–Fr 07:00–19:00: Kandidat 07:14:30 liegt im Fenster → Intervall
        self::assertSame(900, NextWakeCalculator::secondsUntilNextWake(self::weekdays(), self::at('2026-11-10 06:59:30')));
    }

    public function testMidnightCrossingWindow(): void
    {
        // täglich 22:00–02:00
        $s = self::schedule([1, 2, 3, 4, 5, 6, 7], 22 * 60, 2 * 60);
        self::assertSame(900, NextWakeCalculator::secondsUntilNextWake($s, self::at('2026-11-10 01:00')));
        self::assertSame(900, NextWakeCalculator::secondsUntilNextWake($s, self::at('2026-11-09 23:50')));
        // Di 01:50 → Kandidat 02:05 außerhalb → Di 22:00 = 20 h 10 min
        self::assertSame(72600, NextWakeCalculator::secondsUntilNextWake($s, self::at('2026-11-10 01:50')));
        // Di 03:00 → Di 22:00 = 19 h
        self::assertSame(68400, NextWakeCalculator::secondsUntilNextWake($s, self::at('2026-11-10 03:00')));
    }

    public function testDstSpringForwardWeekdaysSaturdayToMonday(): void
    {
        // Umstellung So 2026-03-29 02:00 CET → 03:00 CEST
        $real = self::elapsed('2026-03-28 19:30:00+01:00', '2026-03-30 07:00:00+02:00');
        self::assertSame(124200, $real);
        self::assertSame(
            min(86400, $real),
            NextWakeCalculator::secondsUntilNextWake(self::weekdays(), self::at('2026-03-28 19:30')),
        );
        // Sonntagabend nach der Umstellung → Mo 07:00 Ortszeit
        self::assertSame(
            self::elapsed('2026-03-29 20:00:00+02:00', '2026-03-30 07:00:00+02:00'),
            NextWakeCalculator::secondsUntilNextWake(self::weekdays(), self::at('2026-03-29 20:00')),
        );
    }

    public function testDstFallBackWeekdaysSaturdayToMonday(): void
    {
        // Umstellung So 2026-10-25 03:00 CEST → 02:00 CET
        $real = self::elapsed('2026-10-24 19:30:00+02:00', '2026-10-26 07:00:00+01:00');
        self::assertSame(131400, $real);
        self::assertSame(
            min(86400, $real),
            NextWakeCalculator::secondsUntilNextWake(self::weekdays(), self::at('2026-10-24 19:30')),
        );
        self::assertSame(
            self::elapsed('2026-10-25 08:00:00+01:00', '2026-10-26 07:00:00+01:00'),
            NextWakeCalculator::secondsUntilNextWake(self::weekdays(), self::at('2026-10-25 08:00')),
        );
    }

    public function testDstSpringForwardAcrossTransitionUnclamped(): void
    {
        // täglich 07:00–19:00: Sa 19:30 CET → So 07:00 CEST = 11,5 h Wanduhr, aber nur 10,5 h real
        $s = self::schedule([1, 2, 3, 4, 5, 6, 7], 7 * 60, 19 * 60);
        $real = self::elapsed('2026-03-28 19:30:00+01:00', '2026-03-29 07:00:00+02:00');
        self::assertSame(37800, $real);
        self::assertSame($real, NextWakeCalculator::secondsUntilNextWake($s, self::at('2026-03-28 19:30')));
    }

    public function testDstFallBackAcrossTransitionUnclamped(): void
    {
        // täglich 07:00–19:00: Sa 19:30 CEST → So 07:00 CET = 11,5 h Wanduhr, aber 12,5 h real
        $s = self::schedule([1, 2, 3, 4, 5, 6, 7], 7 * 60, 19 * 60);
        $real = self::elapsed('2026-10-24 19:30:00+02:00', '2026-10-25 07:00:00+01:00');
        self::assertSame(45000, $real);
        self::assertSame($real, NextWakeCalculator::secondsUntilNextWake($s, self::at('2026-10-24 19:30')));
    }

    public function testResultAlwaysWithinBounds(): void
    {
        $s = self::weekdays();
        $t = self::at('2026-11-09 00:00');
        for ($i = 0; $i < 7 * 24 * 4; $i++) {
            $sec = NextWakeCalculator::secondsUntilNextWake($s, $t->modify('+' . ($i * 15) . ' minutes'));
            self::assertGreaterThanOrEqual(60, $sec);
            self::assertLessThanOrEqual(86400, $sec);
        }
    }

    // ---------- Spec 006: Pause ----------

    public function testPauseLongerThanOneDayIsCappedAt86400(): void
    {
        $now = self::at('2026-11-12 20:00');
        $until = self::at('2026-11-15 18:00');
        self::assertSame(86400, NextWakeCalculator::secondsUntilNextWake(self::weekdays(), $now, $until));
    }

    public function testPauseWakesExactlyAtEnd(): void
    {
        $now = self::at('2026-11-14 20:00');
        $until = self::at('2026-11-15 18:00');
        self::assertSame(22 * 3600, NextWakeCalculator::secondsUntilNextWake(self::weekdays(), $now, $until));
    }

    public function testPauseOverridesActiveWindow(): void
    {
        // Di 10:00 liegt im Wochenplan-Fenster, Pause bis 12:00 hat Vorrang
        $now = self::at('2026-11-10 10:00');
        self::assertSame(7200, NextWakeCalculator::secondsUntilNextWake(self::weekdays(), $now, self::at('2026-11-10 12:00')));
    }

    public function testExpiredPauseIsIgnored(): void
    {
        $now = self::at('2026-11-10 10:00');
        self::assertSame(900, NextWakeCalculator::secondsUntilNextWake(self::weekdays(), $now, self::at('2026-11-10 10:00')));
        self::assertSame(900, NextWakeCalculator::secondsUntilNextWake(self::weekdays(), $now, self::at('2026-11-09 10:00')));
    }

    public function testPauseEndingWithinAMinuteUsesMinimum(): void
    {
        $now = self::at('2026-11-10 10:00');
        self::assertSame(60, NextWakeCalculator::secondsUntilNextWake(self::weekdays(), $now, self::at('2026-11-10 10:00:20')));
    }
}
