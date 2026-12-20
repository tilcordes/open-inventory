<?php
/**
 * @var \OpenInventory\Service\Owner $owner
 * @var array<string,mixed> $list
 * @var array<string,mixed>|null $item
 * @var array<string,mixed> $old
 * @var array<string,string> $errors
 * @var bool $canStructure
 * @var bool $canPrices
 * @var bool $canQuantities
 * @var list<string> $units
 */
$isNew = $item === null;
$this->setTitle(t($isNew ? 'item.add' : 'item.edit'));
$base = $owner->path('/lists/' . (int) $list['id']);
$action = $isNew ? $base . '/items' : $base . '/items/' . (int) $item['id'] . '/edit';
$readonly = $canStructure ? '' : ' readonly';
?>
<div class="narrow">
    <?= $this->partial('partials/breadcrumb', ['owner' => $owner, 'list' => $list]) ?>
    <h1><?= e(t($isNew ? 'item.add' : 'item.edit')) ?></h1>
    <?= $this->partial('partials/context', ['owner' => $owner]) ?>
    <form method="post" action="<?= e(url($action)) ?>" class="form card" autocomplete="off">
        <?= csrf_field() ?>
        <div class="form-row">
            <label for="name"><?= e(t('item.name')) ?></label>
            <input id="name" name="name" type="text" required maxlength="255"<?= $readonly ?> autofocus value="<?= e(old($old, 'name')) ?>"<?= invalid($errors, 'name') ?>>
            <?= field_error($errors, 'name') ?>
        </div>
        <div class="grid-2">
            <div class="form-row">
                <label for="article_no"><?= e(t('item.article_no')) ?></label>
                <input id="article_no" name="article_no" type="text" maxlength="100"<?= $readonly ?> value="<?= e(old($old, 'article_no')) ?>">
            </div>
            <div class="form-row">
                <label for="unit"><?= e(t('item.unit')) ?></label>
                <input id="unit" name="unit" type="text" maxlength="50" list="units"<?= $readonly ?> value="<?= e(old($old, 'unit')) ?>">
                <datalist id="units"><?php foreach ($units as $unit): ?><option value="<?= e($unit) ?>"><?php endforeach; ?></datalist>
            </div>
        </div>
        <div class="grid-2">
            <?php if ($canPrices): ?>
                <div class="form-row">
                    <label for="price"><?= e(t('item.price')) ?> (<?= e(app()->settings->currencySymbol()) ?>)</label>
                    <input id="price" name="price" type="text" inputmode="decimal" value="<?= e(old($old, 'price')) ?>"<?= invalid($errors, 'price') ?>>
                    <p class="hint"><?= e(t('item.price_hint')) ?></p>
                    <?= field_error($errors, 'price') ?>
                </div>
            <?php endif; ?>
            <?php if ($canQuantities): ?>
                <div class="form-row">
                    <label for="quantity"><?= e(t('count.quantity')) ?></label>
                    <input id="quantity" name="quantity" type="text" inputmode="decimal" value="<?= e(old($old, 'quantity')) ?>"<?= invalid($errors, 'quantity') ?>>
                    <p class="hint"><?= e(t('item.quantity_hint')) ?></p>
                    <?= field_error($errors, 'quantity') ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="form-row">
            <label for="note"><?= e(t('item.note')) ?></label>
            <input id="note" name="note" type="text" maxlength="500"<?= $readonly ?> value="<?= e(old($old, 'note')) ?>">
        </div>
        <div class="actions">
            <button type="submit" class="btn btn-primary"><?= e(t('common.save')) ?></button>
            <?php if ($isNew): ?>
                <button type="submit" name="action" value="save_and_new" class="btn btn-secondary"><?= e(t('item.save_and_new')) ?></button>
            <?php endif; ?>
            <a class="btn btn-secondary" href="<?= e(url($base)) ?>"><?= e(t('common.cancel')) ?></a>
        </div>
    </form>

    <?php if (!$isNew && $canStructure): ?>
        <form method="post" action="<?= e(url($base . '/items/' . (int) $item['id'] . '/delete')) ?>" class="section">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-danger" data-confirm="<?= e(t('item.delete_confirm', ['name' => (string) $item['name']])) ?>"><?= e(t('item.delete')) ?></button>
        </form>
    <?php endif; ?>
</div>
