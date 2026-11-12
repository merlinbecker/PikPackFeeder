<?php
// Vorlage. Auf dem Server als config/config.php kopieren und ausfüllen.
// config.php ist gitignored und wird vom Deploy nicht überschrieben.
return [
    'stage' => 'dev',            // 'dev' | 'prod'
    'debug' => true,             // nur dev: ausführliche Logs, Zeit-Override für den Simulator
    'timezone' => 'Europe/Berlin',

    'db' => [
        'host' => 'localhost',
        'name' => 'DB_NAME',
        'user' => 'DB_USER',
        'pass' => 'DB_PASSWORT',
    ],

    // Separate Datenbank nur für automatisierte Tests (nur auf dev nötig)
    'test_db' => [
        'host' => 'localhost',
        'name' => 'TEST_DB_NAME',
        'user' => 'TEST_DB_USER',
        'pass' => 'TEST_DB_PASSWORT',
    ],
];
