<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Contracts;

/**
 * Contrato de Repositório de Pedidos Financeiros (DIP / SOLID).
 */
interface OrderRepositoryInterface
{
    /**
     * Cria a tabela de pedidos de forma segura e idempotente.
     */
    public function ensureTable(): void;

    /**
     * Cria um novo pedido no banco de dados e retorna o ID inserido.
     * Se `$data['items']` for fornecido, persiste também as linhas em `commerce_order_items`.
     *
     * @param array<string, mixed> $data
     */
    public function createOrder(array $data): int;

    /**
     * Persiste as linhas (snapshot imutável) de um pedido multi-item em `commerce_order_items`.
     *
     * @param array<int, array<string, mixed>> $items
     */
    public function saveOrderItems(int $orderId, array $items): void;

    /**
     * Retorna as linhas de um pedido ordenadas por `line_no ASC` (vazio para pedidos legados de item único).
     *
     * @return array<int, array<string, mixed>>
     */
    public function findOrderItems(int $orderId): array;

    /**
     * Busca um pedido pelo ID numérico.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $orderId): ?array;

    /**
     * Busca um pedido pelo código de referência único (ex: 'ORD_2026_ABCD12').
     *
     * @return array<string, mixed>|null
     */
    public function findByOrderRef(string $orderRef): ?array;

    /**
     * Atualiza o status do pedido (ex: 'paid', 'cancelled', 'refunded').
     */
    public function updateStatus(int $orderId, string $status, ?string $transactionId = null): bool;

    /**
     * Mescla chaves adicionais no campo `metadata_json` do pedido (ex.: `pending_payment` com QR Code PIX/Boleto).
     *
     * @param array<string, mixed> $metadataPatch
     */
    public function updateMetadata(int $orderId, array $metadataPatch): bool;

    /**
     * Transição atômica `pending -> paid` (impede corrida entre polling e webhook).
     */
    public function markPaidIfPending(int $orderId, ?string $transactionId = null): bool;

    /**
     * Atualiza o estado de entrega operacional (`pending`, `done`, `failed`, `dead`) sem alterar o status financeiro.
     */
    public function setFulfillmentStatus(int $orderId, string $status, ?string $error = null): bool;

    /**
     * Reserva atomicamente (lease) um pedido pago para entrega de fulfillment.
     * Retorna true apenas para o processo que obteve o lock; libera automaticamente após $leaseSeconds.
     */
    public function claimFulfillment(int $orderId, int $leaseSeconds = 120): bool;

    /**
     * Incrementa o contador de tentativas de fulfillment, libera o lease e grava erro/backoff.
     * Quando o total de tentativas atinge $maxAttempts, transiciona o pedido para `dead`.
     */
    public function incrementFulfillmentAttempt(
        int $orderId,
        ?string $error = null,
        int $maxAttempts = 10,
        int $backoffSeconds = 0
    ): bool;

    /**
     * Retorna pedidos já pagos (`status = 'paid'`) cujo fulfillment ainda está pendente ou falhou,
     * respeitando lease ativo, idade mínima para pedidos `pending` e agenda de backoff opcional.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findPaidWithPendingOrFailedFulfillment(
        int $limit = 50,
        int $maxAttempts = 10,
        int $minPendingAgeSeconds = 0,
        bool $respectBackoff = false
    ): array;

    /**
     * Retorna o histórico de pedidos de um usuário/aluno.
     *
     * @return array<array<string, mixed>>
     */
    public function getUserOrders(int $userId): array;

    /**
     * Retorna a lista geral de pedidos para administração com filtro opcional por período (YYYY-MM).
     *
     * @return array<array<string, mixed>>
     */
    public function getAllOrders(int $limit = 100, int $offset = 0, ?string $period = null): array;

    /**
     * Retorna métricas financeiras consolidadas (faturamento total, pedidos pagos, etc.) com filtro opcional de período.
     *
     * @return array<string, mixed>
     */
    public function getMetrics(?string $period = null): array;

    /**
     * Retorna os períodos mensais (YYYY-MM) disponíveis com histórico de pedidos.
     *
     * @return array<string>
     */
    public function getAvailablePeriods(): array;

    /**
     * Retorna a linha do tempo de faturamento (dias do mês ou meses do ano) para plotagem de gráficos.
     *
     * @return array<string, mixed> ['labels' => [...], 'totals' => [...], 'counts' => [...], 'mode' => 'days'|'months']
     */
    public function getSalesTimeline(?string $period = null): array;

    /**
     * Retorna a distribuição de faturamento por método de pagamento (Pix, Cartão, Boleto, etc.).
     *
     * @return array<string, array<string, mixed>>
     */
    public function getPaymentMethodBreakdown(?string $period = null): array;

    /**
     * Retorna os pedidos filtrados para exportação contábil / balanço anual (CSV / Excel).
     *
     * @return array<array<string, mixed>>
     */
    public function getOrdersForExport(?string $period = null, ?string $year = null): array;
}
