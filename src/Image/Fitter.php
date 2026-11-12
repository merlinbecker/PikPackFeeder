<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/**
 * Bringt ein Bild auf genau 400×300 und liefert RGB-Rohdaten (360 000 Byte, zeilenweise von oben).
 * 'crop': mittig auf 4:3 zuschneiden, dann skalieren. 'contain': vollständig einpassen, weißer Rand.
 */
final class Fitter
{
    private const W = 400;
    private const H = 300;

    public static function fit(\GdImage $img, string $mode): string
    {
        $sw = imagesx($img);
        $sh = imagesy($img);
        $dst = imagecreatetruecolor(self::W, self::H);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagealphablending($dst, true);

        if ($mode === 'crop') {
            if ($sw * self::H > $sh * self::W) {      // breiter als 4:3 → Seiten abschneiden
                $cw = max(1, min($sw, intdiv($sh * 8 + 3, 6)));   // round(sh·4/3)
                $ch = $sh;
            } else {                                    // höher als 4:3 → oben/unten abschneiden
                $cw = $sw;
                $ch = max(1, min($sh, intdiv($sw * 6 + 4, 8)));   // round(sw·3/4)
            }
            $sx = intdiv($sw - $cw, 2);
            $sy = intdiv($sh - $ch, 2);
            imagecopyresampled($dst, $img, 0, 0, $sx, $sy, self::W, self::H, $cw, $ch);
        } elseif ($mode === 'contain') {
            if ($sw * self::H >= $sh * self::W) {     // Breite begrenzt
                $dw = self::W;
                $dh = max(1, min(self::H, intdiv($sh * self::W * 2 + $sw, $sw * 2)));  // round
            } else {                                    // Höhe begrenzt
                $dh = self::H;
                $dw = max(1, min(self::W, intdiv($sw * self::H * 2 + $sh, $sh * 2)));
            }
            $dx = intdiv(self::W - $dw, 2);
            $dy = intdiv(self::H - $dh, 2);
            imagecopyresampled($dst, $img, $dx, $dy, 0, 0, $dw, $dh, $sw, $sh);
        } else {
            throw new \InvalidArgumentException("Unbekannter Einpass-Modus: $mode");
        }

        $out = '';
        for ($y = 0; $y < self::H; $y++) {
            for ($x = 0; $x < self::W; $x++) {
                $c = imagecolorat($dst, $x, $y);
                $out .= chr(($c >> 16) & 0xFF) . chr(($c >> 8) & 0xFF) . chr($c & 0xFF);
            }
        }
        return $out;
    }
}
