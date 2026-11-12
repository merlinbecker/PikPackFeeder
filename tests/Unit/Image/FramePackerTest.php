<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Image;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Image\FramePacker;

final class FramePackerTest extends TestCase
{
    private static function codesWith(int $x, int $y, int $code): string
    {
        $codes = str_repeat("\0", 120000);
        $codes[$y * 400 + $x] = chr($code);
        return $codes;
    }

    public function testConstants(): void
    {
        self::assertSame(400, FramePacker::WIDTH);
        self::assertSame(300, FramePacker::HEIGHT);
        self::assertSame(30000, FramePacker::FRAME_BYTES);
    }

    public function testFrameIsExactly30000Bytes(): void
    {
        self::assertSame(30000, strlen(FramePacker::pack(str_repeat("\1", 120000))));
        self::assertSame(str_repeat("\x55", 30000), FramePacker::pack(str_repeat("\1", 120000)));
    }

    public function testTopLeftPixelGoesToFlippedRowHighBits(): void
    {
        $frame = FramePacker::pack(self::codesWith(0, 0, 3));
        $index = intdiv((299 - 0) * 400 + 0, 4);
        self::assertSame(29900, $index);
        self::assertSame(0b11000000, ord($frame[$index]));
        self::assertSame(29999, substr_count($frame, "\0"), 'nur ein Byte gesetzt');
    }

    public function testBottomRightPixelGoesToByte99LowBits(): void
    {
        $frame = FramePacker::pack(self::codesWith(399, 299, 2));
        self::assertSame(0b00000010, ord($frame[99]));
        self::assertSame(99, strspn($frame, "\0"));
        self::assertSame(29900, strspn($frame, "\0", 100));
    }

    public function testBitShiftPerColumn(): void
    {
        // Pixel (x, y) → Byte ((299 − y)·400 + x)/4, Shift 6 − 2·(x mod 4)
        foreach ([[1, 10, 1], [2, 150, 3], [5, 299, 2], [398, 0, 1]] as [$x, $y, $code]) {
            $frame = FramePacker::pack(self::codesWith($x, $y, $code));
            $index = intdiv((299 - $y) * 400 + $x, 4);
            self::assertSame($code << (6 - 2 * ($x % 4)), ord($frame[$index]), "Pixel ($x,$y)");
        }
    }

    public function testRoundTrip(): void
    {
        $codes = '';
        $seed = 12345;
        for ($i = 0; $i < 120000; $i++) {
            $seed = ($seed * 1103515245 + 12345) & 0x7FFFFFFF;
            $codes .= chr(($seed >> 16) & 3);
        }
        $frame = FramePacker::pack($codes);
        self::assertSame($codes, FramePacker::unpack($frame));
        self::assertSame($frame, FramePacker::pack(FramePacker::unpack($frame)));
    }

    public function testRejectsInvalidInput(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        FramePacker::pack(str_repeat("\4", 120000));
    }

    public function testUnpackRejectsWrongLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        FramePacker::unpack(str_repeat("\0", 29999));
    }
}
