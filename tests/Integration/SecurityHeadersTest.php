<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PicPakFeeder\Http\NativeSessionStore;
use PicPakFeeder\Http\Response;

/** T076 – Sicherheits-Header, Session-Cookie-Flags, keine Details in 500-Antworten. */
final class SecurityHeadersTest extends IntegrationTestCase
{
    private const CSP = "default-src 'self'; img-src 'self' data:; script-src 'self'; style-src 'self'; "
        . "form-action 'self'; base-uri 'none'; frame-ancestors 'none'";

    private function assertSecurityHeaders(Response $r, string $label): void
    {
        self::assertSame(self::CSP, $r->header('Content-Security-Policy'), $label);
        self::assertSame('DENY', $r->header('X-Frame-Options'), $label);
        self::assertSame('nosniff', $r->header('X-Content-Type-Options'), $label);
        self::assertSame('same-origin', $r->header('Referrer-Policy'), $label);
    }

    public function testHeadersOnAllResponseKinds(): void
    {
        $this->assertSecurityHeaders($this->get('/login'), 'login');
        $this->assertSecurityHeaders($this->get('/'), 'redirect');
        $this->assertSecurityHeaders($this->get('/does-not-exist'), '404');
        $this->assertSecurityHeaders($this->request('POST', '/'), '405');
        $this->assertSecurityHeaders($this->request('GET', '/api/device/v1/frame'), 'api 401');

        $this->loginAsAdmin();
        $this->assertSecurityHeaders($this->get('/'), 'overview');
        $this->assertSecurityHeaders($this->post('/frames', ['name' => 'Büro']), 'key page');
        $this->assertSecurityHeaders($this->get('/images'), 'images');
    }

    public function testNoInlineScriptsOrStyles(): void
    {
        $this->loginAsAdmin();
        $f = $this->createFrame('Büro');
        foreach (['/', '/images', '/frames/' . $f['public_id'], '/login'] as $path) {
            $body = $this->get($path)->body;
            self::assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)[^>]*>/i', $body, $path);
            self::assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $body, $path);
            self::assertDoesNotMatchRegularExpression('/<style/i', $body, $path);
            self::assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $body, $path);
        }
    }

    public function testApi500HasNoDetails(): void
    {
        $this->loginAsAdmin();
        $f = $this->createFrame('Büro');
        $id = $this->uploadImage('corners.png');
        $this->post('/frames/' . $f['public_id'] . '/playlist', ['action' => 'add', 'image' => $id]);
        unlink($this->storageDir . '/frames/' . $id . '.bin');

        $r = $this->device($f['key']);
        self::assertSame(500, $r->status);
        self::assertSame('{"error":"server_error"}', $r->body);
        self::assertSame('900', $r->header('X-Next-Wake-Seconds'));
        self::assertSame('no-store', $r->header('Cache-Control'));
        $this->assertSecurityHeaders($r, 'api 500');
    }

    public function testAdmin500HasNoStacktrace(): void
    {
        $this->loginAsAdmin();
        $id = $this->uploadImage('corners.png');
        unlink($this->storageDir . '/previews/' . $id . '.png');

        $r = $this->get('/images/' . $id . '/preview.png');
        self::assertSame(500, $r->status);
        self::assertSame("Interner Fehler. Details stehen im Server-Log.\n", $r->body);
        foreach (['RuntimeException', 'Datei fehlt', '.php', '#0', $this->storageDir] as $needle) {
            self::assertStringNotContainsString($needle, $r->body);
        }
        $this->assertSecurityHeaders($r, 'admin 500');
    }

    public function testKeyPageIsNotCached(): void
    {
        $this->loginAsAdmin();
        self::assertSame('no-store', $this->post('/frames', ['name' => 'Büro'])->header('Cache-Control'));
    }

    /**
     * Session-Cookie-Flags lassen sich in-process nicht prüfen (session_start() sendet Header, PHPUnit hat
     * dann bereits Ausgabe erzeugt). Daher wird der Quelltext von NativeSessionStore geprüft.
     */
    public function testSessionCookieFlagsInSource(): void
    {
        $file = (new \ReflectionClass(NativeSessionStore::class))->getFileName();
        self::assertIsString($file);
        $source = (string) file_get_contents($file);
        self::assertMatchesRegularExpression("/session_set_cookie_params\(\[[^\]]*'secure'\s*=>\s*true/s", $source);
        self::assertMatchesRegularExpression("/session_set_cookie_params\(\[[^\]]*'httponly'\s*=>\s*true/s", $source);
        self::assertMatchesRegularExpression("/session_set_cookie_params\(\[[^\]]*'samesite'\s*=>\s*'Lax'/s", $source);
        self::assertStringContainsString("ini_set('session.use_strict_mode', '1')", $source);
        self::assertStringContainsString('session_regenerate_id(true)', $source);
    }
}
