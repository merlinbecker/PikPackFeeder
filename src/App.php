<?php
declare(strict_types=1);

namespace PicPakFeeder;

use PicPakFeeder\Admin\AdminContext;
use PicPakFeeder\Admin\AuthController;
use PicPakFeeder\Admin\DeployController;
use PicPakFeeder\Admin\EditorController;
use PicPakFeeder\Admin\FrameController;
use PicPakFeeder\Admin\ImageController;
use PicPakFeeder\Admin\PlaylistController;
use PicPakFeeder\Admin\PoolController;
use PicPakFeeder\Auth\AdminAuth;
use PicPakFeeder\Auth\Throttle;
use PicPakFeeder\Db\FrameRepository;
use PicPakFeeder\Db\ImageRepository;
use PicPakFeeder\Db\Migrator;
use PicPakFeeder\Db\PlaylistRepository;
use PicPakFeeder\Db\PoolRepository;
use PicPakFeeder\Db\PullSourceRepository;
use PicPakFeeder\Db\ScheduleRepository;
use PicPakFeeder\Db\UserRepository;
use PicPakFeeder\Db\UploadKeyRepository;
use PicPakFeeder\Deploy\DeploySettings;
use PicPakFeeder\Deploy\DeployTokenStore;
use PicPakFeeder\Deploy\MigrateEndpoint;
use PicPakFeeder\Device\FrameEndpoint;
use PicPakFeeder\Device\ModeFrameSource;
use PicPakFeeder\Device\PullFrameSource;
use PicPakFeeder\Http\Csrf;
use PicPakFeeder\Http\Request;
use PicPakFeeder\Http\Response;
use PicPakFeeder\Http\Router;
use PicPakFeeder\Http\SecurityHeaders;
use PicPakFeeder\Http\SessionStore;
use PicPakFeeder\Image\ImageStore;
use PicPakFeeder\Image\LiveSlot;
use PicPakFeeder\Playlist\PlaylistService;
use PicPakFeeder\Pull\PullHttp;
use PicPakFeeder\Pull\PullSettings;
use PicPakFeeder\Push\PushEndpoint;

final class App
{
    public function __construct(
        private readonly Config $config,
        private readonly Clock $clock,
        private readonly \PDO $pdo,
        private readonly ImageStore $store,
        ?DeploySettings $deploy = null,
        private readonly ?PullHttp $pullHttp = null,
    ) {
        $this->deploy = $deploy ?? DeploySettings::defaults();
    }

    private readonly DeploySettings $deploy;

    public function handle(Request $request, SessionStore $session): Response
    {
        try {
            $response = $this->route($request, $session, $this->clockFor($request));
        } catch (\Throwable $e) {
            Log::error('unhandled exception', [
                'type' => $e::class,
                'message' => $e->getMessage(),
                'at' => $e->getFile() . ':' . $e->getLine(),
                'path' => $request->path,
            ]);
            $response = $request->isApi()
                ? Response::json(['error' => 'server_error'], 500)->withHeader('Cache-Control', 'no-store')
                : Response::text("Interner Fehler. Details stehen im Server-Log.\n", 500);
            if (self::isDeviceApi($request)) {
                $response->withHeader('X-Next-Wake-Seconds', (string) FrameEndpoint::ERROR_WAKE_S);
            }
        }
        if ($request->isApi() && $response->header('Cache-Control') === null) {
            $response->withHeader('Cache-Control', 'no-store');
        }
        // contracts/device-api.md: jede Antwort der Geräte-API mit X-Next-Wake-Seconds (auch 404/405).
        // Nur /api/device/ – die Push-API (Spec 008) spricht nicht mit dem Rahmen.
        if (self::isDeviceApi($request)) {
            if ($response->header('X-Next-Wake-Seconds') === null) {
                // falsche URL/Methode behebt sich nicht von selbst -> wie 401 selten wiederkommen
                $response->withHeader('X-Next-Wake-Seconds', (string) FrameEndpoint::UNAUTHORIZED_WAKE_S);
            }
        }
        return SecurityHeaders::apply($response);
    }

    private static function isDeviceApi(Request $request): bool
    {
        return str_starts_with($request->path, '/api/device/');
    }

    /** Zeit-Override für den Simulator – ausschließlich auf Stages mit debug=true (nie prod). */
    private function clockFor(Request $request): Clock
    {
        $override = $request->header('X-Debug-Now');
        if ($override === null || !$this->config->debug()) {
            return $this->clock;
        }
        try {
            $clock = new FixedClock($this->clock->now());
            str_starts_with(trim($override), '+') || str_starts_with(trim($override), '-')
                ? $clock->advance($override)
                : $clock->set($override);
            Log::debug('clock override', ['now' => $clock->now()->format(DATE_ATOM)]);
            return $clock;
        } catch (\Throwable) {
            return $this->clock;
        }
    }

