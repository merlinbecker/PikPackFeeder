<?php
declare(strict_types=1);

namespace PicPakFeeder\Admin;

use PicPakFeeder\Db\FrameRepository;
use PicPakFeeder\Db\ImageRepository;
use PicPakFeeder\Db\PlaylistRepository;
use PicPakFeeder\Http\Request;
use PicPakFeeder\Http\Response;
use PicPakFeeder\Image\ConversionResult;
use PicPakFeeder\Image\CropRect;
use PicPakFeeder\Image\ImageConverter;
use PicPakFeeder\Image\ImageStore;
use PicPakFeeder\Image\InvalidCrop;
use PicPakFeeder\Image\InvalidImage;
use PicPakFeeder\Image\TileStore;
use PicPakFeeder\Log;
use PicPakFeeder\Playlist\PlaylistService;
use PicPakFeeder\Util\RandomId;

final class ImageController
{
    public const MAX_BYTES = 20 * 1024 * 1024;
    private const FIT_MODES = ['crop', 'contain'];
    private const DITHERS = ['atkinson', 'none'];

    public function __construct(
        private readonly AdminContext $ctx,
        private readonly ImageRepository $images,
        private readonly PlaylistRepository $playlists,
        private readonly ImageStore $store,
        private readonly FrameRepository $frames,
    ) {
    }

    public function index(): Response
    {
        return $this->ctx->page('images/index', ['images' => $this->images->listByOwner($this->ctx->userId)]);
    }

    public function upload(Request $request): Response
    {
        $back = Response::redirect('/images');
        $file = $request->files['image'] ?? null;
        $error = is_array($file) ? (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;

        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE
            || ($error === UPLOAD_ERR_OK && (int) $file['size'] > self::MAX_BYTES)) {
            $this->ctx->flash('error', 'Die Datei ist zu groß (maximal 20 MB).');
            return $back;
        }
        if ($error !== UPLOAD_ERR_OK) {
            $this->ctx->flash('error', 'Bitte eine Bilddatei auswählen.');
            return $back;
        }
        $tmp = (string) $file['tmp_name'];
        // In Tests wird kein echter HTTP-Upload verwendet; im Web-Betrieb muss es ein Upload sein
        if (!defined('PPF_TESTING') && !is_uploaded_file($tmp)) {
            $this->ctx->flash('error', 'Ungültiger Upload.');
            return $back;
        }
        $bytes = (string) file_get_contents($tmp);
        if (strlen($bytes) > self::MAX_BYTES) {
            $this->ctx->flash('error', 'Die Datei ist zu groß (maximal 20 MB).');
            return $back;
        }

        // Ausschnitt (contracts/crop.md); ohne crop_*-Felder Standard aus fit_mode (alte Formulare), sonst „Füllen"
        $fit = $this->choice($request->input('fit_mode', 'crop'), self::FIT_MODES);
        $dither = $this->choice($request->input('dither', 'atkinson'), self::DITHERS);

        try {
            $result = ImageConverter::convert($bytes, CropRect::fromForm($request->post), $dither, $fit);
        } catch (InvalidCrop) {
            $this->ctx->flash('error', InvalidCrop::MESSAGE);
            return $back;
        } catch (InvalidImage $e) {
            $this->ctx->flash('error', $e->getMessage());
            return $back;
        }

        $tiles = TileStore::fromFrame($result->frame);
        $publicId = RandomId::generate();
        $this->store->saveOriginal($publicId, $bytes);
        $this->store->saveFrame($publicId, $result->frame);
        $this->store->savePreview($publicId, $result->previewPng);

        $title = trim((string) ($file['name'] ?? ''));
        $title = $title === '' ? 'Bild' : preg_replace('/\.(jpe?g|png)$/i', '', $title);
        $this->images->create($this->ctx->userId, $publicId, [
            'title' => (string) $title,
            'mime' => $result->mime,
            'bytes' => strlen($bytes),
            'width' => $result->width,
            'height' => $result->height,
            'fit_mode' => $fit,
            'dither' => $dither,
            'crop' => $result->crop,
            'frame_sha256' => $result->frameSha256,
            'pipeline_version' => ImageConverter::PIPELINE_VERSION,
            'tileset' => $tiles->tilesetBlob(),
            'tilemap' => $tiles->tilemapBlob(),
        ], $this->ctx->now);
        Log::info('image uploaded', ['image' => $publicId, 'bytes' => strlen($bytes)]);

        $this->ctx->flash('ok', 'Bild hochgeladen und aufbereitet.');
        return $back;
    }

