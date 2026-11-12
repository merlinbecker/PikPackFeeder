<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/**
 * Ergebnis von Fitter::fitRect(): 400×300 RGB (360 000 Byte, zeilenweise von oben) und die Maske –
 * das Zielrechteck [x0, x1) × [y0, y1), das Bildinhalt enthält. Außerhalb ist reines Weiß.
 * Leere Maske (x0 = x1 oder y0 = y1): kein Bildinhalt.
 */
final readonly class FittedImage
{
    public function __construct(
        public string $rgb,
        public int $x0,
        public int $y0,
        public int $x1,
        public int $y1,
    ) {
    }

    /** @return array{int, int, int, int} */
    public function mask(): array
    {
        return [$this->x0, $this->y0, $this->x1, $this->y1];
    }

    public function coversFrame(): bool
    {
        return $this->x0 === 0 && $this->y0 === 0 && $this->x1 === Fitter::W && $this->y1 === Fitter::H;
    }

    /** Codes (120 000, chr(0..3)) außerhalb der Maske auf Weiß setzen (FR-006: kein Dithering-Rauschen). */
    public function whitenOutside(string $codes): string
    {
        if ($this->coversFrame()) {
            return $codes;
        }
        $white = str_repeat(chr(Palette::WHITE), Fitter::W);
        if ($this->x1 <= $this->x0 || $this->y1 <= $this->y0) {
            return str_repeat($white, Fitter::H);
        }
        $left = substr($white, 0, $this->x0);
        $right = substr($white, 0, Fitter::W - $this->x1);
        $out = '';
        for ($y = 0; $y < Fitter::H; $y++) {
            $out .= $y < $this->y0 || $y >= $this->y1
                ? $white
                : $left . substr($codes, $y * Fitter::W + $this->x0, $this->x1 - $this->x0) . $right;
        }
        return $out;
    }
}
