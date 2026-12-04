<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Services;

use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Plugins\commerce\Contracts\OrderRepositoryInterface;
use Throwable;

/**
 * Reconciliador de pedidos pagos cujo fulfillment (`payment.approved`) falhou temporariamente (SRP / DIP).
 *
 * Pode ser acionado pelo painel administrativo (`POST /admin/commerce/reconcile-fulfillment`)
 * ou via cron/CLI sem risco de duplicação (listeners são idempotentes por `order_ref`).
 */
final class FulfillmentReconciler
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepo,
        private readonly ?EventDispatcherInterface $dispatcher = null
    ) {
    }

    /**
     * Reprocessa pedidos pagos com `fulfillment_status` em `pending` ou `failed`.
     *
     * @return array{processed: int, fixed: int, failed: int}
     */
    public function run(int $limit = 50, int $maxAttempts = 10): array
    {
        if ($this->dispatcher === null) {
            return ['processed' => 0, 'fixed' => 0, 'failed' => 0];
        }

        $orders = $this->orderRepo->findPaidWithPendingOrFailedFulfillment($limit, $maxAttempts);
        $processed = 0;
        $fixed = 0;
        $failed = 0;

        foreach ($orders as $order) {
            $orderId = (int)($order['id'] ?? 0);
            $orderRef = (string)($order['order_ref'] ?? '');
            if ($orderId <= 0) {
                continue;
            }

            $processed++;
            try {
                $payload = OrderApprovalPayloadBuilder::fromOrder($order);
                $this->dispatcher->dispatch('payment.approved', $payload);
                $this->orderRepo->setFulfillmentStatus($orderId, 'done', null);
                $fixed++;
            } catch (Throwable $e) {
                $errMsg = mb_substr($e->getMessage(), 0, 500);
                $this->orderRepo->incrementFulfillmentAttempt($orderId, $errMsg);
                error_log(sprintf(
                    '[Commerce][Reconciler] Retry falhou para order_ref=%s: %s',
                    $orderRef,
                    $errMsg
                ));
                $failed++;
            }
        }

        return [
            'processed' => $processed,
            'fixed'     => $fixed,
            'failed'    => $failed,
        ];
    }
}
