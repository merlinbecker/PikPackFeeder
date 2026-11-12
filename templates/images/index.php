<?php /** @var list<array<string, mixed>> $images @var string $csrf */ ?>
<h1>Bilder</h1>

<form method="post" action="/images/new" class="row">
    <?= csrf_field($csrf) ?>
    <button type="submit" class="secondary">Neues leeres Bild</button>
    <span class="muted">weißes Bild direkt im Pixel-Editor gestalten</span>
</form>

<section class="card">
    <h2>Bild hochladen</h2>
    <form method="post" action="/images" enctype="multipart/form-data" id="upload-form">
        <?= csrf_field($csrf) ?>
        <input type="hidden" name="crop_x" value="" disabled>
        <input type="hidden" name="crop_y" value="" disabled>
        <input type="hidden" name="crop_w" value="" disabled>
        <input type="hidden" name="crop_h" value="" disabled>
        <div class="row">
            <input type="file" name="image" id="upload-file" accept="image/jpeg,image/png" required>
            <label>Dithering
                <select name="dither">
                    <option value="atkinson">Atkinson</option>
                    <option value="none">keins</option>
                </select>
            </label>
            <button type="submit">Hochladen</button>
        </div>
        <p class="muted">JPEG oder PNG, maximal 20 MB. Nach der Auswahl legst du den Ausschnitt im 4:3-Rahmen fest
            (zoomen, verschieben, einpassen – freie Fläche wird weiß). Danach wird das Bild auf 400×300 Pixel und die
            vier Farben des Rahmens (Schwarz, Weiß, Rot, Gelb) umgerechnet.</p>
    </form>
</section>
<?php
$cropFormId = 'upload-form';
$cropFileInput = 'upload-file';
$cropBusyText = 'Wird hochgeladen …';
require __DIR__ . '/../partials/crop-dialog.php';
?>

<?php if ($images === []): ?>
    <p class="muted">Noch keine Bilder.</p>
<?php endif; ?>

<div class="grid">
<?php foreach ($images as $img): $id = e($img['public_id']); $edited = (int) ($img['edited'] ?? 0) === 1; ?>
    <article class="card image" id="img-<?= $id ?>">
        <img class="pixel preview" src="/images/<?= $id ?>/preview.png" alt="<?= e($img['title']) ?>" width="400" height="300">
        <h2 class="image-title"><?= e($img['title']) ?><?php if ($edited): ?> <span class="badge badge-edited">bearbeitet</span><?php endif; ?></h2>
        <p class="muted"><?= e($img['original_width']) ?>×<?= e($img['original_height']) ?> px</p>
        <p class="row"><a class="button" href="/images/<?= $id ?>/edit">Bearbeiten</a>
            <a class="button secondary" href="/images/<?= $id ?>/crop">Ausschnitt ändern</a></p>
        <form method="post" action="/images/<?= $id ?>/settings" class="row">
            <?= csrf_field($csrf) ?>
            <select name="dither">
                <option value="atkinson" <?= $img['dither'] === 'atkinson' ? 'selected' : '' ?>>Atkinson</option>
                <option value="none" <?= $img['dither'] === 'none' ? 'selected' : '' ?>>kein Dithering</option>
            </select>
            <?php if ($edited): ?>
                <label class="confirm"><input type="checkbox" name="confirm" value="1"> Änderungen aus dem Editor verwerfen</label>
            <?php endif; ?>
            <button type="submit" class="secondary">Neu aufbereiten</button>
        </form>
        <form method="post" action="/images/<?= $id ?>/rename" class="row rename">
            <?= csrf_field($csrf) ?>
            <input type="text" name="title" value="<?= e($img['title']) ?>" maxlength="128" required
                   aria-label="Name des Bildes">
            <button type="submit" class="secondary">Umbenennen</button>
        </form>
        <form method="post" action="/images/<?= $id ?>/duplicate" class="row">
            <?= csrf_field($csrf) ?>
            <button type="submit" class="secondary">Duplizieren</button>
            <span class="muted">eigene Kopie mit Ausschnitt und Bearbeitung</span>
        </form>
        <form method="post" action="/images/<?= $id ?>/delete" data-confirm="Bild löschen? Es wird aus allen Playlists entfernt.">
            <?= csrf_field($csrf) ?>
            <button type="submit" class="danger">Löschen</button>
        </form>
    </article>
<?php endforeach; ?>
</div>
