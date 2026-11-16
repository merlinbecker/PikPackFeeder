<?php
declare(strict_types=1);

namespace PicPakFeeder\Admin;

use PicPakFeeder\Device\Battery;

/**
 * Spec 007: Batterieverlauf als Inline-SVG (kein JavaScript, CSP-konform: nur Attribute und Klassen).
 */
final class BatteryChart
{
    private const int W = 600;
    private const int H = 180;
    private const int L = 34;      // Rand links für Achsenbeschriftung
    private const int R = 8;
    private const int T = 8;
    private const int B = 22;      // Rand unten für Tage
    private const int GAP_S = 3 * 3600;  // längere Lücke → Linie unterbrechen

    /**
     * @param list<array{at: \DateTimeImmutable, battery_mv: ?int}> $contacts aufsteigend nach Zeit
     */
    public static function svg(array $contacts, \DateTimeImmutable $now, int $days, string $timezone): string
    {
        $end = $now->getTimestamp();
        $start = $end - $days * 86400;
        $pw = self::W - self::L - self::R;
        $ph = self::H - self::T - self::B;
        $x = static fn (int $t): float => self::L + ($t - $start) / ($end - $start) * $pw;
        $y = static fn (int $pct): float => self::T + (100 - $pct) / 100 * $ph;
        $f = static fn (float $v): string => number_format($v, 1, '.', '');

        $out = '<svg class="batt-chart" viewBox="0 0 ' . self::W . ' ' . self::H . '" role="img" '
            . 'aria-label="Batterieverlauf der letzten ' . $days . ' Tage in Prozent">';
        // Raster 0/25/50/75/100 %
        foreach ([0, 25, 50, 75, 100] as $pct) {
            $yy = $f($y($pct));
            $out .= '<line class="batt-grid" x1="' . self::L . '" x2="' . (self::W - self::R) . '" y1="' . $yy . '" y2="' . $yy . '"/>';
            $out .= '<text class="batt-label" x="' . (self::L - 4) . '" y="' . $f($y($pct) + 4) . '" text-anchor="end">' . $pct . '</text>';
        }
        // 10-%-Linie (Low-Battery-Gate)
        $y10 = $f($y(10));
        $out .= '<line class="batt-warn" x1="' . self::L . '" x2="' . (self::W - self::R) . '" y1="' . $y10 . '" y2="' . $y10 . '"/>';
        // Tagesgrenzen (Mitternacht Ortszeit)
        $tz = new \DateTimeZone($timezone);
        $day = (new \DateTimeImmutable('@' . $start))->setTimezone($tz)->setTime(0, 0)->modify('+1 day');
        $step = $days > 10 ? 7 : 1;
        $i = 0;
        while ($day->getTimestamp() < $end) {
            $xx = $f($x($day->getTimestamp()));
            $out .= '<line class="batt-grid" x1="' . $xx . '" x2="' . $xx . '" y1="' . self::T . '" y2="' . (self::H - self::B) . '"/>';
            if ($i % $step === 0) {
                $out .= '<text class="batt-label" x="' . $xx . '" y="' . (self::H - 6) . '" text-anchor="middle">' . $day->format('d.m.') . '</text>';
            }
            $day = $day->modify('+1 day');
            $i++;
        }
        // Messwerte
        $segments = [];
        $seg = [];
        $prevT = null;
        foreach ($contacts as $c) {
            $t = $c['at']->getTimestamp();
            if ($c['battery_mv'] === null || $t < $start || $t > $end) {
                continue;
            }
            if ($prevT !== null && $t - $prevT > self::GAP_S && $seg !== []) {
                $segments[] = $seg;
                $seg = [];
            }
            $seg[] = $f($x($t)) . ',' . $f($y((int) Battery::percent($c['battery_mv'])));
            $prevT = $t;
        }
        if ($seg !== []) {
            $segments[] = $seg;
        }
        foreach ($segments as $s) {
            if (count($s) === 1) {
                [$cx, $cy] = explode(',', $s[0]);
                $out .= '<circle class="batt-dot" cx="' . $cx . '" cy="' . $cy . '" r="2.5"/>';
            } else {
                $out .= '<polyline class="batt-line" points="' . implode(' ', $s) . '"/>';
            }
        }
        if ($segments === []) {
            $out .= '<text class="batt-label" x="' . (self::L + $pw / 2) . '" y="' . (self::T + $ph / 2) . '" text-anchor="middle">Noch keine Messwerte</text>';
        }
        return $out . '</svg>';
    }
}
