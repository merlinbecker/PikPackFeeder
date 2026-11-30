<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

/** Spec 008 – Modus je Rahmen: „Bilder“ (images, Playlist) und „Concierge“ (push, nur Live-Bildplatz). */
final class FrameModeTest extends IntegrationTestCase
{
    /** @var array{public_id: string, key: string} */
    private array $frame;
    private string $uploadKey;
    /** @var array<string, string> Name -> public_id */
    private array $img = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->autoRelogin = true;
        $this->loginAsAdmin();
        $this->img['A'] = $this->uploadImage('tiny.png');
        $this->img['B'] = $this->uploadImage('corners.png');
        $this->frame = $this->createFrame('Büro');
        foreach (['A', 'B'] as $n) {
            $this->post('/frames/' . $this->frame['public_id'] . '/playlist', ['action' => 'add', 'image' => $this->img[$n]]);
        }
        $this->uploadKey = $this->createUploadKey($this->frame['public_id']);
    }

    private function etag(string $name): string
    {
        return '"' . $this->imageRow($this->img[$name])['frame_sha256'] . '"';
    }

    private function setMode(string $mode): void
    {
        $r = $this->post('/frames/' . $this->frame['public_id'] . '/mode', ['mode' => $mode]);
        self::assertSame(303, $r->status);
        self::assertSame('/frames/' . $this->frame['public_id'] . '#concierge', $r->header('Location'));
    }

    private function pushAnchors(): string
    {
        $r = $this->push($this->uploadKey, $this->frame['public_id'], (string) file_get_contents(self::FIXTURES . '/push/anchors.png'));
        return '"' . self::json($r)['etag'] . '"';
    }

    public function testDefaultIsImagesModeWithUnchangedPlaylistBehaviour(): void
    {
        self::assertSame('images', $this->frameRow('Büro')['mode']);
        $this->pushAnchors(); // Upload im Modus „Bilder“ wird gespeichert, aber nicht gezeigt
        $r = $this->device($this->frame['key']);
        self::assertSame(200, $r->status);
        self::assertSame($this->etag('A'), $r->header('ETag'));
        $this->clock->advance('+61 minutes');
        self::assertSame($this->etag('B'), $this->device($this->frame['key'])->header('ETag'));
    }

    public function testPushModeWithoutUploadGives204AndIgnoresPlaylist(): void
    {
        $this->setMode('push');
        self::assertSame('push', $this->frameRow('Büro')['mode']);
        $r = $this->device($this->frame['key'], ['If-None-Match' => $this->etag('A')]);
        self::assertSame(204, $r->status);
        self::assertSame('', $r->body);
        self::assertSame('900', $r->header('X-Next-Wake-Seconds'));
        self::assertNull($this->frameRow('Büro')['current_entry_id'], 'Playlist wird im Modus push nicht weitergeschaltet');
    }

    public function testPushModeDeliversLiveFrameWithEtag(): void
    {
        $this->setMode('push');
        $etag = $this->pushAnchors();
        $r = $this->device($this->frame['key'], ['If-None-Match' => $this->etag('A')]);
        self::assertSame(200, $r->status);
        self::assertSame($etag, $r->header('ETag'));
        self::assertSame((string) file_get_contents(self::FIXTURES . '/golden/push-anchors.frame'), $r->body);

        // Stunden später: Playlist-Intervall spielt keine Rolle, weiter 304 auf das Live-Bild
        $this->clock->advance('+5 hours');
        $r = $this->device($this->frame['key'], ['If-None-Match' => $etag]);
        self::assertSame(304, $r->status);
        self::assertSame($etag, $r->header('ETag'));
        self::assertNull($this->frameRow('Büro')['current_entry_id']);
    }

    public function testSwitchingBackToImagesUsesPlaylistAgain(): void
    {
        $this->device($this->frame['key']); // A ist aktuell
        $this->setMode('push');
        $live = $this->pushAnchors();
        self::assertSame($live, $this->device($this->frame['key'])->header('ETag'));

        $this->setMode('images');
        $r = $this->device($this->frame['key'], ['If-None-Match' => $live]);
        self::assertSame(200, $r->status);
        self::assertContains($r->header('ETag'), [$this->etag('A'), $this->etag('B')]);
        // Live-Bild bleibt erhalten
        self::assertSame(1, $this->countRows("SELECT COUNT(*) FROM images WHERE source = 'push'"));
    }

    public function testScheduleAndPauseApplyInPushMode(): void
    {
        $this->setMode('push');
        $this->pushAnchors();
        $r = $this->post('/frames/' . $this->frame['public_id'] . '/pause', ['until' => '2026-11-14T18:00']);
        self::assertSame(303, $r->status);
        $r = $this->device($this->frame['key']);
        self::assertSame(200, $r->status);
        self::assertSame('86400', $r->header('X-Next-Wake-Seconds'));
    }

    public function testInvalidModeIsRejected(): void
    {
        $r = $this->post('/frames/' . $this->frame['public_id'] . '/mode', ['mode' => 'both']);
        self::assertSame(303, $r->status);
        self::assertSame(['error: Ungültiger Modus.'], $this->flashMessages());
        self::assertSame('images', $this->frameRow('Büro')['mode']);
    }

    public function testModeRequiresCsrf(): void
    {
        $r = $this->request('POST', '/frames/' . $this->frame['public_id'] . '/mode', ['mode' => 'push']);
        self::assertSame(403, $r->status);
        self::assertSame('images', $this->frameRow('Büro')['mode']);
    }

    public function testPagesShowMode(): void
    {
        $this->setMode('push');
        $this->pushAnchors();
        $live = (string) $this->pdo->query("SELECT public_id FROM images WHERE source = 'push'")->fetchColumn();
        $index = $this->get('/');
        self::assertStringContainsString('Concierge (Live-Bild)', $index->body);
        self::assertStringContainsString('/images/' . $live . '/preview.png', $index->body);
        $show = $this->get('/frames/' . $this->frame['public_id']);
        self::assertMatchesRegularExpression('/value="push" checked/', $show->body);
    }

    public function testDeletingFrameRemovesLiveSlotAndKeys(): void
    {
        $this->pushAnchors();
        $live = (string) $this->pdo->query("SELECT public_id FROM images WHERE source = 'push'")->fetchColumn();
        self::assertFileExists($this->storageDir . '/frames/' . $live . '.bin');

        $this->post('/frames/' . $this->frame['public_id'] . '/delete');
        self::assertSame(0, $this->countRows("SELECT COUNT(*) FROM images WHERE source = 'push'"));
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM frame_upload_keys'));
        self::assertFileDoesNotExist($this->storageDir . '/frames/' . $live . '.bin');
        self::assertFileDoesNotExist($this->storageDir . '/originals/' . $live);
        // Bibliotheksbilder bleiben
        self::assertSame(2, $this->countRows("SELECT COUNT(*) FROM images WHERE source = 'upload'"));
    }
}
