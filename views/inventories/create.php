<?php
/**
 * @var array<string,mixed> $old
 * @var array<string,string> $errors
 * @var list<array<string,mixed>> $templates
 */
$this->setTitle(t('inventory.start'));
?>
<div class="narrow">
    <p class="breadcrumb"><a href="<?= e(url('/inventories')) ?>"><?= e(t('inventory.title')) ?></a></p>
    <h1><?= e(t('inventory.start')) ?></h1>
    <p class="muted"><?= e(t('inventory.start_intro')) ?></p>

    <form method="post" action="<?= e(url('/inventories')) ?>" class="form card">
        <?= csrf_field() ?>
        <div class="form-row">
            <label for="name"><?= e(t('inventory.name')) ?></label>
            <input id="name" name="name" type="text" required maxlength="190" value="<?= e(old($old, 'name')) ?>"<?= invalid($errors, 'name') ?>>
            <?= field_error($errors, 'name') ?>
        </div>
        <div class="form-row">
            <label for="inventory_date"><?= e(t('inventory.date')) ?></label>
            <input id="inventory_date" name="inventory_date" type="date" required value="<?= e(old($old, 'inventory_date')) ?>"<?= invalid($errors, 'inventory_date') ?>>
            <p class="hint"><?= e(t('inventory.date_hint')) ?></p>
            <?= field_error($errors, 'inventory_date') ?>
        </div>
        <div class="form-row">
            <label for="template_id"><?= e(t('inventory.template')) ?></label>
            <select id="template_id" name="template_id"<?= invalid($errors, 'template_id') ?>>
                <option value=""><?= e(t('inventory.empty')) ?></option>
                <?php foreach ($templates as $template): ?>
                    <option value="<?= e((string) $template['id']) ?>"<?= selected(old($old, 'template_id') === (string) $template['id']) ?>>
                        <?= e((string) $template['name']) ?> (<?= e(t('template.counts', ['lists' => $template['list_count'], 'items' => $template['item_count']])) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="hint"><?= e(t('inventory.template_hint')) ?></p>
            <?= field_error($errors, 'template_id') ?>
        </div>
        <div class="actions">
            <button type="submit" class="btn btn-primary"><?= e(t('inventory.start_submit')) ?></button>
            <a class="btn btn-secondary" href="<?= e(url('/inventories')) ?>"><?= e(t('common.cancel')) ?></a>
        </div>
    </form>
</div>
