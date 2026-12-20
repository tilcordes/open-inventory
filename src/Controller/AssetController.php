<?php

declare(strict_types=1);

namespace OpenInventory\Controller;

use OpenInventory\Http\Request;
use OpenInventory\Http\Response;
use OpenInventory\Service\Logo;

final class AssetController extends Controller
{
    public function logo(Request $request): Response
    {
        $logo = new Logo($this->app->settings, $this->app->config->storagePath('uploads'));
        $file = $logo->path();
        if ($file === null) {
            $this->notFound();
        }

        return new Response((string) file_get_contents($file), 200, [
            'Content-Type' => $logo->mime(),
            'Cache-Control' => 'public, max-age=86400',
            'Content-Security-Policy' => "default-src 'none'",
            'Content-Disposition' => 'inline',
        ]);
    }
}
