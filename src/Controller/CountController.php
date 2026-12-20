<?php

declare(strict_types=1);

namespace OpenInventory\Controller;

use OpenInventory\Http\Request;
use OpenInventory\Http\Response;
use OpenInventory\Repository\ItemRepository;
use OpenInventory\Service\CountingService;
use OpenInventory\Support\Num;

/**
 * The counting screen: shows one article at a time.
 */
final class CountController extends Controller
{
    private const MAX_SKIPPED = 500;

    public function index(Request $request): Response
    {
        $counting = $this->counting();
        $userId = (int) $this->auth->id();
        $lists = $counting->activeLists();
        $listId = $this->scopeListId($lists);
        $skipped = $this->skipped();

        $inventories = $counting->activeInventories();
        if ($inventories === []) {
            return $this->render('count/done', ['state' => 'no_inventory', 'lists' => [], 'listId' => null, 'progress' => null]);
        }

        $item = $counting->next($userId, $listId, $skipped);
        $progress = $counting->progress($userId, $listId, $skipped);

        if ($item === null) {
            $state = 'done';
            if ($progress['counted'] < $progress['total']) {
                $state = $progress['skipped'] > 0 ? 'skipped' : 'in_use';
            }

            return $this->render('count/done', [
                'state' => $state,
                'lists' => $lists,
                'listId' => $listId,
                'progress' => $progress,
            ]);
        }

        return $this->render('count/index', [
            'item' => $item,
            'lists' => $lists,
            'listId' => $listId,
            'progress' => $progress,
            'multipleInventories' => count($inventories) > 1,
            'reservationMinutes' => $this->reservationMinutes(),
        ]);
    }

    public function save(Request $request): Response
    {
        $itemId = $request->postInt('item_id');
        if ($itemId === null) {
            return $this->redirect('/');
        }
        $quantity = Num::parse($request->input('quantity'), $this->app->i18n->language());
        if ($quantity === null || $quantity === false || $quantity < 0) {
            $this->flash('error', $this->t($quantity === null ? 'count.error_required' : 'count.error_invalid'));

            return $this->redirect('/');
        }

        $counting = $this->counting();
        $item = $counting->findActiveItem($itemId);
        $result = $counting->save($itemId, (int) $this->auth->id(), $quantity);
        $this->removeSkipped($itemId);

        if ($result === CountingService::SAVED && $item !== null) {
            $this->flash('success', $this->t('count.saved', [
                'name' => (string) $item['name'],
                'quantity' => Num::format($quantity, $this->app->i18n->language(), 0, 3),
                'unit' => (string) $item['unit'],
            ]));
        } elseif ($result === CountingService::ALREADY_COUNTED) {
            $this->flash('warning', $this->t('count.already_counted'));
        } elseif ($result === CountingService::RESERVED_BY_OTHER) {
            $this->flash('warning', $this->t('count.reserved_by_other'));
        } else {
            $this->flash('warning', $this->t('count.not_available'));
        }

        return $this->redirect('/');
    }

    public function skip(Request $request): Response
    {
        $itemId = $request->postInt('item_id');
        if ($itemId !== null) {
            $this->counting()->release((int) $this->auth->id(), $itemId);
            $skipped = $this->skipped();
            if (!in_array($itemId, $skipped, true)) {
                $skipped[] = $itemId;
            }
            $this->session->set('count_skipped', array_slice($skipped, -self::MAX_SKIPPED));
        }

        return $this->redirect('/');
    }

    public function unskip(Request $request): Response
    {
        $this->session->remove('count_skipped');

        return $this->redirect('/');
    }

    public function scope(Request $request): Response
    {
        $listId = $request->postInt('list_id');
        if ($listId === null) {
            $this->session->remove('count_list');
        } else {
            $this->session->set('count_list', $listId);
        }

        return $this->redirect('/');
    }

