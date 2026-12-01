<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\App;
use PicPakFeeder\Auth\AdminAuth;
use PicPakFeeder\Config;
use PicPakFeeder\Db\Database;
use PicPakFeeder\Db\Migrator;
use PicPakFeeder\Db\UserRepository;
use PicPakFeeder\FixedClock;
use PicPakFeeder\Http\ArraySessionStore;
use PicPakFeeder\Http\Csrf;
use PicPakFeeder\Http\Request;
use PicPakFeeder\Http\Response;
use PicPakFeeder\Image\ImageStore;

/**
 * Basis für Integrationstests: echte Test-Datenbank (test_db, siehe tests/bootstrap.php),
 * In-Process-Aufrufe von App::handle() ohne HTTP, feste Uhr und temporärer Bildspeicher.
 */
abstract class IntegrationTestCase extends TestCase
{
    /** Di 2026-11-10 09:00 UTC (= 10:00 Europe/Berlin) */
    protected const START = '2026-11-10 09:00:00';
    protected const ADMIN_USER = 'admin';
    protected const ADMIN_PASSWORD = 'correct horse battery staple';
    protected const FIXTURES = __DIR__ . '/../fixtures';

    private const TABLES = [
        'frame_contacts', 'playlist_entries', 'schedule_windows', 'frames', 'images', 'pool_tiles', 'users', 'login_attempts',
        'device_auth_failures', 'frame_upload_keys', 'push_auth_failures', 'frame_pull_sources',
    ];

    private static ?\PDO $sharedPdo = null;

    protected \PDO $pdo;
    protected FixedClock $clock;
    protected ArraySessionStore $session;
    protected ImageStore $store;
    protected string $storageDir;
    protected App $app;
    protected int $adminId = 0;

    /** Vor Admin-POSTs neu anmelden, falls die Sitzung durch Vorstellen der Uhr abgelaufen ist. */
    protected bool $autoRelogin = false;

    /** @var list<string> */
    private array $tmpFiles = [];

