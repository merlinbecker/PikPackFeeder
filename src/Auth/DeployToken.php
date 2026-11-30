<?php
declare(strict_types=1);

namespace PicPakFeeder\Auth;

use PicPakFeeder\Util\RandomId;

/**
 * Deploy-Token für den Migrations-Endpunkt (Spec 010): "ppd_" + 32 Zufallsbytes Base64url (43 Zeichen) = 256 Bit.
 * Auf dem Server liegt nur SHA-256 (hex), siehe Deploy\DeployTokenStore.
 */
final class DeployToken
{
    public const PREFIX = 'ppd_';
    private const PATTERN = '/^ppd_[A-Za-z0-9_-]{43}$/';

    /** @return array{token: string, hash: string, hint: string} */
    public static function generate(): array
    {
        $token = self::PREFIX . RandomId::base64url(random_bytes(32));
        return ['token' => $token, 'hash' => self::hash($token), 'hint' => self::hint($token)];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function hint(string $token): string
    {
        return substr($token, 0, 8);
    }

    public static function isWellFormed(string $token): bool
    {
        return preg_match(self::PATTERN, $token) === 1;
    }

    /** Liest den Token aus "Authorization: Bearer <token>"; null bei fehlendem/falschem Format. */
    public static function fromAuthorizationHeader(?string $header): ?string
    {
        if ($header === null || !preg_match('/^Bearer\s+(\S+)\s*$/i', $header, $m)) {
            return null;
        }
        return self::isWellFormed($m[1]) ? $m[1] : null;
    }
}
