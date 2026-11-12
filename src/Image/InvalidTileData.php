<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/** Ungültiger Kachelstand; $reason ist der Fehlercode aus contracts/editor-api.md. */
final class InvalidTileData extends \InvalidArgumentException
{
    /** @param 'invalid_tiles'|'invalid_map' $reason */
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
