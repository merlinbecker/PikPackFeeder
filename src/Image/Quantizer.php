<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/**
 * Reduziert 400×300 RGB auf die 4 Panel-Farben (research.md R6). Reine Ganzzahl-Arithmetik,
 * bitgenau deterministisch (Golden-File-Tests).
 *
 * Wie die Hersteller-App (open-picpak image-pipeline.md §3–4):
 * - Farbwahl: BT.601-gewichteter RGB-Abstand (Palette::nearest).
 * - Atkinson: Fehler e = (Wert − Palettenwert) je Kanal, **ohne Klemmung** des akkumulierten
 *   Werts (die Doku nennt das „critical"); je 1/8 geht an (x+1,y), (x+2,y), (x−1,y+1), (x,y+1),
 *   (x+1,y+1), (x,y+2). Rundung: intdiv(e, 8), also Abschneiden Richtung 0 (die App rechnet in
 *   Gleitkomma – minimale Abweichungen sind möglich, dafür bitgenau deterministisch).
 */
final class Quantizer
{
    private const W = 400;
    private const H = 300;

    public static function quantize(string $rgb, string $mode): string
    {
        if (strlen($rgb) !== self::W * self::H * 3) {
            throw new \InvalidArgumentException('quantize() erwartet genau 360000 Byte RGB');
        }
        if ($mode !== 'atkinson' && $mode !== 'none') {
            throw new \InvalidArgumentException("Unbekannter Dither-Modus: $mode");
        }
        $chr = ["\0", "\1", "\2", "\3"];
        $n = self::W * self::H;

        if ($mode === 'none') {
            $out = '';
            for ($i = 0, $o = 0; $i < $n; $i++, $o += 3) {
                $out .= $chr[self::nearest(ord($rgb[$o]), ord($rgb[$o + 1]), ord($rgb[$o + 2]))];
            }
            return $out;
        }

        // Flacher Puffer: Index 3·(y·W + x) + Kanal. unpack() liefert Schlüssel ab 1.
        $buf = array_values(unpack('C*', $rgb));
        $pal = Palette::RGB;
        $w3 = self::W * 3;
        $out = '';
        for ($y = 0; $y < self::H; $y++) {
            $hasY1 = $y + 1 < self::H;
            $hasY2 = $y + 2 < self::H;
            for ($x = 0; $x < self::W; $x++) {
                $p = ($y * self::W + $x) * 3;
                $r = $buf[$p];
                $g = $buf[$p + 1];
                $b = $buf[$p + 2];
                $code = self::nearest($r, $g, $b);
                $out .= $chr[$code];

                $er = intdiv($r - $pal[$code][0], 8);
                $eg = intdiv($g - $pal[$code][1], 8);
                $eb = intdiv($b - $pal[$code][2], 8);
                if ($er === 0 && $eg === 0 && $eb === 0) {
                    continue;
                }
                $targets = [];
                if ($x + 1 < self::W) {
                    $targets[] = $p + 3;
                }
                if ($x + 2 < self::W) {
                    $targets[] = $p + 6;
                }
                if ($hasY1) {
                    if ($x > 0) {
                        $targets[] = $p + $w3 - 3;
                    }
                    $targets[] = $p + $w3;
                    if ($x + 1 < self::W) {
                        $targets[] = $p + $w3 + 3;
                    }
                }
                if ($hasY2) {
                    $targets[] = $p + 2 * $w3;
                }
                foreach ($targets as $t) {
                    $buf[$t] += $er;
                    $buf[$t + 1] += $eg;
                    $buf[$t + 2] += $eb;
                }
            }
        }
        return $out;
    }

    /** Wie Palette::nearest() (BT.601-gewichtet), für die Schleife ausgerollt; gleiche Gleichstandsregel. */
    private static function nearest(int $r, int $g, int $b): int
    {
        $ir = 255 - $r;
        $ig = 255 - $g;
        $wr2 = 299 * $r * $r;
        $wg2 = 587 * $g * $g;
        $wb2 = 114 * $b * $b;
        $wir2 = 299 * $ir * $ir;
        $wig2 = 587 * $ig * $ig;
        $wib2 = 114 * (255 - $b) * (255 - $b);
        $best = 0;
        $d = $wr2 + $wg2 + $wb2;             // Schwarz
        $dw = $wir2 + $wig2 + $wib2;         // Weiß
        if ($dw < $d) {
            $d = $dw;
            $best = 1;
        }
        $dy = $wir2 + $wig2 + $wb2;          // Gelb
        if ($dy < $d) {
            $d = $dy;
            $best = 2;
        }
        if ($wir2 + $wg2 + $wb2 < $d) {      // Rot
            $best = 3;
        }
        return $best;
    }
}
