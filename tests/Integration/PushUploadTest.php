<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PicPakFeeder\Auth\UploadKey;
use PicPakFeeder\Http\Response;
use PicPakFeeder\Push\PushEndpoint;
use PicPakFeeder\Util\RandomId;

/** Spec 008 – Push-Upload-API: Vertrag, Fehlerfälle, Rate-Limits, Bildplatz „Live“, Schlüsselverwaltung. */
final class PushUploadTest extends IntegrationTestCase
{
    private const GOLDEN_SHA = 'ae4466ac53ad28353ca27e1207db4bdd628f69aea68db643c61023c0a131ae9f';

    /** @var array{public_id: string, key: string} */
    private array $frame;
    private string $uploadKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->autoRelogin = true;
        $this->loginAsAdmin();
        $this->frame = $this->createFrame('Büro');
        $this->uploadKey = $this->createUploadKey($this->frame['public_id']);
    }

    private static function anchors(): string
    {
        return (string) file_get_contents(self::FIXTURES . '/push/anchors.png');
    }

    private function setMode(string $frameId, string $mode): void
    {
        self::assertSame(303, $this->post('/frames/' . $frameId . '/mode', ['mode' => $mode])->status);
    }

    /** @return array<string, mixed> */
    private static function error(Response $r, int $status, string $code): array
    {
        $data = self::json($r, $status);
        self::assertSame(['error' => $code], $data);
        self::assertSame('no-store', $r->header('Cache-Control'));
        self::assertNull($r->header('X-Next-Wake-Seconds'));
        return $data;
    }

    private function liveCount(): int
    {
        return $this->countRows("SELECT COUNT(*) FROM images WHERE source = 'push'");
    }

    public function testUploadReturnsContractJsonAndDeviceGetsGoldenFrame(): void
    {
        $this->setMode($this->frame['public_id'], 'push');
        $r = $this->push($this->uploadKey, $this->frame['public_id'], self::anchors(), ['dither' => 'none']);
        $data = self::json($r);
        self::assertSame(['etag', 'applied_at', 'next_poll_eta'], array_keys($data));
        self::assertSame(self::GOLDEN_SHA, $data['etag']);
        self::assertSame('2026-11-10T09:00:00Z', $data['applied_at']);
        self::assertNull($data['next_poll_eta'], 'Rahmen hat sich noch nie gemeldet');
        self::assertSame('no-store', $r->header('Cache-Control'));
        self::assertNull($r->header('X-Next-Wake-Seconds'), 'X-Next-Wake-Seconds nur für /api/device/');

        $d = $this->device($this->frame['key']);
        self::assertSame(200, $d->status);
        self::assertSame('"' . self::GOLDEN_SHA . '"', $d->header('ETag'));
        self::assertSame((string) file_get_contents(self::FIXTURES . '/golden/push-anchors.frame'), $d->body);
        self::assertSame('900', $d->header('X-Next-Wake-Seconds'));

        // Bildplatz „Live“ mit Bezug auf den Rahmen
        $row = $this->pdo->query("SELECT * FROM images WHERE source = 'push'")->fetch();
        self::assertIsArray($row);
        self::assertSame('Live', $row['title']);
        self::assertSame((int) $this->frameRow('Büro')['id'], (int) $row['frame_id']);
        self::assertSame(self::GOLDEN_SHA, $row['frame_sha256']);
        self::assertSame('none', $row['dither']);
        self::assertSame(self::anchors(), (string) file_get_contents($this->storageDir . '/originals/' . $row['public_id']));
        self::assertFileExists($this->storageDir . '/previews/' . $row['public_id'] . '.png');

        // next_poll_eta = erwartete nächste Meldung (Meldung 09:00 + 900 s)
        $this->clock->advance('+61 seconds');
        $data = self::json($this->push($this->uploadKey, $this->frame['public_id'], self::anchors()));
        self::assertSame('2026-11-10T09:15:00Z', $data['next_poll_eta']);
    }

    public function testEachUploadOverwritesLiveSlotAndChangesEtag(): void
    {
        $this->setMode($this->frame['public_id'], 'push');
        $etag1 = self::json($this->push($this->uploadKey, $this->frame['public_id'], self::anchors()))['etag'];
        $first = $this->device($this->frame['key']);
        self::assertSame('"' . $etag1 . '"', $first->header('ETag'));
        $publicId = (string) $this->pdo->query("SELECT public_id FROM images WHERE source = 'push'")->fetchColumn();

        $this->clock->advance('+61 seconds');
        $etag2 = self::json($this->push($this->uploadKey, $this->frame['public_id'], self::pngOf(400, 300, [255, 0, 0])))['etag'];
        self::assertNotSame($etag1, $etag2);
        self::assertSame(1, $this->liveCount(), 'genau ein Bildplatz pro Rahmen');
        self::assertSame($publicId, (string) $this->pdo->query("SELECT public_id FROM images WHERE source = 'push'")->fetchColumn());

        // Rahmen holt das neue Bild bei der nächsten Meldung
        $r = $this->device($this->frame['key'], ['If-None-Match' => '"' . $etag1 . '"']);
        self::assertSame(200, $r->status);
        self::assertSame('"' . $etag2 . '"', $r->header('ETag'));
        self::assertSame(hash('sha256', $r->body), $etag2);
        self::assertSame(304, $this->device($this->frame['key'], ['If-None-Match' => '"' . $etag2 . '"'])->status);

        // Gleiches Bild erneut → gleicher ETag → 304
        $this->clock->advance('+61 seconds');
        self::assertSame($etag2, self::json($this->push($this->uploadKey, $this->frame['public_id'], self::pngOf(400, 300, [255, 0, 0])))['etag']);
        self::assertSame(304, $this->device($this->frame['key'], ['If-None-Match' => '"' . $etag2 . '"'])->status);
    }

    public function testAtkinsonAndJpegAccepted(): void
    {
        self::json($this->push($this->uploadKey, $this->frame['public_id'], self::anchors(), ['dither' => 'atkinson']));
        self::assertSame('atkinson', $this->pdo->query("SELECT dither FROM images WHERE source = 'push'")->fetchColumn());

        $img = imagecreatetruecolor(400, 300);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        ob_start();
        imagejpeg($img, null, 95);
        $jpeg = (string) ob_get_clean();
        $this->clock->advance('+61 seconds');
        self::json($this->push($this->uploadKey, $this->frame['public_id'], $jpeg, [], ['Content-Type' => 'image/jpeg']));
        self::assertSame('image/jpeg', $this->pdo->query("SELECT original_mime FROM images WHERE source = 'push'")->fetchColumn());
    }

    public function testInvalidDitherGives400(): void
    {
        self::error($this->push($this->uploadKey, $this->frame['public_id'], self::anchors(), ['dither' => 'floyd']), 400, 'invalid_dither');
        self::assertSame(0, $this->liveCount());
    }

    public function testUnauthorizedCasesGiveIdentical401(): void
    {
        $other = $this->createFrame('Küche');
        $revokedKey = $this->createUploadKey($other['public_id']);
        $this->post('/frames/' . $other['public_id'] . '/upload-key/revoke');
        $replacedKey = $this->uploadKey;
        $this->uploadKey = $this->createUploadKey($this->frame['public_id']);

        $cases = [
            'missing' => [],
            'malformed' => ['Authorization' => 'Bearer not-a-key'],
            'unknown' => ['Authorization' => 'Bearer ppu_' . str_repeat('A', 43)],
            'device key' => ['Authorization' => 'Bearer ' . $this->frame['key']],
            'revoked' => ['Authorization' => 'Bearer ' . $revokedKey],
            'replaced' => ['Authorization' => 'Bearer ' . $replacedKey],
        ];
        $i = 0;
        $bodies = [];
        foreach ($cases as $label => $headers) {
            // jede Ursache von eigener IP, damit die Drosselung nicht greift
            $r = $this->push(null, $this->frame['public_id'], self::anchors(), [], $headers, '192.0.2.' . (++$i));
            self::error($r, 401, 'unauthorized');
            self::assertSame('Bearer', $r->header('WWW-Authenticate'), $label);
            $bodies[$label] = $r->body;
        }
        self::assertCount(1, array_unique($bodies));
        self::assertSame(0, $this->liveCount());
        // Der aktuelle Schlüssel funktioniert
        self::json($this->push($this->uploadKey, $this->frame['public_id'], self::anchors(), [], [], '192.0.2.99'));
    }

    public function testKeyOfOtherFrameOrUnknownIdGivesIdentical404(): void
    {
        $other = $this->createFrame('Küche');
        $foreign = $this->push($this->uploadKey, $other['public_id'], self::anchors(), [], [], '192.0.2.21');
        $unknown = $this->push($this->uploadKey, RandomId::generate(), self::anchors(), [], [], '192.0.2.22');
        self::error($foreign, 404, 'not_found');
        self::error($unknown, 404, 'not_found');
        ksort($foreign->headers);
        ksort($unknown->headers);
        self::assertSame([$foreign->headers, $foreign->body], [$unknown->headers, $unknown->body]);
        self::assertSame(0, $this->liveCount(), 'fremder Rahmen bekommt kein Bild');
    }

    public function testTooLargeBodyGives413(): void
    {
        $big = self::anchors() . str_repeat("\0", PushEndpoint::MAX_BYTES);
        self::error($this->push($this->uploadKey, $this->frame['public_id'], $big), 413, 'payload_too_large');
        // angekündigte Größe reicht (Body wird dann nicht gelesen)
        self::error(
            $this->push($this->uploadKey, $this->frame['public_id'], self::anchors(), [], ['Content-Length' => (string) (PushEndpoint::MAX_BYTES + 1)]),
            413,
            'payload_too_large'
        );
        // genau 2 MB sind erlaubt (PNG mit angehängten Nullbytes ist weiterhin ein gültiges PNG)
        $exact = self::anchors() . str_repeat("\0", PushEndpoint::MAX_BYTES - strlen(self::anchors()));
        self::assertSame(PushEndpoint::MAX_BYTES, strlen($exact));
        self::json($this->push($this->uploadKey, $this->frame['public_id'], $exact));
    }

    public function testWrongTypeGives415(): void
    {
        $gif = "GIF89a\x01\x00\x01\x00\x80\x00\x00\xff\xff\xff\x00\x00\x00!\xf9\x04\x00\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;";
        foreach (['gif' => $gif, 'empty' => '', 'text' => 'hallo', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>'] as $label => $body) {
            // Content-Type behauptet PNG – maßgeblich ist der Inhalt
            self::error($this->push($this->uploadKey, $this->frame['public_id'], $body), 415, 'unsupported_media_type');
        }
        self::assertSame(0, $this->liveCount());
    }

    public function testWrongSizeGives422(): void
    {
        foreach ([[401, 300], [400, 299], [300, 400], [800, 600], [1, 1]] as [$w, $h]) {
            self::error($this->push($this->uploadKey, $this->frame['public_id'], self::pngOf($w, $h)), 422, 'invalid_dimensions');
        }
        $broken = substr(self::anchors(), 0, 200);
        $r = $this->push($this->uploadKey, $this->frame['public_id'], $broken);
        self::assertSame(422, $r->status);
        self::assertContains(json_decode($r->body, true)['error'] ?? null, ['invalid_image', 'invalid_dimensions']);
        self::assertSame(0, $this->liveCount());
    }

    public function testThrottleAfterFiveFailuresPerIp(): void
    {
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(401, $this->push('ppu_' . str_repeat('B', 43), $this->frame['public_id'], self::anchors(), [], [], '192.0.2.50')->status);
        }
        // auch der gültige Schlüssel wird von dieser IP abgewiesen
        $r = $this->push($this->uploadKey, $this->frame['public_id'], self::anchors(), [], [], '192.0.2.50');
        self::error($r, 429, 'rate_limited');
        self::assertSame('900', $r->header('Retry-After'));
        // 404 (fremder Rahmen) zählt ebenfalls als Fehlversuch
        $other = $this->createFrame('Küche');
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(404, $this->push($this->uploadKey, $other['public_id'], self::anchors(), [], [], '192.0.2.51')->status);
        }
        self::assertSame(429, $this->push($this->uploadKey, $this->frame['public_id'], self::anchors(), [], [], '192.0.2.51')->status);
        // andere IP unberührt; nach Ablauf wieder frei
        self::json($this->push($this->uploadKey, $this->frame['public_id'], self::anchors(), [], [], '192.0.2.52'));
        $this->clock->advance('+16 minutes');
        self::json($this->push($this->uploadKey, $this->frame['public_id'], self::anchors(), [], [], '192.0.2.50'));
    }

    public function testRateLimitOneSuccessfulUploadPerMinute(): void
    {
        self::json($this->push($this->uploadKey, $this->frame['public_id'], self::anchors()));
        $r = $this->push($this->uploadKey, $this->frame['public_id'], self::anchors());
        self::error($r, 429, 'rate_limited');
        self::assertSame('60', $r->header('Retry-After'));

        $this->clock->advance('+30 seconds');
        self::assertSame('30', $this->push($this->uploadKey, $this->frame['public_id'], self::anchors())->header('Retry-After'));

        $this->clock->advance('+30 seconds');
        self::json($this->push($this->uploadKey, $this->frame['public_id'], self::anchors()));

        // fehlgeschlagene Uploads zählen nicht
        $this->clock->advance('+61 seconds');
        self::assertSame(415, $this->push($this->uploadKey, $this->frame['public_id'], 'kein Bild')->status);
        self::json($this->push($this->uploadKey, $this->frame['public_id'], self::anchors()));
        self::assertSame(
            '2026-11-10 09:02:01.000',
            $this->pdo->query('SELECT last_used_at FROM frame_upload_keys WHERE revoked = 0')->fetchColumn()
        );
    }

    public function testUploadKeyShownOnceStoredAsHashAndIndependentOfDeviceKey(): void
    {
        $row = $this->pdo->query('SELECT * FROM frame_upload_keys WHERE revoked = 0')->fetch();
        self::assertIsArray($row);
        self::assertSame(UploadKey::hash($this->uploadKey), $row['key_hash']);
        self::assertSame(substr($this->uploadKey, 0, 8), $row['key_hint']);
        foreach ($row as $value) {
            self::assertStringNotContainsString(substr($this->uploadKey, 4), (string) $value);
        }
        $page = $this->get('/frames/' . $this->frame['public_id']);
        self::assertStringNotContainsString($this->uploadKey, $page->body);
        self::assertStringContainsString(e($row['key_hint']) . '…', $page->body);

        // Upload-Schlüssel gilt nicht an der Geräte-API
        self::assertSame(401, $this->request('GET', '/api/device/v1/frame', [], ['Authorization' => 'Bearer ' . $this->uploadKey], [], '192.0.2.60')->status);

        // Geräteschlüssel neu erzeugen/widerrufen berührt den Upload-Schlüssel nicht
        $this->post('/frames/' . $this->frame['public_id'] . '/key');
        $this->post('/frames/' . $this->frame['public_id'] . '/key/revoke');
        self::json($this->push($this->uploadKey, $this->frame['public_id'], self::anchors()));

        // … und umgekehrt
        $kueche = $this->createFrame('Küche');
        $this->createUploadKey($kueche['public_id']);
        $this->post('/frames/' . $kueche['public_id'] . '/upload-key/revoke');
        self::assertSame(204, $this->device($kueche['key'])->status);

        // Widerrufen wirkt sofort
        $this->post('/frames/' . $this->frame['public_id'] . '/upload-key/revoke');
        $this->clock->advance('+61 seconds');
        self::error($this->push($this->uploadKey, $this->frame['public_id'], self::anchors(), [], [], '192.0.2.61'), 401, 'unauthorized');
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM frame_upload_keys WHERE revoked = 0'));
        self::assertStringContainsString('Kein aktiver Upload-Schlüssel', $this->get('/frames/' . $this->frame['public_id'])->body);
    }

    public function testLiveImageStaysOutOfLibraryAndPlaylists(): void
    {
        self::json($this->push($this->uploadKey, $this->frame['public_id'], self::anchors()));
        $live = (string) $this->pdo->query("SELECT public_id FROM images WHERE source = 'push'")->fetchColumn();

        self::assertStringNotContainsString($live, $this->get('/images')->body);
        $page = $this->get('/frames/' . $this->frame['public_id']);
        self::assertStringContainsString('/images/' . $live . '/preview.png', $page->body, 'Vorschau auf der Rahmenseite');
        self::assertStringNotContainsString('value="' . $live . '"', $page->body, 'nicht in der Playlist-Auswahl');
        self::assertSame(200, $this->get('/images/' . $live . '/preview.png')->status);

        $r = $this->post('/frames/' . $this->frame['public_id'] . '/playlist', ['action' => 'add', 'image' => $live]);
        self::assertSame(404, $r->status);
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM playlist_entries'));
    }
}
