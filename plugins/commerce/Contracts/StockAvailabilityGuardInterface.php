<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Contracts;

/**
 * Contrato desacoplado (DIP / OCP) para validação de estoque em tempo real
 * antes da cobrança no checkout, com suporte a recomendação de produtos semelhantes.
 */
interface StockAvailabilityGuardInterface
{
    /**
     * Indica se este guarda é responsável pelo tipo de item (ex.: 'dropship_product').
     */
    public function supports(string $itemType): bool;

    /**
     * Verifica a disponibilidade em tempo real no fornecedor/origem.
     *
     * @return array{
     *   available: bool,
     *   available_stock: ?int,
     *   message: string,
     *   similar_products: array<int, array{
     *     id: int,
     *     title: string,
     *     slug: string,
     *     price: float,
     *     image: string,
     *     url: string
     *   }>
     * }
     */
    public function checkAvailability(int $itemId, ?string $sku, int $quantity): array;
}
