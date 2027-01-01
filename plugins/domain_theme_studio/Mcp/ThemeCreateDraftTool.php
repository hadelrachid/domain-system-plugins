<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_theme_studio\Mcp;

use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;
use DomainSystem\Plugins\domain_theme_studio\Contracts\ThemeDraftWorkspaceInterface;

final class ThemeCreateDraftTool implements McpToolInterface
{
    public function __construct(
        private readonly ThemeDraftWorkspaceInterface $workspace
    ) {
    }

    public function getName(): string
    {
        return 'theme_create_draft';
    }

    public function getDescription(): string
    {
        return 'Cria um novo diretório de tema em rascunho (INATIVO) com manifesto theme.json e subpastas padrão. Nunca altera o tema ativo em produção.';
    }

    public function getRequiredScope(): string
    {
        return 'themes:write';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'required'   => ['slug', 'title'],
            'properties' => [
                'slug'                      => ['type' => 'string', 'minLength' => 3, 'maxLength' => 48],
                'title'                     => ['type' => 'string', 'minLength' => 2, 'maxLength' => 120],
                'description'               => ['type' => 'string', 'maxLength' => 400],
                'author'                    => ['type' => 'string', 'maxLength' => 80],
                'niche'                     => ['type' => 'string', 'maxLength' => 40],
                'supports_store_customizer' => ['type' => 'boolean'],
            ],
        ];
    }

    public function execute(array $arguments, McpAuthContext $context): array
    {
        $slug = strtolower(trim((string)($arguments['slug'] ?? '')));
        $arguments['actor_hash'] = $context->tokenId;
        return $this->workspace->createDraft($slug, $arguments);
    }
}
