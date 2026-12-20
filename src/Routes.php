<?php

declare(strict_types=1);

namespace OpenInventory;

use OpenInventory\Controller\AssetController;
use OpenInventory\Controller\AuthController;
use OpenInventory\Controller\CountController;
use OpenInventory\Controller\ExportController;
use OpenInventory\Controller\InventoryController;
use OpenInventory\Controller\ItemController;
use OpenInventory\Controller\ListController;
use OpenInventory\Controller\PriceController;
use OpenInventory\Controller\SettingsController;
use OpenInventory\Controller\SetupController;
use OpenInventory\Controller\TemplateController;
use OpenInventory\Controller\ThemeController;
use OpenInventory\Controller\UserController;
use OpenInventory\Http\Router;
use OpenInventory\Permissions as P;

final class Routes
{
    public static function router(): Router
    {
        $r = new Router();
        $guest = ['auth' => false, 'guest' => true];

        // Installation
        $r->get('/setup', SetupController::class, 'show', ['auth' => false, 'setup' => true]);
        $r->post('/setup', SetupController::class, 'store', ['auth' => false, 'setup' => true]);

        // Authentication
        $r->get('/logo', AssetController::class, 'logo', ['auth' => false, 'always' => true]);
        $r->get('/login', AuthController::class, 'loginForm', $guest);
        $r->post('/login', AuthController::class, 'login', $guest);
        $r->get('/password/forgot', AuthController::class, 'forgotForm', $guest);
        $r->post('/password/forgot', AuthController::class, 'forgot', $guest);
        $r->get('/password/reset/{token:[a-f0-9]{64}}', AuthController::class, 'resetForm', $guest);
        $r->post('/password/reset/{token:[a-f0-9]{64}}', AuthController::class, 'reset', $guest);
        $r->get('/password/change', AuthController::class, 'changeForm', ['password_change' => true]);
        $r->post('/password/change', AuthController::class, 'change', ['password_change' => true]);
        $r->post('/logout', AuthController::class, 'logout', ['password_change' => true]);
        $r->post('/theme', ThemeController::class, 'update', ['auth' => false, 'always' => true]);

        // Counting (every signed-in user)
        $r->get('/', CountController::class, 'index');
        $r->post('/count', CountController::class, 'save');
        $r->post('/count/skip', CountController::class, 'skip');
        $r->post('/count/scope', CountController::class, 'scope');
        $r->post('/count/unskip', CountController::class, 'unskip');
        $r->get('/count/add', CountController::class, 'addForm');
        $r->post('/count/add', CountController::class, 'add');
        $r->get('/count/mine', CountController::class, 'mine');
        $r->post('/count/items/{item}/correct', CountController::class, 'correct');

        // Inventories
        $r->get('/inventories', InventoryController::class, 'index', ['permissions' => [P::INVENTORY_VIEW, P::INVENTORY_HISTORY, P::INVENTORY_MANAGE, P::PRICES, P::EXPORT]]);
        $r->get('/inventories/new', InventoryController::class, 'create', ['permissions' => [P::INVENTORY_MANAGE]]);
        $r->post('/inventories', InventoryController::class, 'store', ['permissions' => [P::INVENTORY_MANAGE]]);
        $r->get('/inventories/{id}', InventoryController::class, 'show');
        $r->get('/inventories/{id}/edit', InventoryController::class, 'edit', ['permissions' => [P::INVENTORY_MANAGE]]);
        $r->post('/inventories/{id}/edit', InventoryController::class, 'update', ['permissions' => [P::INVENTORY_MANAGE]]);
        $r->get('/inventories/{id}/complete', InventoryController::class, 'completeForm', ['permissions' => [P::INVENTORY_MANAGE]]);
        $r->post('/inventories/{id}/complete', InventoryController::class, 'complete', ['permissions' => [P::INVENTORY_MANAGE]]);
        $r->post('/inventories/{id}/reopen', InventoryController::class, 'reopen', ['permissions' => [P::INVENTORY_MANAGE]]);
        $r->get('/inventories/{id}/delete', InventoryController::class, 'deleteForm', ['permissions' => [P::INVENTORY_MANAGE]]);
        $r->post('/inventories/{id}/delete', InventoryController::class, 'delete', ['permissions' => [P::INVENTORY_MANAGE]]);
        $r->post('/inventories/{id}/template', InventoryController::class, 'toTemplate', ['permissions' => [P::TEMPLATES]]);

        // Templates
        $r->get('/templates', TemplateController::class, 'index', ['permissions' => [P::TEMPLATES, P::PRICES, P::INVENTORY_MANAGE]]);
        $r->get('/templates/new', TemplateController::class, 'create', ['permissions' => [P::TEMPLATES]]);
        $r->post('/templates', TemplateController::class, 'store', ['permissions' => [P::TEMPLATES]]);
        $r->get('/templates/{id}', TemplateController::class, 'show');
        $r->get('/templates/{id}/edit', TemplateController::class, 'edit', ['permissions' => [P::TEMPLATES]]);
        $r->post('/templates/{id}/edit', TemplateController::class, 'update', ['permissions' => [P::TEMPLATES]]);
        $r->get('/templates/{id}/delete', TemplateController::class, 'deleteForm', ['permissions' => [P::TEMPLATES]]);
        $r->post('/templates/{id}/delete', TemplateController::class, 'delete', ['permissions' => [P::TEMPLATES]]);
        $r->post('/templates/{id}/duplicate', TemplateController::class, 'duplicate', ['permissions' => [P::TEMPLATES]]);
        $r->get('/templates/{id}/import', TemplateController::class, 'importForm', ['permissions' => [P::TEMPLATES]]);
        $r->post('/templates/{id}/import', TemplateController::class, 'import', ['permissions' => [P::TEMPLATES]]);

        // Lists, items, prices and exports of templates and inventories
        $owner = '/{ctx:templates|inventories}/{owner}';
        $r->get($owner . '/lists/new', ListController::class, 'create');
        $r->post($owner . '/lists', ListController::class, 'store');
        $r->get($owner . '/lists/{list}', ListController::class, 'show');
        $r->get($owner . '/lists/{list}/edit', ListController::class, 'edit');
        $r->post($owner . '/lists/{list}/edit', ListController::class, 'update');
        $r->post($owner . '/lists/{list}/delete', ListController::class, 'delete');
        $r->post($owner . '/lists/{list}/move', ListController::class, 'move');
        $r->get($owner . '/lists/{list}/items/new', ItemController::class, 'create');
        $r->post($owner . '/lists/{list}/items', ItemController::class, 'store');
        $r->get($owner . '/lists/{list}/items/{item}/edit', ItemController::class, 'edit');
        $r->post($owner . '/lists/{list}/items/{item}/edit', ItemController::class, 'update');
        $r->post($owner . '/lists/{list}/items/{item}/delete', ItemController::class, 'delete');
        $r->post($owner . '/lists/{list}/items/{item}/move', ItemController::class, 'move');
        $r->get($owner . '/prices', PriceController::class, 'show', ['permissions' => [P::PRICES]]);
        $r->post($owner . '/prices', PriceController::class, 'save', ['permissions' => [P::PRICES]]);
        $r->post($owner . '/prices/adopt', PriceController::class, 'adopt', ['permissions' => [P::PRICES]]);
        $r->get($owner . '/export/{format:pdf|ods|xlsx|csv}', ExportController::class, 'export', ['permissions' => [P::EXPORT]]);

        // Users
        $r->get('/users', UserController::class, 'index', ['permissions' => [P::USERS, P::RIGHTS]]);
        $r->get('/users/new', UserController::class, 'create', ['permissions' => [P::USERS]]);
        $r->post('/users', UserController::class, 'store', ['permissions' => [P::USERS]]);
        $r->get('/users/{id}/edit', UserController::class, 'edit', ['permissions' => [P::USERS, P::RIGHTS]]);
        $r->post('/users/{id}/edit', UserController::class, 'update', ['permissions' => [P::USERS, P::RIGHTS]]);
        $r->post('/users/{id}/delete', UserController::class, 'delete', ['permissions' => [P::USERS]]);
        $r->post('/users/{id}/password', UserController::class, 'resetPassword', ['permissions' => [P::USERS]]);

        // Settings
        $r->get('/settings', SettingsController::class, 'show', ['permissions' => [P::SETTINGS]]);
        $r->post('/settings', SettingsController::class, 'update', ['permissions' => [P::SETTINGS]]);
        $r->post('/settings/logo', SettingsController::class, 'uploadLogo', ['permissions' => [P::SETTINGS]]);
        $r->post('/settings/logo/delete', SettingsController::class, 'deleteLogo', ['permissions' => [P::SETTINGS]]);
        $r->post('/settings/logo/exports', SettingsController::class, 'logoExports', ['permissions' => [P::SETTINGS]]);
        $r->post('/settings/mail-test', SettingsController::class, 'testMail', ['permissions' => [P::SETTINGS]]);
        $r->get('/settings/audit', SettingsController::class, 'audit', ['permissions' => [P::SETTINGS, P::RIGHTS]]);

        return $r;
    }
}
