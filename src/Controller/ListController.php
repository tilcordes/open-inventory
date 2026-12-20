<?php

declare(strict_types=1);

namespace OpenInventory\Controller;

use OpenInventory\Http\Request;
use OpenInventory\Http\Response;
use OpenInventory\Repository\ItemRepository;
use OpenInventory\Repository\ListRepository;
use OpenInventory\Service\Owner;

/**
 * Lists of templates and inventories share this controller; the route
 * decides which owner is addressed.
 */
final class ListController extends Controller
{
    /** @param array<string,string> $params */
    public function show(Request $request, array $params): Response
    {
        $owner = $this->viewableOwner($this->owner($params));
        $list = $this->list($owner, $params);

        return $this->render('lists/show', [
            'owner' => $owner,
            'list' => $list,
            'items' => (new ItemRepository($this->db))->forList((int) $list['id']),
            'stats' => (new ListRepository($this->db))->stats((int) $list['id']),
            'canEdit' => $this->access->canEditStructure($owner),
            'canPrices' => $this->access->canEditPrices($owner),
            'canQuantities' => $this->access->canEditQuantities($owner),
        ]);
    }

    /** @param array<string,string> $params */
    public function create(Request $request, array $params): Response
    {
        $owner = $this->editableOwner($params);

        return $this->render('lists/form', ['owner' => $owner, 'list' => null, 'old' => [], 'errors' => []]);
    }

    /** @param array<string,string> $params */
    public function store(Request $request, array $params): Response
    {
        $owner = $this->editableOwner($params);
        [$name, $location, $errors] = $this->validate($request);
        if ($errors !== []) {
            return $this->render('lists/form', ['owner' => $owner, 'list' => null, 'old' => $request->post, 'errors' => $errors], 422);
        }
        $id = (new ListRepository($this->db))->create($owner, $name, $location);
        $this->logAction('list.created', [$owner->type => $owner->id(), 'list' => $id, 'name' => $name]);
        $this->flash('success', $this->t('list.created', ['name' => $name]));

        return $this->redirect($owner->path('/lists/' . $id));
    }

    /** @param array<string,string> $params */
    public function edit(Request $request, array $params): Response
    {
        $owner = $this->editableOwner($params);
        $list = $this->list($owner, $params);

        return $this->render('lists/form', ['owner' => $owner, 'list' => $list, 'old' => $list, 'errors' => []]);
    }

    /** @param array<string,string> $params */
    public function update(Request $request, array $params): Response
    {
        $owner = $this->editableOwner($params);
        $list = $this->list($owner, $params);
        [$name, $location, $errors] = $this->validate($request);
        if ($errors !== []) {
            return $this->render('lists/form', ['owner' => $owner, 'list' => $list, 'old' => $request->post, 'errors' => $errors], 422);
        }
        (new ListRepository($this->db))->update((int) $list['id'], $name, $location);
        $this->logAction('list.updated', [$owner->type => $owner->id(), 'list' => (int) $list['id'], 'name' => $name]);
        $this->flash('success', $this->t('common.saved'));

        return $this->redirect($owner->path('/lists/' . (int) $list['id']));
    }

    /** @param array<string,string> $params */
    public function delete(Request $request, array $params): Response
    {
        $owner = $this->editableOwner($params);
        $list = $this->list($owner, $params);
        (new ListRepository($this->db))->delete((int) $list['id']);
        $this->logAction('list.deleted', [$owner->type => $owner->id(), 'list' => (int) $list['id'], 'name' => (string) $list['name']]);
        $this->flash('success', $this->t('list.deleted', ['name' => (string) $list['name']]));

        return $this->redirect($owner->path());
    }

    /** @param array<string,string> $params */
    public function move(Request $request, array $params): Response
    {
        $owner = $this->editableOwner($params);
        $list = $this->list($owner, $params);
        $direction = $request->input('direction') === 'up' ? 'up' : 'down';
        (new ListRepository($this->db))->move($owner, (int) $list['id'], $direction);

        return $this->redirect($owner->path());
    }

    /** @param array<string,string> $params */
    private function editableOwner(array $params): Owner
    {
        $owner = $this->owner($params);
        if (!$this->access->canEditStructure($owner)) {
            $this->deny();
        }

        return $owner;
    }

    /**
     * @param array<string,string> $params
     * @return array<string,mixed>
     */
    private function list(Owner $owner, array $params): array
    {
        $list = (new ListRepository($this->db))->findForOwner($owner, $this->intParam($params, 'list'));

        return $list ?? $this->notFound();
    }

    /** @return array{0:string,1:string,2:array<string,string>} */
    private function validate(Request $request): array
    {
        $name = self::clean($request->input('name'), 190);
        $location = self::clean($request->input('location'), 190);
        $errors = [];
        if ($name === '') {
            $errors['name'] = $this->t('validation.required');
        }

        return [$name, $location, $errors];
    }
}
