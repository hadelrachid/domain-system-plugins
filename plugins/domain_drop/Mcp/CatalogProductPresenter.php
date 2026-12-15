<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Mcp;

use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;

/**
 * Converte DropshipProductDto em ficha pública segura para exposição via MCP.
 * NUNCA expõe costPriceUsd, markup interno, margens ou dados sensíveis de fornecedor.
 */
final class CatalogProductPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function toPublicArray(DropshipProductDto $product, bool $includeDescription = false): array
    {
        $attrs = $product->attributes;
        $oldPrice = isset($attrs['preco_original_brl']) && is_numeric($attrs['preco_original_brl'])
            ? (float)$attrs['preco_original_brl']
            : null;
        $delivery = trim((string)($attrs['delivery_estimate'] ?? ($attrs['prazo_entrega'] ?? '')));
        $stockTotal = isset($attrs['stock_quantity']) && is_numeric($attrs['stock_quantity'])
            ? (int)$attrs['stock_quantity']
            : null;

        $data = [
            'id'                => $product->id,
            'title'             => $product->title,
            'slug'              => $product->slug,
            'url'               => '/produto/' . $product->slug,
            'status'            => $product->status,
            'category'          => $product->category,
            'price_brl'         => $product->salePriceBrl,
            'old_price_brl'     => $oldPrice,
            'main_image_url'    => $product->mainImageUrl,
            'images'            => array_values($product->images),
            'rating'            => $product->rating,
            'stock_quantity'    => $stockTotal,
            'delivery_estimate' => $delivery !== '' ? $delivery : null,
            'updated_at'        => $product->updatedAt,
        ];

        if ($includeDescription) {
            $data['description'] = $product->description;
        }

        return $data;
    }
}
