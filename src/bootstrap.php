<?php
declare(strict_types=1);

// PSR-4-Autoloader ohne Composer (research.md R11): PicPakFeeder\Foo\Bar -> src/Foo/Bar.php
spl_autoload_register(static function (string $class): void {
    $prefix = 'PicPakFeeder\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

define('PPF_ROOT', dirname(__DIR__));

require __DIR__ . '/helpers.php';
