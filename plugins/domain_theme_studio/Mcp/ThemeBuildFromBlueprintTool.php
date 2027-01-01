<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_theme_studio\Mcp;

use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;
use DomainSystem\Plugins\domain_theme_studio\Services\ThemeBlueprintCompilerService;

final class ThemeBuildFromBlueprintTool implements McpToolInterface
{
    public function __construct(
        private readonly ThemeBlueprintCompilerService $compiler
    ) {
    }

    public function getName(): string
    {
        return 'theme_build_from_blueprint';
    }

    public function getDescription(): string
    {
        return 'Compila um tema completo e responsivo (Mobile+Desktop) a partir de um Blueprint JSON LEGO (domain_theme.blueprint.v1), particionando automaticamente em Header, Footer, Layout, Home, CSS e JS em rascunho.';
    }

    public function getRequiredScope(): string
    {
        return 'themes:write';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'required'   => ['blueprint'],
            'properties' => [
                'blueprint' => [
                    'type'        => 'object',
                    'description' => 'Objeto domain_theme.blueprint.v1 contendo slug, title, niche, tokens, header, sections e footer.',
                ],
            ],
        ];
    }

    public function execute(array $arguments, McpAuthContext $context): array
    {
        $blueprint = $arguments['blueprint'] ?? null;
        if (is_string($blueprint)) {
            $decoded = json_decode($blueprint, true);
            $blueprint = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($blueprint)) {
            throw new \InvalidArgumentException('Parâmetro "blueprint" deve ser um objeto JSON válido.');
        }

        return $this->compiler->compile($blueprint, $context->tokenId);
    }
}
