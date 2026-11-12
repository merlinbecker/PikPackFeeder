<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Http;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Http\ArraySessionStore;
use PicPakFeeder\Http\Csrf;

final class CsrfTest extends TestCase
{
    public function testTokenIsStablePerSession(): void
    {
        $session = new ArraySessionStore();
        $token = Csrf::token($session);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        self::assertSame($token, Csrf::token($session));
    }

    public function testDifferentSessionsGetDifferentTokens(): void
    {
        self::assertNotSame(Csrf::token(new ArraySessionStore()), Csrf::token(new ArraySessionStore()));
    }

    public function testValidTokenAccepted(): void
    {
        $session = new ArraySessionStore();
        self::assertTrue(Csrf::isValid($session, Csrf::token($session)));
    }

    public function testMissingOrWrongTokenRejected(): void
    {
        $session = new ArraySessionStore();
        $token = Csrf::token($session);
        self::assertFalse(Csrf::isValid($session, null));
        self::assertFalse(Csrf::isValid($session, ''));
        self::assertFalse(Csrf::isValid($session, strrev($token)));
        self::assertFalse(Csrf::isValid($session, $token . 'x'));
        self::assertFalse(Csrf::isValid($session, Csrf::token(new ArraySessionStore())));
    }

    public function testNoTokenInSessionRejectsEverything(): void
    {
        $session = new ArraySessionStore();
        self::assertFalse(Csrf::isValid($session, ''));
        self::assertFalse(Csrf::isValid($session, 'anything'));
    }

    public function testTokenRenewedAfterSessionDestroy(): void
    {
        $session = new ArraySessionStore();
        $old = Csrf::token($session);
        $session->destroy();
        self::assertFalse(Csrf::isValid($session, $old));
        self::assertNotSame($old, Csrf::token($session));
    }

    public function testUsesConstantTimeComparison(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/src/Http/Csrf.php');
        self::assertStringContainsString('hash_equals(', $source);
    }
}
