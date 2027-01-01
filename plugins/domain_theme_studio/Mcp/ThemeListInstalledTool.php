<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_theme_studio\Mcp;

use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;
use DomainSystem\Plugins\domain_theme_studio\Contracts\ThemeDraftWorkspaceInterface;

final class ThemeListInstalledTool implements McpToolInterface
{
    public function __construct(
        private readonly ThemeDraftWorkspaceInterface $workspace
    ) {
    }

    public function getName(): string
    {
        return 'theme_list_installed';
    }

    public function getDescription(): string
    {
        return 'Lista todos os temas instalados no servidor, indicando qual está ativo em produção (protegido contra edição) e quais rascunhos podem ser editados/visualizados.';
    }

    public function getRequiredScope(): string
    {
        return 'themes:read';
    }

    public function getInputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass()];
    }

    public function execute(array $arguments, McpAuthContext $context): array
    {
        $themes = $this->workspace->listInstalledThemes();
        return [
            'active_theme' => $this->workspace->getActiveThemeSlug(),
            'count'        => count($themes),
            'themes'       => $themes,
        ];
    }
}
