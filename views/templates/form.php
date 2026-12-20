<?php
/**
 * @var array<string,mixed>|null $template
 * @var array<string,mixed> $old
 * @var array<string,string> $errors
 */
$isNew = $template === null;
$this->setTitle(t($isNew ? 'template.new' : 'template.edit'));
$action = $isNew ? '/templates' : '/templates/' . (int) $template['id'] . '/edit';
$back = $isNew ? '/templates' : '/templates/' . (int) $template['id'];
?>
<div class="narrow">
    <p class="breadcrumb"><a href="<?= e(url('/templates')) ?>"><?= e(t('template.title')) ?></a><?php if (!$isNew): ?> › <a href="<?= e(url($back)) ?>"><?= e((string) $template['name']) ?></a><?php endif; ?></p>
    <h1><?= e(t($isNew ? 'template.new' : 'template.edit')) ?></h1>
    <form method="post" action="<?= e(url($action)) ?>" class="form card">
        <?= csrf_field() ?>
        <div class="form-row">
            <label for="name"><?= e(t('template.name')) ?></label>
            <input id="name" name="name" type="text" required maxlength="190" autofocus value="<?= e(old($old, 'name')) ?>"<?= invalid($errors, 'name') ?>>
            <?= field_error($errors, 'name') ?>
        </div>
        <div class="form-row">
            <label for="description"><?= e(t('template.description')) ?></label>
            <textarea id="description" name="description" rows="3" maxlength="1000"><?= e(old($old, 'description')) ?></textarea>
        </div>
        <div class="actions">
            <button type="submit" class="btn btn-primary"><?= e(t('common.save')) ?></button>
            <a class="btn btn-secondary" href="<?= e(url($back)) ?>"><?= e(t('common.cancel')) ?></a>
        </div>
    </form>
</div>