    protected function setUp(): void
    {
        if (self::$sharedPdo === null) {
            self::$sharedPdo = Database::connect(Config::load());
            (new Migrator(self::$sharedPdo))->migrate();
        }
        $this->pdo = self::$sharedPdo;
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach (self::TABLES as $table) {
            $this->pdo->exec("TRUNCATE TABLE $table");
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        $this->clock = new FixedClock(self::START);
        $this->session = new ArraySessionStore();
        $this->storageDir = sys_get_temp_dir() . '/ppf-test-' . bin2hex(random_bytes(6));
        mkdir($this->storageDir, 0750, true);
        $this->store = new ImageStore($this->storageDir);
        $this->app = $this->makeApp($this->appConfig());
    }

    protected function tearDown(): void
    {
        self::removeDir($this->storageDir);
        foreach ($this->tmpFiles as $file) {
            @unlink($file);
        }
        $this->tmpFiles = [];
    }

    /** Konfiguration der App unter Test: standardmäßig debug=false (wie prod-Verhalten). @return array<string, mixed> */
    protected function appConfig(): array
    {
        return ['stage' => 'test', 'debug' => false, 'timezone' => 'Europe/Berlin'];
    }

    /** @param array<string, mixed> $values */
    protected function makeApp(array $values): App
    {
        return new App(Config::fromArray($values), $this->clock, $this->pdo, $this->store);
    }

    /**
     * @param array<string, mixed>  $post
     * @param array<string, string> $headers
     * @param array<string, mixed>  $files
     */
    protected function request(
        string $method,
        string $path,
        array $post = [],
        array $headers = [],
        array $files = [],
        string $ip = '203.0.113.5',
        string $body = '',
    ): Response {
        return $this->app->handle(new Request($method, $path, [], $post, $headers, $files, $ip, $body), $this->session);
    }

    /**
     * JSON-POST wie aus dem Editor (fetch): Body roh, CSRF im Header X-CSRF-Token.
     * @param array<mixed>|string $data Array wird JSON-kodiert, String unverändert gesendet
     */
    protected function postJson(string $path, array|string $data, bool $withCsrf = true): Response
    {
        $headers = ['Content-Type' => 'application/json'];
        if ($withCsrf) {
            $headers['X-CSRF-Token'] = Csrf::token($this->session);
        }
        $body = is_string($data) ? $data : json_encode($data, JSON_THROW_ON_ERROR);
        return $this->request('POST', $path, [], $headers, [], '203.0.113.5', $body);
    }

    /** JSON-Antwort dekodieren (Status wird geprüft). @return array<mixed> */
    protected static function json(Response $r, int $status = 200): array
    {
        self::assertSame($status, $r->status, 'Status, Body: ' . substr($r->body, 0, 300));
        self::assertStringStartsWith('application/json', (string) $r->header('Content-Type'));
        $data = json_decode($r->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        return $data;
    }

    protected function get(string $path, array $headers = []): Response
    {
        if ($this->autoRelogin && AdminAuth::currentUserId($this->session, $this->clock->now()) === null) {
            $this->loginAsAdmin();
        }
        return $this->request('GET', $path, [], $headers);
    }

    /**
     * POST mit gültigem CSRF-Token der aktuellen Sitzung.
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     */
    protected function post(string $path, array $post = [], array $files = [], string $ip = '203.0.113.5'): Response
    {
        if ($this->autoRelogin && $path !== '/login' && AdminAuth::currentUserId($this->session, $this->clock->now()) === null) {
            $this->loginAsAdmin();
        }
        return $this->request('POST', $path, $post + [Csrf::FIELD => Csrf::token($this->session)], [], $files, $ip);
    }

    protected function createAdmin(string $username = self::ADMIN_USER, string $password = self::ADMIN_PASSWORD): int
    {
        $this->adminId = (new UserRepository($this->pdo))
            ->create($username, AdminAuth::hashPassword($password), $this->clock->now());
        return $this->adminId;
    }

    protected function loginAsAdmin(): void
    {
        if ($this->adminId === 0) {
            $this->createAdmin();
        }
        $r = $this->post('/login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASSWORD]);
        self::assertSame(303, $r->status, 'Login fehlgeschlagen: ' . $r->body);
        self::assertSame('/', $r->header('Location'));
    }

    /** @return array{public_id: string, key: string} */
    protected function createFrame(string $name): array
    {
        $r = $this->post('/frames', ['name' => $name]);
        self::assertSame(200, $r->status, 'Rahmen anlegen fehlgeschlagen');
        $key = self::extractKey($r->body);
        $publicId = $this->frameRow($name)['public_id'];
        return ['public_id' => (string) $publicId, 'key' => $key];
    }

    protected static function extractKey(string $html): string
    {
        self::assertSame(1, preg_match('#id="device-key"[^>]*>(ppk_[A-Za-z0-9_-]{43})<#', $html, $m), 'Key nicht in der Antwort');
        return $m[1];
    }

    /** Lädt eine Fixture hoch und liefert die public_id des neuen Bilds. */
    protected function uploadImage(string $fixture, string $fit = 'crop', string $dither = 'atkinson'): string
    {
        $before = $this->imageIds();
        $r = $this->post('/images', ['fit_mode' => $fit, 'dither' => $dither], ['image' => $this->fileUpload($fixture)]);
        self::assertSame(303, $r->status);
        $new = array_values(array_diff($this->imageIds(), $before));
        self::assertCount(1, $new, 'Upload hat kein Bild angelegt: ' . implode(' | ', $this->flashMessages()));
        return $new[0];
    }

    /**
     * Lädt den Farbverlauf (fixtures/gradient.rgb als PNG) hoch – bei ihm unterscheiden sich Atkinson und
     * „kein Dithering" sicher (die anderen Fixtures bestehen aus fast reinen Palettenfarben).
     */
    protected function uploadGradient(string $dither = 'atkinson'): string
    {
        $rgb = (string) file_get_contents(self::FIXTURES . '/gradient.rgb');
        $img = imagecreatetruecolor(400, 300);
        for ($y = 0, $o = 0; $y < 300; $y++) {
            for ($x = 0; $x < 400; $x++, $o += 3) {
                imagesetpixel($img, $x, $y, (ord($rgb[$o]) << 16) | (ord($rgb[$o + 1]) << 8) | ord($rgb[$o + 2]));
            }
        }
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        $before = $this->imageIds();
        $r = $this->post('/images', ['dither' => $dither], ['image' => $this->fileUpload('gradient.png', $png)]);
        self::assertSame(303, $r->status);
        $new = array_values(array_diff($this->imageIds(), $before));
        self::assertCount(1, $new, 'Upload hat kein Bild angelegt: ' . implode(' | ', $this->flashMessages()));
        return $new[0];
    }

    /** Baut einen $_FILES-Eintrag mit einer temporären Kopie der Fixture (bzw. beliebigem Inhalt). @return array<string, mixed> */
    protected function fileUpload(string $fixture, ?string $content = null, ?string $name = null): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ppf-up-');
        self::assertIsString($tmp);
        $this->tmpFiles[] = $tmp;
        $bytes = $content ?? (string) file_get_contents(self::FIXTURES . '/' . $fixture);
        file_put_contents($tmp, $bytes);
        return [
            'name' => $name ?? $fixture,
            'type' => 'application/octet-stream',
            'tmp_name' => $tmp,
            'error' => UPLOAD_ERR_OK,
            'size' => strlen($bytes),
        ];
    }

    /** Geräteabruf GET /api/device/v1/frame mit Bearer-Key. @param array<string, string> $headers */
    protected function device(string $key, array $headers = [], string $ip = '198.51.100.7'): Response
    {
        return $this->request('GET', '/api/device/v1/frame', [], ['Authorization' => 'Bearer ' . $key] + $headers, [], $ip);
    }

    /** Spec 008: Upload-Schlüssel über die Admin-Oberfläche erzeugen, Klartext aus der Einmal-Seite. */
    protected function createUploadKey(string $framePublicId): string
    {
        $r = $this->post('/frames/' . $framePublicId . '/upload-key');
        self::assertSame(200, $r->status, 'Upload-Schlüssel erzeugen fehlgeschlagen');
        self::assertSame('no-store', $r->header('Cache-Control'));
        self::assertSame(1, preg_match('#id="upload-key"[^>]*>(ppu_[A-Za-z0-9_-]{43})<#', $r->body, $m), 'Schlüssel nicht in der Antwort');
        return $m[1];
    }

    /**
     * Spec 008: PUT /api/push/v1/frames/{id}/image.
     * @param array<string, mixed>  $query
     * @param array<string, string> $headers zusätzliche Header (überschreiben die Standardwerte)
     */
    protected function push(
        ?string $key,
        string $framePublicId,
        string $body,
        array $query = [],
        array $headers = [],
        string $ip = '192.0.2.10',
    ): Response {
        $h = $headers + ['Content-Type' => 'image/png'];
        if ($key !== null && !isset($h['Authorization'])) {
            $h['Authorization'] = 'Bearer ' . $key;
        }
        return $this->app->handle(
            new Request('PUT', '/api/push/v1/frames/' . $framePublicId . '/image', $query, [], $h, [], $ip, $body),
            $this->session
        );
    }

    /** PNG aus GD; $fill = RGB einer Füllfarbe. */
    protected static function pngOf(int $w, int $h, array $fill = [255, 255, 255]): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, $fill[0], $fill[1], $fill[2]));
        ob_start();
        imagepng($img);
        return (string) ob_get_clean();
    }

    /** @return array<string, mixed> */
    protected function frameRow(string $name): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM frames WHERE name = ?');
        $stmt->execute([$name]);
        $row = $stmt->fetch();
        self::assertIsArray($row, "Rahmen $name fehlt");
        return $row;
    }

    /** @return array<string, mixed> */
    protected function imageRow(string $publicId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM images WHERE public_id = ?');
        $stmt->execute([$publicId]);
        $row = $stmt->fetch();
        self::assertIsArray($row, "Bild $publicId fehlt");
        return $row;
    }

    /** @return list<string> */
    protected function imageIds(): array
    {
        return array_map('strval', $this->pdo->query('SELECT public_id FROM images ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Flash-Meldungen der Sitzung (ohne sie zu verbrauchen). @return list<string> */
    protected function flashMessages(): array
    {
        $flash = $this->session->get('flash', []);
        return array_map(static fn (array $f): string => $f['type'] . ': ' . $f['message'], is_array($flash) ? $flash : []);
    }

    protected function countRows(string $sql, array $params = []): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    private static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($dir);
    }
}
