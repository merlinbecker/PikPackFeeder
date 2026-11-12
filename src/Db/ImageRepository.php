<?php
declare(strict_types=1);

namespace PicPakFeeder\Db;

use PicPakFeeder\Util\RandomId;

final class ImageRepository
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * @param array{title: string, mime: string, bytes: int, width: int, height: int, fit_mode: string,
     *              dither: string, frame_sha256: string, pipeline_version: int} $data
     * @return array<string, mixed>
     */
    public function create(int $ownerId, string $publicId, array $data, \DateTimeImmutable $now): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO images (public_id, owner_id, title, original_mime, original_bytes, original_width,
                original_height, fit_mode, dither, frame_sha256, pipeline_version, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $publicId, $ownerId, mb_substr($data['title'], 0, 128), $data['mime'], $data['bytes'], $data['width'],
            $data['height'], $data['fit_mode'], $data['dither'], $data['frame_sha256'], $data['pipeline_version'],
            Database::ts($now),
        ]);
        return $this->findByPublicId($ownerId, $publicId) ?? throw new \RuntimeException('Bild nicht angelegt');
    }

    /** @return list<array<string, mixed>> */
    public function listByOwner(int $ownerId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM images WHERE owner_id = ? ORDER BY created_at DESC, id DESC');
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

    public function updateConversion(int $id, string $fitMode, string $dither, string $frameSha256, int $pipelineVersion): void
    {
        $this->pdo->prepare(
            'UPDATE images SET fit_mode = ?, dither = ?, frame_sha256 = ?, pipeline_version = ? WHERE id = ?'
        )->execute([$fitMode, $dither, $frameSha256, $pipelineVersion, $id]);
    }

    public function delete(int $id): void
    {
        // playlist_entries per ON DELETE CASCADE, frames.current_entry_id per SET NULL
        $this->pdo->prepare('DELETE FROM images WHERE id = ?')->execute([$id]);
    }
}
