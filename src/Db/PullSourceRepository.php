<?php
declare(strict_types=1);

namespace PicPakFeeder\Db;

/**
 * Spec 014: externe Quelle je Rahmen (Tabelle frame_pull_sources). Der Schlüssel liegt nur verschlüsselt vor
 * (key_cipher, siehe Util\SecretBox); key_hint sind seine letzten 4 Zeichen.
 */
final class PullSourceRepository
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /** @return array<string, mixed>|null */
    public function findForFrame(int $frameId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM frame_pull_sources WHERE frame_id = ?');
        $stmt->execute([$frameId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Quelle anlegen oder ändern. Ohne neuen Schlüssel ($keyCipher null) bleibt der alte; ETag, Status und
     * Wartezeit werden zurückgesetzt, weil sie zur alten Einstellung gehören.
     */
    public function save(int $frameId, string $url, ?string $keyCipher, ?string $keyHint, \DateTimeImmutable $now): void
    {
        $ts = Database::ts($now);
        if ($keyCipher === null || $keyHint === null) {
            $this->pdo->prepare(
                'UPDATE frame_pull_sources SET url = ?, upstream_etag = NULL, last_status = NULL, retry_after = NULL,
                        updated_at = ? WHERE frame_id = ?'
            )->execute([$url, $ts, $frameId]);
            return;
        }
        $this->pdo->prepare(
            'INSERT INTO frame_pull_sources (frame_id, url, key_cipher, key_hint, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE url = VALUES(url), key_cipher = VALUES(key_cipher), key_hint = VALUES(key_hint),
                 upstream_etag = NULL, last_status = NULL, retry_after = NULL, updated_at = VALUES(updated_at)'
        )->execute([$frameId, $url, $keyCipher, $keyHint, $ts, $ts]);
    }

    public function delete(int $frameId): void
    {
        $this->pdo->prepare('DELETE FROM frame_pull_sources WHERE frame_id = ?')->execute([$frameId]);
    }

    /**
     * Ergebnis eines Abrufs beim Rahmenkontakt. Nur bei $replaceEtag (neues Bild übernommen) wird das gespeicherte
     * ETag durch $etag ersetzt – auch durch null, wenn die Quelle keines sendet.
     */
    public function recordFetch(
        int $frameId,
        \DateTimeImmutable $now,
        string $status,
        ?string $etag,
        bool $replaceEtag,
        ?\DateTimeImmutable $retryAfter,
    ): void {
        $this->pdo->prepare(
            'UPDATE frame_pull_sources SET last_fetch_at = ?, last_status = ?, retry_after = ?,
                    upstream_etag = IF(?, ?, upstream_etag)
             WHERE frame_id = ?'
        )->execute([
            Database::ts($now),
            $status,
            $retryAfter === null ? null : Database::ts($retryAfter),
            $replaceEtag ? 1 : 0,
            $etag,
            $frameId,
        ]);
    }
}
