<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Auth\DeployToken;
use PicPakFeeder\Auth\UploadKey;

/** Spec 010 – Deploy-Token ppd_ (256 Bit, nur Hash). */
final class DeployTokenTest extends TestCase
{
    public function testGeneratedTokenFormat(): void
    {
        $t = DeployToken::generate();
        self::assertMatchesRegularExpression('/^ppd_[A-Za-z0-9_-]{43}$/', $t['token']);
        $raw = base64_decode(strtr(substr($t['token'], 4), '-_', '+/') . '=', true);
        self::assertIsString($raw);
        self::assertSame(32, strlen($raw));
        self::assertSame(hash('sha256', $t['token']), $t['hash']);
        self::assertSame(substr($t['token'], 0, 8), $t['hint']);
    }

    public function testParsesBearerHeaderAndRejectsOtherFormats(): void
    {
        $token = DeployToken::generate()['token'];
        self::assertSame($token, DeployToken::fromAuthorizationHeader('Bearer ' . $token));
        self::assertNull(DeployToken::fromAuthorizationHeader(null));
        self::assertNull(DeployToken::fromAuthorizationHeader($token));
        self::assertNull(DeployToken::fromAuthorizationHeader('Bearer ' . substr($token, 0, -1)));
        self::assertNull(DeployToken::fromAuthorizationHeader('Basic ' . $token));
        // Upload-Schlüssel gelten nicht als Deploy-Token
        self::assertNull(DeployToken::fromAuthorizationHeader('Bearer ' . UploadKey::generate()['key']));
    }
}
