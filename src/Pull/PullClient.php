<?php
declare(strict_types=1);

namespace PicPakFeeder\Pull;

/**
 * Spec 014: Abruf nach Vertrag picpak-pull v1 (specs/014-externe-quelle/contracts/picpak-pull.md).
 * Baut die Anfrage (Bearer, If-None-Match, X-Next-Poll-Eta) und bildet die Antwort auf ein PullResult ab.
 * Der Schlüssel steht nur in der Kopfzeile Authorization, nie in URL oder Log.
 */
final class PullClient
{
    public const USER_AGENT = 'PicPakFeeder/1';
    public const MIN_RETRY_AFTER_S = 60;
    public const MAX_RETRY_AFTER_S = 86400;
    public const MAX_URL_LENGTH = 2048;

    public function __construct(private readonly PullHttp $http)
    {
    }

    /** Nur https, mit Host, ohne Zugangsdaten, Fragment, Leer- oder Steuerzeichen. */
    public static function isAllowedUrl(string $url): bool
    {
        if ($url === '' || strlen($url) > self::MAX_URL_LENGTH || preg_match('/[\x00-\x20\x7F]/', $url) === 1) {
            return false;
        }
        $parts = parse_url($url);
        return is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && ($parts['host'] ?? '') !== ''
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['fragment'])
            && str_starts_with($url, 'https://');
    }

    public function fetch(string $url, string $key, ?string $etag, ?\DateTimeImmutable $nextPollEta): PullResult
    {
        if (!self::isAllowedUrl($url)) {
            return new PullResult('bad_url');
        }
        if ($key === '' || preg_match('/[\x00-\x20\x7F]/', $key) === 1) {
            return new PullResult('key_error'); // keine Kopfzeilen-Injektion
        }
        $headers = [
            'Authorization' => 'Bearer ' . $key,
            'Accept' => 'image/png',
            'User-Agent' => self::USER_AGENT,
        ];
        if ($etag !== null && $etag !== '') {
            $headers['If-None-Match'] = '"' . $etag . '"';
        }
        if ($nextPollEta !== null) {
            $headers['X-Next-Poll-Eta'] = $nextPollEta->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        }

        $r = $this->http->get($url, $headers);
        if ($r->error !== null) {
            return new PullResult($r->error);
        }
        $status = $r->status;
        return match (true) {
            $status === 200 => new PullResult('200', $r->body, self::parseEtag($r->header('ETag'))),
            $status === 204, $status === 304 => new PullResult((string) $status, null, self::parseEtag($r->header('ETag'))),
            $status === 429 => new PullResult('429', null, null, self::parseRetryAfter($r->header('Retry-After'))),
            $status >= 300 && $status < 400 => new PullResult('redirect'),
            $status === 401, $status === 404, $status >= 500 && $status < 600 => new PullResult((string) $status),
            default => new PullResult('bad_status'),
        };
    }

    /** "abc", W/"abc" oder abc → abc; null bei fehlendem oder unbrauchbarem Wert (≤ 128 sichtbare ASCII-Zeichen). */
    public static function parseEtag(?string $header): ?string
    {
        if ($header === null) {
            return null;
        }
        $v = trim($header);
        if (str_starts_with($v, 'W/')) {
            $v = substr($v, 2);
        }
        if (strlen($v) >= 2 && $v[0] === '"' && $v[strlen($v) - 1] === '"') {
            $v = substr($v, 1, -1);
        }
        return preg_match('/^[\x21\x23-\x7E]{1,128}$/', $v) === 1 ? $v : null;
    }

    /** Sekunden (begrenzt auf 60 s … 24 h); null bei fehlendem Wert oder HTTP-Datum. */
    public static function parseRetryAfter(?string $header): ?int
    {
        if ($header === null || preg_match('/^\s*(\d{1,9})\s*$/', $header, $m) !== 1) {
            return null;
        }
        return max(self::MIN_RETRY_AFTER_S, min(self::MAX_RETRY_AFTER_S, (int) $m[1]));
    }
}
