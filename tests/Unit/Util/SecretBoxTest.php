<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Util;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Util\SecretBox;

final class SecretBoxTest extends TestCase
{
    private const SECRET = 'test-secret-0123456789abcdef0123456789abcdef';

    public function testRoundTrip(): void
    {
        $box = new SecretBox(self::SECRET);
        $cipher = $box->encrypt('pkd_beispiel-schluessel');
        self::assertStringStartsWith('v1:', $cipher);
        self::assertStringNotContainsString('pkd_', $cipher);
        self::assertSame('pkd_beispiel-schluessel', $box->decrypt($cipher));
    }

    public function testEachEncryptionUsesFreshNonce(): void
    {
        $box = new SecretBox(self::SECRET);
        self::assertNotSame($box->encrypt('gleich'), $box->encrypt('gleich'));
    }

    public function testOtherSecretCannotDecrypt(): void
    {
        $cipher = (new SecretBox(self::SECRET))->encrypt('geheim');
        self::assertNull((new SecretBox(self::SECRET . 'x'))->decrypt($cipher));
    }

    public function testTamperedOrMalformedGivesNull(): void
    {
        $box = new SecretBox(self::SECRET);
        $cipher = $box->encrypt('geheim');
        $raw = base64_decode(substr($cipher, 3), true);
        self::assertIsString($raw);
        $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);
        self::assertNull($box->decrypt('v1:' . base64_encode($raw)));
        self::assertNull($box->decrypt('geheim'));
        self::assertNull($box->decrypt('v1:%%%'));
        self::assertNull($box->decrypt('v1:' . base64_encode('kurz')));
    }

    public function testShortSecretRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new SecretBox(str_repeat('a', SecretBox::MIN_SECRET_LENGTH - 1));
    }
}
