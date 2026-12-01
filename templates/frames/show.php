<?php
/**
 * @var array<string, mixed> $frame
 * @var list<array<string, mixed>> $entries
 * @var list<array<string, mixed>> $available
 * @var array<int, \PicPakFeeder\Schedule\ScheduleWindow> $windows
 * @var string $status
 * @var int $range
 * @var string $chart
 * @var ?\PicPakFeeder\Device\BatteryTrend $trend
 * @var int $contacts24
 * @var int $images24
 * @var list<array{at: \DateTimeImmutable, status: int, wake_s: int, battery_mv: ?int}> $recent
 * @var ?array<string, mixed> $uploadKey aktiver Upload-Schlüssel (Spec 008)
 * @var ?array<string, mixed> $live Live-Bildplatz (Spec 008)
 * @var ?array<string, mixed> $pullSource externe Quelle (Spec 014, Zeile aus frame_pull_sources)
 * @var ?string $pullUnavailable Grund, warum die externe Quelle aus ist (null = verfügbar)
 * @var string $csrf
 */
use PicPakFeeder\Admin\FrameController;
use PicPakFeeder\Db\Database;

$tz = (string) $frame['timezone'];
$id = e($frame['public_id']);
$hhmm = static fn (int $m): string => sprintf('%02d:%02d', intdiv($m, 60) % 24 + ($m === 1440 ? 24 : 0), $m % 60);
?>
<p><a href="/">← Alle Rahmen</a></p>
<h1><?= e($frame['name']) ?></h1>

<section class="card">
    <dl>
        <dt>Zuletzt gemeldet</dt><dd><?= e(fmt_time(Database::parseTs($frame['last_seen_at']), $tz)) ?>
            <?= $status === 'overdue' ? '<span class="status-overdue">(überfällig)</span>' : '' ?></dd>
        <dt>Nächste Meldung erwartet</dt><dd><?= e(fmt_time(Database::parseTs($frame['expected_next_at']), $tz)) ?></dd>
        <dt>Batterie</dt><dd><?= e(\PicPakFeeder\Device\Battery::label($frame['battery_mv'] === null ? null : (int) $frame['battery_mv'])) ?></dd>
        <dt>Firmware</dt><dd><?= e($frame['firmware_version'] ?? 'unbekannt') ?></dd>
        <dt>Modus</dt><dd><a href="#concierge"><?= $frame['mode'] === 'push' ? 'Concierge (Live-Bild)' : 'Bilder (Playlist)' ?></a></dd>
        <dt>Key</dt><dd><?= $frame['key_hash'] === null ? '<span class="status-overdue">widerrufen</span>' : e($frame['key_hint'] . '…') ?></dd>
    </dl>
</section>

<?php
$battPct = \PicPakFeeder\Device\Battery::percent($frame['battery_mv'] === null ? null : (int) $frame['battery_mv']);
$dur = static function (int $s): string {
    if ($s >= 3600) {
        return rtrim(rtrim(number_format($s / 3600, 1, ',', ''), '0'), ',') . ' h';
    }
    return intdiv($s, 60) . ' min';
};
$statusText = [200 => 'neues Bild', 304 => 'unverändert', 204 => 'kein Bild'];
?>
<section class="card" id="akku">
    <h2>Akku &amp; Meldungen</h2>
    <?php if ($battPct !== null && $battPct <= 15): ?>
        <p class="batt-alert">Akku bald leer (<?= (int) $battPct ?> %) – bitte laden.
            <?php if ($battPct <= 10): ?>Unter 10 % meldet sich der Rahmen ggf. erst nach dem Laden wieder.<?php endif; ?></p>
    <?php endif; ?>
    <p class="row batt-range">
        <a class="button <?= $range === 7 ? '' : 'secondary' ?>" href="/frames/<?= $id ?>?range=7#akku">7 Tage</a>
        <a class="button <?= $range === 30 ? '' : 'secondary' ?>" href="/frames/<?= $id ?>?range=30#akku">30 Tage</a>
    </p>
    <?= $chart ?>
    <dl>
        <dt>Verbrauch</dt><dd><?php if ($trend === null): ?><span class="muted">noch zu wenig Daten (mind. 2 Tage ohne Laden)</span><?php else: ?>
            <?= e(number_format(max(0.0, $trend->percentPerDay), 1, ',', '')) ?> % pro Tag<?php if ($trend->daysUntilTarget !== null): ?>
            · bis 10 % noch ca. <?= (int) round($trend->daysUntilTarget) ?> Tage<?php endif; ?><?php endif; ?></dd>
        <dt>Letzte 24 h</dt><dd><?= $contacts24 ?> Meldungen, davon <?= $images24 ?> mit neuem Bild</dd>
    </dl>
    <?php if ($recent !== []): ?>
    <details>
        <summary>Letzte Meldungen</summary>
        <table class="contacts">
            <thead><tr><th>Zeit</th><th>Antwort</th><th>Schlaf</th><th>Akku</th></tr></thead>
            <tbody>
            <?php foreach ($recent as $c): ?>
                <tr><td><?= e(fmt_time($c['at'], $tz)) ?></td>
                    <td><?= e($statusText[$c['status']] ?? (string) $c['status']) ?></td>
                    <td><?= e($dur($c['wake_s'])) ?></td>
                    <td><?= e($c['battery_mv'] === null ? '–' : \PicPakFeeder\Device\Battery::percent($c['battery_mv']) . ' %') ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </details>
    <?php endif; ?>
