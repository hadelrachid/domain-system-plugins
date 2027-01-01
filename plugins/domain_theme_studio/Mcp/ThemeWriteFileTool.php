<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_theme_studio\Mcp;

use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;
use DomainSystem\Plugins\domain_theme_studio\Contracts\ThemeDraftWorkspaceInterface;

final class ThemeWriteFileTool implements McpToolInterface
{
    public function __construct(
        private readonly ThemeDraftWorkspaceInterface $workspace
    ) {
    }

    public function getName(): string
    {
        return 'theme_write_file';
    }

    public function getDescription(): string
    {
        return 'Grava ou atualiza um arquivo específico (.php, .css, .js, .json, .svg) dentro de um tema em rascunho, aplicando realpath Jail e PHP Token Guard anti-RCE.';
    }

    public function getRequiredScope(): string
    {
        return 'themes:write';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'required'   => ['slug', 'path', 'content'],
            'properties' => [
                'slug'    => ['type' => 'string', 'minLength' => 3, 'maxLength' => 48],
                'path'    => ['type' => 'string', 'description' => 'Caminho relativo dentro do tema (ex: assets/css/theme.css ou partials/header.php).'],
                'content' => ['type' => 'string', 'description' => 'Conteúdo completo do arquivo.'],
            ],
        ];
    }

    public function execute(array $arguments, McpAuthContext $context): array
    {
        return $this->workspace->writeFile(
            slug: strtolower(trim((string)($arguments['slug'] ?? ''))),
            relativePath: (string)($arguments['path'] ?? ''),
            content: (string)($arguments['content'] ?? ''),
            actorHash: $context->tokenId
        );
    }
}
