<?php
/**
 * @var bool $sent
 * @var string $email
 */
$this->setTitle(t('auth.forgot_title'));
?>
<h1><?= e(t('auth.forgot_title')) ?></h1>
<?php if ($sent): ?>
    <div class="alert alert-success" role="status"><?= e(t('auth.forgot_sent')) ?></div>
<?php else: ?>
    <p class="muted"><?= e(t('auth.forgot_intro')) ?></p>
    <form method="post" action="<?= e(url('/password/forgot')) ?>" class="form">
        <?= csrf_field() ?>
        <div class="form-row">
            <label for="email"><?= e(t('user.email')) ?></label>
            <input id="email" name="email" type="email" required autocomplete="email" autofocus value="<?= e($email) ?>">
        </div>
        <button type="submit" class="btn btn-primary btn-block"><?= e(t('auth.forgot_submit')) ?></button>
    </form>
<?php endif; ?>
<p class="guest-links"><a href="<?= e(url('/login')) ?>"><?= e(t('auth.back_to_login')) ?></a></p>
