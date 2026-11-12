<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PicPakFeeder\Auth\AdminAuth;
use PicPakFeeder\Db\UserRepository;
use PicPakFeeder\Image\CropRect;
use PicPakFeeder\Image\FramePacker;
use PicPakFeeder\Image\ImageConverter;
use PicPakFeeder\Image\TileSet;

/** T008 – Upload mit Ausschnitt, Neu aufbereiten behält ihn, Original-Auslieferung, Ausschnitt ändern (contracts/crop.md). */
final class UploadCropTest extends IntegrationTestCase
{
    private const INVALID = 'Ungültiger Bildausschnitt.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    /** @return array<string, string> */
    private static function fields(float $x, float $y, float $w, float $h): array
    {
        return ['crop_x' => (string) $x, 'crop_y' => (string) $y, 'crop_w' => (string) $w, 'crop_h' => (string) $h];
    }

    /** @param array<string, mixed> $post */
    private function upload(string $fixture, array $post): ?string
    {
        $before = $this->imageIds();
        $this->session->remove('flash');
        $r = $this->post('/images', $post, ['image' => $this->fileUpload($fixture)]);
        self::assertSame(303, $r->status);
        self::assertSame('/images', $r->header('Location'));
        $new = array_values(array_diff($this->imageIds(), $before));
        return $new[0] ?? null;
    }

    /** @return array{float,float,float,float}|null */
    private function storedCrop(string $id): ?array
    {
        $r = CropRect::fromRow($this->imageRow($id));
        return $r?->toArray();
    }

    private function frameCodes(string $id): string
    {
        return FramePacker::unpack((string) file_get_contents($this->storageDir . '/frames/' . $id . '.bin'));
    }

    private function assertInvalidCropFlash(): void
    {
        self::assertContains('error: ' . self::INVALID, $this->flashMessages());
    }

    public function testUploadWithValidCrop(): void
    {
        $rect = new CropRect(150, -100, 400, 300);
        $id = $this->upload('portrait.jpg', self::fields(150, -100, 400, 300) + ['dither' => 'atkinson']);
        self::assertNotNull($id, implode(' | ', $this->flashMessages()));
        self::assertEqualsWithDelta([150, -100, 400, 300], $this->storedCrop($id), 1e-9);

        $expected = ImageConverter::convert((string) file_get_contents(self::FIXTURES . '/portrait.jpg'), $rect, 'atkinson');
        $row = $this->imageRow($id);
        self::assertSame($expected->frameSha256, $row['frame_sha256']);
        self::assertSame(3, (int) $row['pipeline_version']);
        // Ergebnis-Frame entspricht dem Rechteck: Füllfläche (x ≥ 150 oder y < 100) rein weiß
        $codes = $this->frameCodes($id);
        for ($y = 0; $y < 300; $y++) {
            for ($x = 0; $x < 400; $x++) {
                if ($x >= 150 || $y < 100) {
                    self::assertSame("\1", $codes[$y * 400 + $x], "($x,$y)");
                }
            }
        }
        // Kacheln wie bisher aus dem Ergebnis
        $set = TileSet::fromBlobs((string) $row['tileset'], (string) $row['tilemap']);
        self::assertSame($codes, $set->compose());
    }

    public function testUploadWithoutCropUsesFillCentered(): void
    {
        $id = $this->upload('landscape.jpg', ['dither' => 'atkinson']);
        self::assertNotNull($id);
        self::assertEqualsWithDelta([100, 0, 600, 450], $this->storedCrop($id), 1e-9);
        self::assertSame('crop', $this->imageRow($id)['fit_mode']);
    }

    public function testUploadWithEmptyCropFieldsUsesDefault(): void
    {
        $id = $this->upload('landscape.jpg', ['crop_x' => '', 'crop_y' => '', 'crop_w' => '', 'crop_h' => '', 'dither' => 'none']);
        self::assertNotNull($id);
        self::assertEqualsWithDelta([100, 0, 600, 450], $this->storedCrop($id), 1e-9);
    }

    public function testUploadWithoutCropButContainUsesContainDefault(): void
    {
        $id = $this->upload('portrait.jpg', ['fit_mode' => 'contain', 'dither' => 'atkinson']);
        self::assertNotNull($id);
        self::assertEqualsWithDelta([-250, 0, 800, 600], $this->storedCrop($id), 1e-9);
        self::assertSame('contain', $this->imageRow($id)['fit_mode']);
    }

    public function testUploadWithPartialCropIsRejected(): void
    {
        $post = self::fields(0, 0, 400, 300);
        unset($post['crop_h']);
        self::assertNull($this->upload('landscape.jpg', $post));
        $this->assertInvalidCropFlash();
        self::assertSame([], glob($this->storageDir . '/*/*') ?: []);
    }

