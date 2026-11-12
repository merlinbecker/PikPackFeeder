<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/**
 * Gesamte Pipeline: Original → Ausschnitt → Panel-Frame + Vorschau (research.md R6/R7, Spec 005 R3).
 */
final class ImageConverter
{
    /** Erhöhen, wenn sich das Ergebnis der Pipeline ändert (gespeicherte Frames neu erzeugen). */
    public const PIPELINE_VERSION = 3; // 3: Ausschnitt-Rechteck, Füllfläche nach dem Dithering rein weiß

    /**
     * @param CropRect|null $crop        Ausschnitt in Pixeln des gedrehten Originals; null = Standard aus $defaultMode
     * @param string        $dither      'atkinson' | 'none'
     * @param string        $defaultMode 'crop' (Füllen, mittig) | 'contain' (Einpassen, mittig) – nur für $crop = null
     * @throws InvalidImage bei unbrauchbarem Original
     * @throws InvalidCrop  wenn $crop für dieses Bild ungültig ist (contracts/crop.md)
     */
    public static function convert(string $originalBytes, ?CropRect $crop, string $dither, string $defaultMode = 'crop'): ConversionResult
    {
        $decoded = Decoder::decode($originalBytes);
        $w = imagesx($decoded->image);
        $h = imagesy($decoded->image);
        if ($crop === null) {
            $crop = CropRect::forMode($defaultMode, $w, $h);
        } elseif (!$crop->isValidFor($w, $h)) {
            throw new InvalidCrop();
        }
        $fitted = Fitter::fitRect($decoded->image, $crop);
        $codes = $fitted->whitenOutside(Quantizer::quantize($fitted->rgb, $dither));
        $frame = FramePacker::pack($codes);

        return new ConversionResult(
            frame: $frame,
            previewPng: PreviewRenderer::render($codes),
            frameSha256: hash('sha256', $frame),
            mime: $decoded->mime,
            width: $decoded->width,
            height: $decoded->height,
            crop: $crop,
        );
    }

    /** Standard-Ausschnitt für ein gespeichertes Original (Maße nach EXIF-Drehung). @throws InvalidImage */
    public static function defaultCrop(string $originalBytes, string $mode): CropRect
    {
        $img = Decoder::decode($originalBytes)->image;
        return CropRect::forMode($mode, imagesx($img), imagesy($img));
    }
}
