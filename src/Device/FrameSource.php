<?php
declare(strict_types=1);

namespace PicPakFeeder\Device;

/** Liefert das aktuell für einen Rahmen bestimmte Bild (implementiert vom PlaylistService, US3). */
interface FrameSource
{
    /**
     * @param array<string, mixed> $frame Zeile aus frames
     * @param \DateTimeImmutable|null $nextWake nächste Weckzeit des Rahmens (Spec 014, für die externe Quelle)
     */
    public function currentFrame(array $frame, \DateTimeImmutable $now, ?\DateTimeImmutable $nextWake = null): ?FrameData;
}