</section>

<?php
$pausedUntil = Database::parseTs($frame['paused_until'] ?? null);
$paused = $pausedUntil !== null && $pausedUntil > $now;
$tzObj = new \DateTimeZone($tz);
// Vorschlag: nächster Sonntag 18:00 (mindestens morgen)
$suggest = $now->setTimezone($tzObj)->modify('+1 day')->modify('sunday this week')->setTime(18, 0);
?>
<section class="card" id="pause">
    <h2>Pause</h2>
    <?php if ($paused): ?>
        <p><strong class="status-paused">Pausiert bis <?= e(fmt_time($pausedUntil, $tz)) ?></strong> – der Rahmen meldet sich bis dahin höchstens einmal täglich und wechselt kein Bild.</p>
        <form method="post" action="/frames/<?= $id ?>/pause/clear" class="row">
            <?= csrf_field($csrf) ?>
            <button type="submit" class="secondary">Pause beenden</button>
        </form>
        <p class="muted">Beenden wirkt ab der nächsten vereinbarten Meldung (<?= e(fmt_time(Database::parseTs($frame['expected_next_at']), $tz)) ?>).</p>
    <?php else: ?>
        <form method="post" action="/frames/<?= $id ?>/pause" class="row">
            <?= csrf_field($csrf) ?>
            <label>Pausieren bis
                <input type="datetime-local" name="until" required
                       value="<?= e($suggest->format('Y-m-d\TH:i')) ?>"
                       min="<?= e($now->setTimezone($tzObj)->format('Y-m-d\TH:i')) ?>"></label>
            <button type="submit">Pausieren</button>
        </form>
        <p class="muted">Spart Batterie, z. B. übers Wochenende. Wirkt ab der nächsten Meldung des Rahmens (<?= e(fmt_time(Database::parseTs($frame['expected_next_at']), $tz)) ?>); danach läuft er wieder nach Wochenplan.</p>
    <?php endif; ?>
</section>

