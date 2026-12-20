<?php
/**
 * @var bool $valid
 * @var string $token
 * @var array<string,string> $errors
 * @var int $minLength
 */
$this->setTitle(t('password.reset_title'));
?>
<h1><?= e(t('password.reset_title')) ?></h1>
<?php if (!$valid): ?>
    <div class="alert alert-error" role="alert"><?= e(t('password.reset_invalid')) ?></div>
    <p class="guest-links"><a href="<?= e(url('/password/forgot')) ?>"><?= e(t('auth.forgot_link')) ?></a></p>
<?php else: ?>
    <form method="post" action="<?= e(url('/password/reset/' . $token)) ?>" class="form">
        <?= csrf_field() ?>
        <div class="form-row">
            <label for="password"><?= e(t('password.new')) ?></label>
            <input id="password" name="password" type="password" required minlength="<?= e((string) $minLength) ?>" autocomplete="new-password" autofocus<?= invalid($errors, 'password') ?>>
            <p class="hint"><?= e(t('password.rules', ['min' => $minLength])) ?></p>
            <?= field_error($errors, 'password') ?>
        </div>
        <div class="form-row">
            <label for="password_confirmation"><?= e(t('password.confirm')) ?></label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"<?= invalid($errors, 'password_confirmation') ?>>
            <?= field_error($errors, 'password_confirmation') ?>
        </div>
        <button type="submit" class="btn btn-primary btn-block"><?= e(t('password.reset_submit')) ?></button>
    </form>
<?php endif; ?>
