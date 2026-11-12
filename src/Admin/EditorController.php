<?php
declare(strict_types=1);

namespace PicPakFeeder\Admin;

use PicPakFeeder\Db\ImageRepository;
use PicPakFeeder\Http\Request;
use PicPakFeeder\Http\Response;
use PicPakFeeder\Image\CropRect;
use PicPakFeeder\Image\FramePacker;
use PicPakFeeder\Image\ImageConverter;
use PicPakFeeder\Image\ImageStore;
use PicPakFeeder\Image\InvalidTileData;
use PicPakFeeder\Image\PreviewRenderer;
use PicPakFeeder\Image\TileSet;
use PicPakFeeder\Image\TileStore;
use PicPakFeeder\Log;
use PicPakFeeder\Util\RandomId;

/** Kachel-Pixel-Editor: Seite, Kachelstand laden/speichern, neues leeres Bild (contracts/editor-api.md). */
final class EditorController
{
    private readonly TileStore $tiles;

    public function __construct(
        private readonly AdminContext $ctx,
        private readonly ImageRepository $images,
        private readonly ImageStore $store,
    ) {
        $this->tiles = new TileStore($images, $store);
    }

    /** @param array<string, string> $p */
    public function page(array $p): Response
    {
        $image = $this->images->findByPublicId($this->ctx->userId, $p['id']);
        if ($image === null) {
            return $this->ctx->page('not-found', [], 404);
        }
        return $this->ctx->page('images/edit', ['image' => $image]);
    }

    /** GET /images/{id}/tiles.json @param array<string, string> $p */
    public function load(array $p): Response
    {
        $image = $this->images->findByPublicId($this->ctx->userId, $p['id']);
        if ($image === null) {
            return self::notFound();
        }
        return self::state($this->tiles->load($image), (bool) $image['edited'], (string) $image['frame_sha256']);
    }

    /** POST /images/{id}/tiles @param array<string, string> $p */
    public function save(Request $request, array $p): Response
    {
        $image = $this->images->findByPublicId($this->ctx->userId, $p['id']);
        if ($image === null) {
            return self::notFound();
        }
        $data = JsonBody::parse($request);
        if ($data instanceof Response) {
            return $data;
        }
        try {
            $set = self::decode($data);
        } catch (InvalidTileData $e) {
            return Response::json(['error' => $e->reason, 'message' => $e->getMessage()], 422);
        }
        if (($data['as_copy'] ?? false) === true) {
            // „Als Kopie speichern": Ausgangsbild bleibt unverändert, der Stand landet in einer neuen Kopie
            $copy = ImageCopy::create($this->images, $this->store, $image, $this->ctx->userId, $this->ctx->now);
            $saved = $this->tiles->save($copy, $set);
            $publicId = (string) $copy['public_id'];
            return self::state($saved['tiles'], true, $saved['sha256'], 201, [
                'edit_url' => '/images/' . $publicId . '/edit',
                'public_id' => $publicId,
            ]);
        }
        $saved = $this->tiles->save($image, $set);
        return self::state($saved['tiles'], true, $saved['sha256']);
    }

    /** POST /images/new – leeres weißes Bild anlegen und in den Editor springen. */
    public function create(): Response
    {
        $set = TileSet::blank();
        $codes = $set->compose();
        $frame = FramePacker::pack($codes);
        $original = self::whitePng();

        $publicId = RandomId::generate();
        $this->store->saveOriginal($publicId, $original);
        $this->store->saveFrame($publicId, $frame);
        $this->store->savePreview($publicId, PreviewRenderer::render($codes));
        $this->images->create($this->ctx->userId, $publicId, [
            'title' => 'Neues Bild ' . fmt_time($this->ctx->now),
            'mime' => 'image/png',
            'bytes' => strlen($original),
            'width' => FramePacker::WIDTH,
            'height' => FramePacker::HEIGHT,
            'fit_mode' => 'crop',
            'dither' => 'none',
            'crop' => new CropRect(0, 0, FramePacker::WIDTH, FramePacker::HEIGHT),
            'frame_sha256' => hash('sha256', $frame),
            'pipeline_version' => ImageConverter::PIPELINE_VERSION,
            'tileset' => $set->tilesetBlob(),
            'tilemap' => $set->tilemapBlob(),
        ], $this->ctx->now);
        Log::info('blank image created', ['image' => $publicId]);
        return Response::redirect('/images/' . $publicId . '/edit');
    }

    /** @param array<mixed> $data @throws InvalidTileData */
    private static function decode(array $data): TileSet
    {
        $rawTiles = $data['tiles'] ?? null;
        if (!is_array($rawTiles) || !array_is_list($rawTiles) || $rawTiles === [] || count($rawTiles) > TileSet::MAX_TILES) {
            throw new InvalidTileData('invalid_tiles', 'Es werden 1 bis 300 Kacheln erwartet');
        }
        $tiles = [];
        foreach ($rawTiles as $raw) {
            $tile = JsonBody::base64($raw);
            if ($tile === null || strlen($tile) !== TileSet::TILE_BYTES) {
                throw new InvalidTileData('invalid_tiles', 'Jede Kachel muss Base64 von genau 100 Byte sein');
            }
            $tiles[] = $tile;
        }
        $map = JsonBody::base64($data['map'] ?? null);
        if ($map === null) {
            throw new InvalidTileData('invalid_map', 'Map fehlt oder ist kein Base64');
        }
        return new TileSet($tiles, TileSet::decodeMap($map));
    }

    /** @param array<string, string> $extra */
    private static function state(TileSet $set, bool $edited, string $etag, int $status = 200, array $extra = []): Response
    {
        return Response::json([
            'tiles' => array_map('base64_encode', $set->tiles),
            'map' => base64_encode($set->tilemapBlob()),
            'edited' => $edited,
            'etag' => $etag,
        ] + $extra, $status)->withHeader('Cache-Control', 'no-store');
    }

    private static function notFound(): Response
    {
        return Response::json(['error' => 'not_found'], 404);
    }

    /** 400×300 weißes PNG als „Original", damit „Neu aufbereiten" auch hier funktioniert. */
    private static function whitePng(): string
    {
        $img = imagecreate(FramePacker::WIDTH, FramePacker::HEIGHT);
        imagecolorallocate($img, 255, 255, 255);
        ob_start();
        imagepng($img, null, 9);
        return (string) ob_get_clean();
    }
}
