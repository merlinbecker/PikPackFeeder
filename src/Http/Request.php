<?php
declare(strict_types=1);

namespace PicPakFeeder\Http;

final class Request
{
    /** Maximal gelesene Größe des Roh-Bodys (JSON-Endpunkte, contracts/editor-api.md: > 64 KB → 413). */
    public const MAX_BODY = 65536;

    /** @var array<string, string> Header-Namen in Kleinbuchstaben */
    public readonly array $headers;

    /**
     * @param array<string, mixed>  $query
     * @param array<string, mixed>  $post
     * @param array<string, string> $headers
     * @param array<string, mixed>  $files   Struktur wie $_FILES
     * @param string                $body    Roh-Body (höchstens MAX_BODY + 1 Byte, damit Übergröße erkennbar ist)
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        array $headers = [],
        public readonly array $files = [],
        public readonly string $ip = '127.0.0.1',
        public readonly string $body = '',
    ) {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[strtolower((string) $name)] = (string) $value;
        }
        $this->headers = $normalized;
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headers[str_replace('_', '-', substr($key, 5))] = (string) $value;
            }
        }
        // FastCGI reicht Authorization teils nur als REDIRECT_HTTP_AUTHORIZATION weiter (research.md R3)
        if (!isset($headers['AUTHORIZATION']) && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $headers['AUTHORIZATION'] = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['CONTENT-TYPE'] = (string) $_SERVER['CONTENT_TYPE'];
        }

        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

        // Roh-Body nur für JSON lesen (Formulare/Uploads kommen über $_POST/$_FILES)
        $body = '';
        if (str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
            $body = (string) @file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
        }

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            is_string($path) && $path !== '' ? $path : '/',
            $_GET,
            $_POST,
            $headers,
            $_FILES,
            (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
            $body,
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function input(string $key, string $default = ''): string
    {
        $value = $this->post[$key] ?? $default;
        return is_string($value) ? $value : $default;
    }

    /** Erwartet der Aufrufer JSON (fetch aus dem Editor)? Steuert 401/403 als JSON statt Redirect/Text. */
    public function wantsJson(): bool
    {
        return str_ends_with($this->path, '.json')
            || str_starts_with(strtolower((string) $this->header('Content-Type')), 'application/json')
            || str_contains(strtolower((string) $this->header('Accept')), 'application/json');
    }

    public function isApi(): bool
    {
        return str_starts_with($this->path, '/api/');
    }
}