<section class="card" id="concierge">
    <h2>Modus &amp; Concierge</h2>
    <form method="post" action="/frames/<?= $id ?>/mode" class="row">
        <?= csrf_field($csrf) ?>
        <label><input type="radio" name="mode" value="images" <?= $frame['mode'] !== 'push' ? 'checked' : '' ?>> Bilder <span class="muted">(Playlist)</span></label>
        <label><input type="radio" name="mode" value="push" <?= $frame['mode'] === 'push' ? 'checked' : '' ?>> Concierge <span class="muted">(nur Live-Bild aus der Push-API)</span></label>
        <button type="submit">Modus speichern</button>
    </form>
    <p class="muted">Der Modus gilt ab der nächsten Meldung des Rahmens. Zeitplan und Pause gelten in beiden Modi.</p>

    <h3>Live-Bild</h3>
    <?php if ($live !== null): ?>
        <p><img class="pixel" src="/images/<?= e($live['public_id']) ?>/preview.png?v=<?= e(substr((string) $live['frame_sha256'], 0, 12)) ?>" alt="Live-Bild" width="200" height="150"></p>
        <p class="muted">ETag <?= e(substr((string) $live['frame_sha256'], 0, 12)) ?>…<?= $frame['mode'] !== 'push' ? ' – wird erst im Modus „Concierge“ angezeigt.' : '' ?></p>
    <?php else: ?>
        <p class="muted">Noch kein Upload. Im Modus „Concierge“ behält der Rahmen bis dahin sein aktuelles Bild.</p>
    <?php endif; ?>

    <h3>Upload-Schlüssel</h3>
    <?php if ($uploadKey !== null): ?>
        <dl>
            <dt>Schlüssel</dt><dd><?= e($uploadKey['key_hint'] . '…') ?></dd>
            <dt>Erstellt</dt><dd><?= e(fmt_time(Database::parseTs($uploadKey['created_at']), $tz)) ?></dd>
            <dt>Zuletzt genutzt</dt><dd><?= e(fmt_time(Database::parseTs($uploadKey['last_used_at']), $tz)) ?></dd>
        </dl>
    <?php else: ?>
        <p class="muted">Kein aktiver Upload-Schlüssel.</p>
    <?php endif; ?>
    <p class="muted">Endpunkt: <code>PUT /api/push/v1/frames/<?= $id ?>/image</code></p>
    <div class="row">
        <form method="post" action="/frames/<?= $id ?>/upload-key"<?= $uploadKey !== null ? ' data-confirm="Neuen Upload-Schlüssel erzeugen? Der alte wird sofort ungültig."' : '' ?>>
            <?= csrf_field($csrf) ?>
            <button type="submit" class="secondary"><?= $uploadKey !== null ? 'Upload-Schlüssel neu erzeugen' : 'Upload-Schlüssel erzeugen' ?></button>
        </form>
        <?php if ($uploadKey !== null): ?>
        <form method="post" action="/frames/<?= $id ?>/upload-key/revoke" data-confirm="Upload-Schlüssel widerrufen? Uploads damit werden sofort abgewiesen.">
            <?= csrf_field($csrf) ?>
            <button type="submit" class="secondary">Upload-Schlüssel widerrufen</button>
        </form>
        <?php endif; ?>
    </div>

    <h3 id="quelle">Externe Quelle</h3>
    <p class="muted">Optional: Bei jeder Meldung des Rahmens im Modus „Concierge“ holt der Feeder das aktuelle Bild von
        dieser URL (höchstens 4 s, nur https, keine Weiterleitungen). Antwortet die Quelle nicht oder mit Fehler, zeigt
        der Rahmen das zuletzt geholte Bild. Die Push-API funktioniert weiter.</p>
    <?php if ($pullUnavailable !== null): ?>
        <p class="flash flash-error">Nicht verfügbar: <?= e($pullUnavailable) ?></p>
    <?php endif; ?>
    <?php if ($pullSource !== null):
        $pullStatusText = [
            '200' => 'neues Bild übernommen', '304' => 'unverändert', '204' => 'Quelle hat noch kein Bild',
            '401' => 'Schlüssel abgelehnt', '404' => 'nicht gefunden oder abgeschaltet', '429' => 'gedrosselt',
            'timeout' => 'Zeitüberschreitung', 'network' => 'Verbindung fehlgeschlagen', 'redirect' => 'Weiterleitung (nicht verfolgt)',
            'too_large' => 'Antwort größer als 2 MB', 'invalid_image' => 'ungültiges Bild', 'key_error' => 'Schlüssel nicht lesbar – bitte neu eintragen',
        ];
        $pullStatus = $pullSource['last_status'] === null ? null : (string) $pullSource['last_status'];
        $pullWait = Database::parseTs($pullSource['retry_after'] ?? null);
    ?>
        <dl>
            <dt>URL</dt><dd><code><?= e($pullSource['url']) ?></code></dd>
            <dt>Schlüssel</dt><dd>…<?= e($pullSource['key_hint']) ?></dd>
            <dt>Letzter Abruf</dt><dd><?= e(fmt_time(Database::parseTs($pullSource['last_fetch_at']), $tz)) ?><?php if ($pullStatus !== null): ?>
                · <?= e($pullStatus) ?> (<?= e($pullStatusText[$pullStatus] ?? 'Fehler der Quelle') ?>)<?php endif; ?>
                <?php if ($pullSource['upstream_etag'] !== null): ?>· ETag <?= e(substr((string) $pullSource['upstream_etag'], 0, 12)) ?>…<?php endif; ?></dd>
            <?php if ($pullWait !== null && $pullWait > $now): ?>
                <dt>Nächster Versuch</dt><dd>frühestens <?= e(fmt_time($pullWait, $tz)) ?></dd>
            <?php endif; ?>
        </dl>
        <?php if ($frame['mode'] !== 'push'): ?>
            <p class="muted">Abgefragt wird nur im Modus „Concierge“.</p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($pullUnavailable === null): ?>
    <form method="post" action="/frames/<?= $id ?>/source">
        <?= csrf_field($csrf) ?>
        <div class="row">
            <label>URL <input type="url" name="url" required maxlength="2048" pattern="https://.+"
                              placeholder="https://example.org/geraet/v1/picpak/bild"
                              value="<?= e($pullSource['url'] ?? '') ?>"></label>
            <label>Schlüssel <input type="password" name="key" autocomplete="off" maxlength="512"
                                    <?= $pullSource === null ? 'required' : '' ?>
                                    placeholder="<?= $pullSource === null ? 'Bearer-Schlüssel der Quelle' : 'leer lassen = unverändert' ?>"></label>
            <button type="submit"><?= $pullSource === null ? 'Quelle speichern' : 'Quelle ändern' ?></button>
        </div>
        <p class="muted">Der Schlüssel wird verschlüsselt gespeichert und nie wieder angezeigt, nur seine letzten vier Zeichen.</p>
    </form>
    <?php endif; ?>
    <?php if ($pullSource !== null): ?>
    <div class="row">
        <?php if ($pullUnavailable === null): ?>
        <form method="post" action="/frames/<?= $id ?>/source/test">
            <?= csrf_field($csrf) ?>
            <button type="submit" class="secondary">Quelle testen</button>
        </form>
        <?php endif; ?>
        <form method="post" action="/frames/<?= $id ?>/source/delete" data-confirm="Externe Quelle entfernen? Das zuletzt geholte Bild bleibt im Live-Bildplatz.">
            <?= csrf_field($csrf) ?>
            <button type="submit" class="secondary">Quelle entfernen</button>
        </form>
    </div>
    <?php endif; ?>
