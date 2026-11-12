<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

final readonly class ConversionResult
{
    public function __construct(
        public string $frame,        // 30 000 Byte Panel-Frame (contracts/device-api.md)
        public string $previewPng,   // PNG 400×300 in exakt den Palettenfarben
        public string $frameSha256,  // hex
        public string $mime,         // Typ des Originals
        public int $width,           // Maße des Originals (vor EXIF-Drehung)
        public int $height,
        public CropRect $crop,       // tatsächlich verwendeter Ausschnitt (ggf. Standard)
    ) {
    }
}
