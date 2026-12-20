<?php
/**
 * @var \OpenInventory\Service\Owner $owner
 * @var list<array<string,mixed>> $lists
 * @var array<int,list<array<string,mixed>>> $itemsByList
 * @var list<array<string,mixed>> $sources
 * @var array<string,mixed>|null $reference
 * @var array<int,float> $previous
 * @var int $maxInputVars
 */
$this->setTitle(t('prices.title'));
$symbol = app()->settings->currencySymbol();
?>
<?= $this->partial('partials/breadcrumb', ['owner' => $owner]) ?>
<div class="page-header">
    <h1><?= e(t('prices.title')) ?> <?= $this->partial('partials/status', ['owner' => $owner]) ?></h1>
</div>
<?= $this->partial('partials/context', ['owner' => $owner]) ?>

<section class="section card">
    <h2><?= e(t('prices.adopt_title')) ?></h2>
    <p class="muted"><?= e(t('prices.adopt_intro')) ?></p>
    <form method="post" action="<?= e(url($owner->path('/prices/adopt'))) ?>" class="form adopt-form">
        <?= csrf_field() ?>
        <div class="grid-2">
            <div class="form-row">
                <label for="source"><?= e(t('prices.source')) ?></label>
                <select id="source" name="source">
                    <?php foreach ($sources as $source): ?>
                        <option value="<?= e((string) $source['id']) ?>"><?= e(t('prices.source_inventory', ['name' => (string) $source['name'], 'date' => fmt_date($source['inventory_date'])])) ?></option>
                    <?php endforeach; ?>
                    <option value="current"<?= $sources === [] ? ' selected' : '' ?>><?= e(t('prices.source_current')) ?></option>
                </select>
                <?php if ($sources === []): ?><p class="hint"><?= e(t('prices.no_sources')) ?></p><?php endif; ?>
            </div>
            <div class="form-row">
                <label for="list_id"><?= e(t('prices.scope')) ?></label>
                <select id="list_id" name="list_id">
                    <option value=""><?= e(t($owner->isTemplate() ? 'prices.scope_template' : 'prices.scope_inventory')) ?></option>
                    <?php foreach ($lists as $list): ?>
                        <option value="<?= e((string) $list['id']) ?>"><?= e((string) $list['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="grid-2">
            <div class="form-row">
                <label for="percent"><?= e(t('prices.percent')) ?></label>
                <div class="input-suffix"><input id="percent" name="percent" type="text" inputmode="decimal" value="0"><span>%</span></div>
            </div>
            <div class="form-row">
                <label for="amount"><?= e(t('prices.amount')) ?></label>
                <div class="input-suffix"><input id="amount" name="amount" type="text" inputmode="decimal" value="0"><span><?= e($symbol) ?></span></div>
            </div>
        </div>
        <p class="hint"><?= e(t('prices.formula')) ?></p>
        <div class="form-row">
            <label class="checkbox"><input type="checkbox" name="only_missing" value="1"> <?= e(t('prices.only_missing')) ?></label>
            <label class="checkbox"><input type="checkbox" name="round_cents" value="1" checked> <?= e(t('prices.round_cents')) ?></label>
        </div>
        <button type="submit" class="btn btn-primary" data-confirm="<?= e(t('prices.adopt_confirm')) ?>"><?= e(t('prices.adopt_submit')) ?></button>
    </form>
</section>

<?php if ($lists === []): ?>
    <div class="card empty-state"><p><?= e(t('list.none')) ?></p></div>
<?php endif; ?>

<?php foreach ($lists as $list):
    $items = $itemsByList[(int) $list['id']] ?? [];
?>
    <section class="section" id="list-<?= e((string) $list['id']) ?>">
        <div class="section-header">
            <h2><?= e((string) $list['name']) ?><?php if ((string) $list['location'] !== ''): ?> <span class="muted">· <?= e((string) $list['location']) ?></span><?php endif; ?></h2>
            <?php if ((int) $list['missing_price_count'] > 0): ?><span class="badge badge-warning"><?= e(t('prices.missing', ['count' => $list['missing_price_count']])) ?></span><?php endif; ?>
        </div>
        <?php if ($items === []): ?>
            <div class="card empty-state"><p><?= e(t('item.none')) ?></p></div>
        <?php else: ?>
            <?php if (count($items) + 5 > $maxInputVars): ?>
                <div class="alert alert-warning"><?= e(t('prices.too_many_items', ['max' => $maxInputVars])) ?></div>
            <?php endif; ?>
            <form method="post" action="<?= e(url($owner->path('/prices'))) ?>" class="card">
                <?= csrf_field() ?>
                <input type="hidden" name="list_id" value="<?= e((string) $list['id']) ?>">
                <div class="table-wrap">
                    <table class="table table-prices">
                        <thead><tr>
                            <th><?= e(t('item.name')) ?></th>
                            <th><?= e(t('item.article_no')) ?></th>
                            <th><?= e(t('item.unit')) ?></th>
                            <?php if ($reference !== null): ?><th class="num"><?= e(t('prices.previous', ['name' => (string) $reference['name']])) ?></th><?php endif; ?>
                            <th class="num"><?= e(t('item.price')) ?> (<?= e($symbol) ?>)</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><label for="p<?= e((string) $item['id']) ?>"><?= e((string) $item['name']) ?></label></td>
                                <td><?= e((string) $item['article_no']) ?></td>
                                <td><?= e((string) $item['unit']) ?></td>
                                <?php if ($reference !== null): ?>
                                    <td class="num nowrap muted"><?= isset($previous[(int) $item['id']]) ? e(fmt_price($previous[(int) $item['id']])) : '–' ?></td>
                                <?php endif; ?>
                                <td class="num">
                                    <input id="p<?= e((string) $item['id']) ?>" name="prices[<?= e((string) $item['id']) ?>]" type="text" inputmode="decimal"
                                           class="input-price" value="<?= e(fmt_input($item['price'], 4)) ?>">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-primary"><?= e(t('prices.save_list', ['name' => (string) $list['name']])) ?></button>
                </div>
            </form>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
