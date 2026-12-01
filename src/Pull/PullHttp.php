<?php
declare(strict_types=1);

namespace PicPakFeeder\Pull;

/** Spec 014: ausgehende GET-Anfrage an eine externe Quelle (in Tests durch eine Attrappe ersetzt). */
interface PullHttp
{
    /** @param array<string, string> $headers Name => Wert */
    public function get(string $url, array $headers): PullHttpResponse;
}