    public function addForm(Request $request): Response
    {
        $lists = $this->counting()->activeLists();
        if ($lists === []) {
            return $this->redirect('/');
        }

        return $this->render('count/add', [
            'lists' => $lists,
            'old' => ['list_id' => (string) ($request->queryInt('list') ?? $this->scopeListId($lists) ?? '')],
            'errors' => [],
            'units' => (new ItemRepository($this->db))->knownUnits(),
        ]);
    }

    public function add(Request $request): Response
    {
        $counting = $this->counting();
        $lists = $counting->activeLists();
        $errors = [];
        $listId = $request->postInt('list_id');
        $list = $listId === null ? null : $counting->findActiveList($listId);
        if ($list === null) {
            $errors['list_id'] = $this->t('validation.required');
        }
        $name = self::clean($request->input('name'), 255);
        if ($name === '') {
            $errors['name'] = $this->t('validation.required');
        }
        $quantity = Num::parse($request->input('quantity'), $this->app->i18n->language());
        if ($quantity === null) {
            $errors['quantity'] = $this->t('validation.required');
        } elseif ($quantity === false || $quantity < 0) {
            $errors['quantity'] = $this->t('count.error_invalid');
        }

        if ($errors !== [] || $list === null || !is_float($quantity)) {
            return $this->render('count/add', [
                'lists' => $lists,
                'old' => $request->post,
                'errors' => $errors,
                'units' => (new ItemRepository($this->db))->knownUnits(),
            ], 422);
        }

        $counting->addFound((int) $list['id'], (int) $this->auth->id(), [
            'name' => $name,
            'article_no' => self::clean($request->input('article_no'), 100),
            'unit' => self::clean($request->input('unit'), 50),
            'note' => self::clean($request->input('note'), 500),
        ], $quantity);
        $this->flash('success', $this->t('count.added', ['name' => $name]));

        return $this->redirect('/');
    }

    public function mine(Request $request): Response
    {
        return $this->render('count/mine', [
            'items' => $this->counting()->recentCounts((int) $this->auth->id()),
        ]);
    }

    /** @param array<string,string> $params */
    public function correct(Request $request, array $params): Response
    {
        $itemId = $this->intParam($params, 'item');
        $reset = $request->input('action') === 'reset';
        $quantity = null;
        if (!$reset) {
            $parsed = Num::parse($request->input('quantity'), $this->app->i18n->language());
            if ($parsed === null || $parsed === false || $parsed < 0) {
                $this->flash('error', $this->t('count.error_invalid'));

                return $this->redirect('/count/mine');
            }
            $quantity = $parsed;
        }
        if ($this->counting()->correct($itemId, (int) $this->auth->id(), $quantity)) {
            $this->flash('success', $this->t($reset ? 'count.reset_done' : 'count.corrected'));
        } else {
            $this->flash('warning', $this->t('count.not_available'));
        }

        return $this->redirect('/count/mine');
    }

    private function counting(): CountingService
    {
        return new CountingService($this->db, $this->reservationMinutes());
    }

    private function reservationMinutes(): int
    {
        return max(1, $this->app->config->int('security.reservation_minutes', 10));
    }

    /** @return list<int> */
    private function skipped(): array
    {
        $skipped = $this->session->get('count_skipped', []);

        return is_array($skipped) ? array_values(array_filter($skipped, 'is_int')) : [];
    }

    private function removeSkipped(int $itemId): void
    {
        $skipped = array_values(array_filter($this->skipped(), static fn (int $id): bool => $id !== $itemId));
        $this->session->set('count_skipped', $skipped);
    }

    /** @param list<array<string,mixed>> $lists */
    private function scopeListId(array $lists): ?int
    {
        $listId = $this->session->get('count_list');
        if (!is_int($listId)) {
            return null;
        }
        foreach ($lists as $list) {
            if ((int) $list['id'] === $listId) {
                return $listId;
            }
        }
        $this->session->remove('count_list');

        return null;
    }
}
