<?php
declare(strict_types=1);

namespace PicPakFeeder\Push;

use PicPakFeeder\Auth\Throttle;
use PicPakFeeder\Auth\UploadKey;
use PicPakFeeder\Clock;
use PicPakFeeder\Db\Database;
use PicPakFeeder\Db\ImageRepository;
use PicPakFeeder\Db\UploadKeyRepository;
use PicPakFeeder\Http\Request;
use PicPakFeeder\Http\Response;
use PicPakFeeder\Image\ImageStore;
use PicPakFeeder\Image\InvalidImage;
use PicPakFeeder\Image\LiveSlot;
use PicPakFeeder\Image\PushConverter;
use PicPakFeeder\Log;

/**
 * PUT /api/push/v1/frames/{frame_public_id}/image (specs/008-push-upload-api/contracts/push-api.md).
 * Prüfreihenfolge: Drosselung → Schlüssel → Rahmen-ID → Rate-Limit → dither → Größe → Typ → Maße.
 */
final class PushEndpoint
{
    public const MAX_BYTES = 2 * 1024 * 1024;
    public const MIN_INTERVAL_S = 60;
    private const DITHERS = ['none', 'atkinson'];

    public function __construct(
        private readonly UploadKeyRepository $keys,
        private readonly ImageRepository $images,
        private readonly ImageStore $store,
        private readonly Throttle $throttle,
        private readonly Clock $clock,
    ) {
    }

    /** @param array<string, string> $params Router-Parameter (frame) */
    public function handle(Request $request, array $params): Response
    {
        $now = $this->clock->now();

        if ($this->throttle->isBlocked($request->ip, $now)) {
            Log::info('push rate limited (failures)', ['ip' => $request->ip]);
            return self::error('rate_limited', 429)->withHeader('Retry-After', (string) Throttle::WINDOW_S);
        }

        $plain = UploadKey::fromAuthorizationHeader($request->header('Authorization'));
        $key = $plain === null ? null : $this->keys->findActiveByHash(UploadKey::hash($plain));
        if ($key === null) {
            $this->throttle->recordFailure($request->ip, $now);
            Log::debug('push unauthorized', ['ip' => $request->ip, 'header_present' => $request->header('Authorization') !== null]);
            return self::error('unauthorized', 401)->withHeader('WWW-Authenticate', 'Bearer');
        }

        // Schlüssel gilt nur für seinen Rahmen; nach außen nicht unterscheidbar, ob die ID existiert
        if (!hash_equals((string) $key['frame_public_id'], (string) ($params['frame'] ?? ''))) {
            $this->throttle->recordFailure($request->ip, $now);
            Log::info('push frame mismatch', ['ip' => $request->ip, 'key_frame' => $key['frame_public_id']]);
            return self::error('not_found', 404);
        }

        $lastUsed = Database::parseTs($key['last_used_at'] ?? null);
        if ($lastUsed !== null) {
            $elapsed = $now->getTimestamp() - $lastUsed->getTimestamp();
            if ($elapsed < self::MIN_INTERVAL_S) {
                return self::error('rate_limited', 429)
                    ->withHeader('Retry-After', (string) max(1, self::MIN_INTERVAL_S - $elapsed));
            }
        }

        $dither = $request->query['dither'] ?? 'none';
        if (!is_string($dither) || !in_array($dither, self::DITHERS, true)) {
            return self::error('invalid_dither', 400);
        }

        $announced = $request->contentLength();
        if ($announced !== null && $announced > self::MAX_BYTES) {
            return self::error('payload_too_large', 413);
        }
        $bytes = $request->rawBody(self::MAX_BYTES);
        if (strlen($bytes) > self::MAX_BYTES) {
            return self::error('payload_too_large', 413);
        }

        if (PushConverter::detectMime($bytes) === null) {
            return self::error('unsupported_media_type', 415);
        }
        $dims = PushConverter::dimensions($bytes);
        if ($dims === null) {
            return self::error('invalid_image', 422);
        }
        if (!PushConverter::plausibleSize($bytes)) {
            return self::error('invalid_dimensions', 422);
        }
        try {
            $result = PushConverter::convert($bytes, $dither);
        } catch (InvalidImage $e) {
            Log::info('push image rejected', ['frame' => $key['frame_public_id'], 'reason' => $e->getMessage()]);
            return self::error($e->getMessage() === PushConverter::WRONG_SIZE ? 'invalid_dimensions' : 'invalid_image', 422);
        }

        (new LiveSlot($this->images, $this->store))
            ->store((int) $key['owner_id'], (int) $key['frame_id'], $bytes, $result, $dither, $this->clock->now());
        $this->keys->markUsed((int) $key['id'], $now);
        Log::info('push image applied', ['frame' => $key['frame_public_id'], 'bytes' => strlen($bytes), 'sha' => $result->frameSha256]);

        $next = Database::parseTs($key['expected_next_at'] ?? null);
        return Response::json([
            'etag' => $result->frameSha256,
            'applied_at' => self::iso($now),
            'next_poll_eta' => $next === null ? null : self::iso($next),
        ]);
    }

    private static function iso(\DateTimeImmutable $t): string
    {
        return $t->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    private static function error(string $code, int $status): Response
    {
        return Response::json(['error' => $code], $status)->withHeader('Cache-Control', 'no-store');
    }
}
