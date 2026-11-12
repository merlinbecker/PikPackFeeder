<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

/** T068 – Zeitplan-Editor, Validierung, Auswirkung auf X-Next-Wake-Seconds (FR-022–FR-026). */
final class ScheduleAdminTest extends IntegrationTestCase
{
    /** @var array{public_id: string, key: string} */
    private array $frame;

    protected function setUp(): void
    {
        parent::setUp();
        $this->autoRelogin = true;
        $this->loginAsAdmin();
        $this->frame = $this->createFrame('Büro');
    }

    /** @param array<string, mixed> $overrides */
    private function save(array $overrides = []): void
    {
        $this->session->remove('flash');
        $r = $this->post('/frames/' . $this->frame['public_id'] . '/settings', $overrides + [
            'poll_interval_s' => '900',
            'switch_mode' => 'interval',
            'switch_interval_s' => '3600',
            'timezone' => 'Europe/Berlin',
        ]);
        self::assertSame(303, $r->status);
        self::assertSame('/frames/' . $this->frame['public_id'], $r->header('Location'));
    }

    /** Mo–Fr 07:00–19:00 über die Einzelfelder (wie im Formular) @return array<int, array<string, string>> */
    private static function workdays(): array
    {
        $days = [];
        foreach ([1, 2, 3, 4, 5] as $d) {
            $days[$d] = ['active' => '1', 'from' => '07:00', 'to' => '19:00'];
        }
        $days[6] = ['from' => '09:00', 'to' => '12:00']; // nicht aktiv angehakt -> ignoriert
        return $days;
    }

