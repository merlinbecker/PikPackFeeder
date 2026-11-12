<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Image;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PicPakFeeder\Image\Palette;
use PicPakFeeder\Image\Quantizer;

final class QuantizerTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';

    private static function gradient(): string
    {
        $rgb = file_get_contents(self::FIXTURES . '/gradient.rgb');
        self::assertIsString($rgb);
        self::assertSame(360000, strlen($rgb));
        return $rgb;
    }

    /** @return array<string, array{string}> */
    public static function modes(): array
    {
        return ['atkinson' => ['atkinson'], 'none' => ['none']];
    }

    #[DataProvider('modes')]
    public function testOutputHas120000CodesInRange(string $mode): void
    {
        $codes = Quantizer::quantize(self::gradient(), $mode);
        self::assertSame(120000, strlen($codes));
        self::assertSame(120000, strspn($codes, "\0\1\2\3"));
    }

    #[DataProvider('modes')]
    public function testPurePaletteColorsMapExactly(string $mode): void
    {
        $rgb = '';
        $expected = '';
        for ($i = 0; $i < 120000; $i++) {
            $code = ($i * 7 + intdiv($i, 400)) % 4;
            [$r, $g, $b] = Palette::RGB[$code];
            $rgb .= chr($r) . chr($g) . chr($b);
            $expected .= chr($code);
        }
        self::assertSame($expected, Quantizer::quantize($rgb, $mode));
    }

    public function testPaletteNearestExactAndTieBreak(): void
    {
        self::assertSame(Palette::BLACK, Palette::nearest(0, 0, 0));
        self::assertSame(Palette::WHITE, Palette::nearest(255, 255, 255));
        self::assertSame(Palette::YELLOW, Palette::nearest(255, 255, 0));
        self::assertSame(Palette::RED, Palette::nearest(255, 0, 0));
        // Gleichstand Schwarz (0) / Gelb (2): Abstand jeweils 34025
        self::assertSame(Palette::BLACK, Palette::nearest(100, 155, 0));
        // Gleichstand Weiß (1) / Rot (3): Abstand jeweils 34025
        self::assertSame(Palette::WHITE, Palette::nearest(255, 100, 155));
    }

    public function testTieBreakInQuantizerNone(): void
    {
        $codes = Quantizer::quantize(str_repeat("\x64\x9B\x00", 120000), 'none');
        self::assertSame(str_repeat("\0", 120000), $codes);
    }

    #[DataProvider('modes')]
    public function testMatchesGoldenFile(string $mode): void
    {
        $golden = file_get_contents(self::FIXTURES . "/golden/gradient-$mode.codes");
        self::assertIsString($golden);
        $codes = Quantizer::quantize(self::gradient(), $mode);
        self::assertSame(hash('sha256', $golden), hash('sha256', $codes), "Abweichung vom Golden-File ($mode)");
    }

    #[DataProvider('modes')]
    public function testDeterministic(string $mode): void
    {
        $rgb = self::gradient();
        self::assertSame(Quantizer::quantize($rgb, $mode), Quantizer::quantize($rgb, $mode));
    }

    public function testAtkinsonActuallyDithers(): void
    {
        // Mittelgrau: ohne Dithering eine Farbe, mit Atkinson eine Mischung aus Schwarz und Weiß
        $rgb = str_repeat("\x80\x80\x80", 120000);
        self::assertSame(1, count(array_unique(str_split(Quantizer::quantize($rgb, 'none')))));
        $counts = count_chars(Quantizer::quantize($rgb, 'atkinson'), 1);
        self::assertArrayHasKey(Palette::BLACK, $counts);
        self::assertArrayHasKey(Palette::WHITE, $counts);
    }

    public function testRejectsWrongLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Quantizer::quantize(str_repeat("\0", 359999), 'none');
    }

    public function testRejectsUnknownMode(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Quantizer::quantize(str_repeat("\0", 360000), 'floyd');
    }
}
