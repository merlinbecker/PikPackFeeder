<?php
declare(strict_types=1);

namespace PicPakFeeder\Db;

use PicPakFeeder\Util\RandomId;

/** Alle Admin-Abfragen sind auf owner_id beschränkt (Mehrbenutzer-fähig, Constitution IV). */
final class FrameRepository
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /** @return array<string, mixed> neu angelegte Zeile */
    public function create(int $ownerId, string $name, string $keyHash, string $keyHint, \DateTimeImmutable $now): array
    {
        $publicId = RandomId::generate();
        $stmt = $this->pdo->prepare(
            'INSERT INTO frames (public_id, owner_id, name, key_hash, key_hint, key_created_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$publicId, $ownerId, $name, $keyHash, $keyHint, Database::ts($now), Database::ts($now)]);
        return $this->findByPublicId($ownerId, $publicId) ?? throw new \RuntimeException('Rahmen nicht angelegt');
    }

    /** @return list<array<string, mixed>> */
    public function listByOwner(int $ownerId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM frames WHERE owner_id = ? ORDER BY name');
        $stmt->execute([$ownerId]);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function findByPublicId(int $ownerId, string $publicId): ?array
    {
        if (!RandomId::isValid($publicId)) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM frames WHERE owner_id = ? AND public_id = ?');
        $stmt->execute([$ownerId, $publicId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM frames WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function findByKeyHash(string $keyHash): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM frames WHERE key_hash = ?');
        $stmt->execute([$keyHash]);
        $row = $stmt->fetch();
        // Zusätzlicher konstanter Vergleich (Lookup über Unique-Index)
        return ($row !== false && hash_equals((string) $row['key_hash'], $keyHash)) ? $row : null;
    }

    public function nameExists(int $ownerId, string $name, ?int $exceptId = null): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM frames WHERE owner_id = ? AND name = ?');
        $stmt->execute([$ownerId, $name]);
        $id = $stmt->fetchColumn();
        return $id !== false && (int) $id !== $exceptId;
    }

    public function rename(int $id, string $name): void
    {
        $this->pdo->prepare('UPDATE frames SET name = ? WHERE id = ?')->execute([$name, $id]);
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM frames WHERE id = ?')->execute([$id]);
    }

    public function setKey(int $id, string $keyHash, string $keyHint, \DateTimeImmutable $now): void
    {
        $this->pdo->prepare('UPDATE frames SET key_hash = ?, key_hint = ?, key_created_at = ? WHERE id = ?')
            ->execute([$keyHash, $keyHint, Database::ts($now), $id]);
    }

    public function revokeKey(int $id): void
    {
        $this->pdo->prepare('UPDATE frames SET key_hash = NULL, key_hint = NULL, key_created_at = NULL WHERE id = ?')
            ->execute([$id]);
    }

    public function recordContact(
        int $id,
        \DateTimeImmutable $now,
        string $ip,
        ?int $batteryMv,
        ?string $firmwareVersion,
        \DateTimeImmutable $expectedNext,
    ): void {
        $this->pdo->prepare(
            'UPDATE frames SET last_seen_at = ?, last_ip = ?, expected_next_at = ?,
                battery_mv = COALESCE(?, battery_mv), firmware_version = COALESCE(?, firmware_version)
             WHERE id = ?'
        )->execute([Database::ts($now), $ip, Database::ts($expectedNext), $batteryMv, $firmwareVersion, $id]);
    }

    public function updateSettings(int $id, int $pollIntervalS, string $switchMode, int $switchIntervalS, string $timezone): void
    {
        $this->pdo->prepare(
            'UPDATE frames SET poll_interval_s = ?, switch_mode = ?, switch_interval_s = ?, timezone = ? WHERE id = ?'
        )->execute([$pollIntervalS, $switchMode, $switchIntervalS, $timezone, $id]);
    }

    public function setCurrentEntry(int $id, ?int $entryId, \DateTimeImmutable $switchedAt): void
    {
        $this->pdo->prepare('UPDATE frames SET current_entry_id = ?, last_switch_at = ?, advance_requested = 0 WHERE id = ?')
            ->execute([$entryId, Database::ts($switchedAt), $id]);
    }

    public const int CONTACT_RETENTION_DAYS = 400;

    /** Spec 007: eine Meldung im Verlauf speichern und alte Einträge dieses Rahmens aufräumen. */
    public function logContact(int $id, \DateTimeImmutable $now, int $status, int $wakeS, ?int $batteryMv, ?string $firmware): void
    {
        $this->pdo->prepare(
            'INSERT INTO frame_contacts (frame_id, at, status, wake_s, battery_mv, firmware_version) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$id, Database::ts($now), $status, $wakeS, $batteryMv, $firmware]);
        $this->pdo->prepare('DELETE FROM frame_contacts WHERE frame_id = ? AND at < ?')
            ->execute([$id, Database::ts($now->modify('-' . self::CONTACT_RETENTION_DAYS . ' days'))]);
    }

    /** @return list<array{at: \DateTimeImmutable, status: int, wake_s: int, battery_mv: ?int}> aufsteigend nach Zeit */
    public function contactsSince(int $id, \DateTimeImmutable $since): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT at, status, wake_s, battery_mv FROM frame_contacts WHERE frame_id = ? AND at >= ? ORDER BY at, id'
        );
        $stmt->execute([$id, Database::ts($since)]);
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[] = [
                'at' => Database::parseTs((string) $r['at']),
                'status' => (int) $r['status'],
                'wake_s' => (int) $r['wake_s'],
                'battery_mv' => $r['battery_mv'] === null ? null : (int) $r['battery_mv'],
            ];
        }
        return $out;
    }

    public function setPausedUntil(int $id, ?\DateTimeImmutable $until): void
    {
        $this->pdo->prepare('UPDATE frames SET paused_until = ? WHERE id = ?')
            ->execute([$until === null ? null : Database::ts($until), $id]);
    }

    /** Spec 008: 'images' (Playlist) oder 'push' (nur Live-Bildplatz). */
    public function setMode(int $id, string $mode): void
    {
        if (!in_array($mode, ['images', 'push'], true)) {
            throw new \InvalidArgumentException("Unbekannter Modus: $mode");
        }
        $this->pdo->prepare('UPDATE frames SET mode = ? WHERE id = ?')->execute([$mode, $id]);
    }

    public function requestAdvance(int $id): void
    {
        $this->pdo->prepare('UPDATE frames SET advance_requested = 1 WHERE id = ?')->execute([$id]);
    }
}
