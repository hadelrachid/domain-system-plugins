<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_theme_studio\Mcp;

use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;
use DomainSystem\Plugins\domain_theme_studio\Services\ThemeArchitectureSpecProvider;

final class ThemeGetArchitectureSpecTool implements McpToolInterface
{
    public function __construct(
        private readonly ThemeArchitectureSpecProvider $specProvider
    ) {
    }

    public function getName(): string
    {
        return 'theme_get_architecture_spec';
    }

    public function getDescription(): string
    {
        return 'Retorna o catálogo LEGO completo (variantes de Header, Footer, seções encaixáveis), plugins ativos conectados ao MySQL e regras obrigatórias de responsividade Mobile+Desktop.';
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
        return $this->specProvider->getSpec();
    }
}
