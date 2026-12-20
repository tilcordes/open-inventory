<?php
/**
 * @var list<array<string,mixed>> $entries
 * @var int $page
 * @var int $pages
 */
$this->setTitle(t('audit.title'));
?>
<p class="breadcrumb"><a href="<?= e(url('/settings')) ?>"><?= e(t('settings.title')) ?></a></p>
<h1><?= e(t('audit.title')) ?></h1>
<p class="muted"><?= e(t('audit.intro')) ?></p>

<?php if ($entries === []): ?>
    <div class="card empty-state"><p><?= e(t('audit.empty')) ?></p></div>
<?php else: ?>
    <div class="table-wrap card">
        <table class="table">
            <thead><tr>
                <th><?= e(t('audit.time')) ?></th>
                <th><?= e(t('audit.user')) ?></th>
                <th><?= e(t('audit.action')) ?></th>
                <th><?= e(t('audit.details')) ?></th>
                <th><?= e(t('audit.ip')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($entries as $entry):
                $key = 'audit.action.' . (string) $entry['action'];
                $label = app()->i18n->has($key) ? t($key) : (string) $entry['action'];
            ?>
                <tr>
                    <td class="nowrap"><?= e(fmt_datetime($entry['created_at'])) ?></td>
                    <td><?= e((string) $entry['user_name']) ?></td>
                    <td><?= e($label) ?></td>
                    <td class="small"><code><?= e((string) $entry['details']) ?></code></td>
                    <td class="small nowrap"><?= e((string) $entry['ip']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1): ?>
        <nav class="pagination" aria-label="<?= e(t('audit.pages')) ?>">
            <?php if ($page > 1): ?><a class="btn btn-secondary btn-small" href="<?= e(url('/settings/audit', ['page' => $page - 1])) ?>">‹ <?= e(t('audit.newer')) ?></a><?php endif; ?>
            <span class="muted"><?= e(t('audit.page', ['page' => $page, 'pages' => $pages])) ?></span>
            <?php if ($page < $pages): ?><a class="btn btn-secondary btn-small" href="<?= e(url('/settings/audit', ['page' => $page + 1])) ?>"><?= e(t('audit.older')) ?> ›</a><?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
