<?php
declare(strict_types=1);

namespace PicPakFeeder\Util;

/**
 * Spec 014: symmetrische Verschlüsselung kleiner Geheimnisse (Schlüssel externer Quellen) mit libsodium secretbox
 * (XSalsa20-Poly1305). Der 256-Bit-Schlüssel wird mit BLAKE2b aus `pull_secret` (config.php) abgeleitet; jede
 * Verschlüsselung nutzt eine eigene Zufalls-Nonce. Format: "v1:" + base64(Nonce ‖ Chiffrat).
 */
final class SecretBox
{
    public const MIN_SECRET_LENGTH = 32;
    private const PREFIX = 'v1:';
    private const CONTEXT = 'PicPakFeeder pull_secret v1';

    private readonly string $key;

    public function __construct(string $secret)
    {
        if (!self::available()) {
            throw new \RuntimeException('PHP-Erweiterung sodium fehlt');
        }
        if (strlen($secret) < self::MIN_SECRET_LENGTH) {
            throw new \InvalidArgumentException('pull_secret muss mindestens ' . self::MIN_SECRET_LENGTH . ' Zeichen lang sein');
        }
        $this->key = sodium_crypto_generichash(self::CONTEXT . "\0" . $secret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    public static function available(): bool
    {
        return function_exists('sodium_crypto_secretbox') && function_exists('sodium_crypto_generichash');
    }

    public function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $this->key));
    }

    /** null = falsches Format, anderer Schlüssel oder manipuliert. */
    public function decrypt(string $stored): ?string
    {
        if (!str_starts_with($stored, self::PREFIX)) {
            return null;
        }
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key
        );
        return $plain === false ? null : $plain;
    }
}
