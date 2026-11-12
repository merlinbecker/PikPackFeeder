<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Image;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Image\Fitter;

final class FitterTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';

    private static function load(string $name): \GdImage
    {
        $img = imagecreatefromstring((string) file_get_contents(self::FIXTURES . '/' . $name));
        self::assertInstanceOf(\GdImage::class, $img);
        return $img;
    }

    /** @return array{int,int,int} */
    private static function px(string $rgb, int $x, int $y): array
    {
        $o = ($y * 400 + $x) * 3;
        return [ord($rgb[$o]), ord($rgb[$o + 1]), ord($rgb[$o + 2])];
    }

    /** @param array{int,int,int} $expected */
    private static function assertColorNear(array $expected, array $actual, string $msg, int $tol = 40): void
    {
        for ($i = 0; $i < 3; $i++) {
            self::assertLessThanOrEqual($tol, abs($expected[$i] - $actual[$i]), $msg . ' ' . json_encode($actual));
        }
    }

    public function testCropLandscapeCutsSidesCentered(): void
    {
        // 800×450 → mittig 600×450 (x 100..699): die grünen Seitenstreifen fallen weg
        $rgb = Fitter::fit(self::load('landscape.jpg'), 'crop');
        self::assertSame(360000, strlen($rgb));
        foreach ([[0, 0], [0, 150], [399, 150], [399, 299], [200, 150]] as [$x, $y]) {
            self::assertColorNear([0, 0, 255], self::px($rgb, $x, $y), "crop ($x,$y)");
        }
    }

    public function testCropPortraitCutsTopAndBottomCentered(): void
    {
        // 300×600 → mittig 300×225 (y 187..411): die roten Streifen fallen weg
        $rgb = Fitter::fit(self::load('portrait.jpg'), 'crop');
        foreach ([[0, 0], [200, 0], [200, 150], [399, 299], [200, 299]] as [$x, $y]) {
            self::assertColorNear([0, 0, 255], self::px($rgb, $x, $y), "crop ($x,$y)");
        }
    }

    public function testContainLandscapeAddsWhiteBarsTopAndBottom(): void
    {
        // 800×450 → 400×225, vertikal mittig (y 37..261), oben/unten weiß
        $rgb = Fitter::fit(self::load('landscape.jpg'), 'contain');
        self::assertSame(360000, strlen($rgb));
        self::assertSame([255, 255, 255], self::px($rgb, 200, 0));
        self::assertSame([255, 255, 255], self::px($rgb, 200, 30));
        self::assertSame([255, 255, 255], self::px($rgb, 200, 299));
        self::assertSame([255, 255, 255], self::px($rgb, 200, 268));
        self::assertColorNear([0, 0, 255], self::px($rgb, 200, 150), 'Mitte blau');
        self::assertColorNear([0, 255, 0], self::px($rgb, 5, 150), 'linker Rand grün (nicht beschnitten)');
        self::assertColorNear([0, 255, 0], self::px($rgb, 394, 150), 'rechter Rand grün');
    }

    public function testContainPortraitAddsWhiteBarsLeftAndRight(): void
    {
        // 300×600 → 150×300, horizontal mittig (x 125..274)
        $rgb = Fitter::fit(self::load('portrait.jpg'), 'contain');
        self::assertSame([255, 255, 255], self::px($rgb, 0, 150));
        self::assertSame([255, 255, 255], self::px($rgb, 120, 150));
        self::assertSame([255, 255, 255], self::px($rgb, 280, 150));
        self::assertSame([255, 255, 255], self::px($rgb, 399, 150));
        self::assertColorNear([0, 0, 255], self::px($rgb, 200, 150), 'Mitte blau');
        self::assertColorNear([255, 0, 0], self::px($rgb, 200, 5), 'oben rot (nicht beschnitten)');
    }

    public function testTinyImageIsUpscaled(): void
    {
        // 50×50 → crop auf 50×38 (mittig), hochskaliert auf 400×300
        $rgb = Fitter::fit(self::load('tiny.png'), 'crop');
        self::assertSame(360000, strlen($rgb));
        self::assertColorNear([255, 0, 0], self::px($rgb, 50, 50), 'oben links rot', 10);
        self::assertColorNear([255, 255, 0], self::px($rgb, 350, 50), 'oben rechts gelb', 10);
        self::assertColorNear([0, 0, 0], self::px($rgb, 50, 250), 'unten links schwarz', 10);
        self::assertColorNear([255, 255, 255], self::px($rgb, 350, 250), 'unten rechts weiß', 10);

        $rgb = Fitter::fit(self::load('tiny.png'), 'contain');
        // 50×50 → 300×300 bei x 50..349
        self::assertSame([255, 255, 255], self::px($rgb, 20, 150));
        self::assertSame([255, 255, 255], self::px($rgb, 380, 150));
        self::assertColorNear([255, 0, 0], self::px($rgb, 100, 50), 'oben links rot', 10);
        self::assertColorNear([255, 255, 255], self::px($rgb, 300, 250), 'unten rechts weiß', 10);
    }

    public function testExact400x300IsKeptUnchangedByBothModes(): void
    {
        $crop = Fitter::fit(self::load('corners.png'), 'crop');
        self::assertSame($crop, Fitter::fit(self::load('corners.png'), 'contain'));
        self::assertSame([255, 0, 0], self::px($crop, 0, 0));
        self::assertSame([255, 255, 0], self::px($crop, 399, 0));
        self::assertSame([0, 0, 0], self::px($crop, 0, 299));
    }

    public function testRejectsUnknownMode(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Fitter::fit(self::load('tiny.png'), 'stretch');
    }
}
