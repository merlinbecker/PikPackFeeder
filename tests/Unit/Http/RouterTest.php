<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Http;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Http\Request;
use PicPakFeeder\Http\Response;
use PicPakFeeder\Http\Router;

final class RouterTest extends TestCase
{
    private function router(): Router
    {
        $router = new Router();
        $router->get('/', fn () => Response::text('home'));
        $router->get('/frames/{id}', fn (Request $r, array $p) => Response::text('show ' . $p['id']));
        $router->post('/frames/{id}/key', fn (Request $r, array $p) => Response::text('key ' . $p['id']));
        $router->post('/frames/{id}/key/revoke', fn (Request $r, array $p) => Response::text('revoke ' . $p['id']));
        $router->get('/images/{id}/preview.png', fn (Request $r, array $p) => Response::text('preview ' . $p['id']));
        $router->get('/api/device/v1/frame', fn () => Response::text('device'));
        return $router;
    }

    private function dispatch(string $method, string $path): Response
    {
        return $this->router()->dispatch(new Request($method, $path));
    }

    public function testMatchesStaticRoute(): void
    {
        $r = $this->dispatch('GET', '/');
        self::assertSame(200, $r->status);
        self::assertSame('home', $r->body);
    }

    public function testExtractsPlaceholder(): void
    {
        self::assertSame('show Ab3_x-9', $this->dispatch('GET', '/frames/Ab3_x-9')->body);
        self::assertSame('key abc', $this->dispatch('POST', '/frames/abc/key')->body);
        self::assertSame('revoke abc', $this->dispatch('POST', '/frames/abc/key/revoke')->body);
    }

    public function testLiteralPartsAreEscaped(): void
    {
        self::assertSame('preview x', $this->dispatch('GET', '/images/x/preview.png')->body);
        // "." ist kein Regex-Platzhalter
        self::assertSame(404, $this->dispatch('GET', '/images/x/previewXpng')->status);
    }

    public function testPlaceholderDoesNotMatchSlashOrSpecialChars(): void
    {
        self::assertSame(404, $this->dispatch('GET', '/frames/a/b')->status);
        self::assertSame(404, $this->dispatch('GET', '/frames/a.b')->status);
        self::assertSame(404, $this->dispatch('GET', '/frames/')->status);
    }

    public function testUnknownPathIs404(): void
    {
        $r = $this->dispatch('GET', '/nope');
        self::assertSame(404, $r->status);
        self::assertStringStartsWith('text/plain', (string) $r->header('Content-Type'));
    }

    public function testUnknownApiPathIsJson404(): void
    {
        $r = $this->dispatch('GET', '/api/device/v1/nope');
        self::assertSame(404, $r->status);
        self::assertSame('{"error":"not_found"}', $r->body);
    }

    public function testWrongMethodIs405(): void
    {
        self::assertSame(405, $this->dispatch('POST', '/frames/abc')->status);
        self::assertSame(405, $this->dispatch('GET', '/frames/abc/key')->status);
        self::assertSame(405, $this->dispatch('POST', '/api/device/v1/frame')->status);
    }
}
