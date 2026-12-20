<?php
/**
 * @var \OpenInventory\Service\Owner $owner
 * @var array<string,mixed>|null $list
 * @var array<string,mixed> $old
 * @var array<string,string> $errors
 */
$isNew = $list === null;
$this->setTitle(t($isNew ? 'list.add' : 'list.edit'));
$action = $isNew ? $owner->path('/lists') : $owner->path('/lists/' . (int) $list['id'] . '/edit');
$back = $isNew ? $owner->path() : $owner->path('/lists/' . (int) $list['id']);
?>
<div class="narrow">
    <?= $this->partial('partials/breadcrumb', ['owner' => $owner, 'list' => $list]) ?>
    <h1><?= e(t($isNew ? 'list.add' : 'list.edit')) ?></h1>
    <?= $this->partial('partials/context', ['owner' => $owner]) ?>
    <form method="post" action="<?= e(url($action)) ?>" class="form card">
        <?= csrf_field() ?>
        <div class="form-row">
            <label for="name"><?= e(t('list.name')) ?></label>
            <input id="name" name="name" type="text" required maxlength="190" autofocus value="<?= e(old($old, 'name')) ?>"<?= invalid($errors, 'name') ?>>
            <p class="hint"><?= e(t('list.name_hint')) ?></p>
            <?= field_error($errors, 'name') ?>
        </div>
        <div class="form-row">
            <label for="location"><?= e(t('list.location')) ?></label>
            <input id="location" name="location" type="text" maxlength="190" value="<?= e(old($old, 'location')) ?>">
            <p class="hint"><?= e(t('list.location_hint')) ?></p>
        </div>
        <div class="actions">
            <button type="submit" class="btn btn-primary"><?= e(t('common.save')) ?></button>
            <a class="btn btn-secondary" href="<?= e(url($back)) ?>"><?= e(t('common.cancel')) ?></a>
        </div>
    </form>
</div>
