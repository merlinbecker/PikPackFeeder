<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PicPakFeeder\Http\Csrf;

/** T025 – Admin-Login, Drosselung, Logout, CSRF, Idle-Timeout (FR-001, FR-003). */
final class AdminLoginTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createAdmin();
    }

    /** @return iterable<string, array{string, string}> */
    public static function protectedRoutes(): iterable
    {
        yield 'overview' => ['GET', '/'];
        yield 'images' => ['GET', '/images'];
        yield 'frame detail' => ['GET', '/frames/AAAAAAAAAAAAAAAAAAAAAA'];
        yield 'preview' => ['GET', '/images/AAAAAAAAAAAAAAAAAAAAAA/preview.png'];
        yield 'create frame' => ['POST', '/frames'];
        yield 'upload' => ['POST', '/images'];
        yield 'settings' => ['POST', '/frames/AAAAAAAAAAAAAAAAAAAAAA/settings'];
        yield 'logout' => ['POST', '/logout'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('protectedRoutes')]
    public function testWithoutSessionRedirectsToLogin(string $method, string $path): void
    {
        $r = $method === 'GET' ? $this->get($path) : $this->post($path, ['name' => 'X']);
        self::assertSame(303, $r->status);
        self::assertSame('/login', $r->header('Location'));
        self::assertSame('', $r->body);
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM frames'));
    }

    public function testLoginPageRenders(): void
    {
        $r = $this->get('/login');
        self::assertSame(200, $r->status);
        self::assertStringContainsString('name="_csrf"', $r->body);
        self::assertStringContainsString('name="password"', $r->body);
    }

    public function testCorrectPasswordGrantsAccess(): void
    {
        $this->loginAsAdmin();
        self::assertSame(1, $this->session->regenerations, 'Session-ID nach Login erneuern');
        $r = $this->get('/');
        self::assertSame(200, $r->status);
        self::assertStringContainsString('Neuen Rahmen anlegen', $r->body);
        // Angemeldet -> /login leitet auf Übersicht
        self::assertSame('/', $this->get('/login')->header('Location'));
    }

    public function testWrongPasswordShowsError(): void
    {
        $r = $this->post('/login', ['username' => self::ADMIN_USER, 'password' => 'falsch']);
        self::assertSame(401, $r->status);
        self::assertStringContainsString('Benutzername oder Passwort falsch', $r->body);
        self::assertSame('/login', $this->get('/')->header('Location'));
    }

    public function testUnknownUserShowsSameError(): void
    {
        $r = $this->post('/login', ['username' => 'nobody', 'password' => self::ADMIN_PASSWORD]);
        self::assertSame(401, $r->status);
        self::assertStringContainsString('Benutzername oder Passwort falsch', $r->body);
    }

    public function testLockedAfterFiveFailuresEvenWithCorrectPassword(): void
    {
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(401, $this->post('/login', ['username' => self::ADMIN_USER, 'password' => 'falsch' . $i])->status);
        }
        $r = $this->post('/login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASSWORD]);
        self::assertSame(429, $r->status);
        self::assertStringContainsString('Zu viele Fehlversuche', $r->body);
        self::assertNull($this->session->get('user_id'));

        // Andere IP ist nicht betroffen
        $r = $this->post('/login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASSWORD], [], '192.0.2.99');
        self::assertSame(303, $r->status);
    }

    public function testLockExpiresAfter15Minutes(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => self::ADMIN_USER, 'password' => 'falsch']);
        }
        $this->clock->advance('+14 minutes');
        self::assertSame(429, $this->post('/login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASSWORD])->status);
        $this->clock->advance('+2 minutes');
        self::assertSame(303, $this->post('/login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASSWORD])->status);
    }

    public function testLockLasts15MinutesAfterFifthFailure(): void
    {
        // Fehlversuche über 14 Minuten verteilt: Sperre gilt 15 min ab dem 5. Fehlversuch
        foreach (['09:00', '09:01', '09:02', '09:03', '09:14'] as $t) {
            $this->clock->set("2026-11-10 $t:00");
            self::assertSame(401, $this->post('/login', ['username' => self::ADMIN_USER, 'password' => 'falsch'])->status);
        }
        $this->clock->set('2026-11-10 09:20:00');
        self::assertSame(429, $this->post('/login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASSWORD])->status);
        $this->clock->set('2026-11-10 09:28:59');
        self::assertSame(429, $this->post('/login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASSWORD])->status);
        $this->clock->set('2026-11-10 09:29:01');
        self::assertSame(303, $this->post('/login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASSWORD])->status);
    }

    public function testFiveFailuresSpreadOver16MinutesDoNotLock(): void
    {
        foreach (['09:00', '09:04', '09:08', '09:12', '09:16'] as $t) {
            $this->clock->set("2026-11-10 $t:00");
            self::assertSame(401, $this->post('/login', ['username' => self::ADMIN_USER, 'password' => 'falsch'])->status);
        }
        self::assertSame(303, $this->post('/login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASSWORD])->status);
    }

    public function testLogout(): void
    {
        $this->loginAsAdmin();
        $r = $this->post('/logout');
        self::assertSame(303, $r->status);
        self::assertSame('/login', $r->header('Location'));
        self::assertNull($this->session->get('user_id'));
        self::assertSame('/login', $this->get('/')->header('Location'));
    }

    public function testPostWithoutCsrfTokenIs403(): void
    {
        $this->loginAsAdmin();
        $r = $this->request('POST', '/frames', ['name' => 'Büro']);
        self::assertSame(403, $r->status);
        $r = $this->request('POST', '/frames', ['name' => 'Büro', Csrf::FIELD => 'falsch']);
        self::assertSame(403, $r->status);
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM frames'));
        $r = $this->request('POST', '/logout');
        self::assertSame(403, $r->status);
        self::assertNotNull($this->session->get('user_id'));
    }

    public function testLoginWithoutCsrfTokenIs403(): void
    {
        $r = $this->request('POST', '/login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASSWORD]);
        self::assertSame(403, $r->status);
        self::assertNull($this->session->get('user_id'));
    }

    public function testIdleTimeoutAfter60Minutes(): void
    {
        $this->loginAsAdmin();
        $this->clock->advance('+59 minutes');
        self::assertSame(200, $this->get('/')->status, 'innerhalb 60 min aktiv');
        $this->clock->advance('+59 minutes');
        self::assertSame(200, $this->get('/')->status, 'Aktivität verlängert die Sitzung');
        $this->clock->advance('+61 minutes');
        $r = $this->get('/');
        self::assertSame(303, $r->status);
        self::assertSame('/login', $r->header('Location'));
        self::assertNull($this->session->get('user_id'));
    }
}
