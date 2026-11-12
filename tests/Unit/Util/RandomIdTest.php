<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Util;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Util\RandomId;

final class RandomIdTest extends TestCase
{
    public function testFormat(): void
    {
        $id = RandomId::generate();
        self::assertSame(22, strlen($id));
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/', $id);
        self::assertTrue(RandomId::isValid($id));
    }

    public function testNoCollisionsIn10000(): void
    {
        $ids = [];
        for ($i = 0; $i < 10000; $i++) {
            $id = RandomId::generate();
            self::assertSame(22, strlen($id));
            $ids[$id] = true;
        }
        self::assertCount(10000, $ids);
    }

    public function testBase64urlEncoding(): void
    {
        self::assertSame('-_8', RandomId::base64url("\xfb\xff"));
        self::assertSame('AAAAAAAAAAAAAAAAAAAAAA', RandomId::base64url(str_repeat("\0", 16)));
    }

    public function testIsValidRejectsBadIds(): void
    {
        self::assertFalse(RandomId::isValid(''));
        self::assertFalse(RandomId::isValid(str_repeat('a', 21)));
        self::assertFalse(RandomId::isValid(str_repeat('a', 23)));
        self::assertFalse(RandomId::isValid(str_repeat('a', 21) . '/'));
        self::assertFalse(RandomId::isValid(str_repeat('a', 21) . '='));
        self::assertFalse(RandomId::isValid('../../../../etc/passwd1'));
    }
}
