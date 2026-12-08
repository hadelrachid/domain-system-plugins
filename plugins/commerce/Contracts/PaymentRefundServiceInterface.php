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
     * de um pedido pago ou de uma linha específica de carrinho (`ORD_...-L1`).
     *
     * Estados possíveis de `status`: `requested` | `pending` | `approved` | `rejected` | `failed`.
     *
     * @return array{
     *   success: bool,
     *   order_ref: string,
     *   line_ref: ?string,
     *   gateway: string,
     *   refund_id: string,
     *   ledger_id: int,
     *   status: string,
     *   amount: float,
     *   is_partial: bool,
     *   duplicate: bool,
     *   message: string
     * }
     */
    public function refundOrder(
        string $orderRef,
        ?float $amount = null,
        string $reason = '',
        ?string $idempotencyKey = null
    ): array;

    /**
     * Reconcilia estornos em estado `pending` consultando o gateway oficial.
     *
     * @return array{checked: int, approved: int, rejected: int, still_pending: int}
     */
    public function reconcilePendingRefunds(int $limit = 20): array;
}
