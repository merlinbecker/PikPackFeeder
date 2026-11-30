<?php /** @var array<string, mixed> $frame @var string $key */
$host = $_SERVER['HTTP_HOST'] ?? 'picpack.meconbe.de';
?>
<section class="card">
    <h1>Upload-Schlüssel für „<?= e($frame['name']) ?>"</h1>
    <p class="flash flash-error"><strong>Nur jetzt sichtbar.</strong> Der Schlüssel wird nicht gespeichert und kann später
        nicht erneut angezeigt werden – nur neu erzeugt. Ein vorheriger Upload-Schlüssel ist ab sofort ungültig.</p>
    <div class="row">
        <code id="upload-key" class="key"><?= e($key) ?></code>
        <button type="button" data-copy="upload-key">Kopieren</button>
    </div>
    <h2>Verwendung</h2>
    <p>Der Schlüssel gilt nur für diesen Rahmen und nur für die Push-API (nicht für den Rahmen selbst).
        Bild: PNG (oder JPEG) in genau 400 × 300 Pixeln, höchstens 2 MB, höchstens ein Upload pro Minute.</p>
    <pre>curl -X PUT -H "Authorization: Bearer <?= e($key) ?>" \
     -H "Content-Type: image/png" --data-binary @bild.png \
     "https://<?= e($host) ?>/api/push/v1/frames/<?= e($frame['public_id']) ?>/image?dither=none"</pre>
    <p class="muted">Sichtbar wird das Bild, wenn der Rahmen im Modus „Concierge“ steht – bei seiner nächsten Meldung.</p>
    <p><a class="button" href="/frames/<?= e($frame['public_id']) ?>#concierge">Weiter zum Rahmen</a></p>
</section>
