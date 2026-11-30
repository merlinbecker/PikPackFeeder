<?php
declare(strict_types=1);

namespace PicPakFeeder\Db;

final class Migrator
{
    /** Präfix des Sperrnamens; ergänzt um den Datenbanknamen, weil GET_LOCK serverweit gilt (Spec 010, R3). */
    private const LOCK_PREFIX = 'ppf_migrate:';

    public function __construct(private readonly \PDO $pdo, private readonly string $dir = PPF_ROOT . '/migrations')
    {
    }

    /**
     * Wendet ausstehende Migrationen unter einer Datenbank-Sperre an.
     * @param int $lockWaitSeconds wie lange auf einen parallelen Lauf gewartet wird (0 = gar nicht)
     * @return list<string> Namen der neu angewendeten Migrationen
     * @throws MigrationLocked wenn die Sperre nicht rechtzeitig frei wird
     */
    public function migrate(int $lockWaitSeconds = 30): array
    {
        $stmt = $this->pdo->prepare('SELECT GET_LOCK(CONCAT(?, DATABASE()), ?)');
        $stmt->execute([self::LOCK_PREFIX, max(0, $lockWaitSeconds)]);
        if ((int) $stmt->fetchColumn() !== 1) {
            throw new MigrationLocked('Ein anderer Migrationslauf ist aktiv');
        }
        try {
            return $this->applyPending();
        } finally {
            $this->pdo->prepare('SELECT RELEASE_LOCK(CONCAT(?, DATABASE()))')->execute([self::LOCK_PREFIX]);
        }
    }

    /** Zuletzt angewendete Migration (alphabetisch) oder null. */
    public function latest(): ?string
    {
        $this->ensureTable();
        $name = $this->pdo->query('SELECT MAX(name) FROM schema_migrations')->fetchColumn();
        return is_string($name) && $name !== '' ? $name : null;
    }

    /** @return list<string> */
    private function applyPending(): array
    {
        $this->ensureTable();
        $done = $this->pdo->query('SELECT name FROM schema_migrations')->fetchAll(\PDO::FETCH_COLUMN);
        $files = glob($this->dir . '/*.sql') ?: [];
        sort($files, SORT_STRING);

        $applied = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $done, true)) {
                continue;
            }
            // DDL ist in MySQL nicht transaktional -> Statements einzeln ausführen
            foreach ($this->statements((string) file_get_contents($file)) as $sql) {
                $this->pdo->exec($sql);
            }
            $stmt = $this->pdo->prepare('INSERT INTO schema_migrations (name, applied_at) VALUES (?, UTC_TIMESTAMP(3))');
            $stmt->execute([$name]);
            $applied[] = $name;
        }
        return $applied;
    }

    private function ensureTable(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(190) PRIMARY KEY, applied_at DATETIME(3) NOT NULL)
             ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    }

    /** @return list<string> */
    private function statements(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        return array_values(array_filter(array_map('trim', explode(';', $sql)), static fn (string $s): bool => $s !== ''));
    }
}
