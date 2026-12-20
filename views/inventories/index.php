<?php
/**
 * @var list<array<string,mixed>> $running
 * @var list<array<string,mixed>> $completed
 * @var bool $showRunning
 * @var bool $showCompleted
 */

use OpenInventory\Permissions as P;

$this->setTitle(t('inventory.title'));
?>
<div class="page-header">
    <h1><?= e(t('inventory.title')) ?></h1>
    <?php if (can(P::INVENTORY_MANAGE)): ?>
        <div class="actions"><a class="btn btn-primary" href="<?= e(url('/inventories/new')) ?>"><?= e(t('inventory.start')) ?></a></div>
    <?php endif; ?>
</div>

<?php if ($showRunning): ?>
    <section class="section">
        <h2><?= e(t('inventory.running')) ?></h2>
        <?php if ($running === []): ?>
            <div class="card empty-state"><p><?= e(t('inventory.none_running')) ?></p></div>
        <?php else: ?>
            <div class="table-wrap card">
                <table class="table">
                    <thead><tr>
                        <th><?= e(t('inventory.name')) ?></th>
                        <th><?= e(t('inventory.date')) ?></th>
                        <th><?= e(t('inventory.progress')) ?></th>
                        <th class="num"><?= e(t('inventory.value')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($running as $inventory): ?>
                        <tr>
                            <td><a href="<?= e(url('/inventories/' . (int) $inventory['id'])) ?>"><strong><?= e((string) $inventory['name']) ?></strong></a></td>
                            <td class="nowrap"><?= e(fmt_date($inventory['inventory_date'])) ?></td>
                            <td>
                                <progress value="<?= e((string) $inventory['counted_count']) ?>" max="<?= e((string) max(1, (int) $inventory['item_count'])) ?>"></progress>
                                <span class="muted nowrap"><?= e((string) $inventory['counted_count']) ?> / <?= e((string) $inventory['item_count']) ?></span>
                            </td>
                            <td class="num nowrap"><?= e(fmt_money($inventory['total_value'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($showCompleted): ?>
    <section class="section">
        <h2><?= e(t('inventory.completed')) ?></h2>
        <?php if ($completed === []): ?>
            <div class="card empty-state"><p><?= e(t('inventory.none_completed')) ?></p></div>
        <?php else: ?>
            <div class="table-wrap card">
                <table class="table">
                    <thead><tr>
                        <th><?= e(t('inventory.name')) ?></th>
                        <th><?= e(t('inventory.date')) ?></th>
                        <th><?= e(t('inventory.completed_at')) ?></th>
                        <th class="num"><?= e(t('inventory.items')) ?></th>
                        <th class="num"><?= e(t('inventory.value')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($completed as $inventory): ?>
                        <tr>
                            <td><a href="<?= e(url('/inventories/' . (int) $inventory['id'])) ?>"><strong><?= e((string) $inventory['name']) ?></strong></a></td>
                            <td class="nowrap"><?= e(fmt_date($inventory['inventory_date'])) ?></td>
                            <td class="nowrap"><?= e(fmt_datetime($inventory['completed_at'])) ?></td>
                            <td class="num"><?= e((string) $inventory['item_count']) ?></td>
                            <td class="num nowrap"><?= e(fmt_money($inventory['total_value'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if (!$showRunning && !$showCompleted): ?>
    <div class="card empty-state"><p><?= e(t('inventory.no_access')) ?></p></div>
<?php endif; ?>
