<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Contracts;

/**
 * Contrato de persistência da Esteira (Lista) de Rastreios (`domain_drop_shipments`).
 */
interface ShipmentRepositoryInterface
{
    public function ensureTable(): void;

    /**
     * Insere ou atualiza um envio na esteira de rastreios (chave única: `order_ref`).
     *
     * @param array<string, mixed> $data
     */
    public function upsertShipment(array $data): int;

    /**
     * @return array<string, mixed>|null
     */
    public function findByOrderRef(string $orderRef): ?array;

    /**
     * Retorna todos os rastreios vinculados a um pedido pai (incluindo splits `-L1`, `-L2`, ...).
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByParentOrderRef(string $parentOrderRef): array;

    /**
     * Retorna a esteira de rastreios de um cliente pelo e-mail.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByCustomerEmail(string $email, int $limit = 50): array;

    /**
     * Retorna envios ativos (não entregues/cancelados) prontos para sincronização na API.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findActiveForSync(int $limit = 50): array;

    /**
     * Atualiza status, transportadora, URL oficial e histórico de eventos de um envio.
     *
     * @param array<string, mixed> $state
     */
    public function updateTrackingState(string $orderRef, array $state): bool;
}
