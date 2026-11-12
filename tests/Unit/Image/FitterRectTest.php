<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Image;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Image\CropRect;
use PicPakFeeder\Image\Fitter;

/** T004 – Fitter::fitRect(): beliebiges 4:3-Rechteck, weiße Füllung, Maske. */
final class FitterRectTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';
    private const WHITE = [255, 255, 255];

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

    /** @param array{int,int,int} $expected @param array{int,int,int} $actual */
    private static function assertColorNear(array $expected, array $actual, string $msg, int $tol = 40): void
    {
        for ($i = 0; $i < 3; $i++) {
            self::assertLessThanOrEqual($tol, abs($expected[$i] - $actual[$i]), $msg . ' ' . json_encode($actual));
        }
    }

    /** Alle Pixel außerhalb der Maske exakt weiß. */
    private static function assertWhiteOutside(string $rgb, array $mask): void
    {
        [$x0, $y0, $x1, $y1] = $mask;
        for ($y = 0; $y < 300; $y++) {
            for ($x = 0; $x < 400; $x++) {
                if ($x >= $x0 && $x < $x1 && $y >= $y0 && $y < $y1) {
                    continue;
                }
                $o = ($y * 400 + $x) * 3;
                if (substr($rgb, $o, 3) !== "\xFF\xFF\xFF") {
                    self::fail("Pixel ($x,$y) außerhalb der Maske nicht weiß: " . json_encode(self::px($rgb, $x, $y)));
                }
            }
        }
        self::assertTrue(true);
    }

    public function testDefaultRectsReproduceFit(): void
    {
        foreach (['landscape.jpg', 'portrait.jpg', 'tiny.png', 'corners.png', 'transparent.png'] as $name) {
            $img = self::load($name);
            foreach (['crop', 'contain'] as $mode) {
                $fitted = Fitter::fitRect($img, CropRect::forMode($mode, imagesx($img), imagesy($img)));
                self::assertSame(360000, strlen($fitted->rgb));
                self::assertSame(Fitter::fit($img, $mode), $fitted->rgb, "$name / $mode");
            }
        }
    }

    public function testWholeImage4to3IsFullMask(): void
    {
        $img = self::load('corners.png');
        $fitted = Fitter::fitRect($img, new CropRect(0, 0, 400, 300));
        self::assertSame([0, 0, 400, 300], $fitted->mask());
        self::assertTrue($fitted->coversFrame());
        self::assertSame(Fitter::fit($img, 'crop'), $fitted->rgb);
    }

    public function testCropDefaultMaskIsFull(): void
    {
        $img = self::load('portrait.jpg');
        $fitted = Fitter::fitRect($img, CropRect::forMode('crop', 300, 600));
        self::assertSame([0, 0, 400, 300], $fitted->mask());
    }

    public function testContainDefaultMask(): void
    {
        // 300×600 → 150×300 bei x 125..274
        $fitted = Fitter::fitRect(self::load('portrait.jpg'), CropRect::forMode('contain', 300, 600));
        self::assertSame([125, 0, 275, 300], $fitted->mask());
        self::assertFalse($fitted->coversFrame());
        self::assertWhiteOutside($fitted->rgb, $fitted->mask());
        // 800×450 → 400×225 bei y 37..261
        $fitted = Fitter::fitRect(self::load('landscape.jpg'), CropRect::forMode('contain', 800, 450));
        self::assertSame([0, 37, 400, 262], $fitted->mask());
    }

    public function testRectLargerThanImagePlacesImageAndFillsWhite(): void
    {
        // 800×450, Faktor 0,25: Bild bei x 100..300, y 56,25..168,75 → 56..169
        $fitted = Fitter::fitRect(self::load('landscape.jpg'), new CropRect(-400, -225, 1600, 1200));
        self::assertSame([100, 56, 300, 169], $fitted->mask());
        self::assertWhiteOutside($fitted->rgb, $fitted->mask());
        self::assertColorNear([0, 0, 255], self::px($fitted->rgb, 200, 110), 'Mitte blau');
        self::assertColorNear([0, 255, 0], self::px($fitted->rgb, 110, 110), 'linker Streifen grün');
        self::assertColorNear([0, 255, 0], self::px($fitted->rgb, 290, 110), 'rechter Streifen grün');
    }

    public function testNegativeOffsetPartialOverlap(): void
    {
        // Faktor 0,5; Schnitt x 0..500, y 0..450 → Ziel x 150..400, y 50..275
        $fitted = Fitter::fitRect(self::load('landscape.jpg'), new CropRect(-300, -100, 800, 600));
        self::assertSame([150, 50, 400, 275], $fitted->mask());
        self::assertWhiteOutside($fitted->rgb, $fitted->mask());
        self::assertColorNear([0, 255, 0], self::px($fitted->rgb, 170, 150), 'grüner Streifen');
        self::assertColorNear([0, 0, 255], self::px($fitted->rgb, 300, 150), 'blau');
        self::assertColorNear([0, 0, 255], self::px($fitted->rgb, 399, 270), 'blau unten rechts');
    }

    public function testFractionalOverlapAtBottomRight(): void
    {
        // Faktor 2; Schnitt x 700,5..800, y 300,25..450 → Ziel x 0..199, y 0..299,5 → 300
        $fitted = Fitter::fitRect(self::load('landscape.jpg'), new CropRect(700.5, 300.25, 200, 150));
        self::assertSame([0, 0, 199, 300], $fitted->mask());
        self::assertWhiteOutside($fitted->rgb, $fitted->mask());
        self::assertColorNear([0, 255, 0], self::px($fitted->rgb, 100, 150), 'grüner Streifen');
        self::assertColorNear([0, 255, 0], self::px($fitted->rgb, 196, 296), 'grün bis an den Rand');
    }

    public function testSubpixelPositionWhenUpscaling(): void
    {
        // tiny.png 50×50, Quadranten rot|gelb / schwarz|weiß, Grenze bei 25.
        // Faktor 8, Ursprung 12,5 → Grenze im Ziel exakt bei (25 − 12,5)·8 = 100 (± 1 px, SC-002)
        $fitted = Fitter::fitRect(self::load('tiny.png'), new CropRect(12.5, 12.5, 50, 37.5));
        self::assertSame([0, 0, 300, 300], $fitted->mask());
        self::assertColorNear([255, 0, 0], self::px($fitted->rgb, 98, 50), 'links der Grenze rot', 10);
        self::assertColorNear([255, 255, 0], self::px($fitted->rgb, 101, 50), 'rechts der Grenze gelb', 10);
        self::assertColorNear([255, 0, 0], self::px($fitted->rgb, 50, 98), 'oberhalb rot', 10);
        self::assertColorNear([0, 0, 0], self::px($fitted->rgb, 50, 101), 'unterhalb schwarz', 10);
        self::assertColorNear([255, 0, 0], self::px($fitted->rgb, 0, 0), 'oben links rot', 10);
        self::assertSame(self::WHITE, self::px($fitted->rgb, 350, 150));
        self::assertWhiteOutside($fitted->rgb, $fitted->mask());
    }

    public function testShiftedFillMovesContent(): void
    {
        // Hochformat 300×600: oberer roter Streifen (0..186) sichtbar machen
        $fitted = Fitter::fitRect(self::load('portrait.jpg'), new CropRect(0, 0, 300, 225));
        self::assertSame([0, 0, 400, 300], $fitted->mask());
        self::assertColorNear([255, 0, 0], self::px($fitted->rgb, 200, 100), 'rot oben');
        self::assertColorNear([0, 0, 255], self::px($fitted->rgb, 200, 280), 'blau unten');
    }
}
