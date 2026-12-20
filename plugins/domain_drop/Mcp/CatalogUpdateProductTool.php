<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Mcp;

use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Tool MCP editorial para atualizar título, subtítulo, descrição ou categoria de um produto
 * no catálogo DomainDrop (nunca altera preço, custo, estoque, SKU ou slug/URL).
 */
final class CatalogUpdateProductTool implements McpToolInterface
{
    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalogRepo
    ) {
    }

    public function getName(): string
    {
        return 'catalog_update_product';
    }

    public function getDescription(): string
    {
        return 'Atualiza campos editoriais (título, subtítulo, descrição ou categoria) de um produto do catálogo DomainDrop por id ou slug, preservando preço, estoque, SKU e URL.';
    }

    public function getRequiredScope(): string
    {
        return 'catalog:write';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'id'          => ['type' => 'integer', 'minimum' => 1],
                'slug'        => ['type' => 'string'],
                'title'       => ['type' => 'string', 'minLength' => 3, 'maxLength' => 255],
                'subtitle'    => ['type' => 'string', 'maxLength' => 255],
                'description' => ['type' => 'string', 'maxLength' => 20000],
                'category'    => ['type' => 'string', 'maxLength' => 120],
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

        if ($product === null) {
            return ['isError' => true, 'message' => 'Produto não encontrado no catálogo.'];
        }

        $newTitle = $product->title;
        $newDescription = $product->description;
        $newCategory = $product->category;
        $attributes = $product->attributes;
        $changedFields = [];

        if (array_key_exists('title', $arguments)) {
            $candidate = trim((string)$arguments['title']);
            if (mb_strlen($candidate, 'UTF-8') < 3) {
                return ['isError' => true, 'message' => 'O campo "title" deve ter pelo menos 3 caracteres.'];
            }
            $candidate = mb_substr($candidate, 0, 255, 'UTF-8');
            if ($candidate !== $product->title) {
                $newTitle = $candidate;
                if (!isset($attributes['manual_overrides']) || !is_array($attributes['manual_overrides'])) {
                    $attributes['manual_overrides'] = [];
                }
                $attributes['manual_overrides']['title'] = true;
                $changedFields[] = 'title';
            }
        }

        if (array_key_exists('subtitle', $arguments)) {
            $sub = mb_substr(trim((string)$arguments['subtitle']), 0, 255, 'UTF-8');
            if ($sub !== '') {
                $attributes['subtitle'] = $sub;
                $attributes['subtitulo'] = $sub;
            } else {
                unset($attributes['subtitle'], $attributes['subtitulo']);
            }
            $changedFields[] = 'subtitle';
        }

        if (array_key_exists('description', $arguments)) {
            $desc = mb_substr(trim((string)$arguments['description']), 0, 20000, 'UTF-8');
            if ($desc !== $product->description) {
                $newDescription = $desc;
                $changedFields[] = 'description';
            }
        }

        if (array_key_exists('category', $arguments)) {
            $cat = mb_substr(trim((string)$arguments['category']), 0, 120, 'UTF-8');
            if ($cat !== '' && $cat !== $product->category) {
                $newCategory = $cat;
                $changedFields[] = 'category';
            }
        }

        if ($changedFields === []) {
            return [
                'updated'        => false,
                'changed_fields' => [],
                'message'        => 'Nenhuma alteração editorial aplicada.',
                'product'        => CatalogProductPresenter::toPublicArray($product, false),
            ];
        }

        $updated = new DropshipProductDto(
            aliexpressId: $product->aliexpressId,
            title: $newTitle,
            slug: $product->slug,
            costPriceUsd: $product->costPriceUsd,
            salePriceBrl: $product->salePriceBrl,
            mainImageUrl: $product->mainImageUrl,
            images: $product->images,
            category: $newCategory,
            description: $newDescription,
            rating: $product->rating,
            ordersCount: $product->ordersCount,
            attributes: $attributes,
            status: $product->status,
            id: $product->id,
            updatedAt: $product->updatedAt,
            createdAt: $product->createdAt
        );

        $this->catalogRepo->save($updated);

        return [
            'updated'        => true,
            'changed_fields' => $changedFields,
            'product'        => CatalogProductPresenter::toPublicArray($updated, false),
        ];
    }
}
