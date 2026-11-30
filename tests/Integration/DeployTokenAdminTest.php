<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PicPakFeeder\App;
use PicPakFeeder\Config;
use PicPakFeeder\Deploy\DeploySettings;
use PicPakFeeder\Deploy\DeployTokenStore;

/** Spec 010 – Deploy-Token in der Admin-Oberfläche: erzeugen (Einmal-Anzeige), nur Hash gespeichert, widerrufen. */
final class DeployTokenAdminTest extends IntegrationTestCase
{
    private string $tokenFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tokenFile = $this->storageDir . '/deploy-token.json';
        $settings = new DeploySettings($this->tokenFile, $this->storageDir . '/VERSION', PPF_ROOT . '/migrations');
        $this->app = new App(Config::fromArray($this->appConfig()), $this->clock, $this->pdo, $this->store, $settings);
    }

    private function createToken(): string
    {
        $r = $this->post('/deploy/token');
        self::assertSame(200, $r->status);
        self::assertSame('no-store', $r->header('Cache-Control'));
        self::assertSame(1, preg_match('#id="deploy-token"[^>]*>(ppd_[A-Za-z0-9_-]{43})<#', $r->body, $m), 'Token nicht in der Antwort');
        return $m[1];
    }

    public function testRequiresLogin(): void
    {
        $r = $this->get('/deploy');
        self::assertSame(303, $r->status);
        self::assertSame('/login', $r->header('Location'));
        $r = $this->request('POST', '/deploy/token');
        self::assertSame(303, $r->status);
        self::assertFileDoesNotExist($this->tokenFile);
    }

    public function testCreateShowsTokenOnceAndStoresOnlyHash(): void
    {
        $this->loginAsAdmin();
        self::assertStringContainsString('id="deploy-token-missing"', $this->get('/deploy')->body);

        $token = $this->createToken();
        self::assertFileExists($this->tokenFile);
        $stored = (string) file_get_contents($this->tokenFile);
        self::assertStringNotContainsString($token, $stored);
        self::assertStringContainsString(hash('sha256', $token), $stored);
        self::assertSame(0600, fileperms($this->tokenFile) & 0777);
        self::assertTrue((new DeployTokenStore($this->tokenFile))->verify($token));

        $page = $this->get('/deploy')->body;
        self::assertStringNotContainsString($token, $page);
        self::assertStringContainsString(substr($token, 0, 8) . '…', $page);
    }

    public function testRegenerateInvalidatesOldToken(): void
    {
        $this->loginAsAdmin();
        $old = $this->createToken();
        $new = $this->createToken();
        self::assertNotSame($old, $new);
        $store = new DeployTokenStore($this->tokenFile);
        self::assertFalse($store->verify($old));
        self::assertTrue($store->verify($new));
    }

    public function testRevoke(): void
    {
        $this->loginAsAdmin();
        $token = $this->createToken();
        $r = $this->post('/deploy/token/revoke');
        self::assertSame(303, $r->status);
        self::assertSame('/deploy', $r->header('Location'));
        self::assertFileDoesNotExist($this->tokenFile);
        self::assertFalse((new DeployTokenStore($this->tokenFile))->verify($token));
    }

    public function testCsrfRequired(): void
    {
        $this->loginAsAdmin();
        $r = $this->request('POST', '/deploy/token');
        self::assertSame(403, $r->status);
        self::assertFileDoesNotExist($this->tokenFile);
    }
}
