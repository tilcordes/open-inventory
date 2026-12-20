<?php
/**
 * @var array<string,mixed>|null $target
 * @var array<string,mixed> $old
 * @var array<string,string> $errors
 * @var list<string> $permissions
 * @var bool $canAccount
 * @var bool $canRights
 * @var bool $isSelf
 * @var string|null $oneTimePassword
 * @var bool $mailConfigured
 */

use OpenInventory\Permissions as P;

$isNew = $target === null;
$this->setTitle(t($isNew ? 'user.new' : 'user.edit'));
$action = $isNew ? '/users' : '/users/' . (int) $target['id'] . '/edit';
$accountReadonly = $canAccount ? '' : ' readonly';
?>
<div class="narrow">
    <p class="breadcrumb"><a href="<?= e(url('/users')) ?>"><?= e(t('user.title')) ?></a></p>
    <h1><?= e($isNew ? t('user.new') : (string) $target['name']) ?></h1>

    <?php if ($oneTimePassword !== null): ?>
        <div class="alert alert-warning" role="alert">
            <p><?= e(t('user.one_time_password')) ?></p>
            <p><code class="secret"><?= e($oneTimePassword) ?></code></p>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url($action)) ?>" class="form card" autocomplete="off">
        <?= csrf_field() ?>
        <div class="form-row">
            <label for="name"><?= e(t('user.name')) ?></label>
            <input id="name" name="name" type="text" required maxlength="190"<?= $accountReadonly ?> value="<?= e(old($old, 'name')) ?>"<?= invalid($errors, 'name') ?>>
            <?= field_error($errors, 'name') ?>
        </div>
        <div class="form-row">
            <label for="email"><?= e(t('user.email')) ?></label>
            <input id="email" name="email" type="email" required maxlength="190"<?= $accountReadonly ?> value="<?= e(old($old, 'email')) ?>"<?= invalid($errors, 'email') ?>>
            <?= field_error($errors, 'email') ?>
        </div>

        <?php if (!$isNew && $canAccount && !$isSelf): ?>
            <div class="form-row">
                <label class="checkbox"><input type="checkbox" name="is_active" value="1"<?= checked((int) old($old, 'is_active', '1') === 1) ?>> <?= e(t('user.is_active')) ?></label>
                <p class="hint"><?= e(t('user.is_active_hint')) ?></p>
            </div>
        <?php endif; ?>

        <fieldset class="permissions"<?= $canRights ? '' : ' disabled' ?>>
            <legend><?= e(t('user.rights')) ?></legend>
            <p class="hint"><?= e(t($canRights ? 'user.rights_hint' : 'user.rights_readonly')) ?></p>
            <?php if ($canRights): ?>
                <p><button type="button" class="link-button" data-check-all="permissions[]"><?= e(t('user.grant_all')) ?></button></p>
            <?php endif; ?>
            <?php foreach (P::ALL as $permission): ?>
                <label class="checkbox permission">
                    <input type="checkbox" name="permissions[]" value="<?= e($permission) ?>"<?= checked(in_array($permission, $permissions, true)) ?>>
                    <span><strong><?= e(t('permission.' . $permission)) ?></strong><br><span class="muted small"><?= e(t('permission.' . $permission . '.hint')) ?></span></span>
                </label>
            <?php endforeach; ?>
            <?= field_error($errors, 'permissions') ?>
        </fieldset>

        <?php if ($isNew): ?>
            <div class="form-row">
                <label class="checkbox"><input type="checkbox" name="send_mail" value="1"<?= checked(old($old, 'send_mail') === '1') ?><?= $mailConfigured ? '' : ' disabled' ?>> <?= e(t('user.send_mail')) ?></label>
                <p class="hint"><?= e(t($mailConfigured ? 'user.send_mail_hint' : 'user.mail_not_configured')) ?></p>
            </div>
        <?php endif; ?>

        <div class="actions">
            <button type="submit" class="btn btn-primary"><?= e(t($isNew ? 'user.create' : 'common.save')) ?></button>
            <a class="btn btn-secondary" href="<?= e(url('/users')) ?>"><?= e(t('common.cancel')) ?></a>
        </div>
    </form>

    <?php if (!$isNew && $canAccount && !$isSelf): ?>
        <section class="section card danger-zone">
            <h2><?= e(t('common.more_actions')) ?></h2>
            <div class="actions">
                <form method="post" action="<?= e(url('/users/' . (int) $target['id'] . '/password')) ?>" class="inline-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-secondary" data-confirm="<?= e(t('user.reset_password_confirm')) ?>"><?= e(t('user.reset_password')) ?></button>
                </form>
                <form method="post" action="<?= e(url('/users/' . (int) $target['id'] . '/delete')) ?>" class="inline-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-danger" data-confirm="<?= e(t('user.delete_confirm', ['name' => (string) $target['name']])) ?>"><?= e(t('user.delete')) ?></button>
                </form>
            </div>
        </section>
    <?php endif; ?>
</div>
