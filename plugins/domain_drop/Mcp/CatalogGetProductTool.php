<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Mcp;

use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Tool MCP para obter a ficha pública completa de um produto pelo slug ou id.
 */
final class CatalogGetProductTool implements McpToolInterface
{
    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalogRepo
    ) {
    }

    public function getName(): string
    {
        return 'catalog_get_product';
    }

    public function getDescription(): string
    {
        return 'Retorna ficha pública completa de um produto do catálogo DomainDrop pelo slug ou id (sem custos internos).';
    }

    public function getRequiredScope(): string
    {
        return 'catalog:read';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'id'   => ['type' => 'integer', 'minimum' => 1],
                'slug' => ['type' => 'string'],
            ],
        ];
    }

    public function execute(array $arguments, McpAuthContext $context): array
    {
        $id = isset($arguments['id']) && is_numeric($arguments['id']) ? (int)$arguments['id'] : 0;
        $slug = trim((string)($arguments['slug'] ?? ''));

        $product = null;
        if ($id > 0) {
            $product = $this->catalogRepo->findById($id);
        } elseif ($slug !== '') {
            $product = $this->catalogRepo->findBySlug($slug);
        } else {
            return ['isError' => true, 'message' => 'Informe "id" ou "slug" do produto.'];
        }

        if ($product === null || strtolower(trim((string)($product->status ?? ''))) !== 'published') {
            return ['isError' => true, 'message' => 'Produto publicado não encontrado no catálogo.'];
        }

        return [
            'found'   => true,
            'product' => CatalogProductPresenter::toPublicArray($product, true),
        ];
    }
}
