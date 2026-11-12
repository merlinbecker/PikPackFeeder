<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Device;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PicPakFeeder\Device\Battery;

final class BatteryTest extends TestCase
{
    /** @return list<array{int, int}> Stützpunkte der Hersteller-Kurve (open-picpak dev.c batt_pct) */
    public static function curve(): array
    {
        return [
            [2900, 0], [3200, 0], [3300, 10], [3650, 45], [4000, 80],
            [4061, 93], [4089, 100], [4135, 100], [4300, 100],
        ];
    }

    #[DataProvider('curve')]
    public function testPercentMatchesFirmwareCurve(int $mv, int $pct): void
    {
        self::assertSame($pct, Battery::percent($mv));
    }

    public function testUnknownStaysNull(): void
    {
        self::assertNull(Battery::percent(null));
    }

    public function testLabel(): void
    {
        self::assertSame('93 % (4,06 V)', Battery::label(4061));
        self::assertSame('unbekannt', Battery::label(null));
    }
}
