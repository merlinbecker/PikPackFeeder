<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/**
 * Bringt ein Bild auf genau 400×300 und liefert RGB-Rohdaten (360 000 Byte, zeilenweise von oben).
 *
 * fitRect(): beliebiges Rechteck (CropRect, Originalpixel) → Rahmen; Schnittmenge mit dem Bild wird
 * skaliert (x: 400/w, y: 300/h), der Rest bleibt weiß. fit(): bisherige Modi 'crop' (mittig auf 4:3
 * zuschneiden) und 'contain' (vollständig einpassen) über deren Standard-Rechtecke – bitgleich wie früher.
 */
final class Fitter
{
    public const W = 400;
    public const H = 300;

    public static function fit(\GdImage $img, string $mode): string
    {
        return self::fitRect($img, CropRect::forMode($mode, imagesx($img), imagesy($img)))->rgb;
    }

    public static function fitRect(\GdImage $img, CropRect $rect): FittedImage
    {
        $sw = imagesx($img);
        $sh = imagesy($img);
        $dst = self::whiteCanvas(self::W, self::H);
        $scaleX = self::W / $rect->w;
        $scaleY = self::H / $rect->h;

        // Schnittmenge Rechteck ∩ Bild (Originalpixel, Gleitkomma)
        $ix0 = max(0.0, $rect->x);
        $iy0 = max(0.0, $rect->y);
        $ix1 = min((float) $sw, $rect->x + $rect->w);
        $iy1 = min((float) $sh, $rect->y + $rect->h);

        // Maske: Ziel der Schnittmenge, auf ganze Pixel gerundet
        $mx0 = $mx1 = $my0 = $my1 = 0;
        if ($ix1 > $ix0 && $iy1 > $iy0) {
            $mx0 = self::toDest($ix0 - $rect->x, $scaleX, self::W);
            $mx1 = self::toDest($ix1 - $rect->x, $scaleX, self::W);
            $my0 = self::toDest($iy0 - $rect->y, $scaleY, self::H);
            $my1 = self::toDest($iy1 - $rect->y, $scaleY, self::H);
        }

        if ($mx1 > $mx0 && $my1 > $my0) {
            // GD kopiert nur ganze Quellpixel: Quellbereich nach außen auf ganze Pixel erweitern und dessen
            // exaktes Ziel verwenden. Erweitert wird nur an Rechteck-Kanten (Bildkanten sind ganzzahlig),
            // der Überstand fällt also außerhalb des Rahmens. So bleibt die Lage auch bei starker
            // Vergrößerung auf ± 0,5 Zielpixel genau (SC-002).
            $s0x = (int) floor($ix0);
            $s0y = (int) floor($iy0);
            $s1x = (int) ceil($ix1);
            $s1y = (int) ceil($iy1);
            $d0x = (int) round(($s0x - $rect->x) * $scaleX);
            $d0y = (int) round(($s0y - $rect->y) * $scaleY);
            $d1x = (int) round(($s1x - $rect->x) * $scaleX);
            $d1y = (int) round(($s1y - $rect->y) * $scaleY);

            if ($d0x >= 0 && $d0y >= 0 && $d1x <= self::W && $d1y <= self::H) {
                imagecopyresampled($dst, $img, $d0x, $d0y, $s0x, $s0y, $d1x - $d0x, $d1y - $d0y, $s1x - $s0x, $s1y - $s0y);
            } else {
                // ragt über den Rahmen hinaus: in Zwischenbild skalieren, sichtbaren Teil übernehmen
                $tmp = self::whiteCanvas($d1x - $d0x, $d1y - $d0y);
                imagecopyresampled($tmp, $img, 0, 0, $s0x, $s0y, $d1x - $d0x, $d1y - $d0y, $s1x - $s0x, $s1y - $s0y);
                $cx0 = max(0, $d0x);
                $cy0 = max(0, $d0y);
                $cx1 = min(self::W, $d1x);
                $cy1 = min(self::H, $d1y);
                imagecopy($dst, $tmp, $cx0, $cy0, $cx0 - $d0x, $cy0 - $d0y, $cx1 - $cx0, $cy1 - $cy0);
            }
        } else {
            $mx0 = $mx1 = $my0 = $my1 = 0;
        }

        $out = '';
        for ($y = 0; $y < self::H; $y++) {
            for ($x = 0; $x < self::W; $x++) {
                $c = imagecolorat($dst, $x, $y);
                $out .= chr(($c >> 16) & 0xFF) . chr(($c >> 8) & 0xFF) . chr($c & 0xFF);
            }
        }
        $fitted = new FittedImage($out, $mx0, $my0, $mx1, $my1);
        // Außerhalb der Maske garantiert reines Weiß (Rundung an den Kanten)
        return $fitted->coversFrame() ? $fitted : new FittedImage(self::whitenRgb($out, $fitted), $mx0, $my0, $mx1, $my1);
    }

    private static function toDest(float $offset, float $scale, int $max): int
    {
        return max(0, min($max, (int) round($offset * $scale)));
    }

    private static function whiteCanvas(int $w, int $h): \GdImage
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagealphablending($img, true);
        return $img;
    }

    private static function whitenRgb(string $rgb, FittedImage $m): string
    {
        $white = str_repeat("\xFF", self::W * 3);
        if ($m->x1 <= $m->x0 || $m->y1 <= $m->y0) {
            return str_repeat($white, self::H);
        }
        $out = '';
        for ($y = 0; $y < self::H; $y++) {
            $out .= $y < $m->y0 || $y >= $m->y1
                ? $white
                : substr($white, 0, $m->x0 * 3) . substr($rgb, ($y * self::W + $m->x0) * 3, ($m->x1 - $m->x0) * 3)
                    . substr($white, 0, (self::W - $m->x1) * 3);
        }
        return $out;
    }
}
