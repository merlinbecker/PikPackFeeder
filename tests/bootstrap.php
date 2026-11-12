<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

// Test-Hilfsklassen: PicPakFeeder\Tests\Foo\Bar -> tests/Foo/Bar.php
spl_autoload_register(static function (string $class): void {
    $prefix = 'PicPakFeeder\\Tests\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

// Tests verwenden immer test_db (siehe src/Db/Database.php), nie die dev-Daten.
define('PPF_TESTING', true);

$config = PicPakFeeder\Config::load();
if ($config->get('test_db.name') === null || $config->get('test_db.name') === $config->get('db.name')) {
    fwrite(STDERR, "Abbruch: test_db fehlt oder ist identisch mit db.\n");
    exit(1);
}
