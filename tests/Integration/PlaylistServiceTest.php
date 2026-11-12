<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PicPakFeeder\Db\FrameRepository;
use PicPakFeeder\Db\PlaylistRepository;
use PicPakFeeder\Playlist\PlaylistService;

/**
 * T056 – PlaylistService direkt (ohne HTTP). Liegt unter Integration, weil der Service auf den
 * Repositories (PDO) arbeitet und hier gegen test_db läuft.
 */
final class PlaylistServiceTest extends IntegrationTestCase
{
    private FrameRepository $frames;
    private PlaylistRepository $playlists;
    private PlaylistService $service;
    private int $frameId;
    /** @var array<string, int> Name -> entry_id */
    private array $entries = [];

    protected function setUp(): void
    {
        parent::setUp();
        $owner = $this->createAdmin();
        $this->frames = new FrameRepository($this->pdo);
        $this->playlists = new PlaylistRepository($this->pdo);
        $this->service = new PlaylistService($this->frames, $this->playlists, $this->store);
        $this->frameId = (int) $this->frames->create($owner, 'Büro', str_repeat('a', 64), 'ppk_test', $this->clock->now())['id'];

        foreach (['A', 'B', 'C'] as $i => $name) {
            $this->pdo->prepare(
                "INSERT INTO images (public_id, owner_id, title, original_mime, original_bytes, original_width,
                    original_height, frame_sha256, pipeline_version, created_at)
                 VALUES (?, ?, ?, 'image/png', 1, 1, 1, ?, 1, NOW(3))"
            )->execute([str_pad($name, 22, 'x'), $owner, $name, str_repeat((string) $i, 64)]);
            self::assertTrue($this->playlists->add($this->frameId, (int) $this->pdo->lastInsertId()));
        }
        foreach ($this->playlists->entriesFor($this->frameId) as $e) {
            $this->entries[(string) $e['title']] = (int) $e['id'];
        }
    }

    private function current(): ?string
    {
        $frame = $this->frames->findById($this->frameId);
        self::assertNotNull($frame);
        $entry = $this->service->currentEntry($frame, $this->clock->now());
        return $entry === null ? null : (string) $entry['title'];
    }

    public function testIntervalRotationAndWrap(): void
    {
        self::assertSame('A', $this->current());
        $this->clock->advance('+30 minutes');
        self::assertSame('A', $this->current());
        $this->clock->advance('+29 minutes');
        self::assertSame('A', $this->current());
        $this->clock->advance('+1 minute');
        self::assertSame('B', $this->current(), 'nach genau 3600 s fällig');
        $this->clock->advance('+59 minutes');
        self::assertSame('B', $this->current());
        $this->clock->advance('+1 minute');
        self::assertSame('C', $this->current());
        $this->clock->advance('+1 hour');
        self::assertSame('A', $this->current());
    }

    public function testOnlyOneStepEvenAfterLongAbsence(): void
    {
        self::assertSame('A', $this->current());
        $this->clock->advance('+10 hours');
        self::assertSame('B', $this->current());
        self::assertSame('B', $this->current());
    }

    public function testManualModeOnlyOnRequest(): void
    {
        $this->frames->updateSettings($this->frameId, 900, 'manual', 3600, 'Europe/Berlin');
        self::assertSame('A', $this->current());
        $this->clock->advance('+3 days');
        self::assertSame('A', $this->current());
        $this->frames->requestAdvance($this->frameId);
        self::assertSame('B', $this->current());
        self::assertSame('B', $this->current(), 'advance_requested wird zurückgesetzt');
        self::assertSame(0, (int) $this->frames->findById($this->frameId)['advance_requested']);
    }

    public function testRemovedCurrentEntryMovesToNextValid(): void
    {
        self::assertSame('A', $this->current());
        $this->service->beforeEntryRemoval($this->frameId, $this->entries['A'], $this->clock->now());
        $this->playlists->remove($this->frameId, $this->entries['A']);
        self::assertSame('B', $this->current());

        // Letzten Eintrag als aktuellen entfernen -> wieder vorn
        $this->clock->advance('+1 hour');
        self::assertSame('C', $this->current());
        $this->service->beforeEntryRemoval($this->frameId, $this->entries['C'], $this->clock->now());
        $this->playlists->remove($this->frameId, $this->entries['C']);
        self::assertSame('B', $this->current());
    }

    public function testDanglingCurrentEntryFallsBackToFirst(): void
    {
        $this->current();
        $this->clock->advance('+1 hour');
        self::assertSame('B', $this->current());
        // ohne beforeEntryRemoval: FK setzt current_entry_id auf NULL
        $this->playlists->remove($this->frameId, $this->entries['B']);
        self::assertNull($this->frames->findById($this->frameId)['current_entry_id']);
        self::assertSame('A', $this->current());
    }

    public function testEmptyPlaylistHasNoImage(): void
    {
        foreach ($this->entries as $id) {
            $this->playlists->remove($this->frameId, $id);
        }
        self::assertNull($this->current());
        self::assertNull($this->service->currentFrame($this->frames->findById($this->frameId) ?? [], $this->clock->now()));
    }
}
