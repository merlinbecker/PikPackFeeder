<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

// Tests verwenden immer test_db (siehe src/Db/Database.php), nie die dev-Daten.
define('PPF_TESTING', true);

$config = PicPakFeeder\Config::load();
if ($config->get('test_db.name') === null || $config->get('test_db.name') === $config->get('db.name')) {
    fwrite(STDERR, "Abbruch: test_db fehlt oder ist identisch mit db.\n");
    exit(1);
}
