<?php
declare(strict_types=1);

namespace PicPakFeeder\Device;

final class FrameData
{
    /** @param \Closure(): string $loader lädt die 30 000 Byte erst bei Bedarf (nicht bei 304) */
    public function __construct(public readonly string $etag, private readonly \Closure $loader)
    {
    }

    public function load(): string
    {
        return ($this->loader)();
    }
}
