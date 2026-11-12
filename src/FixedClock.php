<?php
declare(strict_types=1);

namespace PicPakFeeder;

/** Feste, verstellbare Uhr für Tests und den Debug-Zeit-Override (X-Debug-Now). */
final class FixedClock implements Clock
{
    private \DateTimeImmutable $now;

    public function __construct(\DateTimeImmutable|string $now)
    {
        $this->set($now);
    }

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function set(\DateTimeImmutable|string $now): void
    {
        $value = is_string($now) ? new \DateTimeImmutable($now, new \DateTimeZone('UTC')) : $now;
        $this->now = $value->setTimezone(new \DateTimeZone('UTC'));
    }

    public function advance(string $modifier): void
    {
        $this->now = $this->now->modify($modifier);
    }
}
