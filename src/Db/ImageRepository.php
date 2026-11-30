<?php
declare(strict_types=1);

namespace PicPakFeeder\Db;

use PicPakFeeder\Image\CropRect;
use PicPakFeeder\Util\RandomId;

final class ImageRepository
{
    /** Spalten für Listen (ohne die Kachel-BLOBs, die nur der Editor braucht). */
    private const LIST_COLUMNS = 'id, public_id, owner_id, title, original_mime, original_bytes, original_width,
        original_height, fit_mode, dither, crop_x, crop_y, crop_w, crop_h, frame_sha256, pipeline_version, edited, created_at,
        source, frame_id';

    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * @param array{title: string, mime: string, bytes: int, width: int, height: int, fit_mode: string,
     *              dither: string, frame_sha256: string, pipeline_version: int,
     *              tileset?: string|null, tilemap?: string|null, crop?: CropRect|null} $data
     * @return array<string, mixed>
     */
    public function create(int $ownerId, string $publicId, array $data, \DateTimeImmutable $now): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO images (public_id, owner_id, title, original_mime, original_bytes, original_width,
                original_height, fit_mode, dither, crop_x, crop_y, crop_w, crop_h, frame_sha256, pipeline_version,
                tileset, tilemap, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $crop = $data['crop'] ?? null;
        $stmt->execute([
            $publicId, $ownerId, mb_substr($data['title'], 0, 128), $data['mime'], $data['bytes'], $data['width'],
            $data['height'], $data['fit_mode'], $data['dither'], $crop?->x, $crop?->y, $crop?->w, $crop?->h,
            $data['frame_sha256'], $data['pipeline_version'], $data['tileset'] ?? null, $data['tilemap'] ?? null,
            Database::ts($now),
        ]);
        return $this->findByPublicId($ownerId, $publicId) ?? throw new \RuntimeException('Bild nicht angelegt');
    }

