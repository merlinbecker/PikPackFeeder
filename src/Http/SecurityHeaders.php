<?php
declare(strict_types=1);

namespace PicPakFeeder\Http;

final class SecurityHeaders
{
    public static function apply(Response $response): Response
    {
        $defaults = [
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' data:; script-src 'self'; "
                . "style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'same-origin',
        ];
        foreach ($defaults as $name => $value) {
            if ($response->header($name) === null) {
                $response->headers[$name] = $value;
            }
        }
        return $response;
    }
}
