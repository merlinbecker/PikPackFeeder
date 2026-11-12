<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

/**
 * Bild als Raster aus 20×15 Zellen zu je 20×20 Pixeln (specs/002-pixel-editor/research.md E2/E3).
 *
 * - Kachel gepackt: 400 Codes × 2 bpp = 100 Byte, MSB zuerst, zeilenweise innerhalb der Kachel.
 * - Map: 300 Indizes ins Set, Zellen zeilenweise; binär 300 × uint16 LE = 600 Byte.
 * - Kanonische Form (fromCodes/normalize): jede Kachel genau einmal, nur benutzte Kacheln,
 *   Nummerierung nach erstem Vorkommen (Zellen zeilenweise von oben links).
 */
final readonly class TileSet
{
    public const SIZE = 20;
    public const COLS = FramePacker::WIDTH / self::SIZE;   // 20
    public const ROWS = FramePacker::HEIGHT / self::SIZE;  // 15
    public const CELLS = self::COLS * self::ROWS;          // 300
    public const TILE_PIXELS = self::SIZE * self::SIZE;    // 400
    public const TILE_BYTES = self::TILE_PIXELS / 4;       // 100
    public const MAP_BYTES = self::CELLS * 2;              // 600
    public const MAX_TILES = self::CELLS;

    /**
     * @param list<string> $tiles gepackte Kacheln (je 100 Byte)
     * @param list<int>    $map   300 Indizes ins Set
     * @throws InvalidTileData
     */
    public function __construct(public array $tiles, public array $map)
    {
        $n = count($tiles);
        if ($n < 1 || $n > self::MAX_TILES || !array_is_list($tiles)) {
            throw new InvalidTileData('invalid_tiles', 'Es werden 1 bis 300 Kacheln erwartet');
        }
        foreach ($tiles as $tile) {
            if (!is_string($tile) || strlen($tile) !== self::TILE_BYTES) {
                throw new InvalidTileData('invalid_tiles', 'Jede Kachel muss genau 100 Byte lang sein');
            }
        }
        if (count($map) !== self::CELLS || !array_is_list($map)) {
            throw new InvalidTileData('invalid_map', 'Die Map muss genau 300 Einträge haben');
        }
        foreach ($map as $index) {
            if (!is_int($index) || $index < 0 || $index >= $n) {
                throw new InvalidTileData('invalid_map', 'Kachel-Index außerhalb des Sets');
            }
        }
    }

    /** 120 000 Codes (chr(0..3), zeilenweise von oben) → kanonisches Set + Map. */
    public static function fromCodes(string $codes): self
    {
        $total = FramePacker::WIDTH * FramePacker::HEIGHT;
        if (strlen($codes) !== $total || strspn($codes, "\0\1\2\3") !== $total) {
            throw new \InvalidArgumentException('fromCodes() erwartet 120000 Codes im Bereich 0–3');
        }
        $tiles = [];
        $index = [];   // gepackte Kachel → Nummer (exakter Vergleich, kein Hash)
        $map = [];
        for ($row = 0; $row < self::ROWS; $row++) {
            for ($col = 0; $col < self::COLS; $col++) {
                $tileCodes = '';
                $o = $row * self::SIZE * FramePacker::WIDTH + $col * self::SIZE;
                for ($y = 0; $y < self::SIZE; $y++, $o += FramePacker::WIDTH) {
                    $tileCodes .= substr($codes, $o, self::SIZE);
                }
                $packed = self::packTile($tileCodes);
                if (!isset($index[$packed])) {
                    $index[$packed] = count($tiles);
                    $tiles[] = $packed;
                }
                $map[] = $index[$packed];
            }
        }
        return new self($tiles, $map);
    }

    /** Leeres Bild: eine einzige Kachel in Farbe $code (Standard Weiß) in allen Zellen. */
    public static function blank(int $code = Palette::WHITE): self
    {
        return self::fromCodes(str_repeat(chr($code), FramePacker::WIDTH * FramePacker::HEIGHT));
    }

    /** Aus den BLOBs der Datenbank (images.tileset/tilemap). @throws InvalidTileData */
    public static function fromBlobs(string $tileset, string $tilemap): self
    {
        $len = strlen($tileset);
        if ($len === 0 || $len % self::TILE_BYTES !== 0) {
            throw new InvalidTileData('invalid_tiles', 'Kachel-Set muss ein Vielfaches von 100 Byte sein');
        }
        return new self(str_split($tileset, self::TILE_BYTES), self::decodeMap($tilemap));
    }

    /** Zusammensetzen → 120 000 Codes. */
    public function compose(): string
    {
        $unpacked = array_map(self::unpackTile(...), $this->tiles);
        $out = '';
        for ($row = 0; $row < self::ROWS; $row++) {
            $cells = [];
            for ($col = 0; $col < self::COLS; $col++) {
                $cells[] = $unpacked[$this->map[$row * self::COLS + $col]];
            }
            for ($y = 0, $o = 0; $y < self::SIZE; $y++, $o += self::SIZE) {
                foreach ($cells as $tile) {
                    $out .= substr($tile, $o, self::SIZE);
                }
            }
        }
        return $out;
    }

    /** Kanonische Form: ohne Duplikate, ohne ungenutzte Kacheln, nach erstem Vorkommen nummeriert. */
    public function normalize(): self
    {
        return self::fromCodes($this->compose());
    }

    public function tilesetBlob(): string
    {
        return implode('', $this->tiles);
    }

    public function tilemapBlob(): string
    {
        return self::encodeMap($this->map);
    }

    /** 400 Codes (zeilenweise) → 100 Byte, MSB zuerst. */
    public static function packTile(string $codes): string
    {
        if (strlen($codes) !== self::TILE_PIXELS || strspn($codes, "\0\1\2\3") !== self::TILE_PIXELS) {
            throw new \InvalidArgumentException('packTile() erwartet 400 Codes im Bereich 0–3');
        }
        $out = '';
        for ($i = 0; $i < self::TILE_PIXELS; $i += 4) {
            $out .= chr((ord($codes[$i]) << 6) | (ord($codes[$i + 1]) << 4) | (ord($codes[$i + 2]) << 2) | ord($codes[$i + 3]));
        }
        return $out;
    }

    /** 100 Byte → 400 Codes. */
    public static function unpackTile(string $packed): string
    {
        static $lut = null;
        if ($lut === null) {
            $lut = [];
            for ($b = 0; $b < 256; $b++) {
                $lut[chr($b)] = chr($b >> 6) . chr(($b >> 4) & 3) . chr(($b >> 2) & 3) . chr($b & 3);
            }
        }
        if (strlen($packed) !== self::TILE_BYTES) {
            throw new \InvalidArgumentException('unpackTile() erwartet 100 Byte');
        }
        return strtr($packed, $lut);
    }

    /** @param list<int> $map 300 Indizes → 600 Byte (uint16 LE). */
    public static function encodeMap(array $map): string
    {
        return pack('v*', ...$map);
    }

    /** 600 Byte → 300 Indizes. @return list<int> @throws InvalidTileData */
    public static function decodeMap(string $bin): array
    {
        if (strlen($bin) !== self::MAP_BYTES) {
            throw new InvalidTileData('invalid_map', 'Die Map muss genau 600 Byte lang sein');
        }
        return array_values(unpack('v*', $bin));
    }
}
