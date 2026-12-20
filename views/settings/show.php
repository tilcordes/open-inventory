<?php
/**
 * @var array<string,mixed> $values
 * @var array<string,string> $errors
 * @var bool $hasLogo
 * @var string $logoVersion
 * @var bool $logoOnExports
 * @var bool $gd
 * @var array<string,string> $mail
 * @var bool $mailConfigured
 * @var bool $urlEditable
 * @var int $maxUpload
 */

use OpenInventory\I18n;
use OpenInventory\Permissions as P;

$this->setTitle(t('settings.title'));
?>
<div class="page-header">
    <h1><?= e(t('settings.title')) ?></h1>
    <?php if (can(P::SETTINGS, P::RIGHTS)): ?>
        <div class="actions"><a class="btn btn-secondary" href="<?= e(url('/settings/audit')) ?>"><?= e(t('audit.title')) ?></a></div>
    <?php endif; ?>
</div>

<div class="settings-grid">
    <section class="card">
        <h2><?= e(t('settings.general')) ?></h2>
        <form method="post" action="<?= e(url('/settings')) ?>" class="form">
            <?= csrf_field() ?>
            <div class="form-row">
                <label for="company_name"><?= e(t('settings.company_name')) ?></label>
                <input id="company_name" name="company_name" type="text" maxlength="190" value="<?= e(old($values, 'company_name')) ?>">
                <p class="hint"><?= e(t('settings.company_name_hint')) ?></p>
            </div>
            <div class="form-row">
                <label for="language"><?= e(t('settings.language')) ?></label>
                <select id="language" name="language"<?= invalid($errors, 'language') ?>>
                    <?php foreach (I18n::LANGUAGES as $code => $label): ?>
                        <option value="<?= e($code) ?>"<?= selected(old($values, 'language') === $code) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="hint"><?= e(t('settings.language_hint')) ?></p>
                <?= field_error($errors, 'language') ?>
            </div>
            <div class="grid-2">
                <div class="form-row">
                    <label for="currency_symbol"><?= e(t('settings.currency_symbol')) ?></label>
                    <input id="currency_symbol" name="currency_symbol" type="text" maxlength="10" value="<?= e(old($values, 'currency_symbol')) ?>">
                </div>
                <div class="form-row">
                    <label for="currency_code"><?= e(t('settings.currency_code')) ?></label>
                    <input id="currency_code" name="currency_code" type="text" maxlength="3" value="<?= e(old($values, 'currency_code')) ?>"<?= invalid($errors, 'currency_code') ?>>
                    <?= field_error($errors, 'currency_code') ?>
                </div>
            </div>
            <div class="form-row">
                <label for="app_url"><?= e(t('settings.app_url')) ?></label>
                <input id="app_url" name="app_url" type="url" maxlength="255" value="<?= e(old($values, 'app_url')) ?>"<?= $urlEditable ? '' : ' readonly' ?><?= invalid($errors, 'app_url') ?>>
                <p class="hint"><?= e(t($urlEditable ? 'settings.app_url_hint' : 'settings.app_url_config')) ?></p>
                <?= field_error($errors, 'app_url') ?>
            </div>
            <button type="submit" class="btn btn-primary"><?= e(t('common.save')) ?></button>
        </form>
    </section>

    <section class="card">
        <h2><?= e(t('logo.title')) ?></h2>
        <?php if ($hasLogo): ?>
            <p class="logo-preview"><img src="<?= e(url('/logo', ['v' => $logoVersion])) ?>" alt="<?= e(t('logo.current')) ?>"></p>
            <form method="post" action="<?= e(url('/settings/logo/exports')) ?>" class="form logo-options">
                <?= csrf_field() ?>
                <div class="form-row">
                    <label class="checkbox"><input type="checkbox" name="logo_on_exports" value="1"<?= checked($logoOnExports) ?>> <?= e(t('logo.on_exports')) ?></label>
                    <p class="hint"><?= e(t('logo.on_exports_hint')) ?></p>
                </div>
                <button type="submit" class="btn btn-secondary btn-small"><?= e(t('common.save')) ?></button>
            </form>
        <?php else: ?>
            <p class="muted"><?= e(t('logo.none')) ?></p>
        <?php endif; ?>
        <form method="post" action="<?= e(url('/settings/logo')) ?>" enctype="multipart/form-data" class="form">
            <?= csrf_field() ?>
            <div class="form-row">
                <label for="logo"><?= e(t('logo.upload')) ?></label>
                <input id="logo" name="logo" type="file" accept="image/png,image/jpeg" required>
                <p class="hint"><?= e(t('logo.hint', ['size' => (string) round($maxUpload / 1048576) . ' MB'])) ?><?= $gd ? '' : ' ' . e(t('logo.no_gd')) ?></p>
            </div>
            <button type="submit" class="btn btn-primary"><?= e(t('logo.upload_submit')) ?></button>
        </form>
        <?php if ($hasLogo): ?>
            <form method="post" action="<?= e(url('/settings/logo/delete')) ?>" class="section">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-danger btn-small" data-confirm="<?= e(t('logo.delete_confirm')) ?>"><?= e(t('logo.delete')) ?></button>
            </form>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2><?= e(t('settings.mail')) ?></h2>
        <p class="muted"><?= e(t('settings.mail_intro')) ?></p>
        <dl class="definition">
            <dt><?= e(t('settings.mail_transport')) ?></dt><dd><?= e($mail['transport']) ?></dd>
            <?php if ($mail['transport'] === 'smtp'): ?>
                <dt><?= e(t('settings.mail_server')) ?></dt><dd><?= e($mail['host'] !== '' ? $mail['host'] . ':' . $mail['port'] . ' (' . $mail['encryption'] . ')' : '–') ?></dd>
            <?php endif; ?>
            <dt><?= e(t('settings.mail_from')) ?></dt><dd><?= e($mail['from'] !== '' ? $mail['from'] : '–') ?></dd>
        </dl>
        <?php if (!$mailConfigured): ?>
            <p class="alert alert-warning"><?= e(t('settings.mail_not_configured')) ?></p>
        <?php elseif ($mail['transport'] === 'log'): ?>
            <p class="alert alert-warning"><?= e(t('settings.mail_log_warning')) ?></p>
        <?php endif; ?>
        <form method="post" action="<?= e(url('/settings/mail-test')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-secondary"<?= $mailConfigured ? '' : ' disabled' ?>><?= e(t('settings.mail_test')) ?></button>
        </form>
    </section>
</div>