</section>

<section class="card" id="playlist">
    <h2>Playlist</h2>
    <?php if ($frame['mode'] === 'push'): ?>
        <p class="muted">Modus „Concierge“: Die Playlist wird gerade nicht angezeigt.</p>
    <?php endif; ?>
    <?php if ($entries === []): ?>
        <p class="muted">Noch keine Bilder zugeordnet – der Rahmen behält sein aktuelles Bild.</p>
    <?php else: ?>
        <ol class="playlist">
        <?php foreach ($entries as $i => $entry): ?>
            <li class="<?= (int) $entry['id'] === (int) ($frame['current_entry_id'] ?? 0) ? 'current' : '' ?>">
                <img class="pixel" src="/images/<?= e($entry['image_public_id']) ?>/preview.png" alt="" width="100" height="75">
                <span class="title"><?= e($entry['title']) ?></span>
                <form method="post" action="/frames/<?= $id ?>/playlist" class="inline">
                    <?= csrf_field($csrf) ?>
                    <input type="hidden" name="entry" value="<?= e($entry['id']) ?>">
                    <button name="action" value="up" <?= $i === 0 ? 'disabled' : '' ?> title="nach oben">↑</button>
                    <button name="action" value="down" <?= $i === count($entries) - 1 ? 'disabled' : '' ?> title="nach unten">↓</button>
                    <button name="action" value="remove" class="danger" title="entfernen">✕</button>
                </form>
            </li>
        <?php endforeach; ?>
        </ol>
        <form method="post" action="/frames/<?= $id ?>/advance">
            <?= csrf_field($csrf) ?>
            <button type="submit">Nächstes Bild</button>
        </form>
    <?php endif; ?>

    <?php if ($available !== []): ?>
        <h3>Bild hinzufügen</h3>
        <div class="picker">
        <?php foreach ($available as $img): ?>
            <form method="post" action="/frames/<?= $id ?>/playlist">
                <?= csrf_field($csrf) ?>
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="image" value="<?= e($img['public_id']) ?>">
                <button type="submit" class="tile" title="<?= e($img['title']) ?> hinzufügen">
                    <img class="pixel" src="/images/<?= e($img['public_id']) ?>/preview.png" alt="<?= e($img['title']) ?>" width="100" height="75">
                </button>
            </form>
        <?php endforeach; ?>
        </div>
    <?php elseif ($entries === []): ?>
        <p><a href="/images">Zuerst Bilder hochladen</a></p>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Zeitplan &amp; Bildwechsel</h2>
    <form method="post" action="/frames/<?= $id ?>/settings">
        <?= csrf_field($csrf) ?>
        <div class="row">
            <label>Meldeintervall
                <select name="poll_interval_s">
                <?php foreach (FrameController::POLL_INTERVALS as $s => $label): ?>
                    <option value="<?= $s ?>" <?= (int) $frame['poll_interval_s'] === $s ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
                </select>
            </label>
            <label>Bildwechsel
                <select name="switch_mode">
                    <option value="interval" <?= $frame['switch_mode'] === 'interval' ? 'selected' : '' ?>>automatisch</option>
                    <option value="manual" <?= $frame['switch_mode'] === 'manual' ? 'selected' : '' ?>>nur manuell</option>
                </select>
            </label>
            <label>Wechselintervall
                <select name="switch_interval_s">
                <?php foreach (FrameController::SWITCH_INTERVALS as $s => $label): ?>
                    <option value="<?= $s ?>" <?= (int) $frame['switch_interval_s'] === $s ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
                </select>
            </label>
            <label>Zeitzone <input name="timezone" value="<?= e($tz) ?>" maxlength="64"></label>
        </div>

        <p class="muted">Aktive Zeiten: Nur darin meldet sich der Rahmen im Meldeintervall, sonst schläft er bis zum
            nächsten Zeitfenster. Kein Tag aktiv = immer aktiv.</p>
        <table class="schedule">
        <?php foreach (FrameController::WEEKDAYS as $day => $label): $w = $windows[$day] ?? null; ?>
            <tr>
                <td><label><input type="checkbox" name="days[<?= $day ?>][active]" value="1" <?= $w !== null ? 'checked' : '' ?>> <?= e($label) ?></label></td>
                <td><input type="time" name="days[<?= $day ?>][from]" value="<?= e($w !== null ? $hhmm($w->startMinute) : '07:00') ?>"></td>
                <td>bis</td>
                <td><input type="time" name="days[<?= $day ?>][to]" value="<?= e($w !== null ? ($w->endMinute === 1440 ? '00:00' : $hhmm($w->endMinute)) : '19:00') ?>"></td>
            </tr>
        <?php endforeach; ?>
        </table>
        <div class="row">
            <button type="submit">Speichern</button>
            <button type="submit" name="preset" value="workdays" class="secondary">Vorlage: werktags 7–19 Uhr</button>
            <button type="submit" name="preset" value="always" class="secondary">Immer aktiv</button>
        </div>
    </form>
