<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PicPakFeeder\Auth\DeviceKey;

/** T026 – Rahmen anlegen/umbenennen/löschen, Key einmalig, neu erzeugen, widerrufen (FR-004–FR-006). */
final class FrameKeyTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    public function testCreateShowsKeyOnceAndStoresOnlyHash(): void
    {
        $r = $this->post('/frames', ['name' => 'Büro']);
        self::assertSame(200, $r->status);
        self::assertSame('no-store', $r->header('Cache-Control'));
        $key = self::extractKey($r->body);

        $row = $this->frameRow('Büro');
        self::assertSame(DeviceKey::hash($key), $row['key_hash']);
        self::assertSame(substr($key, 0, 8), $row['key_hint']);
        self::assertSame((int) $this->adminId, (int) $row['owner_id']);
        // Klartext-Key nirgends in der Zeile
        foreach ($row as $value) {
            self::assertStringNotContainsString(substr($key, 4), (string) $value);
        }

        // Danach nur noch key_hint sichtbar
        $detail = $this->get('/frames/' . $row['public_id']);
        self::assertSame(200, $detail->status);
        self::assertStringNotContainsString($key, $detail->body);
        self::assertStringContainsString(e($row['key_hint']) . '…', $detail->body);
        self::assertStringNotContainsString($key, $this->get('/')->body);
    }

    public function testNameValidation(): void
    {
        $r = $this->post('/frames', ['name' => '   ']);
        self::assertSame(303, $r->status);
        self::assertSame(['error: Name muss 1–64 Zeichen lang sein.'], $this->flashMessages());

        $this->session->remove('flash');
        $this->post('/frames', ['name' => str_repeat('x', 65)]);
        self::assertCount(1, $this->flashMessages());

        $this->createFrame(str_repeat('ü', 64));
        self::assertSame(1, $this->countRows('SELECT COUNT(*) FROM frames'));
    }

    public function testNameUniquePerOwner(): void
    {
        $this->createFrame('Büro');
        $r = $this->post('/frames', ['name' => 'Büro']);
        self::assertSame(303, $r->status);
        self::assertStringContainsString('existiert bereits', implode("\n", $this->flashMessages()));
        self::assertSame(1, $this->countRows('SELECT COUNT(*) FROM frames'));
    }

    public function testRename(): void
    {
        $f = $this->createFrame('Büro');
        $this->createFrame('Küche');
        $r = $this->post('/frames/' . $f['public_id'] . '/rename', ['name' => 'Arbeitszimmer']);
        self::assertSame(303, $r->status);
        self::assertSame('Arbeitszimmer', $this->frameRow('Arbeitszimmer')['name']);

        // Bereits vergebener Name wird abgelehnt
        $this->post('/frames/' . $f['public_id'] . '/rename', ['name' => 'Küche']);
        self::assertSame(1, $this->countRows("SELECT COUNT(*) FROM frames WHERE name = 'Arbeitszimmer'"));
    }

    public function testRegenerateInvalidatesOldKeyImmediately(): void
    {
        $f = $this->createFrame('Büro');
        self::assertSame(204, $this->device($f['key'])->status);

        $r = $this->post('/frames/' . $f['public_id'] . '/key');
        self::assertSame(200, $r->status);
        self::assertSame('no-store', $r->header('Cache-Control'));
        $newKey = self::extractKey($r->body);
        self::assertNotSame($f['key'], $newKey);
        self::assertSame(DeviceKey::hash($newKey), $this->frameRow('Büro')['key_hash']);

        self::assertSame(401, $this->device($f['key'])->status);
        self::assertSame(204, $this->device($newKey)->status);
    }

    public function testRevokeSetsHashNull(): void
    {
        $f = $this->createFrame('Büro');
        $r = $this->post('/frames/' . $f['public_id'] . '/key/revoke');
        self::assertSame(303, $r->status);
        $row = $this->frameRow('Büro');
        self::assertNull($row['key_hash']);
        self::assertNull($row['key_hint']);
        self::assertSame(401, $this->device($f['key'])->status);
        self::assertStringContainsString('widerrufen', $this->get('/frames/' . $f['public_id'])->body);

        // Danach neuer Key möglich
        $newKey = self::extractKey($this->post('/frames/' . $f['public_id'] . '/key')->body);
        self::assertSame(204, $this->device($newKey)->status);
    }

    public function testDeleteFrame(): void
    {
        $f = $this->createFrame('Büro');
        $img = $this->uploadImage('tiny.png');
        $this->post('/frames/' . $f['public_id'] . '/playlist', ['action' => 'add', 'image' => $img]);
        $this->post('/frames/' . $f['public_id'] . '/settings', [
            'poll_interval_s' => '900', 'switch_mode' => 'interval', 'switch_interval_s' => '3600',
            'timezone' => 'Europe/Berlin', 'preset' => 'workdays',
        ]);
        self::assertSame(1, $this->countRows('SELECT COUNT(*) FROM playlist_entries'));
        self::assertSame(5, $this->countRows('SELECT COUNT(*) FROM schedule_windows'));
        $r = $this->post('/frames/' . $f['public_id'] . '/delete');
        self::assertSame(303, $r->status);
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM frames'));
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM playlist_entries'));
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM schedule_windows'));
        self::assertSame([$img], $this->imageIds(), 'Bild bleibt in der Bibliothek');
        self::assertSame(404, $this->get('/frames/' . $f['public_id'])->status);
        self::assertSame(401, $this->device($f['key'])->status);
    }

    public function testUnknownFrameIs404(): void
    {
        self::assertSame(404, $this->get('/frames/AAAAAAAAAAAAAAAAAAAAAA')->status);
        self::assertSame(404, $this->post('/frames/AAAAAAAAAAAAAAAAAAAAAA/key')->status);
        self::assertSame(404, $this->post('/frames/AAAAAAAAAAAAAAAAAAAAAA/delete')->status);
    }

    public function testFrameOfOtherOwnerIsInvisible(): void
    {
        $f = $this->createFrame('Fremdrahmen');
        // Zweiten Eigentümer direkt in der DB anlegen und den Rahmen umhängen
        $this->pdo->exec("INSERT INTO users (username, password_hash, created_at) VALUES ('other', 'x', NOW(3))");
        $otherId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('UPDATE frames SET owner_id = ?')->execute([$otherId]);

        self::assertSame(404, $this->get('/frames/' . $f['public_id'])->status);
        self::assertSame(404, $this->post('/frames/' . $f['public_id'] . '/key')->status);
        self::assertSame(404, $this->post('/frames/' . $f['public_id'] . '/delete')->status);
        self::assertSame(1, $this->countRows('SELECT COUNT(*) FROM frames'));
        self::assertStringNotContainsString('Fremdrahmen', $this->get('/')->body);
    }

    public function testNameIsEscaped(): void
    {
        $f = $this->createFrame('<script>alert(1)</script>');
        $body = $this->get('/frames/' . $f['public_id'])->body;
        self::assertStringNotContainsString('<script>alert(1)</script>', $body);
        self::assertStringContainsString('&lt;script&gt;', $body);
    }
}
