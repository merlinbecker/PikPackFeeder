<?php
declare(strict_types=1);

namespace PicPakFeeder;

/**
 * Rendert PHP-Templates aus templates/. In Templates immer e() für Ausgaben verwenden.
 */
final class View
{
    /** @param array<string, mixed> $shared Variablen für alle Templates (z. B. csrf) */
    public function __construct(private array $shared = [], private readonly string $dir = PPF_ROOT . '/templates')
    {
    }

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /** @param array<string, mixed> $vars */
    public function render(string $template, array $vars = [], ?string $layout = 'layout'): string
    {
        $content = $this->renderFile($template, $vars);
        if ($layout === null) {
            return $content;
        }
        return $this->renderFile($layout, $vars + ['content' => $content]);
    }

    /** @param array<string, mixed> $vars */
    private function renderFile(string $template, array $vars): string
    {
        $file = $this->dir . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("Template fehlt: $template");
        }
        $vars = $vars + $this->shared;
        ob_start();
        try {
            (static function (string $__file, array $__vars): void {
                extract($__vars, EXTR_SKIP);
                require $__file;
            })($file, $vars);
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
