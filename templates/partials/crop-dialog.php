<?php
/**
 * Ausschnitt-Dialog (Spec 005) – eingebunden von images/index.php (Upload) und images/crop.php.
 *
 * Erwartete Variablen (vom einbindenden Template gesetzt):
 * @var string      $cropFormId     id des Formulars mit den versteckten Feldern crop_x/crop_y/crop_w/crop_h
 * @var string|null $cropFileInput  id des Datei-Felds (Upload-Seite) oder null
 * @var string|null $cropSrc        Bild-URL, die sofort geöffnet wird (Ausschnitt ändern) oder null
 * @var string|null $cropInitial    gespeicherter Ausschnitt "x,y,w,h" (Originalpixel) oder null
 * @var string|null $cropCancelUrl  Ziel bei „Abbrechen" (sonst nur schließen + Datei-Feld leeren)
 * @var string|null $cropDither     vorgewählte Dithering-Art → Auswahl im Dialog (Feld per form=…), null = keine
 * @var bool        $cropConfirm    Pflicht-Häkchen „Änderungen aus dem Editor verwerfen" im Dialog
 * @var string      $cropBusyText   Text der Ladeanzeige
 */
$cropFileInput = $cropFileInput ?? null;
$cropSrc = $cropSrc ?? null;
$cropInitial = $cropInitial ?? null;
$cropCancelUrl = $cropCancelUrl ?? null;
$cropDither = $cropDither ?? null;
$cropConfirm = $cropConfirm ?? false;
$cropBusyText = $cropBusyText ?? 'Wird hochgeladen …';
?>
<link rel="stylesheet" href="/assets/vendor/cropperjs-1.6.2/cropper.min.css">
<link rel="stylesheet" href="<?= asset('/assets/crop.css') ?>">
<script src="/assets/vendor/cropperjs-1.6.2/cropper.min.js" defer></script>
<script src="<?= asset('/assets/crop.js') ?>" defer></script>

<div class="crop-dialog" id="crop-dialog" role="dialog" aria-modal="true" aria-labelledby="crop-title" hidden
     data-form="<?= e($cropFormId) ?>"
     <?php if ($cropFileInput !== null): ?>data-file-input="<?= e($cropFileInput) ?>"<?php endif; ?>
     <?php if ($cropSrc !== null): ?>data-src="<?= e($cropSrc) ?>"<?php endif; ?>
     <?php if ($cropInitial !== null): ?>data-crop="<?= e($cropInitial) ?>"<?php endif; ?>
     <?php if ($cropCancelUrl !== null): ?>data-cancel-url="<?= e($cropCancelUrl) ?>"<?php endif; ?>>

    <div class="crop-head">
        <h2 id="crop-title">Ausschnitt wählen</h2>
        <p class="crop-hint">Zwei Finger oder Mausrad: zoomen · Ziehen: verschieben</p>
    </div>

    <div class="crop-stage" id="crop-stage">
        <img id="crop-image" alt="Gewähltes Bild im 4:3-Rahmen">
    </div>

    <p class="crop-legend"><span class="crop-legend-swatch" aria-hidden="true"></span>
        Dunkle Randstreifen: vom Rahmen verdeckt · Freie Fläche im Rahmen wird weiß</p>
    <p class="crop-error" id="crop-error" role="alert" hidden></p>

    <div class="crop-zoom">
        <label for="crop-zoom">Zoom</label>
        <input type="range" id="crop-zoom" min="0" max="1000" step="1" value="500" aria-label="Zoomstufe">
    </div>

    <div class="crop-tools" role="group" aria-label="Bild im Rahmen ausrichten">
        <button type="button" class="secondary" id="crop-fill" title="Bild füllt den Rahmen, mittig">Füllen</button>
        <button type="button" class="secondary" id="crop-fit" title="Ganzes Bild mittig, Rest weiß">Einpassen</button>
    </div>

    <?php if ($cropDither !== null): ?>
        <div class="crop-options">
            <label>Dithering
                <select name="dither" form="<?= e($cropFormId) ?>">
                    <option value="atkinson" <?= $cropDither === 'atkinson' ? 'selected' : '' ?>>Atkinson</option>
                    <option value="none" <?= $cropDither === 'none' ? 'selected' : '' ?>>kein Dithering</option>
                </select>
            </label>
            <?php if ($cropConfirm): ?>
                <label class="crop-confirm">
                    <input type="checkbox" name="confirm" value="1" form="<?= e($cropFormId) ?>" required>
                    Änderungen aus dem Editor verwerfen
                </label>
                <p class="crop-warn">Dieses Bild wurde im Pixel-Editor bearbeitet. Ein neuer Ausschnitt bereitet es
                    neu auf, die Bearbeitungen gehen verloren.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="crop-actions">
        <button type="button" class="secondary" id="crop-cancel">Abbrechen</button>
        <button type="button" class="crop-apply" id="crop-apply">Übernehmen</button>
    </div>

    <div class="crop-busy" id="crop-busy" role="status" aria-live="polite" hidden>
        <span class="crop-spinner" aria-hidden="true"></span>
        <span><?= e($cropBusyText) ?></span>
    </div>
</div>
