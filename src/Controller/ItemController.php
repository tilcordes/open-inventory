<?php

declare(strict_types=1);

namespace OpenInventory\Controller;

use OpenInventory\Http\Request;
use OpenInventory\Http\Response;
use OpenInventory\Repository\ItemRepository;
use OpenInventory\Repository\ListRepository;
use OpenInventory\Service\CountingService;
use OpenInventory\Service\Owner;
use OpenInventory\Support\Clock;
use OpenInventory\Support\Num;

final class ItemController extends Controller
{
    /** @param array<string,string> $params */
    public function create(Request $request, array $params): Response
    {
        [$owner, $list] = $this->context($params);
        $this->requireStructure($owner);

        return $this->form($owner, $list, null, [], []);
    }

    /** @param array<string,string> $params */
    public function store(Request $request, array $params): Response
    {
        [$owner, $list] = $this->context($params);
        $this->requireStructure($owner);
        [$data, $errors] = $this->validate($request, $owner, null);
        if ($errors !== []) {
            return $this->form($owner, $list, null, $request->post, $errors, 422);
        }
        if (array_key_exists('quantity', $data) && $data['quantity'] !== null) {
            $data['counted_by'] = $this->auth->id();
            $data['counted_at'] = Clock::now();
        }
        $id = (new ItemRepository($this->db))->create((int) $list['id'], $data);
        $this->logAction('item.created', [$owner->type => $owner->id(), 'list' => (int) $list['id'], 'item' => $id, 'name' => $data['name']]);
        $this->flash('success', $this->t('item.created', ['name' => (string) $data['name']]));

        if ($request->input('action') === 'save_and_new') {
            return $this->redirect($owner->path('/lists/' . (int) $list['id'] . '/items/new'));
        }

        return $this->redirect($owner->path('/lists/' . (int) $list['id']));
    }

    /** @param array<string,string> $params */
    public function edit(Request $request, array $params): Response
    {
        [$owner, $list] = $this->context($params);
        $this->requireAnyEdit($owner);
        $item = $this->item($list, $params);
        $old = $item;
        $old['price'] = fmt_input($item['price'], 4);
        $old['quantity'] = fmt_input($item['quantity'], 3);

        return $this->form($owner, $list, $item, $old, []);
    }

    /** @param array<string,string> $params */
    public function update(Request $request, array $params): Response
    {
        [$owner, $list] = $this->context($params);
        $this->requireAnyEdit($owner);
        $item = $this->item($list, $params);
        [$data, $errors] = $this->validate($request, $owner, $item);
        if ($errors !== []) {
            return $this->form($owner, $list, $item, $request->post, $errors, 422);
        }
        if (array_key_exists('quantity', $data)) {
            $old = Num::toFloat($item['quantity']);
            if ($data['quantity'] === null) {
                $data['counted_by'] = null;
                $data['counted_at'] = null;
            } elseif ($old === null || abs($old - (float) $data['quantity']) > 0.0000001) {
                $data['counted_by'] = $this->auth->id();
                $data['counted_at'] = Clock::now();
            }
        }
        if ($data !== []) {
            (new ItemRepository($this->db))->update((int) $item['id'], $data);
        }
        $this->logAction('item.updated', [$owner->type => $owner->id(), 'item' => (int) $item['id']] + $data);
        $this->flash('success', $this->t('common.saved'));

        return $this->redirect($owner->path('/lists/' . (int) $list['id']));
    }

    /** @param array<string,string> $params */
    public function delete(Request $request, array $params): Response
    {
        [$owner, $list] = $this->context($params);
        $this->requireStructure($owner);
        $item = $this->item($list, $params);
        (new ItemRepository($this->db))->delete((int) $item['id']);
        $this->logAction('item.deleted', [$owner->type => $owner->id(), 'item' => (int) $item['id'], 'name' => (string) $item['name']]);
        $this->flash('success', $this->t('item.deleted', ['name' => (string) $item['name']]));

        return $this->redirect($owner->path('/lists/' . (int) $list['id']));
    }

