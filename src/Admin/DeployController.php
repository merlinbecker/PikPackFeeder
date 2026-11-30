<?php
declare(strict_types=1);

namespace PicPakFeeder\Admin;

use PicPakFeeder\Deploy\DeployTokenStore;
use PicPakFeeder\Http\Response;
use PicPakFeeder\Log;

/**
 * Deploy-Token für den Migrations-Endpunkt (Spec 010): anzeigen, erzeugen (Einmal-Anzeige), widerrufen.
 * Braucht keine Tabellen außer denen für den Login, funktioniert also auch bei ausstehenden Migrationen.
 */
final class DeployController
{
    public function __construct(private readonly AdminContext $ctx, private readonly DeployTokenStore $tokens)
    {
    }

    public function index(): Response
    {
        return $this->ctx->page('deploy/index', ['token' => $this->tokens->current()]);
    }

    public function create(): Response
    {
        $plain = $this->tokens->create($this->ctx->now);
        Log::info('deploy token created');
        return $this->ctx->page('deploy/token-once', ['token' => $plain])->withHeader('Cache-Control', 'no-store');
    }

    public function revoke(): Response
    {
        $this->tokens->revoke();
        Log::info('deploy token revoked');
        $this->ctx->flash('ok', 'Deploy-Token widerrufen. Der Deploy-Workflow kann keine Migrationen mehr anstoßen, bis du einen neuen Token erzeugst.');
        return Response::redirect('/deploy');
    }
}
