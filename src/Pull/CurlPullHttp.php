<?php
declare(strict_types=1);

namespace PicPakFeeder\Pull;

/**
 * Spec 014 / Vertrag picpak-pull v1: GET per curl. Nur https mit Zertifikatsprüfung, keine Weiterleitungen,
 * Verbindungsaufbau höchstens 2 s, gesamt höchstens 4 s, Körper höchstens 2 MB (Abbruch beim Überschreiten).
 */
final class CurlPullHttp implements PullHttp
{
    public const CONNECT_TIMEOUT_MS = 2000;
    public const TOTAL_TIMEOUT_MS = 4000;
    public const MAX_BYTES = 2 * 1024 * 1024;

    public static function available(): bool
    {
        return function_exists('curl_init') && defined('CURLPROTO_HTTPS');
    }

    public function get(string $url, array $headers): PullHttpResponse
    {
        if (!PullClient::isAllowedUrl($url)) {
            return PullHttpResponse::failed('bad_url');
        }
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        // „Expect: 100-continue“ und Accept-Encoding nicht automatisch setzen
        $lines[] = 'Expect:';

        $body = '';
        $tooLarge = false;
        $responseHeaders = [];
        $ch = curl_init();
        if ($ch === false) {
            return PullHttpResponse::failed('network');
        }
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_HTTPGET => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT_MS => self::CONNECT_TIMEOUT_MS,
            CURLOPT_TIMEOUT_MS => self::TOTAL_TIMEOUT_MS,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
                if (str_starts_with($line, 'HTTP/')) {
                    $responseHeaders = []; // neue Statuszeile (z. B. nach 100 Continue)
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body, &$tooLarge): int {
                if (strlen($body) + strlen($chunk) > self::MAX_BYTES) {
                    $tooLarge = true;
                    return 0; // bricht die Übertragung ab
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        unset($ch);

        if ($tooLarge) {
            return PullHttpResponse::failed('too_large');
        }
        if ($errno === CURLE_OPERATION_TIMEDOUT) {
            return PullHttpResponse::failed('timeout');
        }
        if ($errno !== 0 || $status === 0) {
            return PullHttpResponse::failed('network');
        }
        return new PullHttpResponse($status, $responseHeaders, $body);
    }
}
