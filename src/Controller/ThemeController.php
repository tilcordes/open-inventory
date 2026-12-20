<?php

declare(strict_types=1);

namespace OpenInventory\Controller;

use OpenInventory\App;
use OpenInventory\Http\Request;
use OpenInventory\Http\Response;
use OpenInventory\Repository\UserRepository;

/**
 * Switches between automatic, light and dark colour scheme.
 */
final class ThemeController extends Controller
{
    public function update(Request $request): Response
    {
        $theme = $request->input('theme');
        if (!in_array($theme, App::THEMES, true)) {
            $theme = 'system';
        }
        $this->app->rememberTheme($theme);
        $userId = $this->auth->id();
        if ($userId !== null) {
            (new UserRepository($this->db))->update($userId, ['theme' => $theme]);
        }

        $return = $request->input('return');
        if (preg_match('#^/[A-Za-z0-9/_-]*$#', $return) !== 1 || str_starts_with($return, '//')) {
            $return = '/';
        }

        return $this->redirect($return);
    }
}
