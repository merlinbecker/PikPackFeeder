<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

/** Spec 007 – Verlauf aller Meldungen. Start-Uhr: Di 10.11.2026 10:00 Berlin. */
final class ContactHistoryTest extends IntegrationTestCase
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

    /** @return list<array<string, mixed>> */
    private function contacts(): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM frame_contacts WHERE frame_id = ? ORDER BY at, id');
        $stmt->execute([(int) $this->frameRow('Büro')['id']]);
        return $stmt->fetchAll();
    }

    public function testEveryAuthenticatedPollIsLogged(): void
    {
        $r = $this->device($this->frame['key'], ['X-Battery-mV' => '3900', 'X-Firmware-Version' => '0.6.2-ppf.1']);
        self::assertSame(204, $r->status);
        $img = $this->uploadImage('landscape.jpg');
        $this->post('/frames/' . $this->frame['public_id'] . '/playlist', ['action' => 'add', 'image' => $img]);
        $this->clock->set('2026-11-10T10:15:00+01:00');
        $r = $this->device($this->frame['key'], ['X-Battery-mV' => '3895']);
        self::assertSame(200, $r->status);
        $this->clock->set('2026-11-10T10:30:00+01:00');
        $r = $this->device($this->frame['key'], ['If-None-Match' => (string) $r->header('ETag')]);
        self::assertSame(304, $r->status);

        $rows = $this->contacts();
        self::assertCount(3, $rows);
        self::assertSame([204, 200, 304], array_map(static fn (array $r): int => (int) $r['status'], $rows));
        self::assertSame(['3900', '3895', null], array_map(static fn (array $r): ?string => $r['battery_mv'] === null ? null : (string) $r['battery_mv'], $rows));
        self::assertSame('0.6.2-ppf.1', $rows[0]['firmware_version']);
        self::assertSame(900, (int) $rows[0]['wake_s']);
        self::assertSame('2026-11-10 09:00:00.000', $rows[0]['at']);
        // letzter bekannter Batteriewert bleibt am Rahmen erhalten
        self::assertSame(3895, (int) $this->frameRow('Büro')['battery_mv']);
    }

    public function testUnknownKeyIsNotLogged(): void
    {
        $this->device('ppk_' . str_repeat('A', 43));
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM frame_contacts'));
    }

    public function testOldEntriesArePruned(): void
    {
        $this->device($this->frame['key'], ['X-Battery-mV' => '4000']);
        $this->clock->set('2027-12-20T10:00:00+01:00');   // > 400 Tage später
        $this->device($this->frame['key'], ['X-Battery-mV' => '3800']);
        $rows = $this->contacts();
        self::assertCount(1, $rows);
        self::assertSame(3800, (int) $rows[0]['battery_mv']);
    }

    public function testFramePageShowsHistoryAndLowBatteryWarning(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->clock->set('2026-11-10T10:00:00+01:00');
            $this->clock->advance('+' . (15 * $i) . ' minutes');
            $this->device($this->frame['key'], ['X-Battery-mV' => (string) (3340 - $i * 10)]);
        }
        $body = $this->get('/frames/' . $this->frame['public_id'])->body;
        self::assertStringContainsString('class="batt-chart"', $body);
        self::assertStringContainsString('<polyline', $body);
        self::assertStringContainsString('4 Meldungen', $body);
        self::assertStringContainsString('noch zu wenig Daten', $body);
        self::assertStringContainsString('Akku bald leer (11 %)', $body);
        self::assertStringContainsString('bitte laden', $this->get('/')->body);

        $body30 = $this->app->handle(new \PicPakFeeder\Http\Request('GET', '/frames/' . $this->frame['public_id'], ['range' => '30']), $this->session)->body;
        self::assertStringContainsString('letzten 30 Tage', $body30);
    }

    public function testHistoryIsDeletedWithFrame(): void
    {
        $this->device($this->frame['key'], ['X-Battery-mV' => '4000']);
        $this->post('/frames/' . $this->frame['public_id'] . '/delete');
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM frame_contacts'));
    }
}
