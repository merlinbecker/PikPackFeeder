<?php
declare(strict_types=1);

namespace PicPakFeeder\Device;

/**
 * Batteriestand aus der vom Rahmen gemeldeten Spannung. Gleiche Kurve wie die Firmware
 * (open-picpak dev.c batt_pct, Hersteller-Methode): ≤3200 mV = 0 %, linear 10 % je 100 mV bis
 * 4000 mV = 80 %, dann linear bis 4089 mV = 100 %. Grob, aber identisch zur Geräteanzeige.
 */
final class Battery
{
    public static function percent(?int $mv): ?int
    {
        if ($mv === null) {
            return null;
        }
        if ($mv <= 3200) {
            return 0;
        }
        if ($mv >= 4089) {
            return 100;
        }
        if ($mv <= 4000) {
            return intdiv($mv - 3200, 10);
        }
        return 80 + intdiv(($mv - 4000) * 20, 4089 - 4000);
    }

    public static function label(?int $mv): string
    {
        if ($mv === null) {
            return 'unbekannt';
        }
        return self::percent($mv) . ' % (' . number_format($mv / 1000, 2, ',', '') . ' V)';
    }
}
