<?php
/**
 * @var array<string,mixed> $item
 * @var list<array<string,mixed>> $lists
 * @var int|null $listId
 * @var array{total:int,counted:int,reserved_by_others:int,skipped:int} $progress
 * @var bool $multipleInventories
 * @var int $reservationMinutes
 */
$this->setTitle(t('count.title'));
$unit = (string) $item['unit'];
?>
<section class="count">
    <?= $this->partial('count/scope', ['lists' => $lists, 'listId' => $listId, 'progress' => $progress]) ?>

    <article class="card count-card" aria-labelledby="count-item">
        <p class="count-context">
            <?php if ($multipleInventories): ?><span><?= e((string) $item['inventory_name']) ?></span><?php endif; ?>
            <span class="count-list"><?= e((string) $item['list_name']) ?></span>
            <?php if ((string) $item['list_location'] !== ''): ?><span><?= e((string) $item['list_location']) ?></span><?php endif; ?>
        </p>
        <h1 id="count-item" class="count-item"><?= e((string) $item['name']) ?></h1>
        <dl class="count-details">
            <?php if ((string) $item['article_no'] !== ''): ?>
                <div><dt><?= e(t('item.article_no')) ?></dt><dd><?= e((string) $item['article_no']) ?></dd></div>
            <?php endif; ?>
            <?php if ((string) $item['note'] !== ''): ?>
                <div><dt><?= e(t('item.note')) ?></dt><dd><?= e((string) $item['note']) ?></dd></div>
            <?php endif; ?>
        </dl>

        <form method="post" action="<?= e(url('/count')) ?>" class="count-form" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="item_id" value="<?= e((string) $item['id']) ?>">
            <label for="quantity" class="count-label"><?= e(t('count.quantity')) ?></label>
            <div class="count-input-group">
                <input id="quantity" name="quantity" type="text" inputmode="decimal" pattern="[0-9.,\s]*" required autofocus
                       class="count-input" aria-describedby="count-unit">
                <span id="count-unit" class="count-unit"><?= e($unit) ?></span>
            </div>
            <button type="submit" class="btn btn-primary btn-large btn-block"><?= e(t('count.save')) ?></button>
        </form>
        <form method="post" action="<?= e(url('/count/skip')) ?>" class="count-skip">
            <?= csrf_field() ?>
            <input type="hidden" name="item_id" value="<?= e((string) $item['id']) ?>">
            <button type="submit" class="btn btn-secondary btn-block"><?= e(t('count.skip')) ?></button>
        </form>
        <p class="hint count-reserved"><?= e(t('count.reserved_hint', ['minutes' => $reservationMinutes])) ?></p>
    </article>

    <nav class="count-links" aria-label="<?= e(t('count.more')) ?>">
        <a href="<?= e(url('/count/add', $listId !== null ? ['list' => $listId] : [])) ?>"><?= e(t('count.add_link')) ?></a>
        <a href="<?= e(url('/count/mine')) ?>"><?= e(t('count.mine_link')) ?></a>
        <?php if ($progress['skipped'] > 0): ?>
            <form method="post" action="<?= e(url('/count/unskip')) ?>" class="inline-form">
                <?= csrf_field() ?>
                <button type="submit" class="link-button"><?= e(t('count.unskip', ['count' => $progress['skipped']])) ?></button>
            </form>
        <?php endif; ?>
    </nav>
</section>
