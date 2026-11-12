<?php
declare(strict_types=1);

namespace PicPakFeeder\Http;

/** Abstraktion über die PHP-Session, damit Integrationstests ohne echte Cookies laufen. */
interface SessionStore
{
    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value): void;

    public function remove(string $key): void;

    /** Neue Session-ID (nach Login gegen Session Fixation). */
    public function regenerate(): void;

    public function destroy(): void;
}
