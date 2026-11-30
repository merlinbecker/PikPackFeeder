<?php /** @var string $content @var string $csrf @var bool $loggedIn @var list<array{type: string, message: string}> $flash */ ?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PicPakFeeder</title>
    <link rel="stylesheet" href="<?= asset('/assets/app.css') ?>">
    <script src="<?= asset('/assets/app.js') ?>" defer></script>
</head>
<body>
<header class="topbar">
    <a class="brand" href="/">PicPakFeeder</a>
    <?php if ($loggedIn): ?>
        <nav>
            <a href="/">Rahmen</a>
            <a href="/images">Bilder</a>
            <a href="/deploy">Deploy</a>
            <form method="post" action="/logout" class="inline">
                <?= csrf_field($csrf) ?>
                <button type="submit" class="link">Abmelden</button>
            </form>
        </nav>
    <?php endif; ?>
</header>
<main>
    <?php foreach ($flash as $f): ?>
        <p class="flash flash-<?= e($f['type']) ?>"><?= e($f['message']) ?></p>
    <?php endforeach; ?>
    <?= $content ?>
</main>
</body>
</html>
