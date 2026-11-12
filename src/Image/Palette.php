<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/**
 * Die 4 Farben des E-Ink-Panels. Code = Index.
 *
 * Quelle: open-picpak documentation/device.md §4.3 und image-pipeline.md §2–3 (aus der
 * Hersteller-App disassembliert und am Gerät gemessen).
 * - RGB: logische Anker für die Umrechnung (Farbwahl + Dithering).
 * - PANEL_RGB: gemessenes Aussehen auf dem Glas – nur für die Vorschau.
 */
final class Palette
{
    public const BLACK = 0;
    public const WHITE = 1;
    public const YELLOW = 2;
    public const RED = 3;

    /** @var list<array{int,int,int}> */
    public const RGB = [[0, 0, 0], [255, 255, 255], [255, 255, 0], [255, 0, 0]];

    /** @var list<array{int,int,int}> */
    public const PANEL_RGB = [[18, 20, 18], [205, 206, 198], [202, 174, 62], [164, 63, 55]];

    /** Helligkeits-Gewichte nach ITU-R BT.601 (0.299/0.587/0.114) als Ganzzahlen ×1000. */
    public const WEIGHT_R = 299;
    public const WEIGHT_G = 587;
    public const WEIGHT_B = 114;

    /**
     * Nächste Palettenfarbe nach BT.601-gewichtetem quadratischem RGB-Abstand
     * (wie die Hersteller-App); Gleichstand → niedrigster Code. Werte dürfen außerhalb 0..255
     * liegen (ungeklemmter Dithering-Fehler).
     */
    public static function nearest(int $r, int $g, int $b): int
    {
        $best = 0;
        $bestDist = PHP_INT_MAX;
        foreach (self::RGB as $code => [$pr, $pg, $pb]) {
            $d = self::WEIGHT_R * ($r - $pr) ** 2 + self::WEIGHT_G * ($g - $pg) ** 2 + self::WEIGHT_B * ($b - $pb) ** 2;
            if ($d < $bestDist) { // strikt kleiner: bei Gleichstand bleibt der niedrigere Code
                $bestDist = $d;
                $best = $code;
            }
        }
        return $best;
    }
}
