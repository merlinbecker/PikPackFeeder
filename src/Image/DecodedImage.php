<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/**
 * Ergebnis von Decoder::decode(): truecolor, EXIF-gedreht, ohne Transparenz.
 * width/height sind die Maße des Originals VOR der Drehung.
 */
final readonly class DecodedImage
{
    public function __construct(
        public \GdImage $image,
        public string $mime, // 'image/jpeg' | 'image/png'
        public int $width,
        public int $height,
    ) {
    }
}
