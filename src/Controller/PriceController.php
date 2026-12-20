<?php

declare(strict_types=1);

namespace OpenInventory\Controller;

use OpenInventory\Http\Request;
use OpenInventory\Http\Response;
use OpenInventory\Repository\InventoryRepository;
use OpenInventory\Repository\ItemRepository;
use OpenInventory\Repository\ListRepository;
use OpenInventory\Service\Owner;
use OpenInventory\Service\PricingService;
use OpenInventory\Support\Clock;
use OpenInventory\Support\Num;

final class PriceController extends Controller
{
    /** @param array<string,string> $params */
    public function show(Request $request, array $params): Response
    {
        $owner = $this->priceOwner($params);
        $sources = (new InventoryRepository($this->db))->completed($owner->isInventory() ? $owner->id() : null);
        $reference = $sources[0] ?? null;

        $grouped = [];
        foreach ((new ItemRepository($this->db))->forOwner($owner) as $item) {
            $grouped[(int) $item['list_id']][] = $item;
        }

        return $this->render('prices/show', [
            'owner' => $owner,
            'lists' => (new ListRepository($this->db))->forOwner($owner),
            'itemsByList' => $grouped,
            'sources' => $sources,
            'reference' => $reference,
            'previous' => $reference === null ? [] : (new PricingService($this->db))->previousPrices($owner, (int) $reference['id']),
            'maxInputVars' => (int) ini_get('max_input_vars'),
        ]);
    }

    /** @param array<string,string> $params */
    public function save(Request $request, array $params): Response
    {
        $owner = $this->priceOwner($params);
        $listId = $request->postInt('list_id');
        $list = $listId === null ? null : (new ListRepository($this->db))->findForOwner($owner, $listId);
        if ($list === null) {
            $this->notFound();
        }

        $input = $request->inputArray('prices');
        $language = $this->app->i18n->language();
        $invalid = [];
        $changed = 0;
        $items = (new ItemRepository($this->db))->forList((int) $list['id']);
        $this->db->transaction(function () use ($items, $input, $language, &$invalid, &$changed): void {
            $now = Clock::now();
            foreach ($items as $item) {
                $raw = $input[(string) $item['id']] ?? $input[(int) $item['id']] ?? null;
                if (!is_string($raw)) {
                    continue;
                }
                $price = Num::parse($raw, $language);
                if ($price === false || (is_float($price) && $price < 0)) {
                    $invalid[] = (string) $item['name'];
                    continue;
                }
                $price = $price === null ? null : round($price, 4);
                $current = Num::toFloat($item['price']);
                if ($price === $current || ($price !== null && $current !== null && abs($price - $current) < 0.00001)) {
                    continue;
                }
                $this->db->execute('UPDATE items SET price = ?, updated_at = ? WHERE id = ?', [$price, $now, (int) $item['id']]);
                $changed++;
            }
        });

        $this->logAction('prices.saved', [$owner->type => $owner->id(), 'list' => (int) $list['id'], 'changed' => $changed]);
        $this->flash('success', $this->t('prices.saved', ['count' => $changed, 'list' => (string) $list['name']]));
        if ($invalid !== []) {
            $this->flash('error', $this->t('prices.invalid', ['items' => implode(', ', array_slice($invalid, 0, 10))]));
        }

        return Response::redirect($this->app->url($owner->path('/prices')) . '#list-' . (int) $list['id']);
    }

    /** @param array<string,string> $params */
    public function adopt(Request $request, array $params): Response
    {
        $owner = $this->priceOwner($params);
        $language = $this->app->i18n->language();

        $source = $request->input('source');
        if ($source !== PricingService::SOURCE_CURRENT) {
            $sourceId = ctype_digit($source) ? (int) $source : 0;
            $valid = false;
            foreach ((new InventoryRepository($this->db))->completed($owner->isInventory() ? $owner->id() : null) as $candidate) {
                if ((int) $candidate['id'] === $sourceId) {
                    $valid = true;
                    break;
                }
            }
            if (!$valid) {
                $this->flash('error', $this->t('prices.error_source'));

                return $this->redirect($owner->path('/prices'));
            }
            $source = (string) $sourceId;
        }

        $listId = $request->postInt('list_id');
        if ($listId !== null && (new ListRepository($this->db))->findForOwner($owner, $listId) === null) {
            $this->notFound();
        }

        $percent = Num::parse($request->input('percent'), $language) ?? 0.0;
        $amount = Num::parse($request->input('amount'), $language) ?? 0.0;
        if ($percent === false || $amount === false || $percent < -100 || $percent > 1000) {
            $this->flash('error', $this->t('prices.error_increment'));

            return $this->redirect($owner->path('/prices'));
        }

        $result = (new PricingService($this->db))->adopt(
            $owner,
            $listId,
            $source,
            $percent,
            $amount,
            $request->checked('only_missing'),
            $request->checked('round_cents')
        );
        $this->logAction('prices.adopted', [
            $owner->type => $owner->id(),
            'source' => $source,
            'list' => $listId,
            'percent' => $percent,
            'amount' => $amount,
        ] + $result);
        $this->flash('success', $this->t('prices.adopted', $result));

        return $this->redirect($owner->path('/prices'));
    }

    /** @param array<string,string> $params */
    private function priceOwner(array $params): Owner
    {
        $owner = $this->viewableOwner($this->owner($params));
        if (!$this->access->canEditPrices($owner)) {
            $this->deny();
        }

        return $owner;
    }
}
