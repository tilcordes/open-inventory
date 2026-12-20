<?php
/**
 * @var array<string,string> $errors
 * @var array<string,mixed> $old
 * @var string $keyLocation
 * @var int $minLength
 */

use OpenInventory\I18n;

$this->setTitle(t('setup.title'));
?>
<h1><?= e(t('setup.title')) ?></h1>
<p class="muted"><?= e(t('setup.intro')) ?></p>

<p class="lang-switch">
    <?php foreach (I18n::LANGUAGES as $code => $label): ?>
        <a href="<?= e(url('/setup', ['lang' => $code])) ?>"<?= lang() === $code ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</p>

<form method="post" action="<?= e(url('/setup', ['lang' => lang()])) ?>" class="form" novalidate>
    <?= csrf_field() ?>

    <div class="form-row">
        <label for="setup_key"><?= e(t('setup.key')) ?></label>
        <input id="setup_key" name="setup_key" type="text" required autocomplete="off" spellcheck="false" value="<?= e(old($old, 'setup_key')) ?>"<?= invalid($errors, 'setup_key') ?>>
        <p class="hint"><?= e(t('setup.key_hint', ['file' => $keyLocation])) ?></p>
        <?= field_error($errors, 'setup_key') ?>
    </div>

    <fieldset>
        <legend><?= e(t('setup.organisation')) ?></legend>
        <div class="form-row">
            <label for="company_name"><?= e(t('settings.company_name')) ?></label>
            <input id="company_name" name="company_name" type="text" maxlength="190" value="<?= e(old($old, 'company_name')) ?>">
            <p class="hint"><?= e(t('settings.company_name_hint')) ?></p>
        </div>
        <div class="form-row">
            <label for="language"><?= e(t('settings.language')) ?></label>
            <select id="language" name="language">
                <?php foreach (I18n::LANGUAGES as $code => $label): ?>
                    <option value="<?= e($code) ?>"<?= selected(old($old, 'language', lang()) === $code) ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="grid-2">
            <div class="form-row">
                <label for="currency_symbol"><?= e(t('settings.currency_symbol')) ?></label>
                <input id="currency_symbol" name="currency_symbol" type="text" maxlength="10" value="<?= e(old($old, 'currency_symbol', '€')) ?>">
            </div>
            <div class="form-row">
                <label for="currency_code"><?= e(t('settings.currency_code')) ?></label>
                <input id="currency_code" name="currency_code" type="text" maxlength="3" value="<?= e(old($old, 'currency_code', 'EUR')) ?>"<?= invalid($errors, 'currency_code') ?>>
                <?= field_error($errors, 'currency_code') ?>
            </div>
        </div>
    </fieldset>

    <fieldset>
        <legend><?= e(t('setup.admin')) ?></legend>
        <div class="form-row">
            <label for="name"><?= e(t('user.name')) ?></label>
            <input id="name" name="name" type="text" required maxlength="190" autocomplete="name" value="<?= e(old($old, 'name')) ?>"<?= invalid($errors, 'name') ?>>
            <?= field_error($errors, 'name') ?>
        </div>
        <div class="form-row">
            <label for="email"><?= e(t('user.email')) ?></label>
            <input id="email" name="email" type="email" required maxlength="190" autocomplete="email" value="<?= e(old($old, 'email')) ?>"<?= invalid($errors, 'email') ?>>
            <?= field_error($errors, 'email') ?>
        </div>
        <div class="form-row">
            <label for="password"><?= e(t('password.new')) ?></label>
            <input id="password" name="password" type="password" required minlength="<?= e((string) $minLength) ?>" autocomplete="new-password"<?= invalid($errors, 'password') ?>>
            <p class="hint"><?= e(t('password.rules', ['min' => $minLength])) ?></p>
            <?= field_error($errors, 'password') ?>
        </div>
        <div class="form-row">
            <label for="password_confirmation"><?= e(t('password.confirm')) ?></label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"<?= invalid($errors, 'password_confirmation') ?>>
            <?= field_error($errors, 'password_confirmation') ?>
        </div>
    </fieldset>

    <button type="submit" class="btn btn-primary btn-block"><?= e(t('setup.submit')) ?></button>
</form>
