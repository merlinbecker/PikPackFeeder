<?php
declare(strict_types=1);

// Prüft die DB-Verbindungen aus config/config.php, ohne Zugangsdaten auszugeben.
// Nutzung (auf dem Server): php85 bin/check-db.php

require dirname(__DIR__) . '/src/bootstrap.php';

use PicPakFeeder\Config;

$config = Config::load();
$exit = 0;

foreach (['db', 'test_db'] as $key) {
    $db = $config->get($key);
    if (!is_array($db)) {
        echo "$key: nicht konfiguriert\n";
        continue;
    }
    if (str_contains((string) ($db['name'] ?? ''), 'DB_NAME')) {
        echo "$key: Platzhalter noch nicht ersetzt\n";
        $exit = 1;
        continue;
    }
    try {
        $pdo = new PDO(
            sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $db['host'], $db['name']),
            (string) $db['user'],
            (string) $db['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
        );
        $version = $pdo->query('SELECT VERSION()')->fetchColumn();
        $tables = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
        $pdo->exec('CREATE TEMPORARY TABLE ppf_probe (id INT) ENGINE=InnoDB');
        echo "$key: OK (Server $version, $tables Tabellen, Schreibtest OK)\n";
    } catch (PDOException $e) {
        // Nur den Fehlercode ausgeben – die Meldung kann Benutzernamen enthalten
        echo "$key: FEHLER (SQLSTATE " . $e->getCode() . ")\n";
        $exit = 1;
    }
}

exit($exit);
