<?php
declare(strict_types=1);

namespace PicPakFeeder\Schedule;

/**
 * Ein aktives Zeitfenster an einem Wochentag (data-model.md: schedule_windows).
 * Halboffenes Intervall [start, end); end <= start bedeutet: Fenster reicht über Mitternacht
 * in den Folgetag hinein.
 */
final readonly class ScheduleWindow
{
    public function __construct(
        public int $weekday,     // 1 = Mo … 7 = So (ISO)
        public int $startMinute, // 0–1439
        public int $endMinute,   // 1–1440
    ) {
        if ($weekday < 1 || $weekday > 7) {
            throw new \InvalidArgumentException("weekday must be 1..7, got $weekday");
        }
        if ($startMinute < 0 || $startMinute > 1439) {
            throw new \InvalidArgumentException("startMinute must be 0..1439, got $startMinute");
        }
        if ($endMinute < 1 || $endMinute > 1440) {
            throw new \InvalidArgumentException("endMinute must be 1..1440, got $endMinute");
        }
    }

    public function crossesMidnight(): bool
    {
        return $this->endMinute <= $this->startMinute;
    }
}
