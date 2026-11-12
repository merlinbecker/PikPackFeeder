<?php
declare(strict_types=1);

// Wendet ausstehende Migrationen an. Nutzung: php85 bin/migrate.php [--test]

require dirname(__DIR__) . '/src/bootstrap.php';

use PicPakFeeder\Config;
use PicPakFeeder\Db\Database;
use PicPakFeeder\Db\Migrator;

$test = in_array('--test', $argv, true);
$pdo = Database::connect(Config::load(), $test);
$applied = (new Migrator($pdo))->migrate();

echo ($test ? '[test_db] ' : '[db] ')
    . ($applied === [] ? "Keine ausstehenden Migrationen.\n" : 'Angewendet: ' . implode(', ', $applied) . "\n");