    public function testUploadWithInvalidCropIsRejected(): void
    {
        foreach ([self::fields(0, 0, 40, 30), self::fields(900, 0, 400, 300), self::fields(0, 0, 400, 400),
                     ['crop_x' => 'x', 'crop_y' => '0', 'crop_w' => '400', 'crop_h' => '300']] as $post) {
            self::assertNull($this->upload('landscape.jpg', $post), json_encode($post));
            $this->assertInvalidCropFlash();
        }
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM images'));
        self::assertSame([], glob($this->storageDir . '/*/*') ?: []);
    }

    public function testInvalidCropMessageIsShown(): void
    {
        $this->upload('landscape.jpg', self::fields(0, 0, 40, 30));
        $page = $this->get('/images');
        self::assertStringContainsString(e(self::INVALID), $page->body);
    }

    public function testReconvertKeepsCrop(): void
    {
        $rect = new CropRect(150, -100, 400, 300);
        $id = (string) $this->upload('portrait.jpg', self::fields(150, -100, 400, 300) + ['dither' => 'atkinson']);
        $r = $this->post('/images/' . $id . '/settings', ['dither' => 'none', 'fit_mode' => 'contain']);
        self::assertSame(303, $r->status);
        $row = $this->imageRow($id);
        self::assertSame('none', $row['dither']);
        self::assertEqualsWithDelta([150, -100, 400, 300], $this->storedCrop($id), 1e-9);
        $expected = ImageConverter::convert((string) file_get_contents(self::FIXTURES . '/portrait.jpg'), $rect, 'none');
        self::assertSame($expected->frameSha256, $row['frame_sha256']);
    }

    public function testReconvertLegacyImageUsesFitModeDefault(): void
    {
        $id = (string) $this->upload('portrait.jpg', ['dither' => 'atkinson']);
        $this->pdo->prepare("UPDATE images SET crop_x = NULL, crop_y = NULL, crop_w = NULL, crop_h = NULL, fit_mode = 'contain' WHERE public_id = ?")
            ->execute([$id]);
        $this->post('/images/' . $id . '/settings', ['dither' => 'none']);
        $expected = ImageConverter::convert((string) file_get_contents(self::FIXTURES . '/portrait.jpg'), null, 'none', 'contain');
        self::assertSame($expected->frameSha256, $this->imageRow($id)['frame_sha256']);
        self::assertEqualsWithDelta([-250, 0, 800, 600], $this->storedCrop($id), 1e-9);
    }

    public function testOriginalIsServedWithSession(): void
    {
        $id = (string) $this->upload('landscape.jpg', []);
        $r = $this->get('/images/' . $id . '/original');
        self::assertSame(200, $r->status);
        self::assertSame('image/jpeg', $r->header('Content-Type'));
        self::assertSame('private, max-age=86400, immutable', $r->header('Cache-Control'));
        self::assertSame((string) file_get_contents(self::FIXTURES . '/landscape.jpg'), $r->body);

        $png = (string) $this->upload('tiny.png', []);
        self::assertSame('image/png', $this->get('/images/' . $png . '/original')->header('Content-Type'));
    }

    public function testOriginalNeedsSessionAndOwner(): void
    {
        $id = (string) $this->upload('landscape.jpg', []);
        self::assertSame(404, $this->get('/images/AAAAAAAAAAAAAAAAAAAAAA/original')->status);

        // fremdes Bild
        $other = (new UserRepository($this->pdo))->create('other', AdminAuth::hashPassword('x-very-long-password'), $this->clock->now());
        $this->pdo->prepare('UPDATE images SET owner_id = ? WHERE public_id = ?')->execute([$other, $id]);
        $r = $this->get('/images/' . $id . '/original');
        self::assertSame(404, $r->status);
        self::assertStringNotContainsString("\xFF\xD8", $r->body);
        self::assertSame(404, $this->get('/images/' . $id . '/crop')->status);
        self::assertSame(404, $this->post('/images/' . $id . '/crop', self::fields(0, 0, 400, 300))->status);

        $this->pdo->prepare('UPDATE images SET owner_id = ? WHERE public_id = ?')->execute([$this->adminId, $id]);
        $this->session->destroy();
        $r = $this->get('/images/' . $id . '/original');
        self::assertSame(303, $r->status);
        self::assertSame('/login', $r->header('Location'));
        self::assertSame('', $r->body);
    }

    public function testCropPageRenders(): void
    {
        if (!is_file(PPF_ROOT . '/templates/images/crop.php')) {
            self::markTestSkipped('templates/images/crop.php fehlt noch');
        }
        $id = (string) $this->upload('landscape.jpg', self::fields(10.5, 20, 400, 300));
        $r = $this->get('/images/' . $id . '/crop');
        self::assertSame(200, $r->status);
        self::assertStringContainsString('10.5,20,400,300', $r->body);
        self::assertSame(404, $this->get('/images/AAAAAAAAAAAAAAAAAAAAAA/crop')->status);
    }

