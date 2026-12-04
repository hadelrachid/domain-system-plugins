<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Contracts;

/**
 * Contrato do serviço de despacho controlado de pedidos pagos ao AliExpress (DIP / SOLID).
 */
interface AliExpressOrderDispatchServiceInterface
{
    /**
     * Despacha um pedido local pago para o AliExpress com reserva atômica anti-duplicidade.
     *
     * @return array{
     *   success: bool,
     *   message: string,
     *   aliexpress_order_id?: string,
     *   order_list?: array<int, string>,
     *   error_code?: string
     * }
     */
    public function dispatchOrder(string $orderRef, bool $tryToPay = true, string $payCurrency = 'BRL'): array;
}
