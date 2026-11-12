<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/**
 * Gesamte Pipeline: Original → Panel-Frame + Vorschau (research.md R6/R7).
 */
final class ImageConverter
{
    /** Erhöhen, wenn sich das Ergebnis der Pipeline ändert (gespeicherte Frames neu erzeugen). */
    public const PIPELINE_VERSION = 2; // 2: BT.601-Gewichtung, ungeklemmtes Atkinson, Panel-Farben in der Vorschau

    /**
     * @param string $fitMode 'crop' | 'contain'
     * @param string $dither  'atkinson' | 'none'
     * @throws InvalidImage bei unbrauchbarem Original
     */
    public static function convert(string $originalBytes, string $fitMode, string $dither): ConversionResult
    {
        $decoded = Decoder::decode($originalBytes);
        $rgb = Fitter::fit($decoded->image, $fitMode);
        $codes = Quantizer::quantize($rgb, $dither);
        $frame = FramePacker::pack($codes);

        return new ConversionResult(
            frame: $frame,
            previewPng: PreviewRenderer::render($codes),
            frameSha256: hash('sha256', $frame),
            mime: $decoded->mime,
            width: $decoded->width,
            height: $decoded->height,
        );
    }
}
