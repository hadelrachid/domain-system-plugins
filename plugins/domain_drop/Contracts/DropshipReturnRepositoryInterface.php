<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Contracts;

/**
 * Contrato de Logística Reversa / RMA (`domain_drop_returns`) — DIP / SRP.
 * Separa o rastreamento da devolução física do produto da logística de entrega original.
 */
interface DropshipReturnRepositoryInterface
{
    public const STATUS_REQUESTED          = 'requested';
    public const STATUS_AUTHORIZED         = 'authorized';
    public const STATUS_IN_TRANSIT         = 'in_transit';
    public const STATUS_RECEIVED           = 'received';
    public const STATUS_INSPECTED_APPROVED = 'inspected_approved';
    public const STATUS_INSPECTED_REJECTED = 'inspected_rejected';
    public const STATUS_CANCELLED          = 'cancelled';

    /**
     * Cria ou atualiza um registro de RMA vinculado a uma disputa.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function upsertForDispute(int $disputeId, string $orderRef, array $data): array;

    /**
     * @return array<string, mixed>|null
     */
    public function findByDisputeId(int $disputeId): ?array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findByOrderRef(string $orderRef): array;

    /**
     * @param array<int, int> $disputeIds
     * @return array<int, array<string, mixed>> Mapa dispute_id => RMA
     */
    public function mapByDisputeIds(array $disputeIds): array;

    public function attachCustomerReturnTracking(int $rmaId, string $trackingCode, ?string $carrier = null): bool;
}
