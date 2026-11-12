// Ausschnitt-Dialog (Spec 005) mit Cropper.js 1.6.2 – ES2017, kein Build, kein Inline-JS (CSP).
// Fester 4:3-Rahmen in der Mitte; das Bild wird darunter gezoomt/verschoben (auch kleiner als der Rahmen).
// Ergebnis: crop_x/crop_y/crop_w/crop_h in Pixeln des (richtig gedrehten) Originals.
(function () {
    'use strict';

    var dialog = document.getElementById('crop-dialog');
    if (!dialog) return;

    var ASPECT = 4 / 3;
    var MIN_CROP_W = 50;          // Contract: w ≥ 50 (≈ 8× Vergrößerung)
    var MAX_CROP_FACTOR = 10;     // Contract: w ≤ 10 · max(W, H · 4/3)
    var MAX_BYTES = 20 * 1024 * 1024;
    var TYPES = ['image/jpeg', 'image/png'];

    var form = document.getElementById(dialog.dataset.form || '');
    var fileInput = dialog.dataset.fileInput ? document.getElementById(dialog.dataset.fileInput) : null;
    var stage = document.getElementById('crop-stage');
    var image = document.getElementById('crop-image');
    var slider = document.getElementById('crop-zoom');
    var btnFill = document.getElementById('crop-fill');
    var btnFit = document.getElementById('crop-fit');
    var btnCancel = document.getElementById('crop-cancel');
    var btnApply = document.getElementById('crop-apply');
    var busy = document.getElementById('crop-busy');
    var errorBox = document.getElementById('crop-error');

    var cropper = null;
    var ready = false;
    var pendingInitial = null;  // gespeicherter Ausschnitt, der nach "ready" wiederhergestellt wird
    var clampTimer = 0;
    var resizeTimer = 0;
    var submitting = false;

    dialog.setAttribute('tabindex', '-1');

    // ---------- Hilfen ----------

    function showError(message) {
        if (!errorBox) { window.alert(message); return; }
        errorBox.textContent = message;
        errorBox.hidden = !message;
    }

    function setButtonsDisabled(disabled) {
        [btnFill, btnFit, btnCancel, btnApply, slider].forEach(function (el) {
            if (el) el.disabled = disabled;
        });
    }

    function fmt(v) {
        var s = (Math.round(v * 100) / 100).toFixed(2);
        return s === '-0.00' ? '0.00' : s;
    }

    function field(name) {
        return form ? form.elements.namedItem(name) : null;
    }

    function setCropFields(values) {
        ['crop_x', 'crop_y', 'crop_w', 'crop_h'].forEach(function (name, i) {
            var el = field(name);
            if (!el) return;
            el.value = values ? values[i] : '';
            // ohne Werte nicht mitsenden (Server: alle fehlen → „Füllen, mittig")
            el.disabled = !values;
        });
    }

    function parseCrop(text) {
        if (!text) return null;
        var parts = String(text).split(',').map(function (p) { return parseFloat(p); });
        if (parts.length !== 4) return null;
        for (var i = 0; i < 4; i++) {
            if (!isFinite(parts[i])) return null;
        }
        if (parts[2] <= 0 || parts[3] <= 0) return null;
        return { x: parts[0], y: parts[1], width: parts[2], height: parts[3] };
    }

    // ---------- Geometrie ----------

    function natural() {
        var cd = cropper.getCanvasData();
        return { w: cd.naturalWidth, h: cd.naturalHeight };
    }

    // Zoomstufe = angezeigte Breite / Originalbreite. Grenzen aus dem Contract (bezogen auf die Rahmenbreite).
    function limits() {
        var cb = cropper.getCropBoxData();
        var n = natural();
        var maxCropW = MAX_CROP_FACTOR * Math.max(n.w, n.h * ASPECT);
        var min = cb.width / maxCropW;
        var max = cb.width / MIN_CROP_W;
        if (max < min) max = min;
        return { min: min, max: max };
    }

    function clampRatio(r) {
        var lim = limits();
        return Math.min(Math.max(r, lim.min), lim.max);
    }

    function currentRatio() {
        var cd = cropper.getCanvasData();
        return cd.width / cd.naturalWidth;
    }

    function cropBoxCenter() {
        var cb = cropper.getCropBoxData();
        return { x: cb.left + cb.width / 2, y: cb.top + cb.height / 2 };
    }

    // Rahmen fest, mittig, so groß wie möglich (4:3) in der Bühne.
    function layoutCropBox() {
        var cont = cropper.getContainerData();
        var margin = cont.width < 500 ? 10 : 24;
        var w = Math.min(cont.width - 2 * margin, (cont.height - 2 * margin) * ASPECT);
        if (w < 40) w = Math.min(cont.width, cont.height * ASPECT);
        var h = w / ASPECT;
        cropper.setCropBoxData({ left: (cont.width - w) / 2, top: (cont.height - h) / 2, width: w, height: h });
    }

    // Füllen (cover) bzw. Einpassen (contain), jeweils mittig im Rahmen.
    function fitCanvas(cover) {
        var cb = cropper.getCropBoxData();
        var n = natural();
        var sx = cb.width / n.w;
        var sy = cb.height / n.h;
        var r = clampRatio(cover ? Math.max(sx, sy) : Math.min(sx, sy));
        var w = n.w * r;
        var h = n.h * r;
        cropper.setCanvasData({ left: cb.left + (cb.width - w) / 2, top: cb.top + (cb.height - h) / 2, width: w, height: h });
        syncSlider();
    }

    // Ausschnitt (Originalpixel) → Bildlage unter dem festen Rahmen.
    function applyCrop(data) {
        var cb = cropper.getCropBoxData();
        var n = natural();
        var r = clampRatio(cb.width / data.width);
        cropper.setCanvasData({ left: cb.left - data.x * r, top: cb.top - data.y * r, width: n.w * r });
        syncSlider();
    }

    // Aktueller Ausschnitt in Originalpixeln (gleich wie getData(), aber ohne Rundung/Rotation).
    function currentCrop() {
        var d = cropper.getData(false);
        return { x: d.x, y: d.y, width: d.width, height: d.height };
    }

    // Mindestens ein Stück des Bildes bleibt im Rahmen (Contract: Rechteck schneidet das Bild).
    function clampPosition() {
        if (!cropper || !ready) return;
        var cb = cropper.getCropBoxData();
        var cd = cropper.getCanvasData();
        var mx = Math.min(24, cd.width / 2, cb.width / 2);
        var my = Math.min(24, cd.height / 2, cb.height / 2);
        var left = cd.left;
        var top = cd.top;
        if (left + cd.width < cb.left + mx) left = cb.left + mx - cd.width;
        if (left > cb.left + cb.width - mx) left = cb.left + cb.width - mx;
        if (top + cd.height < cb.top + my) top = cb.top + my - cd.height;
        if (top > cb.top + cb.height - my) top = cb.top + cb.height - my;
        if (left !== cd.left || top !== cd.top) {
            cropper.setCanvasData({ left: left, top: top });
        }
    }

    function scheduleClamp() {
        window.clearTimeout(clampTimer);
        clampTimer = window.setTimeout(clampPosition, 250);
    }

    // ---------- Zoom-Regler (logarithmisch zwischen den Grenzen) ----------

    function syncSlider() {
        if (!slider || !cropper || !ready) return;
        var lim = limits();
        var span = Math.log(lim.max / lim.min);
        if (!(span > 0)) { slider.value = '500'; return; }
        var v = 1000 * Math.log(currentRatio() / lim.min) / span;
        slider.value = String(Math.round(Math.min(1000, Math.max(0, v))));
    }

    function onSlider() {
        if (!cropper || !ready) return;
        var lim = limits();
        var r = lim.min * Math.pow(lim.max / lim.min, Number(slider.value) / 1000);
        cropper.zoomTo(r, cropBoxCenter());
        scheduleClamp();
    }

    // ---------- Overlay: vom Gehäuse verdeckte Randstreifen ----------

    function addStrips() {
        var box = stage.querySelector('.cropper-crop-box');
        if (!box || box.querySelector('.crop-strip')) return;
        ['left', 'right'].forEach(function (side) {
            var strip = document.createElement('div');
            strip.className = 'crop-strip crop-strip-' + side;
            strip.setAttribute('role', 'img');
            strip.setAttribute('aria-label', side === 'left'
                ? 'Linker Randstreifen: vom Rahmen verdeckt'
                : 'Rechter Randstreifen: vom Rahmen verdeckt');
            var label = document.createElement('span');
            label.textContent = 'vom Rahmen verdeckt';
            label.setAttribute('aria-hidden', 'true');
            strip.appendChild(label);
            box.appendChild(strip);
        });
    }

    // ---------- Cropper-Lebenszyklus ----------

    function onReady() {
        ready = true;
        layoutCropBox();
        addStrips();
        if (pendingInitial) {
            applyCrop(pendingInitial);
            pendingInitial = null;
        } else {
            fitCanvas(true);
        }
        clampPosition();
        syncSlider();
        setButtonsDisabled(false);
    }

    function onZoom(event) {
        if (!ready) return;
        var d = event.detail || {};
        var lim = limits();
        var r = d.ratio;
        var old = d.oldRatio;
        var tooBig = r > lim.max * 1.0001 && r > old;
        var tooSmall = r < lim.min * 0.9999 && r < old;
        if (tooBig || tooSmall) {
            event.preventDefault();
            var target = tooBig ? lim.max : lim.min;
            // bis genau an die Grenze heranzoomen (um die Rahmenmitte), falls noch nicht dort
            if (Math.abs(old - target) / target > 0.001) {
                window.setTimeout(function () {
                    if (cropper && ready) {
                        cropper.zoomTo(target, cropBoxCenter());
                        scheduleClamp();
                    }
                }, 0);
            }
            return;
        }
        scheduleClamp();
    }

    function onCropEvent() {
        syncSlider();
    }

    function destroyCropper() {
        window.clearTimeout(clampTimer);
        if (cropper) {
            cropper.destroy();
            cropper = null;
        }
        ready = false;
    }

    function openDialog(url, initial) {
        showError('');
        if (typeof window.Cropper !== 'function') {
            showError('Die Ausschnitt-Ansicht konnte nicht geladen werden.');
            return;
        }
        destroyCropper();
        pendingInitial = initial || null;
        submitting = false;
        busy.hidden = true;
        dialog.hidden = false;
        document.documentElement.classList.add('crop-open');
        setButtonsDisabled(true);
        btnCancel.disabled = false;
        dialog.focus();

        image.src = url;
        cropper = new window.Cropper(image, {
            aspectRatio: ASPECT,
            viewMode: 0,
            dragMode: 'move',
            autoCropArea: 1,
            cropBoxMovable: false,
            cropBoxResizable: false,
            toggleDragModeOnDblclick: false,
            checkOrientation: false,
            background: true,
            modal: true,
            guides: false,
            center: false,
            highlight: false,
            movable: true,
            zoomable: true,
            zoomOnTouch: true,
            zoomOnWheel: true,
            wheelZoomRatio: 0.1,
            responsive: true,
            restore: true,
            minContainerWidth: 200,
            minContainerHeight: 200
        });
    }

    function closeDialog() {
        destroyCropper();
        image.removeAttribute('src');
        dialog.hidden = true;
        document.documentElement.classList.remove('crop-open');
        showError('');
    }

    function cancel() {
        if (submitting) return;
        if (dialog.dataset.cancelUrl) {
            window.location.href = dialog.dataset.cancelUrl;
            return;
        }
        closeDialog();
        if (fileInput) fileInput.value = '';
        setCropFields(null);
    }

    function apply() {
        if (!cropper || !ready || submitting || !form) return;
        // z. B. Pflicht-Häkchen „Änderungen verwerfen" (liegt per form=… im Dialog)
        if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
            if (typeof form.reportValidity === 'function') form.reportValidity();
            return;
        }
        clampPosition();
        var d = currentCrop();
        if (!(d.width > 0) || !(d.height > 0)) {
            showError('Ungültiger Bildausschnitt.');
            return;
        }
        setCropFields([fmt(d.x), fmt(d.y), fmt(d.width), fmt(d.height)]);
        submitting = true;
        setButtonsDisabled(true);
        busy.hidden = false;
        form.submit();
    }

    // ---------- Ereignisse ----------

    image.addEventListener('ready', onReady);
    image.addEventListener('zoom', onZoom);
    image.addEventListener('crop', onCropEvent);
    image.addEventListener('cropend', scheduleClamp);
    image.addEventListener('error', function () {
        if (!image.getAttribute('src')) return;
        showError('Das Bild kann nicht angezeigt werden (nur JPEG oder PNG).');
    });

    btnFill.addEventListener('click', function () { if (cropper && ready) fitCanvas(true); });
    btnFit.addEventListener('click', function () { if (cropper && ready) fitCanvas(false); });
    btnCancel.addEventListener('click', cancel);
    btnApply.addEventListener('click', apply);
    if (slider) slider.addEventListener('input', onSlider);

    document.addEventListener('keydown', function (event) {
        if (!dialog.hidden && event.key === 'Escape') {
            event.preventDefault();
            cancel();
        }
    });

    // Nach Größenänderung (Drehen des Handys) Rahmen neu mittig setzen, Ausschnitt beibehalten.
    window.addEventListener('resize', function () {
        if (!cropper || !ready) return;
        window.clearTimeout(resizeTimer);
        resizeTimer = window.setTimeout(function () {
            if (!cropper || !ready) return;
            var data = currentCrop();
            layoutCropBox();
            applyCrop(data);
            clampPosition();
        }, 300);
    });

    // Zurück-Navigation aus dem Cache: Ladeanzeige weg.
    window.addEventListener('pageshow', function (event) {
        if (event.persisted && submitting) {
            submitting = false;
            busy.hidden = true;
            setButtonsDisabled(false);
            if (fileInput) {
                // Upload-Seite: alten Ausschnitt nicht versehentlich erneut senden
                closeDialog();
                fileInput.value = '';
                setCropFields(null);
            }
        }
    });

    function openFile(file) {
        if (TYPES.indexOf(file.type) === -1) {
            window.alert('Bitte ein JPEG- oder PNG-Bild wählen.');
            fileInput.value = '';
            return;
        }
        if (file.size > MAX_BYTES) {
            window.alert('Die Datei ist zu groß (maximal 20 MB).');
            fileInput.value = '';
            return;
        }
        setCropFields(null);
        // Die Datei nur EINMAL lesen: Android-Chrome (Galerie/Google Fotos) entzieht die Leseberechtigung
        // oft nach dem ersten Zugriff → beim Absenden "Zugriff auf die Datei nicht möglich".
        // Daher eine Kopie im Speicher ins Dateifeld legen; der Upload sendet dann diese Kopie.
        var reader = new FileReader();
        reader.onload = function () {
            var buf = reader.result;
            var copy = new Blob([buf], { type: file.type });
            try {
                var dt = new DataTransfer();
                dt.items.add(new File([buf], file.name || 'bild', { type: file.type, lastModified: file.lastModified || Date.now() }));
                fileInput.files = dt.files;   // löst kein change-Ereignis aus
            } catch (e) {
                // alte Browser ohne DataTransfer-Konstruktor: Original-Datei bleibt im Feld
            }
            // CSP erlaubt img-src 'self' data: – daher data:-URL statt Objekt-URL (aus der Kopie).
            var urlReader = new FileReader();
            urlReader.onload = function () { openDialog(String(urlReader.result), null); };
            urlReader.onerror = function () {
                window.alert('Die Datei konnte nicht gelesen werden.');
                fileInput.value = '';
            };
            urlReader.readAsDataURL(copy);
        };
        reader.onerror = function () {
            window.alert('Die Datei konnte nicht gelesen werden.');
            fileInput.value = '';
        };
        reader.readAsArrayBuffer(file);
    }

    if (fileInput) {
        fileInput.addEventListener('change', function () {
            var file = fileInput.files && fileInput.files[0];
            if (file) openFile(file);
        });
    }

    if (form && fileInput) {
        // „Hochladen" ohne gewählten Ausschnitt → erst den Dialog zeigen.
        form.addEventListener('submit', function (event) {
            var file = fileInput.files && fileInput.files[0];
            var w = field('crop_w');
            if (file && w && (w.disabled || !w.value)) {
                event.preventDefault();
                openFile(file);
            }
        });
    }

    // „Ausschnitt ändern": sofort mit dem Original öffnen und gespeicherten Ausschnitt wiederherstellen.
    if (dialog.dataset.src) {
        openDialog(dialog.dataset.src, parseCrop(dialog.dataset.crop));
    }
})();
