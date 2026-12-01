<?php
declare(strict_types=1);

namespace PicPakFeeder\Device;

use PicPakFeeder\Auth\DeviceKey;
use PicPakFeeder\Auth\Throttle;
use PicPakFeeder\Clock;
use PicPakFeeder\Db\Database;
use PicPakFeeder\Db\FrameRepository;
use PicPakFeeder\Db\ScheduleRepository;
use PicPakFeeder\Http\Request;
use PicPakFeeder\Http\Response;
use PicPakFeeder\Log;
use PicPakFeeder\Schedule\NextWakeCalculator;

/**
 * GET /api/device/v1/frame (contracts/device-api.md).
 */
final class FrameEndpoint
{
    public const UNAUTHORIZED_WAKE_S = 3600;
    public const ERROR_WAKE_S = 900;

    public function __construct(
        private readonly FrameRepository $frames,
        private readonly ScheduleRepository $schedules,
        private readonly Throttle $throttle,
        private readonly Clock $clock,
        private readonly ?FrameSource $source = null,
    ) {
    }

    public function handle(Request $request): Response
    {
        $now = $this->clock->now();

        if ($this->throttle->isBlocked($request->ip, $now)) {
            Log::info('device rate limited', ['ip' => $request->ip]);
            return self::withNoStore(Response::json(['error' => 'rate_limited'], 429))
                ->withHeader('Retry-After', (string) Throttle::WINDOW_S)
                ->withHeader('X-Next-Wake-Seconds', (string) self::UNAUTHORIZED_WAKE_S);
        }

        $key = DeviceKey::fromAuthorizationHeader($request->header('Authorization'));
        $frame = $key === null ? null : $this->frames->findByKeyHash(DeviceKey::hash($key));
        if ($frame === null) {
            $this->throttle->recordFailure($request->ip, $now);
            Log::debug('device unauthorized', ['ip' => $request->ip, 'header_present' => $request->header('Authorization') !== null]);
            return self::unauthorized();
        }

        $frameId = (int) $frame['id'];
        $wake = NextWakeCalculator::secondsUntilNextWake(
            $this->schedules->scheduleFor($frame),
            $now,
            Database::parseTs($frame['paused_until'] ?? null)
        );
        $telemetry = Telemetry::fromRequest($request);
        $nextWake = $now->modify("+$wake seconds");
        $this->frames->recordContact(
            $frameId,
            $now,
            $request->ip,
            $telemetry->batteryMv,
            $telemetry->firmwareVersion,
            $nextWake
        );

        // Spec 014: die nächste Weckzeit geht an eine externe Quelle (X-Next-Poll-Eta)
        $current = $this->source?->currentFrame($frame, $now, $nextWake);
        Log::debug('device poll', [
            'frame' => $frame['public_id'],
            'wake' => $wake,
            'etag_in' => $request->header('If-None-Match'),
            'image' => $current?->etag,
            'battery_mv' => $telemetry->batteryMv,
            'paused_until' => $frame['paused_until'] ?? null,
        ]);

        $log = fn (Response $r): Response => $this->logged($frameId, $now, $wake, $telemetry, $r);

        if ($current === null) {
            return $log(self::withNoStore(new Response(204))->withHeader('X-Next-Wake-Seconds', (string) $wake));
        }

        $etag = '"' . $current->etag . '"';
        if (self::etagMatches($request->header('If-None-Match'), $etag)) {
            return $log(self::withNoStore(new Response(304))
                ->withHeader('ETag', $etag)
                ->withHeader('X-Next-Wake-Seconds', (string) $wake));
        }

        $data = $current->load();
        return $log(self::withNoStore(new Response(200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Length' => (string) strlen($data),
        ], $data))
            ->withHeader('ETag', $etag)
            ->withHeader('X-Next-Wake-Seconds', (string) $wake));
    }

    /** Spec 007: Meldung im Verlauf speichern; ein Fehler dabei darf die Antwort an den Rahmen nicht verhindern. */
    private function logged(int $frameId, \DateTimeImmutable $now, int $wake, Telemetry $t, Response $r): Response
    {
        try {
            $this->frames->logContact($frameId, $now, $r->status, $wake, $t->batteryMv, $t->firmwareVersion);
        } catch (\Throwable $e) {
            Log::error('contact log failed', ['frame' => $frameId, 'message' => $e->getMessage()]);
        }
        return $r;
    }

    public static function unauthorized(): Response
    {
        return self::withNoStore(Response::json(['error' => 'unauthorized'], 401))
            ->withHeader('WWW-Authenticate', 'Bearer')
            ->withHeader('X-Next-Wake-Seconds', (string) self::UNAUTHORIZED_WAKE_S);
    }

    private static function etagMatches(?string $header, string $etag): bool
    {
        if ($header === null) {
            return false;
        }
        foreach (explode(',', $header) as $candidate) {
            if (hash_equals($etag, trim(preg_replace('/^W\//', '', trim($candidate)) ?? ''))) {
                return true;
            }
        }
        return false;
    }

    private static function withNoStore(Response $r): Response
    {
        return $r->withHeader('Cache-Control', 'no-store');
    }
}
