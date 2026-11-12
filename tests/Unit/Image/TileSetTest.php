<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Image;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Image\FramePacker;
use PicPakFeeder\Image\ImageConverter;
use PicPakFeeder\Image\InvalidTileData;
use PicPakFeeder\Image\TileSet;

/** T001 – Kachelmodell: zerlegen, zusammensetzen, normalisieren, packen (FR-001–FR-005). */
final class TileSetTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';

    private static function setPixel(string &$codes, int $x, int $y, int $code): void
    {
        $codes[$y * 400 + $x] = chr($code);
    }

    private static function randomCodes(int $seed): string
    {
        $codes = '';
        for ($i = 0; $i < 120000; $i++) {
            $seed = ($seed * 1103515245 + 12345) & 0x7FFFFFFF;
            $codes .= chr(($seed >> 16) & 3);
        }
        return $codes;
    }

    private static function assertCanonical(TileSet $set): void
    {
        // jede Kachel genau einmal, jede benutzt, Nummerierung = erstes Vorkommen zeilenweise
        self::assertSame(count($set->tiles), count(array_unique($set->tiles)), 'keine Duplikate');
        $next = 0;
        foreach ($set->map as $index) {
            self::assertLessThanOrEqual($next, $index, 'Nummerierung nach erstem Vorkommen');
            if ($index === $next) {
                $next++;
            }
        }
        self::assertSame(count($set->tiles), $next, 'alle Kacheln benutzt');
    }

    public function testConstants(): void
    {
        self::assertSame(20, TileSet::SIZE);
        self::assertSame(20, TileSet::COLS);
        self::assertSame(15, TileSet::ROWS);
        self::assertSame(300, TileSet::CELLS);
        self::assertSame(100, TileSet::TILE_BYTES);
        self::assertSame(600, TileSet::MAP_BYTES);
        self::assertSame(300, TileSet::MAX_TILES);
    }

    public function testWhiteImageIsOneTile(): void
    {
        $set = TileSet::fromCodes(str_repeat("\1", 120000));
        self::assertCount(1, $set->tiles);
        self::assertSame(str_repeat("\x55", 100), $set->tiles[0]);
        self::assertSame(array_fill(0, 300, 0), $set->map);
        self::assertSame(str_repeat("\1", 120000), $set->compose());
    }

    public function testBlankIsSingleWhiteTile(): void
    {
        $blank = TileSet::blank();
        self::assertSame([str_repeat("\x55", 100)], $blank->tiles);
        self::assertSame(array_fill(0, 300, 0), $blank->map);
        self::assertSame(str_repeat("\1", 120000), $blank->compose());
    }

    public function testCornersRoundTrip(): void
    {
        $r = ImageConverter::convert((string) file_get_contents(self::FIXTURES . '/corners.png'), 'crop', 'none');
        $codes = FramePacker::unpack($r->frame);
        $set = TileSet::fromCodes($codes);
        self::assertSame($codes, $set->compose());
        self::assertGreaterThan(1, count($set->tiles));
        self::assertLessThan(300, count($set->tiles));
        self::assertCanonical($set);
    }

    public function testGoldenGradientRoundTrip(): void
    {
        foreach (['gradient-atkinson.codes', 'gradient-none.codes'] as $golden) {
            $codes = (string) file_get_contents(self::FIXTURES . '/golden/' . $golden);
            $set = TileSet::fromCodes($codes);
            self::assertSame($codes, $set->compose(), $golden);
            self::assertCanonical($set);
        }
    }

    public function testRandomImageHas300Tiles(): void
    {
        $codes = self::randomCodes(42);
        $set = TileSet::fromCodes($codes);
        self::assertCount(300, $set->tiles);
        self::assertSame(range(0, 299), $set->map);
        self::assertSame($codes, $set->compose());
    }

    public function testNumberingByFirstOccurrenceRowMajor(): void
    {
        $codes = str_repeat("\1", 120000);
        // Zelle (col 5, row 0) bekommt ein rotes Pixel, Zelle (col 0, row 1) ein gelbes,
        // Zelle (col 19, row 14) wieder dasselbe rote Muster wie (5, 0)
        self::setPixel($codes, 5 * 20 + 3, 0 * 20 + 4, 3);
        self::setPixel($codes, 0 * 20 + 0, 1 * 20 + 0, 2);
        self::setPixel($codes, 19 * 20 + 3, 14 * 20 + 4, 3);
        $set = TileSet::fromCodes($codes);
        self::assertCount(3, $set->tiles);
        self::assertSame(0, $set->map[0]);      // weiß zuerst
        self::assertSame(1, $set->map[5]);      // rot
        self::assertSame(2, $set->map[20]);     // gelb (Zeile 1, Spalte 0)
        self::assertSame(1, $set->map[299]);    // rot wiederverwendet
        self::assertSame(297, array_count_values($set->map)[0]);
        self::assertSame($codes, $set->compose());
    }

    public function testFirstCellDefinesTileZero(): void
    {
        $codes = str_repeat("\1", 120000);
        self::setPixel($codes, 0, 0, 0); // Zelle 0 schwarz-gepunktet
        $set = TileSet::fromCodes($codes);
        self::assertSame(0, $set->map[0]);
        self::assertSame(1, $set->map[1]);
        self::assertSame(0, ord($set->tiles[0][0]) >> 6);
    }

    public function testNormalizeRemovesDuplicatesAndUnusedTiles(): void
    {
        $white = str_repeat("\x55", 100);
        $black = str_repeat("\0", 100);
        $red = str_repeat("\xFF", 100);
        // Index 0 ungenutzt (rot), 1 und 3 doppelt weiß, 2 schwarz
        $map = array_fill(0, 300, 1);
        $map[7] = 3;
        $map[10] = 2;
        $set = new TileSet([$red, $white, $black, $white], $map);
        $norm = $set->normalize();
        self::assertSame([$white, $black], $norm->tiles);
        $expected = array_fill(0, 300, 0);
        $expected[10] = 1;
        self::assertSame($expected, $norm->map);
        self::assertSame($set->compose(), $norm->compose());
        self::assertCanonical($norm);
        // idempotent
        self::assertEquals($norm, $norm->normalize());
    }

    public function testPackUnpackTile(): void
    {
        $tileCodes = '';
        for ($i = 0; $i < 400; $i++) {
            $tileCodes .= chr(($i * 7 + intdiv($i, 20)) % 4);
        }
        $packed = TileSet::packTile($tileCodes);
        self::assertSame(100, strlen($packed));
        self::assertSame($tileCodes, TileSet::unpackTile($packed));
        // MSB zuerst: Pixel 0 in Bits 7–6, Pixel 3 in Bits 1–0
        self::assertSame("\xC0", TileSet::packTile("\3" . str_repeat("\0", 399))[0]);
        self::assertSame("\x02", TileSet::packTile("\0\0\0\2" . str_repeat("\0", 396))[0]);
        // Zeilenweise: Pixel (x=0, y=1) = Index 20 -> Byte 5, Bits 7–6
        $c = str_repeat("\0", 400);
        $c[20] = "\1";
        self::assertSame("\x40", TileSet::packTile($c)[5]);
    }

    public function testTileLayoutMatchesImagePixels(): void
    {
        $codes = str_repeat("\1", 120000);
        // Pixel (x=27, y=45) liegt in Zelle col 1, row 2 an Position (7, 5) innerhalb der Kachel
        self::setPixel($codes, 27, 45, 3);
        $set = TileSet::fromCodes($codes);
        $tile = TileSet::unpackTile($set->tiles[$set->map[2 * 20 + 1]]);
        self::assertSame(3, ord($tile[5 * 20 + 7]));
        self::assertSame(1, substr_count($tile, "\3"));
    }

    public function testPackTileRejectsWrongInput(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TileSet::packTile(str_repeat("\0", 399));
    }

    public function testMapEncoding(): void
    {
        $map = range(0, 299);
        $bin = TileSet::encodeMap($map);
        self::assertSame(600, strlen($bin));
        self::assertSame("\x00\x00\x01\x00", substr($bin, 0, 4));
        self::assertSame("\x2B\x01", substr($bin, 598, 2)); // 299 little endian
        self::assertSame($map, TileSet::decodeMap($bin));
    }

    public function testBlobRoundTrip(): void
    {
        $codes = (string) file_get_contents(self::FIXTURES . '/golden/gradient-atkinson.codes');
        $set = TileSet::fromCodes($codes);
        self::assertSame(count($set->tiles) * 100, strlen($set->tilesetBlob()));
        self::assertSame(600, strlen($set->tilemapBlob()));
        $back = TileSet::fromBlobs($set->tilesetBlob(), $set->tilemapBlob());
        self::assertEquals($set, $back);
    }

    /** @return iterable<string, array{0: list<string>, 1: list<int>, 2: string}> */
    public static function invalidProvider(): iterable
    {
        $w = str_repeat("\x55", 100);
        $zeros = array_fill(0, 300, 0);
        yield 'keine Kacheln' => [[], $zeros, 'invalid_tiles'];
        yield 'Kachel zu kurz' => [[str_repeat("\0", 99)], $zeros, 'invalid_tiles'];
        yield 'Kachel zu lang' => [[str_repeat("\0", 101)], $zeros, 'invalid_tiles'];
        yield '301 Kacheln' => [array_fill(0, 301, $w), $zeros, 'invalid_tiles'];
        yield 'Map zu kurz' => [[$w], array_fill(0, 299, 0), 'invalid_map'];
        yield 'Index zu groß' => [[$w, $w], array_replace($zeros, [17 => 2]), 'invalid_map'];
        yield 'Index negativ' => [[$w], array_replace($zeros, [3 => -1]), 'invalid_map'];
    }

    /** @param list<string> $tiles @param list<int> $map */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidProvider')]
    public function testValidation(array $tiles, array $map, string $reason): void
    {
        try {
            new TileSet($tiles, $map);
            self::fail('Exception erwartet');
        } catch (InvalidTileData $e) {
            self::assertSame($reason, $e->reason);
        }
    }

    public function testDecodeMapRejectsWrongLength(): void
    {
        try {
            TileSet::decodeMap(str_repeat("\0", 598));
            self::fail('Exception erwartet');
        } catch (InvalidTileData $e) {
            self::assertSame('invalid_map', $e->reason);
        }
    }

    public function testFromBlobsRejectsBadTileset(): void
    {
        try {
            TileSet::fromBlobs(str_repeat("\0", 150), str_repeat("\0", 600));
            self::fail('Exception erwartet');
        } catch (InvalidTileData $e) {
            self::assertSame('invalid_tiles', $e->reason);
        }
    }
}
