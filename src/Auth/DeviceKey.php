<?php
declare(strict_types=1);

namespace PicPakFeeder\Auth;

use PicPakFeeder\Util\RandomId;

/**
 * Geräte-Schlüssel: "ppk_" + 32 Zufallsbytes Base64url (43 Zeichen) = 256 Bit (research.md R4).
 * Gespeichert wird nur SHA-256 (hex); bei 256 Bit Zufall ist ein schneller Hash ausreichend.
 */
final class DeviceKey
{
    public const PREFIX = 'ppk_';
    private const PATTERN = '/^ppk_[A-Za-z0-9_-]{43}$/';

    /** @return array{key: string, hash: string, hint: string} */
    public static function generate(): array
    {
        $key = self::PREFIX . RandomId::base64url(random_bytes(32));
        return ['key' => $key, 'hash' => self::hash($key), 'hint' => self::hint($key)];
    }

    public static function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    public static function hint(string $key): string
    {
        return substr($key, 0, 8);
    }

    public static function isWellFormed(string $key): bool
    {
        return preg_match(self::PATTERN, $key) === 1;
    }

    /** Liest den Key aus "Authorization: Bearer <key>"; null bei fehlendem/falschem Format. */
    public static function fromAuthorizationHeader(?string $header): ?string
    {
        if ($header === null || !preg_match('/^Bearer\s+(\S+)\s*$/i', $header, $m)) {
            return null;
        }
        return self::isWellFormed($m[1]) ? $m[1] : null;
    }
}
