<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PicPakFeeder\Http\Response;

/** T057 – Auslieferung 200/304/204, ETag, Bildwechsel, Trennung der Rahmen (FR-016–FR-021, SC-002). */
final class DeviceDeliveryTest extends IntegrationTestCase
{
    /** @var array<string, string> Name -> public_id */
    private array $img = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->autoRelogin = true;
        $this->loginAsAdmin();
        // Drei Bilder mit unterschiedlicher Panel-Version (landscape/portrait ergeben beide zugeschnitten reines Blau)
        $this->img['A'] = $this->uploadImage('landscape.jpg');
        $this->img['B'] = $this->uploadImage('tiny.png');
        $this->img['C'] = $this->uploadImage('corners.png');
        self::assertCount(3, array_unique(array_map(fn (string $id) => $this->imageRow($id)['frame_sha256'], $this->img)));
    }

    /** @param list<string> $names */
    private function frameWith(string $frameName, array $names): array
    {
        $f = $this->createFrame($frameName);
        foreach ($names as $n) {
            $r = $this->post('/frames/' . $f['public_id'] . '/playlist', ['action' => 'add', 'image' => $this->img[$n]]);
            self::assertSame(303, $r->status);
        }
        return $f;
    }

    private function etag(string $name): string
    {
        return '"' . $this->imageRow($this->img[$name])['frame_sha256'] . '"';
    }

    private function assertDelivers(string $name, Response $r): void
    {
        self::assertSame(200, $r->status, 'erwartet 200 mit Bild ' . $name);
        self::assertSame($this->etag($name), $r->header('ETag'), "erwartet Bild $name");
        self::assertSame(
            (string) file_get_contents($this->storageDir . '/frames/' . $this->img[$name] . '.bin'),
            $r->body
        );
    }

    /** Welches Bild ist laut ETag aktuell (über 304/200)? */
    private function currentName(Response $r): string
    {
        $etag = $r->header('ETag');
        foreach (array_keys($this->img) as $n) {
            if ($this->etag($n) === $etag) {
                return $n;
            }
        }
        self::fail('Unbekannter ETag ' . var_export($etag, true) . ' (Status ' . $r->status . ')');
    }

    private function settings(string $frameId, string $mode, int $switchInterval = 3600): void
    {
        $r = $this->post('/frames/' . $frameId . '/settings', [
            'poll_interval_s' => '900',
            'switch_mode' => $mode,
            'switch_interval_s' => (string) $switchInterval,
            'timezone' => 'Europe/Berlin',
        ]);
        self::assertSame(303, $r->status);
        self::assertSame([], array_filter($this->flashMessages(), static fn (string $m): bool => str_starts_with($m, 'error')));
    }

    public function testDelivers30000BytesWithEtag(): void
    {
        $f = $this->frameWith('Büro', ['A', 'B']);
        $r = $this->device($f['key']);
        $this->assertDelivers('A', $r);
        self::assertSame(30000, strlen($r->body));
        self::assertSame('application/octet-stream', $r->header('Content-Type'));
        self::assertSame('30000', $r->header('Content-Length'));
        self::assertSame('900', $r->header('X-Next-Wake-Seconds'));
        self::assertSame('no-store', $r->header('Cache-Control'));
        self::assertMatchesRegularExpression('/^"[0-9a-f]{64}"$/', (string) $r->header('ETag'));
        self::assertSame('"' . hash('sha256', $r->body) . '"', $r->header('ETag'));
    }

    public function testMatchingIfNoneMatchGives304(): void
    {
        $f = $this->frameWith('Büro', ['A', 'B']);
        $etag = (string) $this->device($f['key'])->header('ETag');

        $this->clock->advance('+15 minutes');
        $r = $this->device($f['key'], ['If-None-Match' => $etag]);
        self::assertSame(304, $r->status);
        self::assertSame('', $r->body);
        self::assertSame($etag, $r->header('ETag'));
        self::assertSame('900', $r->header('X-Next-Wake-Seconds'));
        self::assertNull($r->header('Content-Length'));
        // Telemetrie auch bei 304 aktualisiert
        self::assertSame('2026-11-10 09:15:00.000', $this->frameRow('Büro')['last_seen_at']);

        // Fremder/alter ETag -> volles Bild
        $r = $this->device($f['key'], ['If-None-Match' => $this->etag('B')]);
        $this->assertDelivers('A', $r);
    }

    public function testEmptyPlaylistGives204(): void
    {
        $f = $this->createFrame('Leer');
        $r = $this->device($f['key'], ['If-None-Match' => $this->etag('A')]);
        self::assertSame(204, $r->status);
        self::assertSame('', $r->body);
        self::assertSame('900', $r->header('X-Next-Wake-Seconds'));
    }

    public function testFramesAreIsolated(): void
    {
        $buero = $this->frameWith('Büro', ['A', 'B']);
        $kueche = $this->frameWith('Küche', ['C']);

        $seenKueche = [];
        $seenBuero = [];
        for ($i = 0; $i < 8; $i++) {
            $seenKueche[] = $this->currentName($this->device($kueche['key']));
            $seenBuero[] = $this->currentName($this->device($buero['key']));
            $this->clock->advance('+61 minutes');
        }
        self::assertSame(['C'], array_values(array_unique($seenKueche)));
        self::assertSame(['A', 'B'], array_values(array_unique($seenBuero)));

        // Der Key von Küche liefert nie die Bilder von Büro, auch nicht auf ETag-Nachfrage
        $r = $this->device($kueche['key'], ['If-None-Match' => $this->etag('A')]);
        $this->assertDelivers('C', $r);
    }

    public function testSwitchesAfterIntervalAndWraps(): void
    {
        $f = $this->frameWith('Büro', ['A', 'B', 'C']);
        $r = $this->device($f['key']);
        $this->assertDelivers('A', $r);
        $etag = (string) $r->header('ETag');

        // Innerhalb der Stunde: kein erneuter Transfer
        foreach (['+15 minutes', '+15 minutes', '+15 minutes', '+14 minutes'] as $step) {
            $this->clock->advance($step);
            self::assertSame(304, $this->device($f['key'], ['If-None-Match' => $etag])->status);
        }

        // 61 Minuten nach dem ersten Abruf: B
        $this->clock->set('2026-11-10 10:01:00');
        $r = $this->device($f['key'], ['If-None-Match' => $etag]);
        $this->assertDelivers('B', $r);

        $this->clock->advance('+61 minutes');
        $this->assertDelivers('C', $this->device($f['key']));
        $this->clock->advance('+61 minutes');
        $this->assertDelivers('A', $this->device($f['key']));
    }

    public function testManualModeAdvancesOnlyOnRequest(): void
    {
        $f = $this->frameWith('Büro', ['A', 'B', 'C']);
        $this->settings($f['public_id'], 'manual');
        $etagA = (string) $this->device($f['key'])->header('ETag');
        self::assertSame($this->etag('A'), $etagA);

        $this->clock->advance('+5 hours');
        self::assertSame(304, $this->device($f['key'], ['If-None-Match' => $etagA])->status);
        $this->clock->advance('+2 days');
        self::assertSame(304, $this->device($f['key'], ['If-None-Match' => $etagA])->status);

        $r = $this->post('/frames/' . $f['public_id'] . '/advance');
        self::assertSame(303, $r->status);
        $this->clock->advance('+1 minute');
        $this->assertDelivers('B', $this->device($f['key'], ['If-None-Match' => $etagA]));

        // Nur ein Schritt pro Klick
        $this->clock->advance('+3 hours');
        self::assertSame(304, $this->device($f['key'], ['If-None-Match' => $this->etag('B')])->status);
    }

    public function testAdvanceAlsoWorksInIntervalMode(): void
    {
        $f = $this->frameWith('Büro', ['A', 'B']);
        $this->device($f['key']);
        $this->post('/frames/' . $f['public_id'] . '/advance');
        $this->clock->advance('+1 minute');
        $this->assertDelivers('B', $this->device($f['key']));
    }

    public function testDeletingCurrentImageMovesToNext(): void
    {
        $f = $this->frameWith('Büro', ['A', 'B', 'C']);
        $this->clock->advance('+1 minute');
        $this->device($f['key']);
        $this->clock->advance('+61 minutes');
        $this->assertDelivers('B', $this->device($f['key']));

        $this->post('/images/' . $this->img['B'] . '/delete');
        $this->clock->advance('+1 minute');
        $this->assertDelivers('C', $this->device($f['key'], ['If-None-Match' => '"x"']));

        // Aktuelles letztes Bild löschen -> wieder von vorn
        $this->post('/images/' . $this->img['C'] . '/delete');
        $this->clock->advance('+1 minute');
        $this->assertDelivers('A', $this->device($f['key']));

        // Letztes Bild löschen -> leere Playlist -> 204
        $this->post('/images/' . $this->img['A'] . '/delete');
        self::assertSame(204, $this->device($f['key'])->status);
    }

    public function testRemovingCurrentEntryFromPlaylistMovesToNext(): void
    {
        $f = $this->frameWith('Büro', ['A', 'B', 'C']);
        $this->device($f['key']);
        $entryA = $this->countRows(
            'SELECT pe.id FROM playlist_entries pe JOIN images i ON i.id = pe.image_id WHERE i.public_id = ?',
            [$this->img['A']]
        );
        $this->post('/frames/' . $f['public_id'] . '/playlist', ['action' => 'remove', 'entry' => (string) $entryA]);
        $this->assertDelivers('B', $this->device($f['key'], ['If-None-Match' => $this->etag('A')]));
    }

    public function testReorderingAppliesAtNextSwitch(): void
    {
        $f = $this->frameWith('Büro', ['A', 'B', 'C']);
        $this->device($f['key']);
        $entryC = $this->countRows(
            'SELECT pe.id FROM playlist_entries pe JOIN images i ON i.id = pe.image_id WHERE i.public_id = ?',
            [$this->img['C']]
        );
        $this->post('/frames/' . $f['public_id'] . '/playlist', ['action' => 'up', 'entry' => (string) $entryC]);
        $this->clock->advance('+61 minutes');
        $this->assertDelivers('C', $this->device($f['key']));
        $this->clock->advance('+61 minutes');
        $this->assertDelivers('B', $this->device($f['key']));
    }

    public function testReconvertedImageGetsNewEtag(): void
    {
        $f = $this->frameWith('Büro', ['A']);
        $old = (string) $this->device($f['key'])->header('ETag');
        // neuer Ausschnitt (Spec 005; Neu aufbereiten ändert nur noch das Dithering)
        $this->post('/images/' . $this->img['A'] . '/crop', ['crop_x' => '-400', 'crop_y' => '-225', 'crop_w' => '1600', 'crop_h' => '1200']);
        $r = $this->device($f['key'], ['If-None-Match' => $old]);
        self::assertSame(200, $r->status);
        self::assertNotSame($old, $r->header('ETag'));
        $this->assertDelivers('A', $r);
    }

    public function testInvalidKeyNeverGetsImageData(): void
    {
        $this->frameWith('Büro', ['A']);
        $r = $this->request('GET', '/api/device/v1/frame', [], [
            'Authorization' => 'Bearer ppk_' . str_repeat('Z', 43),
            'If-None-Match' => $this->etag('A'),
        ]);
        self::assertSame(401, $r->status);
        self::assertSame('{"error":"unauthorized"}', $r->body);
        self::assertNull($r->header('ETag'));
    }
}
