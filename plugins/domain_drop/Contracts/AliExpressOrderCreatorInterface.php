<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Contracts;

/**
 * Contrato segregado (ISP / SOLID) para criação oficial de pedidos Dropshipping
 * no AliExpress (`aliexpress.ds.order.create`).
 */
interface AliExpressOrderCreatorInterface
{
    /**
     * Cria um pedido oficial no AliExpress com suporte opcional a Auto Pay (`try_to_pay`).
     *
     * @param array<string, mixed> $logisticsAddress
     * @param array<int, array<string, mixed>> $productItems
     * @param bool $tryToPay
     * @param string $payCurrency
     * @return array<string, mixed>
     */
    public function createDropshipOrder(
        array $logisticsAddress,
        array $productItems,
        bool $tryToPay = true,
        string $payCurrency = 'BRL'
    ): array;
}
