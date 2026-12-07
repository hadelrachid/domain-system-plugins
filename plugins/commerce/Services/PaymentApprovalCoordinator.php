<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Services;

use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Plugins\commerce\Contracts\OrderRepositoryInterface;
use Throwable;

/**
 * Coordenador único de aprovação financeira + entrega ao fulfillment (SRP / DIP).
 *
 * Separa explicitamente os dois fatos distintos:
 * 1) Liquidação financeira (`status = 'paid'`, atômica e irreversível).
 * 2) Entrega operacional (`fulfillment_status = 'done' | 'failed'`), recuperável via FulfillmentReconciler.
 */
final class PaymentApprovalCoordinator
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepo,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly int $leaseSeconds = 120
    ) {
    }

    /**
     * Aprova financeiramente um pedido e tenta entregar o evento `payment.approved`.
     *
     * @param array<string, mixed> $order Registro do pedido (exigindo ao menos `id` e `order_ref`).
     * @param string|null $transactionId ID da transação no gateway.
     * @param array<string, mixed> $extraPayload Campos extras para complementar o OrderApprovalPayloadBuilder.
     * @return array{outcome: 'approved'|'already_paid'|'fulfillment_pending', error: ?string}
     */
    public function approve(array $order, ?string $transactionId = null, array $extraPayload = []): array
    {
        $orderId = (int)($order['id'] ?? 0);
        $orderRef = (string)($order['order_ref'] ?? ($extraPayload['order_ref'] ?? ''));

        if ($orderId <= 0) {
            return ['outcome' => 'already_paid', 'error' => 'ID do pedido inválido.'];
        }

        // 1) Fato financeiro: transição atômica pending -> paid
        $transitioned = $this->orderRepo->markPaidIfPending($orderId, $transactionId);

        if (!$transitioned) {
            // Se não transicionou pending -> paid, verifica o status real no banco.
            // Pedidos cancelled ou refunded NUNCA podem disparar payment.approved!
            $fresh = $this->orderRepo->findById($orderId);
            if (!is_array($fresh)) {
                return ['outcome' => 'already_paid', 'error' => null];
            }
            if (strtolower(trim((string)($fresh['status'] ?? ''))) !== 'paid') {
                return ['outcome' => 'already_paid', 'error' => null];
            }
            $freshFulfillment = strtolower(trim((string)($fresh['fulfillment_status'] ?? 'pending')));
            if ($freshFulfillment === 'done' || $freshFulfillment === 'dead') {
                return ['outcome' => 'already_paid', 'error' => null];
            }
            $order = array_merge($order, $fresh);
        }

        // 2) Reserva atômica (lease): garante que aprovação e reconciliador nunca despachem o mesmo pedido juntos.
        if (!$this->orderRepo->claimFulfillment($orderId, $this->leaseSeconds)) {
            return ['outcome' => 'already_paid', 'error' => null];
        }

        // 3) Fato operacional: entrega ao fulfillment (DomainDrop / Academy / Alertas).
        try {
            if (!isset($extraPayload['items']) && !isset($order['items'])) {
                $orderItems = $this->orderRepo->findOrderItems($orderId);
                if ($orderItems !== []) {
                    $extraPayload['items'] = $orderItems;
                }
            }
            $payload = OrderApprovalPayloadBuilder::fromOrder($order, $extraPayload);
            $this->dispatcher->dispatch('payment.approved', $payload);
            $this->orderRepo->setFulfillmentStatus($orderId, 'done', null);

            return ['outcome' => 'approved', 'error' => null];
        } catch (Throwable $e) {
            $errMsg = mb_substr($e->getMessage(), 0, 500);
            $this->orderRepo->incrementFulfillmentAttempt($orderId, $errMsg);
            error_log(sprintf(
                '[Commerce][FulfillmentPending] Pagamento aprovado (order_ref=%s), mas fulfillment falhou e foi enfileirado para reconciliação: %s',
                $orderRef,
                $errMsg
            ));

            return ['outcome' => 'fulfillment_pending', 'error' => $errMsg];
        }
    }
}
