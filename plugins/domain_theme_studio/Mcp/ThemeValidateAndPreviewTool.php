<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_theme_studio\Mcp;

use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;
use DomainSystem\Plugins\domain_theme_studio\Services\ThemeSmokeValidatorService;

final class ThemeValidateAndPreviewTool implements McpToolInterface
{
    public function __construct(
        private readonly ThemeSmokeValidatorService $validator
    ) {
    }

    public function getName(): string
    {
        return 'theme_validate_and_preview';
    }

    public function getDescription(): string
    {
        return 'Valida estrutura, segurança anti-RCE, sintaxe PHP, CSS responsivo (@media) e executa smoke render isolado do rascunho, retornando a URL de preview no Cockpit.';
    }

    public function getRequiredScope(): string
    {
        return 'themes:read';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'required'   => ['slug'],
            'properties' => [
                'slug' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 48],
            ],
        ];
    }

    public function execute(array $arguments, McpAuthContext $context): array
    {
        return $this->validator->validate(strtolower(trim((string)($arguments['slug'] ?? ''))));
    }
}
