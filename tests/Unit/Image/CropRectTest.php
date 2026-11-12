<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Image;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PicPakFeeder\Image\CropRect;
use PicPakFeeder\Image\InvalidCrop;

/** T003 – Ausschnitt-Rechteck: Validierung laut contracts/crop.md, Standard aus fit_mode, Formular-Parsing. */
final class CropRectTest extends TestCase
{
    private static function assertRect(array $expected, CropRect $r): void
    {
        self::assertEqualsWithDelta($expected, [$r->x, $r->y, $r->w, $r->h], 1e-9);
    }

    public function testDefaultFillLandscape(): void
    {
        // 800×450 → mittig 600×450 (wie bisher Fitter 'crop')
        self::assertRect([100, 0, 600, 450], CropRect::forMode('crop', 800, 450));
    }

    public function testDefaultFillPortrait(): void
    {
        // 300×600 → 300×225 ab y = 187
        self::assertRect([0, 187, 300, 225], CropRect::forMode('crop', 300, 600));
    }

    public function testDefaultContainLandscape(): void
    {
        // bisher: 400×225 bei y = 37 → Rechteck 800 breit, 37 Zielpixel = 74 Originalpixel oberhalb
        self::assertRect([0, -74, 800, 600], CropRect::forMode('contain', 800, 450));
    }

    public function testDefaultContainPortrait(): void
    {
        // bisher: 150×300 bei x = 125 → Faktor 0,5
        self::assertRect([-250, 0, 800, 600], CropRect::forMode('contain', 300, 600));
    }

    public function testExact4to3BothDefaultsAreTheWholeImage(): void
    {
        self::assertRect([0, 0, 400, 300], CropRect::forMode('crop', 400, 300));
        self::assertRect([0, 0, 400, 300], CropRect::forMode('contain', 400, 300));
    }

    public function testUnknownModeThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        CropRect::forMode('stretch', 100, 100);
    }

    /** @return iterable<string, array{array{float,float,float,float}, bool}> */
    public static function validationCases(): iterable
    {
        // Bild 800×450 (W·4/3-Grenze: max(800, 600) · 10 = 8000)
        yield 'Standard' => [[100, 0, 600, 450], true];
        yield 'mindestens 50 breit' => [[0, 0, 50, 37.5], true];
        yield 'zu klein' => [[0, 0, 49, 36.75], false];
        yield 'maximal' => [[-3600, -2775, 8000, 6000], true];
        yield 'zu groß' => [[-3600, -2775, 8001, 6000.75], false];
        yield 'Verhältnis knapp ok' => [[0, 0, 600, 452], true];
        yield 'Verhältnis falsch' => [[0, 0, 600, 460], false];
        yield 'rechts außerhalb' => [[800, 0, 400, 300], false];
        yield 'unten außerhalb' => [[0, 450, 400, 300], false];
        yield 'links außerhalb' => [[-600, 0, 600, 450], false];
        yield 'oben außerhalb' => [[0, -450, 600, 450], false];
        yield 'links knapp drin' => [[-599.5, 0, 600, 450], true];
        yield 'negativ, größer als Bild' => [[-400, -225, 1600, 1200], true];
        yield 'Breite 0' => [[0, 0, 0, 0], false];
        yield 'negative Breite' => [[0, 0, -400, -300], false];
        yield 'NaN' => [[NAN, 0, 400, 300], false];
        yield 'INF' => [[0, 0, INF, INF], false];
    }

    /** @param array{float,float,float,float} $rect */
    #[DataProvider('validationCases')]
    public function testValidation(array $rect, bool $valid): void
    {
        self::assertSame($valid, (new CropRect(...$rect))->isValidFor(800, 450));
    }

    public function testServerDefaultsAreAlwaysValid(): void
    {
        // 30×30: „Füllen" bräuchte w = 30 < 50 – Standard-Rechtecke des Servers gelten trotzdem
        self::assertTrue(CropRect::forMode('crop', 30, 30)->isValidFor(30, 30));
        self::assertTrue(CropRect::forMode('contain', 30, 30)->isValidFor(30, 30));
        // 50×50: crop → 50×38 (Verhältnis 1,316 außerhalb der Toleranz), trotzdem gültig
        self::assertTrue(CropRect::forMode('crop', 50, 50)->isValidFor(50, 50));
        self::assertFalse((new CropRect(0, 6, 30, 22.5))->isValidFor(30, 30));
    }

    public function testFromFormAllMissingIsNull(): void
    {
        self::assertNull(CropRect::fromForm([]));
        self::assertNull(CropRect::fromForm(['dither' => 'none']));
        self::assertNull(CropRect::fromForm(['crop_x' => '', 'crop_y' => '', 'crop_w' => ' ', 'crop_h' => '']));
    }

    public function testFromFormParsesDecimals(): void
    {
        $r = CropRect::fromForm(['crop_x' => '-12.5', 'crop_y' => '187', 'crop_w' => '300.25', 'crop_h' => '225.1875']);
        self::assertNotNull($r);
        self::assertRect([-12.5, 187, 300.25, 225.1875], $r);
        $r = CropRect::fromForm(['crop_x' => '1e2', 'crop_y' => '0', 'crop_w' => '6E2', 'crop_h' => '450.']);
        self::assertNotNull($r);
        self::assertRect([100, 0, 600, 450], $r);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidForms(): iterable
    {
        $ok = ['crop_x' => '0', 'crop_y' => '0', 'crop_w' => '400', 'crop_h' => '300'];
        yield 'nur x' => [['crop_x' => '0']];
        yield 'h fehlt' => [array_diff_key($ok, ['crop_h' => 1])];
        yield 'h leer' => [['crop_h' => ''] + $ok];
        yield 'Komma' => [['crop_w' => '400,5'] + $ok];
        yield 'Text' => [['crop_x' => 'abc'] + $ok];
        yield 'Array' => [['crop_y' => ['1']] + $ok];
        yield 'Breite 0' => [['crop_w' => '0'] + $ok];
        yield 'Höhe negativ' => [['crop_h' => '-300'] + $ok];
        yield 'nan' => [['crop_x' => 'NAN'] + $ok];
        yield 'überlauf' => [['crop_w' => '1e400'] + $ok];
    }

    /** @param array<string, mixed> $post */
    #[DataProvider('invalidForms')]
    public function testFromFormRejectsPartialOrInvalid(array $post): void
    {
        $this->expectException(InvalidCrop::class);
        CropRect::fromForm($post);
    }

    public function testFromRow(): void
    {
        self::assertNull(CropRect::fromRow(['crop_x' => null, 'crop_y' => null, 'crop_w' => null, 'crop_h' => null]));
        self::assertNull(CropRect::fromRow([]));
        $r = CropRect::fromRow(['crop_x' => '1.5', 'crop_y' => '-2', 'crop_w' => 400, 'crop_h' => 300.0]);
        self::assertNotNull($r);
        self::assertRect([1.5, -2, 400, 300], $r);
    }

    public function testCsv(): void
    {
        self::assertSame('100,0,600,450', (new CropRect(100, 0, 600, 450))->csv());
        self::assertSame('-12.5,187.3333,300.25,-0.0001', (new CropRect(-12.5, 187.33333333, 300.25, -0.0001))->csv());
        self::assertSame('0,0,1,1', (new CropRect(-0.0, 0.00001, 1, 1))->csv());
    }
}
