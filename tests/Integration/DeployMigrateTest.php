<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PicPakFeeder\App;
use PicPakFeeder\Config;
use PicPakFeeder\Db\Database;
use PicPakFeeder\Deploy\DeploySettings;
use PicPakFeeder\Deploy\DeployTokenStore;
use PicPakFeeder\Http\Request;
use PicPakFeeder\Http\Response;

/**
 * Spec 010 – POST /internal/deploy/v1/migrate (contracts/deploy-api.md): kein Token, falscher Token, richtiger Token,
 * Idempotenz, Sperre, Drosselung, Fehler ohne Details.
 */
final class DeployMigrateTest extends IntegrationTestCase
{
    private const PATH = '/internal/deploy/v1/migrate';
    private const PROBE = '999_deploy_probe.sql';
    private const BROKEN = '998_deploy_broken.sql';

    private string $deployDir;
    private string $migrationsDir;
    private DeploySettings $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->deployDir = $this->storageDir . '/deploy';
        $this->migrationsDir = $this->deployDir . '/migrations';
        mkdir($this->migrationsDir, 0750, true);
        foreach (glob(PPF_ROOT . '/migrations/*.sql') ?: [] as $file) {
            copy($file, $this->migrationsDir . '/' . basename($file));
        }
        file_put_contents($this->deployDir . '/VERSION', "0123456789abcdef0123456789abcdef01234567\n");
        $this->settings = new DeploySettings(
            $this->storageDir . '/deploy-token.json',
            $this->deployDir . '/VERSION',
            $this->migrationsDir,
        );
        $this->app = new App(Config::fromArray($this->appConfig()), $this->clock, $this->pdo, $this->store, $this->settings);
        $this->cleanupProbe();
    }

    protected function tearDown(): void
    {
        $this->cleanupProbe();
        parent::tearDown();
    }

    private function cleanupProbe(): void
    {
        $this->pdo->exec('DROP TABLE IF EXISTS deploy_probe');
        $this->pdo->prepare('DELETE FROM schema_migrations WHERE name IN (?, ?)')->execute([self::PROBE, self::BROKEN]);
    }

    private function token(): string
    {
        return (new DeployTokenStore($this->settings->tokenFile))->create($this->clock->now());
    }

    private function migrate(?string $token, string $method = 'POST', string $ip = '192.0.2.50'): Response
    {
        $headers = $token === null ? [] : ['Authorization' => 'Bearer ' . $token];
        return $this->app->handle(new Request($method, self::PATH, [], [], $headers, [], $ip), $this->session);
    }

    /** Die 404 muss exakt der Antwort für eine unbekannte URL entsprechen. */
    private function assertLooksLikeUnknownUrl(Response $r): void
    {
        $unknown = $this->app->handle(new Request('POST', '/internal/deploy/v1/unknown', [], [], [], [], '192.0.2.99'), $this->session);
        self::assertSame(404, $unknown->status);
        self::assertSame($unknown->status, $r->status);
        self::assertSame($unknown->body, $r->body);
        self::assertEquals($unknown->headers, $r->headers);
    }

    private function failures(string $ip): int
    {
        return $this->countRows('SELECT COUNT(*) FROM login_attempts WHERE ip = ?', [$ip]);
    }

    public function testWithoutTokenLooksLikeUnknownUrl(): void
    {
        $this->token();
        $r = $this->migrate(null);
        $this->assertLooksLikeUnknownUrl($r);
        self::assertSame(1, $this->failures('192.0.2.50'));
    }

    public function testWrongTokenLooksLikeUnknownUrl(): void
    {
        $this->token();
        $r = $this->migrate('ppd_' . str_repeat('A', 43));
        $this->assertLooksLikeUnknownUrl($r);
        self::assertSame(1, $this->failures('192.0.2.50'));
    }

    public function testNoTokenConfiguredLooksLikeUnknownUrl(): void
    {
        $r = $this->migrate('ppd_' . str_repeat('B', 43));
        $this->assertLooksLikeUnknownUrl($r);
    }

    public function testOtherMethodsLookLikeUnknownUrl(): void
    {
        $token = $this->token();
        foreach (['GET', 'PUT', 'DELETE', 'HEAD'] as $method) {
            $this->assertLooksLikeUnknownUrl($this->migrate($token, $method));
        }
    }

    public function testRevokedTokenIsRejected(): void
    {
        $token = $this->token();
        (new DeployTokenStore($this->settings->tokenFile))->revoke();
        $this->assertLooksLikeUnknownUrl($this->migrate($token));
    }

    public function testValidTokenReportsStateAndVersion(): void
    {
        $token = $this->token();
        $data = self::json($this->migrate($token));
        self::assertSame([], $data['applied']);
        $files = array_map('basename', glob(PPF_ROOT . '/migrations/*.sql') ?: []);
        sort($files, SORT_STRING);
        self::assertSame(end($files), $data['schema_version']);
        self::assertSame('0123456789abcdef0123456789abcdef01234567', $data['app_version']);
        self::assertSame(0, $this->failures('192.0.2.50'));
    }

    public function testMigrationsAreAppliedOnceIdempotent(): void
    {
        $token = $this->token();
        file_put_contents($this->migrationsDir . '/' . self::PROBE,
            "-- Testmigration\nCREATE TABLE deploy_probe (id INT PRIMARY KEY) ENGINE=InnoDB;\nINSERT INTO deploy_probe (id) VALUES (1);\n");

        $first = $this->migrate($token);
        self::assertSame('no-store', $first->header('Cache-Control'));
        $data = self::json($first);
        self::assertSame([self::PROBE], $data['applied']);
        self::assertSame(self::PROBE, $data['schema_version']);

        $second = self::json($this->migrate($token));
        self::assertSame([], $second['applied']);
        self::assertSame(self::PROBE, $second['schema_version']);
        self::assertSame(1, $this->countRows('SELECT COUNT(*) FROM deploy_probe'));
    }

    public function testParallelRunIsLocked(): void
    {
        $token = $this->token();
        $other = Database::connect(Config::load());
        $other->query("SELECT GET_LOCK(CONCAT('ppf_migrate:', DATABASE()), 0)")->fetchColumn();
        try {
            $r = $this->migrate($token);
            self::assertSame(['error' => 'locked'], self::json($r, 409));
            self::assertSame('10', $r->header('Retry-After'));
        } finally {
            $other->query("SELECT RELEASE_LOCK(CONCAT('ppf_migrate:', DATABASE()))")->fetchColumn();
        }
        self::json($this->migrate($token));
    }

    public function testThrottleBlocksEvenValidToken(): void
    {
        $token = $this->token();
        for ($i = 0; $i < 5; $i++) {
            $this->migrate('ppd_' . str_repeat('C', 43), 'POST', '192.0.2.77');
        }
        $this->assertLooksLikeUnknownUrl($this->migrate($token, 'POST', '192.0.2.77'));
        // andere IP unberührt
        self::json($this->migrate($token, 'POST', '192.0.2.78'));
        // nach Ablauf des Fensters wieder frei
        $this->clock->advance('+16 minutes');
        self::json($this->migrate($token, 'POST', '192.0.2.77'));
    }

    public function testFailureRevealsNoDetails(): void
    {
        $token = $this->token();
        file_put_contents($this->migrationsDir . '/' . self::BROKEN, "SELEKT kaputt FROM nirgends;\n");
        $r = $this->migrate($token);
        self::assertSame(['error' => 'migration_failed'], self::json($r, 500));
        self::assertStringNotContainsStringIgnoringCase('SQL', $r->body);
        self::assertStringNotContainsString('kaputt', $r->body);
        // Sperre wurde trotz Fehler freigegeben
        unlink($this->migrationsDir . '/' . self::BROKEN);
        self::json($this->migrate($token));
    }
}
