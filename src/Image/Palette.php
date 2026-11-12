<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/**
 * Die 4 Farben des E-Ink-Panels (research.md R6). Code = Index in RGB.
 */
final class Palette
{
    public const BLACK = 0;
    public const WHITE = 1;
    public const YELLOW = 2;
    public const RED = 3;

    /** @var list<array{int,int,int}> */
    public const RGB = [[0, 0, 0], [255, 255, 255], [255, 255, 0], [255, 0, 0]];

    /**
     * Nächste Palettenfarbe nach quadratischem euklidischem Abstand; Gleichstand → niedrigster Code.
     */
    public static function nearest(int $r, int $g, int $b): int
    {
        $best = 0;
        $bestDist = PHP_INT_MAX;
        foreach (self::RGB as $code => [$pr, $pg, $pb]) {
            $d = ($r - $pr) ** 2 + ($g - $pg) ** 2 + ($b - $pb) ** 2;
            if ($d < $bestDist) { // strikt kleiner: bei Gleichstand bleibt der niedrigere Code
                $bestDist = $d;
                $best = $code;
            }
        }
        return $best;
    }
}
