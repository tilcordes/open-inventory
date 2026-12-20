<?php
/** @var string $content */

$app = app();
$pageTitle = $this->title();
?>
<!doctype html>
<html lang="<?= e(lang()) ?>" class="no-js" data-theme="<?= e($app->theme()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="<?= e(['system' => 'light dark', 'light' => 'light', 'dark' => 'dark'][$app->theme()]) ?>">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($pageTitle !== '' ? $pageTitle . ' · ' . $app->brandName() : $app->brandName()) ?></title>
    <link rel="stylesheet" href="<?= e(asset('assets/app.css')) ?>">
    <link rel="icon" href="<?= e(asset('assets/favicon.svg')) ?>" type="image/svg+xml">
    <script src="<?= e(asset('assets/app.js')) ?>" defer></script>
</head>
<body class="guest">
<main id="main" class="guest-main">
    <div class="guest-brand">
        <?php if (isset($app->settings) && $app->settings->hasLogo()): ?>
            <img class="guest-logo" src="<?= e(url('/logo', ['v' => $app->settings->get('logo_version', '1')])) ?>" alt="<?= e($app->brandName()) ?>">
        <?php else: ?>
            <svg class="guest-mark" viewBox="0 0 32 32" aria-hidden="true"><rect x="3" y="3" width="26" height="26" rx="6"/><path d="M10 16.5l4 4 8-9"/></svg>
        <?php endif; ?>
        <span class="guest-name"><?= e($app->brandName()) ?></span>
    </div>
    <div class="card guest-card">
        <?= $this->partial('partials/flash') ?>
        <?= $content ?>
    </div>
    <?php if (isset($app->session)): ?>
        <div class="guest-footer"><?= $this->partial('partials/theme', ['class' => 'guest-theme']) ?></div>
    <?php endif; ?>
</main>
</body>
</html>
