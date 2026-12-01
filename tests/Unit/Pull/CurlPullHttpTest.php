<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Pull;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Pull\CurlPullHttp;

/** Spec 014: curl-Transport ohne fremde Hosts – nur Ablehnung vor dem Verbinden und lokaler Verbindungsfehler. */
final class CurlPullHttpTest extends TestCase
{
    protected function setUp(): void
    {
        if (!CurlPullHttp::available()) {
            self::markTestSkipped('PHP-Erweiterung curl fehlt');
        }
    }

    public function testPlainHttpIsRejectedBeforeConnecting(): void
    {
        $r = (new CurlPullHttp())->get('http://127.0.0.1:9/bild', ['Authorization' => 'Bearer x']);
        self::assertSame('bad_url', $r->error);
        self::assertSame(0, $r->status);
    }

    public function testConnectionErrorIsReportedNotThrown(): void
    {
        $start = microtime(true);
        $r = (new CurlPullHttp())->get('https://127.0.0.1:9/bild', ['Authorization' => 'Bearer x']);
        self::assertContains($r->error, ['network', 'timeout']);
        self::assertLessThan(5.0, microtime(true) - $start, 'Gesamt-Timeout 4 s');
    }
}
