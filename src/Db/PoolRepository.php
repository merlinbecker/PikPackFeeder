<?php
declare(strict_types=1);

namespace PicPakFeeder\Db;

/** Globaler Kachel-Pool pro Eigentümer (data-model.md pool_tiles): max. 16 Plätze, jede Kachel einmal. */
final class PoolRepository
{
    public const MAX_SLOTS = 16;

    public function __construct(private readonly \PDO $pdo)
    {
    }

    /** @return list<array{slot: int, data: string}> nach Slot sortiert */
    public function listByOwner(int $ownerId): array
    {
        $stmt = $this->pdo->prepare('SELECT slot, data FROM pool_tiles WHERE owner_id = ? ORDER BY slot');
        $stmt->execute([$ownerId]);
        return array_map(
            static fn (array $r): array => ['slot' => (int) $r['slot'], 'data' => (string) $r['data']],
            $stmt->fetchAll()
        );
    }

    public function findSlot(int $ownerId, string $data): ?int
    {
        $stmt = $this->pdo->prepare('SELECT slot FROM pool_tiles WHERE owner_id = ? AND data = ?');
        $stmt->execute([$ownerId, $data]);
        $slot = $stmt->fetchColumn();
        return $slot === false ? null : (int) $slot;
    }

    /** Kachel in den ersten freien Platz legen. @return int|null Slot, null wenn der Pool voll ist */
    public function add(int $ownerId, string $data, \DateTimeImmutable $now): ?int
    {
        $stmt = $this->pdo->prepare('SELECT slot FROM pool_tiles WHERE owner_id = ?');
        $stmt->execute([$ownerId]);
        $used = array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
        $free = array_values(array_diff(range(1, self::MAX_SLOTS), $used));
        if ($free === []) {
            return null;
        }
        $this->pdo->prepare('INSERT INTO pool_tiles (owner_id, slot, data, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$ownerId, $free[0], $data, Database::ts($now)]);
        return $free[0];
    }

    public function delete(int $ownerId, int $slot): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM pool_tiles WHERE owner_id = ? AND slot = ?');
        $stmt->execute([$ownerId, $slot]);
        return $stmt->rowCount() > 0;
    }
}
