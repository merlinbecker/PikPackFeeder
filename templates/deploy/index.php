<?php /** @var array{hash: string, hint: string, created_at: string}|null $token @var string $csrf */ ?>
<section class="card" id="deploy">
    <h1>Deploy</h1>
    <p>Der Deploy-Workflow in GitHub lädt den Code per FTPS hoch und ruft danach den Migrations-Endpunkt auf. Dafür
        braucht er den <strong>Deploy-Token</strong> als Secret <code>DEPLOY_TOKEN</code> im passenden Environment.
        Jede Stage (dev, prod) hat ihren eigenen Token.</p>
    <?php if ($token !== null): ?>
        <dl>
            <dt>Token</dt><dd id="deploy-token-hint"><?= e($token['hint']) ?>…</dd>
            <dt>Erzeugt</dt><dd><?= e($token['created_at'] !== '' ? fmt_time(new DateTimeImmutable($token['created_at'])) : '–') ?></dd>
        </dl>
    <?php else: ?>
        <p class="muted" id="deploy-token-missing">Noch kein Deploy-Token eingerichtet. Ohne Token schlägt der Schritt
            „Migrationen“ im Deploy-Workflow fehl.</p>
    <?php endif; ?>
    <div class="row">
        <form method="post" action="/deploy/token"<?= $token !== null ? ' data-confirm="Neuen Deploy-Token erzeugen? Der bisherige wird sofort ungültig; das Secret DEPLOY_TOKEN in GitHub muss danach ersetzt werden."' : '' ?>>
            <?= csrf_field($csrf) ?>
            <button type="submit"><?= $token !== null ? 'Deploy-Token neu erzeugen' : 'Deploy-Token erzeugen' ?></button>
        </form>
        <?php if ($token !== null): ?>
        <form method="post" action="/deploy/token/revoke" data-confirm="Deploy-Token widerrufen? Deploys können dann keine Migrationen mehr anstoßen.">
            <?= csrf_field($csrf) ?>
            <button type="submit" class="secondary">Widerrufen</button>
        </form>
        <?php endif; ?>
    </div>
    <p class="muted">Anleitung: <code>docs/anleitung-deploy.md</code> im Repository.</p>
</section>
