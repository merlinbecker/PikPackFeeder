<?php /** @var list<array<string, mixed>> $images @var string $csrf */ ?>
<h1>Bilder</h1>

<form method="post" action="/images/new" class="row">
    <?= csrf_field($csrf) ?>
    <button type="submit" class="secondary">Neues leeres Bild</button>
    <span class="muted">weißes Bild direkt im Pixel-Editor gestalten</span>
</form>

<section class="card">
    <h2>Bild hochladen</h2>
    <form method="post" action="/images" enctype="multipart/form-data">
        <?= csrf_field($csrf) ?>
        <div class="row">
            <input type="file" name="image" accept="image/jpeg,image/png" required>
            <label>Format
                <select name="fit_mode">
                    <option value="crop">zuschneiden (füllt den Rahmen)</option>
                    <option value="contain">einpassen (weißer Rand)</option>
                </select>
            </label>
            <label>Dithering
                <select name="dither">
                    <option value="atkinson">Atkinson</option>
                    <option value="none">keins</option>
                </select>
            </label>
            <button type="submit">Hochladen</button>
        </div>
        <p class="muted">JPEG oder PNG, maximal 20 MB. Das Bild wird auf 400×300 Pixel und die vier Farben des
            Rahmens (Schwarz, Weiß, Rot, Gelb) umgerechnet.</p>
    </form>
</section>

<?php if ($images === []): ?>
    <p class="muted">Noch keine Bilder.</p>
<?php endif; ?>

<div class="grid">
<?php foreach ($images as $img): $id = e($img['public_id']); $edited = (int) ($img['edited'] ?? 0) === 1; ?>
    <article class="card image" id="img-<?= $id ?>">
        <img class="pixel preview" src="/images/<?= $id ?>/preview.png" alt="<?= e($img['title']) ?>" width="400" height="300">
        <h2><?= e($img['title']) ?><?php if ($edited): ?> <span class="badge badge-edited">bearbeitet</span><?php endif; ?></h2>
        <p class="muted"><?= e($img['original_width']) ?>×<?= e($img['original_height']) ?> px</p>
        <p><a class="button" href="/images/<?= $id ?>/edit">Bearbeiten</a></p>
        <form method="post" action="/images/<?= $id ?>/settings" class="row">
            <?= csrf_field($csrf) ?>
            <select name="fit_mode">
                <option value="crop" <?= $img['fit_mode'] === 'crop' ? 'selected' : '' ?>>zuschneiden</option>
                <option value="contain" <?= $img['fit_mode'] === 'contain' ? 'selected' : '' ?>>einpassen</option>
            </select>
            <select name="dither">
                <option value="atkinson" <?= $img['dither'] === 'atkinson' ? 'selected' : '' ?>>Atkinson</option>
                <option value="none" <?= $img['dither'] === 'none' ? 'selected' : '' ?>>kein Dithering</option>
            </select>
            <?php if ($edited): ?>
                <label class="confirm"><input type="checkbox" name="confirm" value="1"> Änderungen aus dem Editor verwerfen</label>
            <?php endif; ?>
            <button type="submit" class="secondary">Neu aufbereiten</button>
        </form>
        <form method="post" action="/images/<?= $id ?>/delete" data-confirm="Bild löschen? Es wird aus allen Playlists entfernt.">
            <?= csrf_field($csrf) ?>
            <button type="submit" class="danger">Löschen</button>
        </form>
    </article>
<?php endforeach; ?>
</div>
