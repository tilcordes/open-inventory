<?php
/**
 * @var array<string,mixed> $inventory
 * @var array<string,mixed> $old
 * @var array<string,string> $errors
 */
$this->setTitle(t('inventory.edit'));
$path = '/inventories/' . (int) $inventory['id'];
?>
<div class="narrow">
    <p class="breadcrumb"><a href="<?= e(url('/inventories')) ?>"><?= e(t('inventory.title')) ?></a> › <a href="<?= e(url($path)) ?>"><?= e((string) $inventory['name']) ?></a></p>
    <h1><?= e(t('inventory.edit')) ?></h1>
    <form method="post" action="<?= e(url($path . '/edit')) ?>" class="form card">
        <?= csrf_field() ?>
        <div class="form-row">
            <label for="name"><?= e(t('inventory.name')) ?></label>
            <input id="name" name="name" type="text" required maxlength="190" value="<?= e(old($old, 'name')) ?>"<?= invalid($errors, 'name') ?>>
            <?= field_error($errors, 'name') ?>
        </div>
        <div class="form-row">
            <label for="inventory_date"><?= e(t('inventory.date')) ?></label>
            <input id="inventory_date" name="inventory_date" type="date" required value="<?= e(old($old, 'inventory_date')) ?>"<?= invalid($errors, 'inventory_date') ?>>
            <?= field_error($errors, 'inventory_date') ?>
        </div>
        <div class="actions">
            <button type="submit" class="btn btn-primary"><?= e(t('common.save')) ?></button>
            <a class="btn btn-secondary" href="<?= e(url($path)) ?>"><?= e(t('common.cancel')) ?></a>
        </div>
    </form>
</div>
