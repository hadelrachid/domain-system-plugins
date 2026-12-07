<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Services;

use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Plugins\commerce\Contracts\OrderRepositoryInterface;
use Throwable;

/**
 * Reconciliador de pedidos pagos cujo fulfillment (`payment.approved`) falhou temporariamente (SRP / DIP).
 *
 * Protegido por reserva atômica (lease `fulfillment_locked_until`), carência de 2 minutos para
 * pedidos recém-pagos (`pending`), backoff progressivo (1, 5, 15, 60 min) e alerta de dead-letter
 * ao atingir `$maxAttempts`. Pode ser acionado pelo painel administrativo ou via cron (`bin/reconcile_fulfillment.php`).
 */
final class FulfillmentReconciler
{
    /** @var array<int, int> Intervalos de backoff em segundos: 1 min, 5 min, 15 min, 60 min */
    private const BACKOFF_SCHEDULE_SECONDS = [60, 300, 900, 3600];

    /** @var callable|null */
    private $deadLetterAlert;

    public function __construct(
        private readonly OrderRepositoryInterface $orderRepo,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly int $leaseSeconds = 120,
        ?callable $deadLetterAlert = null
    ) {
        $this->deadLetterAlert = $deadLetterAlert;
    }

    /**
     * Reprocessa pedidos pagos com `fulfillment_status` em `pending` ou `failed`.
     *
     * @return array{processed: int, fixed: int, failed: int}
     */
    public function run(
        int $limit = 50,
        int $maxAttempts = 10,
        int $minPendingAgeSeconds = 120,
        bool $respectBackoff = false
    ): array {
        $orders = $this->orderRepo->findPaidWithPendingOrFailedFulfillment(
            $limit,
            $maxAttempts,
            $minPendingAgeSeconds,
            $respectBackoff
        );
        $processed = 0;
        $fixed = 0;
        $failed = 0;

        foreach ($orders as $order) {
            $orderId = (int)($order['id'] ?? 0);
            $orderRef = (string)($order['order_ref'] ?? '');
            if ($orderId <= 0) {
                continue;
            }

            // Reserva atômica (lease): se outro worker/aprovação já reservou este pedido, pula.
            if (!$this->orderRepo->claimFulfillment($orderId, $this->leaseSeconds)) {
                continue;
            }

            $processed++;
            try {
                $orderItems = $this->orderRepo->findOrderItems($orderId);
                $overrides = $orderItems !== [] ? ['items' => $orderItems] : [];
                $payload = OrderApprovalPayloadBuilder::fromOrder($order, $overrides);
                $this->dispatcher->dispatch('payment.approved', $payload);
                $this->orderRepo->setFulfillmentStatus($orderId, 'done', null);
                $fixed++;
            } catch (Throwable $e) {
                $errMsg = mb_substr($e->getMessage(), 0, 500);
                $newAttempts = (int)($order['fulfillment_attempts'] ?? 0) + 1;
                $backoffSeconds = self::computeBackoffSeconds($newAttempts);

                $this->orderRepo->incrementFulfillmentAttempt(
                    $orderId,
                    $errMsg,
                    $maxAttempts,
                    $backoffSeconds
                );

                if ($newAttempts >= $maxAttempts) {
                    error_log(sprintf(
                        '[Commerce][Reconciler][DEAD_LETTER] Pedido order_ref=%s atingiu %d/%d tentativas e foi movido para dead: %s',
                        $orderRef,
                        $newAttempts,
                        $maxAttempts,
                        $errMsg
                    ));
                    if ($this->deadLetterAlert !== null) {
                        try {
                            ($this->deadLetterAlert)($order, $errMsg, $newAttempts);
                        } catch (Throwable $alertEx) {
                            error_log('[Commerce][Reconciler] Falha ao emitir alerta de dead-letter: ' . $alertEx->getMessage());
                        }
                    }
                } else {
                    error_log(sprintf(
                        '[Commerce][Reconciler] Retry #%d falhou para order_ref=%s (próxima em %ds): %s',
                        $newAttempts,
                        $orderRef,
                        $backoffSeconds,
                        $errMsg
                    ));
                }
                $failed++;
            }
        }

        return [
            'processed' => $processed,
            'fixed'     => $fixed,
            'failed'    => $failed,
        ];
    }

    public static function computeBackoffSeconds(int $attemptNumber): int
    {
        $idx = max(0, $attemptNumber - 1);
        $maxIdx = count(self::BACKOFF_SCHEDULE_SECONDS) - 1;
        return self::BACKOFF_SCHEDULE_SECONDS[min($idx, $maxIdx)];
    }
}
