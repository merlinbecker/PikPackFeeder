<?php /** @var list<array{frame: array<string, mixed>, live: ?array<string, mixed>, status: string, current: ?array<string, mixed>, count: int}> $rows @var string $csrf */
use PicPakFeeder\Db\Database;
?>
<h1>Rahmen</h1>

<?php if ($rows === []): ?>
    <p class="muted">Noch keine Rahmen. Lege unten den ersten an.</p>
<?php endif; ?>

<div class="grid">
<?php foreach ($rows as $row): $f = $row['frame']; $tz = (string) $f['timezone']; ?>
    <article class="card frame">
        <a class="thumb" href="/frames/<?= e($f['public_id']) ?>">
            <?php if ($f['mode'] === 'push'): ?>
                <?php if ($row['live'] !== null): ?>
                    <img class="pixel" src="/images/<?= e($row['live']['public_id']) ?>/preview.png?v=<?= e(substr((string) $row['live']['frame_sha256'], 0, 12)) ?>" alt="" width="200" height="150">
                <?php else: ?>
                    <span class="empty">noch kein Live-Bild</span>
                <?php endif; ?>
            <?php elseif ($row['current'] !== null): ?>
                <img class="pixel" src="/images/<?= e($row['current']['image_public_id']) ?>/preview.png" alt="" width="200" height="150">
            <?php else: ?>
                <span class="empty">kein Bild</span>
            <?php endif; ?>
        </a>
        <h2><a href="/frames/<?= e($f['public_id']) ?>"><?= e($f['name']) ?></a></h2>
        <dl>
            <dt>Status</dt>
            <dd class="status status-<?= e($row['status']) ?>">
                <?= e(['never' => 'noch nie gemeldet', 'ok' => 'in Ordnung', 'overdue' => 'überfällig'][$row['status']] ?? $row['status']) ?>
            </dd>
            <dt>Zuletzt gemeldet</dt><dd><?= e(fmt_time(Database::parseTs($f['last_seen_at']), $tz)) ?></dd>
            <dt>Nächste Meldung</dt><dd><?= e(fmt_time(Database::parseTs($f['expected_next_at']), $tz)) ?></dd>
            <?php $bp = \PicPakFeeder\Device\Battery::percent($f['battery_mv'] === null ? null : (int) $f['battery_mv']); ?>
            <dt>Batterie</dt><dd class="<?= $bp !== null && $bp <= 15 ? 'batt-low' : '' ?>"><?= e(\PicPakFeeder\Device\Battery::label($f['battery_mv'] === null ? null : (int) $f['battery_mv'])) ?><?= $bp !== null && $bp <= 15 ? ' – bitte laden' : '' ?></dd>
            <?php if ($f['mode'] === 'push'): ?><dt>Modus</dt><dd>Concierge (Live-Bild)</dd><?php else: ?>
            <dt>Playlist</dt><dd><?= e($row['count']) ?> Bild(er)</dd><?php endif; ?>
            <?php $pu = Database::parseTs($f['paused_until'] ?? null); if ($pu !== null && $pu > $now): ?><dt>Pause</dt><dd class="status-paused">bis <?= e(fmt_time($pu, $tz)) ?></dd><?php endif; ?>
            <?php if ($f['key_hash'] === null): ?><dt>Key</dt><dd class="status-overdue">widerrufen</dd><?php endif; ?>
        </dl>
    </article>
<?php endforeach; ?>
</div>

<section class="card">
    <h2>Neuen Rahmen anlegen</h2>
    <form method="post" action="/frames" class="row">
        <?= csrf_field($csrf) ?>
        <input name="name" maxlength="64" placeholder="z. B. Büro" required>
        <button type="submit">Anlegen</button>
    </form>
</section>
