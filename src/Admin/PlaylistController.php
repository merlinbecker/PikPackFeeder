<?php
declare(strict_types=1);

namespace PicPakFeeder\Admin;

use PicPakFeeder\Db\FrameRepository;
use PicPakFeeder\Db\ImageRepository;
use PicPakFeeder\Db\PlaylistRepository;
use PicPakFeeder\Http\Request;
use PicPakFeeder\Http\Response;
use PicPakFeeder\Image\ImageStore;
use PicPakFeeder\Playlist\PlaylistService;

final class PlaylistController
{
    public function __construct(
        private readonly AdminContext $ctx,
        private readonly FrameRepository $frames,
        private readonly PlaylistRepository $playlists,
        private readonly ImageRepository $images,
    ) {
    }

    /** Aktionen: add (image), remove|up|down (entry). @param array<string, string> $p */
    public function update(Request $request, array $p): Response
    {
        $frame = $this->frames->findByPublicId($this->ctx->userId, $p['id']);
        if ($frame === null) {
            return $this->ctx->page('not-found', [], 404);
        }
        $frameId = (int) $frame['id'];
        $back = Response::redirect('/frames/' . $frame['public_id'] . '#playlist');
        $action = $request->input('action');

        if ($action === 'add') {
            $image = $this->images->findByPublicId($this->ctx->userId, $request->input('image'));
            if ($image === null || ($image['source'] ?? 'upload') === 'push') {
                // Spec 008: Live-Bildplätze gehören nicht in Playlists
                return $this->ctx->page('not-found', [], 404);
            }
            if (!$this->playlists->add($frameId, (int) $image['id'])) {
                $this->ctx->flash('error', 'Das Bild ist bereits in dieser Playlist.');
            }
            return $back;
        }

        $entryId = filter_var($request->input('entry'), FILTER_VALIDATE_INT);
        $known = array_map(static fn (array $e): int => (int) $e['id'], $this->playlists->entriesFor($frameId));
        if ($entryId === false || !in_array($entryId, $known, true)) {
            return $this->ctx->page('not-found', [], 404);
        }

        match ($action) {
            'remove' => $this->remove($frameId, $entryId),
            'up' => $this->playlists->move($frameId, $entryId, -1),
            'down' => $this->playlists->move($frameId, $entryId, 1),
            default => $this->ctx->flash('error', 'Unbekannte Aktion.'),
        };
        return $back;
    }

    /** @param array<string, string> $p */
    public function advance(Request $request, array $p): Response
    {
        $frame = $this->frames->findByPublicId($this->ctx->userId, $p['id']);
        if ($frame === null) {
            return $this->ctx->page('not-found', [], 404);
        }
        $this->frames->requestAdvance((int) $frame['id']);
        $this->ctx->flash('ok', 'Der Rahmen zeigt bei seiner nächsten Meldung das nächste Bild.');
        return Response::redirect('/frames/' . $frame['public_id']);
    }

    private function remove(int $frameId, int $entryId): void
    {
        // Store wird hier nicht benötigt; der Service liest nur Playlist/Frame
        (new PlaylistService($this->frames, $this->playlists, new ImageStore(PPF_ROOT . '/storage')))
            ->beforeEntryRemoval($frameId, $entryId, $this->ctx->now);
        $this->playlists->remove($frameId, $entryId);
    }
}
