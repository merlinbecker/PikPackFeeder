<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/**
 * Codes → PNG 400×300. Palettenbild mit genau den 4 Panel-Farben (Index = Code), damit die
 * Vorschau exakt zeigt, was das Panel anzeigt.
 */
final class PreviewRenderer
{
    public static function render(string $codes): string
    {
        $w = FramePacker::WIDTH;
        $h = FramePacker::HEIGHT;
        if (strlen($codes) !== $w * $h || strspn($codes, "\0\1\2\3") !== $w * $h) {
            throw new \InvalidArgumentException('render() erwartet 120000 Codes im Bereich 0–3');
        }
        $img = imagecreate($w, $h);
        foreach (Palette::RGB as [$r, $g, $b]) {
            imagecolorallocate($img, $r, $g, $b); // Index 0..3 = Code 0..3
        }
        // Waagerechte Läufe gleicher Farbe als Linie zeichnen (schneller als Einzelpixel)
        for ($y = 0, $o = 0; $y < $h; $y++, $o += $w) {
            $x = 0;
            while ($x < $w) {
                $c = $codes[$o + $x];
                $run = strspn($codes, $c, $o + $x, $w - $x);
                imageline($img, $x, $y, $x + $run - 1, $y, ord($c));
                $x += $run;
            }
        }
        ob_start();
        imagepng($img, null, 9);
        return (string) ob_get_clean();
    }
}
