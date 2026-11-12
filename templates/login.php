<?php /** @var string $csrf @var ?string $error */ ?>
<section class="card narrow">
    <h1>Anmelden</h1>
    <?php if ($error !== null): ?>
        <p class="flash flash-error"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="/login">
        <?= csrf_field($csrf) ?>
        <label>Benutzername <input name="username" autocomplete="username" required></label>
        <label>Passwort <input name="password" type="password" autocomplete="current-password" required></label>
        <button type="submit">Anmelden</button>
    </form>
</section>
