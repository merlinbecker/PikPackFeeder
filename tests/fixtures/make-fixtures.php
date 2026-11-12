<?php
declare(strict_types=1);

/*
 * Erzeugt reproduzierbar die Test-Fixtures für die Bildpipeline (tasks.md T040).
 * Läuft auf dem Server (GD nötig):  php85 tests/fixtures/make-fixtures.php
 * Die erzeugten Dateien werden ins Repo übernommen; die Tests erzeugen sie NICHT neu
 * (JPEG/PNG-Bytes können je nach GD-/libjpeg-Version abweichen).
 *
 * Erzeugt in tests/fixtures/:
 *   gradient.rgb       400×300 RGB-Rohdaten (360 000 Byte), Farbverlauf + Graukeil
 *   landscape.jpg      800×450 (16:9): blau, linke/rechte 100 px grün
 *   portrait.jpg       300×600 (1:2): blau, obere/untere 187 px rot
 *   transparent.png    100×100: linke Hälfte voll transparent (Farbe schwarz), rechte Hälfte rot deckend
 *   tiny.png           50×50: Quadranten rot | gelb / schwarz | weiß
 *   corners.png        400×300: weiß, Eckmarkierungen 20×20 (oben links rot, oben rechts gelb,
 *                      unten links schwarz, unten rechts rot mit schwarzem Kern), Farbbalken mit allen 4 Farben
 *   exif-rotate-6.jpg  200×100 gespeichert (links rot, rechts blau) + EXIF Orientation=6
 *                      → korrekt gedreht 100×200, oben rot, unten blau
 *   huge-header.png    nur PNG-Signatur + IHDR 10000×5000 + IEND (keine Bilddaten)
 */

$dir = __DIR__;

function save(string $path, string $bytes): void
{
    file_put_contents($path, $bytes);
    printf("%-20s %8d Byte  sha256 %s\n", basename($path), strlen($bytes), hash('sha256', $bytes));
}

function gdBytes(\GdImage $img, string $type): string
{
    ob_start();
    if ($type === 'jpeg') {
        imagejpeg($img, null, 92);
    } else {
        imagepng($img, null, 9);
    }
    return (string) ob_get_clean();
}

function fill(\GdImage $img, int $x1, int $y1, int $x2, int $y2, int $r, int $g, int $b): void
{
    imagefilledrectangle($img, $x1, $y1, $x2, $y2, imagecolorallocate($img, $r, $g, $b));
}

// --- gradient.rgb: reine Ganzzahl-Arithmetik, unabhängig von GD ---
$rgb = '';
for ($y = 0; $y < 300; $y++) {
    for ($x = 0; $x < 400; $x++) {
        if ($y < 240) {
            // Farbverlauf: Rot über x, Grün über y, Blau diagonal gegenläufig
            $r = intdiv($x * 255, 399);
            $g = intdiv($y * 255, 239);
            $b = 255 - intdiv(($x + $y) * 255, 399 + 239);
        } else {
            // Graukeil über x (untere 60 Zeilen)
            $r = $g = $b = intdiv($x * 255, 399);
        }
        $rgb .= chr($r) . chr($g) . chr($b);
    }
}
save("$dir/gradient.rgb", $rgb);

// --- landscape.jpg ---
$img = imagecreatetruecolor(800, 450);
fill($img, 0, 0, 799, 449, 0, 0, 255);
fill($img, 0, 0, 99, 449, 0, 255, 0);
fill($img, 700, 0, 799, 449, 0, 255, 0);
save("$dir/landscape.jpg", gdBytes($img, 'jpeg'));

// --- portrait.jpg ---
$img = imagecreatetruecolor(300, 600);
fill($img, 0, 0, 299, 599, 0, 0, 255);
fill($img, 0, 0, 299, 186, 255, 0, 0);
fill($img, 0, 413, 299, 599, 255, 0, 0);
save("$dir/portrait.jpg", gdBytes($img, 'jpeg'));

// --- transparent.png ---
$img = imagecreatetruecolor(100, 100);
imagealphablending($img, false);
imagesavealpha($img, true);
imagefilledrectangle($img, 0, 0, 49, 99, imagecolorallocatealpha($img, 0, 0, 0, 127));
imagefilledrectangle($img, 50, 0, 99, 99, imagecolorallocatealpha($img, 255, 0, 0, 0));
save("$dir/transparent.png", gdBytes($img, 'png'));

// --- tiny.png ---
$img = imagecreatetruecolor(50, 50);
fill($img, 0, 0, 24, 24, 255, 0, 0);
fill($img, 25, 0, 49, 24, 255, 255, 0);
fill($img, 0, 25, 24, 49, 0, 0, 0);
fill($img, 25, 25, 49, 49, 255, 255, 255);
save("$dir/tiny.png", gdBytes($img, 'png'));

// --- corners.png ---
$img = imagecreatetruecolor(400, 300);
fill($img, 0, 0, 399, 299, 255, 255, 255);
fill($img, 0, 0, 19, 19, 255, 0, 0);          // oben links: rot
fill($img, 380, 0, 399, 19, 255, 255, 0);     // oben rechts: gelb
fill($img, 0, 280, 19, 299, 0, 0, 0);         // unten links: schwarz
fill($img, 380, 280, 399, 299, 255, 0, 0);    // unten rechts: rot …
fill($img, 385, 285, 394, 294, 0, 0, 0);      // … mit schwarzem Kern
fill($img, 100, 120, 149, 179, 0, 0, 0);      // Farbbalken mit allen 4 Farben
fill($img, 150, 120, 199, 179, 255, 255, 255);
fill($img, 200, 120, 249, 179, 255, 255, 0);
fill($img, 250, 120, 299, 179, 255, 0, 0);
imagerectangle($img, 99, 119, 300, 180, imagecolorallocate($img, 0, 0, 0));
fill($img, 195, 30, 204, 39, 0, 0, 0);        // Markierung „oben Mitte" (Spiegelung erkennbar)
save("$dir/corners.png", gdBytes($img, 'png'));

// --- exif-rotate-6.jpg: APP1-Segment mit Orientation=6 von Hand einfügen ---
$img = imagecreatetruecolor(200, 100);
fill($img, 0, 0, 99, 99, 255, 0, 0);
fill($img, 100, 0, 199, 99, 0, 0, 255);
$jpeg = gdBytes($img, 'jpeg');
// TIFF (Little Endian): Header, IFD0 mit 1 Eintrag (0x0112 Orientation, SHORT, 1, Wert 6), nächstes IFD = 0
$tiff = "II" . pack('v', 42) . pack('V', 8)
    . pack('v', 1)
    . pack('v', 0x0112) . pack('v', 3) . pack('V', 1) . pack('v', 6) . pack('v', 0)
    . pack('V', 0);
$payload = "Exif\0\0" . $tiff;
$app1 = "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;
if (substr($jpeg, 0, 2) !== "\xFF\xD8") {
    throw new RuntimeException('JPEG ohne SOI');
}
save("$dir/exif-rotate-6.jpg", "\xFF\xD8" . $app1 . substr($jpeg, 2));

// --- huge-header.png: nur Header, behauptet 10000×5000 = 50 MP ---
$chunk = static function (string $type, string $data): string {
    return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
};
$ihdr = pack('N', 10000) . pack('N', 5000) . chr(8) . chr(2) . chr(0) . chr(0) . chr(0);
save("$dir/huge-header.png", "\x89PNG\r\n\x1a\n" . $chunk('IHDR', $ihdr) . $chunk('IEND', ''));
