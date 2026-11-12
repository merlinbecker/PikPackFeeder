<?php
declare(strict_types=1);

namespace PicPakFeeder\Util;

final class RandomId
{
    /** Nicht erratbare öffentliche ID: 16 Zufallsbytes, Base64url, 22 Zeichen. */
    public static function generate(): string
    {
        return self::base64url(random_bytes(16));
    }

    public static function isValid(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{22}$/', $id) === 1;
    }

    public static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
