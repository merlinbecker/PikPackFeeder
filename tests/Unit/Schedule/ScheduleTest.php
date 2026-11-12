<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Schedule;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PicPakFeeder\Schedule\Schedule;
use PicPakFeeder\Schedule\ScheduleWindow;

final class ScheduleTest extends TestCase
{
    private static function tz(): \DateTimeZone
    {
        return new \DateTimeZone('Europe/Berlin');
    }

    private static function at(string $local): \DateTimeImmutable
    {
        return new \DateTimeImmutable($local, self::tz());
    }

    /** Mo–Fr 07:00–19:00 */
    private static function weekdays(): Schedule
    {
        $windows = [];
        for ($d = 1; $d <= 5; $d++) {
            $windows[] = new ScheduleWindow($d, 7 * 60, 19 * 60);
        }
        return new Schedule($windows, 900, self::tz());
    }

    // --- ScheduleWindow-Validierung ---

    /** @return array<string, array{int,int,int}> */
    public static function invalidWindows(): array
    {
        return [
            'weekday 0' => [0, 0, 60],
            'weekday 8' => [8, 0, 60],
            'start negative' => [1, -1, 60],
            'start 1440' => [1, 1440, 60],
            'end 0' => [1, 0, 0],
            'end 1441' => [1, 0, 1441],
        ];
    }

    #[DataProvider('invalidWindows')]
    public function testInvalidWindowThrows(int $weekday, int $start, int $end): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ScheduleWindow($weekday, $start, $end);
    }

    public function testValidWindowExposesProperties(): void
    {
        $w = new ScheduleWindow(7, 0, 1440);
        self::assertSame(7, $w->weekday);
        self::assertSame(0, $w->startMinute);
        self::assertSame(1440, $w->endMinute);
    }

    // --- Schedule-Validierung ---

    public function testPollIntervalOutOfRangeThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Schedule([], 59, self::tz());
    }

    public function testPollIntervalTooLargeThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Schedule([], 86401, self::tz());
    }

    public function testNonWindowElementThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Schedule(['nope'], 900, self::tz());
    }

    // --- isActiveAt ---

    public function testNoWindowsIsAlwaysActive(): void
    {
        $s = new Schedule([], 900, self::tz());
        self::assertTrue($s->isActiveAt(self::at('2026-11-15 03:00')));
        self::assertNull($s->nextWindowStartAfter(self::at('2026-11-15 03:00')));
    }

    public function testWeekdayWindowActivity(): void
    {
        $s = self::weekdays();
        self::assertTrue($s->isActiveAt(self::at('2026-11-10 10:00')));   // Di
        self::assertTrue($s->isActiveAt(self::at('2026-11-10 07:00')));   // Beginn inklusiv
        self::assertFalse($s->isActiveAt(self::at('2026-11-10 19:00')));  // Ende exklusiv
        self::assertFalse($s->isActiveAt(self::at('2026-11-10 06:59')));
        self::assertFalse($s->isActiveAt(self::at('2026-11-14 10:00')));  // Sa
    }

    public function testEvaluatesInScheduleTimezoneRegardlessOfInputTimezone(): void
    {
        $s = self::weekdays();
        // 06:30 UTC = 07:30 Berlin (Winterzeit)
        $utc = new \DateTimeImmutable('2026-11-10 06:30', new \DateTimeZone('UTC'));
        self::assertTrue($s->isActiveAt($utc));
    }

    public function testWindowCrossingMidnight(): void
    {
        // Mo 22:00 – Di 02:00
        $s = new Schedule([new ScheduleWindow(1, 22 * 60, 2 * 60)], 900, self::tz());
        self::assertFalse($s->isActiveAt(self::at('2026-11-09 21:59')));
        self::assertTrue($s->isActiveAt(self::at('2026-11-09 22:00')));
        self::assertTrue($s->isActiveAt(self::at('2026-11-09 23:30')));
        self::assertTrue($s->isActiveAt(self::at('2026-11-10 01:00')));
        self::assertFalse($s->isActiveAt(self::at('2026-11-10 02:00')));
        self::assertFalse($s->isActiveAt(self::at('2026-11-10 03:00')));
        // Di 22:00 gehört nicht zum Fenster (nur Montag)
        self::assertFalse($s->isActiveAt(self::at('2026-11-10 23:00')));
    }

    public function testSundayWindowCrossingIntoMonday(): void
    {
        $s = new Schedule([new ScheduleWindow(7, 22 * 60, 2 * 60)], 900, self::tz());
        self::assertTrue($s->isActiveAt(self::at('2026-11-16 01:00')));  // Mo
        self::assertFalse($s->isActiveAt(self::at('2026-11-16 03:00')));
        self::assertFalse($s->isActiveAt(self::at('2026-11-14 01:00')));  // Sa
    }

    public function testFullDayWindow(): void
    {
        $s = new Schedule([new ScheduleWindow(3, 0, 1440)], 900, self::tz());
        self::assertTrue($s->isActiveAt(self::at('2026-11-11 00:00')));
        self::assertTrue($s->isActiveAt(self::at('2026-11-11 23:59:59')));
        self::assertFalse($s->isActiveAt(self::at('2026-11-12 00:00')));
    }

    // --- nextWindowStartAfter ---

    public function testNextWindowStartAfter(): void
    {
        $s = self::weekdays();
        self::assertSame(
            '2026-11-11 07:00',
            $s->nextWindowStartAfter(self::at('2026-11-10 18:55'))?->format('Y-m-d H:i'),
        );
        self::assertSame(
            '2026-11-16 07:00',
            $s->nextWindowStartAfter(self::at('2026-11-13 19:30'))?->format('Y-m-d H:i'),
        );
        // strikt "nach": genau um 07:00 ist der nächste Beginn erst morgen
        self::assertSame(
            '2026-11-11 07:00',
            $s->nextWindowStartAfter(self::at('2026-11-10 07:00'))?->format('Y-m-d H:i'),
        );
    }

    public function testNextWindowStartAcrossDstIsLocalWallClock(): void
    {
        $s = self::weekdays();
        $next = $s->nextWindowStartAfter(self::at('2026-03-28 19:30'));
        self::assertNotNull($next);
        self::assertSame('2026-03-30 07:00 +02:00', $next->format('Y-m-d H:i P'));

        $next = $s->nextWindowStartAfter(self::at('2026-10-24 19:30'));
        self::assertNotNull($next);
        self::assertSame('2026-10-26 07:00 +01:00', $next->format('Y-m-d H:i P'));
    }
}
