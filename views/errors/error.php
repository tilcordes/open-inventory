<?php
/**
 * @var int $status
 * @var string $message
 * @var string $debug
 */
$key = in_array($status, [403, 404, 405, 413, 419], true) ? 'error.' . $status : 'error.500';
$this->setTitle(t($key . '.title'));
?>
<div class="empty-state">
    <p class="empty-state-code"><?= e((string) $status) ?></p>
    <h1><?= e(t($key . '.title')) ?></h1>
    <p><?= e($message !== '' ? $message : t($key . '.text')) ?></p>
    <p><a class="btn btn-primary" href="<?= e(url('/')) ?>"><?= e(t('error.back')) ?></a></p>
    <?php if ($debug !== ''): ?>
        <pre class="debug"><?= e($debug) ?></pre>
    <?php endif; ?>
</div>
