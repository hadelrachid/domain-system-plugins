<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Contracts;

/**
 * Contrato segregado (ISP) para gateways de pagamento que suportam
 * estorno financeiro programático via API (total ou parcial) e consulta de status do estorno.
 */
interface RefundablePaymentGatewayInterface extends PaymentGatewayInterface
{
    /**
     * Solicita um estorno total ($amount === null) ou parcial ($amount > 0) na API do gateway.
     *
     * @return array{
     *   success: bool,
     *   refund_id: string,
     *   status: string,
     *   amount: float,
     *   message: string,
     *   raw: array<string, mixed>
     * }
     */
    public function refundPayment(string $transactionId, ?float $amount = null, ?string $idempotencyKey = null): array;

    /**
     * Consulta o status atualizado de um estorno previamente solicitado (reconciliação de `pending`).
     *
     * @return array{
     *   refund_id: string,
     *   status: string,
     *   amount: float,
     *   raw: array<string, mixed>
     * }|null
     */
    public function checkRefundStatus(string $transactionId, string $refundId): ?array;
}
