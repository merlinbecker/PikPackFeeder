<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PicPakFeeder\Db\UserRepository;
use PicPakFeeder\Image\TileSet;

/** T017 – Bilder duplizieren, umbenennen, im Editor „als Kopie speichern" (spec 005, User Story 5). */
final class ImageCopyTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    /** @return list<string> */
    private function files(string $id): array
    {
        return [
            $this->storageDir . '/originals/' . $id,
            $this->storageDir . '/frames/' . $id . '.bin',
            $this->storageDir . '/previews/' . $id . '.png',
        ];
    }

    /** Dupliziert und liefert die neue public_id. */
    private function duplicate(string $id): string
    {
        $before = $this->imageIds();
        $r = $this->post('/images/' . $id . '/duplicate');
        self::assertSame(303, $r->status, $r->body);
        $new = array_values(array_diff($this->imageIds(), $before));
        self::assertCount(1, $new, 'Duplizieren hat kein Bild angelegt: ' . implode(' | ', $this->flashMessages()));
        self::assertSame('/images#img-' . $new[0], $r->header('Location'));
        return $new[0];
    }

    private function makeForeign(string $id): void
    {
        $other = (new UserRepository($this->pdo))->create('zweiter', 'x', $this->clock->now());
        $this->pdo->prepare('UPDATE images SET owner_id = ? WHERE public_id = ?')->execute([$other, $id]);
    }

    /** @param list<int> $map @param list<string> $tiles @return array<string, mixed> */
    private static function body(array $tiles, array $map): array
    {
        return ['tiles' => array_map('base64_encode', $tiles), 'map' => base64_encode(TileSet::encodeMap($map))];
    }

    private static function white(): string
    {
        return str_repeat("\x55", 100);
    }

    // ------------------------------------------------------------------ Duplizieren

    public function testDuplicateCopiesEverything(): void
    {
        $src = $this->uploadImage('landscape.jpg', 'crop', 'none');
        // Quelle bearbeiten, damit edited=1 und eigener Kachelstand übernommen werden
        $dot = self::white();
        $dot[0] = "\x15";
        $map = array_fill(0, 300, 0);
        $map[5] = 1;
        self::json($this->postJson('/images/' . $src . '/tiles', self::body([self::white(), $dot], $map)));
        $f = $this->createFrame('Küche');
        $this->post('/frames/' . $f['public_id'] . '/playlist', ['action' => 'add', 'image' => $src]);
        $this->clock->advance('+1 minute');

        $this->session->remove('flash');
        $copy = $this->duplicate($src);
        self::assertNotSame($src, $copy);
        self::assertContains('ok: Kopie angelegt.', $this->flashMessages());

        $a = $this->imageRow($src);
        $b = $this->imageRow($copy);
        self::assertSame($a['title'] . ' (Kopie)', $b['title']);
        foreach (['owner_id', 'original_mime', 'original_bytes', 'original_width', 'original_height', 'fit_mode', 'dither',
            'crop_x', 'crop_y', 'crop_w', 'crop_h', 'frame_sha256', 'pipeline_version', 'tileset', 'tilemap', 'edited'] as $col) {
            self::assertSame($a[$col], $b[$col], $col);
        }
        self::assertSame(1, (int) $b['edited']);
        self::assertNotSame($a['created_at'], $b['created_at']);

        // Dateien vorhanden, gleicher Inhalt
        foreach (array_map(null, $this->files($src), $this->files($copy)) as [$fa, $fb]) {
            self::assertFileExists($fb);
            self::assertSame(file_get_contents($fa), file_get_contents($fb));
        }
        // keine Playlist-Einträge für die Kopie
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM playlist_entries WHERE image_id = ?', [$b['id']]));
        self::assertSame(1, $this->countRows('SELECT COUNT(*) FROM playlist_entries WHERE image_id = ?', [$a['id']]));

        // Bibliothek zeigt die Kopie
        $page = $this->get('/images');
        self::assertStringContainsString('id="img-' . $copy . '"', $page->body);
    }

    public function testDuplicateFilesAreIndependent(): void
    {
        $src = $this->uploadImage('tiny.png');
        $copy = $this->duplicate($src);
        $r = $this->post('/images/' . $copy . '/delete');
        self::assertSame(303, $r->status);
        foreach ($this->files($src) as $file) {
            self::assertFileExists($file);
        }
        self::assertSame(200, $this->get('/images/' . $src . '/preview.png')->status);

        // umgekehrt: Quelle löschen, zweite Kopie bleibt
        $copy2 = $this->duplicate($src);
        $this->post('/images/' . $src . '/delete');
        foreach ($this->files($copy2) as $file) {
            self::assertFileExists($file);
        }
    }

    public function testDuplicateTitleIsTruncated(): void
    {
        $src = $this->uploadImage('tiny.png');
        $long = str_repeat('ä', 125);
        $this->pdo->prepare('UPDATE images SET title = ? WHERE public_id = ?')->execute([$long, $src]);
        $copy = $this->duplicate($src);
        $title = (string) $this->imageRow($copy)['title'];
        self::assertSame(128, mb_strlen($title));
        self::assertSame(mb_substr($long . ' (Kopie)', 0, 128), $title);
    }

    public function testDuplicateForeignOrUnknownIs404(): void
    {
        $src = $this->uploadImage('tiny.png');
        $this->makeForeign($src);
        $count = count($this->imageIds());
        self::assertSame(404, $this->post('/images/' . $src . '/duplicate')->status);
        self::assertSame(404, $this->post('/images/AAAAAAAAAAAAAAAAAAAAAA/duplicate')->status);
        self::assertCount($count, $this->imageIds());
    }

    public function testDuplicateRequiresCsrf(): void
    {
        $src = $this->uploadImage('tiny.png');
        $r = $this->request('POST', '/images/' . $src . '/duplicate', ['_csrf' => 'falsch']);
        self::assertSame(403, $r->status);
        self::assertCount(1, $this->imageIds());
    }

    // ------------------------------------------------------------------ Umbenennen

    public function testRename(): void
    {
        $id = $this->uploadImage('tiny.png');
        $this->session->remove('flash');
        $r = $this->post('/images/' . $id . '/rename', ['title' => '  Urlaub <2026>  ']);
        self::assertSame(303, $r->status);
        self::assertSame('/images#img-' . $id, $r->header('Location'));
        self::assertSame('Urlaub <2026>', $this->imageRow($id)['title']);
        self::assertNotContains(true, array_map(static fn (string $m) => str_starts_with($m, 'error:'), $this->flashMessages()));

        // sicher angezeigt in Bibliothek und Editor
        $page = $this->get('/images')->body;
        self::assertStringContainsString('Urlaub &lt;2026&gt;', $page);
        self::assertStringNotContainsString('Urlaub <2026>', $page);
        self::assertStringContainsString('Urlaub &lt;2026&gt;', $this->get('/images/' . $id . '/edit')->body);

        // genau 128 Zeichen sind erlaubt
        $max = str_repeat('ü', 128);
        $this->post('/images/' . $id . '/rename', ['title' => $max]);
        self::assertSame($max, $this->imageRow($id)['title']);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidTitles(): iterable
    {
        yield 'leer' => [''];
        yield 'nur Leerzeichen' => ['   '];
        yield '129 Zeichen' => [str_repeat('x', 129)];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidTitles')]
    public function testRenameRejectsInvalid(string $title): void
    {
        $id = $this->uploadImage('tiny.png');
        $old = $this->imageRow($id)['title'];
        $this->session->remove('flash');
        $r = $this->post('/images/' . $id . '/rename', ['title' => $title]);
        self::assertSame(303, $r->status);
        self::assertSame('/images#img-' . $id, $r->header('Location'));
        self::assertSame($old, $this->imageRow($id)['title']);
        self::assertNotEmpty(array_filter($this->flashMessages(), static fn (string $m) => str_starts_with($m, 'error:')));
    }

    public function testRenameForeignIs404(): void
    {
        $id = $this->uploadImage('tiny.png');
        $old = $this->imageRow($id)['title'];
        $this->makeForeign($id);
        self::assertSame(404, $this->post('/images/' . $id . '/rename', ['title' => 'Neu'])->status);
        self::assertSame($old, $this->imageRow($id)['title']);
    }

    // ------------------------------------------------------------------ Als Kopie speichern

    public function testSaveAsCopy(): void
    {
        $src = $this->uploadImage('landscape.jpg');
        $before = $this->imageRow($src);
        $srcFrame = file_get_contents($this->storageDir . '/frames/' . $src . '.bin');
        $srcPreview = file_get_contents($this->storageDir . '/previews/' . $src . '.png');

        $red = str_repeat("\xFF", 100);
        $map = array_fill(0, 300, 0);
        $map[42] = 1;
        $body = self::body([self::white(), $red, self::white()], $map) + ['as_copy' => true];
        $data = self::json($this->postJson('/images/' . $src . '/tiles', $body), 201);

        $copy = (string) $data['public_id'];
        self::assertNotSame($src, $copy);
        self::assertSame('/images/' . $copy . '/edit', $data['edit_url']);
        self::assertTrue($data['edited']);
        self::assertCount(2, $data['tiles'], 'normalisiert (doppelte Kachel entfernt)');

        $row = $this->imageRow($copy);
        self::assertSame($before['title'] . ' (Kopie)', $row['title']);
        self::assertSame(1, (int) $row['edited']);
        self::assertSame($row['frame_sha256'], $data['etag']);
        $set = TileSet::fromBlobs((string) $row['tileset'], (string) $row['tilemap']);
        $expected = new TileSet([self::white(), $red], array_replace(array_fill(0, 300, 0), [42 => 1]));
        self::assertSame($expected->compose(), $set->compose());
        $frame = (string) file_get_contents($this->storageDir . '/frames/' . $copy . '.bin');
        self::assertSame(hash('sha256', $frame), $row['frame_sha256']);
        self::assertFileExists($this->storageDir . '/originals/' . $copy);
        foreach (['original_mime', 'original_bytes', 'dither', 'crop_x', 'crop_y', 'crop_w', 'crop_h'] as $col) {
            self::assertSame($before[$col], $row[$col], $col);
        }

        // Ausgangsbild unverändert
        $after = $this->imageRow($src);
        foreach (['title', 'frame_sha256', 'tileset', 'tilemap', 'edited'] as $col) {
            self::assertSame($before[$col], $after[$col], $col);
        }
        self::assertSame($srcFrame, file_get_contents($this->storageDir . '/frames/' . $src . '.bin'));
        self::assertSame($srcPreview, file_get_contents($this->storageDir . '/previews/' . $src . '.png'));

        // Editor der Kopie lädt den gespeicherten Stand
        self::assertSame(200, $this->get((string) $data['edit_url'])->status);
        $loaded = self::json($this->get('/images/' . $copy . '/tiles.json'));
        self::assertSame($data['tiles'], $loaded['tiles']);
        self::assertSame($data['map'], $loaded['map']);
    }

    public function testSaveAsCopyInvalidBodyCreatesNothing(): void
    {
        $src = $this->uploadImage('tiny.png');
        $before = $this->imageRow($src);
        $data = self::json($this->postJson('/images/' . $src . '/tiles', ['tiles' => [], 'map' => '', 'as_copy' => true]), 422);
        self::assertSame('invalid_tiles', $data['error']);
        self::assertSame([$src], $this->imageIds());
        self::assertSame($before['frame_sha256'], $this->imageRow($src)['frame_sha256']);
    }

    public function testSaveAsCopyForeignIs404(): void
    {
        $src = $this->uploadImage('tiny.png');
        $this->makeForeign($src);
        $r = $this->postJson('/images/' . $src . '/tiles', self::body([self::white()], array_fill(0, 300, 0)) + ['as_copy' => true]);
        self::assertSame(404, $r->status);
        self::assertCount(1, $this->imageIds());
    }

    public function testSaveWithoutAsCopyUnchanged(): void
    {
        $src = $this->uploadImage('tiny.png');
        $data = self::json($this->postJson('/images/' . $src . '/tiles', self::body([self::white()], array_fill(0, 300, 0)) + ['as_copy' => false]));
        self::assertSame(['tiles', 'map', 'edited', 'etag'], array_keys($data));
        self::assertSame([$src], $this->imageIds());
        self::assertSame(1, (int) $this->imageRow($src)['edited']);
    }
}
