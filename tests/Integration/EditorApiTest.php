<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PicPakFeeder\Db\UserRepository;
use PicPakFeeder\Image\FramePacker;
use PicPakFeeder\Image\TileSet;

/** T006 – Editor-API: Kachelstand laden/speichern, neues Bild, Upload/Neu-aufbereiten (contracts/editor-api.md). */
final class EditorApiTest extends IntegrationTestCase
{
    private static function white(): string
    {
        return str_repeat("\x55", 100);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    private function frameCodes(string $id): string
    {
        return FramePacker::unpack((string) file_get_contents($this->storageDir . '/frames/' . $id . '.bin'));
    }

    /** @param array<mixed> $data */
    private static function decodeState(array $data): TileSet
    {
        self::assertIsArray($data['tiles']);
        self::assertIsString($data['map']);
        $tiles = array_map(static fn (string $t): string => (string) base64_decode($t, true), $data['tiles']);
        return new TileSet($tiles, TileSet::decodeMap((string) base64_decode($data['map'], true)));
    }

    /** @param list<string> $tiles @param list<int> $map @return array{tiles: list<string>, map: string} */
    private static function body(array $tiles, array $map): array
    {
        return ['tiles' => array_map('base64_encode', $tiles), 'map' => base64_encode(TileSet::encodeMap($map))];
    }

    public function testUploadCreatesTiles(): void
    {
        $id = $this->uploadImage('corners.png', 'crop', 'none');
        $row = $this->imageRow($id);
        self::assertSame(0, (int) $row['edited']);
        self::assertNotNull($row['tileset']);
        self::assertSame(600, strlen((string) $row['tilemap']));
        $set = TileSet::fromBlobs((string) $row['tileset'], (string) $row['tilemap']);
        self::assertSame($this->frameCodes($id), $set->compose());
    }

    public function testGetTilesJsonFormat(): void
    {
        $id = $this->uploadImage('corners.png', 'crop', 'none');
        $r = $this->get('/images/' . $id . '/tiles.json');
        $data = self::json($r);
        self::assertSame(['tiles', 'map', 'edited', 'etag'], array_keys($data));
        self::assertFalse($data['edited']);
        self::assertSame($this->imageRow($id)['frame_sha256'], $data['etag']);
        foreach ($data['tiles'] as $t) {
            self::assertSame(100, strlen((string) base64_decode($t, true)));
        }
        self::assertSame(600, strlen((string) base64_decode($data['map'], true)));
        self::assertSame($this->frameCodes($id), self::decodeState($data)->compose());
        self::assertSame('no-store', $r->header('Cache-Control'));
    }

    public function testGetTilesJsonIsLazyForOldImages(): void
    {
        $id = $this->uploadImage('tiny.png');
        $this->pdo->prepare('UPDATE images SET tileset = NULL, tilemap = NULL WHERE public_id = ?')->execute([$id]);
        $data = self::json($this->get('/images/' . $id . '/tiles.json'));
        self::assertSame($this->frameCodes($id), self::decodeState($data)->compose());
        $row = $this->imageRow($id);
        self::assertNotNull($row['tileset'], 'lazy erzeugter Stand wird gespeichert');
        self::assertSame(0, (int) $row['edited']);
    }

    public function testForeignOrUnknownImageIs404(): void
    {
        $id = $this->uploadImage('tiny.png');
        $other = (new UserRepository($this->pdo))->create('zweiter', 'x', $this->clock->now());
        $this->pdo->prepare('UPDATE images SET owner_id = ? WHERE public_id = ?')->execute([$other, $id]);

        self::assertSame(404, $this->get('/images/' . $id . '/tiles.json')->status);
        self::assertSame(404, $this->get('/images/' . $id . '/edit')->status);
        self::assertSame(404, $this->postJson('/images/' . $id . '/tiles', self::body([self::white()], array_fill(0, 300, 0)))->status);
        self::assertSame(404, $this->get('/images/AAAAAAAAAAAAAAAAAAAAAA/tiles.json')->status);
    }

    public function testEditorRequiresLogin(): void
    {
        $id = $this->uploadImage('tiny.png');
        $this->session->destroy();
        self::assertSame(303, $this->get('/images/' . $id . '/edit')->status);
        $r = $this->get('/images/' . $id . '/tiles.json');
        self::assertSame(401, $r->status);
        self::assertSame(['error' => 'login_required'], json_decode($r->body, true));
    }

    public function testEditPage(): void
    {
        $id = $this->uploadImage('tiny.png');
        if (!is_file(PPF_ROOT . '/templates/images/edit.php')) {
            self::markTestSkipped('templates/images/edit.php noch nicht vorhanden');
        }
        $r = $this->get('/images/' . $id . '/edit');
        self::assertSame(200, $r->status);
    }

    public function testSaveNormalizesAndRegeneratesFrame(): void
    {
        $id = $this->uploadImage('landscape.jpg');
        $f = $this->createFrame('Büro');
        $this->post('/frames/' . $f['public_id'] . '/playlist', ['action' => 'add', 'image' => $id]);
        $before = $this->device($f['key']);
        self::assertSame(200, $before->status);
        $oldEtag = (string) $before->header('ETag');

        // Unnormalisiert: ungenutzte Kachel (Index 0), doppelte Kachel (1 und 3)
        $red = str_repeat("\xFF", 100);
        $dot = self::white();
        $dot[0] = "\x15"; // Pixel 0 schwarz
        $map = array_fill(0, 300, 1);
        $map[0] = 2;
        $map[299] = 3;
        $r = $this->postJson('/images/' . $id . '/tiles', self::body([$red, self::white(), $dot, self::white()], $map));
        $data = self::json($r);
        self::assertTrue($data['edited']);
        $set = self::decodeState($data);
        self::assertSame([$dot, self::white()], $set->tiles);
        self::assertSame(array_replace(array_fill(0, 300, 1), [0 => 0]), $set->map);

        $row = $this->imageRow($id);
        self::assertSame(1, (int) $row['edited']);
        self::assertSame($row['frame_sha256'], $data['etag']);
        self::assertNotSame(trim($oldEtag, '"'), $data['etag']);
        $frame = (string) file_get_contents($this->storageDir . '/frames/' . $id . '.bin');
        self::assertSame(hash('sha256', $frame), $row['frame_sha256']);
        self::assertSame($set->compose(), FramePacker::unpack($frame));
        self::assertSame(0, ord(FramePacker::unpack($frame)[0]));
        self::assertSame($set->tilesetBlob(), $row['tileset']);

        // Vorschau neu: Pixel (0,0) schwarz, (1,0) weiß
        $png = imagecreatefromstring((string) file_get_contents($this->storageDir . '/previews/' . $id . '.png'));
        self::assertInstanceOf(\GdImage::class, $png);
        self::assertSame(0, imagecolorat($png, 0, 0));
        self::assertSame(1, imagecolorat($png, 1, 0));

        // Rahmen bekommt das neue Bild
        $after = $this->device($f['key'], ['If-None-Match' => $oldEtag]);
        self::assertSame(200, $after->status);
        self::assertSame('"' . $data['etag'] . '"', $after->header('ETag'));
        self::assertSame($frame, $after->body);

        // GET liefert denselben Stand
        self::assertSame($data, self::json($this->get('/images/' . $id . '/tiles.json')));
    }

    /** @return iterable<string, array{0: mixed, 1: string}> */
    public static function invalidBodies(): iterable
    {
        $map = base64_encode(str_repeat("\0", 600));
        $w = base64_encode(str_repeat("\x55", 100));
        yield 'keine Kacheln' => [['tiles' => [], 'map' => $map], 'invalid_tiles'];
        yield 'tiles fehlt' => [['map' => $map], 'invalid_tiles'];
        yield 'Kachel 99 Byte' => [['tiles' => [base64_encode(str_repeat("\0", 99))], 'map' => $map], 'invalid_tiles'];
        yield 'Kachel kein base64' => [['tiles' => ['%%%'], 'map' => $map], 'invalid_tiles'];
        yield 'Kachel kein String' => [['tiles' => [17], 'map' => $map], 'invalid_tiles'];
        yield '301 Kacheln' => [['tiles' => array_fill(0, 301, $w), 'map' => $map], 'invalid_tiles'];
        yield 'map fehlt' => [['tiles' => [$w]], 'invalid_map'];
        yield 'map 598 Byte' => [['tiles' => [$w], 'map' => base64_encode(str_repeat("\0", 598))], 'invalid_map'];
        yield 'Index zu groß' => [['tiles' => [$w], 'map' => base64_encode("\x01\x00" . str_repeat("\0", 598))], 'invalid_map'];
        yield 'kein JSON' => ['{nope', 'invalid_json'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidBodies')]
    public function testSaveValidation(mixed $body, string $error): void
    {
        $id = $this->uploadImage('tiny.png');
        $before = $this->imageRow($id);
        $r = $this->postJson('/images/' . $id . '/tiles', $body);
        $data = self::json($r, $error === 'invalid_json' ? 400 : 422);
        self::assertSame($error, $data['error']);
        $after = $this->imageRow($id);
        self::assertSame($before['frame_sha256'], $after['frame_sha256']);
        self::assertSame(0, (int) $after['edited']);
    }

    public function testBodyTooLarge(): void
    {
        $id = $this->uploadImage('tiny.png');
        $r = $this->postJson('/images/' . $id . '/tiles', str_repeat(' ', 65537));
        self::assertSame(413, $r->status);
        self::assertSame(['error' => 'too_large'], json_decode($r->body, true));
    }

    public function testCsrfRequired(): void
    {
        $id = $this->uploadImage('tiny.png');
        $body = self::body([self::white()], array_fill(0, 300, 0));
        self::assertSame(403, $this->postJson('/images/' . $id . '/tiles', $body, false)->status);
        $r = $this->request('POST', '/images/' . $id . '/tiles', [], ['X-CSRF-Token' => 'falsch'], [], '203.0.113.5', json_encode($body));
        self::assertSame(403, $r->status);
        self::assertSame(0, (int) $this->imageRow($id)['edited']);
        self::assertSame(403, $this->request('POST', '/images/new')->status);
    }

    public function testNewBlankImage(): void
    {
        $r = $this->post('/images/new');
        self::assertSame(303, $r->status);
        $ids = $this->imageIds();
        self::assertCount(1, $ids);
        $id = $ids[0];
        self::assertSame('/images/' . $id . '/edit', $r->header('Location'));
        $row = $this->imageRow($id);
        self::assertStringStartsWith('Neues Bild', $row['title']);
        self::assertSame(0, (int) $row['edited']);
        self::assertSame(str_repeat("\1", 120000), $this->frameCodes($id));
        self::assertFileExists($this->storageDir . '/originals/' . $id);
        self::assertFileExists($this->storageDir . '/previews/' . $id . '.png');

        $data = self::json($this->get('/images/' . $id . '/tiles.json'));
        self::assertSame([base64_encode(self::white())], $data['tiles']);
        self::assertSame(base64_encode(str_repeat("\0", 600)), $data['map']);

        // Neu aufbereiten aus dem Original liefert wieder weiß
        $this->post('/images/' . $id . '/settings', ['fit_mode' => 'crop', 'dither' => 'atkinson']);
        self::assertSame(str_repeat("\1", 120000), $this->frameCodes($id));
    }

    public function testReconvertEditedImageNeedsConfirmation(): void
    {
        $id = $this->uploadImage('portrait.jpg');
        $data = self::json($this->postJson('/images/' . $id . '/tiles', self::body([self::white()], array_fill(0, 300, 0))));
        $edited = $this->imageRow($id);
        self::assertSame(1, (int) $edited['edited']);

        // ohne Bestätigung: abgelehnt, nichts geändert
        $this->session->remove('flash');
        $r = $this->post('/images/' . $id . '/settings', ['fit_mode' => 'contain', 'dither' => 'none']);
        self::assertSame(303, $r->status);
        self::assertStringStartsWith('error:', implode('', $this->flashMessages()));
        $row = $this->imageRow($id);
        self::assertSame($data['etag'], $row['frame_sha256']);
        self::assertSame('crop', $row['fit_mode']);
        self::assertSame(1, (int) $row['edited']);
        self::assertSame(str_repeat("\1", 120000), $this->frameCodes($id));

        // mit Bestätigung: neu aufbereitet, edited=0, Kacheln passen zum Frame
        $r = $this->post('/images/' . $id . '/settings', ['fit_mode' => 'contain', 'dither' => 'none', 'confirm' => '1']);
        self::assertSame(303, $r->status);
        $row = $this->imageRow($id);
        self::assertSame(0, (int) $row['edited']);
        self::assertSame('none', $row['dither']);
        self::assertSame('crop', $row['fit_mode']);   // Spec 005: Ausschnitt bleibt, nur Dithering ändert sich
        self::assertNotSame($data['etag'], $row['frame_sha256']);
        $set = TileSet::fromBlobs((string) $row['tileset'], (string) $row['tilemap']);
        self::assertSame($this->frameCodes($id), $set->compose());
    }

    public function testReconvertUneditedImageNeedsNoConfirmation(): void
    {
        $id = $this->uploadGradient();
        $before = $this->imageRow($id);
        $this->post('/images/' . $id . '/settings', ['fit_mode' => 'contain', 'dither' => 'none']);
        $row = $this->imageRow($id);
        self::assertNotSame($before['frame_sha256'], $row['frame_sha256']);
        $set = TileSet::fromBlobs((string) $row['tileset'], (string) $row['tilemap']);
        self::assertSame($this->frameCodes($id), $set->compose());
    }

    public function testIndexShowsEditorLinksAndBadge(): void
    {
        $id = $this->uploadImage('tiny.png');
        $page = $this->get('/images')->body;
        self::assertStringContainsString('href="/images/' . $id . '/edit"', $page);
        self::assertStringContainsString('action="/images/new"', $page);
        self::assertStringNotContainsString('badge-edited', $page);
        self::assertStringNotContainsString('name="confirm"', $page);

        $this->postJson('/images/' . $id . '/tiles', self::body([self::white()], array_fill(0, 300, 0)));
        $page = $this->get('/images')->body;
        self::assertStringContainsString('badge-edited', $page);
        self::assertStringContainsString('name="confirm"', $page);
    }
}
