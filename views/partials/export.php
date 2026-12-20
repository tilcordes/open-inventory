<?php
/** @var \OpenInventory\Service\Owner $owner */
?>
<div class="export-links" role="group" aria-label="<?= e(t('export.menu')) ?>">
    <span class="export-label"><?= e(t('export.menu')) ?>:</span>
    <?php foreach (['pdf' => 'PDF', 'ods' => 'ODS', 'xlsx' => 'Excel', 'csv' => 'CSV'] as $format => $label): ?>
        <a class="btn btn-secondary btn-small" href="<?= e(url($owner->path('/export/' . $format))) ?>" download><?= e($label) ?></a>
    <?php endforeach; ?>
</div>
