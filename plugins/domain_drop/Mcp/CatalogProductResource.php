<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Mcp;

use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpResourceInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Resource template MCP para leitura de ficha pública de produto (`domainsystem://catalog/product/{slug}`).
 */
final class CatalogProductResource implements McpResourceInterface
{
    public const URI_PREFIX = 'domainsystem://catalog/product/';
    public const URI_TEMPLATE = 'domainsystem://catalog/product/{slug}';

    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalogRepo
    ) {
    }

    public function getUri(): string
    {
        return self::URI_TEMPLATE;
    }

    public function getName(): string
    {
        return 'DomainDrop Public Product Card';
    }

    public function getDescription(): string
    {
        return 'Retorna ficha pública completa (preço, fotos, prazo e estoque) de um produto do catálogo pelo slug, sem custos internos.';
    }

    public function getMimeType(): string
    {
        return 'application/json';
    }

    public function getRequiredScope(): string
    {
        return 'catalog:read';
    }

    public function matchesUri(string $uri): bool
    {
        return str_starts_with(trim($uri), self::URI_PREFIX)
            && strlen(trim($uri)) > strlen(self::URI_PREFIX);
    }

    public function read(string $uri, McpAuthContext $context): string
    {
        $slug = trim(urldecode(substr(trim($uri), strlen(self::URI_PREFIX))));
        $product = $slug !== '' ? $this->catalogRepo->findBySlug($slug) : null;

        if ($product === null || strtolower(trim((string)($product->status ?? ''))) !== 'published') {
            return (string)json_encode(['found' => false, 'slug' => $slug], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }

        return (string)json_encode([
            'found'   => true,
            'product' => CatalogProductPresenter::toPublicArray($product, true),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
