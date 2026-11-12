<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PicPakFeeder\Auth\AdminAuth;
use PicPakFeeder\Db\UserRepository;
use PicPakFeeder\Http\Response;

/** T009 – Globaler Kachel-Pool (max. 16, contracts/editor-api.md, US4). */
final class PoolApiTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    private static function tile(int $n): string
    {
        // 100 Byte, für jedes n verschieden
        return str_repeat("\x55", 98) . pack('n', $n);
    }

    private function add(string $tile): Response
    {
        return $this->postJson('/pool', ['tile' => base64_encode($tile)]);
    }

    public function testEmptyPool(): void
    {
        self::assertSame([], self::json($this->get('/pool.json')));
    }

    public function testAddAndList(): void
    {
        self::assertSame(['slot' => 1], self::json($this->add(self::tile(1)), 201));
        self::assertSame(['slot' => 2], self::json($this->add(self::tile(2)), 201));
        self::assertSame([
            ['slot' => 1, 'tile' => base64_encode(self::tile(1))],
            ['slot' => 2, 'tile' => base64_encode(self::tile(2))],
        ], self::json($this->get('/pool.json')));
    }

    public function testDuplicateReturnsExistingSlot(): void
    {
        self::json($this->add(self::tile(1)), 201);
        self::json($this->add(self::tile(2)), 201);
        self::assertSame(['slot' => 2], self::json($this->add(self::tile(2)), 200));
        self::assertCount(2, self::json($this->get('/pool.json')));
    }

    public function testSeventeenthIsRejected(): void
    {
        for ($i = 1; $i <= 16; $i++) {
            self::assertSame(['slot' => $i], self::json($this->add(self::tile($i)), 201));
        }
        $data = self::json($this->add(self::tile(17)), 409);
        self::assertSame('pool_full', $data['error']);
        self::assertSame('Pool ist voll (16). Bitte zuerst eine Kachel löschen.', $data['message']);
        // vorhandene Kachel geht trotzdem (Duplikat)
        self::assertSame(['slot' => 5], self::json($this->add(self::tile(5)), 200));
        self::assertCount(16, self::json($this->get('/pool.json')));
    }

    public function testDeleteFreesSlot(): void
    {
        for ($i = 1; $i <= 16; $i++) {
            $this->add(self::tile($i));
        }
        self::assertSame(['ok' => true], self::json($this->postJson('/pool/7/delete', [])));
        self::assertCount(15, self::json($this->get('/pool.json')));
        // freier Platz wird wiederverwendet
        self::assertSame(['slot' => 7], self::json($this->add(self::tile(99)), 201));
    }

    public function testDeleteUnknownSlot(): void
    {
        self::assertSame('not_found', self::json($this->postJson('/pool/3/delete', []), 404)['error']);
        self::assertSame(404, $this->postJson('/pool/17/delete', [])->status);
        self::assertSame(404, $this->postJson('/pool/abc/delete', [])->status);
    }

    public function testDeleteAcceptsFormCsrf(): void
    {
        $this->add(self::tile(1));
        self::assertSame(200, $this->post('/pool/1/delete')->status);
        self::assertSame([], self::json($this->get('/pool.json')));
    }

    /** @return iterable<string, array{0: mixed}> */
    public static function invalidTiles(): iterable
    {
        yield 'fehlt' => [[]];
        yield 'zu kurz' => [['tile' => base64_encode(str_repeat("\0", 99))]];
        yield 'kein base64' => [['tile' => '***']];
        yield 'kein String' => [['tile' => [1, 2]]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidTiles')]
    public function testInvalidTileRejected(array $body): void
    {
        self::assertSame('invalid_tiles', self::json($this->postJson('/pool', $body), 422)['error']);
        self::assertSame([], self::json($this->get('/pool.json')));
    }

    public function testCsrfRequired(): void
    {
        self::assertSame(403, $this->postJson('/pool', ['tile' => base64_encode(self::tile(1))], false)->status);
        $this->add(self::tile(1));
        self::assertSame(403, $this->postJson('/pool/1/delete', [], false)->status);
        self::assertCount(1, self::json($this->get('/pool.json')));
    }

    public function testOwnersAreSeparated(): void
    {
        $this->add(self::tile(1));
        $this->add(self::tile(2));
        $otherId = (new UserRepository($this->pdo))->create('zweiter', AdminAuth::hashPassword('pw'), $this->clock->now());
        $this->session->destroy();
        self::assertSame(303, $this->post('/login', ['username' => 'zweiter', 'password' => 'pw'])->status);

        self::assertSame([], self::json($this->get('/pool.json')));
        self::assertSame(['slot' => 1], self::json($this->add(self::tile(2)), 201));
        self::assertSame(404, $this->postJson('/pool/2/delete', [])->status);
        self::assertSame(2, $this->countRows('SELECT COUNT(*) FROM pool_tiles WHERE owner_id <> ?', [$otherId]));
    }

    public function testRequiresLogin(): void
    {
        $this->session->destroy();
        self::assertSame(401, $this->get('/pool.json')->status);
    }
}
