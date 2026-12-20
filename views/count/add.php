<?php
/**
 * @var list<array<string,mixed>> $lists
 * @var array<string,mixed> $old
 * @var array<string,string> $errors
 * @var list<string> $units
 */
$this->setTitle(t('count.add_title'));
$grouped = count(array_unique(array_map(static fn (array $l): int => (int) $l['inventory_id'], $lists))) > 1;
?>
<div class="narrow">
    <p class="breadcrumb"><a href="<?= e(url('/')) ?>"><?= e(t('nav.count')) ?></a></p>
    <h1><?= e(t('count.add_title')) ?></h1>
    <p class="muted"><?= e(t('count.add_intro')) ?></p>

    <form method="post" action="<?= e(url('/count/add')) ?>" class="form card" autocomplete="off">
        <?= csrf_field() ?>
        <div class="form-row">
            <label for="list_id"><?= e(t('list.list')) ?></label>
            <select id="list_id" name="list_id" required<?= invalid($errors, 'list_id') ?>>
                <option value=""><?= e(t('common.choose')) ?></option>
                <?php foreach ($lists as $list): ?>
                    <option value="<?= e((string) $list['id']) ?>"<?= selected(old($old, 'list_id') === (string) $list['id']) ?>>
                        <?= $grouped ? e((string) $list['inventory_name']) . ' › ' : '' ?><?= e((string) $list['name']) ?><?= (string) $list['location'] !== '' ? ' – ' . e((string) $list['location']) : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'list_id') ?>
        </div>
        <div class="form-row">
            <label for="name"><?= e(t('item.name')) ?></label>
            <input id="name" name="name" type="text" required maxlength="255" value="<?= e(old($old, 'name')) ?>"<?= invalid($errors, 'name') ?>>
            <?= field_error($errors, 'name') ?>
        </div>
        <div class="grid-2">
            <div class="form-row">
                <label for="article_no"><?= e(t('item.article_no')) ?></label>
                <input id="article_no" name="article_no" type="text" maxlength="100" value="<?= e(old($old, 'article_no')) ?>">
            </div>
            <div class="form-row">
                <label for="unit"><?= e(t('item.unit')) ?></label>
                <input id="unit" name="unit" type="text" maxlength="50" list="units" value="<?= e(old($old, 'unit')) ?>">
                <datalist id="units"><?php foreach ($units as $unit): ?><option value="<?= e($unit) ?>"><?php endforeach; ?></datalist>
            </div>
        </div>
        <div class="form-row">
            <label for="quantity"><?= e(t('count.quantity')) ?></label>
            <input id="quantity" name="quantity" type="text" inputmode="decimal" required value="<?= e(old($old, 'quantity')) ?>"<?= invalid($errors, 'quantity') ?>>
            <?= field_error($errors, 'quantity') ?>
        </div>
        <div class="form-row">
            <label for="note"><?= e(t('item.note')) ?></label>
            <input id="note" name="note" type="text" maxlength="500" value="<?= e(old($old, 'note')) ?>">
        </div>
        <div class="actions">
            <button type="submit" class="btn btn-primary"><?= e(t('count.add_submit')) ?></button>
            <a class="btn btn-secondary" href="<?= e(url('/')) ?>"><?= e(t('common.cancel')) ?></a>
        </div>
    </form>
</div>
