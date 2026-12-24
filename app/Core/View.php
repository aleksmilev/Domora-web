<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    public function __construct(private string $viewsDir)
    {
    }

    /** @param array<string, mixed> $data */
    public function render(string $template, array $data = [], ?string $layout = null): string
    {
        $content = $this->renderFile($template, $data);
        if ($layout === null) {
            return $content;
        }
        $data['content'] = $content;
        return $this->renderFile($layout, $data);
    }

    /** @param array<string, mixed> $data */
    public function partial(string $name, array $data = []): string
    {
        return $this->renderFile('partials/' . $name, $data);
    }

    /** @param array<string, mixed> $data */
    private function renderFile(string $template, array $data): string
    {
        $path = rtrim($this->viewsDir, '/') . '/' . $template . '.php';
        if (!is_file($path)) {
            throw new \RuntimeException('View not found: ' . $template);
        }
        ob_start();
        (static function (string $__path, array $data): void {
            require $__path;
        })($path, $data);
        return (string) ob_get_clean();
    }
}
