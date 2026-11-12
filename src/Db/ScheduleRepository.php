<?php
declare(strict_types=1);

namespace PicPakFeeder\Db;

use PicPakFeeder\Schedule\Schedule;
use PicPakFeeder\Schedule\ScheduleWindow;

final class ScheduleRepository
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /** @return list<ScheduleWindow> */
    public function windowsFor(int $frameId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT weekday, start_minute, end_minute FROM schedule_windows WHERE frame_id = ? ORDER BY weekday, start_minute'
        );
        $stmt->execute([$frameId]);
        return array_map(
            static fn (array $r): ScheduleWindow => new ScheduleWindow((int) $r['weekday'], (int) $r['start_minute'], (int) $r['end_minute']),
            $stmt->fetchAll()
        );
    }

    /** @param list<ScheduleWindow> $windows */
    public function replaceWindows(int $frameId, array $windows): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM schedule_windows WHERE frame_id = ?')->execute([$frameId]);
            $insert = $this->pdo->prepare(
                'INSERT INTO schedule_windows (frame_id, weekday, start_minute, end_minute) VALUES (?, ?, ?, ?)'
            );
            foreach ($windows as $w) {
                $insert->execute([$frameId, $w->weekday, $w->startMinute, $w->endMinute]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** @param array<string, mixed> $frame Zeile aus frames */
    public function scheduleFor(array $frame): Schedule
    {
        return new Schedule(
            $this->windowsFor((int) $frame['id']),
            max(60, min(86400, (int) $frame['poll_interval_s'])),
            new \DateTimeZone((string) $frame['timezone'])
        );
    }
}
