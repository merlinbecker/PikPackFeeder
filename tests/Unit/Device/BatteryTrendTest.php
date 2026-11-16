<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Device;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Device\BatteryTrend;

final class BatteryTrendTest extends TestCase
{
    private const string NOW = '2026-11-16T12:00:00Z';

    /** Messwerte stündlich rückwärts ab NOW. @param callable(int): ?int $mvAtHoursAgo @return list<array{at: \DateTimeImmutable, battery_mv: ?int}> */
    private static function series(int $hours, callable $mvAtHoursAgo): array
    {
        $now = new \DateTimeImmutable(self::NOW);
        $out = [];
        for ($h = $hours; $h >= 0; $h--) {
            $out[] = ['at' => $now->modify("-$h hours"), 'battery_mv' => $mvAtHoursAgo($h)];
        }
        return $out;
    }

    public function testLinearDischarge(): void
    {
        // 30 mV/Tag im linearen Bereich (≤ 4000 mV: 10 %/100 mV) = 3 %/Tag; aktuell 3800 mV = 60 %
        $c = self::series(96, static fn (int $h): int => 3800 + intdiv(30 * $h, 24));
        $t = BatteryTrend::fromContacts($c, new \DateTimeImmutable(self::NOW));
        self::assertNotNull($t);
        self::assertEqualsWithDelta(3.0, $t->percentPerDay, 0.15);
        self::assertSame(60, $t->currentPercent);
        self::assertEqualsWithDelta(50 / 3, (float) $t->daysUntilTarget, 1.0);
    }

    public function testTooLittleData(): void
    {
        self::assertNull(BatteryTrend::fromContacts(self::series(30, static fn (): int => 3800), new \DateTimeImmutable(self::NOW)));
        self::assertNull(BatteryTrend::fromContacts([], new \DateTimeImmutable(self::NOW)));
        self::assertNull(BatteryTrend::fromContacts(self::series(96, static fn (): ?int => null), new \DateTimeImmutable(self::NOW)));
    }

    public function testChargingResetsWindow(): void
    {
        // vor 24 h geladen (Sprung +300 mV) → danach nur 24 h Daten → zu wenig
        $c = self::series(96, static fn (int $h): int => $h > 24 ? 3500 : 3800);
        self::assertNull(BatteryTrend::fromContacts($c, new \DateTimeImmutable(self::NOW)));
    }

    public function testFlatOrRisingHasNoRemainingTime(): void
    {
        $t = BatteryTrend::fromContacts(self::series(96, static fn (): int => 3800), new \DateTimeImmutable(self::NOW));
        self::assertNotNull($t);
        self::assertEqualsWithDelta(0.0, $t->percentPerDay, 0.01);
        self::assertNull($t->daysUntilTarget);
    }

    public function testOnlyLastSevenDaysCount(): void
    {
        // Werte älter als 7 Tage (stark fallend) werden ignoriert, danach flach
        $c = self::series(24 * 10, static fn (int $h): int => $h > 24 * 7 ? 4000 + $h : 3800);
        $t = BatteryTrend::fromContacts($c, new \DateTimeImmutable(self::NOW));
        self::assertNotNull($t);
        self::assertEqualsWithDelta(0.0, $t->percentPerDay, 0.01);
    }
}
