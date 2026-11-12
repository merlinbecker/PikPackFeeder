<?php
/**
 * „Ausschnitt ändern" (Spec 005, US4).
 * @var array<string, mixed> $image  Zeile mit public_id, title, edited, dither
 * @var object $crop                 wirksamer Ausschnitt mit public float x, y, w, h (Originalpixel)
 * @var string $csrf
 */
$id = e($image['public_id']);
$edited = !empty($image['edited']);
$num = static fn (float $v): string => rtrim(rtrim(sprintf('%.4F', $v), '0'), '.');
?>
<h1>Ausschnitt ändern</h1>
<p class="muted"><?= e($image['title']) ?></p>

<form method="post" action="/images/<?= $id ?>/crop" id="crop-form" class="card">
    <?= csrf_field($csrf) ?>
    <input type="hidden" name="crop_x" value="" disabled>
    <input type="hidden" name="crop_y" value="" disabled>
    <input type="hidden" name="crop_w" value="" disabled>
    <input type="hidden" name="crop_h" value="" disabled>
    <noscript><p>Für die Ausschnitt-Ansicht wird JavaScript benötigt.</p></noscript>
    <p><a href="/images#img-<?= $id ?>">Zurück zu den Bildern</a></p>
</form>

<?php
$cropFormId = 'crop-form';
$cropFileInput = null;
$cropSrc = '/images/' . $image['public_id'] . '/original';
$cropInitial = method_exists($crop, 'csv') ? $crop->csv() : ($num((float) $crop->x) . ',' . $num((float) $crop->y) . ',' . $num((float) $crop->w) . ',' . $num((float) $crop->h));
$cropCancelUrl = '/images#img-' . $image['public_id'];
$cropDither = (string) ($image['dither'] ?? 'atkinson');
$cropConfirm = $edited;
$cropBusyText = 'Wird neu aufbereitet …';
require __DIR__ . '/../partials/crop-dialog.php';
