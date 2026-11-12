<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/**
 * Panel-Frame-Format (research.md R7, contracts/device-api.md):
 * 2 Bit/Pixel, 4 Pixel/Byte, linkes Pixel in Bits 7–6; Byte-Zeile r enthält Bildzeile 299−r.
 */
final class FramePacker
{
    public const WIDTH = 400;
    public const HEIGHT = 300;
    public const FRAME_BYTES = self::WIDTH * self::HEIGHT / 4;

    private const ROW_BYTES = self::WIDTH / 4;

    /** 120 000 Codes (chr(0..3), zeilenweise von oben) → 30 000 Byte Frame. */
    public static function pack(string $codes): string
    {
        $n = self::WIDTH * self::HEIGHT;
        if (strlen($codes) !== $n || strspn($codes, "\0\1\2\3") !== $n) {
            throw new \InvalidArgumentException('pack() erwartet 120000 Codes im Bereich 0–3');
        }
        $out = '';
        for ($r = 0; $r < self::HEIGHT; $r++) {
            $o = (self::HEIGHT - 1 - $r) * self::WIDTH;
            $end = $o + self::WIDTH;
            for (; $o < $end; $o += 4) {
                $out .= chr(
                    (ord($codes[$o]) << 6) | (ord($codes[$o + 1]) << 4)
                    | (ord($codes[$o + 2]) << 2) | ord($codes[$o + 3])
                );
            }
        }
        return $out;
    }

    /** Umkehrung von pack(): 30 000 Byte Frame → 120 000 Codes. */
    public static function unpack(string $frame): string
    {
        if (strlen($frame) !== self::FRAME_BYTES) {
            throw new \InvalidArgumentException('unpack() erwartet genau 30000 Byte');
        }
        // Lookup: Byte → 4 Codes
        $lut = [];
        for ($b = 0; $b < 256; $b++) {
            $lut[$b] = chr($b >> 6) . chr(($b >> 4) & 3) . chr(($b >> 2) & 3) . chr($b & 3);
        }
        $out = '';
        for ($y = 0; $y < self::HEIGHT; $y++) {
            $o = (self::HEIGHT - 1 - $y) * self::ROW_BYTES;
            for ($i = 0; $i < self::ROW_BYTES; $i++) {
                $out .= $lut[ord($frame[$o + $i])];
            }
        }
        return $out;
    }
}
