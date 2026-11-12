<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Image;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PicPakFeeder\Image\Decoder;
use PicPakFeeder\Image\InvalidImage;

final class DecoderTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(self::FIXTURES . '/' . $name);
    }

    /** @return array{int,int,int,int} r,g,b,alpha */
    private static function px(\GdImage $img, int $x, int $y): array
    {
        $c = imagecolorat($img, $x, $y);
        return [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF, ($c >> 24) & 0x7F];
    }

    public function testDecodesJpeg(): void
    {
        $d = Decoder::decode(self::fixture('landscape.jpg'));
        self::assertSame('image/jpeg', $d->mime);
        self::assertSame(800, $d->width);
        self::assertSame(450, $d->height);
        self::assertTrue(imageistruecolor($d->image));
        self::assertSame(800, imagesx($d->image));
        self::assertSame(450, imagesy($d->image));
    }

    public function testDecodesPng(): void
    {
        $d = Decoder::decode(self::fixture('tiny.png'));
        self::assertSame('image/png', $d->mime);
        self::assertSame(50, $d->width);
        self::assertSame(50, $d->height);
        self::assertTrue(imageistruecolor($d->image));
    }

    public function testPaletteImageBecomesTruecolor(): void
    {
        $img = imagecreate(10, 10);
        imagecolorallocate($img, 255, 0, 0);
        ob_start();
        imagepng($img);
        $d = Decoder::decode((string) ob_get_clean());
        self::assertTrue(imageistruecolor($d->image));
        self::assertSame([255, 0, 0, 0], self::px($d->image, 5, 5));
    }

    public function testExifOrientation6IsRotated(): void
    {
        if (!function_exists('exif_read_data')) {
            self::markTestSkipped('exif-Extension fehlt');
        }
        // gespeichert 200×100 (links rot, rechts blau) → angezeigt 100×200 (oben rot, unten blau)
        $d = Decoder::decode(self::fixture('exif-rotate-6.jpg'));
        self::assertSame(200, $d->width, 'width = Original vor der Drehung');
        self::assertSame(100, $d->height);
        self::assertSame(100, imagesx($d->image));
        self::assertSame(200, imagesy($d->image));
        [$r, , $b] = self::px($d->image, 50, 50);
        self::assertGreaterThan(200, $r);
        self::assertLessThan(60, $b);
        [$r, , $b] = self::px($d->image, 50, 150);
        self::assertLessThan(60, $r);
        self::assertGreaterThan(200, $b);
    }

    public function testPngTransparencyBecomesWhite(): void
    {
        $d = Decoder::decode(self::fixture('transparent.png'));
        self::assertSame([255, 255, 255, 0], self::px($d->image, 10, 50));
        self::assertSame([255, 0, 0, 0], self::px($d->image, 80, 50));
    }

    public function testRejectsGif(): void
    {
        $img = imagecreatetruecolor(10, 10);
        ob_start();
        imagegif($img);
        $gif = (string) ob_get_clean();
        $this->expectException(InvalidImage::class);
        Decoder::decode($gif);
    }

    /** @return array<string, array{string}> */
    public static function garbage(): array
    {
        $png = (string) file_get_contents(self::FIXTURES . '/corners.png');
        $jpg = (string) file_get_contents(self::FIXTURES . '/landscape.jpg');
        return [
            'leer' => [''],
            'text' => ["Das ist kein Bild, nur Text mit .jpg-Endung.\n"],
            'html' => ['<html><body>hallo</body></html>'],
            'png-abgeschnitten' => [substr($png, 0, 60)],
            // Header gültig, IDAT-Inhalt zerstört
            'png-kaputte-daten' => [substr($png, 0, (int) strpos($png, 'IDAT') + 4) . str_repeat("\xAB", 400)],
            'jpeg-nur-anfang' => [substr($jpg, 0, 20)],
        ];
    }

    #[DataProvider('garbage')]
    public function testRejectsTextAndCorruptData(string $bytes): void
    {
        $this->expectException(InvalidImage::class);
        Decoder::decode($bytes);
    }

    public function testRejectsMoreThan40MegapixelBeforeDecoding(): void
    {
        $before = memory_get_peak_usage();
        try {
            Decoder::decode(self::fixture('huge-header.png'));
            self::fail('InvalidImage erwartet');
        } catch (InvalidImage $e) {
            self::assertStringContainsString('Megapixel', $e->getMessage());
        }
        // keine riesige Allokation (10000×5000 truecolor wären > 190 MB)
        self::assertLessThan(10_000_000, memory_get_peak_usage() - $before);
    }

    public function testInvalidImageMessagesAreGerman(): void
    {
        try {
            Decoder::decode('kein Bild');
            self::fail('InvalidImage erwartet');
        } catch (InvalidImage $e) {
            self::assertInstanceOf(\RuntimeException::class, $e);
            self::assertMatchesRegularExpression('/JPEG|PNG/', $e->getMessage());
        }
    }
}
