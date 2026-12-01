<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PicPakFeeder\App;
use PicPakFeeder\Config;
use PicPakFeeder\Pull\PullHttpResponse;
use PicPakFeeder\Tests\Fakes\FakePullHttp;

/**
 * Spec 014 – externe Quelle je Rahmen: Abruf beim Kontakt nach Vertrag picpak-pull v1 (Attrappe statt Netz),
 * Rückfall auf das letzte Bild, Wartezeiten, Admin-Oberfläche.
 */
final class PullSourceTest extends IntegrationTestCase
{
    /** wie PushUploadTest: anchors.png mit dither=none */
    private const GOLDEN_SHA = 'ae4466ac53ad28353ca27e1207db4bdd628f69aea68db643c61023c0a131ae9f';
    private const URL = 'https://example.org/geraet/v1/picpak/bild';
    private const KEY = 'pkd_Beispiel-Schluessel-0123456789-wXyZ';
    private const SECRET = 'test-pull-secret-0123456789abcdef0123456789';

    private ?FakePullHttp $http = null;
    /** @var array{public_id: string, key: string} */
    private array $frame;

    protected function appConfig(): array
    {
        return parent::appConfig() + ['pull_secret' => self::SECRET];
    }

    protected function makeApp(array $values): App
    {
        $this->http ??= new FakePullHttp();
        return new App(Config::fromArray($values), $this->clock, $this->pdo, $this->store, null, $this->http);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->autoRelogin = true;
        $this->loginAsAdmin();
        $this->frame = $this->createFrame('Flur');
        self::assertSame(303, $this->post('/frames/' . $this->frame['public_id'] . '/mode', ['mode' => 'push'])->status);
        $this->saveSource(self::URL, self::KEY);
    }

    private function http(): FakePullHttp
    {
        self::assertNotNull($this->http);
        return $this->http;
    }

    private function saveSource(string $url, string $key): void
    {
        $r = $this->post('/frames/' . $this->frame['public_id'] . '/source', ['url' => $url, 'key' => $key]);
        self::assertSame(303, $r->status);
        self::assertSame('/frames/' . $this->frame['public_id'] . '#quelle', $r->header('Location'));
    }