    /** @return list<array{int, int, int}> */
    private function windows(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT weekday, start_minute, end_minute FROM schedule_windows WHERE frame_id = ? ORDER BY weekday, start_minute'
        );
        $stmt->execute([(int) $this->frameRow('Büro')['id']]);
        return array_map(static fn (array $r): array => [(int) $r['weekday'], (int) $r['start_minute'], (int) $r['end_minute']], $stmt->fetchAll());
    }

    private function assertOnlyErrors(int $expected): void
    {
        $errors = array_filter($this->flashMessages(), static fn (string $m): bool => str_starts_with($m, 'error'));
        self::assertCount($expected, $errors, implode(' | ', $this->flashMessages()));
    }

    public function testDefaultsWithoutSchedule(): void
    {
        $row = $this->frameRow('Büro');
        self::assertSame(900, (int) $row['poll_interval_s']);
        self::assertSame('Europe/Berlin', $row['timezone']);
        self::assertSame('interval', $row['switch_mode']);
        self::assertSame(3600, (int) $row['switch_interval_s']);
        self::assertSame([], $this->windows());
        self::assertSame('900', $this->device($this->frame['key'])->header('X-Next-Wake-Seconds'));
    }

    public function testSaveWorkdayWindows(): void
    {
        $this->save(['days' => self::workdays()]);
        $this->assertOnlyErrors(0);
        self::assertSame([[1, 420, 1140], [2, 420, 1140], [3, 420, 1140], [4, 420, 1140], [5, 420, 1140]], $this->windows());

        // Formular zeigt die gespeicherten Werte
        $body = $this->get('/frames/' . $this->frame['public_id'])->body;
        self::assertMatchesRegularExpression('/name="days\[1\]\[active\]" value="1" checked/', $body);
        self::assertDoesNotMatchRegularExpression('/name="days\[6\]\[active\]" value="1" checked/', $body);
    }

    public function testPresetWorkdays(): void
    {
        $this->save(['preset' => 'workdays']);
        self::assertCount(5, $this->windows());
        self::assertSame([1, 420, 1140], $this->windows()[0]);
    }

    public function testDeleteWindows(): void
    {
        $this->save(['days' => self::workdays()]);
        $this->save(['days' => []]);
        self::assertSame([], $this->windows());
        $this->save(['preset' => 'workdays']);
        $this->save(['preset' => 'always', 'days' => self::workdays()]);
        self::assertSame([], $this->windows());
    }

    public function testMidnightAndEndOfDayWindows(): void
    {
        $this->save(['days' => [
            5 => ['active' => '1', 'from' => '22:00', 'to' => '02:00'],
            6 => ['active' => '1', 'from' => '00:00', 'to' => '00:00'],
            7 => ['active' => '1', 'from' => '08:00', 'to' => '24:00'],
        ]]);
        $this->assertOnlyErrors(0);
        self::assertSame([[5, 1320, 120], [6, 0, 1440], [7, 480, 1440]], $this->windows());
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function invalidDays(): iterable
    {
        yield 'hour 25' => [['active' => '1', 'from' => '25:00', 'to' => '19:00']];
        yield 'minute 60' => [['active' => '1', 'from' => '07:60', 'to' => '19:00']];
        yield 'start 24:00' => [['active' => '1', 'from' => '24:00', 'to' => '19:00']];
        yield 'end 24:01' => [['active' => '1', 'from' => '07:00', 'to' => '24:01']];
        yield 'empty' => [['active' => '1', 'from' => '', 'to' => '19:00']];
        yield 'garbage' => [['active' => '1', 'from' => '7 Uhr', 'to' => '19:00']];
        yield 'start = end' => [['active' => '1', 'from' => '07:00', 'to' => '07:00']];
    }

    /** @param array<string, string> $day */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidDays')]
    public function testInvalidWindowRejected(array $day): void
    {
        $this->save(['preset' => 'workdays']);
        $this->save(['poll_interval_s' => '1800', 'days' => [1 => ['active' => '1', 'from' => '08:00', 'to' => '18:00'], 2 => $day]]);
        $this->assertOnlyErrors(1);
        // Nichts übernommen (weder Fenster noch Intervall)
        self::assertCount(5, $this->windows());
        self::assertSame([1, 420, 1140], $this->windows()[0]);
        self::assertSame(900, (int) $this->frameRow('Büro')['poll_interval_s']);
    }

    public function testWeekdayOutsideRangeIgnored(): void
    {
        $this->save(['days' => [0 => ['active' => '1', 'from' => '07:00', 'to' => '19:00'], 8 => ['active' => '1', 'from' => '07:00', 'to' => '19:00']]]);
        self::assertSame([], $this->windows());
    }

    public function testInvalidTimezoneRejected(): void
    {
        foreach (['Mars/Olympus', '', 'Europe/Berlin; DROP TABLE frames', 'UTC+1'] as $tz) {
            $this->save(['timezone' => $tz, 'poll_interval_s' => '1800']);
            $this->assertOnlyErrors(1);
            self::assertSame('Europe/Berlin', $this->frameRow('Büro')['timezone']);
            self::assertSame(900, (int) $this->frameRow('Büro')['poll_interval_s']);
        }
        $this->save(['timezone' => 'America/New_York']);
        $this->assertOnlyErrors(0);
        self::assertSame('America/New_York', $this->frameRow('Büro')['timezone']);
    }

    public function testPollIntervalRange(): void
    {
        foreach (['59', '86401', '0', '-900', 'abc', '900.5', ''] as $bad) {
            $this->save(['poll_interval_s' => $bad]);
            $this->assertOnlyErrors(1);
            self::assertSame(900, (int) $this->frameRow('Büro')['poll_interval_s']);
        }
        foreach (['60', '86400', '1800'] as $good) {
            $this->save(['poll_interval_s' => $good]);
            $this->assertOnlyErrors(0);
            self::assertSame((int) $good, (int) $this->frameRow('Büro')['poll_interval_s']);
        }
        self::assertSame('1800', $this->device($this->frame['key'])->header('X-Next-Wake-Seconds'));
    }

    public function testSwitchSettingsValidation(): void
    {
        $this->save(['switch_mode' => 'random']);
        $this->assertOnlyErrors(1);
        $this->save(['switch_interval_s' => '59']);
        $this->assertOnlyErrors(1);
        self::assertSame('interval', $this->frameRow('Büro')['switch_mode']);
        $this->save(['switch_mode' => 'manual', 'switch_interval_s' => '86400']);
        $this->assertOnlyErrors(0);
        self::assertSame('manual', $this->frameRow('Büro')['switch_mode']);
        self::assertSame(86400, (int) $this->frameRow('Büro')['switch_interval_s']);
    }

    public function testDevicePollUsesSchedule(): void
    {
        $this->save(['days' => self::workdays()]);

        // Di 10:00 Berlin (09:00 UTC) -> 900
        $r = $this->device($this->frame['key']);
        self::assertSame('900', $r->header('X-Next-Wake-Seconds'));
        self::assertSame('2026-11-10 09:15:00.000', $this->frameRow('Büro')['expected_next_at']);

        // Di 18:55 Berlin (17:55 UTC) -> bis Mi 07:00 Berlin (06:00 UTC) = 12 h 05 min
        $this->clock->set('2026-11-10T18:55:00+01:00');
        $r = $this->device($this->frame['key']);
        self::assertSame(204, $r->status);
        self::assertSame((string) (12 * 3600 + 5 * 60), $r->header('X-Next-Wake-Seconds'));
        self::assertSame('2026-11-11 06:00:00.000', $this->frameRow('Büro')['expected_next_at']);

        $body = $this->get('/')->body;
        self::assertStringContainsString('11.11.2026 07:00', $body);
        self::assertStringContainsString('in Ordnung', $body);

        // Fr 19:30 Berlin -> Mo 07:00 liegt > 24 h entfernt -> geklemmt auf 86 400
        $this->clock->set('2026-11-13T19:30:00+01:00');
        self::assertSame('86400', $this->device($this->frame['key'])->header('X-Next-Wake-Seconds'));
    }

    public function testScheduleUsesFrameTimezone(): void
    {
        $this->save(['days' => self::workdays(), 'timezone' => 'UTC']);
        // 18:55 UTC am Dienstag -> Mi 07:00 UTC = 12 h 05 min
        $this->clock->set('2026-11-10 18:55:00');
        self::assertSame((string) (12 * 3600 + 5 * 60), $this->device($this->frame['key'])->header('X-Next-Wake-Seconds'));
        // 17:55 UTC ist in UTC noch im Fenster
        $this->clock->set('2026-11-10 17:55:00');
        self::assertSame('900', $this->device($this->frame['key'])->header('X-Next-Wake-Seconds'));
    }

    public function testOverdueShownInOverview(): void
    {
        $this->device($this->frame['key']);
        // erwartet 09:15 UTC, Kulanz max(600, 2×900) = 1800 s -> ab 09:45 überfällig
        $this->clock->set('2026-11-10 09:45:00');
        self::assertStringContainsString('in Ordnung', $this->get('/')->body);
        $this->clock->set('2026-11-10 09:45:01');
        $body = $this->get('/')->body;
        self::assertStringContainsString('überfällig', $body);
        self::assertStringContainsString('(überfällig)', $this->get('/frames/' . $this->frame['public_id'])->body);
    }

    public function testDebugNowIgnoredWhenDebugOff(): void
    {
        $this->save(['days' => self::workdays()]);
        // Standard-App im Test: debug=false -> Header wird ignoriert (Di 10:00 Berlin -> 900)
        $r = $this->device($this->frame['key'], ['X-Debug-Now' => '2026-11-10T18:55:00+01:00']);
        self::assertSame('900', $r->header('X-Next-Wake-Seconds'));
        self::assertSame('2026-11-10 09:00:00.000', $this->frameRow('Büro')['last_seen_at']);

        // debug=true, aber stage=prod -> ebenfalls ignoriert
        $this->app = $this->makeApp(['stage' => 'prod', 'debug' => true]);
        $r = $this->device($this->frame['key'], ['X-Debug-Now' => '2026-11-10T18:55:00+01:00']);
        self::assertSame('900', $r->header('X-Next-Wake-Seconds'));
    }

    public function testDebugNowHonouredOnDebugStage(): void
    {
        $this->save(['days' => self::workdays()]);
        $this->app = $this->makeApp(['stage' => 'dev', 'debug' => true]);
        $r = $this->device($this->frame['key'], ['X-Debug-Now' => '2026-11-10T18:55:00+01:00']);
        self::assertSame((string) (12 * 3600 + 5 * 60), $r->header('X-Next-Wake-Seconds'));
        self::assertSame('2026-11-10 17:55:00.000', $this->frameRow('Büro')['last_seen_at']);

        // Relativer Override
        $r = $this->device($this->frame['key'], ['X-Debug-Now' => '+9 hours']);
        self::assertSame('2026-11-10 18:00:00.000', $this->frameRow('Büro')['last_seen_at']);
        // Unsinniger Wert -> echte (Test-)Uhr
        $this->device($this->frame['key'], ['X-Debug-Now' => 'gestern irgendwann']);
        self::assertSame('2026-11-10 09:00:00.000', $this->frameRow('Büro')['last_seen_at']);
        // Override verstellt die Uhr der App nicht dauerhaft
        self::assertSame('2026-11-10 09:00:00', $this->clock->now()->format('Y-m-d H:i:s'));
    }
}
