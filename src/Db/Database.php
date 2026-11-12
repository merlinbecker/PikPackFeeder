<?php
declare(strict_types=1);

namespace PicPakFeeder\Db;

use PicPakFeeder\Config;

final class Database
{
    /** Verbindet mit `db` bzw. – in Tests (PPF_TESTING) oder mit $test=true – mit `test_db`. */
    public static function connect(Config $config, bool $test = false): \PDO
    {
        $key = ($test || (defined('PPF_TESTING') && PPF_TESTING === true)) ? 'test_db' : 'db';
        $db = $config->get($key);
        if (!is_array($db)) {
            throw new \RuntimeException("Datenbank-Konfiguration '$key' fehlt");
        }
        $pdo = new \PDO(
            sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $db['host'], $db['name']),
            (string) $db['user'],
            (string) $db['pass'],
            [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $pdo->exec("SET time_zone = '+00:00'");
        return $pdo;
    }

    /** DateTime -> DB-String (UTC, Millisekunden). */
    public static function ts(\DateTimeImmutable $t): string
    {
        return $t->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    }

    public static function parseTs(?string $value): ?\DateTimeImmutable
    {
        return $value === null ? null : new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
    }
}
