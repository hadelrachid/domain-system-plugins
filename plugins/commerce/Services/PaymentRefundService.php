<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Services;

use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Plugins\commerce\Contracts\OrderRepositoryInterface;
use DomainSystem\Plugins\commerce\Contracts\PaymentGatewayRegistryInterface;
use DomainSystem\Plugins\commerce\Contracts\PaymentRefundServiceInterface;
use DomainSystem\Plugins\commerce\Contracts\RefundablePaymentGatewayInterface;
use DomainSystem\Plugins\commerce\Contracts\RefundRepositoryInterface;
use Throwable;

/**
 * Orquestrador oficial de estornos (totais, parciais e por linha de carrinho)
 * com livro-razão auditável (`commerce_refunds`), idempotência e reconciliação (SRP / DIP / ISP).
 */
final class PaymentRefundService implements PaymentRefundServiceInterface
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepo,
        private readonly PaymentGatewayRegistryInterface $gatewayRegistry,
        private readonly ?EventDispatcherInterface $dispatcher = null,
        private readonly ?RefundRepositoryInterface $refundRepo = null
    ) {
    }

    public function refundOrder(
        string $orderRef,
        ?float $amount = null,
        string $reason = '',
        ?string $idempotencyKey = null
    ): array {
        $ref = trim($orderRef);
        if ($ref === '') {
            return $this->fail('', null, '', 'failed', 'Referência do pedido inválida.');
        }

        // 1. Resolve pedido-mãe e eventual linha específica de carrinho multi-item (ex.: ORD_ABC-L1)
        $lineRef = null;
        $lineNo = null;
        $order = $this->orderRepo->findByOrderRef($ref);
        if ($order === null && preg_match('/^(.+)-L(\d+)$/', $ref, $m)) {
            $parentRef = $m[1];
            $lineNo = (int)$m[2];
            $lineRef = $ref;
            $order = $this->orderRepo->findByOrderRef($parentRef);
        }

        if ($order === null) {
            return $this->fail($ref, $lineRef, '', 'failed', "Pedido financeiro '{$ref}' não encontrado no DomainCommerce.");
        }

        $orderId = (int)($order['id'] ?? 0);
        $canonicalRef = (string)($order['order_ref'] ?? $ref);
        $gatewayId = strtolower(trim((string)($order['gateway'] ?? 'mercadopago')));
        $status = strtolower(trim((string)($order['status'] ?? 'pending')));
        $txId = trim((string)($order['transaction_id'] ?? ''));
        $orderTotal = round((float)($order['total'] ?? 0.0), 2);

        if ($status === 'refunded') {
            return $this->fail($canonicalRef, $lineRef, $gatewayId, 'rejected', 'Este pedido já foi estornado integralmente.');
        }
        if ($status !== 'paid') {
            return $this->fail($canonicalRef, $lineRef, $gatewayId, 'rejected', "Somente pedidos pagos podem ser estornados (status atual: {$status}).");
        }
        if ($txId === '') {
            return $this->fail($canonicalRef, $lineRef, $gatewayId, 'failed', 'Pedido sem ID de transação (transaction_id) registrado no gateway.');
        }

        // 2. Valida capacidade de estorno via contrato segregado (ISP — sem method_exists)
        $gateway = $this->gatewayRegistry->get($gatewayId);
        if (!$gateway instanceof RefundablePaymentGatewayInterface) {
            return $this->fail($canonicalRef, $lineRef, $gatewayId, 'failed', "O gateway '{$gatewayId}' não implementa estorno automático via API.");
        }

        // 3. Se for referência de linha (-L1, -L2...), resolve o subtotal exato da linha em commerce_order_items
        $lineLimit = null;
        if ($lineNo !== null) {
            $items = $this->orderRepo->findOrderItems($orderId);
            $matchedLine = null;
            foreach ($items as $it) {
                if ((int)($it['line_no'] ?? 0) === $lineNo) {
                    $matchedLine = $it;
                    break;
                }
            }
            if ($matchedLine === null) {
                return $this->fail(
                    $canonicalRef,
                    $lineRef,
                    $gatewayId,
                    'rejected',
                    "Linha de item '{$lineRef}' não encontrada no pedido '{$canonicalRef}'. Estorno bloqueado para evitar reembolso indevido do carrinho inteiro."
                );
            }
            $lineLimit = round((float)($matchedLine['subtotal'] ?? ((float)($matchedLine['unit_price'] ?? 0.0) * max(1, (int)($matchedLine['quantity'] ?? 1)))), 2);
            if ($lineLimit <= 0.0) {
                return $this->fail($canonicalRef, $lineRef, $gatewayId, 'rejected', "Subtotal inválido para a linha '{$lineRef}'.");
            }
        }

        // 4. Determina o valor exato a estornar:
        //    - Se linha específica com $amount === null: estorna SOMENTE o saldo restante daquela linha (nunca o carrinho inteiro!).
        //    - Se pedido completo com $amount === null: estorna o saldo restante do pedido.
        $committedOrderBefore = $this->refundRepo !== null ? $this->refundRepo->sumCommittedByOrder($orderId) : 0.0;
        $availableOrderBefore = round(max(0.0, $orderTotal - $committedOrderBefore), 2);

        if ($amount !== null && $amount > 0.0) {
            $requestedAmount = round($amount, 2);
        } elseif ($lineLimit !== null && $lineRef !== null) {
            $committedLineBefore = $this->refundRepo !== null ? $this->refundRepo->sumCommittedByLine($orderId, $lineRef) : 0.0;
            $requestedAmount = round(max(0.0, $lineLimit - $committedLineBefore), 2);
        } else {
            $requestedAmount = $availableOrderBefore;
        }

        if ($requestedAmount <= 0.0) {
            return $this->fail($canonicalRef, $lineRef, $gatewayId, 'rejected', 'Não há saldo disponível para estorno neste pedido/item.');
        }

        if ($lineLimit !== null && $requestedAmount > $lineLimit + 0.01) {
            return $this->fail($canonicalRef, $lineRef, $gatewayId, 'rejected', sprintf(
                'Valor solicitado (R$ %s) excede o valor do item %s (R$ %s).',
                number_format($requestedAmount, 2, ',', '.'),
                (string)$lineRef,
                number_format($lineLimit, 2, ',', '.')
            ));
        }

        if ($orderTotal > 0.0 && $requestedAmount > $availableOrderBefore + 0.01) {
            return $this->fail($canonicalRef, $lineRef, $gatewayId, 'rejected', sprintf(
                'Valor solicitado (R$ %s) excede o saldo disponível do pedido (R$ %s).',
                number_format($requestedAmount, 2, ',', '.'),
                number_format($availableOrderBefore, 2, ',', '.')
            ));
        }

        $isPartialRequest = ($orderTotal > 0.0 && ($requestedAmount + 0.01 < $orderTotal));

        // 5. Chave de idempotência: se fornecida pelo chamador, protege duplo clique/retry exato;
        //    se omitida, gera chave única permitindo múltiplos estornos parciais legítimos do mesmo valor.
        $cleanIdem = ($idempotencyKey !== null && trim($idempotencyKey) !== '')
            ? mb_substr(trim($idempotencyKey), 0, 96)
            : ('rfnd_' . $orderId . '_' . ($lineNo ?? 0) . '_' . bin2hex(random_bytes(8)));

        // 6. Reserva atômica no livro-razão (`commerce_refunds`) sob transação + lock de pedido
        $ledgerId = 0;
        if ($this->refundRepo !== null) {
            $reservation = $this->refundRepo->reserveRefund([
                'order_id'        => $orderId,
                'order_ref'       => $canonicalRef,
                'line_ref'        => $lineRef,
                'gateway'         => $gatewayId,
                'idempotency_key' => $cleanIdem,
                'amount'          => $requestedAmount,
                'reason'          => $reason,
            ], $orderTotal, $lineLimit);

            if (!empty($reservation['duplicate']) && is_array($reservation['refund_row'] ?? null)) {
                $dup = $reservation['refund_row'];
                $dupStatus = strtolower((string)($dup['status'] ?? 'pending'));
                return [
                    'success'    => in_array($dupStatus, ['approved', 'pending', 'requested'], true),
                    'order_ref'  => $canonicalRef,
                    'line_ref'   => $lineRef,
                    'gateway'    => $gatewayId,
                    'refund_id'  => (string)($dup['gateway_refund_id'] ?? ''),
                    'ledger_id'  => (int)($dup['id'] ?? 0),
                    'status'     => $dupStatus,
                    'amount'     => round((float)($dup['amount'] ?? $requestedAmount), 2),
                    'is_partial' => $isPartialRequest,
                    'duplicate'  => true,
                    'message'    => 'Solicitação idempotente já registrada anteriormente (proteção contra estorno duplicado).',
                ];
            }

            if (empty($reservation['reserved'])) {
                return $this->fail(
                    $canonicalRef,
                    $lineRef,
                    $gatewayId,
                    'rejected',
                    (string)($reservation['error'] ?? 'Saldo insuficiente ou conflito ao reservar estorno.')
                );
            }

            $ledgerId = (int)$reservation['refund_id'];
        }

        // 7. Chamada ao gateway oficial (somente envia `amount` se for estorno parcial)
        $sendAmount = ($isPartialRequest || $committedOrderBefore > 0.0) ? $requestedAmount : null;
        try {
            $gwRes = $gateway->refundPayment($txId, $sendAmount, $cleanIdem);
        } catch (Throwable $e) {
            if ($this->refundRepo !== null && $ledgerId > 0) {
                $this->refundRepo->updateStatus($ledgerId, RefundRepositoryInterface::STATUS_FAILED, null, null, $e->getMessage());
            }
            return $this->fail($canonicalRef, $lineRef, $gatewayId, 'failed', 'Erro de comunicação com o gateway: ' . $e->getMessage(), $ledgerId);
        }

        $rawStatus = strtolower(trim((string)($gwRes['status'] ?? 'failed')));
        $refundId = trim((string)($gwRes['refund_id'] ?? ''));
        $rawJson = json_encode($gwRes['raw'] ?? $gwRes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: null;

        if (empty($gwRes['success'])) {
            $failStatus = in_array($rawStatus, ['rejected', 'cancelled'], true)
                ? RefundRepositoryInterface::STATUS_REJECTED
                : RefundRepositoryInterface::STATUS_FAILED;
            if ($this->refundRepo !== null && $ledgerId > 0) {
                $this->refundRepo->updateStatus($ledgerId, $failStatus, $refundId ?: null, null, $rawJson);
            }
            return $this->fail(
                $canonicalRef,
                $lineRef,
                $gatewayId,
                $failStatus,
                (string)($gwRes['message'] ?? 'Estorno recusado pelo gateway.'),
                $ledgerId
            );
        }

        // 8. Classifica estritamente `approved` vs `pending` (NUNCA tratar `pending` como dinheiro já devolvido!)
        $normalizedStatus = match ($rawStatus) {
            'approved'              => RefundRepositoryInterface::STATUS_APPROVED,
            'pending', 'in_process' => RefundRepositoryInterface::STATUS_PENDING,
            'rejected', 'cancelled' => RefundRepositoryInterface::STATUS_REJECTED,
            default                 => RefundRepositoryInterface::STATUS_FAILED,
        };

        $confirmedAmount = isset($gwRes['amount']) && (float)$gwRes['amount'] > 0.0
            ? round((float)$gwRes['amount'], 2)
            : $requestedAmount;

        if ($this->refundRepo !== null && $ledgerId > 0) {
            $this->refundRepo->updateStatus($ledgerId, $normalizedStatus, $refundId ?: null, $confirmedAmount, $rawJson);
        }

        if (!in_array($normalizedStatus, [RefundRepositoryInterface::STATUS_APPROVED, RefundRepositoryInterface::STATUS_PENDING], true)) {
            return $this->fail($canonicalRef, $lineRef, $gatewayId, $normalizedStatus, (string)($gwRes['message'] ?? 'Estorno não aprovado.'), $ledgerId);
        }

        // 9. Registra auditoria nos metadados do pedido
        $this->appendRefundMetadata($order, $orderId, [
            'ledger_id'   => $ledgerId,
            'refund_id'   => $refundId,
            'line_ref'    => $lineRef,
            'amount'      => $confirmedAmount,
            'status'      => $normalizedStatus,
            'is_partial'  => $isPartialRequest,
            'gateway'     => $gatewayId,
            'reason'      => mb_substr(trim($reason), 0, 255),
            'refunded_at' => date('Y-m-d H:i:s'),
        ]);

        // 10. SOMENTE marca o pedido como `refunded` e dispara `payment.refunded`
        //     quando o estorno está efetivamente `approved` E a soma dos aprovados cobre o total pago!
        if ($normalizedStatus === RefundRepositoryInterface::STATUS_APPROVED) {
            $totalApproved = $this->refundRepo !== null
                ? $this->refundRepo->sumApprovedByOrder($orderId)
                : $confirmedAmount;

            if ($orderTotal > 0.0 && $totalApproved + 0.01 >= $orderTotal) {
                $this->finalizeFullOrderRefund($order, $orderId, $canonicalRef, $refundId, $totalApproved);
            }
        }

        $msg = $normalizedStatus === RefundRepositoryInterface::STATUS_APPROVED
            ? sprintf('Estorno #%s aprovado pelo gateway (R$ %s).', $refundId ?: 'OK', number_format($confirmedAmount, 2, ',', '.'))
            : sprintf('Estorno #%s registrado como PENDENTE no gateway (R$ %s) — aguardando confirmação financeira.', $refundId ?: 'OK', number_format($confirmedAmount, 2, ',', '.'));

        return [
            'success'    => true,
            'order_ref'  => $canonicalRef,
            'line_ref'   => $lineRef,
            'gateway'    => $gatewayId,
            'refund_id'  => $refundId,
            'ledger_id'  => $ledgerId,
            'status'     => $normalizedStatus,
            'amount'     => $confirmedAmount,
            'is_partial' => $isPartialRequest,
            'duplicate'  => false,
            'message'    => $msg,
        ];
    }

    public function reconcilePendingRefunds(int $limit = 20): array
    {
        $summary = ['checked' => 0, 'approved' => 0, 'rejected' => 0, 'still_pending' => 0];
        if ($this->refundRepo === null) {
            return $summary;
        }

        $pendingRows = $this->refundRepo->findPending($limit);
        foreach ($pendingRows as $row) {
            $summary['checked']++;
            $ledgerId = (int)($row['id'] ?? 0);
            $orderId = (int)($row['order_id'] ?? 0);
            $gatewayId = strtolower(trim((string)($row['gateway'] ?? '')));
            $gatewayRefundId = trim((string)($row['gateway_refund_id'] ?? ''));

            $order = $orderId > 0 ? $this->orderRepo->findById($orderId) : null;
            $txId = is_array($order) ? trim((string)($order['transaction_id'] ?? '')) : '';
            $gateway = $gatewayId !== '' ? $this->gatewayRegistry->get($gatewayId) : null;

            if (!$gateway instanceof RefundablePaymentGatewayInterface || $txId === '' || $gatewayRefundId === '') {
                $summary['still_pending']++;
                continue;
            }

            $remote = $gateway->checkRefundStatus($txId, $gatewayRefundId);
            if (!is_array($remote) || empty($remote['status'])) {
                $summary['still_pending']++;
                continue;
            }

            $newStatus = strtolower((string)$remote['status']);
            $rawJson = json_encode($remote['raw'] ?? $remote, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: null;

            if ($newStatus === RefundRepositoryInterface::STATUS_APPROVED) {
                $amt = (float)($remote['amount'] ?? ($row['amount'] ?? 0.0));
                $this->refundRepo->updateStatus($ledgerId, RefundRepositoryInterface::STATUS_APPROVED, $gatewayRefundId, $amt > 0.0 ? $amt : null, $rawJson);
                $summary['approved']++;

                if (is_array($order)) {
                    $orderTotal = round((float)($order['total'] ?? 0.0), 2);
                    $totalApproved = $this->refundRepo->sumApprovedByOrder($orderId);
                    if ($orderTotal > 0.0 && $totalApproved + 0.01 >= $orderTotal && strtolower((string)($order['status'] ?? '')) !== 'refunded') {
                        $this->finalizeFullOrderRefund($order, $orderId, (string)($order['order_ref'] ?? ''), $gatewayRefundId, $totalApproved);
                    }
                }
            } elseif (in_array($newStatus, [RefundRepositoryInterface::STATUS_REJECTED, RefundRepositoryInterface::STATUS_FAILED], true)) {
                $this->refundRepo->updateStatus($ledgerId, $newStatus, $gatewayRefundId, null, $rawJson);
                $summary['rejected']++;
            } else {
                $summary['still_pending']++;
            }
        }

        return $summary;
    }

    /**
     * @param array<string, mixed> $order
     */
    private function finalizeFullOrderRefund(array $order, int $orderId, string $canonicalRef, string $refundId, float $totalRefunded): void
    {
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
                    'amount'    => $totalRefunded,
                ]);
            } catch (Throwable $ignored) {
            }
        }
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $entry
     */
    private function appendRefundMetadata(array $order, int $orderId, array $entry): void
    {
        if ($orderId <= 0) {
            return;
        }
        try {
            $existingMeta = [];
            if (!empty($order['metadata_json']) && is_string($order['metadata_json'])) {
                $dec = json_decode($order['metadata_json'], true);
                if (is_array($dec)) {
                    $existingMeta = $dec;
                }
            }
            $refundLog = is_array($existingMeta['refunds'] ?? null) ? $existingMeta['refunds'] : [];
            $refundLog[] = $entry;
            $this->orderRepo->updateMetadata($orderId, ['refunds' => $refundLog]);
        } catch (Throwable $ignored) {
        }
    }

    /**
     * @return array{success: bool, order_ref: string, line_ref: ?string, gateway: string, refund_id: string, ledger_id: int, status: string, amount: float, is_partial: bool, duplicate: bool, message: string}
     */
    private function fail(
        string $orderRef,
        ?string $lineRef,
        string $gateway,
        string $status,
        string $message,
        int $ledgerId = 0
    ): array {
        return [
            'success'    => false,
            'order_ref'  => $orderRef,
            'line_ref'   => $lineRef,
            'gateway'    => $gateway,
            'refund_id'  => '',
            'ledger_id'  => $ledgerId,
            'status'     => $status,
            'amount'     => 0.0,
            'is_partial' => false,
            'duplicate'  => false,
            'message'    => $message,
        ];
    }
}
