<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Contracts;

/**
 * Contrato do Container (Esteira) de Rastreios de Pedidos Aceitos (DIP / SOLID).
 *
 * Cada item/vendedor de um pedido aprovado entra na esteira de rastreio assim que
 * é aceito ou despachado na API do fornecedor (AliExpress ou futuros parceiros).
 */
interface TrackingContainerInterface
{
    /**
     * Adiciona ou atualiza um pedido aceito na esteira de rastreio.
     *
     * @param array<string, mixed> $orderData
     * @return array<string, mixed>
     */
    public function enqueueShipment(array $orderData): array;

    /**
     * Vincula o código de rastreio retornado pelo vendedor/API ao item na esteira.
     *
     * @return array<string, mixed>
     */
    public function attachTrackingCode(
        string $orderRef,
        string $trackingCode,
        string $carrier = '',
        ?string $providerOrderId = null
    ): array;

    /**
     * Sincroniza um envio específico consultando o `TrackingProviderInterface` injetado.
     *
     * @return array<string, mixed>
     */
    public function syncShipment(string $orderRef): array;

    /**
     * Sincroniza em lote a esteira de rastreios ativos (não entregues/cancelados).
     *
     * @return array{checked: int, updated: int, errors: int}
     */
    public function syncPendingShipments(int $limit = 50): array;

    /**
     * Retorna a lista completa de rastreios de um pedido (suportando múltiplos vendedores `-L#`).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTrackingListForOrder(string $parentOrderRef): array;

    /**
     * Retorna a lista de rastreios de um cliente para exibição em Minha Conta / Meus Pedidos.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTrackingListForCustomer(string $customerEmail, int $limit = 50): array;
}
