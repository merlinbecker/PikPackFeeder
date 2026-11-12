<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

/** T058 – Playlist-Verwaltung: hinzufügen/entfernen/umsortieren, Positionen, Eigentümer (FR-016). */
final class PlaylistAdminTest extends IntegrationTestCase
{
    /** @var array<string, string> */
    private array $img = [];
    /** @var array{public_id: string, key: string} */
    private array $frame;

    protected function setUp(): void
    {
        parent::setUp();
        $this->autoRelogin = true;
        $this->loginAsAdmin();
        foreach (['A' => 'landscape.jpg', 'B' => 'portrait.jpg', 'C' => 'corners.png', 'D' => 'tiny.png'] as $n => $file) {
            $this->img[$n] = $this->uploadImage($file);
        }
        $this->frame = $this->createFrame('Büro');
    }

    private function playlist(string $action, array $data, ?string $frameId = null): \PicPakFeeder\Http\Response
    {
        return $this->post('/frames/' . ($frameId ?? $this->frame['public_id']) . '/playlist', ['action' => $action] + $data);
    }

    private function add(string $name, ?string $frameId = null): void
    {
        $r = $this->playlist('add', ['image' => $this->img[$name]], $frameId);
        self::assertSame(303, $r->status);
    }

    /** @return list<string> Bildnamen in Playlist-Reihenfolge */
    private function order(?string $frameName = 'Büro'): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT i.public_id, pe.position FROM playlist_entries pe
             JOIN images i ON i.id = pe.image_id JOIN frames f ON f.id = pe.frame_id
             WHERE f.name = ? ORDER BY pe.position'
        );
        $stmt->execute([$frameName]);
        $rows = $stmt->fetchAll();
        self::assertSame($rows === [] ? [] : range(0, count($rows) - 1), array_map(static fn (array $r): int => (int) $r['position'], $rows), 'Positionen lückenlos 0-basiert');
        $names = array_flip($this->img);
        return array_map(static fn (array $r): string => $names[$r['public_id']], $rows);
    }

    private function entryId(string $name, string $frameName = 'Büro'): int
    {
        return $this->countRows(
            'SELECT pe.id FROM playlist_entries pe JOIN images i ON i.id = pe.image_id JOIN frames f ON f.id = pe.frame_id
             WHERE i.public_id = ? AND f.name = ?',
            [$this->img[$name], $frameName]
        );
    }

    public function testAddAppendsInOrder(): void
    {
        foreach (['A', 'B', 'C'] as $n) {
            $this->add($n);
        }
        self::assertSame(['A', 'B', 'C'], $this->order());

        $page = $this->get('/frames/' . $this->frame['public_id']);
        self::assertSame(200, $page->status);
        // Playlist-Vorschauen in Reihenfolge, D noch zum Hinzufügen angeboten
        $posA = strpos($page->body, $this->img['A']);
        $posB = strpos($page->body, $this->img['B']);
        self::assertNotFalse($posA);
        self::assertLessThan($posB, $posA);
        self::assertStringContainsString('name="image" value="' . $this->img['D'] . '"', $page->body);
        self::assertStringNotContainsString('name="image" value="' . $this->img['A'] . '"', $page->body);
    }

    public function testMoveUpAndDown(): void
    {
        foreach (['A', 'B', 'C', 'D'] as $n) {
            $this->add($n);
        }
        $this->playlist('up', ['entry' => (string) $this->entryId('C')]);
        self::assertSame(['A', 'C', 'B', 'D'], $this->order());
        $this->playlist('down', ['entry' => (string) $this->entryId('A')]);
        self::assertSame(['C', 'A', 'B', 'D'], $this->order());
        // Ränder: erstes nach oben / letztes nach unten bleibt
        $this->playlist('up', ['entry' => (string) $this->entryId('C')]);
        $this->playlist('down', ['entry' => (string) $this->entryId('D')]);
        self::assertSame(['C', 'A', 'B', 'D'], $this->order());
    }

    public function testRemoveKeepsPositionsContiguous(): void
    {
        foreach (['A', 'B', 'C', 'D'] as $n) {
            $this->add($n);
        }
        $this->playlist('remove', ['entry' => (string) $this->entryId('B')]);
        self::assertSame(['A', 'C', 'D'], $this->order());
        $this->playlist('remove', ['entry' => (string) $this->entryId('A')]);
        self::assertSame(['C', 'D'], $this->order());
        $this->add('A');
        self::assertSame(['C', 'D', 'A'], $this->order());
        // Bild selbst bleibt in der Bibliothek
        self::assertCount(4, $this->imageIds());
    }

    public function testSameImageInTwoPlaylists(): void
    {
        $other = $this->createFrame('Küche');
        $this->add('A');
        $this->add('A', $other['public_id']);
        self::assertSame(['A'], $this->order('Büro'));
        self::assertSame(['A'], $this->order('Küche'));
    }

    public function testDuplicateInSameFrameRejected(): void
    {
        $this->add('A');
        $this->session->remove('flash');
        $this->add('A');
        self::assertSame(['A'], $this->order());
        self::assertSame(['error: Das Bild ist bereits in dieser Playlist.'], $this->flashMessages());
    }

    public function testForeignOrUnknownIdsAre404(): void
    {
        // Unbekanntes Bild
        self::assertSame(404, $this->playlist('add', ['image' => 'AAAAAAAAAAAAAAAAAAAAAA'])->status);
        self::assertSame(404, $this->playlist('add', ['image' => '../x'])->status);
        // Unbekannter Rahmen
        self::assertSame(404, $this->playlist('add', ['image' => $this->img['A']], 'AAAAAAAAAAAAAAAAAAAAAA')->status);
        self::assertSame(404, $this->post('/frames/AAAAAAAAAAAAAAAAAAAAAA/advance')->status);

        // Bild eines anderen Eigentümers
        $this->pdo->exec("INSERT INTO users (username, password_hash, created_at) VALUES ('other', 'x', NOW(3))");
        $otherId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('UPDATE images SET owner_id = ? WHERE public_id = ?')->execute([$otherId, $this->img['D']]);
        self::assertSame(404, $this->playlist('add', ['image' => $this->img['D']])->status);
        self::assertSame([], $this->order());

        // Eintrag eines anderen Rahmens
        $other = $this->createFrame('Küche');
        $this->add('A', $other['public_id']);
        $foreignEntry = $this->entryId('A', 'Küche');
        self::assertSame(404, $this->playlist('remove', ['entry' => (string) $foreignEntry])->status);
        self::assertSame(404, $this->playlist('up', ['entry' => 'abc'])->status);
        self::assertSame(['A'], $this->order('Küche'));
    }

    public function testRepositoryRejectsCrossOwnerAdd(): void
    {
        $this->pdo->exec("INSERT INTO users (username, password_hash, created_at) VALUES ('other', 'x', NOW(3))");
        $otherId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('UPDATE images SET owner_id = ? WHERE public_id = ?')->execute([$otherId, $this->img['D']]);
        $repo = new \PicPakFeeder\Db\PlaylistRepository($this->pdo);
        self::assertFalse($repo->add((int) $this->frameRow('Büro')['id'], (int) $this->imageRow($this->img['D'])['id']));
    }

    public function testUnknownActionFlashesError(): void
    {
        $this->add('A');
        $this->session->remove('flash');
        $r = $this->playlist('explode', ['entry' => (string) $this->entryId('A')]);
        self::assertSame(303, $r->status);
        self::assertSame(['error: Unbekannte Aktion.'], $this->flashMessages());
    }

    public function testOverviewShowsCurrentImage(): void
    {
        $this->add('B');
        $this->add('C');
        self::assertStringContainsString('/images/' . $this->img['B'] . '/preview.png', $this->get('/')->body);
        $this->device($this->frame['key']);
        $this->clock->advance('+61 minutes');
        $this->device($this->frame['key']);
        $body = $this->get('/')->body;
        self::assertStringContainsString('/images/' . $this->img['C'] . '/preview.png', $body);
        self::assertStringContainsString('2 Bild(er)', $body);
    }
}
