<?php
declare(strict_types=1);

namespace PicPakFeeder\Device;

/**
 * Spec 007: Verbrauch (%/Tag) und grobe Restlaufzeit aus dem Batterieverlauf.
 * Lineare Regression über die Werte seit dem letzten Ladevorgang (höchstens 7 Tage).
 */
final readonly class BatteryTrend
{
    public const int WINDOW_DAYS = 7;
    public const int MIN_SPAN_S = 2 * 86400;
    public const int MIN_SAMPLES = 10;
    public const int CHARGE_RISE_MV = 40;
    public const int TARGET_PERCENT = 10;

    private function __construct(
        public float $percentPerDay,
        public ?float $daysUntilTarget,
        public int $currentPercent,
    ) {
    }

    /**
     * @param list<array{at: \DateTimeImmutable, battery_mv: ?int}> $contacts aufsteigend nach Zeit
     */
    public static function fromContacts(array $contacts, \DateTimeImmutable $now): ?self
    {
        $from = $now->getTimestamp() - self::WINDOW_DAYS * 86400;
        $points = [];
        $prevMv = null;
        foreach ($contacts as $c) {
            $mv = $c['battery_mv'];
            $t = $c['at']->getTimestamp();
            if ($mv === null || $t < $from) {
                continue;
            }
            if ($prevMv !== null && $mv - $prevMv >= self::CHARGE_RISE_MV) {
                $points = [];   // Ladevorgang: Auswertung beginnt danach neu
            }
            $points[] = [$t, (float) Battery::percent($mv)];
            $prevMv = $mv;
        }
        $n = count($points);
        if ($n < self::MIN_SAMPLES || $points[$n - 1][0] - $points[0][0] < self::MIN_SPAN_S) {
            return null;
        }
        $mx = array_sum(array_column($points, 0)) / $n;
        $my = array_sum(array_column($points, 1)) / $n;
        $sxx = 0.0;
        $sxy = 0.0;
        foreach ($points as [$x, $y]) {
            $sxx += ($x - $mx) ** 2;
            $sxy += ($x - $mx) * ($y - $my);
        }
        if ($sxx <= 0.0) {
            return null;
        }
        $perDay = -($sxy / $sxx) * 86400;   // positiv = Verbrauch
        $current = (int) round($points[$n - 1][1]);
        $days = $perDay > 0.05 ? max(0.0, ($current - self::TARGET_PERCENT) / $perDay) : null;
        return new self($perDay, $days, $current);
    }
}
