<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

/** Spec 006 – Rahmen pausieren („Pause bis …“). Start-Uhr: Di 10.11.2026 10:00 Berlin. */
final class FramePauseTest extends IntegrationTestCase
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

    private function pause(string $until): void
    {
        $this->session->remove('flash');
        $r = $this->post('/frames/' . $this->frame['public_id'] . '/pause', ['until' => $until]);
        self::assertSame(303, $r->status);
        self::assertSame('/frames/' . $this->frame['public_id'], $r->header('Location'));
    }

    private function errors(): int
    {
        return count(array_filter($this->flashMessages(), static fn (string $m): bool => str_starts_with($m, 'error')));
    }

    public function testPauseIsStoredInUtcAndDrivesWakeSeconds(): void
    {
        $this->pause('2026-11-15T18:00');   // So 18:00 Berlin = 17:00 UTC
        self::assertSame(0, $this->errors());
        self::assertSame('2026-11-15 17:00:00.000', $this->frameRow('Büro')['paused_until']);

        // Di 10:00 → Obergrenze 24 h
        $r = $this->device($this->frame['key']);
        self::assertSame('86400', $r->header('X-Next-Wake-Seconds'));
        self::assertSame('2026-11-11 09:00:00.000', $this->frameRow('Büro')['expected_next_at']);

        // Sa 20:00 → bis So 18:00 = 22 h
        $this->clock->set('2026-11-14T20:00:00+01:00');
        self::assertSame((string) (22 * 3600), $this->device($this->frame['key'])->header('X-Next-Wake-Seconds'));

        // So 18:00 → Pause vorbei, wieder normal
        $this->clock->set('2026-11-15T18:00:00+01:00');
        self::assertSame('900', $this->device($this->frame['key'])->header('X-Next-Wake-Seconds'));
    }

    public function testNoImageSwitchWhilePaused(): void
    {
        $a = $this->uploadImage('landscape.jpg');
        $b = $this->uploadImage('corners.png');   // anderer Frame-Inhalt als landscape.jpg
        foreach ([$a, $b] as $img) {
            $this->post('/frames/' . $this->frame['public_id'] . '/playlist', ['action' => 'add', 'image' => $img]);
        }
        self::assertSame(2, $this->countRows('SELECT COUNT(*) FROM playlist_entries'), implode(' | ', $this->flashMessages()));
        $first = $this->device($this->frame['key']);
        self::assertSame(200, $first->status);
        $etag = (string) $first->header('ETag');

        $this->pause('2026-11-15T18:00');
        $this->post('/frames/' . $this->frame['public_id'] . '/advance');

        // 2 Tage später: Intervall (1 h) längst fällig, „Nächstes Bild“ angefordert – trotzdem kein Wechsel
        $this->clock->set('2026-11-12T10:00:00+01:00');
        $r = $this->device($this->frame['key'], ['If-None-Match' => $etag]);
        self::assertSame(304, $r->status);

        // nach der Pause wird gewechselt
        $this->clock->set('2026-11-15T18:00:00+01:00');
        $r = $this->device($this->frame['key'], ['If-None-Match' => $etag]);
        self::assertSame(200, $r->status);
        self::assertNotSame($etag, $r->header('ETag'));
    }

    public function testValidation(): void
    {
        foreach (['', 'morgen', '2026-11-10T09:00', '2026-11-10T10:00', '2027-02-01T10:00', '2026-13-01T10:00', '2026-11-31T10:00'] as $bad) {
            $this->pause($bad);
            self::assertSame(1, $this->errors(), "erwartet Fehler für '$bad'");
            self::assertNull($this->frameRow('Büro')['paused_until']);
        }
        $this->pause('2026-11-10T10:01');
        self::assertSame(0, $this->errors());
        self::assertNotNull($this->frameRow('Büro')['paused_until']);
    }

    public function testClearPause(): void
    {
        $this->pause('2026-11-15T18:00');
        $body = $this->get('/frames/' . $this->frame['public_id'])->body;
        self::assertStringContainsString('Pausiert bis 15.11.2026 18:00', $body);
        self::assertStringContainsString('bis 15.11.2026 18:00', $this->get('/')->body);

        $r = $this->post('/frames/' . $this->frame['public_id'] . '/pause/clear');
        self::assertSame(303, $r->status);
        self::assertNull($this->frameRow('Büro')['paused_until']);
        self::assertSame('900', $this->device($this->frame['key'])->header('X-Next-Wake-Seconds'));
        self::assertStringContainsString('name="until"', $this->get('/frames/' . $this->frame['public_id'])->body);
    }

    public function testPauseRequiresCsrfAndOwnFrame(): void
    {
        $r = $this->request('POST', '/frames/' . $this->frame['public_id'] . '/pause', ['until' => '2026-11-15T18:00']);
        self::assertSame(403, $r->status);
        self::assertNull($this->frameRow('Büro')['paused_until']);
        $r = $this->post('/frames/AAAAAAAAAAAAAAAAAAAAAA/pause', ['until' => '2026-11-15T18:00']);
        self::assertSame(404, $r->status);
    }
}
