<?php
// Konfiguration für die CI (GitHub Actions, .github/workflows/ci.yml): wird dort nach config/config.php kopiert.
// Enthält keine Secrets – die Test-Datenbank ist ein Wegwerf-Container des CI-Laufs.
// Nicht für dev/prod verwenden (dort liegt die echte config.php nur auf dem Server).
$env = static fn (string $name, string $default): string => (($v = getenv($name)) !== false && $v !== '') ? $v : $default;

return [
    'stage' => 'ci',
    'debug' => false,
    'timezone' => 'Europe/Berlin',

    // Wird in der CI nicht verwendet (Tests nutzen test_db), muss sich aber von test_db unterscheiden.
    'db' => [
        'host' => $env('PPF_TEST_DB_HOST', '127.0.0.1'),
        'name' => 'ppf_unused',
        'user' => $env('PPF_TEST_DB_USER', 'ppf'),
        'pass' => $env('PPF_TEST_DB_PASS', ''),
    ],

    'test_db' => [
        'host' => $env('PPF_TEST_DB_HOST', '127.0.0.1'),
        'name' => $env('PPF_TEST_DB_NAME', 'ppf_test'),
        'user' => $env('PPF_TEST_DB_USER', 'ppf'),
        'pass' => $env('PPF_TEST_DB_PASS', ''),
    ],
];
