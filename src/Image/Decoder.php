<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/**
 * Dekodiert JPEG/PNG sicher (research.md R6): Typ anhand des Inhalts, Megapixel-Limit vor dem
 * Dekodieren, truecolor, EXIF-Orientierung (falls ext-exif vorhanden), Transparenz auf Weiß.
 */
final class Decoder
{
    public const MAX_PIXELS = 40_000_000;

    private const TYPES = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png'];

    public static function decode(string $bytes): DecodedImage
    {
        if ($bytes === '') {
            throw new InvalidImage('Die Datei ist leer.');
        }
        $info = self::quiet(static fn () => getimagesizefromstring($bytes));
        if (!is_array($info) || !isset(self::TYPES[$info[2]])) {
            throw new InvalidImage('Die Datei ist kein JPEG- oder PNG-Bild.');
        }
        $mime = self::TYPES[$info[2]];
        [$width, $height] = $info;
        if ($width < 1 || $height < 1) {
            throw new InvalidImage('Das Bild hat ungültige Maße.');
        }
        if ($width * $height > self::MAX_PIXELS) {
            throw new InvalidImage(sprintf(
                'Das Bild ist zu groß (%d × %d Pixel, höchstens %d Megapixel erlaubt).',
                $width,
                $height,
                intdiv(self::MAX_PIXELS, 1_000_000),
            ));
        }

        $img = self::quiet(static fn () => imagecreatefromstring($bytes));
        if (!$img instanceof \GdImage) {
            throw new InvalidImage('Das Bild ist beschädigt und kann nicht gelesen werden.');
        }
        if (!imageistruecolor($img)) {
            imagepalettetotruecolor($img);
        }
        if ($mime === 'image/png') {
            $img = self::flattenOnWhite($img);
        } elseif (function_exists('exif_read_data')) {
            $img = self::applyOrientation($img, self::orientation($bytes));
        }
        // Ohne ext-exif: keine Drehung (research.md R6)

        return new DecodedImage($img, $mime, $width, $height);
    }

    private static function flattenOnWhite(\GdImage $src): \GdImage
    {
        $w = imagesx($src);
        $h = imagesy($src);
        $dst = imagecreatetruecolor($w, $h);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagealphablending($dst, true);
        imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
        return $dst;
    }

    private static function orientation(string $bytes): int
    {
        $fh = fopen('php://memory', 'r+b');
        if ($fh === false) {
            return 1;
        }
        fwrite($fh, $bytes);
        rewind($fh);
        $exif = self::quiet(static fn () => exif_read_data($fh, 'IFD0'));
        fclose($fh);
        $o = is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;
        return is_int($o) && $o >= 1 && $o <= 8 ? $o : 1;
    }

    private static function applyOrientation(\GdImage $img, int $o): \GdImage
    {
        // imagerotate dreht gegen den Uhrzeigersinn: 270 = 90° im Uhrzeigersinn
        $rot = match ($o) {
            3 => 180,
            5, 6, 7 => 270,
            8 => 90,
            default => 0,
        };
        if ($rot !== 0) {
            $rotated = imagerotate($img, $rot, 0);
            if ($rotated === false) {
                throw new InvalidImage('Das Bild konnte nicht gedreht werden.');
            }
            $img = $rotated;
        }
        match ($o) {
            2, 5 => imageflip($img, IMG_FLIP_HORIZONTAL),
            4, 7 => imageflip($img, IMG_FLIP_VERTICAL),
            default => null,
        };
        return $img;
    }

    /**
     * Führt $fn aus und unterdrückt dabei PHP-Warnungen (GD/exif melden kaputte Daten als Warning).
     *
     * @template T
     * @param callable(): T $fn
     * @return T|false
     */
    private static function quiet(callable $fn): mixed
    {
        set_error_handler(static fn (): bool => true);
        try {
            return $fn();
        } catch (\ValueError) {
            return false;
        } finally {
            restore_error_handler();
        }
    }
}