    public function testCropPageForLegacyImageShowsDefault(): void
    {
        if (!is_file(PPF_ROOT . '/templates/images/crop.php')) {
            self::markTestSkipped('templates/images/crop.php fehlt noch');
        }
        $id = (string) $this->upload('portrait.jpg', []);
        $this->pdo->prepare("UPDATE images SET crop_x = NULL, crop_y = NULL, crop_w = NULL, crop_h = NULL, fit_mode = 'contain' WHERE public_id = ?")
            ->execute([$id]);
        $r = $this->get('/images/' . $id . '/crop');
        self::assertSame(200, $r->status);
        self::assertStringContainsString('-250,0,800,600', $r->body);
    }

    public function testPostCropReconverts(): void
    {
        $id = (string) $this->upload('landscape.jpg', ['dither' => 'none']);
        $r = $this->post('/images/' . $id . '/crop', self::fields(-400, -225, 1600, 1200) + ['dither' => 'atkinson']);
        self::assertSame(303, $r->status);
        self::assertSame('/images#img-' . $id, $r->header('Location'));
        $row = $this->imageRow($id);
        self::assertEqualsWithDelta([-400, -225, 1600, 1200], $this->storedCrop($id), 1e-9);
        self::assertSame('atkinson', $row['dither']);
        self::assertSame(0, (int) $row['edited']);
        $expected = ImageConverter::convert(
            (string) file_get_contents(self::FIXTURES . '/landscape.jpg'),
            new CropRect(-400, -225, 1600, 1200),
            'atkinson',
        );
        self::assertSame($expected->frameSha256, $row['frame_sha256']);
        $set = TileSet::fromBlobs((string) $row['tileset'], (string) $row['tilemap']);
        self::assertSame($this->frameCodes($id), $set->compose());
        // Original unverändert
        self::assertSame(
            (string) file_get_contents(self::FIXTURES . '/landscape.jpg'),
            (string) file_get_contents($this->storageDir . '/originals/' . $id)
        );
    }

    public function testPostCropWithoutDitherKeepsDither(): void
    {
        $id = (string) $this->upload('landscape.jpg', ['dither' => 'none']);
        $this->post('/images/' . $id . '/crop', self::fields(0, 0, 400, 300));
        self::assertSame('none', $this->imageRow($id)['dither']);
        self::assertEqualsWithDelta([0, 0, 400, 300], $this->storedCrop($id), 1e-9);
    }

    public function testPostInvalidCropChangesNothing(): void
    {
        $id = (string) $this->upload('landscape.jpg', []);
        $before = $this->imageRow($id);
        foreach ([self::fields(0, 0, 40, 30), ['crop_x' => '1', 'dither' => 'none']] as $post) {
            $this->session->remove('flash');
            $r = $this->post('/images/' . $id . '/crop', $post);
            self::assertSame(303, $r->status);
            self::assertSame('/images/' . $id . '/crop', $r->header('Location'));
            $this->assertInvalidCropFlash();
            self::assertSame($before, $this->imageRow($id));
        }
    }

    public function testPostCropOnEditedImageNeedsConfirmation(): void
    {
        $id = (string) $this->upload('portrait.jpg', []);
        $blank = TileSet::blank();
        $this->postJson('/images/' . $id . '/tiles', [
            'tiles' => array_map('base64_encode', $blank->tiles),
            'map' => base64_encode($blank->tilemapBlob()),
        ]);
        $edited = $this->imageRow($id);
        self::assertSame(1, (int) $edited['edited']);

        $this->session->remove('flash');
        $r = $this->post('/images/' . $id . '/crop', self::fields(0, 0, 300, 225));
        self::assertSame(303, $r->status);
        self::assertStringStartsWith('error:', implode('', $this->flashMessages()));
        self::assertSame($edited, $this->imageRow($id));

        $r = $this->post('/images/' . $id . '/crop', self::fields(0, 0, 300, 225) + ['confirm' => '1']);
        self::assertSame(303, $r->status);
        self::assertSame('/images#img-' . $id, $r->header('Location'));
        $row = $this->imageRow($id);
        self::assertSame(0, (int) $row['edited']);
        self::assertEqualsWithDelta([0, 0, 300, 225], $this->storedCrop($id), 1e-9);
        self::assertNotSame($edited['frame_sha256'], $row['frame_sha256']);
    }

    public function testBlankImageHasCrop(): void
    {
        $this->post('/images/new');
        $ids = $this->imageIds();
        self::assertCount(1, $ids);
        self::assertEqualsWithDelta([0, 0, 400, 300], $this->storedCrop($ids[0]), 1e-9);
    }
}
