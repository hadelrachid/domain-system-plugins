<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Contracts;

/**
 * Contrato desacoplado (DIP) para consultar preço e disponibilidade reais de um produto
 * no catálogo da loja (ex.: DomainDrop) sem acoplamento direto entre plugins.
 */
interface BlogProductCatalogProviderInterface
{
    /**
     * Resolve dados ao vivo de oferta a partir de um identificador estável (SKU/slug/URL).
     *
     * Retorno esperado quando encontrado:
     * [
     *   'available'     => bool,
     *   'title'         => string,
     *   'product_url'   => string,
     *   'image_url'     => string,
     *   'price_brl'     => float,
     *   'was_price_brl' => float,
     * ]
     *
     * @return ?array<string, mixed> Null se o catálogo não possuir este item ou não estiver ativo.
     */
    public function resolveOffer(string $productRef): ?array;
}
