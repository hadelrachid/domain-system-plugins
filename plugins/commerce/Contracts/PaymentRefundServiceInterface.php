<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Contracts;

/**
 * Contrato desacoplado de estorno / reembolso financeiro via gateway de pagamento (DIP / SOLID).
 */
interface PaymentRefundServiceInterface
{
    /**
     * Executa o estorno total (quando $amount === null) ou parcial (quando $amount > 0)
     * de um pedido pago diretamente na API oficial do gateway (ex.: Mercado Pago Refunds API).
     *
     * @return array{
     *   success: bool,
     *   order_ref: string,
     *   gateway: string,
     *   refund_id: string,
     *   status: string,
     *   amount: float,
     *   is_partial: bool,
     *   message: string
     * }
     */
    public function refundOrder(string $orderRef, ?float $amount = null, string $reason = ''): array;
}
