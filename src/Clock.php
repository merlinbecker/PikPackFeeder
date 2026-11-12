<?php
declare(strict_types=1);

namespace PicPakFeeder;

interface Clock
{
    /** Aktuelle Zeit in UTC. */
    public function now(): \DateTimeImmutable;
}
