<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Services;

use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Plugins\commerce\Contracts\OrderRepositoryInterface;
use DomainSystem\Plugins\commerce\Contracts\PaymentGatewayRegistryInterface;
use DomainSystem\Plugins\commerce\Contracts\PaymentRefundServiceInterface;
use Throwable;

/**
 * Orquestrador oficial de estornos (totais e parciais) via gateway (SRP / DIP).
 */
final class PaymentRefundService implements PaymentRefundServiceInterface
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepo,
        private readonly PaymentGatewayRegistryInterface $gatewayRegistry,
        private readonly ?EventDispatcherInterface $dispatcher = null
    ) {
    }

    public function refundOrder(string $orderRef, ?float $amount = null, string $reason = ''): array
    {
        $ref = trim($orderRef);
        if ($ref === '') {
            return $this->fail('', '', 'Referência do pedido inválida.');
        }

        // Suporta tanto pedido-mãe (ORD_...) quanto linha filha de carrinho multi-item (ORD_...-L1)
        $order = $this->orderRepo->findByOrderRef($ref);
        if ($order === null && preg_match('/^(.+)-L\d+$/', $ref, $m)) {
            $order = $this->orderRepo->findByOrderRef($m[1]);
        }

        if ($order === null) {
            return $this->fail($ref, '', "Pedido financeiro '{$ref}' não encontrado no DomainCommerce.");
        }

        $canonicalRef = (string)($order['order_ref'] ?? $ref);
        $gatewayId = strtolower(trim((string)($order['gateway'] ?? 'mercadopago')));
        $status = strtolower(trim((string)($order['status'] ?? 'pending')));
        $txId = trim((string)($order['transaction_id'] ?? ''));
        $orderTotal = round((float)($order['total'] ?? 0.0), 2);

        if (!in_array($status, ['paid', 'refunded'], true)) {
            return $this->fail($canonicalRef, $gatewayId, "Somente pedidos pagos podem ser estornados (status atual: {$status}).");
        }
        if ($status === 'refunded' && ($amount === null || $amount <= 0.0)) {
            return $this->fail($canonicalRef, $gatewayId, 'Este pedido já foi estornado integralmente.');
        }
        if ($txId === '') {
            return $this->fail($canonicalRef, $gatewayId, 'Pedido sem ID de transação (transaction_id) registrado no gateway.');
        }

        $requestedAmount = null;
        $isPartial = false;
        if ($amount !== null && $amount > 0.0) {
            $requestedAmount = round($amount, 2);
            if ($orderTotal > 0.0 && $requestedAmount > $orderTotal + 0.01) {
                return $this->fail($canonicalRef, $gatewayId, sprintf(
                    'Valor do estorno (R$ %s) excede o total pago do pedido (R$ %s).',
                    number_format($requestedAmount, 2, ',', '.'),
                    number_format($orderTotal, 2, ',', '.')
                ));
            }
            $isPartial = ($orderTotal > 0.0 && $requestedAmount + 0.01 < $orderTotal);
        }

        $gateway = $this->gatewayRegistry->get($gatewayId);
        if ($gateway === null || !method_exists($gateway, 'refundPayment')) {
            return $this->fail($canonicalRef, $gatewayId, "O gateway '{$gatewayId}' ainda não possui estorno automático via API.");
        }

        // Chave de idempotência determinística por pedido + valor (evita estorno duplicado em clique duplo)
        $idemSeed = $canonicalRef . '|' . $txId . '|' . ($requestedAmount !== null ? number_format($requestedAmount, 2, '.', '') : 'FULL');
        $idempotencyKey = 'rfnd_' . substr(hash('sha256', $idemSeed), 0, 32);

        $gwRes = $gateway->refundPayment($txId, $isPartial ? $requestedAmount : null, $idempotencyKey);
        if (empty($gwRes['success'])) {
            return $this->fail($canonicalRef, $gatewayId, (string)($gwRes['message'] ?? 'Falha ao estornar no gateway.'));
        }

        $refundId = (string)($gwRes['refund_id'] ?? '');
        $refundedAmt = (float)($gwRes['amount'] ?? 0.0);
        if ($refundedAmt <= 0.0) {
            $refundedAmt = $isPartial && $requestedAmount !== null ? $requestedAmount : $orderTotal;
        }

        $orderId = (int)($order['id'] ?? 0);
        if ($orderId > 0) {
            // Registra auditoria do estorno nos metadados do pedido
            try {
                $existingMeta = [];
                if (!empty($order['metadata_json']) && is_string($order['metadata_json'])) {
                    $dec = json_decode($order['metadata_json'], true);
                    if (is_array($dec)) {
                        $existingMeta = $dec;
                    }
                }
                $refundLog = is_array($existingMeta['refunds'] ?? null) ? $existingMeta['refunds'] : [];
                $refundLog[] = [
                    'refund_id'   => $refundId,
                    'amount'      => $refundedAmt,
                    'is_partial'  => $isPartial,
                    'gateway'     => $gatewayId,
                    'reason'      => mb_substr(trim($reason), 0, 255),
                    'refunded_at' => date('Y-m-d H:i:s'),
                ];
                $this->orderRepo->updateMetadata($orderId, ['refunds' => $refundLog]);
            } catch (Throwable $ignored) {
            }

            if (!$isPartial) {
                try {
                    $this->orderRepo->updateStatus($orderId, 'refunded');
                } catch (Throwable $ignored) {
                }

                if ($this->dispatcher !== null) {
                    try {
                        $this->dispatcher->dispatch('payment.refunded', [
                            'user_id'   => (int)($order['user_id'] ?? 0),
                            'course_id' => (int)($order['item_id'] ?? 0),
                            'item_id'   => (int)($order['item_id'] ?? 0),
                            'item_type' => (string)($order['item_type'] ?? 'dropship_product'),
                            'order_ref' => $canonicalRef,
                            'refund_id' => $refundId,
                            'amount'    => $refundedAmt,
                        ]);
                    } catch (Throwable $ignored) {
                    }
                }
            }
        }

        return [
            'success'    => true,
            'order_ref'  => $canonicalRef,
            'gateway'    => $gatewayId,
            'refund_id'  => $refundId,
            'status'     => (string)($gwRes['status'] ?? 'approved'),
            'amount'     => $refundedAmt,
            'is_partial' => $isPartial,
            'message'    => (string)($gwRes['message'] ?? 'Estorno realizado com sucesso.'),
        ];
    }

    /**
     * @return array{success: bool, order_ref: string, gateway: string, refund_id: string, status: string, amount: float, is_partial: bool, message: string}
     */
    private function fail(string $orderRef, string $gateway, string $message): array
    {
        return [
            'success'    => false,
            'order_ref'  => $orderRef,
            'gateway'    => $gateway,
            'refund_id'  => '',
            'status'     => 'error',
            'amount'     => 0.0,
            'is_partial' => false,
            'message'    => $message,
        ];
    }
}
