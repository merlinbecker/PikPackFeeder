<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Image;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Image\FramePacker;
use PicPakFeeder\Image\InvalidImage;
use PicPakFeeder\Image\Palette;
use PicPakFeeder\Image\PushConverter;

/** Spec 008 – Push-Bild ohne Skalierung → Panel-Frame; Golden-Test mit unabhängig erzeugter Fixture. */
final class PushConverterTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';
    /** SHA-256 von tests/fixtures/golden/push-anchors.frame (make-push-fixtures.py) */
    private const GOLDEN_SHA = 'ae4466ac53ad28353ca27e1207db4bdd628f69aea68db643c61023c0a131ae9f';

    private static function fixture(string $name): string
    {
        $bytes = file_get_contents(self::FIXTURES . '/' . $name);
        self::assertIsString($bytes);
        return $bytes;
    }

    private static function png(\GdImage $img): string
    {
        ob_start();
        imagepng($img);
        return (string) ob_get_clean();
    }

    public function testGoldenAnchorColorsAreBitExactWithoutDither(): void
    {
        $golden = self::fixture('golden/push-anchors.frame');
        self::assertSame(self::GOLDEN_SHA, hash('sha256', $golden));

        $result = PushConverter::convert(self::fixture('push/anchors.png'), 'none');
        self::assertSame(FramePacker::FRAME_BYTES, strlen($result->frame));
        self::assertSame(self::GOLDEN_SHA, $result->frameSha256);
        self::assertSame($golden, $result->frame);
        self::assertSame('image/png', $result->mime);
        self::assertSame([400, 300], [$result->width, $result->height]);
        self::assertSame([0.0, 0.0, 400.0, 300.0], [$result->crop->x, $result->crop->y, $result->crop->w, $result->crop->h]);
    }

    public function testAnchorColorsAlsoExactWithAtkinson(): void
    {
        // Reine Palettenfarben erzeugen keinen Fehler, also auch kein Dithering-Rauschen
        self::assertSame(self::GOLDEN_SHA, PushConverter::convert(self::fixture('push/anchors.png'), 'atkinson')->frameSha256);
    }

    public function testDitherModesDifferOnGradient(): void
    {
        $rgb = self::fixture('gradient.rgb');
        $img = imagecreatetruecolor(400, 300);
        for ($y = 0, $o = 0; $y < 300; $y++) {
            for ($x = 0; $x < 400; $x++, $o += 3) {
                imagesetpixel($img, $x, $y, (ord($rgb[$o]) << 16) | (ord($rgb[$o + 1]) << 8) | ord($rgb[$o + 2]));
            }
        }
        $png = self::png($img);
        $none = PushConverter::convert($png, 'none');
        $atk = PushConverter::convert($png, 'atkinson');
        self::assertNotSame($none->frameSha256, $atk->frameSha256);
        // Ohne Skalierung entspricht das Ergebnis exakt den Golden-Codes der Pipeline
        self::assertSame(self::fixture('golden/gradient-none.codes'), FramePacker::unpack($none->frame));
        self::assertSame(self::fixture('golden/gradient-atkinson.codes'), FramePacker::unpack($atk->frame));
    }

    public function testTransparentPixelsBecomeWhite(): void
    {
        $img = imagecreatetruecolor(400, 300);
        imagesavealpha($img, true);
        imagealphablending($img, false);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        $codes = FramePacker::unpack(PushConverter::convert(self::png($img), 'none')->frame);
        self::assertSame(str_repeat(chr(Palette::WHITE), 120000), $codes);
    }

    public function testJpegIsAccepted(): void
    {
        $img = imagecreatetruecolor(400, 300);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        ob_start();
        imagejpeg($img, null, 95);
        $jpeg = (string) ob_get_clean();
        self::assertSame('image/jpeg', PushConverter::detectMime($jpeg));
        $result = PushConverter::convert($jpeg, 'none');
        self::assertSame('image/jpeg', $result->mime);
        self::assertSame(str_repeat(chr(Palette::WHITE), 120000), FramePacker::unpack($result->frame));
    }

    public function testDetectMimeUsesSignature(): void
    {
        self::assertSame('image/png', PushConverter::detectMime(self::fixture('push/anchors.png')));
        self::assertSame('image/jpeg', PushConverter::detectMime(self::fixture('landscape.jpg')));
        self::assertNull(PushConverter::detectMime(''));
        self::assertNull(PushConverter::detectMime('GIF89a' . str_repeat("\0", 20)));
        self::assertNull(PushConverter::detectMime('<svg xmlns="http://www.w3.org/2000/svg"/>'));
    }

    public function testDimensions(): void
    {
        self::assertSame([400, 300], PushConverter::dimensions(self::fixture('push/anchors.png')));
        self::assertTrue(PushConverter::hasFrameSize(self::fixture('push/anchors.png')));
        self::assertFalse(PushConverter::hasFrameSize(self::png(imagecreatetruecolor(401, 300))));
        self::assertFalse(PushConverter::hasFrameSize(self::png(imagecreatetruecolor(300, 400))));
        self::assertNull(PushConverter::dimensions("\x89PNG\r\n\x1a\nkaputt"));
    }

    public function testWrongSizeIsRejected(): void
    {
        $this->expectException(InvalidImage::class);
        PushConverter::convert(self::png(imagecreatetruecolor(400, 301)), 'none');
    }

    public function testCorruptImageIsRejected(): void
    {
        $png = self::fixture('push/anchors.png');
        $this->expectException(InvalidImage::class);
        PushConverter::convert(substr($png, 0, 200), 'none');
    }
}
