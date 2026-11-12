<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/** Ausschnitt-Werte unvollständig, nicht lesbar oder außerhalb der Grenzen (contracts/crop.md). */
final class InvalidCrop extends \InvalidArgumentException
{
    public const MESSAGE = 'Ungültiger Bildausschnitt.';

    public function __construct(string $reason = '')
    {
        parent::__construct(self::MESSAGE . ($reason !== '' ? " ($reason)" : ''));
    }
}
