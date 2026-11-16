// Kachel-Pixel-Editor (Spec 002). Vanilla JS, kein Build, kein Inline-JS (CSP script-src 'self').
// Datenformat siehe specs/002-pixel-editor/contracts/editor-api.md.
(function () {
    'use strict';

    const root = document.getElementById('editor');
    if (!root) return;

    // ---------------------------------------------------------------- Konstanten
    const TILE = 20;              // Kachel 20×20 px
    const TILE_PX = TILE * TILE;  // 400 Codes je Kachel
    const TILE_BYTES = 100;       // 2 bpp
    const COLS = 20;
    const ROWS = 15;
    const CELLS = COLS * ROWS;    // 300
    const W = 400;
    const H = 300;
    const WIN = 10;               // Zoom-Fenster 10×10
    const STEP = 5;
    const MAX_WX = W - WIN;       // 390
    const MAX_WY = H - WIN;       // 290
    const BEZEL = 10;             // verdeckte Randstreifen x 0–9 und 390–399
    const HISTORY_MAX = 100;
    const MAX_TILES = 300;
    const LIST_COLS = 6;
    const PAGE_SIZE = 60;
    const TAP_SLOP = 8;           // px Bewegung, ab der kein Tippen mehr vorliegt
    const POOL_MAX = 16;
    const WHITE = 1;

    // Panel-Vorschaufarben (src/Image/Palette.php PANEL_RGB)
    const PANEL_RGB = [[0x12, 0x14, 0x12], [0xCD, 0xCE, 0xC6], [0xCA, 0xAE, 0x3E], [0xA4, 0x3F, 0x37]];
    const PANEL_HEX = ['#121412', '#CDCEC6', '#CAAE3E', '#A43F37'];
    const COLOR_NAMES = ['Schwarz', 'Weiß', 'Gelb', 'Rot'];
    const HL_CELL = '#00a8ff';        // Markierung Zelle (keine Panel-Farbe)
    const HL_WINDOW = '#ff00d4';      // Zoom-Fenster
    const HL_TILEEDGE = '#00a8ff';    // Kachelgrenzen im Zoom
    const CTX = 5;                    // Kachelansicht: Rand der Nachbarkacheln in px
    const TV = TILE + 2 * CTX;        // Kachelansicht zeigt 30×30 Bildpixel

    const cfg = {
        tilesUrl: root.dataset.tilesUrl,
        saveUrl: root.dataset.saveUrl,
        poolUrl: root.dataset.poolUrl,
        poolAddUrl: root.dataset.poolAddUrl,
        poolDeleteBase: root.dataset.poolDeleteBase,
        csrf: root.dataset.csrf || '',
    };

    // ---------------------------------------------------------------- DOM
    const $ = (id) => document.getElementById(id);
    const el = {
        status: $('ed-status'),
        dirty: $('ed-dirty'),
        edited: $('ed-edited'),
        undo: $('ed-undo'),
        redo: $('ed-redo'),
        save: $('ed-save'),
        saveCopy: $('ed-savecopy'),
        normal: $('ed-normal'),
        zoom: $('ed-zoom'),
        tilesSec: $('ed-tiles'),
        poolSec: $('ed-pool'),
        scroll: $('ed-scroll'),
        canvas: $('ed-canvas'),
        info: $('ed-info'),
        zoomHere: $('ed-zoomhere'),
        stamp: $('ed-stamp'),
        actions: $('ed-actions'),
        place: $('ed-place'),
        pick: $('ed-pick'),
        zoomWrap: $('ed-zoomwrap'),
        zoomCanvas: $('ed-zoomcanvas'),
        overview: $('ed-overview'),
        tileView: $('ed-tileview'),
        navButtons: Array.from(root.querySelectorAll('[data-nav]')),
        zoomPos: $('ed-zoompos'),
        listWrap: $('ed-listwrap'),
        list: $('ed-tilelist'),
        tileCount: $('ed-tilecount'),
        pager: $('ed-pager'),
        prev: $('ed-prev'),
        next: $('ed-next'),
        page: $('ed-page'),
        toPool: $('ed-topool'),
        unbrush: $('ed-unbrush'),
        poolList: $('ed-poollist'),
        poolCount: $('ed-poolcount'),
        poolEmpty: $('ed-poolempty'),
        toast: $('ed-toast'),
        modeButtons: Array.from(root.querySelectorAll('[data-mode]')),
        scaleButtons: Array.from(root.querySelectorAll('[data-scale]')),
        colorButtons: Array.from(root.querySelectorAll('[data-color]')),
        moveButtons: Array.from(root.querySelectorAll('[data-move]')),
    };

    // ---------------------------------------------------------------- Binär-Helfer
    function b64ToBytes(b64) {
        const bin = atob(String(b64));
        const out = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
        return out;
    }

    function bytesToBinary(bytes) {
        let s = '';
        for (let i = 0; i < bytes.length; i++) s += String.fromCharCode(bytes[i]);
        return s;
    }

    function bytesToB64(bytes) {
        return btoa(bytesToBinary(bytes));
    }

    /** 100 Byte (2 bpp, MSB zuerst, zeilenweise) → 400 Codes. Pixel i: Byte i>>2, Shift 6-2*(i&3). */
    function unpackTile(bytes) {
        const codes = new Uint8Array(TILE_PX);
        for (let i = 0; i < TILE_PX; i++) {
            codes[i] = (bytes[i >> 2] >> (6 - 2 * (i & 3))) & 3;
        }
        return codes;
    }

    /** 400 Codes → 100 Byte. */
    function packTile(codes) {
        const bytes = new Uint8Array(TILE_BYTES);
        for (let i = 0; i < TILE_PX; i++) {
            bytes[i >> 2] |= (codes[i] & 3) << (6 - 2 * (i & 3));
        }
        return bytes;
    }

    /** Schlüssel einer Kachel = ihre 100 gepackten Bytes als Binärstring (exakter Vergleich, = btoa-Quelle). */
    function keyOf(codes) {
        return bytesToBinary(packTile(codes));
    }

    /** 600 Byte → 300 × uint16 LE. */
    function decodeMap(bytes) {
        const map = new Uint16Array(CELLS);
        for (let i = 0; i < CELLS; i++) map[i] = bytes[2 * i] | (bytes[2 * i + 1] << 8);
        return map;
    }

    function encodeMap(map) {
        const bytes = new Uint8Array(CELLS * 2);
        for (let i = 0; i < CELLS; i++) {
            bytes[2 * i] = map[i] & 0xff;
            bytes[2 * i + 1] = (map[i] >> 8) & 0xff;
        }
        return bytes;
    }

    // ---------------------------------------------------------------- Zustand
    const state = {
        loaded: false,
        tiles: [],                // Uint8Array(400) je Kachel – werden nie in-place verändert
        tileKeys: [],             // parallel zu tiles
        map: new Uint16Array(CELLS),
        detached: new Map(),      // Zoom: Zelle → eigene 400 Codes (bis zur Normalisierung)
        etag: '',
        edited: false,
        mode: 'normal',
        scale: 1,
        wx: 0,
        wy: 0,
        color: 0,
        brush: null,              // {key, codes}
        lastCell: -1,
        stamp: false, // Stempel-Werkzeug: Antippen setzt sofort (sonst nur Auswahl)
        nav: 'tile',              // Zoom-Orientierung auf schmalen Bildschirmen: 'image' | 'tile'
        page: 0,
        saving: false,
        savedSig: '',
        dirty: false,
        pool: [],                 // [{slot, codes, key}]
        poolBusy: false,
    };
    const undoStack = [];
    const redoStack = [];

    function setTiles(tiles) {
        state.tiles = tiles;
        state.tileKeys = tiles.map(keyOf);
    }

    function cellCodes(c) {
        return state.detached.get(c) || state.tiles[state.map[c]];
    }

    function cellKey(c) {
        const d = state.detached.get(c);
        return d ? keyOf(d) : state.tileKeys[state.map[c]];
    }

    function cellOf(x, y) {
        return ((y / TILE) | 0) * COLS + ((x / TILE) | 0);
    }

    function pixelAt(x, y) {
        return cellCodes(cellOf(x, y))[(y % TILE) * TILE + (x % TILE)];
    }

    function setPixel(x, y, v) {
        const c = cellOf(x, y);
        let d = state.detached.get(c);
        if (!d) {
            d = state.tiles[state.map[c]].slice();
            state.detached.set(c, d);
        }
        d[(y % TILE) * TILE + (x % TILE)] = v;
    }

    /**
     * Kanonische Form wie TileSet::normalize auf dem Server: Zellen zeilenweise, erstes Vorkommen
     * bekommt die nächste Nummer, Duplikate werden zusammengelegt, ungenutzte Kacheln fallen weg.
     */
    function normalize() {
        const index = new Map();
        const tiles = [];
        const keys = [];
        const map = new Uint16Array(CELLS);
        for (let c = 0; c < CELLS; c++) {
            const codes = cellCodes(c);
            const key = cellKey(c);
            let idx = index.get(key);
            if (idx === undefined) {
                idx = tiles.length;
                index.set(key, idx);
                tiles.push(codes);
                keys.push(key);
            }
            map[c] = idx;
        }
        state.tiles = tiles;
        state.tileKeys = keys;
        state.map = map;
        state.detached = new Map();
    }

    /** Inhalt des Bildes als Vergleichswert (unabhängig von der Nummerierung). */
    function signature() {
        const parts = new Array(CELLS);
        for (let c = 0; c < CELLS; c++) parts[c] = cellKey(c);
        return parts.join('');
    }

    function parseState(data) {
        if (!data || !Array.isArray(data.tiles) || typeof data.map !== 'string') {
            throw new Error('Ungültige Kacheldaten vom Server.');
        }
        if (data.tiles.length < 1 || data.tiles.length > MAX_TILES) {
            throw new Error('Ungültige Anzahl Kacheln vom Server.');
        }
        const tiles = data.tiles.map((t) => {
            const bytes = b64ToBytes(t);
            if (bytes.length !== TILE_BYTES) throw new Error('Ungültige Kachel vom Server.');
            return unpackTile(bytes);
        });
        const mapBytes = b64ToBytes(data.map);
        if (mapBytes.length !== CELLS * 2) throw new Error('Ungültige Kachelkarte vom Server.');
        const map = decodeMap(mapBytes);
        for (let c = 0; c < CELLS; c++) {
            if (map[c] >= tiles.length) throw new Error('Ungültige Kachelkarte vom Server.');
        }
        return { tiles, map, edited: !!data.edited, etag: String(data.etag || '') };
    }

    function applyState(parsed) {
        setTiles(parsed.tiles);
        state.map = parsed.map;
        state.detached = new Map();
        state.edited = parsed.edited;
        state.etag = parsed.etag;
        normalize(); // Server liefert kanonisch; schadet nicht
        state.savedSig = signature();
    }

    // ---------------------------------------------------------------- Rückgängig/Wiederholen
    function snapshot() {
        const detached = new Map();
        state.detached.forEach((codes, c) => detached.set(c, codes.slice()));
        return { tiles: state.tiles.slice(), keys: state.tileKeys.slice(), map: state.map.slice(), detached };
    }

    function restore(snap) {
        state.tiles = snap.tiles.slice();
        state.tileKeys = snap.keys.slice();
        state.map = snap.map.slice();
        const detached = new Map();
        snap.detached.forEach((codes, c) => detached.set(c, codes.slice()));
        state.detached = detached;
        if (state.mode !== 'zoom' && state.detached.size > 0) normalize();
    }

    /** Vor jeder Änderung aufrufen. */
    function commit() {
        undoStack.push(snapshot());
        if (undoStack.length > HISTORY_MAX) undoStack.shift();
        redoStack.length = 0;
    }

    function undo() {
        if (!canEdit() || undoStack.length === 0) return;
        redoStack.push(snapshot());
        restore(undoStack.pop());
        changed();
    }

    function redo() {
        if (!canEdit() || redoStack.length === 0) return;
        undoStack.push(snapshot());
        restore(redoStack.pop());
        changed();
    }

    function canEdit() {
        return state.loaded && !state.saving;
    }

    // ---------------------------------------------------------------- Netzwerk
    async function request(url, method, body) {
        const headers = { Accept: 'application/json' };
        if (method !== 'GET') headers['X-CSRF-Token'] = cfg.csrf;
        if (body !== undefined) headers['Content-Type'] = 'application/json';
        let res;
        try {
            res = await fetch(url, {
                method,
                headers,
                body: body === undefined ? undefined : JSON.stringify(body),
                credentials: 'same-origin',
                cache: 'no-store',
            });
        } catch (e) {
            throw new Error('Netzwerkfehler – bitte Verbindung prüfen und erneut versuchen.');
        }
        let data = null;
        const type = res.headers.get('Content-Type') || '';
        if (type.indexOf('json') !== -1) {
            try { data = await res.json(); } catch (e) { data = null; }
        }
        return { ok: res.ok, status: res.status, data, redirected: res.redirected };
    }

    function errorText(r) {
        if (r.data && typeof r.data === 'object' && !Array.isArray(r.data)) {
            if (r.data.message) return String(r.data.message);
            if (r.data.error) return 'Fehler: ' + String(r.data.error);
        }
        if (r.status === 401 || r.status === 403 || r.redirected || (r.ok && r.data === null)) {
            return 'Sitzung abgelaufen oder keine Berechtigung – bitte Seite neu laden bzw. neu anmelden.';
        }
        if (r.status === 413) return 'Daten zu groß.';
        return 'Fehler ' + r.status + ' vom Server.';
    }

    async function load() {
        try {
            const r = await request(cfg.tilesUrl, 'GET');
            if (!r.ok || !r.data) throw new Error(errorText(r));
            applyState(parseState(r.data));
        } catch (e) {
            el.status.textContent = 'Laden fehlgeschlagen: ' + e.message;
            el.status.classList.add('error');
            return;
        }
        state.loaded = true;
        el.status.textContent = '';
        setMode('normal');
        loadPool();
    }

    async function save() {
        if (!canEdit() || !state.dirty) return;
        if (state.detached.size > 0) normalize();
        state.stamp = false; // nach dem Speichern Stempel aus
        state.saving = true;
        updateUI();
        try {
            const r = await request(cfg.saveUrl, 'POST', {
                tiles: state.tileKeys.map((k) => btoa(k)),
                map: bytesToB64(encodeMap(state.map)),
            });
            if (!r.ok || !r.data) {
                toast(errorText(r), true);
                return;
            }
            applyState(parseState(r.data));
            toast('Gespeichert');
        } catch (e) {
            toast(e.message, true);
        } finally {
            state.saving = false;
            changed();
        }
    }

    /** „Als Kopie speichern": Stand als neues Bild ablegen und im Editor der Kopie weiterarbeiten. */
    async function saveCopy() {
        if (!canEdit()) return;
        if (state.detached.size > 0) normalize();
        state.stamp = false;
        state.saving = true;
        updateUI();
        let target = '';
        try {
            const r = await request(cfg.saveUrl, 'POST', {
                tiles: state.tileKeys.map((k) => btoa(k)),
                map: bytesToB64(encodeMap(state.map)),
                as_copy: true,
            });
            if (r.status !== 201 || !r.data || typeof r.data.edit_url !== 'string'
                || r.data.edit_url.indexOf('/images/') !== 0) {
                toast(errorText(r), true);
                return;
            }
            target = r.data.edit_url;
        } catch (e) {
            toast(e.message, true);
        } finally {
            if (target) {
                // Stand liegt jetzt in der Kopie – beforeunload soll nicht mehr fragen
                state.savedSig = signature();
                state.dirty = false;
                updateUI();
            } else {
                state.saving = false;
                changed();
            }
        }
        if (target) {
            toast('Kopie gespeichert – öffne Kopie …');
            window.location.assign(target);
        }
    }

    // ---------------------------------------------------------------- Pool
    async function loadPool() {
        try {
            const r = await request(cfg.poolUrl, 'GET');
            if (!r.ok || !Array.isArray(r.data)) throw new Error(errorText(r));
            state.pool = r.data.map((p) => {
                const bytes = b64ToBytes(p.tile);
                if (bytes.length !== TILE_BYTES) throw new Error('Ungültige Pool-Kachel vom Server.');
                const codes = unpackTile(bytes);
                return { slot: Number(p.slot), codes, key: keyOf(codes) };
            }).sort((a, b) => a.slot - b.slot);
        } catch (e) {
            toast('Pool: ' + e.message, true);
        }
        renderPool();
    }

    async function addToPool() {
        if (!state.brush || state.poolBusy) return;
        state.poolBusy = true;
        updateUI();
        try {
            const r = await request(cfg.poolAddUrl, 'POST', { tile: btoa(state.brush.key) });
            if (!r.ok || !r.data) {
                toast(errorText(r), true);
            } else {
                toast(r.status === 201 ? 'In den Pool gelegt (Platz ' + r.data.slot + ')'
                    : 'Schon im Pool (Platz ' + r.data.slot + ')');
                await loadPool();
            }
        } catch (e) {
            toast(e.message, true);
        } finally {
            state.poolBusy = false;
            updateUI();
        }
    }

    async function deleteFromPool(slot) {
        if (state.poolBusy) return;
        if (!window.confirm('Pool-Kachel (Platz ' + slot + ') löschen? Bilder, die sie verwenden, bleiben unverändert.')) return;
        state.poolBusy = true;
        updateUI();
        try {
            const r = await request(cfg.poolDeleteBase + encodeURIComponent(String(slot)) + '/delete', 'POST');
            if (!r.ok) {
                toast(errorText(r), true);
            } else {
                toast('Pool-Kachel gelöscht');
                await loadPool();
            }
        } catch (e) {
            toast(e.message, true);
        } finally {
            state.poolBusy = false;
            updateUI();
        }
    }

    // ---------------------------------------------------------------- Bearbeiten
    function placeBrush(c) {
        const brush = state.brush;
        if (!brush || state.tileKeys[state.map[c]] === brush.key) return;
        commit();
        let idx = state.tileKeys.indexOf(brush.key);
        if (idx === -1) {
            // Kurzzeitig evtl. 301 Kacheln; normalize() entfernt die ersetzte, falls ungenutzt (max. 300 Zellen).
            state.tiles.push(brush.codes);
            state.tileKeys.push(brush.key);
            idx = state.tiles.length - 1;
        }
        state.map[c] = idx;
        normalize();
    }

    function tapPixel(x, y) {
        const cur = pixelAt(x, y);
        const next = cur === state.color ? WHITE : state.color;
        if (next === cur) return; // Weiß auf Weiß
        commit();
        setPixel(x, y, next);
        changed();
    }

    function setBrush(codes, key) {
        if (state.brush && state.brush.key === key) {
            state.brush = null;
        } else {
            state.brush = { codes, key };
        }
        renderList();
        renderPoolSelection();
        updateUI();
    }

    function clampWindow(wx, wy) {
        const snap = (v, max) => Math.max(0, Math.min(max, Math.round(v / STEP) * STEP));
        state.wx = snap(wx, MAX_WX);
        state.wy = snap(wy, MAX_WY);
    }

    function moveWindow(dir) {
        const d = { up: [0, -STEP], down: [0, STEP], left: [-STEP, 0], right: [STEP, 0] }[dir];
        if (!d) return;
        clampWindow(state.wx + d[0], state.wy + d[1]);
        renderZoom();
        updateUI();
    }

    function setMode(mode) {
        if (!state.loaded) return;
        if (mode !== 'zoom' && state.detached.size > 0) normalize(); // FR-011 beim Verlassen des Zooms
        if (mode !== 'normal') state.stamp = false; // Stempel nie unbemerkt aktiv lassen
        state.mode = mode;
        el.normal.hidden = mode !== 'normal';
        el.tilesSec.hidden = mode !== 'normal';
        el.poolSec.hidden = mode !== 'normal';
        el.zoom.hidden = mode !== 'zoom';
        root.classList.toggle('is-zoom', mode === 'zoom');
        layout();
        renderAll();
    }

    /** Nach jeder Zustandsänderung. */
    function changed() {
        renderAll();
    }

    // ---------------------------------------------------------------- Rendering
    const dpr = () => Math.max(1, window.devicePixelRatio || 1);

    const imgCanvas = document.createElement('canvas');
    imgCanvas.width = W;
    imgCanvas.height = H;
    const imgCtx = imgCanvas.getContext('2d');
    const imgData = imgCtx.createImageData(W, H);

    const tileCanvas = document.createElement('canvas');
    tileCanvas.width = TILE;
    tileCanvas.height = TILE;
    const tileCtx = tileCanvas.getContext('2d');
    const tileData = tileCtx.createImageData(TILE, TILE);

    function renderImage() {
        const data = imgData.data;
        for (let c = 0; c < CELLS; c++) {
            const codes = cellCodes(c);
            const ox = (c % COLS) * TILE;
            const oy = ((c / COLS) | 0) * TILE;
            for (let i = 0; i < TILE_PX; i++) {
                const p = ((oy + ((i / TILE) | 0)) * W + ox + (i % TILE)) * 4;
                const rgb = PANEL_RGB[codes[i]];
                data[p] = rgb[0];
                data[p + 1] = rgb[1];
                data[p + 2] = rgb[2];
                data[p + 3] = 255;
            }
        }
        imgCtx.putImageData(imgData, 0, 0);
    }

    /** Zeichnet eine Kachel skaliert (ohne Glättung) auf ctx. */
    function drawTile(ctx, codes, x, y, size) {
        const data = tileData.data;
        for (let i = 0; i < TILE_PX; i++) {
            const rgb = PANEL_RGB[codes[i]];
            data[i * 4] = rgb[0];
            data[i * 4 + 1] = rgb[1];
            data[i * 4 + 2] = rgb[2];
            data[i * 4 + 3] = 255;
        }
        tileCtx.putImageData(tileData, 0, 0);
        ctx.imageSmoothingEnabled = false;
        ctx.drawImage(tileCanvas, x, y, size, size);
    }

    /** Setzt CSS- und Backing-Größe; liefert Backing-Pixel je CSS-Pixel. */
    function sizeCanvas(canvas, cssW, cssH) {
        cssW = Math.max(1, Math.round(cssW));
        cssH = Math.max(1, Math.round(cssH));
        const k = Math.min(dpr(), 4096 / cssW, 4096 / cssH);
        const bw = Math.max(1, Math.round(cssW * k));
        const bh = Math.max(1, Math.round(cssH * k));
        canvas.style.width = cssW + 'px';
        canvas.style.height = cssH + 'px';
        if (canvas.width !== bw) canvas.width = bw;
        if (canvas.height !== bh) canvas.height = bh;
        return bw / cssW;
    }

    /** Verdeckter Randstreifen: halbtransparent + schraffiert. */
    function hatch(ctx, x, y, w, h, lw) {
        ctx.save();
        ctx.fillStyle = 'rgba(128, 128, 128, 0.45)';
        ctx.fillRect(x, y, w, h);
        ctx.beginPath();
        ctx.rect(x, y, w, h);
        ctx.clip();
        ctx.strokeStyle = 'rgba(0, 0, 0, 0.45)';
        ctx.lineWidth = lw;
        ctx.beginPath();
        const step = 6 * lw;
        for (let t = -h; t < w; t += step) {
            ctx.moveTo(x + t, y + h);
            ctx.lineTo(x + t + h, y);
        }
        ctx.stroke();
        ctx.restore();
    }

    const view = { cssW: 0, k: 1, zoomK: 1, ovK: 1, tvK: 1, listS: 0, listItemH: 0, listK: 1 };

    function layout() {
        if (!state.loaded) return;
        if (state.mode === 'normal') {
            layoutMain(false);
            layoutList();
        } else {
            const wide = isWide();
            const zw = Math.min(el.zoomWrap.clientWidth || 320, wide ? 640 : 440);
            view.zoomK = sizeCanvas(el.zoomCanvas, zw, zw);
            // Bild und Kachel teilen sich die Breite (breit: nebeneinander bzw. untereinander in der Seitenleiste)
            const box = el.overview.closest('.ed-navpair');
            const bw = (box && box.clientWidth) || 160;
            const ow = Math.min(bw, wide ? 320 : 200);
            view.ovK = sizeCanvas(el.overview, ow, ow * H / W);
            const tw = Math.min(bw, wide ? 240 : 200);
            view.tvK = sizeCanvas(el.tileView, tw, tw);
        }
    }

    function isWide() {
        return !!(window.matchMedia && window.matchMedia('(min-width: 900px)').matches);
    }

    /** Kachel, in der die Mitte des Zoom-Fensters liegt, und Fensterlage relativ zu ihr. */
    function windowTile() {
        const tx = Math.min(COLS - 1, Math.floor((state.wx + WIN / 2) / TILE));
        const ty = Math.min(ROWS - 1, Math.floor((state.wy + WIN / 2) / TILE));
        return { tx, ty, ox: state.wx - tx * TILE, oy: state.wy - ty * TILE };
    }

    function windowDescription() {
        const t = windowTile();
        let text = 'Kachel Spalte ' + (t.tx + 1) + ', Zeile ' + (t.ty + 1);
        const inside = t.ox >= 0 && t.oy >= 0 && t.ox + WIN <= TILE && t.oy + WIN <= TILE;
        if (inside) {
            const col = t.ox / STEP;   // 0, 1, 2
            const row = t.oy / STEP;
            const h = ['links', 'Mitte', 'rechts'][col];
            const v = ['oben', 'Mitte', 'unten'][row];
            text += ' · Teil ' + (row * 3 + col + 1) + ' von 9 (' + (v === h ? 'Mitte' : v + ' ' + h) + ')';
        } else {
            text += ' · über die Kachelgrenze';
        }
        return text;
    }

    function renderTileView() {
        const cv = el.tileView;
        if (!cv) return;
        const ctx = cv.getContext('2d');
        const bw = cv.width;
        const p = bw / TV;
        const lw = view.tvK;
        const t = windowTile();
        const x0 = t.tx * TILE - CTX;  // Bildkoordinate der linken oberen Ecke der Ansicht
        const y0 = t.ty * TILE - CTX;
        const edge = (i) => Math.round(i * p);
        ctx.fillStyle = 'rgba(128, 128, 128, 0.35)';
        ctx.fillRect(0, 0, bw, bw);
        for (let j = 0; j < TV; j++) {
            for (let i = 0; i < TV; i++) {
                const x = x0 + i;
                const y = y0 + j;
                if (x < 0 || y < 0 || x >= W || y >= H) continue;
                ctx.fillStyle = PANEL_HEX[pixelAt(x, y)];
                ctx.fillRect(edge(i), edge(j), edge(i + 1) - edge(i), edge(j + 1) - edge(j));
            }
        }
        // Nachbarkacheln abdunkeln
        ctx.fillStyle = 'rgba(128, 128, 128, 0.55)';
        const a = edge(CTX);
        const b = edge(CTX + TILE);
        ctx.fillRect(0, 0, bw, a);
        ctx.fillRect(0, b, bw, bw - b);
        ctx.fillRect(0, a, a, b - a);
        ctx.fillRect(b, a, bw - b, b - a);
        // 5er-Schritte innerhalb der Kachel
        ctx.strokeStyle = 'rgba(128, 128, 128, 0.9)';
        ctx.lineWidth = lw;
        ctx.setLineDash([2 * lw, 2 * lw]);
        ctx.beginPath();
        for (let k = STEP; k < TILE; k += STEP) {
            ctx.moveTo(edge(CTX + k), a);
            ctx.lineTo(edge(CTX + k), b);
            ctx.moveTo(a, edge(CTX + k));
            ctx.lineTo(b, edge(CTX + k));
        }
        ctx.stroke();
        ctx.setLineDash([]);
        // Kachelgrenze
        ctx.strokeStyle = HL_TILEEDGE;
        ctx.lineWidth = 2 * lw;
        ctx.strokeRect(a, a, b - a, b - a);
        // Zoom-Fenster
        const wx = edge(state.wx - x0);
        const wy = edge(state.wy - y0);
        const ws = edge(state.wx - x0 + WIN) - wx;
        ctx.fillStyle = 'rgba(255, 0, 212, 0.12)';
        ctx.fillRect(wx, wy, ws, ws);
        ctx.strokeStyle = HL_WINDOW;
        ctx.lineWidth = 3 * lw;
        ctx.strokeRect(wx + 1.5 * lw, wy + 1.5 * lw, ws - 3 * lw, ws - 3 * lw);
    }

    function setNav(nav) {
        state.nav = nav === 'image' ? 'image' : 'tile';
        el.zoom.classList.toggle('nav-image', state.nav === 'image');
        el.zoom.classList.toggle('nav-tile', state.nav === 'tile');
        el.navButtons.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.nav === state.nav)));
        try { localStorage.setItem('ppf-editor-nav', state.nav); } catch (e) { /* egal */ }
        layout();
        renderZoom();
    }

    function layoutMain(keepCenter) {
        const base = el.scroll.parentElement.clientWidth || 320; // clientWidth ohne Rahmen
        const sc = el.scroll;
        let rx = 0.5;
        let ry = 0.5;
        if (keepCenter && view.cssW > 0) {
            rx = (sc.scrollLeft + sc.clientWidth / 2) / view.cssW;
            ry = (sc.scrollTop + sc.clientHeight / 2) / (view.cssW * H / W);
        }
        const cssW = Math.floor(base * state.scale);
        view.cssW = cssW;
        view.k = sizeCanvas(el.canvas, cssW, cssW * H / W);
        sc.classList.toggle('zoomed', state.scale > 1);
        if (keepCenter) {
            sc.scrollLeft = Math.max(0, rx * cssW - sc.clientWidth / 2);
            sc.scrollTop = Math.max(0, ry * cssW * H / W - sc.clientHeight / 2);
        }
    }

    function drawMain() {
        const cv = el.canvas;
        const ctx = cv.getContext('2d');
        const bw = cv.width;
        const bh = cv.height;
        const f = bw / W;            // Backing-Pixel je Bildpixel
        const lw = view.k;           // 1 CSS-Pixel
        ctx.imageSmoothingEnabled = false;
        ctx.drawImage(imgCanvas, 0, 0, bw, bh);

        hatch(ctx, 0, 0, BEZEL * f, bh, lw);
        hatch(ctx, (W - BEZEL) * f, 0, BEZEL * f, bh, lw);

        // Kachelraster 20×15
        ctx.strokeStyle = 'rgba(128, 128, 128, 0.7)';
        ctx.lineWidth = lw;
        ctx.beginPath();
        for (let cx = 1; cx < COLS; cx++) {
            const x = Math.round(cx * TILE * f);
            ctx.moveTo(x, 0);
            ctx.lineTo(x, bh);
        }
        for (let cy = 1; cy < ROWS; cy++) {
            const y = Math.round(cy * TILE * f);
            ctx.moveTo(0, y);
            ctx.lineTo(bw, y);
        }
        ctx.stroke();

        // Lage des Zoom-Fensters
        ctx.fillStyle = 'rgba(255, 0, 212, 0.15)';
        ctx.fillRect(state.wx * f, state.wy * f, WIN * f, WIN * f);
        ctx.strokeStyle = HL_WINDOW;
        ctx.lineWidth = 2 * lw;
        ctx.setLineDash([4 * lw, 3 * lw]);
        ctx.strokeRect(state.wx * f, state.wy * f, WIN * f, WIN * f);
        ctx.setLineDash([]);

        // zuletzt angetippte Zelle
        if (state.lastCell >= 0) {
            const cx = state.lastCell % COLS;
            const cy = (state.lastCell / COLS) | 0;
            ctx.strokeStyle = HL_CELL;
            ctx.lineWidth = 3 * lw;
            ctx.strokeRect(cx * TILE * f + 1.5 * lw, cy * TILE * f + 1.5 * lw, TILE * f - 3 * lw, TILE * f - 3 * lw);
        }
    }

    function renderZoom() {
        if (state.mode !== 'zoom' || !state.loaded) return;
        const cv = el.zoomCanvas;
        const ctx = cv.getContext('2d');
        const bw = cv.width;
        const p = bw / WIN;
        const lw = view.zoomK;
        const edge = (i) => Math.round(i * p);
        for (let j = 0; j < WIN; j++) {
            for (let i = 0; i < WIN; i++) {
                const x = state.wx + i;
                const y = state.wy + j;
                const x0 = edge(i);
                const y0 = edge(j);
                const w = edge(i + 1) - x0;
                const h = edge(j + 1) - y0;
                ctx.fillStyle = PANEL_HEX[pixelAt(x, y)];
                ctx.fillRect(x0, y0, w, h);
                if (x < BEZEL || x >= W - BEZEL) hatch(ctx, x0, y0, w, h, lw);
            }
        }
        // Pixelraster
        ctx.strokeStyle = 'rgba(128, 128, 128, 0.8)';
        ctx.lineWidth = lw;
        ctx.beginPath();
        for (let i = 1; i < WIN; i++) {
            ctx.moveTo(edge(i), 0);
            ctx.lineTo(edge(i), bw);
            ctx.moveTo(0, edge(i));
            ctx.lineTo(bw, edge(i));
        }
        ctx.stroke();
        // Kachelgrenzen (alle 20 px)
        ctx.strokeStyle = HL_TILEEDGE;
        ctx.lineWidth = 3 * lw;
        ctx.beginPath();
        for (let i = 1; i < WIN; i++) {
            if ((state.wx + i) % TILE === 0) {
                ctx.moveTo(edge(i), 0);
                ctx.lineTo(edge(i), bw);
            }
            if ((state.wy + i) % TILE === 0) {
                ctx.moveTo(0, edge(i));
                ctx.lineTo(bw, edge(i));
            }
        }
        ctx.stroke();

        // Übersicht
        const ov = el.overview;
        const octx = ov.getContext('2d');
        const f = ov.width / W;
        octx.imageSmoothingEnabled = false;
        octx.drawImage(imgCanvas, 0, 0, ov.width, ov.height);
        hatch(octx, 0, 0, BEZEL * f, ov.height, view.ovK * 0.5);
        hatch(octx, (W - BEZEL) * f, 0, BEZEL * f, ov.height, view.ovK * 0.5);
        const pad = 3 * view.ovK; // Rahmen etwas größer, damit er sichtbar bleibt
        const wt = windowTile();
        octx.strokeStyle = HL_TILEEDGE;
        octx.lineWidth = view.ovK;
        octx.strokeRect(wt.tx * TILE * f, wt.ty * TILE * f, TILE * f, TILE * f);
        octx.strokeStyle = HL_WINDOW;
        octx.lineWidth = 2 * view.ovK;
        octx.strokeRect(state.wx * f - pad, state.wy * f - pad, WIN * f + 2 * pad, WIN * f + 2 * pad);

        renderTileView();
        el.zoomPos.textContent = windowDescription()
            + ' · Bild x ' + state.wx + '–' + (state.wx + WIN - 1)
            + ', y ' + state.wy + '–' + (state.wy + WIN - 1);
    }

    function usageCounts() {
        const counts = new Array(state.tiles.length).fill(0);
        for (let c = 0; c < CELLS; c++) counts[state.map[c]]++;
        return counts;
    }

    function listEntries() {
        const counts = usageCounts();
        const entries = counts.map((count, idx) => ({ idx, count }));
        entries.sort((a, b) => (b.count - a.count) || (a.idx - b.idx));
        return entries;
    }

    function pageCount() {
        return Math.max(1, Math.ceil(state.tiles.length / PAGE_SIZE));
    }

    function layoutList() {
        const cssW = el.listWrap.clientWidth || 320;
        const s = Math.floor(cssW / LIST_COLS);
        const itemH = s + 18;
        const n = Math.min(PAGE_SIZE, state.tiles.length - state.page * PAGE_SIZE);
        const rows = Math.max(1, Math.ceil(n / LIST_COLS));
        view.listS = s;
        view.listItemH = itemH;
        view.listK = sizeCanvas(el.list, s * LIST_COLS, rows * itemH);
    }

    let listCache = [];

    function renderList() {
        if (state.mode !== 'normal' || !state.loaded) return;
        if (state.page >= pageCount()) state.page = pageCount() - 1;
        layoutList();
        const entries = listEntries();
        listCache = entries.slice(state.page * PAGE_SIZE, (state.page + 1) * PAGE_SIZE);
        const cv = el.list;
        const ctx = cv.getContext('2d');
        const k = view.listK;
        const s = view.listS;
        const itemH = view.listItemH;
        const css = getComputedStyle(root);
        const textColor = css.getPropertyValue('--text').trim() || '#1c1c1c';
        const accent = css.getPropertyValue('--accent').trim() || '#c4161c';
        const lineColor = css.getPropertyValue('--line').trim() || '#ddd8cc';
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.clearRect(0, 0, cv.width, cv.height);
        ctx.setTransform(k, 0, 0, k, 0, 0);
        ctx.font = '11px system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'alphabetic';
        const selKey = state.brush ? state.brush.key : null;
        listCache.forEach((entry, n) => {
            const x0 = (n % LIST_COLS) * s;
            const y0 = ((n / LIST_COLS) | 0) * itemH;
            const inset = 4;
            drawTile(ctx, state.tiles[entry.idx], x0 + inset, y0 + inset, s - 2 * inset);
            const selected = state.tileKeys[entry.idx] === selKey;
            ctx.strokeStyle = selected ? accent : lineColor;
            ctx.lineWidth = selected ? 3 : 1;
            ctx.strokeRect(x0 + inset - 1.5, y0 + inset - 1.5, s - 2 * inset + 3, s - 2 * inset + 3);
            ctx.fillStyle = selected ? accent : textColor;
            ctx.fillText((entry.idx + 1) + ' · ×' + entry.count, x0 + s / 2, y0 + s + 11);
        });
        ctx.setTransform(1, 0, 0, 1, 0, 0);

        const pages = pageCount();
        el.pager.hidden = pages <= 1;
        el.page.textContent = 'Seite ' + (state.page + 1) + ' / ' + pages;
        el.prev.disabled = state.page <= 0;
        el.next.disabled = state.page >= pages - 1;
        el.tileCount.textContent = '(' + state.tiles.length + ')';
    }

    function renderPool() {
        const list = el.poolList;
        while (list.firstChild) list.removeChild(list.firstChild);
        state.pool.forEach((p) => {
            const item = document.createElement('div');
            item.className = 'ed-pool-item';
            const pick = document.createElement('button');
            pick.type = 'button';
            pick.className = 'ed-pool-pick';
            pick.dataset.key = p.key;
            pick.setAttribute('aria-label', 'Pool-Kachel Platz ' + p.slot + ' zum Einsetzen wählen');
            pick.title = 'Pool-Platz ' + p.slot;
            const cv = document.createElement('canvas');
            cv.width = TILE;
            cv.height = TILE;
            drawTile(cv.getContext('2d'), p.codes, 0, 0, TILE);
            pick.appendChild(cv);
            pick.addEventListener('click', () => setBrush(p.codes, p.key));
            const del = document.createElement('button');
            del.type = 'button';
            del.className = 'ed-pool-del';
            del.textContent = '✕';
            del.setAttribute('aria-label', 'Pool-Kachel Platz ' + p.slot + ' löschen');
            del.title = 'löschen';
            del.addEventListener('click', () => deleteFromPool(p.slot));
            item.appendChild(pick);
            item.appendChild(del);
            list.appendChild(item);
        });
        el.poolCount.textContent = '(' + state.pool.length + '/' + POOL_MAX + ')';
        el.poolEmpty.hidden = state.pool.length > 0;
        renderPoolSelection();
        updateUI();
    }

    function renderPoolSelection() {
        const key = state.brush ? state.brush.key : null;
        el.poolList.querySelectorAll('.ed-pool-pick').forEach((b) => {
            const on = b.dataset.key === key;
            b.classList.toggle('selected', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }

    function brushLabel() {
        if (!state.brush) return null;
        const idx = state.tileKeys.indexOf(state.brush.key);
        if (idx !== -1) return 'Kachel ' + (idx + 1);
        const p = state.pool.find((q) => q.key === state.brush.key);
        return p ? 'Pool-Kachel (Platz ' + p.slot + ')' : 'Kachel (nicht mehr im Bild)';
    }

    function updateUI() {
        const dirty = state.loaded && signature() !== state.savedSig;
        state.dirty = dirty;
        el.dirty.hidden = !dirty;
        el.edited.hidden = !state.edited;
        el.save.disabled = !dirty || state.saving || !state.loaded;
        el.save.textContent = state.saving ? 'Speichere …' : 'Speichern';
        el.saveCopy.disabled = !canEdit();
        el.undo.disabled = !canEdit() || undoStack.length === 0;
        el.redo.disabled = !canEdit() || redoStack.length === 0;
        el.modeButtons.forEach((b) => {
            b.setAttribute('aria-pressed', b.dataset.mode === state.mode ? 'true' : 'false');
            b.disabled = !state.loaded;
        });
        el.scaleButtons.forEach((b) => {
            b.setAttribute('aria-pressed', Number(b.dataset.scale) === state.scale ? 'true' : 'false');
        });
        el.colorButtons.forEach((b) => {
            b.setAttribute('aria-pressed', Number(b.dataset.color) === state.color ? 'true' : 'false');
        });
        el.moveButtons.forEach((b) => {
            const d = b.dataset.move;
            b.disabled = (d === 'up' && state.wy <= 0) || (d === 'down' && state.wy >= MAX_WY)
                || (d === 'left' && state.wx <= 0) || (d === 'right' && state.wx >= MAX_WX);
        });
        el.zoomHere.disabled = state.lastCell < 0;
        if (!state.brush) state.stamp = false;
        el.stamp.disabled = !state.brush || !canEdit();
        el.stamp.setAttribute('aria-pressed', state.stamp ? 'true' : 'false');
        el.scroll.classList.toggle('stamping', state.stamp);
        el.actions.hidden = state.lastCell < 0 || state.mode !== 'normal';
        const cellHasBrush = state.lastCell >= 0 && state.brush
            && state.tileKeys[state.map[state.lastCell]] === state.brush.key;
        el.place.disabled = !state.brush || state.lastCell < 0 || cellHasBrush || !canEdit();
        el.place.textContent = state.brush ? (brushLabel() + ' hier setzen') : 'Erst eine Kachel wählen';
        el.pick.disabled = state.lastCell < 0;
        el.toPool.disabled = !state.brush || state.poolBusy;
        el.unbrush.disabled = !state.brush;

        const label = brushLabel();
        let info;
        if (state.stamp && label) info = 'Stempel aktiv: jedes Antippen setzt ' + label + '.';
        else if (label) info = 'Gewählt: ' + label + '. Zelle antippen und „hier setzen" – oder Stempeln einschalten.';
        else info = 'Zelle antippen zum Auswählen; Kachel aus der Liste wählen zum Setzen.';
        if (state.lastCell >= 0) {
            const cx = state.lastCell % COLS;
            const cy = (state.lastCell / COLS) | 0;
            info += ' Zelle ' + (cx + 1) + '/' + (cy + 1) + ': Kachel ' + (state.map[state.lastCell] + 1) + '.';
        }
        el.info.textContent = info;
    }

    function renderAll() {
        if (!state.loaded) {
            updateUI();
            return;
        }
        renderImage();
        if (state.mode === 'normal') {
            drawMain();
            renderList();
            renderPoolSelection();
        } else {
            renderZoom();
        }
        updateUI();
    }

    let toastTimer = 0;
    function toast(message, isError) {
        el.toast.textContent = message;
        el.toast.classList.toggle('error', !!isError);
        el.toast.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { el.toast.hidden = true; }, isError ? 6000 : 2500);
    }

    // ---------------------------------------------------------------- Eingabe
    /**
     * Tippen vs. Wischen: Bewegung > TAP_SLOP oder pointercancel (Browser scrollt) → kein Tippen.
     * Mit der Maus verschiebt Ziehen den Scroll-Container (falls angegeben).
     */
    function onTap(target, handler, scroller) {
        let start = null;
        target.addEventListener('pointerdown', (e) => {
            if (e.pointerType === 'mouse' && e.button !== 0) return;
            start = {
                id: e.pointerId, x: e.clientX, y: e.clientY, moved: false,
                sl: scroller ? scroller.scrollLeft : 0, st: scroller ? scroller.scrollTop : 0,
            };
            if (e.pointerType === 'mouse' && target.setPointerCapture) {
                try { target.setPointerCapture(e.pointerId); } catch (err) { /* egal */ }
            }
        });
        target.addEventListener('pointermove', (e) => {
            if (!start || e.pointerId !== start.id) return;
            const dx = e.clientX - start.x;
            const dy = e.clientY - start.y;
            if (!start.moved && dx * dx + dy * dy > TAP_SLOP * TAP_SLOP) start.moved = true;
            if (start.moved && scroller && e.pointerType === 'mouse') {
                scroller.scrollLeft = start.sl - dx;
                scroller.scrollTop = start.st - dy;
            }
        });
        target.addEventListener('pointerup', (e) => {
            if (!start || e.pointerId !== start.id) return;
            const s = start;
            start = null;
            if (!s.moved) handler(e);
        });
        target.addEventListener('pointercancel', () => { start = null; });
    }

    /** Pointer-Position als Bruchteil (0..1) der dargestellten Fläche. */
    function relPos(canvas, e) {
        const r = canvas.getBoundingClientRect();
        return {
            fx: Math.min(0.9999, Math.max(0, (e.clientX - r.left) / r.width)),
            fy: Math.min(0.9999, Math.max(0, (e.clientY - r.top) / r.height)),
        };
    }

    onTap(el.canvas, (e) => {
        if (!canEdit() || state.mode !== 'normal') return;
        const p = relPos(el.canvas, e);
        const c = ((p.fy * ROWS) | 0) * COLS + ((p.fx * COLS) | 0);
        state.lastCell = c;
        if (state.stamp && state.brush) placeBrush(c); // nur im Stempel-Modus sofort setzen
        renderAll();
    }, el.scroll);

    onTap(el.zoomCanvas, (e) => {
        if (!canEdit() || state.mode !== 'zoom') return;
        const p = relPos(el.zoomCanvas, e);
        tapPixel(state.wx + ((p.fx * WIN) | 0), state.wy + ((p.fy * WIN) | 0));
    });

    onTap(el.overview, (e) => {
        if (!state.loaded || state.mode !== 'zoom') return;
        const p = relPos(el.overview, e);
        clampWindow(p.fx * W - WIN / 2, p.fy * H - WIN / 2);
        renderZoom();
        updateUI();
    });

    onTap(el.tileView, (e) => {
        if (!state.loaded || state.mode !== 'zoom') return;
        const p = relPos(el.tileView, e);
        const t = windowTile();
        const px = t.tx * TILE - CTX + p.fx * TV;
        const py = t.ty * TILE - CTX + p.fy * TV;
        clampWindow(px - WIN / 2, py - WIN / 2);
        renderZoom();
        updateUI();
    });
    el.navButtons.forEach((b) => b.addEventListener('click', () => setNav(b.dataset.nav)));
    try { if (localStorage.getItem('ppf-editor-nav') === 'image') state.nav = 'image'; } catch (e) { /* egal */ }
    el.zoom.classList.add(state.nav === 'image' ? 'nav-image' : 'nav-tile');
    el.navButtons.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.nav === state.nav)));

    onTap(el.list, (e) => {
        if (!state.loaded) return;
        const r = el.list.getBoundingClientRect();
        const col = Math.floor((e.clientX - r.left) / view.listS);
        const row = Math.floor((e.clientY - r.top) / view.listItemH);
        if (col < 0 || col >= LIST_COLS || row < 0) return;
        const entry = listCache[row * LIST_COLS + col];
        if (!entry) return;
        setBrush(state.tiles[entry.idx], state.tileKeys[entry.idx]);
    });

    el.modeButtons.forEach((b) => b.addEventListener('click', () => setMode(b.dataset.mode)));
    el.scaleButtons.forEach((b) => b.addEventListener('click', () => {
        state.scale = Number(b.dataset.scale) || 1;
        if (!state.loaded) return;
        layoutMain(true);
        drawMain();
        updateUI();
    }));
    el.colorButtons.forEach((b) => b.addEventListener('click', () => {
        state.color = Number(b.dataset.color) & 3;
        updateUI();
    }));
    el.moveButtons.forEach((b) => b.addEventListener('click', () => moveWindow(b.dataset.move)));
    el.undo.addEventListener('click', undo);
    el.redo.addEventListener('click', redo);
    el.save.addEventListener('click', save);
    el.saveCopy.addEventListener('click', saveCopy);
    el.zoomHere.addEventListener('click', () => {
        if (state.lastCell < 0) return;
        const cx = state.lastCell % COLS;
        const cy = (state.lastCell / COLS) | 0;
        clampWindow(cx * TILE, cy * TILE); // links oben in der Kachel beginnen, dann in 5er-Schritten weiter
        setMode('zoom');
    });
    el.place.addEventListener('click', () => {
        if (state.lastCell < 0 || !state.brush || !canEdit()) return;
        placeBrush(state.lastCell);
        renderAll();
    });
    el.pick.addEventListener('click', () => {
        if (state.lastCell < 0) return;
        const idx = state.map[state.lastCell]; // Pipette: Kachel der ausgewählten Zelle übernehmen
        state.brush = { codes: state.tiles[idx], key: state.tileKeys[idx] };
        renderList();
        renderPoolSelection();
        updateUI();
    });
    el.stamp.addEventListener('click', () => {
        if (!state.brush) return;
        state.stamp = !state.stamp;
        updateUI();
    });
    el.prev.addEventListener('click', () => { state.page = Math.max(0, state.page - 1); renderList(); });
    el.next.addEventListener('click', () => { state.page = Math.min(pageCount() - 1, state.page + 1); renderList(); });
    el.toPool.addEventListener('click', addToPool);
    el.unbrush.addEventListener('click', () => {
        state.brush = null;
        renderList();
        renderPoolSelection();
        updateUI();
    });

    document.addEventListener('keydown', (e) => {
        const t = e.target;
        if (t && (t.tagName === 'INPUT' || t.tagName === 'SELECT' || t.tagName === 'TEXTAREA')) return;
        const mod = e.ctrlKey || e.metaKey;
        if (mod && (e.key === 'z' || e.key === 'Z')) {
            e.preventDefault();
            if (e.shiftKey) redo(); else undo();
        } else if (mod && (e.key === 'y' || e.key === 'Y')) {
            e.preventDefault();
            redo();
        } else if (mod && (e.key === 's' || e.key === 'S')) {
            e.preventDefault();
            save();
        } else if (!mod && state.mode === 'zoom' && state.loaded) {
            const dir = { ArrowUp: 'up', ArrowDown: 'down', ArrowLeft: 'left', ArrowRight: 'right' }[e.key];
            if (dir) {
                e.preventDefault();
                moveWindow(dir);
            }
        }
    });

    window.addEventListener('beforeunload', (e) => {
        if (state.dirty) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    let resizePending = false;
    window.addEventListener('resize', () => {
        if (resizePending) return;
        resizePending = true;
        requestAnimationFrame(() => {
            resizePending = false;
            if (!state.loaded) return;
            layout();
            renderAll();
        });
    });

    // Farbschema-Wechsel → Kachelliste (Canvas-Text) neu zeichnen
    if (window.matchMedia) {
        const mq = window.matchMedia('(prefers-color-scheme: dark)');
        const onScheme = () => { if (state.loaded) renderList(); };
        if (mq.addEventListener) mq.addEventListener('change', onScheme);
    }

    updateUI();
    load();
})();
