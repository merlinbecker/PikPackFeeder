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
        return new self($values);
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
