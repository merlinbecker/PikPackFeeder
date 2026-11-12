<?php
declare(strict_types=1);

namespace PicPakFeeder\Admin;

use PicPakFeeder\Db\ImageRepository;
use PicPakFeeder\Image\ImageStore;
use PicPakFeeder\Log;
use PicPakFeeder\Util\RandomId;

/** Bild duplizieren (spec 005 FR-013): neue Zeile + physisch kopierte Dateien, keine Playlist-Einträge. */
final class ImageCopy
{
    public const SUFFIX = ' (Kopie)';

    /**
     * @param array<string, mixed> $image Zeile aus images (eigenes Bild)
     * @return array<string, mixed> Zeile der Kopie
     */
    public static function create(
        ImageRepository $images,
        ImageStore $store,
        array $image,
        int $ownerId,
        \DateTimeImmutable $now,
    ): array {
        $publicId = RandomId::generate();
        $store->copy((string) $image['public_id'], $publicId);
        try {
            $copy = $images->duplicate($image, $ownerId, $publicId, $image['title'] . self::SUFFIX, $now);
        } catch (\Throwable $e) {
            $store->delete($publicId);
            throw $e;
        }
        Log::info('image duplicated', ['image' => $image['public_id'], 'copy' => $publicId]);
        return $copy;
    }
}