    /** @return array<string, mixed>|null */
    private function sourceRow(): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM frame_pull_sources WHERE frame_id = ?');
        $stmt->execute([$this->frameRow('Flur')['id']]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    private static function anchors(): string
    {
        return (string) file_get_contents(self::FIXTURES . '/push/anchors.png');
    }

    private static function image(string $bytes, string $etag = 'quelle-1'): PullHttpResponse
    {
        return new PullHttpResponse(200, ['content-type' => 'image/png', 'etag' => '"' . $etag . '"'], $bytes);
    }

    private function liveSha(): ?string
    {
        $sha = $this->pdo->query("SELECT frame_sha256 FROM images WHERE source = 'push'")->fetchColumn();
        return $sha === false ? null : (string) $sha;
    }

    /** Erstes Bild aus der Quelle holen (Kontakt um START). */
    private function firstImage(): void
    {
        $this->http()->respond(self::image(self::anchors()));
        self::assertSame(200, $this->device($this->frame['key'])->status);
        self::assertSame(self::GOLDEN_SHA, $this->liveSha());
    }

    public function testImageFromSourceIsDeliveredInSameContact(): void
    {
        $this->http()->respond(self::image(self::anchors()));
        $r = $this->device($this->frame['key']);

        self::assertSame(200, $r->status);
        self::assertSame('"' . self::GOLDEN_SHA . '"', $r->header('ETag'));
        self::assertSame((string) file_get_contents(self::FIXTURES . '/golden/push-anchors.frame'), $r->body);
        self::assertSame('900', $r->header('X-Next-Wake-Seconds'));

        self::assertCount(1, $this->http()->requests);
        $req = $this->http()->last();
        self::assertSame(self::URL, $req['url']);
        self::assertSame('Bearer ' . self::KEY, $req['headers']['Authorization']);
        self::assertArrayNotHasKey('If-None-Match', $req['headers'], 'noch kein Live-Bild');
        self::assertSame('2026-11-10T09:15:00Z', $req['headers']['X-Next-Poll-Eta']);
        self::assertSame('PicPakFeeder/1', $req['headers']['User-Agent']);

        $row = $this->sourceRow();
        self::assertIsArray($row);
        self::assertSame('200', $row['last_status']);
        self::assertSame('quelle-1', $row['upstream_etag']);
        self::assertNull($row['retry_after']);
        self::assertSame('none', $this->pdo->query("SELECT dither FROM images WHERE source = 'push'")->fetchColumn());
    }

    public function testNotModifiedSendsEtagAndKeepsImage(): void
    {
        $this->firstImage();
        $this->clock->advance('+15 minutes');
        $this->http()->respond(new PullHttpResponse(304, ['etag' => '"quelle-1"']));
        $r = $this->device($this->frame['key'], ['If-None-Match' => '"' . self::GOLDEN_SHA . '"']);
        self::assertSame(304, $r->status);
        self::assertSame('"quelle-1"', $this->http()->last()['headers']['If-None-Match']);
        self::assertSame('2026-11-10T09:30:00Z', $this->http()->last()['headers']['X-Next-Poll-Eta']);
        self::assertSame('304', $this->sourceRow()['last_status'] ?? null);
        self::assertSame('quelle-1', $this->sourceRow()['upstream_etag'] ?? null);
    }

    public function testNoContentWithoutImageGives204(): void
    {
        $this->http()->respond(new PullHttpResponse(204));
        self::assertSame(204, $this->device($this->frame['key'])->status);
        self::assertNull($this->liveSha());
        self::assertSame('204', $this->sourceRow()['last_status'] ?? null);
    }

    public function testErrorsKeepLastImage(): void
    {
        $this->firstImage();
        $cases = [
            '503' => new PullHttpResponse(503),
            '401' => new PullHttpResponse(401, ['www-authenticate' => 'Bearer'], '{"error":"unauthorized"}'),
            '404' => new PullHttpResponse(404),
            'timeout' => PullHttpResponse::failed('timeout'),
            'network' => PullHttpResponse::failed('network'),
            'redirect' => new PullHttpResponse(302, ['location' => 'https://example.net/']),
            'invalid_image' => self::image('kein Bild', 'kaputt'),
        ];
        $cases['invalid_image '] = self::image(self::pngOf(300, 200, [255, 0, 0]), 'falsche-masse');
        $cases['invalid_image  '] = self::image(substr(self::anchors(), 0, 200), 'abgeschnitten');
        foreach ($cases as $label => $response) {
            $label = (string) $label; // '503' usw. werden als Array-Schlüssel zu int
            $this->clock->advance('+61 seconds');
            $this->http()->respond($response);
            $before = count($this->http()->requests);
            $r = $this->device($this->frame['key']);
            self::assertSame($before + 1, count($this->http()->requests), "$label: Quelle gefragt");
            self::assertSame(200, $r->status, $label);
            self::assertSame('"' . self::GOLDEN_SHA . '"', $r->header('ETag'), "$label: letztes Bild");
            self::assertSame(self::GOLDEN_SHA, $this->liveSha(), $label);
            $row = $this->sourceRow();
            self::assertSame(trim($label), $row['last_status'] ?? null);
            self::assertSame('quelle-1', $row['upstream_etag'] ?? null, "$label: ETag bleibt");
            self::assertNotNull($row['retry_after'] ?? null, "$label: Wartezeit");
        }
    }

    public function testWaitsSixtySecondsAfterError(): void
    {
        $this->http()->respond(new PullHttpResponse(503));
        self::assertSame(204, $this->device($this->frame['key'])->status);
        self::assertCount(1, $this->http()->requests);

        $this->clock->advance('+59 seconds');
        $this->device($this->frame['key']);
        self::assertCount(1, $this->http()->requests, 'innerhalb von 60 s nicht erneut');

        $this->clock->advance('+2 seconds');
        $this->http()->respond(self::image(self::anchors()));
        self::assertSame(200, $this->device($this->frame['key'])->status);
        self::assertCount(2, $this->http()->requests);
    }

    public function testRateLimitedRespectsRetryAfter(): void
    {
        $this->firstImage();
        $this->clock->advance('+61 seconds');
        $this->http()->respond(new PullHttpResponse(429, ['retry-after' => '600'], '{"error":"rate_limited"}'));
        self::assertSame(304, $this->device($this->frame['key'], ['If-None-Match' => '"' . self::GOLDEN_SHA . '"'])->status);
        self::assertSame('429', $this->sourceRow()['last_status'] ?? null);
        self::assertCount(2, $this->http()->requests);

        $this->clock->advance('+599 seconds');
        $this->device($this->frame['key']);
        self::assertCount(2, $this->http()->requests, 'bis Retry-After nicht fragen');

        $this->clock->advance('+2 seconds');
        $this->device($this->frame['key']);
        self::assertCount(3, $this->http()->requests);
    }

    public function testNewImageReplacesLiveSlot(): void
    {
        $this->firstImage();
        $this->clock->advance('+15 minutes');
        $this->http()->respond(self::image(self::pngOf(400, 300, [255, 0, 0]), 'quelle-2'));
        $r = $this->device($this->frame['key'], ['If-None-Match' => '"' . self::GOLDEN_SHA . '"']);
        self::assertSame(200, $r->status);
        self::assertNotSame('"' . self::GOLDEN_SHA . '"', $r->header('ETag'));
        self::assertSame(hash('sha256', $r->body), trim((string) $r->header('ETag'), '"'));
        self::assertSame(1, $this->countRows("SELECT COUNT(*) FROM images WHERE source = 'push'"));
        self::assertSame('quelle-2', $this->sourceRow()['upstream_etag'] ?? null);
    }

    public function testExceptionInSourceFallsBackToLastImage(): void
    {
        $this->firstImage();
        $this->clock->advance('+61 seconds');
        $this->http()->respond(new \RuntimeException('kaputt'));
        $r = $this->device($this->frame['key']);
        self::assertSame(200, $r->status);
        self::assertSame('"' . self::GOLDEN_SHA . '"', $r->header('ETag'));
    }

    public function testImagesModeDoesNotAskSource(): void
    {
        self::assertSame(303, $this->post('/frames/' . $this->frame['public_id'] . '/mode', ['mode' => 'images'])->status);
        $this->device($this->frame['key']);
        self::assertSame([], $this->http()->requests);
    }

    public function testFrameWithoutSourceDoesNotAsk(): void
    {
        self::assertSame(303, $this->post('/frames/' . $this->frame['public_id'] . '/source/delete')->status);
        self::assertNull($this->sourceRow());
        self::assertSame(204, $this->device($this->frame['key'])->status);
        self::assertSame([], $this->http()->requests);
    }

    public function testPushApiStillWritesSameSlot(): void
    {
        $this->firstImage();
        $uploadKey = $this->createUploadKey($this->frame['public_id']);
        $etag = self::json($this->push($uploadKey, $this->frame['public_id'], self::pngOf(400, 300, [255, 255, 0])))['etag'];
        self::assertSame($etag, $this->liveSha());
        self::assertSame(1, $this->countRows("SELECT COUNT(*) FROM images WHERE source = 'push'"));
    }

    // --- Admin-Oberfläche ---

    public function testKeyIsStoredEncryptedAndNeverShown(): void
    {
        $row = $this->sourceRow();
        self::assertIsArray($row);
        self::assertSame(self::URL, $row['url']);
        self::assertStringStartsWith('v1:', (string) $row['key_cipher']);
        self::assertStringNotContainsString(self::KEY, (string) $row['key_cipher']);
        self::assertSame('wXyZ', $row['key_hint']);

        $page = $this->get('/frames/' . $this->frame['public_id']);
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Externe Quelle', $page->body);
        self::assertStringContainsString('…wXyZ', $page->body);
        self::assertStringContainsString('Quelle testen', $page->body);
        self::assertStringNotContainsString(self::KEY, $page->body);
        self::assertStringNotContainsString((string) $row['key_cipher'], $page->body);
    }

    public function testRejectsNonHttpsAndCredentials(): void
    {
        $this->post('/frames/' . $this->frame['public_id'] . '/source/delete');
        foreach (['http://example.org/bild', 'https://nutzer:pw@example.org/bild', 'example.org/bild'] as $url) {
            $this->session->remove('flash');
            $this->saveSource($url, self::KEY);
            self::assertNull($this->sourceRow(), $url);
            self::assertStringContainsString('https-URL', implode(' ', $this->flashMessages()));
        }
        $this->session->remove('flash');
        $this->saveSource(self::URL, 'kurz');
        self::assertNull($this->sourceRow());
        $this->saveSource(self::URL, '');
        self::assertNull($this->sourceRow(), 'neue Quelle braucht einen Schlüssel');
    }

    public function testChangingUrlKeepsKeyAndResetsState(): void
    {
        $this->firstImage();
        $cipher = $this->sourceRow()['key_cipher'] ?? null;
        $this->saveSource('https://example.org/anderer/pfad', '');
        $row = $this->sourceRow();
        self::assertSame('https://example.org/anderer/pfad', $row['url'] ?? null);
        self::assertSame($cipher, $row['key_cipher'] ?? null);
        self::assertNull($row['upstream_etag'] ?? null);
        self::assertNull($row['last_status'] ?? null);

        $this->saveSource('https://example.org/anderer/pfad', 'pkd_neuer-Schluessel-abcd');
        self::assertSame('abcd', $this->sourceRow()['key_hint'] ?? null);
        $this->clock->advance('+61 seconds');
        $this->device($this->frame['key']);
        self::assertSame('Bearer pkd_neuer-Schluessel-abcd', $this->http()->last()['headers']['Authorization']);
        self::assertSame('https://example.org/anderer/pfad', $this->http()->last()['url']);
    }

    public function testSourceTestReportsWithoutTouchingLiveSlot(): void
    {
        $this->http()->respond(self::image(self::anchors()));
        $r = $this->post('/frames/' . $this->frame['public_id'] . '/source/test');
        self::assertSame(303, $r->status);
        self::assertStringContainsString('ok: Quelle antwortet: 200, Bild gültig', implode(' | ', $this->flashMessages()));
        self::assertArrayNotHasKey('If-None-Match', $this->http()->last()['headers']);
        self::assertNull($this->liveSha());
        self::assertNull($this->sourceRow()['last_status'] ?? null);

        $this->session->remove('flash');
        $this->http()->respond(new PullHttpResponse(401));
        $this->post('/frames/' . $this->frame['public_id'] . '/source/test');
        self::assertStringContainsString('error: Die Quelle lehnt den Schlüssel ab (401)', implode(' | ', $this->flashMessages()));

        $this->session->remove('flash');
        $this->http()->respond(self::image(self::pngOf(10, 10)));
        $this->post('/frames/' . $this->frame['public_id'] . '/source/test');
        self::assertStringContainsString('error: Quelle antwortet: 200, aber das Bild ist ungültig', implode(' | ', $this->flashMessages()));
    }

    public function testSourceRoutesNeedCsrf(): void
    {
        foreach (['/source', '/source/delete', '/source/test'] as $suffix) {
            $r = $this->request('POST', '/frames/' . $this->frame['public_id'] . $suffix, ['url' => self::URL, 'key' => self::KEY]);
            self::assertSame(403, $r->status, $suffix);
        }
        self::assertNotNull($this->sourceRow());
        self::assertSame([], $this->http()->requests);
    }

    public function testWithoutPullSecretFeatureIsOff(): void
    {
        $this->app = $this->makeApp(parent::appConfig());
        $page = $this->get('/frames/' . $this->frame['public_id']);
        self::assertStringContainsString('pull_secret fehlt', $page->body);
        self::assertStringNotContainsString('Quelle testen', $page->body);

        self::assertSame(204, $this->device($this->frame['key'])->status);
        self::assertSame([], $this->http()->requests, 'ohne pull_secret keine Abfrage');

        $this->post('/frames/' . $this->frame['public_id'] . '/source/delete');
        $this->session->remove('flash');
        $this->saveSource(self::URL, self::KEY);
        self::assertNull($this->sourceRow());
        self::assertStringContainsString('nicht verfügbar', implode(' ', $this->flashMessages()));
    }

    public function testChangedSecretMarksKeyError(): void
    {
        $this->app = $this->makeApp(['pull_secret' => self::SECRET . '-neu'] + parent::appConfig());
        self::assertSame(204, $this->device($this->frame['key'])->status);
        self::assertSame([], $this->http()->requests);
        self::assertSame('key_error', $this->sourceRow()['last_status'] ?? null);
    }
}
