<?php
declare(strict_types=1);

namespace PicPakFeeder\Auth;

use PicPakFeeder\Db\Database;

/**
 * Drosselung pro IP: ab MAX_FAILURES Fehlversuchen innerhalb WINDOW_S gesperrt (FR-003).
 * Tabellen: login_attempts (Admin-Login), device_auth_failures (Geräte-API) bzw. push_auth_failures (Push-API, Spec 008).
 * Der Migrations-Endpunkt (Spec 010) zählt bewusst in login_attempts: keine Abhängigkeit von neuen Migrationen, und wer
 * den Deploy-Token rät, wird auch beim Admin-Login gebremst.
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

    public static function push(\PDO $pdo): self
    {
        return new self($pdo, 'push_auth_failures');
    }

    public static function deploy(\PDO $pdo): self
    {
        return new self($pdo, 'login_attempts');
    }

    /**
     * Gesperrt für WINDOW_S ab dem Fehlversuch, mit dem MAX_FAILURES innerhalb von WINDOW_S erreicht wurden
     * (data-model.md: "≥ 5 Fehlversuche/15 min → Sperre 15 min"). Abgewiesene Versuche während der Sperre
     * werden nicht gezählt, daher sind die letzten MAX_FAILURES Fehlversuche die auslösenden.
     */
    public function isBlocked(string $ip, \DateTimeImmutable $now): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT at FROM {$this->table} WHERE ip = ? AND at > ? ORDER BY at DESC LIMIT " . self::MAX_FAILURES
        );
        $stmt->execute([$ip, Database::ts($now->modify('-' . (2 * self::WINDOW_S) . ' seconds'))]);
        $times = array_map(
            static fn (mixed $t): int => (int) Database::parseTs((string) $t)?->getTimestamp(),
            $stmt->fetchAll(\PDO::FETCH_COLUMN)
        );
        if (count($times) < self::MAX_FAILURES) {
            return false;
        }
        $latest = $times[0];
        $oldest = $times[self::MAX_FAILURES - 1];
        return $latest - $oldest < self::WINDOW_S && $now->getTimestamp() - $latest < self::WINDOW_S;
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
