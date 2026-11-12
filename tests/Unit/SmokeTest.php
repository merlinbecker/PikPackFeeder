<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class SmokeTest extends TestCase
{
    public function testEnvironment(): void
    {
        self::assertGreaterThanOrEqual(80300, PHP_VERSION_ID);
        self::assertTrue(extension_loaded('gd'));
        self::assertTrue(extension_loaded('pdo_mysql'));
        self::assertTrue(defined('PPF_TESTING'));
    }
}
