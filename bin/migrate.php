<?php
declare(strict_types=1);

// Wendet ausstehende Migrationen an. Nutzung: php85 bin/migrate.php [--test]
// Dieselbe Sperre wie der Migrations-Endpunkt (Spec 010): wartet bis 30 s auf einen parallelen Lauf.

require dirname(__DIR__) . '/src/bootstrap.php';

use PicPakFeeder\Config;
use PicPakFeeder\Db\Database;
use PicPakFeeder\Db\MigrationLocked;
use PicPakFeeder\Db\Migrator;

$test = in_array('--test', $argv, true);
$pdo = Database::connect(Config::load(), $test);
try {
    $applied = (new Migrator($pdo))->migrate(30);
} catch (MigrationLocked) {
    fwrite(STDERR, "Abbruch: Ein anderer Migrationslauf ist aktiv. Später erneut versuchen.\n");
    exit(1);
}

echo ($test ? '[test_db] ' : '[db] ')
    . ($applied === [] ? "Keine ausstehenden Migrationen.\n" : 'Angewendet: ' . implode(', ', $applied) . "\n");
