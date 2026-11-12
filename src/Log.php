<?php
declare(strict_types=1);

namespace PicPakFeeder;

/**
 * Logs landen ausschließlich in storage/logs (außerhalb des Webroots), nie in HTTP-Antworten.
 * debug() schreibt nur, wenn die Stage debug=true hat.
 */
final class Log
{
    private static bool $debug = false;

    public static function init(bool $debug): void
    {
        self::$debug = $debug;
    }

    /** @param array<string, mixed> $context */
    public static function debug(string $message, array $context = []): void
    {
        if (self::$debug) {
            self::write('DEBUG', $message, $context);
        }
    }

    /** @param array<string, mixed> $context */
    public static function info(string $message, array $context = []): void
    {
        self::write('INFO', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function error(string $message, array $context = []): void
    {
        self::write('ERROR', $message, $context);
    }

    /** @param array<string, mixed> $context */
    private static function write(string $level, string $message, array $context): void
    {
        $dir = PPF_ROOT . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $line = sprintf(
            "%s %s %s%s\n",
            (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z'),
            $level,
            $message,
            $context === [] ? '' : ' ' . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
        @file_put_contents($dir . '/app-' . gmdate('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }
}
