<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Services;

use RuntimeException;
use Throwable;

/**
 * Renderizador isolado de views PHP do plugin DomainMCP (SRP).
 */
final class McpViewRenderer
{
    /**
     * @param array<string, mixed> $data
     */
    public function render(string $viewFile, array $data = []): string
    {
        if (!is_file($viewFile)) {
            throw new RuntimeException("View do DomainMCP não encontrada: {$viewFile}");
        }

        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $viewFile;
            return (string)ob_get_clean();
        } catch (Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            throw $e;
        }
    }
}
