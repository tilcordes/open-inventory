<?php
/** @var \OpenInventory\Service\Owner $owner */
if ($owner->isTemplate()): ?>
    <span class="badge badge-template"><?= e(t('template.badge')) ?></span>
<?php elseif ($owner->isInProgress()): ?>
    <span class="badge badge-progress"><?= e(t('inventory.status_in_progress')) ?></span>
<?php else: ?>
    <span class="badge badge-done"><?= e(t('inventory.status_completed')) ?></span>
<?php endif; ?>