    private function route(Request $request, SessionStore $session, Clock $clock): Response
    {
        $now = $clock->now();
        $deployTokens = new DeployTokenStore($this->deploy->tokenFile);

        // --- Migrations-Endpunkt (Spec 010): vor dem Router, damit jede Methode dieselbe 404 bekommt (kein 405) ---
        if ($request->path === MigrateEndpoint::PATH) {
            return (new MigrateEndpoint(
                $deployTokens,
                Throttle::deploy($this->pdo),
                $clock,
                new Migrator($this->pdo, $this->deploy->migrationsDir),
                $this->deploy,
            ))->handle($request);
        }

        $router = new Router();
        $view = new View();

        $users = new UserRepository($this->pdo);
        $frames = new FrameRepository($this->pdo);
        $schedules = new ScheduleRepository($this->pdo);
        $playlists = new PlaylistRepository($this->pdo);
        $images = new ImageRepository($this->pdo);
        $playlistService = new PlaylistService($frames, $playlists, $this->store);
        $uploadKeys = new UploadKeyRepository($this->pdo);
        $pullSources = new PullSourceRepository($this->pdo);
        $pull = PullSettings::fromConfig($this->config, $this->pullHttp);

        // --- Geräte-API (ohne Session) ---
        $router->get('/api/device/v1/frame', fn (Request $r) => (new FrameEndpoint(
            $frames,
            $schedules,
            Throttle::device($this->pdo),
            $clock,
            // Spec 014: externe Quelle vor der Modusweiche
            new PullFrameSource(
                new ModeFrameSource($playlistService, $images, $this->store),
                $pullSources,
                $images,
                new LiveSlot($images, $this->store),
                $pull->client,
                $pull->box,
            ),
        ))->handle($r));

        // --- Push-API (Spec 008, ohne Session) ---
        $router->add('PUT', '/api/push/v1/frames/{frame}/image', fn (Request $r, array $p) => (new PushEndpoint(
            $uploadKeys,
            $images,
            $this->store,
            Throttle::push($this->pdo),
            $clock,
        ))->handle($r, $p));

        // --- Login ---
        $auth = new AuthController(new AdminAuth($users), Throttle::login($this->pdo), $session, $view, $now);
        $router->get('/login', fn () => AdminAuth::currentUserId($session, $now) !== null
            ? Response::redirect('/')
            : $auth->showLogin());
        $router->post('/login', fn (Request $r) => $auth->login($r));

        // --- Admin (Login + CSRF erforderlich) ---
        $admin = function (callable $handler) use ($session, $view, $now): \Closure {
            return function (Request $r, array $p) use ($handler, $session, $view, $now): Response {
                $userId = AdminAuth::currentUserId($session, $now);
                if ($userId === null) {
                    // fetch() aus dem Editor soll den Login-Verlust erkennen statt der Login-Seite zu folgen
                    return $r->wantsJson() ? Response::json(['error' => 'login_required'], 401) : Response::redirect('/login');
                }
                if ($r->method === 'POST') {
                    // Formularfeld _csrf, für JSON-Requests alternativ Header X-CSRF-Token
                    $token = $r->input(Csrf::FIELD);
                    if ($token === '') {
                        $token = (string) $r->header('X-CSRF-Token');
                    }
                    if (!Csrf::isValid($session, $token)) {
                        Log::info('csrf rejected', ['path' => $r->path]);
                        return $r->wantsJson()
                            ? Response::json(['error' => 'csrf_invalid', 'message' => 'Ungültiges Formular-Token. Bitte Seite neu laden.'], 403)
                            : Response::text("Ungültiges Formular-Token. Bitte Seite neu laden.\n", 403);
                    }
                }
                return $handler(new AdminContext($session, $view, $userId, $now), $r, $p);
            };
        };

        $fc = fn (AdminContext $c) => new FrameController($c, $frames, $schedules, $playlists, $images, $uploadKeys, $this->store, $pullSources, $pull);
        $ic = fn (AdminContext $c) => new ImageController($c, $images, $playlists, $this->store, $frames);
        $pc = fn (AdminContext $c) => new PlaylistController($c, $frames, $playlists, $images);
        $ec = fn (AdminContext $c) => new EditorController($c, $images, $this->store);
        $poc = fn (AdminContext $c) => new PoolController($c, new PoolRepository($this->pdo));

        $router->post('/logout', $admin(fn () => $auth->logout()));
        $router->get('/', $admin(fn (AdminContext $c) => $fc($c)->index()));
        $router->post('/frames', $admin(fn (AdminContext $c, Request $r) => $fc($c)->create($r)));
        $router->get('/frames/{id}', $admin(fn (AdminContext $c, Request $r, array $p) => $fc($c)->show($r, $p)));
        $router->post('/frames/{id}/rename', $admin(fn (AdminContext $c, Request $r, array $p) => $fc($c)->rename($r, $p)));
        $router->post('/frames/{id}/delete', $admin(fn (AdminContext $c, Request $r, array $p) => $fc($c)->delete($r, $p)));
        $router->post('/frames/{id}/key', $admin(fn (AdminContext $c, Request $r, array $p) => $fc($c)->regenerateKey($r, $p)));
        $router->post('/frames/{id}/key/revoke', $admin(fn (AdminContext $c, Request $r, array $p) => $fc($c)->revokeKey($r, $p)));
        $router->post('/frames/{id}/upload-key', $admin(fn (AdminContext $c, Request $r, array $p) => $fc($c)->createUploadKey($r, $p)));
        $router->post('/frames/{id}/upload-key/revoke', $admin(fn (AdminContext $c, Request $r, array $p) => $fc($c)->revokeUploadKey($r, $p)));
        $router->post('/frames/{id}/source', $admin(fn (AdminContext $c, Request $r, array $p) => $fc($c)->saveSource($r, $p)));
        $router->post('/frames/{id}/source/delete', $admin(fn (AdminContext $c, Request $r, array $p) => $fc($c)->deleteSource($r, $p)));
        $router->post('/frames/{id}/source/test', $admin(fn (AdminContext $c, Request $r, array $p) => $fc($c)->testSource($r, $p)));
        $router->post('/frames/{id}/mode', $admin(fn (AdminContext $c, Request $r, array $p) => $fc($c)->setMode($r, $p)));
        $router->post('/frames/{id}/pause', $admin(fn (AdminContext $c, Request $r, array $p) => $fc($c)->pause($r, $p)));
        $router->post('/frames/{id}/pause/clear', $admin(fn (AdminContext $c, Request $r, array $p) => $fc($c)->clearPause($r, $p)));
        $router->post('/frames/{id}/settings', $admin(fn (AdminContext $c, Request $r, array $p) => $fc($c)->saveSettings($r, $p)));
        $router->post('/frames/{id}/playlist', $admin(fn (AdminContext $c, Request $r, array $p) => $pc($c)->update($r, $p)));
        $router->post('/frames/{id}/advance', $admin(fn (AdminContext $c, Request $r, array $p) => $pc($c)->advance($r, $p)));

        $router->get('/images', $admin(fn (AdminContext $c) => $ic($c)->index()));
        $router->post('/images', $admin(fn (AdminContext $c, Request $r) => $ic($c)->upload($r)));
        $router->post('/images/new', $admin(fn (AdminContext $c) => $ec($c)->create()));
        $router->get('/images/{id}/edit', $admin(fn (AdminContext $c, Request $r, array $p) => $ec($c)->page($p)));
        $router->get('/images/{id}/tiles.json', $admin(fn (AdminContext $c, Request $r, array $p) => $ec($c)->load($p)));
        $router->post('/images/{id}/tiles', $admin(fn (AdminContext $c, Request $r, array $p) => $ec($c)->save($r, $p)));
        $router->post('/images/{id}/settings', $admin(fn (AdminContext $c, Request $r, array $p) => $ic($c)->settings($r, $p)));
        $router->post('/images/{id}/duplicate', $admin(fn (AdminContext $c, Request $r, array $p) => $ic($c)->duplicate($r, $p)));
        $router->post('/images/{id}/rename', $admin(fn (AdminContext $c, Request $r, array $p) => $ic($c)->rename($r, $p)));
        $router->post('/images/{id}/delete', $admin(fn (AdminContext $c, Request $r, array $p) => $ic($c)->delete($r, $p)));
        $router->get('/images/{id}/preview.png', $admin(fn (AdminContext $c, Request $r, array $p) => $ic($c)->preview($p)));
        $router->get('/images/{id}/original', $admin(fn (AdminContext $c, Request $r, array $p) => $ic($c)->original($p)));
        $router->get('/images/{id}/crop', $admin(fn (AdminContext $c, Request $r, array $p) => $ic($c)->cropPage($p)));
        $router->post('/images/{id}/crop', $admin(fn (AdminContext $c, Request $r, array $p) => $ic($c)->saveCrop($r, $p)));


        // --- Deploy-Token (Spec 010): braucht nur Tabellen aus Migration 001 ---
        $dc = fn (AdminContext $c) => new DeployController($c, $deployTokens);
        $router->get('/deploy', $admin(fn (AdminContext $c) => $dc($c)->index()));
        $router->post('/deploy/token', $admin(fn (AdminContext $c) => $dc($c)->create()));
        $router->post('/deploy/token/revoke', $admin(fn (AdminContext $c) => $dc($c)->revoke()));

        $router->get('/pool.json', $admin(fn (AdminContext $c) => $poc($c)->list()));
        $router->post('/pool', $admin(fn (AdminContext $c, Request $r) => $poc($c)->add($r)));
        $router->post('/pool/{slot}/delete', $admin(fn (AdminContext $c, Request $r, array $p) => $poc($c)->delete($p)));

        return $router->dispatch($request);
    }
}
