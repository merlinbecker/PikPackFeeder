<?php
declare(strict_types=1);

namespace PicPakFeeder\Admin;

use PicPakFeeder\Db\PoolRepository;
use PicPakFeeder\Http\Request;
use PicPakFeeder\Http\Response;
use PicPakFeeder\Image\TileSet;

/** Globaler Kachel-Pool, max. 16 Plätze (contracts/editor-api.md, US4). */
final class PoolController
{
    public const FULL_MESSAGE = 'Pool ist voll (16). Bitte zuerst eine Kachel löschen.';

    public function __construct(
        private readonly AdminContext $ctx,
        private readonly PoolRepository $pool,
    ) {
    }

    /** GET /pool.json → [{slot, tile}] */
    public function list(): Response
    {
        $out = array_map(
            static fn (array $r): array => ['slot' => $r['slot'], 'tile' => base64_encode($r['data'])],
            $this->pool->listByOwner($this->ctx->userId)
        );
        return Response::json($out)->withHeader('Cache-Control', 'no-store');
    }

    /** POST /pool {tile} → 201 {slot} | 200 {slot} (schon vorhanden) | 409 pool_full */
    public function add(Request $request): Response
    {
        $data = JsonBody::parse($request);
        if ($data instanceof Response) {
            return $data;
        }
        $tile = JsonBody::base64($data['tile'] ?? null);
        if ($tile === null || strlen($tile) !== TileSet::TILE_BYTES) {
            return Response::json(['error' => 'invalid_tiles', 'message' => 'Kachel muss Base64 von genau 100 Byte sein'], 422);
        }
        $existing = $this->pool->findSlot($this->ctx->userId, $tile);
        if ($existing !== null) {
            return Response::json(['slot' => $existing]);
        }
        $slot = $this->pool->add($this->ctx->userId, $tile, $this->ctx->now);
        if ($slot === null) {
            return Response::json(['error' => 'pool_full', 'message' => self::FULL_MESSAGE], 409);
        }
        return Response::json(['slot' => $slot], 201);
    }

    /** POST /pool/{slot}/delete @param array<string, string> $p */
    public function delete(array $p): Response
    {
        $slot = preg_match('/^\d{1,2}$/', $p['slot']) === 1 ? (int) $p['slot'] : 0;
        if ($slot < 1 || $slot > PoolRepository::MAX_SLOTS || !$this->pool->delete($this->ctx->userId, $slot)) {
            return Response::json(['error' => 'not_found'], 404);
        }
        return Response::json(['ok' => true]);
    }
}