    /**
     * Neu aufbereiten mit anderem Dithering; der gespeicherte Ausschnitt bleibt (bei Bestandsbildern ohne
     * Ausschnitt: Standard aus fit_mode). fit_mode im Formular wird ignoriert. Überschreibt
     * Editor-Änderungen, daher bei bearbeiteten Bildern nur mit Bestätigung (Feld confirm=1).
     * @param array<string, string> $p
     */
    public function settings(Request $request, array $p): Response
    {
        $image = $this->images->findByPublicId($this->ctx->userId, $p['id']);
        if ($image === null) {
            return $this->ctx->page('not-found', [], 404);
        }
        $back = Response::redirect('/images#img-' . $image['public_id']);
        if ((int) $image['edited'] === 1 && $request->input('confirm') !== '1') {
            $this->ctx->flash('error', 'Das Bild wurde im Editor bearbeitet. Neu aufbereiten überschreibt diese Änderungen – '
                . 'bitte das Häkchen „Änderungen verwerfen" setzen.');
            return $back;
        }
        $dither = $this->choice($request->input('dither', (string) $image['dither']), self::DITHERS);
        try {
            $this->reconvert($image, CropRect::fromRow($image), $dither);
        } catch (InvalidCrop) {
            // gespeicherter Ausschnitt passt nicht (mehr) zum Original → Standard
            $this->reconvert($image, null, $dither);
        }
        $this->ctx->flash('ok', 'Bild neu aufbereitet.');
        return $back;
    }

    /** GET /images/{id}/crop – Seite „Ausschnitt ändern". @param array<string, string> $p */
    public function cropPage(array $p): Response
    {
        $image = $this->images->findByPublicId($this->ctx->userId, $p['id']);
        if ($image === null) {
            return $this->ctx->page('not-found', [], 404);
        }
        $crop = CropRect::fromRow($image)
            ?? ImageConverter::defaultCrop($this->store->readOriginal($image['public_id']), $this->fitMode($image));
        return $this->ctx->page('images/crop', ['image' => $image, 'crop' => $crop]);
    }

    /**
     * POST /images/{id}/crop – neuen Ausschnitt übernehmen (Felder crop_*, dither, bei edited confirm=1).
     * @param array<string, string> $p
     */
    public function saveCrop(Request $request, array $p): Response
    {
        $image = $this->images->findByPublicId($this->ctx->userId, $p['id']);
        if ($image === null) {
            return $this->ctx->page('not-found', [], 404);
        }
        $again = Response::redirect('/images/' . $image['public_id'] . '/crop');
        if ((int) $image['edited'] === 1 && $request->input('confirm') !== '1') {
            $this->ctx->flash('error', 'Das Bild wurde im Editor bearbeitet. Ein neuer Ausschnitt überschreibt diese Änderungen – '
                . 'bitte das Häkchen „Änderungen verwerfen" setzen.');
            return $again;
        }
        $dither = $this->choice($request->input('dither', (string) $image['dither']), self::DITHERS);
        try {
            // fehlen alle crop_*-Felder: „Füllen, mittig" (contracts/crop.md)
            $crop = CropRect::fromForm($request->post) ?? ImageConverter::defaultCrop($this->store->readOriginal($image['public_id']), 'crop');
            $this->reconvert($image, $crop, $dither);
        } catch (InvalidCrop) {
            $this->ctx->flash('error', InvalidCrop::MESSAGE);
            return $again;
        }
        Log::info('image cropped', ['image' => $image['public_id'], 'crop' => $crop->csv()]);
        $this->ctx->flash('ok', 'Ausschnitt übernommen und Bild neu aufbereitet.');
        return Response::redirect('/images#img-' . $image['public_id']);
    }

    /** GET /images/{id}/original – Original für den Ausschnitt-Dialog (nur mit Sitzung, eigenes Bild). @param array<string, string> $p */
    public function original(array $p): Response
    {
        $image = $this->images->findByPublicId($this->ctx->userId, $p['id']);
        if ($image === null) {
            return $this->ctx->page('not-found', [], 404);
        }
        $bytes = $this->store->readOriginal($image['public_id']);
        // Originale sind unveränderlich (Kopien bekommen eine neue ID) → privat im Browser cachen.
        // Cropper.js lädt das Bild intern mehrfach; mit no-store wurde es jedes Mal neu übertragen.
        return new Response(200, [
            'Content-Type' => (string) $image['original_mime'],   // ENUM: nur image/jpeg | image/png
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'private, max-age=86400, immutable',
            'Content-Disposition' => 'inline',
        ], $bytes);
    }

