<?php
/**
 * @var array<string,mixed> $inventory
 * @var array{item_count:int,counted_count:int,total_value:float,missing_price_count:int,added_count:int,list_count:int} $stats
 */
$this->setTitle(t('inventory.complete'));
$path = '/inventories/' . (int) $inventory['id'];
$uncounted = $stats['item_count'] - $stats['counted_count'];
?>
<div class="narrow">
    <p class="breadcrumb"><a href="<?= e(url('/inventories')) ?>"><?= e(t('inventory.title')) ?></a> › <a href="<?= e(url($path)) ?>"><?= e((string) $inventory['name']) ?></a></p>
    <h1><?= e(t('inventory.complete')) ?></h1>
    <div class="card">
        <p><?= e(t('inventory.complete_intro', ['name' => (string) $inventory['name']])) ?></p>
        <ul class="checklist">
            <li class="<?= $uncounted === 0 ? 'ok' : 'warn' ?>"><?= e(t('inventory.complete_uncounted', ['count' => $uncounted])) ?></li>
            <li class="<?= $stats['missing_price_count'] === 0 ? 'ok' : 'warn' ?>"><?= e(t('inventory.complete_missing_prices', ['count' => $stats['missing_price_count']])) ?></li>
            <li class="<?= $stats['added_count'] === 0 ? 'ok' : 'info' ?>"><?= e(t('inventory.complete_added', ['count' => $stats['added_count']])) ?></li>
        </ul>
        <form method="post" action="<?= e(url($path . '/complete')) ?>" class="form">
            <?= csrf_field() ?>
            <?php if ($uncounted > 0): ?>
                <div class="form-row">
                    <label class="checkbox"><input type="checkbox" name="zero_uncounted" value="1"> <?= e(t('inventory.complete_zero', ['count' => $uncounted])) ?></label>
                    <label class="checkbox"><input type="checkbox" name="confirm_uncounted" value="1"> <?= e(t('inventory.complete_keep_uncounted')) ?></label>
                </div>
            <?php endif; ?>
            <p class="hint"><?= e(t('inventory.complete_hint')) ?></p>
            <div class="actions">
                <button type="submit" class="btn btn-primary"><?= e(t('inventory.complete_submit')) ?></button>
                <a class="btn btn-secondary" href="<?= e(url($path)) ?>"><?= e(t('common.cancel')) ?></a>
            </div>
        </form>
    </div>
</div>
