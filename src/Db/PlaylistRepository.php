<?php
declare(strict_types=1);

namespace PicPakFeeder\Db;

final class PlaylistRepository
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> Einträge mit Bilddaten (image_public_id, title, frame_sha256), nach Position */
    public function entriesFor(int $frameId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT pe.id, pe.frame_id, pe.image_id, pe.position,
                    i.public_id AS image_public_id, i.title, i.frame_sha256
             FROM playlist_entries pe JOIN images i ON i.id = pe.image_id
             WHERE pe.frame_id = ? ORDER BY pe.position, pe.id'
        );
        $stmt->execute([$frameId]);
        return $stmt->fetchAll();
    }

    /** @return list<array{id: int|string, frame_id: int|string}> */
    public function entriesForImage(int $imageId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, frame_id FROM playlist_entries WHERE image_id = ?');
        $stmt->execute([$imageId]);
        return $stmt->fetchAll();
    }

    /** Fügt ein Bild ans Ende an. false, wenn es schon in der Playlist ist oder Eigentümer abweichen. */
    public function add(int $frameId, int $imageId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT (SELECT owner_id FROM frames WHERE id = ?) = (SELECT owner_id FROM images WHERE id = ?)'
        );
        $stmt->execute([$frameId, $imageId]);
        if ((int) $stmt->fetchColumn() !== 1) {
            return false;
        }
        try {
            $this->pdo->prepare(
                'INSERT INTO playlist_entries (frame_id, image_id, position)
                 SELECT ?, ?, COALESCE(MAX(position) + 1, 0) FROM playlist_entries WHERE frame_id = ?'
            )->execute([$frameId, $imageId, $frameId]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                return false; // UNIQUE(frame_id, image_id)
            }
            throw $e;
        }
        return true;
    }

    public function remove(int $frameId, int $entryId): void
    {
        $this->pdo->prepare('DELETE FROM playlist_entries WHERE frame_id = ? AND id = ?')->execute([$frameId, $entryId]);
        $this->renumber($frameId);
    }

    /** Verschiebt einen Eintrag um $delta Positionen (-1 = hoch, +1 = runter). */
    public function move(int $frameId, int $entryId, int $delta): void
    {
        $ids = array_map(static fn (array $e): int => (int) $e['id'], $this->entriesFor($frameId));
        $index = array_search($entryId, $ids, true);
        if ($index === false) {
            return;
        }
        $target = $index + $delta;
        if ($target < 0 || $target >= count($ids)) {
            return;
        }
        [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];
        $this->writeOrder($frameId, $ids);
    }

    public function renumber(int $frameId): void
    {
        $this->writeOrder($frameId, array_map(static fn (array $e): int => (int) $e['id'], $this->entriesFor($frameId)));
    }

    /** @param list<int> $ids */
    private function writeOrder(int $frameId, array $ids): void
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('UPDATE playlist_entries SET position = ? WHERE frame_id = ? AND id = ?');
            foreach ($ids as $pos => $id) {
                $stmt->execute([$pos, $frameId, $id]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Positionen aller Playlists, die ein Bild enthielten, nach dem Löschen neu durchnummerieren. */
    public function renumberAll(): void
    {
        $ids = $this->pdo->query('SELECT DISTINCT frame_id FROM playlist_entries')->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($ids as $frameId) {
            $this->renumber((int) $frameId);
        }
    }
}
