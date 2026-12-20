<?php
/**
 * @var array<string,mixed> $inventory
 * @var array{item_count:int,counted_count:int,total_value:float,missing_price_count:int,added_count:int,list_count:int} $stats
 */
$this->setTitle(t('inventory.delete'));
$path = '/inventories/' . (int) $inventory['id'];
?>
<div class="narrow">
    <p class="breadcrumb"><a href="<?= e(url('/inventories')) ?>"><?= e(t('inventory.title')) ?></a> › <a href="<?= e(url($path)) ?>"><?= e((string) $inventory['name']) ?></a></p>
    <h1><?= e(t('inventory.delete')) ?></h1>
    <div class="card">
        <div class="alert alert-warning" role="alert"><?= e(t('inventory.delete_warning', [
            'name' => (string) $inventory['name'],
            'lists' => $stats['list_count'],
            'items' => $stats['item_count'],
            'counted' => $stats['counted_count'],
        ])) ?></div>
        <form method="post" action="<?= e(url($path . '/delete')) ?>" class="form">
            <?= csrf_field() ?>
            <label class="checkbox"><input type="checkbox" name="confirm" value="1" required> <?= e(t('common.confirm_delete')) ?></label>
            <div class="actions">
                <button type="submit" class="btn btn-danger"><?= e(t('inventory.delete')) ?></button>
                <a class="btn btn-secondary" href="<?= e(url($path)) ?>"><?= e(t('common.cancel')) ?></a>
            </div>
        </form>
    </div>
</div>
