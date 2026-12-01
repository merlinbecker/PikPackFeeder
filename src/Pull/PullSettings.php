<?php
declare(strict_types=1);

namespace PicPakFeeder\Pull;

use PicPakFeeder\Config;
use PicPakFeeder\Util\SecretBox;

/**
 * Spec 014: Verfügbarkeit der externen Quelle. Sie braucht `pull_secret` (≥ 32 Zeichen) in config.php sowie die
 * PHP-Erweiterungen sodium und curl. Fehlt etwas, ist die Funktion aus ($unavailableReason nennt den Grund) und
 * Rahmen verhalten sich wie bisher.
 */
final class PullSettings
{
    private function __construct(
        public readonly ?SecretBox $box,
        public readonly ?PullClient $client,
        public readonly ?string $unavailableReason,
    ) {
    }

    /** @param PullHttp|null $http Attrappe für Tests; null = curl */
    public static function fromConfig(Config $config, ?PullHttp $http = null): self
    {
        $secret = $config->get('pull_secret');
        if (!is_string($secret) || $secret === '') {
            return self::off('pull_secret fehlt in config/config.php.');
        }
        if (strlen($secret) < SecretBox::MIN_SECRET_LENGTH) {
            return self::off('pull_secret in config/config.php ist kürzer als ' . SecretBox::MIN_SECRET_LENGTH . ' Zeichen.');
        }
        if (!SecretBox::available()) {
            return self::off('Die PHP-Erweiterung sodium fehlt.');
        }
        if ($http === null) {
            if (!CurlPullHttp::available()) {
                return self::off('Die PHP-Erweiterung curl fehlt.');
            }
            $http = new CurlPullHttp();
        }
        return new self(new SecretBox($secret), new PullClient($http), null);
    }

    public function enabled(): bool
    {
        return $this->box !== null && $this->client !== null;
    }

    private static function off(string $reason): self
    {
        return new self(null, null, $reason);
    }
}
