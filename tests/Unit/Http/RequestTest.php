<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Http;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Http\Request;
use PicPakFeeder\Http\Response;

final class RequestTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
    }

    public function testHeadersAreCaseInsensitive(): void
    {
        $r = new Request('GET', '/', [], [], ['X-Battery-mV' => '3700', 'if-none-match' => '"a"']);
        self::assertSame('3700', $r->header('x-battery-mv'));
        self::assertSame('"a"', $r->header('If-None-Match'));
        self::assertNull($r->header('Authorization'));
    }

    public function testInputOnlyReturnsStrings(): void
    {
        $r = new Request('POST', '/', [], ['name' => 'Büro', 'arr' => ['x']]);
        self::assertSame('Büro', $r->input('name'));
        self::assertSame('', $r->input('arr'));
        self::assertSame('dflt', $r->input('missing', 'dflt'));
    }

    public function testRawBodyAndWantsJson(): void
    {
        $r = new Request('POST', '/pool', [], [], ['Content-Type' => 'application/json'], [], '127.0.0.1', '{"a":1}');
        self::assertSame('{"a":1}', $r->body);
        self::assertTrue($r->wantsJson());
        self::assertTrue((new Request('GET', '/images/x/tiles.json'))->wantsJson());
        self::assertFalse((new Request('GET', '/images/x/edit'))->wantsJson());
        self::assertSame('', (new Request('POST', '/'))->body);
    }

    public function testFromGlobalsReadsAuthorization(): void
    {
        $_SERVER = [
            'REQUEST_METHOD' => 'get',
            'REQUEST_URI' => '/api/device/v1/frame?x=1',
            'REMOTE_ADDR' => '198.51.100.1',
            'HTTP_AUTHORIZATION' => 'Bearer abc',
            'HTTP_X_BATTERY_MV' => '3900',
        ];
        $r = Request::fromGlobals();
        self::assertSame('GET', $r->method);
        self::assertSame('/api/device/v1/frame', $r->path);
        self::assertSame('198.51.100.1', $r->ip);
        self::assertSame('Bearer abc', $r->header('Authorization'));
        self::assertSame('3900', $r->header('X-Battery-mV'));
        self::assertTrue($r->isApi());
    }

    public function testFromGlobalsFallsBackToRedirectAuthorization(): void
    {
        $_SERVER = [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/api/device/v1/frame',
            'REDIRECT_HTTP_AUTHORIZATION' => 'Bearer fromredirect',
        ];
        self::assertSame('Bearer fromredirect', Request::fromGlobals()->header('Authorization'));

        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer direct';
        self::assertSame('Bearer direct', Request::fromGlobals()->header('Authorization'));
    }

    public function testResponseHeaderLookupIsCaseInsensitive(): void
    {
        $r = Response::redirect('/login')->withHeader('X-Next-Wake-Seconds', '900');
        self::assertSame(303, $r->status);
        self::assertSame('/login', $r->header('location'));
        self::assertSame('900', $r->header('x-next-wake-seconds'));
        self::assertNull($r->header('ETag'));
    }
}
