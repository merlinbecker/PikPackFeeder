<?php /** @var string $token */ ?>
<section class="card">
    <h1>Deploy-Token</h1>
    <p class="flash flash-error"><strong>Nur jetzt sichtbar.</strong> Der Token wird nicht gespeichert und kann später
        nicht erneut angezeigt werden – nur neu erzeugt. Ein vorheriger Deploy-Token ist ab sofort ungültig.</p>
    <div class="row">
        <code id="deploy-token" class="key"><?= e($token) ?></code>
        <button type="button" data-copy="deploy-token">Kopieren</button>
    </div>
    <h2>Eintragen</h2>
    <p>In GitHub: Repository → <strong>Settings</strong> → <strong>Environments</strong> → Environment dieser Stage
        (<code>dev</code> bzw. <code>production</code>) → <strong>Environment secrets</strong> → <strong>Add secret</strong>,
        Name <code>DEPLOY_TOKEN</code>, Wert: der Token oben.</p>
    <p class="muted">Nicht per Chat oder E-Mail weitergeben. Wer den Token hat, kann Migrationen anstoßen (nicht mehr).</p>
    <p><a class="button" href="/deploy">Fertig</a></p>
</section>
