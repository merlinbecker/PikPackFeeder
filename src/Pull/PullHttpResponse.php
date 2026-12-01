<?php
declare(strict_types=1);

namespace PicPakFeeder\Pull;

/**
 * Spec 014: rohe Antwort der Quelle. Bei Transportfehlern ist $error gesetzt ('timeout', 'network', 'too_large',
 * 'bad_url') und $status 0.
 */
final class PullHttpResponse
{
    /** @param array<string, string> $headers Kopfzeilen, Namen klein geschrieben */
    public function __construct(
        public readonly int $status,
        public readonly array $headers = [],
        public readonly string $body = '',
        public readonly ?string $error = null,
    ) {
    }

    public static function failed(string $error): self
    {
        return new self(0, [], '', $error);
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
