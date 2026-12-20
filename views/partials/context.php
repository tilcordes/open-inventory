<?php
/**
 * Explains whether changes affect a template or an inventory in progress.
 *
 * @var \OpenInventory\Service\Owner $owner
 */
if ($owner->isTemplate()): ?>
    <p class="context-banner context-template"><?= e(t('template.context_hint', ['name' => $owner->name()])) ?></p>
<?php elseif ($owner->isInProgress()): ?>
    <p class="context-banner context-inventory"><?= e(t('inventory.context_hint', ['name' => $owner->name()])) ?></p>
<?php else: ?>
    <p class="context-banner context-completed"><?= e(t('inventory.context_completed', ['name' => $owner->name()])) ?></p>
<?php endif; ?>
