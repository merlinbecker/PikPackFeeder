<?php
declare(strict_types=1);

namespace PicPakFeeder\Deploy;

use PicPakFeeder\Auth\DeployToken;

/**
 * Speicher des Deploy-Tokens (Spec 010, research.md R2): JSON-Datei in storage/ mit SHA-256-Hash, Kürzel und Zeitpunkt.
 * Bewusst keine Tabelle: Der Migrations-Endpunkt muss funktionieren, bevor Migrationen gelaufen sind.
 */
final class DeployTokenStore
{
    public function __construct(private readonly string $file)
    {
    }

    /** @return array{hash: string, hint: string, created_at: string}|null */
    public function current(): ?array
    {
        if (!is_file($this->file)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($this->file), true);
        if (!is_array($data) || !is_string($data['hash'] ?? null) || preg_match('/^[0-9a-f]{64}$/', $data['hash']) !== 1) {
            return null;
        }
        return [
            'hash' => $data['hash'],
            'hint' => is_string($data['hint'] ?? null) ? $data['hint'] : '',
            'created_at' => is_string($data['created_at'] ?? null) ? $data['created_at'] : '',
        ];
    }

    public function isConfigured(): bool
    {
        return $this->current() !== null;
    }

    /** Prüft einen Klartext-Token (Hash-Vergleich in konstanter Zeit). */
    public function verify(?string $plain): bool
    {
        $current = $this->current();
        if ($current === null || $plain === null) {
            return false;
        }
        return hash_equals($current['hash'], DeployToken::hash($plain));
    }

    /** Neuen Token erzeugen (ersetzt den alten); liefert den Klartext genau einmal. */
    public function create(\DateTimeImmutable $now): string
    {
        $token = DeployToken::generate();
        $json = json_encode([
            'hash' => $token['hash'],
            'hint' => $token['hint'],
            'created_at' => $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $dir = dirname($this->file);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Verzeichnis für den Deploy-Token fehlt');
        }
        $tmp = $this->file . '.' . bin2hex(random_bytes(6)) . '.tmp';
        $old = umask(0077);
        try {
            if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
                throw new \RuntimeException('Deploy-Token konnte nicht gespeichert werden');
            }
        } finally {
            umask($old);
        }
        @chmod($tmp, 0600);
        if (!rename($tmp, $this->file)) {
            @unlink($tmp);
            throw new \RuntimeException('Deploy-Token konnte nicht gespeichert werden');
        }
        return $token['token'];
    }

    public function revoke(): void
    {
        if (is_file($this->file) && !unlink($this->file)) {
            throw new \RuntimeException('Deploy-Token konnte nicht widerrufen werden');
        }
    }
}
