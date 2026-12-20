<?php

declare(strict_types=1);

namespace OpenInventory\Controller;

use OpenInventory\App;
use OpenInventory\Auth;
use OpenInventory\Database;
use OpenInventory\Http\HttpException;
use OpenInventory\Http\Response;
use OpenInventory\Repository\InventoryRepository;
use OpenInventory\Repository\TemplateRepository;
use OpenInventory\Service\Access;
use OpenInventory\Service\Owner;
use OpenInventory\Session;
use OpenInventory\Support\AuditLog;

abstract class Controller
{
    protected Database $db;
    protected Auth $auth;
    protected Session $session;
    protected Access $access;

    public function __construct(protected App $app)
    {
        $this->db = $app->db;
        $this->auth = $app->auth;
        $this->session = $app->session;
        $this->access = new Access($app->auth);
    }

    /** @param array<string,mixed> $data */
    protected function render(string $template, array $data = [], int $status = 200, ?string $layout = 'layouts/app'): Response
    {
        return Response::html($this->app->view->render($template, $data, $layout), $status);
    }

    /** @param array<string,string|int> $query */
    protected function redirect(string $path, array $query = []): Response
    {
        return Response::redirect($this->app->url($path, $query));
    }

    protected function flash(string $type, string $message): void
    {
        $this->session->flash($type, $message);
    }

    /** @param array<string,string|int|float> $params */
    protected function t(string $key, array $params = []): string
    {
        return $this->app->i18n->t($key, $params);
    }

    protected function deny(): never
    {
        throw new HttpException(403);
    }

    protected function notFound(): never
    {
        throw new HttpException(404);
    }

    /** @param array<string,mixed> $details */
    protected function logAction(string $action, array $details = []): void
    {
        (new AuditLog($this->db))->record($this->auth->id(), $this->auth->name(), $action, $details, $this->app->request->ip());
    }

    /** @param array<string,string> $params */
    protected function intParam(array $params, string $key): int
    {
        $value = $params[$key] ?? '';
        if (!ctype_digit($value)) {
            $this->notFound();
        }

        return (int) $value;
    }

    /**
     * Resolves the template or inventory addressed by the route.
     *
     * @param array<string,string> $params
     */
    protected function owner(array $params, string $typeKey = 'ctx', string $idKey = 'owner'): Owner
    {
        $id = $this->intParam($params, $idKey);
        $type = $params[$typeKey] ?? '';
        if ($type === 'templates') {
            $record = (new TemplateRepository($this->db))->find($id);

            return $record === null ? $this->notFound() : Owner::template($record);
        }
        if ($type === 'inventories') {
            $record = (new InventoryRepository($this->db))->find($id);

            return $record === null ? $this->notFound() : Owner::inventory($record);
        }
        $this->notFound();
    }

    protected function viewableOwner(Owner $owner): Owner
    {
        if (!$this->access->canView($owner)) {
            $this->deny();
        }

        return $owner;
    }

    /** Limits a text input and removes control characters. */
    protected static function clean(string $value, int $maxLength): string
    {
        $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', trim($value));
        $value = (string) preg_replace('/\s*[\r\n]+\s*/u', ' ', $value);

        return mb_substr($value, 0, $maxLength);
    }
}
