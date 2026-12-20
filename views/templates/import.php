<?php
/**
 * @var array<string,mixed> $template
 * @var list<array<string,mixed>> $lists
 * @var array{lists_created:int,items_imported:int,rows_skipped:int,warnings:list<string>}|null $result
 * @var string|null $error
 */
$this->setTitle(t('import.title'));
$path = '/templates/' . (int) $template['id'];
?>
<div class="narrow">
    <p class="breadcrumb"><a href="<?= e(url('/templates')) ?>"><?= e(t('template.title')) ?></a> › <a href="<?= e(url($path)) ?>"><?= e((string) $template['name']) ?></a></p>
    <h1><?= e(t('import.title')) ?></h1>

    <?php if ($error !== null): ?>
        <div class="alert alert-error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($result !== null): ?>
        <div class="alert alert-success" role="status">
            <?= e(t('import.done', ['items' => $result['items_imported'], 'lists' => $result['lists_created'], 'skipped' => $result['rows_skipped']])) ?>
            <?php if ($result['warnings'] !== []): ?>
                <br><?= e(t('import.price_warnings', ['lines' => implode(', ', $result['warnings'])])) ?>
            <?php endif; ?>
        </div>
        <p><a class="btn btn-primary" href="<?= e(url($path)) ?>"><?= e(t('import.back')) ?></a></p>
    <?php endif; ?>

    <div class="card">
        <p><?= e(t('import.intro')) ?></p>
        <ul class="hint-list">
            <li><?= e(t('import.columns_required')) ?></li>
            <li><?= e(t('import.columns_optional')) ?></li>
            <li><?= e(t('import.format_hint')) ?></li>
        </ul>
        <form method="post" action="<?= e(url($path . '/import')) ?>" enctype="multipart/form-data" class="form">
            <?= csrf_field() ?>
            <div class="form-row">
                <label for="file"><?= e(t('import.file')) ?></label>
                <input id="file" name="file" type="file" accept=".csv,text/csv,text/plain" required>
            </div>
            <div class="form-row">
                <label for="list_id"><?= e(t('import.target_list')) ?></label>
                <select id="list_id" name="list_id">
                    <option value=""><?= e(t('import.target_new')) ?></option>
                    <?php foreach ($lists as $list): ?>
                        <option value="<?= e((string) $list['id']) ?>"><?= e((string) $list['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="hint"><?= e(t('import.target_hint')) ?></p>
            </div>
            <div class="form-row">
                <label for="new_list"><?= e(t('import.new_list')) ?></label>
                <input id="new_list" name="new_list" type="text" maxlength="190">
            </div>
            <div class="actions">
                <button type="submit" class="btn btn-primary"><?= e(t('import.submit')) ?></button>
                <a class="btn btn-secondary" href="<?= e(url($path)) ?>"><?= e(t('common.cancel')) ?></a>
            </div>
        </form>
    </div>
</div>