</section>

<section class="card">
    <h2>Verwaltung</h2>
    <form method="post" action="/frames/<?= $id ?>/rename" class="row">
        <?= csrf_field($csrf) ?>
        <input name="name" value="<?= e($frame['name']) ?>" maxlength="64" required>
        <button type="submit" class="secondary">Umbenennen</button>
    </form>
    <div class="row">
        <form method="post" action="/frames/<?= $id ?>/key" data-confirm="Neuen Key erzeugen? Der alte Key wird sofort ungültig.">
            <?= csrf_field($csrf) ?>
            <button type="submit" class="secondary">Key neu erzeugen</button>
        </form>
        <?php if ($frame['key_hash'] !== null): ?>
        <form method="post" action="/frames/<?= $id ?>/key/revoke" data-confirm="Key widerrufen? Der Rahmen kann sich danach nicht mehr anmelden.">
            <?= csrf_field($csrf) ?>
            <button type="submit" class="secondary">Key widerrufen</button>
        </form>
        <?php endif; ?>
        <form method="post" action="/frames/<?= $id ?>/delete" data-confirm="Rahmen „<?= e($frame['name']) ?>“ wirklich löschen?">
            <?= csrf_field($csrf) ?>
            <button type="submit" class="danger">Rahmen löschen</button>
        </form>
    </div>
</section>
