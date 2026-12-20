<?php
/** @var list<array<string,mixed>> $items */
$this->setTitle(t('count.mine_title'));
?>
<p class="breadcrumb"><a href="<?= e(url('/')) ?>"><?= e(t('nav.count')) ?></a></p>
<h1><?= e(t('count.mine_title')) ?></h1>
<p class="muted"><?= e(t('count.mine_intro')) ?></p>

<?php if ($items === []): ?>
    <div class="card empty-state"><p><?= e(t('count.mine_empty')) ?></p></div>
<?php else: ?>
    <div class="table-wrap card">
        <table class="table">
            <thead>
            <tr>
                <th><?= e(t('item.name')) ?></th>
                <th><?= e(t('list.list')) ?></th>
                <th><?= e(t('count.counted_at')) ?></th>
                <th><?= e(t('count.quantity')) ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><strong><?= e((string) $item['name']) ?></strong><?php if ((string) $item['article_no'] !== ''): ?><br><span class="muted"><?= e((string) $item['article_no']) ?></span><?php endif; ?></td>
                    <td><?= e((string) $item['list_name']) ?></td>
                    <td class="nowrap"><?= e(fmt_datetime($item['counted_at'])) ?></td>
                    <td>
                        <form method="post" action="<?= e(url('/count/items/' . (int) $item['id'] . '/correct')) ?>" class="correct-form">
                            <?= csrf_field() ?>
                            <label class="visually-hidden" for="q<?= e((string) $item['id']) ?>"><?= e(t('count.quantity')) ?></label>
                            <input id="q<?= e((string) $item['id']) ?>" name="quantity" type="text" inputmode="decimal" class="input-small" value="<?= e(fmt_input($item['quantity'])) ?>">
                            <span class="muted"><?= e((string) $item['unit']) ?></span>
                            <button type="submit" name="action" value="save" class="btn btn-secondary btn-small"><?= e(t('count.correct')) ?></button>
                            <button type="submit" name="action" value="reset" class="btn btn-link btn-small" data-confirm="<?= e(t('count.reset_confirm')) ?>"><?= e(t('count.reset')) ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
