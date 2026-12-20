<?php
/**
 * @var array<string,mixed> $template
 * @var list<array<string,mixed>> $lists
 */
$this->setTitle(t('template.delete'));
$path = '/templates/' . (int) $template['id'];
$items = array_sum(array_map(static fn (array $l): int => (int) $l['item_count'], $lists));
?>
<div class="narrow">
    <p class="breadcrumb"><a href="<?= e(url('/templates')) ?>"><?= e(t('template.title')) ?></a> › <a href="<?= e(url($path)) ?>"><?= e((string) $template['name']) ?></a></p>
    <h1><?= e(t('template.delete')) ?></h1>
    <div class="card">
        <div class="alert alert-warning" role="alert"><?= e(t('template.delete_warning', ['name' => (string) $template['name'], 'lists' => count($lists), 'items' => $items])) ?></div>
        <form method="post" action="<?= e(url($path . '/delete')) ?>" class="form">
            <?= csrf_field() ?>
            <label class="checkbox"><input type="checkbox" name="confirm" value="1" required> <?= e(t('common.confirm_delete')) ?></label>
            <div class="actions">
                <button type="submit" class="btn btn-danger"><?= e(t('template.delete')) ?></button>
                <a class="btn btn-secondary" href="<?= e(url($path)) ?>"><?= e(t('common.cancel')) ?></a>
            </div>
        </form>
    </div>
</div>
