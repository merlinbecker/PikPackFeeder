<?php
declare(strict_types=1);

// Spec 008: Erzeugt einen Upload-Schlüssel (ppu_…) für die Push-API eines Rahmens; ein vorheriger wird ungültig.
// Nutzung: php85 bin/create-upload-key.php <frame_public_id>
// Der Klartext erscheint nur hier auf der Konsole (gespeichert wird nur der SHA-256).

require dirname(__DIR__) . '/src/bootstrap.php';

use PicPakFeeder\Auth\UploadKey;
use PicPakFeeder\Config;
use PicPakFeeder\Db\Database;
use PicPakFeeder\Db\UploadKeyRepository;
use PicPakFeeder\Util\RandomId;

$frameId = trim($argv[1] ?? '');
if (!RandomId::isValid($frameId)) {
    fwrite(STDERR, "Nutzung: php85 bin/create-upload-key.php <frame_public_id>  (22 Zeichen, steht in der URL der Rahmenseite)\n");
    exit(1);
}

$pdo = Database::connect(Config::load());
$stmt = $pdo->prepare('SELECT id, name FROM frames WHERE public_id = ?');
$stmt->execute([$frameId]);
$frame = $stmt->fetch();
if ($frame === false) {
    fwrite(STDERR, "Rahmen nicht gefunden.\n");
    exit(1);
}

$key = UploadKey::generate();
(new UploadKeyRepository($pdo))->create((int) $frame['id'], $key['hash'], $key['hint'], new DateTimeImmutable('now', new DateTimeZone('UTC')));
fwrite(STDERR, "Upload-Schlüssel für „{$frame['name']}“ (nur jetzt sichtbar, ein vorheriger ist ungültig):\n");
echo $key['key'], "\n";
