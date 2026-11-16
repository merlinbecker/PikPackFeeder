<?php /** @var array<string, mixed> $image @var string $csrf */
$id = e($image['public_id']);
$edited = !empty($image['edited']);
?>
<link rel="stylesheet" href="<?= asset('/assets/editor.css') ?>">
<script src="<?= asset('/assets/editor.js') ?>" defer></script>

<div class="editor" id="editor"
     data-tiles-url="/images/<?= $id ?>/tiles.json"
     data-save-url="/images/<?= $id ?>/tiles"
     data-pool-url="/pool.json"
     data-pool-add-url="/pool"
     data-pool-delete-base="/pool/"
     data-csrf="<?= e($csrf) ?>">

    <div class="ed-head">
        <a class="ed-back" href="/images" aria-label="Zurück zu den Bildern" title="Zurück zu den Bildern">←</a>
        <h1 class="ed-title"><?= e($image['title']) ?></h1>
        <span class="ed-badge" id="ed-edited" <?= $edited ? '' : 'hidden' ?>>bearbeitet</span>
        <span class="ed-dirty" id="ed-dirty" hidden>● ungespeichert</span>
    </div>

    <div class="ed-toolbar">
        <button type="button" class="ed-icon" id="ed-undo" aria-label="Rückgängig" title="Rückgängig" disabled>↶</button>
        <button type="button" class="ed-icon" id="ed-redo" aria-label="Wiederholen" title="Wiederholen" disabled>↷</button>
        <div class="ed-modes" role="group" aria-label="Modus">
            <button type="button" class="ed-toggle" data-mode="normal" aria-pressed="true">Kacheln</button>
            <button type="button" class="ed-toggle" data-mode="zoom" aria-pressed="false">Zoom</button>
        </div>
        <button type="button" class="ed-save" id="ed-save" disabled>Speichern</button>
        <button type="button" class="secondary ed-savecopy" id="ed-savecopy" disabled
                title="Aktuellen Stand als neues Bild speichern – dieses Bild bleibt unverändert">Als Kopie speichern</button>
    </div>

    <p class="muted ed-status" id="ed-status" role="status">Lade Kacheln …</p>

    <section class="ed-normal" id="ed-normal" hidden>
        <div class="ed-scalebar">
            <div class="ed-scales" role="group" aria-label="Anzeigegröße">
                <button type="button" class="ed-toggle" data-scale="1" aria-pressed="true">1×</button>
                <button type="button" class="ed-toggle" data-scale="2" aria-pressed="false">2×</button>
                <button type="button" class="ed-toggle" data-scale="3" aria-pressed="false">3×</button>
            </div>
            <button type="button" class="ed-toggle ed-stamp" id="ed-stamp" aria-pressed="false" disabled
                    title="Stempel: jedes Antippen setzt sofort die gewählte Kachel">Stempeln</button>
        </div>
        <div class="ed-view">
            <div class="ed-scroll" id="ed-scroll">
                <canvas id="ed-canvas" aria-label="Bild mit Kachelraster – Zelle antippen, um sie auszuwählen"></canvas>
            </div>
        </div>
        <div class="ed-actions" id="ed-actions" hidden>
            <button type="button" id="ed-place" disabled>Kachel hier setzen</button>
            <button type="button" class="secondary" id="ed-zoomhere">Hier zoomen</button>
            <button type="button" class="secondary" id="ed-pick">Diese Kachel übernehmen</button>
        </div>
        <p class="muted ed-info" id="ed-info"></p>
    </section>

    <section class="ed-zoom" id="ed-zoom" hidden>
        <div class="ed-zoomwrap" id="ed-zoomwrap">
            <canvas class="ed-zoomcanvas" id="ed-zoomcanvas" aria-label="Vergrößerter Ausschnitt 10×10 Pixel – Pixel antippen zum Setzen oder Entfernen"></canvas>
        </div>
        <div class="ed-colors" role="group" aria-label="Farbe">
            <button type="button" class="ed-color ed-c0" data-color="0" aria-pressed="true">Schwarz</button>
            <button type="button" class="ed-color ed-c1" data-color="1" aria-pressed="false">Weiß</button>
            <button type="button" class="ed-color ed-c2" data-color="2" aria-pressed="false">Gelb</button>
            <button type="button" class="ed-color ed-c3" data-color="3" aria-pressed="false">Rot</button>
        </div>
        <div class="ed-zoomnav">
            <div class="ed-overviewbox">
                <div class="ed-navtabs" role="group" aria-label="Orientierung">
                    <button type="button" class="ed-toggle" data-nav="image" aria-pressed="false">Bild</button>
                    <button type="button" class="ed-toggle" data-nav="tile" aria-pressed="true">Kachel</button>
                </div>
                <div class="ed-navpair">
                    <figure class="ed-navfig ed-nav-image">
                        <canvas class="ed-overview" id="ed-overview" aria-label="Übersicht – antippen, um das Fenster dorthin zu verschieben"></canvas>
                        <figcaption class="muted">Bild</figcaption>
                    </figure>
                    <figure class="ed-navfig ed-nav-tile">
                        <canvas class="ed-tileview" id="ed-tileview" aria-label="Aktuelle Kachel mit Zoom-Fenster – antippen, um das Fenster in der Kachel zu verschieben"></canvas>
                        <figcaption class="muted">Kachel</figcaption>
                    </figure>
                </div>
                <p class="muted ed-zoompos" id="ed-zoompos"></p>
            </div>
            <div class="ed-pad" role="group" aria-label="Fenster verschieben">
                <button type="button" class="ed-up" data-move="up" aria-label="Fenster nach oben" title="nach oben">▲</button>
                <button type="button" class="ed-left" data-move="left" aria-label="Fenster nach links" title="nach links">◀</button>
                <button type="button" class="ed-right" data-move="right" aria-label="Fenster nach rechts" title="nach rechts">▶</button>
                <button type="button" class="ed-down" data-move="down" aria-label="Fenster nach unten" title="nach unten">▼</button>
            </div>
        </div>
    </section>

    <section class="card ed-tiles" id="ed-tiles" hidden>
        <h2>Kacheln <span class="muted" id="ed-tilecount"></span></h2>
        <p class="muted">Kachel wählen, dann Zellen im Bild antippen. Ohne gewählte Kachel übernimmt ein Tipp
            auf eine Zelle deren Kachel.</p>
        <div class="ed-list" id="ed-listwrap">
            <canvas id="ed-tilelist" aria-label="Kachelliste: Nummer und Häufigkeit, antippen zum Auswählen"></canvas>
        </div>
        <div class="ed-pager" id="ed-pager" hidden>
            <button type="button" class="secondary ed-icon" id="ed-prev" aria-label="Vorherige Seite">◀</button>
            <span class="muted" id="ed-page"></span>
            <button type="button" class="secondary ed-icon" id="ed-next" aria-label="Nächste Seite">▶</button>
        </div>
        <div class="ed-actions">
            <button type="button" class="secondary" id="ed-topool" disabled>In Pool legen</button>
            <button type="button" class="secondary" id="ed-unbrush" disabled>Auswahl aufheben</button>
        </div>
    </section>

    <section class="card ed-pool" id="ed-pool" hidden>
        <h2>Pool <span class="muted" id="ed-poolcount"></span></h2>
        <p class="muted">Gemeinsame Kacheln für alle Bilder (max. 16). Antippen wählt sie zum Einsetzen.</p>
        <div class="ed-pool-grid" id="ed-poollist"></div>
        <p class="muted" id="ed-poolempty" hidden>Der Pool ist leer.</p>
    </section>

    <div class="ed-toast" id="ed-toast" role="status" aria-live="polite" hidden></div>
</div>
