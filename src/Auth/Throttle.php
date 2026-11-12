<?php
declare(strict_types=1);

namespace PicPakFeeder\Auth;

use PicPakFeeder\Db\Database;

/**
 * Drosselung pro IP: ab MAX_FAILURES Fehlversuchen innerhalb WINDOW_S gesperrt (FR-003).
 * Tabellen: login_attempts (Admin-Login) bzw. device_auth_failures (Geräte-API).
 */
final class Throttle
{
    public const MAX_FAILURES = 5;
    public const WINDOW_S = 900;

    private function __construct(private readonly \PDO $pdo, private readonly string $table)
    {
    }

    public static function login(\PDO $pdo): self
    {
        return new self($pdo, 'login_attempts');
    }

    public static function device(\PDO $pdo): self
    {
        return new self($pdo, 'device_auth_failures');
    }

    public function isBlocked(string $ip, \DateTimeImmutable $now): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$this->table} WHERE ip = ? AND at > ?");
        $stmt->execute([$ip, Database::ts($now->modify('-' . self::WINDOW_S . ' seconds'))]);
        return (int) $stmt->fetchColumn() >= self::MAX_FAILURES;
    }

    public function recordFailure(string $ip, \DateTimeImmutable $now): void
    {
        $this->pdo->prepare("INSERT INTO {$this->table} (ip, at) VALUES (?, ?)")->execute([$ip, Database::ts($now)]);
        // Opportunistisch aufräumen statt Cronjob (data-model.md)
        $this->pdo->prepare("DELETE FROM {$this->table} WHERE at < ?")
            ->execute([Database::ts($now->modify('-1 day'))]);
    }

    public function clear(string $ip): void
    {
        $this->pdo->prepare("DELETE FROM {$this->table} WHERE ip = ?")->execute([$ip]);
    }
}
