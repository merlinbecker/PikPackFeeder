<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Image;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Image\CropRect;
use PicPakFeeder\Image\Decoder;
use PicPakFeeder\Image\Fitter;
use PicPakFeeder\Image\FramePacker;
use PicPakFeeder\Image\ImageConverter;
use PicPakFeeder\Image\InvalidCrop;
use PicPakFeeder\Image\Palette;
use PicPakFeeder\Image\Quantizer;

/** T005 – Pipeline mit Ausschnitt: Standard = bisheriges Ergebnis, Füllfläche rein weiß, Version 3. */
final class ImageConverterCropTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(self::FIXTURES . '/' . $name);
    }

    private static function codes(string $frame): string
    {
        return FramePacker::unpack($frame);
    }

    /** @param array{int,int,int,int} $mask */
    private static function assertWhiteOutside(string $codes, array $mask): void
    {
        [$x0, $y0, $x1, $y1] = $mask;
        $bad = 0;
        for ($y = 0; $y < 300; $y++) {
            for ($x = 0; $x < 400; $x++) {
                $inside = $x >= $x0 && $x < $x1 && $y >= $y0 && $y < $y1;
                if (!$inside && $codes[$y * 400 + $x] !== "\1") {
                    $bad++;
                }
            }
        }
        self::assertSame(0, $bad, 'nicht-weiße Pixel in der Füllfläche (SC-003)');
    }

    public function testPipelineVersion(): void
    {
        self::assertSame(3, ImageConverter::PIPELINE_VERSION);
    }

    public function testNullCropIsFillCentered(): void
    {
        $bytes = self::fixture('landscape.jpg');
        $default = ImageConverter::convert($bytes, null, 'atkinson');
        $explicit = ImageConverter::convert($bytes, CropRect::forMode('crop', 800, 450), 'atkinson');
        self::assertSame($explicit->frame, $default->frame);
        self::assertEqualsWithDelta([100, 0, 600, 450], $default->crop->toArray(), 1e-9);
    }

    public function testNullCropWithContainDefault(): void
    {
        $r = ImageConverter::convert(self::fixture('portrait.jpg'), null, 'atkinson', 'contain');
        self::assertEqualsWithDelta([-250, 0, 800, 600], $r->crop->toArray(), 1e-9);
    }

    public function testFillDefaultEqualsPreviousPipeline(): void
    {
        foreach (['landscape.jpg', 'portrait.jpg', 'tiny.png'] as $name) {
            $bytes = self::fixture($name);
            $old = Quantizer::quantize(Fitter::fit(Decoder::decode($bytes)->image, 'crop'), 'atkinson');
            self::assertSame($old, self::codes(ImageConverter::convert($bytes, null, 'atkinson')->frame), $name);
        }
    }

    public function testContainDefaultEqualsPreviousPipelineExceptMask(): void
    {
        // bisher: 150×300 bei x 125..274; links/rechts davon jetzt garantiert Weiß
        $bytes = self::fixture('portrait.jpg');
        $old = Quantizer::quantize(Fitter::fit(Decoder::decode($bytes)->image, 'contain'), 'atkinson');
        $new = self::codes(ImageConverter::convert($bytes, null, 'atkinson', 'contain')->frame);
        self::assertWhiteOutside($new, [125, 0, 275, 300]);
        for ($y = 0; $y < 300; $y++) {
            self::assertSame(substr($old, $y * 400 + 125, 150), substr($new, $y * 400 + 125, 150), "Zeile $y");
        }
    }

    public function testFillAreaIsPureWhiteAfterAtkinson(): void
    {
        // Bild deutlich kleiner als der Rahmen: Füllfläche ringsum
        $r = ImageConverter::convert(self::fixture('landscape.jpg'), new CropRect(-400, -225, 1600, 1200), 'atkinson');
        $codes = self::codes($r->frame);
        self::assertWhiteOutside($codes, [100, 56, 300, 169]);
        // Inhalt ist nicht weiß (blau/grün)
        self::assertNotSame("\1", $codes[110 * 400 + 200]);
        // Vorschau passt zum Frame (Weiß in Panel-Farbe)
        $preview = imagecreatefromstring($r->previewPng);
        self::assertInstanceOf(\GdImage::class, $preview);
        imagepalettetotruecolor($preview);
        $c = imagecolorat($preview, 10, 10);
        self::assertSame(Palette::PANEL_RGB[Palette::WHITE], [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF]);
    }

    public function testFillAreaIsPureWhiteForPartialOverlap(): void
    {
        $r = ImageConverter::convert(self::fixture('portrait.jpg'), new CropRect(150, -100, 400, 300), 'atkinson');
        // Faktor 1; Schnitt x 150..300, y 0..200 → Ziel x 0..150, y 100..300
        self::assertWhiteOutside(self::codes($r->frame), [0, 100, 150, 300]);
    }

    public function testCropIsDeterministic(): void
    {
        $rect = new CropRect(33.3, 120.7, 210.5, 157.875);
        $a = ImageConverter::convert(self::fixture('portrait.jpg'), $rect, 'atkinson');
        $b = ImageConverter::convert(self::fixture('portrait.jpg'), $rect, 'atkinson');
        self::assertSame($a->frameSha256, $b->frameSha256);
    }

    public function testInvalidCropThrows(): void
    {
        $this->expectException(InvalidCrop::class);
        ImageConverter::convert(self::fixture('landscape.jpg'), new CropRect(0, 0, 40, 30), 'atkinson');
    }

    public function testCropOutsideImageThrows(): void
    {
        $this->expectException(InvalidCrop::class);
        ImageConverter::convert(self::fixture('landscape.jpg'), new CropRect(800, 0, 400, 300), 'atkinson');
    }

    public function testCropRefersToExifRotatedImage(): void
    {
        if (!function_exists('exif_read_data')) {
            self::markTestSkipped('exif-Extension fehlt');
        }
        // gespeichert 200×100, richtig gedreht 100×200: oben rot, unten blau.
        // y = 125 liegt nur im gedrehten Bild innerhalb (ungedreht wäre H = 100).
        $bytes = self::fixture('exif-rotate-6.jpg');
        $bottom = self::codes(ImageConverter::convert($bytes, new CropRect(0, 125, 100, 75), 'none')->frame);
        $top = self::codes(ImageConverter::convert($bytes, new CropRect(0, 0, 100, 75), 'none')->frame);
        self::assertSame(0, substr_count($bottom, "\3"), 'unten kein Rot');
        self::assertGreaterThan(110000, substr_count($top, "\3"), 'oben rot');
    }
}
