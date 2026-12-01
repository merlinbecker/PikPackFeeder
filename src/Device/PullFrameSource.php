<?php
declare(strict_types=1);

namespace PicPakFeeder\Device;

use PicPakFeeder\Db\Database;
use PicPakFeeder\Db\ImageRepository;
use PicPakFeeder\Db\PullSourceRepository;
use PicPakFeeder\Image\LiveSlot;
use PicPakFeeder\Log;
use PicPakFeeder\Pull\PullClient;
use PicPakFeeder\Pull\PullResult;
use PicPakFeeder\Util\SecretBox;

/**
 * Spec 014: Dekorator vor ModeFrameSource. Im Modus „push“ mit eingetragener Quelle holt er beim Kontakt des Rahmens
 * synchron das Bild ab (Vertrag picpak-pull v1) und schreibt ein gültiges Bild in den Live-Bildplatz. Danach liefert
 * die innere Quelle wie bisher den Live-Bildplatz aus – bei jedem Fehler also das zuletzt geholte bzw. gepushte Bild.
 */
final class PullFrameSource implements FrameSource
{
    public const ERROR_PAUSE_S = 60;

    public function __construct(
        private readonly FrameSource $inner,
        private readonly PullSourceRepository $sources,
        private readonly ImageRepository $images,
        private readonly LiveSlot $liveSlot,
        private readonly ?PullClient $client,
        private readonly ?SecretBox $box,
    ) {
    }

    public function currentFrame(array $frame, \DateTimeImmutable $now, ?\DateTimeImmutable $nextWake = null): ?FrameData
    {
        if (($frame['mode'] ?? 'images') === 'push' && $this->client !== null && $this->box !== null) {
            try {
                $this->pull($frame, $now, $nextWake, $this->client, $this->box);
            } catch (\Throwable $e) {
                // FR-007: nie wegen der Quelle scheitern
                Log::error('pull failed', ['frame' => $frame['public_id'] ?? null, 'type' => $e::class, 'message' => $e->getMessage()]);
            }
        }
        return $this->inner->currentFrame($frame, $now, $nextWake);
    }

    /** @param array<string, mixed> $frame */
    private function pull(array $frame, \DateTimeImmutable $now, ?\DateTimeImmutable $nextWake, PullClient $client, SecretBox $box): void
    {
        $frameId = (int) $frame['id'];
        $source = $this->sources->findForFrame($frameId);
        if ($source === null) {
            return;
        }
        $waitUntil = Database::parseTs($source['retry_after'] ?? null);
        if ($waitUntil !== null && $waitUntil > $now) {
            Log::debug('pull skipped (retry_after)', ['frame' => $frame['public_id'], 'until' => Database::ts($waitUntil)]);
            return;
        }

        $key = $box->decrypt((string) $source['key_cipher']);
        if ($key === null) {
            $this->sources->recordFetch($frameId, $now, 'key_error', null, false, $now->modify('+' . self::ERROR_PAUSE_S . ' seconds'));
            Log::error('pull key unreadable (pull_secret changed?)', ['frame' => $frame['public_id']]);
            return;
        }

        // Ohne Live-Bild kein If-None-Match, sonst bliebe der Rahmen bei 304 ohne Bild
        $live = $this->images->findLiveForFrame($frameId);
        $etag = $live === null ? null : ($source['upstream_etag'] ?? null);
        $result = $client->fetch((string) $source['url'], $key, $etag === null ? null : (string) $etag, $nextWake);

        $status = $result->status;
        $replaceEtag = false;
        if ($status === '200') {
            $converted = LiveSlot::convert((string) $result->body);
            if ($converted === null) {
                $status = 'invalid_image';
            } else {
                $this->liveSlot->store((int) $frame['owner_id'], $frameId, (string) $result->body, $converted, 'none', $now);
                $replaceEtag = true;
            }
        }

        $retryAt = null;
        if (PullResult::isError($status)) {
            $pause = $status === '429' ? ($result->retryAfterS ?? self::ERROR_PAUSE_S) : self::ERROR_PAUSE_S;
            $retryAt = $now->modify('+' . $pause . ' seconds');
        }
        $this->sources->recordFetch($frameId, $now, $status, $result->etag, $replaceEtag, $retryAt);
        Log::info('pull', [
            'frame' => $frame['public_id'],
            'status' => $status,
            'etag' => $result->etag === null ? null : substr($result->etag, 0, 12),
        ]);
    }
}
