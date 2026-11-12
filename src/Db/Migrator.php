<?php
declare(strict_types=1);

namespace PicPakFeeder\Db;

final class Migrator
{
    public function __construct(private readonly \PDO $pdo, private readonly string $dir = PPF_ROOT . '/migrations')
    {
    }

    /** @return list<string> Namen der neu angewendeten Migrationen */
    public function migrate(): array
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(190) PRIMARY KEY, applied_at DATETIME(3) NOT NULL)
             ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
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

    /** @return list<string> */
    private function statements(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        return array_values(array_filter(array_map('trim', explode(';', $sql)), static fn (string $s): bool => $s !== ''));
    }
}