    /**
     * Aus dem Original neu aufbereiten, Frame/Vorschau/Kacheln und Ausschnitt speichern, edited=0.
     * @param array<string, mixed> $image
     * @throws InvalidCrop
     */
    private function reconvert(array $image, ?CropRect $crop, string $dither): ConversionResult
    {
        $publicId = (string) $image['public_id'];
        $fit = $this->fitMode($image);
        $result = ImageConverter::convert($this->store->readOriginal($publicId), $crop, $dither, $fit);
        $this->store->saveFrame($publicId, $result->frame);
        $this->store->savePreview($publicId, $result->previewPng);
        $tiles = TileStore::fromFrame($result->frame);
        $this->images->updateConversion(
            (int) $image['id'],
            $fit,
            $dither,
            $result->frameSha256,
            ImageConverter::PIPELINE_VERSION,
            $tiles->tilesetBlob(),
            $tiles->tilemapBlob(),
            $result->crop,
        );
        return $result;
    }

    /** @param array<string, mixed> $image */
    private function fitMode(array $image): string
    {
        return $this->choice((string) ($image['fit_mode'] ?? 'crop'), self::FIT_MODES);
    }

    /** POST /images/{id}/duplicate – unabhängige Kopie „<Titel> (Kopie)" ohne Playlist. @param array<string, string> $p */
    public function duplicate(Request $request, array $p): Response
    {
        $image = $this->images->findByPublicId($this->ctx->userId, $p['id']);
        if ($image === null) {
            return $this->ctx->page('not-found', [], 404);
        }
        $copy = ImageCopy::create($this->images, $this->store, $image, $this->ctx->userId, $this->ctx->now);
        $this->ctx->flash('ok', 'Kopie angelegt.');
        return Response::redirect('/images#img-' . $copy['public_id']);
    }

    /** POST /images/{id}/rename – Feld title, 1–128 Zeichen. @param array<string, string> $p */
    public function rename(Request $request, array $p): Response
    {
        $image = $this->images->findByPublicId($this->ctx->userId, $p['id']);
        if ($image === null) {
            return $this->ctx->page('not-found', [], 404);
        }
        $title = trim($request->input('title'));
        $len = mb_strlen($title);
        if ($len < 1 || $len > 128 || !mb_check_encoding($title, 'UTF-8')) {
            $this->ctx->flash('error', 'Der Name muss 1 bis 128 Zeichen lang sein.');
        } else {
            $this->images->rename((int) $image['id'], $title);
            $this->ctx->flash('ok', 'Bild umbenannt.');
        }
        return Response::redirect('/images#img-' . $image['public_id']);
    }

    /** @param array<string, string> $p */
    public function delete(Request $request, array $p): Response
    {
        $image = $this->images->findByPublicId($this->ctx->userId, $p['id']);
        if ($image === null) {
            return $this->ctx->page('not-found', [], 404);
        }
        $this->switchAwayFrom((int) $image['id']);
        $this->images->delete((int) $image['id']);
        $this->playlists->renumberAll();
        $this->store->delete($image['public_id']);
        Log::info('image deleted', ['image' => $image['public_id']]);
        $this->ctx->flash('ok', 'Bild gelöscht.');
        return Response::redirect('/images');
    }

    /** @param array<string, string> $p */
    public function preview(array $p): Response
    {
        $image = $this->images->findByPublicId($this->ctx->userId, $p['id']);
        if ($image === null) {
            return $this->ctx->page('not-found', [], 404);
        }
        return new Response(200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ], $this->store->readPreview($image['public_id']));
    }

    /** Rahmen, die dieses Bild gerade zeigen, vor dem Löschen auf ihr nächstes Bild umstellen. */
    private function switchAwayFrom(int $imageId): void
    {
        $service = new PlaylistService($this->frames, $this->playlists, $this->store);
        foreach ($this->playlists->entriesForImage($imageId) as $row) {
            $service->beforeEntryRemoval((int) $row['frame_id'], (int) $row['id'], $this->ctx->now);
        }
    }

    /** @param list<string> $allowed */
    private function choice(string $value, array $allowed): string
    {
        return in_array($value, $allowed, true) ? $value : $allowed[0];
    }
}
