<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

/**
 * Renderizador isolado de templates PHP das views do DomainBlog (SRP / DRY).
 */
final class BlogViewRenderer
{
    /**
     * @param array<string, mixed> $vars
     */
    public function render(string $viewFile, array $vars = []): string
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        require $viewFile;
        return (string)ob_get_clean();
    }
}
