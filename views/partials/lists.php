<?php
/**
 * @var \OpenInventory\Service\Owner $owner
 * @var list<array<string,mixed>> $lists
 * @var bool $canEdit
 */
$isInventory = $owner->isInventory();
$last = count($lists) - 1;
?>
<section class="section">
    <div class="section-header">
        <h2><?= e(t('list.title')) ?></h2>
        <?php if ($canEdit): ?>
            <a class="btn btn-primary btn-small" href="<?= e(url($owner->path('/lists/new'))) ?>"><?= e(t('list.add')) ?></a>
        <?php endif; ?>
    </div>
    <?php if ($lists === []): ?>
        <div class="card empty-state"><p><?= e(t('list.none')) ?></p></div>
    <?php else: ?>
        <div class="table-wrap card">
            <table class="table">
                <thead><tr>
                    <th><?= e(t('list.name')) ?></th>
                    <th><?= e(t('list.location')) ?></th>
                    <?php if ($isInventory): ?>
                        <th><?= e(t('inventory.progress')) ?></th>
                        <th class="num"><?= e(t('inventory.value')) ?></th>
                    <?php else: ?>
                        <th class="num"><?= e(t('inventory.items')) ?></th>
                    <?php endif; ?>
                    <th class="num"><?= e(t('list.missing_prices')) ?></th>
                    <?php if ($canEdit): ?><th class="actions-col"><span class="visually-hidden"><?= e(t('common.actions')) ?></span></th><?php endif; ?>
                </tr></thead>
                <tbody>
                <?php foreach ($lists as $index => $list): ?>
                    <tr>
                        <td><a href="<?= e(url($owner->path('/lists/' . (int) $list['id']))) ?>"><strong><?= e((string) $list['name']) ?></strong></a></td>
                        <td><?= e((string) $list['location']) ?></td>
                        <?php if ($isInventory): ?>
                            <td>
                                <progress value="<?= e((string) $list['counted_count']) ?>" max="<?= e((string) max(1, (int) $list['item_count'])) ?>"></progress>
                                <span class="muted nowrap"><?= e((string) $list['counted_count']) ?> / <?= e((string) $list['item_count']) ?></span>
                            </td>
                            <td class="num nowrap"><?= e(fmt_money($list['total_value'])) ?></td>
                        <?php else: ?>
                            <td class="num"><?= e((string) $list['item_count']) ?></td>
                        <?php endif; ?>
                        <td class="num"><?= (int) $list['missing_price_count'] > 0 ? '<span class="badge badge-warning">' . e((string) $list['missing_price_count']) . '</span>' : '–' ?></td>
                        <?php if ($canEdit): ?>
                            <td class="actions-col">
                                <form method="post" action="<?= e(url($owner->path('/lists/' . (int) $list['id'] . '/move'))) ?>" class="inline-form">
                                    <?= csrf_field() ?>
                                    <button type="submit" name="direction" value="up" class="icon-button" title="<?= e(t('common.move_up')) ?>"<?= $index === 0 ? ' disabled' : '' ?>>↑</button>
                                    <button type="submit" name="direction" value="down" class="icon-button" title="<?= e(t('common.move_down')) ?>"<?= $index === $last ? ' disabled' : '' ?>>↓</button>
                                </form>
                                <a class="icon-button" href="<?= e(url($owner->path('/lists/' . (int) $list['id'] . '/edit'))) ?>" title="<?= e(t('common.edit')) ?>">✎</a>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
