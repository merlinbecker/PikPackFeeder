<?php
declare(strict_types=1);

namespace PicPakFeeder\Schedule;

/**
 * Wochen-Zeitplan eines Rahmens (FR-022, FR-026). Alle Berechnungen erfolgen auf der Wanduhr
 * der Rahmen-Zeitzone, damit Sommerzeitumstellungen korrekt sind. Keine Fenster = immer aktiv.
 */
final readonly class Schedule
{
    private const int SEARCH_DAYS = 8;

    /** @var list<ScheduleWindow> */
    public array $windows;

    /** @param list<ScheduleWindow> $windows */
    public function __construct(
        array $windows,
        public int $pollIntervalS,
        public \DateTimeZone $timezone,
    ) {
        foreach ($windows as $w) {
            if (!$w instanceof ScheduleWindow) {
                throw new \InvalidArgumentException('windows must contain only ScheduleWindow instances');
            }
        }
        if ($pollIntervalS < 60 || $pollIntervalS > 86400) {
            throw new \InvalidArgumentException("pollIntervalS must be 60..86400, got $pollIntervalS");
        }
        $this->windows = array_values($windows);
    }

    public function isActiveAt(\DateTimeImmutable $t): bool
    {
        if ($this->windows === []) {
            return true;
        }
        $local = $t->setTimezone($this->timezone);
        $weekday = (int) $local->format('N');
        $yesterday = $weekday === 1 ? 7 : $weekday - 1;
        // Minute des Tages inkl. Sekundenanteil, damit 18:59:30 < 19:00 gilt
        $minute = (int) $local->format('G') * 60 + (int) $local->format('i') + (int) $local->format('s') / 60;

        foreach ($this->windows as $w) {
            if ($w->crossesMidnight()) {
                // Teil am Starttag: [start, 24:00)
                if ($w->weekday === $weekday && $minute >= $w->startMinute) {
                    return true;
                }
                // Teil am Folgetag: [00:00, end)
                if ($w->weekday === $yesterday && $minute < $w->endMinute) {
                    return true;
                }
            } elseif ($w->weekday === $weekday && $minute >= $w->startMinute && $minute < $w->endMinute) {
                return true;
            }
        }
        return false;
    }

    /** Frühester Fensterbeginn strikt nach $t (Suche bis 8 Tage voraus), null ohne Fenster. */
    public function nextWindowStartAfter(\DateTimeImmutable $t): ?\DateTimeImmutable
    {
        $local = $t->setTimezone($this->timezone);
        $y = (int) $local->format('Y');
        $m = (int) $local->format('n');
        $d = (int) $local->format('j');

        $best = null;
        for ($offset = 0; $offset <= self::SEARCH_DAYS; $offset++) {
            // setDate normalisiert Tagesüberlauf; Uhrzeit wird als Ortszeit gesetzt (DST-sicher)
            $day = $local->setDate($y, $m, $d + $offset);
            $weekday = (int) $day->format('N');
            foreach ($this->windows as $w) {
                if ($w->weekday !== $weekday) {
                    continue;
                }
                $start = $day->setTime(intdiv($w->startMinute, 60), $w->startMinute % 60);
                if ($start > $t && ($best === null || $start < $best)) {
                    $best = $start;
                }
            }
            if ($best !== null) {
                return $best;
            }
        }
        return null;
    }
}
