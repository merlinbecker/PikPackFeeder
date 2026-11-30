<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/**
 * Spec 008: Bild der Push-API → Panel-Frame. Das Bild muss bereits genau 400×300 groß sein; es wird weder
 * skaliert noch beschnitten. Die Pixel gehen unverändert in den Quantizer, daher wird ein Bild aus genau den
 * Ankerfarben (Palette::RGB) bei dither=none bitgenau übernommen.
 */
final class PushConverter
{
    public const MIME_PNG = 'image/png';
    public const MIME_JPEG = 'image/jpeg';
    public const WRONG_SIZE = 'Das Bild muss genau 400 × 300 Pixel groß sein.';

    /** Typ anhand der Signatur (nicht des Content-Type-Headers); null = weder PNG noch JPEG. */
    public static function detectMime(string $bytes): ?string
    {
        if (str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            return self::MIME_PNG;
        }
        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return self::MIME_JPEG;
        }
        return null;
    }

    /**
     * Maße laut Bild-Header, ohne zu dekodieren. null = Header unlesbar.
     * @return array{int, int}|null
     */
    public static function dimensions(string $bytes): ?array
    {
        set_error_handler(static fn (): bool => true);
        try {
            $info = getimagesizefromstring($bytes);
        } catch (\ValueError) {
            $info = false;
        } finally {
            restore_error_handler();
        }
        return is_array($info) ? [(int) $info[0], (int) $info[1]] : null;
    }

    public static function hasFrameSize(string $bytes): bool
    {
        return self::dimensions($bytes) === [Fitter::W, Fitter::H];
    }

    /**
     * Vorprüfung vor dem Dekodieren: 400×300, bei JPEG auch 300×400 (EXIF-Drehung kann das noch richtigstellen;
     * convert() prüft die Maße nach der Drehung endgültig).
     */
    public static function plausibleSize(string $bytes): bool
    {
        $dims = self::dimensions($bytes);
        return $dims === [Fitter::W, Fitter::H]
            || ($dims === [Fitter::H, Fitter::W] && self::detectMime($bytes) === self::MIME_JPEG);
    }

    /**
     * @param string $dither 'none' | 'atkinson'
     * @throws InvalidImage wenn das Bild unlesbar ist oder (nach EXIF-Drehung) nicht 400×300 misst
     */
    public static function convert(string $bytes, string $dither): ConversionResult
    {
        $decoded = Decoder::decode($bytes);
        $img = $decoded->image;
        if (imagesx($img) !== Fitter::W || imagesy($img) !== Fitter::H) {
            throw new InvalidImage(self::WRONG_SIZE);
        }
        $rgb = '';
        for ($y = 0; $y < Fitter::H; $y++) {
            for ($x = 0; $x < Fitter::W; $x++) {
                $c = imagecolorat($img, $x, $y);
                $rgb .= chr(($c >> 16) & 0xFF) . chr(($c >> 8) & 0xFF) . chr($c & 0xFF);
            }
        }
        $codes = Quantizer::quantize($rgb, $dither);
        $frame = FramePacker::pack($codes);

        return new ConversionResult(
            frame: $frame,
            previewPng: PreviewRenderer::render($codes),
            frameSha256: hash('sha256', $frame),
            mime: $decoded->mime,
            width: $decoded->width,
            height: $decoded->height,
            crop: new CropRect(0, 0, Fitter::W, Fitter::H),
        );
    }
}
