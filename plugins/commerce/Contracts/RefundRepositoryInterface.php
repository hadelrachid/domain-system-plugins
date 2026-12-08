<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Contracts;

/**
 * Contrato do Livro-Razão de Reembolsos (`commerce_refunds`) — DIP / SRP.
 * Garante saldo disponível auditável, proteção contra concorrência e idempotência.
 */
interface RefundRepositoryInterface
{
    public const STATUS_REQUESTED = 'requested';
    public const STATUS_PENDING   = 'pending';
    public const STATUS_APPROVED  = 'approved';
    public const STATUS_REJECTED  = 'rejected';
    public const STATUS_FAILED    = 'failed';

    public function ensureTable(): void;

    /**
     * @return array<string, mixed>|null
     */
    public function findByIdempotencyKey(string $idempotencyKey): ?array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findByOrderId(int $orderId): array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findPending(int $limit = 20): array;

    /**
     * Soma todos os reembolsos em aberto ou confirmados (`requested`, `pending`, `approved`) do pedido.
     */
    public function sumCommittedByOrder(int $orderId): float;

    /**
     * Soma apenas os reembolsos efetivamente confirmados (`approved`) do pedido.
     */
    public function sumApprovedByOrder(int $orderId): float;

    /**
     * Soma todos os reembolsos em aberto ou confirmados (`requested`, `pending`, `approved`) de uma linha específica.
     */
    public function sumCommittedByLine(int $orderId, string $lineRef): float;

    /**
     * Reserva atomicamente um valor de reembolso sob transação, impedindo:
     * - duplicidade por `idempotency_key`;
     * - soma de reembolsos acima do limite do pedido (`$orderLimit`);
     * - soma de reembolsos acima do limite da linha (`$lineLimit`, quando `$lineRef !== null`).
     *
     * @param array<string, mixed> $data
     * @return array{
     *   reserved: bool,
     *   duplicate: bool,
     *   refund_row: ?array<string, mixed>,
     *   refund_id: int,
     *   available_order_balance: float,
     *   available_line_balance: ?float,
     *   error: ?string
     * }
     */
    public function reserveRefund(array $data, float $orderLimit, ?float $lineLimit = null): array;

    public function updateStatus(
        int $id,
        string $status,
        ?string $gatewayRefundId = null,
        ?float $confirmedAmount = null,
        ?string $rawResponse = null
    ): bool;
}
