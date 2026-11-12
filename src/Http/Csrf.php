<?php
declare(strict_types=1);

namespace PicPakFeeder\Http;

final class Csrf
{
    public const FIELD = '_csrf';
    private const KEY = '_csrf_token';

    public static function token(SessionStore $session): string
    {
        $token = $session->get(self::KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $session->set(self::KEY, $token);
        }
        return $token;
    }

    public static function isValid(SessionStore $session, ?string $submitted): bool
    {
        $token = $session->get(self::KEY);
        return is_string($token) && $token !== '' && is_string($submitted) && hash_equals($token, $submitted);
    }
}
