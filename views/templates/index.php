<?php
/**
 * @var list<array<string,mixed>> $templates
 * @var bool $canEdit
 * @var bool $canStart
 */
$this->setTitle(t('template.title'));
?>
<div class="page-header">
    <div>
        <h1><?= e(t('template.title')) ?></h1>
        <p class="muted"><?= e(t('template.intro')) ?></p>
    </div>
    <?php if ($canEdit): ?>
        <div class="actions"><a class="btn btn-primary" href="<?= e(url('/templates/new')) ?>"><?= e(t('template.new')) ?></a></div>
    <?php endif; ?>
</div>

<?php if ($templates === []): ?>
    <div class="card empty-state"><p><?= e(t('template.none')) ?></p></div>
<?php else: ?>
    <div class="table-wrap card">
        <table class="table">
            <thead><tr>
                <th><?= e(t('template.name')) ?></th>
                <th class="num"><?= e(t('list.title')) ?></th>
                <th class="num"><?= e(t('inventory.items')) ?></th>
                <th><?= e(t('common.updated')) ?></th>
                <?php if ($canStart): ?><th class="actions-col"><span class="visually-hidden"><?= e(t('common.actions')) ?></span></th><?php endif; ?>
            </tr></thead>
            <tbody>
            <?php foreach ($templates as $template): ?>
                <tr>
                    <td>
                        <a href="<?= e(url('/templates/' . (int) $template['id'])) ?>"><strong><?= e((string) $template['name']) ?></strong></a>
                        <?php if ((string) $template['description'] !== ''): ?><br><span class="muted"><?= e((string) $template['description']) ?></span><?php endif; ?>
                    </td>
                    <td class="num"><?= e((string) $template['list_count']) ?></td>
                    <td class="num"><?= e((string) $template['item_count']) ?></td>
                    <td class="nowrap"><?= e(fmt_datetime($template['updated_at'])) ?></td>
                    <?php if ($canStart): ?>
                        <td class="actions-col"><a class="btn btn-secondary btn-small" href="<?= e(url('/inventories/new', ['template' => (int) $template['id']])) ?>"><?= e(t('template.start_inventory')) ?></a></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
