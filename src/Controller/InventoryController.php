<?php

declare(strict_types=1);

namespace OpenInventory\Controller;

use OpenInventory\Http\HttpException;
use OpenInventory\Http\Request;
use OpenInventory\Http\Response;
use OpenInventory\Permissions as P;
use OpenInventory\Repository\InventoryRepository;
use OpenInventory\Repository\ListRepository;
use OpenInventory\Repository\TemplateRepository;
use OpenInventory\Service\InventoryService;
use OpenInventory\Service\Owner;
use OpenInventory\Support\Clock;

final class InventoryController extends Controller
{
    public function index(Request $request): Response
    {
        $repo = new InventoryRepository($this->db);
        $showRunning = $this->auth->canAny(P::INVENTORY_VIEW, P::INVENTORY_MANAGE, P::PRICES);
        $showCompleted = $this->auth->can(P::INVENTORY_HISTORY);

        return $this->render('inventories/index', [
            'running' => $showRunning ? $repo->all(Owner::STATUS_IN_PROGRESS) : [],
            'completed' => $showCompleted ? $repo->all(Owner::STATUS_COMPLETED) : [],
            'showRunning' => $showRunning,
            'showCompleted' => $showCompleted,
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form([
            'name' => $this->t('inventory.default_name', ['year' => substr(Clock::today($this->app->timezone()), 0, 4)]),
            'inventory_date' => Clock::today($this->app->timezone()),
            'template_id' => (string) ($request->queryInt('template') ?? ''),
        ], []);
    }

    public function store(Request $request): Response
    {
        [$name, $date, $errors] = $this->validateNameAndDate($request);
        $templateId = $request->postInt('template_id');
        if ($templateId !== null && (new TemplateRepository($this->db))->find($templateId) === null) {
            $errors['template_id'] = $this->t('validation.invalid');
        }
        if ($errors !== []) {
            return $this->form($request->post, $errors);
        }

        $id = (new InventoryService($this->db))->start($name, $date, $templateId, $this->auth->id());
        $this->logAction('inventory.started', ['inventory' => $id, 'name' => $name, 'template' => $templateId]);
        $this->flash('success', $this->t('inventory.started', ['name' => $name]));

        return $this->redirect('/inventories/' . $id);
    }

    /** @param array<string,string> $params */
    public function show(Request $request, array $params): Response
    {
        $owner = $this->viewableOwner($this->inventory($params));

        return $this->render('inventories/show', [
            'owner' => $owner,
            'inventory' => $owner->record,
            'stats' => (new InventoryRepository($this->db))->stats($owner->id()),
            'lists' => (new ListRepository($this->db))->forOwner($owner),
            'canEdit' => $this->access->canEditStructure($owner),
            'canPrices' => $this->access->canEditPrices($owner),
            'canExport' => $this->access->canExport($owner),
            'canManage' => $this->auth->can(P::INVENTORY_MANAGE),
            'canTemplate' => $owner->isCompleted() && $this->auth->can(P::TEMPLATES),
        ]);
    }

    /** @param array<string,string> $params */
    public function edit(Request $request, array $params): Response
    {
        $owner = $this->runningInventory($params);

        return $this->render('inventories/edit', ['inventory' => $owner->record, 'old' => $owner->record, 'errors' => []]);
    }

    /** @param array<string,string> $params */
    public function update(Request $request, array $params): Response
    {
        $owner = $this->runningInventory($params);
        [$name, $date, $errors] = $this->validateNameAndDate($request);
        if ($errors !== []) {
            return $this->render('inventories/edit', ['inventory' => $owner->record, 'old' => $request->post, 'errors' => $errors], 422);
        }
        (new InventoryRepository($this->db))->update($owner->id(), $name, $date);
        $this->logAction('inventory.updated', ['inventory' => $owner->id(), 'name' => $name]);
        $this->flash('success', $this->t('common.saved'));

        return $this->redirect($owner->path());
    }

    /** @param array<string,string> $params */
    public function completeForm(Request $request, array $params): Response
    {
        $owner = $this->runningInventory($params);

        return $this->render('inventories/complete', [
            'inventory' => $owner->record,
            'stats' => (new InventoryRepository($this->db))->stats($owner->id()),
        ]);
    }

    /** @param array<string,string> $params */
    public function complete(Request $request, array $params): Response
    {
        $owner = $this->runningInventory($params);
        $service = new InventoryService($this->db);
        $uncounted = $service->uncountedCount($owner->id());
        $zero = $request->checked('zero_uncounted');
        if ($uncounted > 0 && !$zero && !$request->checked('confirm_uncounted')) {
            $this->flash('error', $this->t('inventory.complete_confirm_required'));

            return $this->redirect($owner->path('/complete'));
        }
        $service->complete($owner->id(), $this->auth->id(), $zero);
        $this->logAction('inventory.completed', ['inventory' => $owner->id(), 'uncounted' => $uncounted, 'zeroed' => $zero]);
        $this->flash('success', $this->t('inventory.completed_message', ['name' => $owner->name()]));

        return $this->redirect($owner->path());
    }

    /** @param array<string,string> $params */
    public function reopen(Request $request, array $params): Response
    {
        $owner = $this->inventory($params);
        if (!$owner->isCompleted()) {
            return $this->redirect($owner->path());
        }
        (new InventoryService($this->db))->reopen($owner->id());
        $this->logAction('inventory.reopened', ['inventory' => $owner->id()]);
        $this->flash('success', $this->t('inventory.reopened', ['name' => $owner->name()]));

        return $this->redirect($owner->path());
    }

    /** @param array<string,string> $params */
    public function deleteForm(Request $request, array $params): Response
    {
        $owner = $this->inventory($params);

        return $this->render('inventories/delete', [
            'inventory' => $owner->record,
            'stats' => (new InventoryRepository($this->db))->stats($owner->id()),
        ]);
    }

    /** @param array<string,string> $params */
    public function delete(Request $request, array $params): Response
    {
        $owner = $this->inventory($params);
        if (!$request->checked('confirm')) {
            $this->flash('error', $this->t('common.confirm_required'));

            return $this->redirect($owner->path('/delete'));
        }
        (new InventoryRepository($this->db))->delete($owner->id());
        $this->logAction('inventory.deleted', ['inventory' => $owner->id(), 'name' => $owner->name()]);
        $this->flash('success', $this->t('inventory.deleted', ['name' => $owner->name()]));

        return $this->redirect('/inventories');
    }

    /** @param array<string,string> $params */
    public function toTemplate(Request $request, array $params): Response
    {
        $owner = $this->viewableOwner($this->inventory($params));
        if (!$owner->isCompleted()) {
            $this->deny();
        }
        $name = self::clean($request->input('name'), 190);
        if ($name === '') {
            $name = $this->t('template.from_inventory_name', ['name' => $owner->name()]);
        }
        $id = (new InventoryService($this->db))->createTemplateFromInventory($owner->id(), mb_substr($name, 0, 190));
        $this->logAction('template.created_from_inventory', ['template' => $id, 'inventory' => $owner->id()]);
        $this->flash('success', $this->t('template.created', ['name' => $name]));

        return $this->redirect('/templates/' . $id);
    }

    /** @param array<string,string> $params */
    private function inventory(array $params): Owner
    {
        return $this->owner(['ctx' => 'inventories', 'owner' => $params['id'] ?? '']);
    }

    /** @param array<string,string> $params */
    private function runningInventory(array $params): Owner
    {
        $owner = $this->inventory($params);
        if (!$owner->isInProgress()) {
            throw new HttpException(403, $this->t('inventory.locked'));
        }

        return $owner;
    }

    /** @return array{0:string,1:string,2:array<string,string>} */
    private function validateNameAndDate(Request $request): array
    {
        $errors = [];
        $name = self::clean($request->input('name'), 190);
        $date = trim($request->input('inventory_date'));
        if ($name === '') {
            $errors['name'] = $this->t('validation.required');
        }
        if (!Clock::isValidDate($date)) {
            $errors['inventory_date'] = $this->t('validation.date');
        }

        return [$name, $date, $errors];
    }

    /**
     * @param array<string,mixed> $old
     * @param array<string,string> $errors
     */
    private function form(array $old, array $errors): Response
    {
        return $this->render('inventories/create', [
            'old' => $old,
            'errors' => $errors,
            'templates' => (new TemplateRepository($this->db))->all(),
        ], $errors === [] ? 200 : 422);
    }
}
