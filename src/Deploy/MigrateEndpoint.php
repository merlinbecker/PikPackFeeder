<?php
declare(strict_types=1);

namespace PicPakFeeder\Deploy;

use PicPakFeeder\Auth\DeployToken;
use PicPakFeeder\Auth\Throttle;
use PicPakFeeder\Clock;
use PicPakFeeder\Db\MigrationLocked;
use PicPakFeeder\Db\Migrator;
use PicPakFeeder\Http\Request;
use PicPakFeeder\Http\Response;
use PicPakFeeder\Log;

/**
 * POST /internal/deploy/v1/migrate (specs/010-deploy-ftps/contracts/deploy-api.md).
 * Reihenfolge: Methode → Drosselung → Token → Sperre → Migrationen. Alles vor der Sperre endet in derselben 404-Antwort
 * wie eine unbekannte URL, damit der Endpunkt von außen nicht auffällt.
 */
final class MigrateEndpoint
{
    public const PATH = '/internal/deploy/v1/migrate';
    public const RETRY_AFTER_S = 10;

    public function __construct(
        private readonly DeployTokenStore $tokens,
        private readonly Throttle $throttle,
        private readonly Clock $clock,
        private readonly Migrator $migrator,
        private readonly DeploySettings $settings,
    ) {
    }

    public function handle(Request $request): Response
    {
        if ($request->method !== 'POST') {
            return self::notFound();
        }
        $now = $this->clock->now();
        if ($this->throttle->isBlocked($request->ip, $now)) {
            Log::info('deploy migrate throttled', ['ip' => $request->ip]);
            return self::notFound();
        }
        $plain = DeployToken::fromAuthorizationHeader($request->header('Authorization'));
        if (!$this->tokens->verify($plain)) {
            $this->throttle->recordFailure($request->ip, $now);
            Log::info('deploy migrate unauthorized', [
                'ip' => $request->ip,
                'header_present' => $request->header('Authorization') !== null,
                'token_configured' => $this->tokens->isConfigured(),
            ]);
            return self::notFound();
        }

        try {
            $applied = $this->migrator->migrate(0);
            $latest = $this->migrator->latest();
        } catch (MigrationLocked) {
            Log::info('deploy migrate locked', ['ip' => $request->ip]);
            return self::json(['error' => 'locked'], 409)->withHeader('Retry-After', (string) self::RETRY_AFTER_S);
        } catch (\Throwable $e) {
            Log::error('deploy migrate failed', [
                'type' => $e::class,
                'message' => $e->getMessage(),
                'at' => $e->getFile() . ':' . $e->getLine(),
            ]);
            return self::json(['error' => 'migration_failed'], 500);
        }

        $version = $this->settings->appVersion();
        Log::info('deploy migrate ok', ['applied' => $applied, 'schema' => $latest, 'version' => $version]);
        return self::json(['applied' => $applied, 'schema_version' => $latest, 'app_version' => $version]);
    }

    /** Exakt die Antwort des Routers für eine unbekannte Nicht-API-URL (Router::dispatch). */
    public static function notFound(): Response
    {
        return Response::text("Nicht gefunden\n", 404);
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data, int $status = 200): Response
    {
        return Response::json($data, $status)->withHeader('Cache-Control', 'no-store');
    }
}
