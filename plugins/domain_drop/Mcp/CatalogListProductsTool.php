<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Mcp;

use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Tool MCP para listar produtos públicos do catálogo do DomainDrop (sem custo ou margem interna).
 */
final class CatalogListProductsTool implements McpToolInterface
{
    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalogRepo
    ) {
    }

    public function getName(): string
    {
        return 'catalog_list_products';
    }

    public function getDescription(): string
    {
        return 'Lista produtos do catálogo DomainDrop com filtros opcionais por status, categoria ou busca (apenas dados públicos).';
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
                'status'   => ['type' => 'string', 'enum' => ['published', 'draft']],
                'category' => ['type' => 'string'],
                'search'   => ['type' => 'string'],
                'limit'    => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'offset'   => ['type' => 'integer', 'minimum' => 0],
            ],
        ];
    }

    public function execute(array $arguments, McpAuthContext $context): array
    {
        $criteria = [];
        $status = trim((string)($arguments['status'] ?? ''));
        if (in_array($status, ['published', 'draft'], true)) {
            $criteria['status'] = $status;
        }
        $category = trim((string)($arguments['category'] ?? ''));
        if ($category !== '') {
            $criteria['category'] = $category;
        }
        $search = trim((string)($arguments['search'] ?? ''));
        if ($search !== '') {
            $criteria['search'] = $search;
        }

        $limit = max(1, min(100, (int)($arguments['limit'] ?? 20)));
        $offset = max(0, (int)($arguments['offset'] ?? 0));

        $products = $this->catalogRepo->list($criteria, $limit, $offset);
        $items = [];
        foreach ($products as $prod) {
            $items[] = CatalogProductPresenter::toPublicArray($prod, false);
        }

        return [
            'count'    => count($items),
            'limit'    => $limit,
            'offset'   => $offset,
            'products' => $items,
        ];
    }
}
