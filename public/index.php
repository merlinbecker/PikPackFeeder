<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use PicPakFeeder\App;
use PicPakFeeder\Config;
use PicPakFeeder\Db\Database;
use PicPakFeeder\Http\NativeSessionStore;
use PicPakFeeder\Http\Request;
use PicPakFeeder\Image\ImageStore;
use PicPakFeeder\Log;
use PicPakFeeder\SystemClock;

try {
    $config = Config::load();
    Log::init($config->debug());
    date_default_timezone_set((string) $config->get('timezone', 'Europe/Berlin'));
    $app = new App($config, new SystemClock(), Database::connect($config), new ImageStore(PPF_ROOT . '/storage'));
} catch (\Throwable $e) {
    Log::error('bootstrap failed', ['type' => $e::class, 'message' => $e->getMessage()]);
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Next-Wake-Seconds: 900');
    echo "Dienst vorübergehend nicht verfügbar.\n";
    exit;
}

$app->handle(Request::fromGlobals(), new NativeSessionStore())->send();
