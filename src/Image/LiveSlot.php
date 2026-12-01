<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

use PicPakFeeder\Db\ImageRepository;
use PicPakFeeder\Util\RandomId;

/**
 * Bildplatz „Live“ eines Rahmens (Spec 008) anlegen bzw. überschreiben. Genutzt von der Push-API (Spec 008) und der
 * externen Quelle (Spec 014); beide schreiben in denselben Platz, der neuere Stand gewinnt.
 */
final class LiveSlot
{
    public function __construct(
        private readonly ImageRepository $images,
        private readonly ImageStore $store,
    ) {
    }

    /**
     * Prüfung wie bei der Push-API: Signatur PNG/JPEG, plausible Maße, Dekodieren, genau 400×300 nach EXIF-Drehung.
     * null = kein gültiges Bild.
     */
    public static function convert(string $bytes, string $dither = 'none'): ?ConversionResult
    {
        if ($bytes === '' || PushConverter::detectMime($bytes) === null || !PushConverter::plausibleSize($bytes)) {
            return null;
        }
        try {
            return PushConverter::convert($bytes, $dither);
        } catch (InvalidImage) {
            return null;
        }
    }

    /** Dateien unter derselben public_id, atomar ersetzt. */
    public function store(int $ownerId, int $frameId, string $bytes, ConversionResult $result, string $dither, \DateTimeImmutable $now): void
    {
        $tiles = TileStore::fromFrame($result->frame);
        $data = [
            'mime' => $result->mime,
            'bytes' => strlen($bytes),
            'width' => $result->width,
            'height' => $result->height,
            'dither' => $dither,
            'frame_sha256' => $result->frameSha256,
            'pipeline_version' => ImageConverter::PIPELINE_VERSION,
            'tileset' => $tiles->tilesetBlob(),
            'tilemap' => $tiles->tilemapBlob(),
            'crop' => $result->crop,
        ];
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $live = $this->images->findLiveForFrame($frameId);
            $publicId = $live === null ? RandomId::generate() : (string) $live['public_id'];
            $this->writeFiles($publicId, $bytes, $result);
            if ($live !== null) {
                $this->images->replaceLive((int) $live['id'], $data);
                return;
            }
            try {
                $this->images->createLive($ownerId, $frameId, $publicId, $data, $now);
                return;
            } catch (\PDOException $e) {
                // Gleichzeitiger erster Upload: der andere war schneller → dessen Bildplatz überschreiben
                $this->store->delete($publicId);
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
            }
        }
        throw new \RuntimeException('Live-Bildplatz konnte nicht gespeichert werden');
    }

    private function writeFiles(string $publicId, string $bytes, ConversionResult $result): void
    {
        $this->store->saveOriginal($publicId, $bytes);
        $this->store->saveFrame($publicId, $result->frame);
        $this->store->savePreview($publicId, $result->previewPng);
    }
}