    /** Bildbibliothek: ohne die Live-Bildplätze der Push-API (Spec 008). @return list<array<string, mixed>> */
    public function listByOwner(int $ownerId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::LIST_COLUMNS . " FROM images WHERE owner_id = ? AND source = 'upload' ORDER BY created_at DESC, id DESC"
        );
        $stmt->execute([$ownerId]);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function findByPublicId(int $ownerId, string $publicId): ?array
    {
        if (!RandomId::isValid($publicId)) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM images WHERE owner_id = ? AND public_id = ?');
        $stmt->execute([$ownerId, $publicId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Neu konvertiert: Editor-Stand verworfen (edited=0). Ohne Kacheln (null) werden sie beim nächsten
     * Editor-Aufruf aus dem Frame erzeugt (lazy), damit tileset/tilemap nie vom Frame abweichen.
     * $crop = verwendeter Ausschnitt (null lässt die gespeicherten crop_* unverändert).
     */
    public function updateConversion(
        int $id,
        string $fitMode,
        string $dither,
        string $frameSha256,
        int $pipelineVersion,
        ?string $tileset = null,
        ?string $tilemap = null,
        ?CropRect $crop = null,
    ): void {
        $sql = 'UPDATE images SET fit_mode = ?, dither = ?, frame_sha256 = ?, pipeline_version = ?,
                tileset = ?, tilemap = ?, edited = 0';
        $params = [$fitMode, $dither, $frameSha256, $pipelineVersion, $tileset, $tilemap];
        if ($crop !== null) {
            $sql .= ', crop_x = ?, crop_y = ?, crop_w = ?, crop_h = ?';
            array_push($params, $crop->x, $crop->y, $crop->w, $crop->h);
        }
        $params[] = $id;
        $this->pdo->prepare($sql . ' WHERE id = ?')->execute($params);
    }

    /** Lazy erzeugten Kachelstand ablegen (Frame unverändert, edited bleibt). */
    public function storeTiles(int $id, string $tileset, string $tilemap): void
    {
        $this->pdo->prepare('UPDATE images SET tileset = ?, tilemap = ? WHERE id = ?')->execute([$tileset, $tilemap, $id]);
    }

    /** Im Editor gespeichert: neuer Kachelstand + neuer Frame-Hash, edited=1. */
    public function saveEdit(int $id, string $tileset, string $tilemap, string $frameSha256): void
    {
        $this->pdo->prepare(
            'UPDATE images SET tileset = ?, tilemap = ?, frame_sha256 = ?, edited = 1 WHERE id = ?'
        )->execute([$tileset, $tilemap, $frameSha256, $id]);
    }

    /**
     * Vollständige Kopie der Zeile (Original-Metadaten, Ausschnitt, Kachelstand, edited) unter neuer
     * public_id, ohne Playlist-Einträge. Die Dateien kopiert der Aufrufer (ImageStore::copy).
     * @param array<string, mixed> $source Zeile aus images
     * @return array<string, mixed>
     */
    public function duplicate(array $source, int $ownerId, string $newPublicId, string $title, \DateTimeImmutable $now): array
    {
        $this->pdo->prepare(
            'INSERT INTO images (public_id, owner_id, title, original_mime, original_bytes, original_width,
                original_height, fit_mode, dither, crop_x, crop_y, crop_w, crop_h, frame_sha256, pipeline_version,
                tileset, tilemap, edited, created_at)
             SELECT ?, ?, ?, original_mime, original_bytes, original_width, original_height, fit_mode, dither,
                crop_x, crop_y, crop_w, crop_h, frame_sha256, pipeline_version, tileset, tilemap, edited, ?
             FROM images WHERE id = ?'
        )->execute([$newPublicId, $ownerId, mb_substr($title, 0, 128), Database::ts($now), (int) $source['id']]);
        return $this->findByPublicId($ownerId, $newPublicId) ?? throw new \RuntimeException('Kopie nicht angelegt');
    }

    /** Spec 008: Live-Bildplatz eines Rahmens (source='push'). @return array<string, mixed>|null */
    public function findLiveForFrame(int $frameId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::LIST_COLUMNS . " FROM images WHERE frame_id = ? AND source = 'push'");
        $stmt->execute([$frameId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Spec 008: Live-Bildplatz anlegen (erster Push-Upload).
     * @param array{mime: string, bytes: int, width: int, height: int, dither: string, frame_sha256: string,
     *              pipeline_version: int, tileset: string, tilemap: string, crop: CropRect} $data
     */
    public function createLive(int $ownerId, int $frameId, string $publicId, array $data, \DateTimeImmutable $now): void
    {
        $crop = $data['crop'];
        $this->pdo->prepare(
            "INSERT INTO images (public_id, owner_id, source, frame_id, title, original_mime, original_bytes, original_width,
                original_height, fit_mode, dither, crop_x, crop_y, crop_w, crop_h, frame_sha256, pipeline_version,
                tileset, tilemap, created_at)
             VALUES (?, ?, 'push', ?, 'Live', ?, ?, ?, ?, 'crop', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $publicId, $ownerId, $frameId, $data['mime'], $data['bytes'], $data['width'], $data['height'],
            $data['dither'], $crop->x, $crop->y, $crop->w, $crop->h, $data['frame_sha256'], $data['pipeline_version'],
            $data['tileset'], $data['tilemap'], Database::ts($now),
        ]);
    }

    /**
     * Spec 008: Live-Bildplatz mit neuem Upload überschreiben (Editor-Stand verworfen).
     * @param array{mime: string, bytes: int, width: int, height: int, dither: string, frame_sha256: string,
     *              pipeline_version: int, tileset: string, tilemap: string, crop: CropRect} $data
     */
    public function replaceLive(int $id, array $data): void
    {
        $crop = $data['crop'];
        $this->pdo->prepare(
            "UPDATE images SET original_mime = ?, original_bytes = ?, original_width = ?, original_height = ?,
                fit_mode = 'crop', dither = ?, crop_x = ?, crop_y = ?, crop_w = ?, crop_h = ?, frame_sha256 = ?,
                pipeline_version = ?, tileset = ?, tilemap = ?, edited = 0
             WHERE id = ? AND source = 'push'"
        )->execute([
            $data['mime'], $data['bytes'], $data['width'], $data['height'], $data['dither'],
            $crop->x, $crop->y, $crop->w, $crop->h, $data['frame_sha256'], $data['pipeline_version'],
            $data['tileset'], $data['tilemap'], $id,
        ]);
    }

    public function rename(int $id, string $title): void
    {
        $this->pdo->prepare('UPDATE images SET title = ? WHERE id = ?')->execute([mb_substr($title, 0, 128), $id]);
    }

    public function delete(int $id): void
    {
        // playlist_entries per ON DELETE CASCADE, frames.current_entry_id per SET NULL
        $this->pdo->prepare('DELETE FROM images WHERE id = ?')->execute([$id]);
    }
}
