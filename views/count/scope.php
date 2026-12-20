<?php
/**
 * @var list<array<string,mixed>> $lists
 * @var int|null $listId
 * @var array{total:int,counted:int}|null $progress
 */
$inventories = [];
foreach ($lists as $list) {
    $inventories[(int) $list['inventory_id']]['name'] = (string) $list['inventory_name'];
    $inventories[(int) $list['inventory_id']]['lists'][] = $list;
}
$grouped = count($inventories) > 1;
?>
<div class="count-toolbar">
    <?php if ($lists !== []): ?>
        <form method="post" action="<?= e(url('/count/scope')) ?>" class="scope-form">
            <?= csrf_field() ?>
            <label for="scope-list" class="visually-hidden"><?= e(t('count.scope')) ?></label>
            <select id="scope-list" name="list_id" data-autosubmit>
                <option value=""><?= e(t('count.scope_all')) ?></option>
                <?php foreach ($inventories as $inventory): ?>
                    <?php if ($grouped): ?><optgroup label="<?= e($inventory['name']) ?>"><?php endif; ?>
                    <?php foreach ($inventory['lists'] as $list): ?>
                        <option value="<?= e((string) $list['id']) ?>"<?= selected($listId === (int) $list['id']) ?>>
                            <?= e((string) $list['name']) ?><?= (string) $list['location'] !== '' ? ' – ' . e((string) $list['location']) : '' ?>
                            (<?= e((string) $list['counted_count']) ?>/<?= e((string) $list['item_count']) ?>)
                        </option>
                    <?php endforeach; ?>
                    <?php if ($grouped): ?></optgroup><?php endif; ?>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-secondary btn-small js-hide"><?= e(t('count.scope_apply')) ?></button>
        </form>
    <?php endif; ?>
    <?php if ($progress !== null && $progress['total'] > 0): ?>
        <div class="count-progress">
            <progress value="<?= e((string) $progress['counted']) ?>" max="<?= e((string) $progress['total']) ?>"></progress>
            <span><?= e(t('count.progress', [
                'counted' => $progress['counted'],
                'total' => $progress['total'],
                'percent' => fmt_percent(percent($progress['counted'], $progress['total'])),
            ])) ?></span>
        </div>
    <?php endif; ?>
</div>
