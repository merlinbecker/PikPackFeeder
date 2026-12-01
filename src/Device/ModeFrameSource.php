<?php
declare(strict_types=1);

namespace PicPakFeeder\Device;

use PicPakFeeder\Db\ImageRepository;
use PicPakFeeder\Image\ImageStore;

/**
 * Spec 008: Modus je Rahmen. 'images' → Playlist (unverändert), 'push' → ausschließlich der Live-Bildplatz
 * der Push-API (null = noch kein Upload → 204). Die Playlist wird im Modus 'push' weder gelesen noch weitergeschaltet.
 */
final class ModeFrameSource implements FrameSource
{
    public function __construct(
        private readonly FrameSource $playlist,
        private readonly ImageRepository $images,
        private readonly ImageStore $store,
    ) {
    }

    public function currentFrame(array $frame, \DateTimeImmutable $now, ?\DateTimeImmutable $nextWake = null): ?FrameData
    {
        if (($frame['mode'] ?? 'images') !== 'push') {
            return $this->playlist->currentFrame($frame, $now);
        }
        $live = $this->images->findLiveForFrame((int) $frame['id']);
        if ($live === null) {
            return null;
        }
        $publicId = (string) $live['public_id'];
        return new FrameData((string) $live['frame_sha256'], fn (): string => $this->store->readFrame($publicId));
    }
}
