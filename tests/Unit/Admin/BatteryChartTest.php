<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Admin\BatteryChart;

final class BatteryChartTest extends TestCase
{
    public function testEmpty(): void
    {
        $svg = BatteryChart::svg([], new \DateTimeImmutable('2026-11-16T12:00:00Z'), 7, 'Europe/Berlin');
        self::assertStringStartsWith('<svg', $svg);
        self::assertStringContainsString('Noch keine Messwerte', $svg);
        self::assertStringNotContainsString('style=', $svg);   // CSP: style-src 'self'
    }

    public function testGapSplitsLineAndSinglePointIsDot(): void
    {
        $now = new \DateTimeImmutable('2026-11-16T12:00:00Z');
        $c = [
            ['at' => $now->modify('-30 hours'), 'battery_mv' => 4000],
            ['at' => $now->modify('-29 hours'), 'battery_mv' => 3990],
            ['at' => $now->modify('-2 hours'), 'battery_mv' => 3950],   // Lücke > 3 h
            ['at' => $now->modify('-1 hours'), 'battery_mv' => null],   // ohne Wert ignoriert
        ];
        $svg = BatteryChart::svg($c, $now, 7, 'Europe/Berlin');
        self::assertSame(1, substr_count($svg, '<polyline'));
        self::assertSame(1, substr_count($svg, '<circle'));
        self::assertStringContainsString('16.11.', $svg);
        self::assertStringNotContainsString('Noch keine Messwerte', $svg);
    }
}
