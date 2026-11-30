<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Auth;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PicPakFeeder\Auth\DeviceKey;
use PicPakFeeder\Auth\UploadKey;

/** Spec 008 – Upload-Schlüssel ppu_ (256 Bit, nur Hash, getrennt vom Geräteschlüssel). */
final class UploadKeyTest extends TestCase
{
    public function testGeneratedKeyFormat(): void
    {
        $k = UploadKey::generate();
        self::assertMatchesRegularExpression('/^ppu_[A-Za-z0-9_-]{43}$/', $k['key']);
        $raw = base64_decode(strtr(substr($k['key'], 4), '-_', '+/') . '=', true);
        self::assertIsString($raw);
        self::assertSame(32, strlen($raw));
        self::assertSame(hash('sha256', $k['key']), $k['hash']);
        self::assertSame(substr($k['key'], 0, 8), $k['hint']);
        self::assertStringStartsWith('ppu_', $k['hint']);
    }

    public function testParsesBearerHeader(): void
    {
        $key = UploadKey::generate()['key'];
        self::assertSame($key, UploadKey::fromAuthorizationHeader('Bearer ' . $key));
        self::assertSame($key, UploadKey::fromAuthorizationHeader('bearer  ' . $key));
    }

    /** @return iterable<string, array{?string}> */
    public static function badHeaders(): iterable
    {
        yield 'missing' => [null];
        yield 'empty' => [''];
        yield 'no scheme' => ['ppu_' . str_repeat('A', 43)];
        yield 'too short' => ['Bearer ppu_' . str_repeat('A', 42)];
        yield 'too long' => ['Bearer ppu_' . str_repeat('A', 44)];
        yield 'device key' => ['Bearer ppk_' . str_repeat('A', 43)];
        yield 'invalid char' => ['Bearer ppu_' . str_repeat('A', 42) . '+'];
    }

    #[DataProvider('badHeaders')]
    public function testRejectsMalformed(?string $header): void
    {
        self::assertNull(UploadKey::fromAuthorizationHeader($header));
    }

    public function testDeviceKeyAndUploadKeyAreDisjoint(): void
    {
        self::assertNull(DeviceKey::fromAuthorizationHeader('Bearer ' . UploadKey::generate()['key']));
        self::assertNull(UploadKey::fromAuthorizationHeader('Bearer ' . DeviceKey::generate()['key']));
    }
}