    /** @param array<string,string> $params */
    public function move(Request $request, array $params): Response
    {
        [$owner, $list] = $this->context($params);
        $this->requireStructure($owner);
        $item = $this->item($list, $params);
        $direction = $request->input('direction') === 'up' ? 'up' : 'down';
        (new ItemRepository($this->db))->move((int) $list['id'], (int) $item['id'], $direction);

        return $this->redirect($owner->path('/lists/' . (int) $list['id']));
    }

    /**
     * @param array<string,string> $params
     * @return array{0:Owner,1:array<string,mixed>}
     */
    private function context(array $params): array
    {
        $owner = $this->owner($params);
        $list = (new ListRepository($this->db))->findForOwner($owner, $this->intParam($params, 'list'));
        if ($list === null) {
            $this->notFound();
        }

        return [$owner, $list];
    }

    /**
     * @param array<string,mixed> $list
     * @param array<string,string> $params
     * @return array<string,mixed>
     */
    private function item(array $list, array $params): array
    {
        $item = (new ItemRepository($this->db))->findInList((int) $list['id'], $this->intParam($params, 'item'));

        return $item ?? $this->notFound();
    }

    private function requireStructure(Owner $owner): void
    {
        if (!$this->access->canEditStructure($owner)) {
            $this->deny();
        }
    }

    private function requireAnyEdit(Owner $owner): void
    {
        if (!$this->access->canEditStructure($owner) && !$this->access->canEditPrices($owner)) {
            $this->deny();
        }
    }

    /**
     * Only fields the user may change are validated and returned.
     *
     * @param array<string,mixed>|null $item
     * @return array{0:array<string,mixed>,1:array<string,string>}
     */
    private function validate(Request $request, Owner $owner, ?array $item): array
    {
        $data = [];
        $errors = [];
        $language = $this->app->i18n->language();

        if ($this->access->canEditStructure($owner)) {
            $data['name'] = self::clean($request->input('name'), 255);
            $data['article_no'] = self::clean($request->input('article_no'), 100);
            $data['unit'] = self::clean($request->input('unit'), 50);
            $data['note'] = self::clean($request->input('note'), 500);
            if ($data['name'] === '') {
                $errors['name'] = $this->t('validation.required');
            }
        }

        if ($this->access->canEditPrices($owner)) {
            $price = Num::parse($request->input('price'), $language);
            if ($price === false || (is_float($price) && $price < 0)) {
                $errors['price'] = $this->t('validation.number');
            } else {
                $data['price'] = $price === null ? null : round($price, 4);
            }
        }

        if ($this->access->canEditQuantities($owner)) {
            $quantity = Num::parse($request->input('quantity'), $language);
            if ($quantity === false || (is_float($quantity) && $quantity < 0)) {
                $errors['quantity'] = $this->t('validation.number');
            } else {
                $data['quantity'] = $quantity === null ? null : CountingService::roundQuantity($quantity);
            }
        }

        if ($item === null && !isset($data['name'])) {
            $errors['name'] = $this->t('validation.required');
        }

        return [$data, $errors];
    }

    /**
     * @param array<string,mixed> $list
     * @param array<string,mixed>|null $item
     * @param array<string,mixed> $old
     * @param array<string,string> $errors
     */
    private function form(Owner $owner, array $list, ?array $item, array $old, array $errors, int $status = 200): Response
    {
        return $this->render('items/form', [
            'owner' => $owner,
            'list' => $list,
            'item' => $item,
            'old' => $old,
            'errors' => $errors,
            'canStructure' => $this->access->canEditStructure($owner),
            'canPrices' => $this->access->canEditPrices($owner),
            'canQuantities' => $this->access->canEditQuantities($owner),
            'units' => (new ItemRepository($this->db))->knownUnits(),
        ], $status);
    }
}
