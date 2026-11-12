<?php /** @var array<string, mixed> $frame @var string $key */ ?>
<section class="card">
    <h1>API-Key für „<?= e($frame['name']) ?>"</h1>
    <p class="flash flash-error"><strong>Nur jetzt sichtbar.</strong> Der Key wird nicht gespeichert und kann später
        nicht erneut angezeigt werden – nur neu erzeugt.</p>
    <div class="row">
        <code id="device-key" class="key"><?= e($key) ?></code>
        <button type="button" data-copy="device-key">Kopieren</button>
    </div>
    <h2>Auf den Rahmen übertragen</h2>
    <p>Über die USB-Konsole des Rahmens (open-picpak-Firmware) Server-Adresse und Key setzen:</p>
    <pre>url  https://<?= e($_SERVER['HTTP_HOST'] ?? 'picpack.meconbe.de') ?>/api/device/v1/frame
key  <?= e($key) ?></pre>
    <p class="muted">Die genauen Konsolenbefehle stehen in <code>docs/firmware-requirements.md</code>.</p>
    <p><a class="button" href="/frames/<?= e($frame['public_id']) ?>">Weiter zum Rahmen</a></p>
</section>
