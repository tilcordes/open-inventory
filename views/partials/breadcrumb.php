<?php
/**
 * @var \OpenInventory\Service\Owner $owner
 * @var array<string,mixed>|null $list
 */
$list ??= null;
?>
<p class="breadcrumb">
    <a href="<?= e(url('/' . $owner->routeSegment())) ?>"><?= e(t($owner->isTemplate() ? 'template.title' : 'inventory.title')) ?></a>
    › <a href="<?= e(url($owner->path())) ?>"><?= e($owner->name()) ?></a>
    <?php if ($list !== null): ?>
        › <a href="<?= e(url($owner->path('/lists/' . (int) $list['id']))) ?>"><?= e((string) $list['name']) ?></a>
    <?php endif; ?>
</p>
