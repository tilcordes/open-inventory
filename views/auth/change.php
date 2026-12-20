<?php
/**
 * @var array<string,string> $errors
 * @var bool $forced
 * @var int $minLength
 */
$this->setTitle(t('password.change_title'));
?>
<?php if (!$forced): ?><div class="narrow"><?php endif; ?>
<h1><?= e(t('password.change_title')) ?></h1>
<?php if ($forced): ?>
    <div class="alert alert-info" role="status"><?= e(t('password.change_forced')) ?></div>
<?php endif; ?>
<form method="post" action="<?= e(url('/password/change')) ?>" class="form<?= $forced ? '' : ' card' ?>">
    <?= csrf_field() ?>
    <div class="form-row">
        <label for="current_password"><?= e(t($forced ? 'password.current_temporary' : 'password.current')) ?></label>
        <input id="current_password" name="current_password" type="password" required autocomplete="current-password" autofocus<?= invalid($errors, 'current_password') ?>>
        <?= field_error($errors, 'current_password') ?>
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
    <button type="submit" class="btn btn-primary<?= $forced ? ' btn-block' : '' ?>"><?= e(t('password.change_submit')) ?></button>
</form>
<?php if ($forced): ?>
    <form method="post" action="<?= e(url('/logout')) ?>" class="guest-links">
        <?= csrf_field() ?>
        <button type="submit" class="link-button"><?= e(t('nav.logout')) ?></button>
    </form>
<?php else: ?></div><?php endif; ?>
