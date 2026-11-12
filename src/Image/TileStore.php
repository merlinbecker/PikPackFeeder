<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

use PicPakFeeder\Db\ImageRepository;
use PicPakFeeder\Log;

/**
 * Kachelstand eines Bildes laden/speichern (research.md E2/E5). Speichern erzeugt Panel-Frame,
 * Vorschau und frame_sha256 neu – die Geräte-API bleibt unverändert und liefert den neuen ETag.
 */
final class TileStore
{
    public function __construct(
        private readonly ImageRepository $images,
        private readonly ImageStore $store,
    ) {
    }

    /** Kanonischer Kachelstand eines Frames (Upload, Neu aufbereiten, lazy). */
    public static function fromFrame(string $frame): TileSet
    {
        return TileSet::fromCodes(FramePacker::unpack($frame));
    }

    /**
     * Gespeicherten Stand liefern; fehlt er (alte Bilder, nach bin/reconvert.php) oder ist er
     * unlesbar, wird er aus frames/<id>.bin erzeugt und abgelegt.
     * @param array<string, mixed> $image Zeile aus images
     */
    public function load(array $image): TileSet
    {
        if (is_string($image['tileset'] ?? null) && is_string($image['tilemap'] ?? null)) {
            try {
                return TileSet::fromBlobs($image['tileset'], $image['tilemap']);
            } catch (InvalidTileData $e) {
                Log::error('stored tiles invalid, regenerating', ['image' => $image['public_id'], 'reason' => $e->reason]);
            }
        }
        $set = self::fromFrame($this->store->readFrame((string) $image['public_id']));
        $this->images->storeTiles((int) $image['id'], $set->tilesetBlob(), $set->tilemapBlob());
        return $set;
    }

    /**
     * Stand aus dem Editor übernehmen: normalisieren, Frame + Vorschau schreiben, edited=1.
     * @param array<string, mixed> $image
     * @return array{tiles: TileSet, sha256: string}
     */
    public function save(array $image, TileSet $set): array
    {
        $codes = $set->compose();
        $normalized = TileSet::fromCodes($codes);
        $frame = FramePacker::pack($codes);
        $sha = hash('sha256', $frame);
        $publicId = (string) $image['public_id'];
        $this->store->saveFrame($publicId, $frame);
        $this->store->savePreview($publicId, PreviewRenderer::render($codes));
        $this->images->saveEdit((int) $image['id'], $normalized->tilesetBlob(), $normalized->tilemapBlob(), $sha);
        Log::info('image edited', ['image' => $publicId, 'tiles' => count($normalized->tiles)]);
        return ['tiles' => $normalized, 'sha256' => $sha];
    }
}
