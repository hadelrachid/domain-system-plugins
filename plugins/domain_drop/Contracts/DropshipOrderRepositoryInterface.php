<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Contracts;

/**
 * Contrato de Persistência de Pedidos de Dropshipping (DIP / SOLID).
 */
interface DropshipOrderRepositoryInterface
{
    /**
     * Cria um novo registro de pedido de dropshipping.
     *
     * @param array<string, mixed> $data
     * @return int ID da ordem criada
     */
    public function create(array $data): int;

    /**
     * Localiza uma ordem pela referência oficial (order_ref).
     *
     * @param string $orderRef
     * @return array<string, mixed>|null
     */
    public function findByOrderRef(string $orderRef): ?array;

    /**
     * Localiza todas as ordens associadas a uma referência-mãe (match exato `ORD_X` e linhas filhas `ORD_X-L%`).
     *
     * @param string $parentOrderRef
     * @return array<int, array<string, mixed>>
     */
    public function findByParentOrderRef(string $parentOrderRef): array;

    /**
     * Lista pedidos pertencentes a um e-mail de cliente.
     *
     * @param string $email
     * @param int $limit
     * @return array<int, array<string, mixed>>
     */
    public function findByCustomerEmail(string $email, int $limit = 50): array;

    /**
     * Atualiza o status e/ou código de rastreamento do AliExpress.
     *
     * @param string $orderRef
     * @param string $status
     * @param string|null $aliExpressOrderId
     * @param string|null $trackingCode
     * @return bool
     */
    public function updateFulfillment(string $orderRef, string $status, ?string $aliExpressOrderId = null, ?string $trackingCode = null): bool;

    /**
     * Reserva atomicamente um pedido pago para despacho ao AliExpress (`paid` -> `dispatching`).
     * Retorna true apenas para o único chamador que conquistou a trava (impede pedido duplicado com Auto Pay).
     */
    public function claimForDispatch(string $orderRef): bool;

    /**
     * Libera a reserva de despacho (`dispatching` -> `paid` em recusa explícita, ou `dispatch_unknown` em falha de rede).
     */
    public function releaseDispatchClaim(string $orderRef, string $newStatus = 'paid'): bool;

    /**
     * Finaliza o despacho gravando o `aliexpress_order_id` de forma condicional (`dispatching`/`paid` -> `paid`).
     */
    public function markDispatched(string $orderRef, string $aliExpressOrderId, ?string $trackingCode = null): bool;

    /**
     * Atualiza origem do fornecedor e janela SLA esperada do pedido.
     */
    public function updateSellerAndSla(
        string $orderRef,
        string $sellerOrigin,
        int $expectedDays,
        ?string $sellerName = null,
        ?string $sellerEmail = null
    ): bool;

    /**
     * Registra resultado da checagem logística oficial do SDK AliExpress.
     */
    public function updateSdkTracking(
        string $orderRef,
        ?string $sdkDeliveredAt,
        ?string $summaryJson,
        ?string $newStatus = null
    ): bool;

    /**
     * Lista pedidos de dropshipping com paginação e filtros.
     *
     * @param array<string, mixed> $filters
     * @param int $limit
     * @param int $offset
     * @return array<int, array<string, mixed>>
     */
    public function list(array $filters = [], int $limit = 50, int $offset = 0): array;
}
