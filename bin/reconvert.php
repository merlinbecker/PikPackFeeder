<?php
declare(strict_types=1);

// Bereitet alle Bilder mit älterer Pipeline-Version neu auf (Einstellungen und Ausschnitt bleiben erhalten).
// Nutzung: php85 bin/reconvert.php [--all] [--include-edited]
// Im Editor bearbeitete Bilder (edited=1) werden nur mit --include-edited neu aufbereitet (Bearbeitung geht verloren).

require dirname(__DIR__) . '/src/bootstrap.php';

use PicPakFeeder\Config;
use PicPakFeeder\Db\Database;
use PicPakFeeder\Db\ImageRepository;
use PicPakFeeder\Image\CropRect;
use PicPakFeeder\Image\ImageConverter;
use PicPakFeeder\Image\ImageStore;

$all = in_array('--all', $argv, true);
$includeEdited = in_array('--include-edited', $argv, true);
$pdo = Database::connect(Config::load());
$repo = new ImageRepository($pdo);
$store = new ImageStore(PPF_ROOT . '/storage');

$stmt = $pdo->prepare('SELECT * FROM images WHERE ? OR pipeline_version < ? ORDER BY id');
$stmt->execute([$all ? 1 : 0, ImageConverter::PIPELINE_VERSION]);
$done = 0;
foreach ($stmt->fetchAll() as $img) {
    if ((int) ($img['edited'] ?? 0) === 1 && !$includeEdited) {
        echo "SKIP {$img['public_id']}  {$img['title']} (bearbeitet – nur mit --include-edited)\n";
        continue;
    }
    try {
        // gespeicherter Ausschnitt, bei Bestandsbildern (crop_* NULL) Standard aus fit_mode
        $r = ImageConverter::convert($store->readOriginal($img['public_id']), CropRect::fromRow($img), $img['dither'], $img['fit_mode']);
        $store->saveFrame($img['public_id'], $r->frame);
        $store->savePreview($img['public_id'], $r->previewPng);
        $repo->updateConversion((int) $img['id'], $img['fit_mode'], $img['dither'], $r->frameSha256, ImageConverter::PIPELINE_VERSION,
            null, null, $r->crop);
        $done++;
        echo "OK   {$img['public_id']}  {$img['title']}\n";
    } catch (\Throwable $e) {
        echo "FEHLER {$img['public_id']}: {$e->getMessage()}\n";
    }
}
echo "$done Bild(er) auf Pipeline-Version " . ImageConverter::PIPELINE_VERSION . " gebracht.\n";
