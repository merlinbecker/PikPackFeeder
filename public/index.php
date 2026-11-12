<?php
declare(strict_types=1);

// Setup-Gerüst (Phase 0): Startseite + Probe der Geräte-API für den Header-Test (R3).
// Wird in Phase 1 durch den richtigen Router ersetzt.

require dirname(__DIR__) . '/src/bootstrap.php';

use PicPakFeeder\Config;
use PicPakFeeder\Log;

try {
    $config = Config::load();
} catch (\Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Konfiguration fehlt.\n";
    exit;
}
Log::init($config->debug());
date_default_timezone_set((string) $config->get('timezone', 'Europe/Berlin'));

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($path === '/api/device/v1/frame') {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
    Log::debug('device probe', [
        'auth_header_present' => $auth !== null,
        'auth_scheme' => $auth !== null ? strtok($auth, ' ') : null,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
    // Noch keine Keys vorhanden -> immer 401 laut Contract
    http_response_code(401);
    header('Cache-Control: no-store');
    header('WWW-Authenticate: Bearer');
    header('X-Next-Wake-Seconds: 3600');
    header('Content-Type: application/json');
    echo '{"error":"unauthorized"}';
    exit;
}

if ($path === '/') {
    header('Content-Type: text/plain; charset=utf-8');
    echo "PicPakFeeder läuft (Stage: " . $config->get('stage') . ")\n";
    exit;
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo "Nicht gefunden\n";
