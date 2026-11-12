<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/**
 * Gewählter Bildausschnitt (specs/005-upload-crop/contracts/crop.md): Rechteck im Verhältnis 4:3
 * in Pixeln des richtig (EXIF-)gedrehten Originals. Darf über das Bild hinausragen (→ Weiß).
 */
final readonly class CropRect
{
    public const MIN_W = 50.0;              // ≈ 8-fache Vergrößerung (400 / 50)
    public const MAX_W_FACTOR = 10.0;       // Bild nimmt mindestens 10 % der Rahmenbreite ein
    public const ASPECT_TOLERANCE = 0.0134; // |w/h − 4/3| (≈ 1 %)
    public const FIELDS = ['crop_x', 'crop_y', 'crop_w', 'crop_h'];

    private const NUMBER = '/^[+-]?(\d+(\.\d*)?|\.\d+)([eE][+-]?\d+)?$/';

    public function __construct(
        public float $x,
        public float $y,
        public float $w,
        public float $h,
    ) {
    }

    /**
     * Standard-Rechteck aus dem bisherigen Einpass-Modus, so gewählt, dass Fitter::fitRect() bitgleich
     * das frühere Fitter-Ergebnis liefert (gleiche Ganzzahl-Rundung):
     * 'crop' = größtes mittiges 4:3-Rechteck im Bild, 'contain' = kleinstes mittiges, das das Bild enthält.
     */
    public static function forMode(string $mode, int $width, int $height): self
    {
        $sw = $width;
        $sh = $height;
        if ($mode === 'crop') {
            if ($sw * 300 > $sh * 400) {      // breiter als 4:3 → Seiten abschneiden
                $cw = max(1, min($sw, intdiv($sh * 8 + 3, 6)));   // round(sh·4/3)
                $ch = $sh;
            } else {                          // höher als 4:3 → oben/unten abschneiden
                $cw = $sw;
                $ch = max(1, min($sh, intdiv($sw * 6 + 4, 8)));   // round(sw·3/4)
            }
            return new self(intdiv($sw - $cw, 2), intdiv($sh - $ch, 2), $cw, $ch);
        }
        if ($mode === 'contain') {
            if ($sw * 300 >= $sh * 400) {     // Breite begrenzt
                $dw = 400;
                $dh = max(1, min(300, intdiv($sh * 400 * 2 + $sw, $sw * 2)));
            } else {                          // Höhe begrenzt
                $dh = 300;
                $dw = max(1, min(400, intdiv($sw * 300 * 2 + $sh, $sh * 2)));
            }
            $dx = intdiv(400 - $dw, 2);
            $dy = intdiv(300 - $dh, 2);
            // Bild füllt Zielrechteck (dx, dy, dw, dh) → Rahmen in Originalpixeln
            return new self(-$dx * $sw / $dw, -$dy * $sh / $dh, 400 * $sw / $dw, 300 * $sh / $dh);
        }
        throw new \InvalidArgumentException("Unbekannter Einpass-Modus: $mode");
    }

    /**
     * Prüfung laut Contract (W/H = Maße des gedrehten Originals). Die Standard-Rechtecke des Servers
     * (forMode) gelten immer als gültig – auch bei sehr kleinen Bildern, deren „Füllen" stärker als
     * 8-fach vergrößert, oder wenn deren Ganzzahl-Rundung das Verhältnis leicht verschiebt.
     */
    public function isValidFor(int $width, int $height): bool
    {
        foreach ([$this->x, $this->y, $this->w, $this->h] as $v) {
            if (!is_finite($v)) {
                return false;
            }
        }
        if ($this->w <= 0 || $this->h <= 0) {
            return false;
        }
        if ($this->equals(self::forMode('crop', $width, $height)) || $this->equals(self::forMode('contain', $width, $height))) {
            return true;
        }
        return $this->w >= self::MIN_W
            && $this->w <= self::MAX_W_FACTOR * max($width, $height * 4 / 3)
            && abs($this->w / $this->h - 4 / 3) <= self::ASPECT_TOLERANCE
            && $this->x < $width && $this->y < $height
            && $this->x + $this->w > 0 && $this->y + $this->h > 0;
    }

    /**
     * Aus Formularfeldern crop_x/_y/_w/_h (Dezimalpunkt). Fehlen alle (oder sind leer) → null
     * (Standard). Teilweise vorhanden, nicht lesbar oder w/h ≤ 0 → InvalidCrop.
     * @param array<string, mixed> $post
     * @throws InvalidCrop
     */
    public static function fromForm(array $post): ?self
    {
        $values = [];
        $missing = 0;
        foreach (self::FIELDS as $field) {
            $raw = $post[$field] ?? null;
            if ($raw === null || (is_string($raw) && trim($raw) === '')) {
                $missing++;
                continue;
            }
            if (!is_string($raw) || preg_match(self::NUMBER, trim($raw)) !== 1) {
                throw new InvalidCrop("$field nicht lesbar");
            }
            $v = (float) trim($raw);
            if (!is_finite($v)) {
                throw new InvalidCrop("$field nicht endlich");
            }
            $values[] = $v;
        }
        if ($missing === count(self::FIELDS)) {
            return null;
        }
        if ($missing > 0) {
            throw new InvalidCrop('unvollständig');
        }
        [$x, $y, $w, $h] = $values;
        if ($w <= 0 || $h <= 0) {
            throw new InvalidCrop('Größe ≤ 0');
        }
        return new self($x, $y, $w, $h);
    }

    /** Aus einer images-Zeile; null, wenn (noch) kein Ausschnitt gespeichert ist. @param array<string, mixed> $row */
    public static function fromRow(array $row): ?self
    {
        foreach (self::FIELDS as $field) {
            if (!isset($row[$field]) || !is_numeric($row[$field])) {
                return null;
            }
        }
        return new self((float) $row['crop_x'], (float) $row['crop_y'], (float) $row['crop_w'], (float) $row['crop_h']);
    }

    /** @return array{float, float, float, float} */
    public function toArray(): array
    {
        return [$this->x, $this->y, $this->w, $this->h];
    }

    /** "x,y,w,h" mit höchstens 4 Nachkommastellen (z. B. für data-crop). */
    public function csv(): string
    {
        return implode(',', array_map(static function (float $v): string {
            $s = rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.');
            return $s === '-0' ? '0' : $s;
        }, $this->toArray()));
    }

    public function equals(self $other, float $eps = 1e-6): bool
    {
        return abs($this->x - $other->x) <= $eps && abs($this->y - $other->y) <= $eps
            && abs($this->w - $other->w) <= $eps && abs($this->h - $other->h) <= $eps;
    }
}
