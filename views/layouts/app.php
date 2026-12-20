<?php
/** @var string $content */

use OpenInventory\Permissions as P;

$app = app();
$path = $app->request->path;
$active = static fn (string $prefix): string => ($prefix === '/' ? ($path === '/' || str_starts_with($path, '/count')) : str_starts_with($path, $prefix)) ? ' aria-current="page"' : '';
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
<body>
<a class="skip-link" href="#main"><?= e(t('nav.skip')) ?></a>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="<?= e(url('/')) ?>">
            <?php if ($app->settings->hasLogo()): ?>
                <img class="brand-logo" src="<?= e(url('/logo', ['v' => $app->settings->get('logo_version', '1')])) ?>" alt="">
            <?php endif; ?>
            <span class="brand-name"><?= e($app->brandName()) ?></span>
        </a>
        <button type="button" class="menu-toggle" aria-controls="main-nav" aria-expanded="false">
            <span class="menu-toggle-bar"></span><span class="visually-hidden"><?= e(t('nav.menu')) ?></span>
        </button>
        <nav class="nav" id="main-nav" aria-label="<?= e(t('nav.main')) ?>">
            <a href="<?= e(url('/')) ?>"<?= $active('/') ?>><?= e(t('nav.count')) ?></a>
            <?php if (can(P::INVENTORY_VIEW, P::INVENTORY_HISTORY, P::INVENTORY_MANAGE, P::PRICES, P::EXPORT)): ?>
                <a href="<?= e(url('/inventories')) ?>"<?= $active('/inventories') ?>><?= e(t('nav.inventories')) ?></a>
            <?php endif; ?>
            <?php if (can(P::TEMPLATES, P::PRICES, P::INVENTORY_MANAGE)): ?>
                <a href="<?= e(url('/templates')) ?>"<?= $active('/templates') ?>><?= e(t('nav.templates')) ?></a>
            <?php endif; ?>
            <?php if (can(P::USERS, P::RIGHTS)): ?>
                <a href="<?= e(url('/users')) ?>"<?= $active('/users') ?>><?= e(t('nav.users')) ?></a>
            <?php endif; ?>
            <?php if (can(P::SETTINGS)): ?>
                <a href="<?= e(url('/settings')) ?>"<?= $active('/settings') ?>><?= e(t('nav.settings')) ?></a>
            <?php endif; ?>
            <span class="nav-spacer"></span>
            <?= $this->partial('partials/theme', ['class' => 'nav-theme']) ?>
            <a href="<?= e(url('/password/change')) ?>"<?= $active('/password') ?> class="nav-user" title="<?= e(t('nav.change_password')) ?>"><?= e($app->auth->name()) ?></a>
            <form method="post" action="<?= e(url('/logout')) ?>" class="nav-form">
                <?= csrf_field() ?>
                <button type="submit" class="link-button"><?= e(t('nav.logout')) ?></button>
            </form>
        </nav>
    </div>
</header>
<main id="main" class="container">
    <?= $this->partial('partials/flash') ?>
    <?= $content ?>
</main>
<footer class="footer">
    <span>Open Inventory <?= e(\OpenInventory\App::VERSION) ?></span>
</footer>
</body>
</html>
