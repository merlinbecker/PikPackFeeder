<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PicPakFeeder\Admin\ImageController;
use PicPakFeeder\Image\ImageConverter;

/** T045 – Upload, Validierung, Vorschau, Neu-Konvertierung, Löschen (FR-010–FR-015). */
final class ImageUploadTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    private function assertFilesExist(string $id): void
    {
        self::assertFileExists($this->storageDir . '/originals/' . $id);
        self::assertFileExists($this->storageDir . '/frames/' . $id . '.bin');
        self::assertFileExists($this->storageDir . '/previews/' . $id . '.png');
    }

    private function uploadExpectingError(array $file, string $message): void
    {
        $this->session->remove('flash');
        $r = $this->post('/images', ['fit_mode' => 'crop', 'dither' => 'atkinson'], ['image' => $file]);
        self::assertSame(303, $r->status);
        self::assertSame('/images', $r->header('Location'));
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM images'));
        // Fehlermeldung erscheint auf der nächsten Seite
        $page = $this->get('/images');
        self::assertStringContainsString('flash-error', $page->body);
        self::assertStringContainsString(e($message), $page->body);
        self::assertSame([], glob($this->storageDir . '/*/*') ?: []);
    }

    public function testJpegUpload(): void
    {
        $id = $this->uploadImage('landscape.jpg');
        $row = $this->imageRow($id);
        self::assertSame('image/jpeg', $row['original_mime']);
        self::assertSame('landscape', $row['title']);
        self::assertSame(800, (int) $row['original_width']);
        self::assertSame(450, (int) $row['original_height']);
        self::assertSame('crop', $row['fit_mode']);
        self::assertSame('atkinson', $row['dither']);
        self::assertSame(ImageConverter::PIPELINE_VERSION, (int) $row['pipeline_version']);
        self::assertSame((int) $this->adminId, (int) $row['owner_id']);
        self::assertSame(filesize(self::FIXTURES . '/landscape.jpg'), (int) $row['original_bytes']);
        $this->assertFilesExist($id);

        $frame = (string) file_get_contents($this->storageDir . '/frames/' . $id . '.bin');
        self::assertSame(30000, strlen($frame));
        self::assertSame(hash('sha256', $frame), $row['frame_sha256']);
        self::assertSame(
            (string) file_get_contents(self::FIXTURES . '/landscape.jpg'),
            (string) file_get_contents($this->storageDir . '/originals/' . $id)
        );

        $page = $this->get('/images');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('/images/' . $id . '/preview.png', $page->body);
        self::assertStringContainsString('800×450 px', $page->body);
    }

    public function testPngUploadWithContain(): void
    {
        $id = $this->uploadImage('transparent.png', 'contain', 'none');
        $row = $this->imageRow($id);
        self::assertSame('image/png', $row['original_mime']);
        self::assertSame('contain', $row['fit_mode']);
        self::assertSame('none', $row['dither']);
        $this->assertFilesExist($id);
    }

    public function testUploadIsDeterministic(): void
    {
        $a = $this->uploadImage('portrait.jpg');
        $b = $this->uploadImage('portrait.jpg');
        self::assertNotSame($a, $b);
        self::assertSame($this->imageRow($a)['frame_sha256'], $this->imageRow($b)['frame_sha256']);
    }

    public function testPreviewWithSession(): void
    {
        $id = $this->uploadImage('corners.png');
        $r = $this->get('/images/' . $id . '/preview.png');
        self::assertSame(200, $r->status);
        self::assertSame('image/png', $r->header('Content-Type'));
        $img = imagecreatefromstring($r->body);
        self::assertInstanceOf(\GdImage::class, $img);
        self::assertSame(400, imagesx($img));
        self::assertSame(300, imagesy($img));
    }

    public function testPreviewWithoutSessionIsDenied(): void
    {
        $id = $this->uploadImage('corners.png');
        $this->session->destroy();
        $r = $this->get('/images/' . $id . '/preview.png');
        self::assertSame(303, $r->status);
        self::assertSame('/login', $r->header('Location'));
        self::assertSame('', $r->body);
    }

    public function testPreviewOfUnknownImageIs404(): void
    {
        self::assertSame(404, $this->get('/images/AAAAAAAAAAAAAAAAAAAAAA/preview.png')->status);
        self::assertSame(404, $this->get('/images/..%2F..%2Fetc/preview.png')->status);
    }

    public function testTooLargeRejected(): void
    {
        $file = $this->fileUpload('tiny.png');
        $file['size'] = ImageController::MAX_BYTES + 1;
        $this->uploadExpectingError($file, 'Die Datei ist zu groß (maximal 20 MB).');

        $file = $this->fileUpload('tiny.png');
        $file['error'] = UPLOAD_ERR_INI_SIZE;
        $this->uploadExpectingError($file, 'Die Datei ist zu groß (maximal 20 MB).');
    }

    public function testActualContentOver20MbRejected(): void
    {
        // Angegebene Größe klein, tatsächlicher Inhalt > 20 MB -> Inhalt zählt
        $file = $this->fileUpload('x.jpg', str_repeat("\0", ImageController::MAX_BYTES + 1));
        $file['size'] = 10;
        $this->uploadExpectingError($file, 'Die Datei ist zu groß (maximal 20 MB).');
    }

    public function testGifRejected(): void
    {
        $gd = imagecreatetruecolor(10, 10);
        ob_start();
        imagegif($gd);
        $gif = (string) ob_get_clean();
        $this->uploadExpectingError($this->fileUpload('bild.gif', $gif), 'Die Datei ist kein JPEG- oder PNG-Bild.');
    }

    public function testTextWithJpgExtensionRejected(): void
    {
        $this->uploadExpectingError(
            $this->fileUpload('foto.jpg', "Das ist kein Bild\n", 'foto.jpg'),
            'Die Datei ist kein JPEG- oder PNG-Bild.'
        );
    }

    public function testHugeDimensionsRejected(): void
    {
        $this->session->remove('flash');
        $this->post('/images', [], ['image' => $this->fileUpload('huge-header.png')]);
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM images'));
        self::assertStringStartsWith('error:', implode('', $this->flashMessages()));
    }

    public function testNoFileSelected(): void
    {
        $this->uploadExpectingError(
            ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0],
            'Bitte eine Bilddatei auswählen.'
        );
    }

    public function testTitleIsEscaped(): void
    {
        $this->post('/images', [], ['image' => $this->fileUpload('tiny.png', null, '<img src=x onerror=alert(1)>.png')]);
        $body = $this->get('/images')->body;
        self::assertStringNotContainsString('<img src=x', $body);
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $body);
    }

    public function testChangeSettingsReconverts(): void
    {
        $id = $this->uploadGradient('atkinson');
        $before = $this->imageRow($id);
        $beforePreview = (string) file_get_contents($this->storageDir . '/previews/' . $id . '.png');

        // Spec 005: Neu aufbereiten ändert nur das Dithering, Ausschnitt/fit_mode bleiben
        $r = $this->post('/images/' . $id . '/settings', ['fit_mode' => 'contain', 'dither' => 'none']);
        self::assertSame(303, $r->status);
        $after = $this->imageRow($id);
        self::assertSame('crop', $after['fit_mode']);
        self::assertSame('none', $after['dither']);
        self::assertNotSame($before['frame_sha256'], $after['frame_sha256']);
        $frame = (string) file_get_contents($this->storageDir . '/frames/' . $id . '.bin');
        self::assertSame($after['frame_sha256'], hash('sha256', $frame));
        self::assertNotSame($beforePreview, (string) file_get_contents($this->storageDir . '/previews/' . $id . '.png'));

        // Zurück zu den alten Einstellungen -> bitgleich wie vorher
        $this->post('/images/' . $id . '/settings', ['fit_mode' => 'crop', 'dither' => 'atkinson']);
        self::assertSame($before['frame_sha256'], $this->imageRow($id)['frame_sha256']);
    }

    public function testDeleteRemovesFilesAndPlaylistEntries(): void
    {
        $id = $this->uploadImage('landscape.jpg');
        $keep = $this->uploadImage('portrait.jpg');
        $f1 = $this->createFrame('Büro');
        $f2 = $this->createFrame('Küche');
        foreach ([$f1, $f2] as $f) {
            $this->post('/frames/' . $f['public_id'] . '/playlist', ['action' => 'add', 'image' => $id]);
            $this->post('/frames/' . $f['public_id'] . '/playlist', ['action' => 'add', 'image' => $keep]);
        }
        self::assertSame(4, $this->countRows('SELECT COUNT(*) FROM playlist_entries'));

        $r = $this->post('/images/' . $id . '/delete');
        self::assertSame(303, $r->status);
        self::assertSame([$keep], $this->imageIds());
        self::assertFileDoesNotExist($this->storageDir . '/originals/' . $id);
        self::assertFileDoesNotExist($this->storageDir . '/frames/' . $id . '.bin');
        self::assertFileDoesNotExist($this->storageDir . '/previews/' . $id . '.png');
        $this->assertFilesExist($keep);
        self::assertSame(2, $this->countRows('SELECT COUNT(*) FROM playlist_entries'));
        // Positionen bleiben 0-basiert lückenlos
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM playlist_entries WHERE position <> 0'));
        self::assertSame(404, $this->get('/images/' . $id . '/preview.png')->status);
    }

    public function testDeleteUnknownImageIs404(): void
    {
        self::assertSame(404, $this->post('/images/AAAAAAAAAAAAAAAAAAAAAA/delete')->status);
        self::assertSame(404, $this->post('/images/AAAAAAAAAAAAAAAAAAAAAA/settings', ['fit_mode' => 'crop'])->status);
    }
}
