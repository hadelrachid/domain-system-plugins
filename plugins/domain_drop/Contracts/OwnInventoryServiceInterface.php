<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Contracts;

use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use DomainSystem\Plugins\domain_drop\DTO\OwnProductInputDto;
use DomainSystem\Plugins\domain_drop\DTO\StockAdjustmentResultDto;

/**
 * Contrato de gestão de produtos físicos em Estoque Próprio (OWN_*) no DomainDrop (DIP / SRP).
 */
interface OwnInventoryServiceInterface
{
    /**
     * Cria um novo produto físico com origem nacional (`OWN_*`) e persiste no catálogo.
     */
    public function createOwnProduct(OwnProductInputDto $input): DropshipProductDto;

    /**
     * Atualiza dados e estoque de um produto próprio existente (`OWN_*`).
     */
    public function updateOwnProduct(int $id, OwnProductInputDto $input): DropshipProductDto;

    /**
     * Dá baixa atômica e idempotente no estoque local após confirmação de pagamento (`payment.approved`).
     * Quando o estoque atinge zero, pausa o produto automaticamente para `draft`.
     */
    public function decrementStockOnPayment(
        int $productId,
        int $qty,
        ?string $variantSku = null,
        ?string $orderRef = null
    ): StockAdjustmentResultDto;
}
