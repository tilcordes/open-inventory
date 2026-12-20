<?php
/**
 * @var \OpenInventory\Service\Owner $owner
 * @var array<string,mixed> $inventory
 * @var array{item_count:int,counted_count:int,total_value:float,missing_price_count:int,added_count:int,list_count:int} $stats
 * @var list<array<string,mixed>> $lists
 * @var bool $canEdit
 * @var bool $canPrices
 * @var bool $canExport
 * @var bool $canManage
 * @var bool $canTemplate
 */
$this->setTitle((string) $inventory['name']);
?>
<p class="breadcrumb"><a href="<?= e(url('/inventories')) ?>"><?= e(t('inventory.title')) ?></a></p>
<div class="page-header">
    <div>
        <h1><?= e((string) $inventory['name']) ?> <?= $this->partial('partials/status', ['owner' => $owner]) ?></h1>
        <p class="muted">
            <?= e(t('inventory.date')) ?>: <?= e(fmt_date($inventory['inventory_date'])) ?>
            <?php if ((string) ($inventory['template_name'] ?? '') !== ''): ?> · <?= e(t('inventory.from_template', ['name' => (string) $inventory['template_name']])) ?><?php endif; ?>
            <?php if ($owner->isCompleted()): ?> · <?= e(t('inventory.completed_by', ['date' => fmt_datetime($inventory['completed_at']), 'name' => (string) ($inventory['completed_by_name'] ?? '–')])) ?><?php endif; ?>
        </p>
    </div>
    <div class="actions">
        <?php if ($canPrices): ?>
            <a class="btn btn-secondary" href="<?= e(url($owner->path('/prices'))) ?>"><?= e(t('prices.title')) ?></a>
        <?php endif; ?>
        <?php if ($canManage && $owner->isInProgress()): ?>
            <a class="btn btn-secondary" href="<?= e(url($owner->path('/edit'))) ?>"><?= e(t('common.edit')) ?></a>
            <a class="btn btn-primary" href="<?= e(url($owner->path('/complete'))) ?>"><?= e(t('inventory.complete')) ?></a>
        <?php endif; ?>
    </div>
</div>

<?= $this->partial('partials/context', ['owner' => $owner]) ?>

<div class="stats">
    <div class="stat">
        <span class="stat-label"><?= e(t('inventory.counted')) ?></span>
        <span class="stat-value"><?= e((string) $stats['counted_count']) ?> / <?= e((string) $stats['item_count']) ?></span>
        <progress value="<?= e((string) $stats['counted_count']) ?>" max="<?= e((string) max(1, $stats['item_count'])) ?>"></progress>
    </div>
    <div class="stat">
        <span class="stat-label"><?= e(t('inventory.value')) ?></span>
        <span class="stat-value"><?= e(fmt_money($stats['total_value'])) ?></span>
    </div>
    <div class="stat">
        <span class="stat-label"><?= e(t('inventory.missing_prices')) ?></span>
        <span class="stat-value"><?= e((string) $stats['missing_price_count']) ?></span>
    </div>
    <div class="stat">
        <span class="stat-label"><?= e(t('inventory.added_during_count')) ?></span>
        <span class="stat-value"><?= e((string) $stats['added_count']) ?></span>
    </div>
</div>

<?php if ($canExport): ?>
    <?= $this->partial('partials/export', ['owner' => $owner]) ?>
<?php endif; ?>

<?= $this->partial('partials/lists', ['owner' => $owner, 'lists' => $lists, 'canEdit' => $canEdit]) ?>

<?php if ($canManage || $canTemplate): ?>
    <section class="section card danger-zone">
        <h2><?= e(t('common.more_actions')) ?></h2>
        <div class="actions">
            <?php if ($canTemplate): ?>
                <form method="post" action="<?= e(url($owner->path('/template'))) ?>" class="inline-form template-form">
                    <?= csrf_field() ?>
                    <label for="template-name" class="visually-hidden"><?= e(t('template.name')) ?></label>
                    <input id="template-name" name="name" type="text" maxlength="190" value="<?= e(t('template.from_inventory_name', ['name' => (string) $inventory['name']])) ?>">
                    <button type="submit" class="btn btn-secondary"><?= e(t('inventory.to_template')) ?></button>
                </form>
            <?php endif; ?>
            <?php if ($canManage && $owner->isCompleted()): ?>
                <form method="post" action="<?= e(url($owner->path('/reopen'))) ?>" class="inline-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-secondary" data-confirm="<?= e(t('inventory.reopen_confirm')) ?>"><?= e(t('inventory.reopen')) ?></button>
                </form>
            <?php endif; ?>
            <?php if ($canManage): ?>
                <a class="btn btn-danger" href="<?= e(url($owner->path('/delete'))) ?>"><?= e(t('inventory.delete')) ?></a>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>
