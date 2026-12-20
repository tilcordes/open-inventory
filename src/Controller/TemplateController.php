<?php

declare(strict_types=1);

namespace OpenInventory\Controller;

use OpenInventory\Http\Request;
use OpenInventory\Http\Response;
use OpenInventory\Permissions as P;
use OpenInventory\Repository\InventoryRepository;
use OpenInventory\Repository\ListRepository;
use OpenInventory\Repository\TemplateRepository;
use OpenInventory\Service\CsvImporter;
use OpenInventory\Service\InventoryService;
use OpenInventory\Service\Owner;

final class TemplateController extends Controller
{
    private const MAX_IMPORT_BYTES = 5 * 1024 * 1024;

    public function index(Request $request): Response
    {
        return $this->render('templates/index', [
            'templates' => (new TemplateRepository($this->db))->all(),
            'canEdit' => $this->auth->can(P::TEMPLATES),
            'canStart' => $this->auth->can(P::INVENTORY_MANAGE),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->render('templates/form', ['template' => null, 'old' => [], 'errors' => []]);
    }

    public function store(Request $request): Response
    {
        [$name, $description, $errors] = $this->validate($request);
        if ($errors !== []) {
            return $this->render('templates/form', ['template' => null, 'old' => $request->post, 'errors' => $errors], 422);
        }
        $id = (new TemplateRepository($this->db))->create($name, $description);
        $this->logAction('template.created', ['template' => $id, 'name' => $name]);
        $this->flash('success', $this->t('template.created', ['name' => $name]));

        return $this->redirect('/templates/' . $id);
    }

    /** @param array<string,string> $params */
    public function show(Request $request, array $params): Response
    {
        $owner = $this->viewableOwner($this->template($params));
        $inventories = new InventoryRepository($this->db);

        return $this->render('templates/show', [
            'owner' => $owner,
            'template' => $owner->record,
            'lists' => (new ListRepository($this->db))->forOwner($owner),
            'canEdit' => $this->access->canEditStructure($owner),
            'canPrices' => $this->access->canEditPrices($owner),
            'canExport' => $this->access->canExport($owner),
            'canStart' => $this->auth->can(P::INVENTORY_MANAGE),
            'running' => $inventories->inProgress(),
        ]);
    }

    /** @param array<string,string> $params */
    public function edit(Request $request, array $params): Response
    {
        $owner = $this->template($params);

        return $this->render('templates/form', ['template' => $owner->record, 'old' => $owner->record, 'errors' => []]);
    }

    /** @param array<string,string> $params */
    public function update(Request $request, array $params): Response
    {
        $owner = $this->template($params);
        [$name, $description, $errors] = $this->validate($request);
        if ($errors !== []) {
            return $this->render('templates/form', ['template' => $owner->record, 'old' => $request->post, 'errors' => $errors], 422);
        }
        (new TemplateRepository($this->db))->update($owner->id(), $name, $description);
        $this->logAction('template.updated', ['template' => $owner->id(), 'name' => $name]);
        $this->flash('success', $this->t('common.saved'));

        return $this->redirect($owner->path());
    }

    /** @param array<string,string> $params */
    public function deleteForm(Request $request, array $params): Response
    {
        $owner = $this->template($params);

        return $this->render('templates/delete', [
            'template' => $owner->record,
            'lists' => (new ListRepository($this->db))->forOwner($owner),
        ]);
    }

    /** @param array<string,string> $params */
    public function delete(Request $request, array $params): Response
    {
        $owner = $this->template($params);
        if (!$request->checked('confirm')) {
            $this->flash('error', $this->t('common.confirm_required'));

            return $this->redirect($owner->path('/delete'));
        }
        (new TemplateRepository($this->db))->delete($owner->id());
        $this->logAction('template.deleted', ['template' => $owner->id(), 'name' => $owner->name()]);
        $this->flash('success', $this->t('template.deleted', ['name' => $owner->name()]));

        return $this->redirect('/templates');
    }

    /** @param array<string,string> $params */
    public function duplicate(Request $request, array $params): Response
    {
        $owner = $this->template($params);
        $name = mb_substr($this->t('template.copy_name', ['name' => $owner->name()]), 0, 190);
        $id = (new InventoryService($this->db))->duplicateTemplate($owner->id(), $name);
        $this->logAction('template.duplicated', ['template' => $id, 'source' => $owner->id()]);
        $this->flash('success', $this->t('template.created', ['name' => $name]));

        return $this->redirect('/templates/' . $id);
    }

    /** @param array<string,string> $params */
    public function importForm(Request $request, array $params): Response
    {
        $owner = $this->template($params);

        return $this->render('templates/import', [
            'template' => $owner->record,
            'lists' => (new ListRepository($this->db))->forOwner($owner),
            'result' => null,
            'error' => null,
        ]);
    }

    /** @param array<string,string> $params */
    public function import(Request $request, array $params): Response
    {
        $owner = $this->template($params);
        $lists = new ListRepository($this->db);
        $render = fn (?array $result, ?string $error, int $status = 200): Response => $this->render('templates/import', [
            'template' => $owner->record,
            'lists' => $lists->forOwner($owner),
            'result' => $result,
            'error' => $error,
        ], $status);

        $file = $request->file('file');
        if ($file === null || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return $render(null, $this->t('import.error_upload'), 422);
        }
        if ($file['size'] > self::MAX_IMPORT_BYTES) {
            return $render(null, $this->t('import.error_size', ['size' => '5 MB']), 422);
        }

        $targetListId = $request->postInt('list_id');
        if ($targetListId !== null && $lists->findForOwner($owner, $targetListId) === null) {
            $targetListId = null;
        }
        $content = (string) file_get_contents($file['tmp_name']);
        $importer = new CsvImporter($this->db, $this->app->i18n->language());
        $result = $importer->import($owner, $content, $targetListId, self::clean($request->input('new_list'), 190));
        if ($result['error'] !== null) {
            return $render(null, $this->t($result['error']), 422);
        }
        (new TemplateRepository($this->db))->touch($owner->id());
        $this->logAction('template.imported', ['template' => $owner->id(), 'items' => $result['items_imported'], 'lists' => $result['lists_created']]);

        return $render($result, null);
    }

    /** @param array<string,string> $params */
    private function template(array $params): Owner
    {
        return $this->owner(['ctx' => 'templates', 'owner' => $params['id'] ?? '']);
    }

    /** @return array{0:string,1:string,2:array<string,string>} */
    private function validate(Request $request): array
    {
        $name = self::clean($request->input('name'), 190);
        $description = self::clean($request->input('description'), 1000);
        $errors = [];
        if ($name === '') {
            $errors['name'] = $this->t('validation.required');
        }

        return [$name, $description, $errors];
    }
}
