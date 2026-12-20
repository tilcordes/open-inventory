<?php
/**
 * @var string $state no_inventory | done | skipped | in_use
 * @var list<array<string,mixed>> $lists
 * @var int|null $listId
 * @var array{total:int,counted:int,reserved_by_others:int,skipped:int}|null $progress
 */
$this->setTitle(t('count.title'));
?>
<section class="count">
    <?php if ($state !== 'no_inventory'): ?>
        <?= $this->partial('count/scope', ['lists' => $lists, 'listId' => $listId, 'progress' => $progress]) ?>
    <?php endif; ?>

    <div class="card empty-state done-state done-<?= e($state) ?>">
        <svg class="done-icon" viewBox="0 0 48 48" aria-hidden="true">
            <circle cx="24" cy="24" r="21"/>
            <?php if ($state === 'done' || $state === 'no_inventory'): ?>
                <path d="M14 24.5l7 7 13-14"/>
            <?php else: ?>
                <path d="M24 13v12l7 5"/>
            <?php endif; ?>
        </svg>
        <h1><?= e(t('count.state_' . $state . '_title')) ?></h1>
        <p><?= e(t('count.state_' . $state . '_text', ['count' => $progress['skipped'] ?? 0])) ?></p>

        <div class="actions actions-center">
            <?php if ($state === 'skipped'): ?>
                <form method="post" action="<?= e(url('/count/unskip')) ?>" class="inline-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-primary"><?= e(t('count.unskip', ['count' => $progress['skipped'] ?? 0])) ?></button>
                </form>
            <?php elseif ($state === 'in_use'): ?>
                <a class="btn btn-primary" href="<?= e(url('/')) ?>"><?= e(t('count.refresh')) ?></a>
            <?php endif; ?>
            <?php if ($state === 'done' && $listId !== null): ?>
                <form method="post" action="<?= e(url('/count/scope')) ?>" class="inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="list_id" value="">
                    <button type="submit" class="btn btn-secondary"><?= e(t('count.scope_all')) ?></button>
                </form>
            <?php endif; ?>
            <?php if ($state !== 'no_inventory'): ?>
                <a class="btn btn-secondary" href="<?= e(url('/count/mine')) ?>"><?= e(t('count.mine_link')) ?></a>
            <?php endif; ?>
        </div>
    </div>
</section>
