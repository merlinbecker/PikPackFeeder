<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Image;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Image\FramePacker;
use PicPakFeeder\Image\ImageConverter;
use PicPakFeeder\Image\InvalidImage;
use PicPakFeeder\Image\Palette;

final class ImageConverterTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(self::FIXTURES . '/' . $name);
    }

    public function testPipelineVersion(): void
    {
        self::assertSame(3, ImageConverter::PIPELINE_VERSION);
    }

    public function testConvertsJpeg(): void
    {
        $r = ImageConverter::convert(self::fixture('landscape.jpg'), null, 'atkinson');
        self::assertSame(30000, strlen($r->frame));
        self::assertSame(hash('sha256', $r->frame), $r->frameSha256);
        self::assertSame('image/jpeg', $r->mime);
        self::assertSame(800, $r->width);
        self::assertSame(450, $r->height);

        $preview = imagecreatefromstring($r->previewPng);
        self::assertInstanceOf(\GdImage::class, $preview);
        self::assertSame(400, imagesx($preview));
        self::assertSame(300, imagesy($preview));
        self::assertSame("\x89PNG", substr($r->previewPng, 0, 4));
    }

    public function testPreviewMatchesFrameExactly(): void
    {
        $r = ImageConverter::convert(self::fixture('portrait.jpg'), null, 'atkinson', 'contain');
        $codes = FramePacker::unpack($r->frame);
        $preview = imagecreatefromstring($r->previewPng);
        self::assertInstanceOf(\GdImage::class, $preview);
        imagepalettetotruecolor($preview);
        for ($y = 0; $y < 300; $y += 7) {
            for ($x = 0; $x < 400; $x += 3) {
                $c = imagecolorat($preview, $x, $y);
                $rgb = [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF];
                self::assertSame(Palette::PANEL_RGB[ord($codes[$y * 400 + $x])], $rgb, "($x,$y)");
            }
        }
    }

    public function testCornersEndToEnd(): void
    {
        $r = ImageConverter::convert(self::fixture('corners.png'), null, 'none');
        $codes = FramePacker::unpack($r->frame);
        self::assertSame(Palette::RED, ord($codes[0]));                 // oben links
        self::assertSame(Palette::YELLOW, ord($codes[399]));            // oben rechts
        self::assertSame(Palette::BLACK, ord($codes[299 * 400]));       // unten links
        self::assertSame(Palette::RED, ord($codes[299 * 400 + 399]));   // unten rechts
        self::assertSame(Palette::WHITE, ord($codes[150 * 400 + 50]));
        // Gerätesicht: Pixel (0,0) liegt in Byte 29900, Bits 7–6
        self::assertSame(Palette::RED, ord($r->frame[29900]) >> 6);
    }

    public function testInvalidInputThrows(): void
    {
        $this->expectException(InvalidImage::class);
        ImageConverter::convert('kein Bild', null, 'atkinson');
    }
}
