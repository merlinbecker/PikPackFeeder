<?php
declare(strict_types=1);

namespace PicPakFeeder\Db;

/**
 * Upload-Schlüssel der Push-API (Spec 008, Tabelle frame_upload_keys). Pro Rahmen höchstens ein aktiver
 * Schlüssel: create() widerruft vorher alle bisherigen des Rahmens.
 */
final class UploadKeyRepository
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    public function create(int $frameId, string $keyHash, string $keyHint, \DateTimeImmutable $now): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->revokeAll($frameId);
            $this->pdo->prepare(
                'INSERT INTO frame_upload_keys (frame_id, key_hash, key_hint, created_at) VALUES (?, ?, ?, ?)'
            )->execute([$frameId, $keyHash, $keyHint, Database::ts($now)]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function revokeAll(int $frameId): void
    {
        $this->pdo->prepare('UPDATE frame_upload_keys SET revoked = 1 WHERE frame_id = ? AND revoked = 0')
            ->execute([$frameId]);
    }

    /**
     * Aktiver Schlüssel mit Rahmen-Daten (frame_public_id, owner_id, expected_next_at).
     * @return array<string, mixed>|null
     */
    public function findActiveByHash(string $keyHash): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT k.id, k.frame_id, k.key_hash, k.last_used_at, f.public_id AS frame_public_id, f.owner_id,
                    f.expected_next_at
             FROM frame_upload_keys k JOIN frames f ON f.id = k.frame_id
             WHERE k.key_hash = ? AND k.revoked = 0'
        );
        $stmt->execute([$keyHash]);
        $row = $stmt->fetch();
        // Zusätzlicher konstanter Vergleich (Lookup über Unique-Index)
        return ($row !== false && hash_equals((string) $row['key_hash'], $keyHash)) ? $row : null;
    }

    /** @return array<string, mixed>|null aktiver Schlüssel des Rahmens (ohne Hash) */
    public function activeForFrame(int $frameId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, key_hint, created_at, last_used_at FROM frame_upload_keys WHERE frame_id = ? AND revoked = 0
             ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$frameId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function markUsed(int $id, \DateTimeImmutable $now): void
    {
        $this->pdo->prepare('UPDATE frame_upload_keys SET last_used_at = ? WHERE id = ?')->execute([Database::ts($now), $id]);
    }
}
