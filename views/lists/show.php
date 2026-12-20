<?php
/**
 * @var \OpenInventory\Service\Owner $owner
 * @var array<string,mixed> $list
 * @var list<array<string,mixed>> $items
 * @var array{item_count:int,counted_count:int,total_value:float} $stats
 * @var bool $canEdit
 * @var bool $canPrices
 * @var bool $canQuantities
 */
$this->setTitle((string) $list['name']);
$isInventory = $owner->isInventory();
$base = $owner->path('/lists/' . (int) $list['id']);
$last = count($items) - 1;
$canChange = $canEdit || $canPrices;
?>
<?= $this->partial('partials/breadcrumb', ['owner' => $owner]) ?>
<div class="page-header">
    <div>
        <h1><?= e((string) $list['name']) ?> <?= $this->partial('partials/status', ['owner' => $owner]) ?></h1>
        <p class="muted">
            <?php if ((string) $list['location'] !== ''): ?><?= e(t('list.location')) ?>: <?= e((string) $list['location']) ?> · <?php endif; ?>
            <?= e(t('list.item_count', ['count' => $stats['item_count']])) ?>
            <?php if ($isInventory): ?> · <?= e(t('inventory.counted')) ?>: <?= e((string) $stats['counted_count']) ?> · <?= e(t('inventory.value')) ?>: <?= e(fmt_money($stats['total_value'])) ?><?php endif; ?>
        </p>
    </div>
    <div class="actions">
        <?php if ($canEdit): ?>
            <a class="btn btn-secondary" href="<?= e(url($base . '/edit')) ?>"><?= e(t('list.edit')) ?></a>
            <a class="btn btn-primary" href="<?= e(url($base . '/items/new')) ?>"><?= e(t('item.add')) ?></a>
        <?php endif; ?>
    </div>
</div>

<?= $this->partial('partials/context', ['owner' => $owner]) ?>

<?php if ($items === []): ?>
    <div class="card empty-state"><p><?= e(t('item.none')) ?></p></div>
<?php else: ?>
    <div class="table-wrap card">
        <table class="table table-items">
            <thead><tr>
                <th class="num">#</th>
                <th><?= e(t('item.name')) ?></th>
                <th><?= e(t('item.article_no')) ?></th>
                <?php if ($isInventory): ?><th class="num"><?= e(t('count.quantity')) ?></th><?php endif; ?>
                <th><?= e(t('item.unit')) ?></th>
                <th class="num"><?= e(t('item.price')) ?></th>
                <?php if ($isInventory): ?>
                    <th class="num"><?= e(t('item.total')) ?></th>
                    <th><?= e(t('item.counted_by')) ?></th>
                <?php endif; ?>
                <th><?= e(t('item.note')) ?></th>
                <?php if ($canChange): ?><th class="actions-col"><span class="visually-hidden"><?= e(t('common.actions')) ?></span></th><?php endif; ?>
            </tr></thead>
            <tbody>
            <?php foreach ($items as $index => $item):
                $quantity = \OpenInventory\Support\Num::toFloat($item['quantity']);
                $price = \OpenInventory\Support\Num::toFloat($item['price']);
                $total = \OpenInventory\Support\Num::lineTotal($quantity, $price);
            ?>
                <tr class="<?= $isInventory && $quantity === null ? 'is-open' : '' ?>">
                    <td class="num muted"><?= e((string) ($index + 1)) ?></td>
                    <td>
                        <?= e((string) $item['name']) ?>
                        <?php if ($item['added_by'] !== null): ?>
                            <span class="badge badge-info" title="<?= e(t('item.added_by', ['name' => (string) ($item['added_by_name'] ?? '–')])) ?>"><?= e(t('item.added_badge')) ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= e((string) $item['article_no']) ?></td>
                    <?php if ($isInventory): ?>
                        <td class="num"><?= $quantity === null ? '<span class="muted">–</span>' : e(fmt_qty($quantity)) ?></td>
                    <?php endif; ?>
                    <td><?= e((string) $item['unit']) ?></td>
                    <td class="num nowrap"><?= $price === null ? '<span class="badge badge-warning">' . e(t('item.no_price')) . '</span>' : e(fmt_price($price)) ?></td>
                    <?php if ($isInventory): ?>
                        <td class="num nowrap"><?= $total === null ? '' : e(fmt_money($total)) ?></td>
                        <td class="small"><?php if ($item['counted_at'] !== null): ?><?= e((string) ($item['counted_by_name'] ?? '–')) ?><br><span class="muted"><?= e(fmt_datetime($item['counted_at'])) ?></span><?php endif; ?></td>
                    <?php endif; ?>
                    <td class="small"><?= e((string) $item['note']) ?></td>
                    <?php if ($canChange): ?>
                        <td class="actions-col">
                            <?php if ($canEdit): ?>
                                <form method="post" action="<?= e(url($base . '/items/' . (int) $item['id'] . '/move')) ?>" class="inline-form">
                                    <?= csrf_field() ?>
                                    <button type="submit" name="direction" value="up" class="icon-button" title="<?= e(t('common.move_up')) ?>"<?= $index === 0 ? ' disabled' : '' ?>>↑</button>
                                    <button type="submit" name="direction" value="down" class="icon-button" title="<?= e(t('common.move_down')) ?>"<?= $index === $last ? ' disabled' : '' ?>>↓</button>
                                </form>
                            <?php endif; ?>
                            <a class="icon-button" href="<?= e(url($base . '/items/' . (int) $item['id'] . '/edit')) ?>" title="<?= e(t('common.edit')) ?>">✎</a>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <?php if ($isInventory): ?>
                <tfoot><tr>
                    <td></td>
                    <td colspan="5"><strong><?= e(t('export.sum')) ?></strong></td>
                    <td class="num nowrap"><strong><?= e(fmt_money($stats['total_value'])) ?></strong></td>
                    <td colspan="<?= $canChange ? 3 : 2 ?>"></td>
                </tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
<?php endif; ?>

<?php if ($canEdit): ?>
    <section class="section card danger-zone">
        <h2><?= e(t('common.more_actions')) ?></h2>
        <form method="post" action="<?= e(url($base . '/delete')) ?>" class="inline-form">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-danger" data-confirm="<?= e(t('list.delete_confirm', ['name' => (string) $list['name'], 'count' => $stats['item_count']])) ?>"><?= e(t('list.delete')) ?></button>
        </form>
    </section>
<?php endif; ?>
