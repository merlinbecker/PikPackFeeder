<?php
declare(strict_types=1);

namespace PicPakFeeder\Playlist;

use PicPakFeeder\Db\Database;
use PicPakFeeder\Db\FrameRepository;
use PicPakFeeder\Db\PlaylistRepository;
use PicPakFeeder\Device\FrameData;
use PicPakFeeder\Device\FrameSource;
use PicPakFeeder\Image\ImageStore;

/**
 * Bestimmt das aktuelle Bild eines Rahmens und rückt bei fälligem Wechsel vor (FR-017, FR-018).
 * Wird beim Abruf des Rahmens ausgewertet – kein Hintergrundprozess nötig (research.md R9).
 */
final class PlaylistService implements FrameSource
{
    public function __construct(
        private readonly FrameRepository $frames,
        private readonly PlaylistRepository $playlists,
        private readonly ImageStore $store,
    ) {
    }

    public function currentFrame(array $frame, \DateTimeImmutable $now, ?\DateTimeImmutable $nextWake = null): ?FrameData
    {
        $entry = $this->currentEntry($frame, $now);
        if ($entry === null) {
            return null;
        }
        $imageId = (string) $entry['image_public_id'];
        return new FrameData((string) $entry['frame_sha256'], fn (): string => $this->store->readFrame($imageId));
    }

    /**
     * @param array<string, mixed> $frame
     * @return array<string, mixed>|null der (ggf. neu gewählte) aktuelle Playlist-Eintrag
     */
    public function currentEntry(array $frame, \DateTimeImmutable $now): ?array
    {
        $frameId = (int) $frame['id'];
        $entries = $this->playlists->entriesFor($frameId);
        if ($entries === []) {
            return null;
        }

        $index = null;
        foreach ($entries as $i => $entry) {
            if ((int) $entry['id'] === (int) ($frame['current_entry_id'] ?? 0)) {
                $index = $i;
                break;
            }
        }

        if ($index === null) {
            // Noch nie gezeigt oder aktueller Eintrag entfernt -> erstes Bild
            $this->frames->setCurrentEntry($frameId, (int) $entries[0]['id'], $now);
            return $entries[0];
        }

        // Spec 006: während einer Pause kein Wechsel (Intervall und „Nächstes Bild“ warten)
        $pausedUntil = Database::parseTs($frame['paused_until'] ?? null);
        if ($pausedUntil !== null && $pausedUntil > $now) {
            return $entries[$index];
        }

        $lastSwitch = Database::parseTs($frame['last_switch_at'] ?? null);
        $due = (bool) $frame['advance_requested']
            || ($frame['switch_mode'] === 'interval'
                && ($lastSwitch === null
                    || $now->getTimestamp() - $lastSwitch->getTimestamp() >= (int) $frame['switch_interval_s']));

        if (!$due) {
            return $entries[$index];
        }

        $next = $entries[($index + 1) % count($entries)];
        $this->frames->setCurrentEntry($frameId, (int) $next['id'], $now);
        return $next;
    }

    /**
     * Vor dem Entfernen eines Eintrags: Ist er bei seinem Rahmen gerade aktuell, auf den nächsten
     * gültigen Eintrag umstellen (Edge Case „Bild wird gelöscht, während es aktuell ist").
     */
    public function beforeEntryRemoval(int $frameId, int $entryId, \DateTimeImmutable $now): void
    {
        $frame = $this->frames->findById($frameId);
        if ($frame === null || (int) ($frame['current_entry_id'] ?? 0) !== $entryId) {
            return;
        }
        $entries = $this->playlists->entriesFor($frameId);
        $ids = array_map(static fn (array $e): int => (int) $e['id'], $entries);
        $index = array_search($entryId, $ids, true);
        $remaining = count($ids) - 1;
        if ($index === false || $remaining === 0) {
            $this->frames->setCurrentEntry($frameId, null, $now);
            return;
        }
        $next = $ids[($index + 1) % count($ids)];
        $this->frames->setCurrentEntry($frameId, $next, $now);
    }
}
