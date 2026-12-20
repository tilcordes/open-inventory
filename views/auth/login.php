<?php
/**
 * @var string $email
 * @var string|null $error
 */
$this->setTitle(t('auth.login'));
?>
<h1><?= e(t('auth.login')) ?></h1>
<?php if ($error !== null): ?>
    <div class="alert alert-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>
<form method="post" action="<?= e(url('/login')) ?>" class="form">
    <?= csrf_field() ?>
    <div class="form-row">
        <label for="email"><?= e(t('user.email')) ?></label>
        <input id="email" name="email" type="email" required autocomplete="username" autofocus value="<?= e($email) ?>">
    </div>
    <div class="form-row">
        <label for="password"><?= e(t('password.label')) ?></label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
    </div>
    <button type="submit" class="btn btn-primary btn-block"><?= e(t('auth.login_submit')) ?></button>
</form>
<p class="guest-links"><a href="<?= e(url('/password/forgot')) ?>"><?= e(t('auth.forgot_link')) ?></a></p>
