<?php
declare(strict_types=1);

namespace PicPakFeeder;

final class Config
{
    /** @param array<string, mixed> $values */
    private function __construct(private readonly array $values)
    {
    }

    public static function load(string $file = PPF_ROOT . '/config/config.php'): self
    {
        if (!is_file($file)) {
            throw new \RuntimeException('config/config.php fehlt');
        }
        $values = require $file;
        if (!is_array($values)) {
            throw new \RuntimeException('config/config.php muss ein Array zurückgeben');
        }
        return new self(self::withPullSecret($values, dirname($file) . '/pull_secret.php'));
    }

    /**
     * Spec 015: pull_secret darf auch aus config/pull_secret.php kommen (vom Deploy aus dem Environment-Secret
     * PULL_SECRET erzeugt, nie im Repo). Ein echter Wert in config.php hat Vorrang; der Platzhalter der Vorlage zählt
     * nicht. Fehlt beides, bleibt die externe Quelle aus.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public static function withPullSecret(array $values, string $secretFile): array
    {
        $own = $values['pull_secret'] ?? null;
        if (is_string($own) && $own !== '' && $own !== 'PULL_SECRET') {
            return $values;
        }
        if (!is_file($secretFile)) {
            return $values;
        }
        $secret = require $secretFile;
        if (is_string($secret) && $secret !== '') {
            $values['pull_secret'] = $secret;
        }
        return $values;
    }

    /** Für Tests: Konfiguration aus einem Array (gleiche Struktur wie config/config.php). @param array<string, mixed> $values */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $node = $this->values;
        foreach (explode('.', $key) as $part) {
            if (!is_array($node) || !array_key_exists($part, $node)) {
                return $default;
            }
            $node = $node[$part];
        }
        return $node;
    }

    public function debug(): bool
    {
        return $this->get('debug', false) === true && $this->get('stage') !== 'prod';
    }
}
