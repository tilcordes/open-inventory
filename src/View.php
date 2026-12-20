<?php

declare(strict_types=1);

namespace OpenInventory;

use RuntimeException;
use Throwable;

/**
 * Renders PHP templates from the "views" directory. Templates must escape
 * all dynamic output with e().
 */
final class View
{
    /** @var array<string,mixed> */
    private array $shared = [];

    private string $title = '';

    public function __construct(private string $directory)
    {
    }

    /** Called from templates to set the page title used by the layout. */
    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /** @param array<string,mixed> $data */
    public function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $data += $this->shared;
        $content = $this->renderFile($template, $data);
        if ($layout === null) {
            return $content;
        }

        return $this->renderFile($layout, ['content' => $content] + $data);
    }

    /** @param array<string,mixed> $data */
    public function partial(string $template, array $data = []): string
    {
        return $this->renderFile($template, $data + $this->shared);
    }

    /** @param array<string,mixed> $data */
    private function renderFile(string $template, array $data): string
    {
        if (preg_match('#^[a-z0-9_-]+(/[a-z0-9_-]+)*$#', $template) !== 1) {
            throw new RuntimeException('Invalid template name.');
        }
        $file = $this->directory . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new RuntimeException(sprintf('Template "%s" not found.', $template));
        }

        $level = ob_get_level();
        ob_start();
        try {
            (function (string $__file, array $__data): void {
                extract($__data, EXTR_SKIP);
                include $__file;
            })->call($this, $file, $data);
        } catch (Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            throw $e;
        }

        return (string) ob_get_clean();
    }
}
