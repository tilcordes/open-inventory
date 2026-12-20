<?php
/**
 * Button that cycles through automatic, light and dark colour scheme.
 *
 * @var string|null $class
 */
$current = app()->theme();
$next = ['system' => 'light', 'light' => 'dark', 'dark' => 'system'][$current];
$label = t('theme.switch', ['current' => t('theme.' . $current), 'next' => t('theme.' . $next)]);
?>
<form method="post" action="<?= e(url('/theme')) ?>" class="theme-form <?= e($class ?? '') ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="theme" value="<?= e($next) ?>">
    <input type="hidden" name="return" value="<?= e(app()->request->path) ?>">
    <button type="submit" class="theme-button" title="<?= e($label) ?>" aria-label="<?= e($label) ?>">
        <svg class="theme-icon" viewBox="0 0 24 24" aria-hidden="true">
            <?php if ($current === 'light'): ?>
                <circle cx="12" cy="12" r="4.5"/>
                <path d="M12 2v2.5M12 19.5V22M2 12h2.5M19.5 12H22M4.9 4.9l1.8 1.8M17.3 17.3l1.8 1.8M4.9 19.1l1.8-1.8M17.3 6.7l1.8-1.8"/>
            <?php elseif ($current === 'dark'): ?>
                <path d="M20.5 14.5A8.5 8.5 0 0 1 9.5 3.5a8.5 8.5 0 1 0 11 11z"/>
            <?php else: ?>
                <circle cx="12" cy="12" r="8.5"/>
                <path class="theme-icon-fill" d="M12 3.5a8.5 8.5 0 0 1 0 17z"/>
            <?php endif; ?>
        </svg>
        <span class="theme-label"><?= e(t('theme.' . $current)) ?></span>
    </button>
</form>
