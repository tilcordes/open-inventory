<?php
/**
 * @var \OpenInventory\Service\Owner $owner
 * @var array<string,mixed> $template
 * @var list<array<string,mixed>> $lists
 * @var bool $canEdit
 * @var bool $canPrices
 * @var bool $canExport
 * @var bool $canStart
 * @var list<array<string,mixed>> $running
 */
$this->setTitle((string) $template['name']);
?>
<p class="breadcrumb"><a href="<?= e(url('/templates')) ?>"><?= e(t('template.title')) ?></a></p>
<div class="page-header">
    <div>
        <h1><?= e((string) $template['name']) ?> <?= $this->partial('partials/status', ['owner' => $owner]) ?></h1>
        <?php if ((string) $template['description'] !== ''): ?><p class="muted"><?= e((string) $template['description']) ?></p><?php endif; ?>
    </div>
    <div class="actions">
        <?php if ($canPrices): ?>
            <a class="btn btn-secondary" href="<?= e(url($owner->path('/prices'))) ?>"><?= e(t('prices.title')) ?></a>
        <?php endif; ?>
        <?php if ($canEdit): ?>
            <a class="btn btn-secondary" href="<?= e(url($owner->path('/import'))) ?>"><?= e(t('import.title')) ?></a>
            <a class="btn btn-secondary" href="<?= e(url($owner->path('/edit'))) ?>"><?= e(t('common.edit')) ?></a>
        <?php endif; ?>
        <?php if ($canStart): ?>
            <a class="btn btn-primary" href="<?= e(url('/inventories/new', ['template' => $owner->id()])) ?>"><?= e(t('template.start_inventory')) ?></a>
        <?php endif; ?>
    </div>
</div>

<?= $this->partial('partials/context', ['owner' => $owner]) ?>

<?php if ($running !== [] && $canEdit): ?>
    <p class="alert alert-info"><?= e(t('template.running_hint', ['names' => implode(', ', array_map(static fn (array $i): string => (string) $i['name'], $running))])) ?></p>
<?php endif; ?>

<?php if ($canExport): ?>
    <?= $this->partial('partials/export', ['owner' => $owner]) ?>
<?php endif; ?>

<?= $this->partial('partials/lists', ['owner' => $owner, 'lists' => $lists, 'canEdit' => $canEdit]) ?>

<?php if ($canEdit): ?>
    <section class="section card danger-zone">
        <h2><?= e(t('common.more_actions')) ?></h2>
        <div class="actions">
            <form method="post" action="<?= e(url($owner->path('/duplicate'))) ?>" class="inline-form">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-secondary"><?= e(t('template.duplicate')) ?></button>
            </form>
            <a class="btn btn-danger" href="<?= e(url($owner->path('/delete'))) ?>"><?= e(t('template.delete')) ?></a>
        </div>
    </section>
<?php endif; ?>
