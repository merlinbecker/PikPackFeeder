<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Auth\DeviceKey;

final class DeviceKeyTest extends TestCase
{
    public function testGeneratedKeyFormat(): void
    {
        $k = DeviceKey::generate();
        self::assertMatchesRegularExpression('/^ppk_[A-Za-z0-9_-]{43}$/', $k['key']);
        self::assertSame(47, strlen($k['key']));
        // 43 Base64url-Zeichen = 32 Byte = 256 Bit
        $raw = base64_decode(strtr(substr($k['key'], 4), '-_', '+/') . '=', true);
        self::assertIsString($raw);
        self::assertSame(32, strlen($raw));
        self::assertTrue(DeviceKey::isWellFormed($k['key']));
    }

    public function testHashIsSha256Hex(): void
    {
        $k = DeviceKey::generate();
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $k['hash']);
        self::assertSame(hash('sha256', $k['key']), $k['hash']);
        self::assertSame($k['hash'], DeviceKey::hash($k['key']));
        self::assertStringNotContainsString(substr($k['key'], 4), $k['hash']);
    }

    public function testHintIsFirstEightChars(): void
    {
        $k = DeviceKey::generate();
        self::assertSame(substr($k['key'], 0, 8), $k['hint']);
        self::assertStringStartsWith('ppk_', $k['hint']);
        self::assertSame(8, strlen($k['hint']));
    }

    public function testKeysAreUnique(): void
    {
        $keys = [];
        for ($i = 0; $i < 1000; $i++) {
            $keys[DeviceKey::generate()['key']] = true;
        }
        self::assertCount(1000, $keys);
    }

    public function testParsesBearerHeader(): void
    {
        $key = DeviceKey::generate()['key'];
        self::assertSame($key, DeviceKey::fromAuthorizationHeader('Bearer ' . $key));
        self::assertSame($key, DeviceKey::fromAuthorizationHeader('bearer  ' . $key));
    }

    /** @return iterable<string, array{?string}> */
    public static function badHeaders(): iterable
    {
        $valid = 'ppk_' . str_repeat('A', 43);
        yield 'missing' => [null];
        yield 'empty' => [''];
        yield 'no scheme' => [$valid];
        yield 'basic scheme' => ['Basic ' . $valid];
        yield 'too short' => ['Bearer ppk_' . str_repeat('A', 42)];
        yield 'too long' => ['Bearer ppk_' . str_repeat('A', 44)];
        yield 'wrong prefix' => ['Bearer pk_' . str_repeat('A', 44)];
        yield 'invalid char' => ['Bearer ppk_' . str_repeat('A', 42) . '+'];
        yield 'padding' => ['Bearer ppk_' . str_repeat('A', 42) . '='];
        yield 'two tokens' => ['Bearer ' . $valid . ' ' . $valid];
        yield 'bearer only' => ['Bearer '];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badHeaders')]
    public function testRejectsMalformed(?string $header): void
    {
        self::assertNull(DeviceKey::fromAuthorizationHeader($header));
    }

    public function testIsWellFormed(): void
    {
        self::assertTrue(DeviceKey::isWellFormed('ppk_' . str_repeat('a', 43)));
        self::assertFalse(DeviceKey::isWellFormed('ppk_' . str_repeat('a', 42)));
        self::assertFalse(DeviceKey::isWellFormed('PPK_' . str_repeat('a', 43)));
    }
}
