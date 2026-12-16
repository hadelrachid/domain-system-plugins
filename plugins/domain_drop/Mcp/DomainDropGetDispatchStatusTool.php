<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Mcp;

use DomainSystem\Plugins\domain_drop\Contracts\DropshipOrderRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Services\SupplierDispatchQueueService;
use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Tool MCP somente leitura para diagnosticar o estado de despacho no fornecedor e a fila Outbox.
 *
 * Política de segurança & Hard-Deny financeiro:
 * - Jamais dispara Auto Pay, criação de pedido no AliExpress ou alteração de fila.
 * - Jamais expõe PII (CPF, e-mail, telefone, endereço) ou margem/custo do fornecedor.
 */
final class DomainDropGetDispatchStatusTool implements McpToolInterface
{
    public function __construct(
        private readonly DropshipOrderRepositoryInterface $orderRepo,
        private readonly SupplierDispatchQueueService $dispatchQueue
    ) {
    }

    public function getName(): string
    {
        return 'domain_drop_get_dispatch_status';
    }

    public function getDescription(): string
    {
        return 'Consulta o estado de despacho de um pedido no fornecedor (ou resumo da fila Outbox quando order_ref é omitido). Somente leitura, sem Auto Pay e sem PII.';
    }

    public function getRequiredScope(): string
    {
        return 'fulfillment:read';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'order_ref' => [
                    'type'        => 'string',
                    'description' => 'Código de referência do pedido (opcional; se omitido, retorna resumo da fila Outbox pendente).',
                ],
            ],
        ];
    }

    public function execute(array $arguments, McpAuthContext $context): array
    {
        $orderRef = trim((string)($arguments['order_ref'] ?? ''));
        $pendingQueue = $this->dispatchQueue->listPending();

        $queueByRef = [];
        foreach ($pendingQueue as $qItem) {
            $qRef = trim((string)($qItem['order_ref'] ?? ''));
            if ($qRef !== '') {
                $queueByRef[$qRef] = $qItem;
            }
        }

        // Modo resumo da fila Outbox quando order_ref não é informado
        if ($orderRef === '') {
            $queueSummary = [];
            foreach (array_slice($pendingQueue, 0, 50) as $qItem) {
                $queueSummary[] = [
                    'order_ref'     => (string)($qItem['order_ref'] ?? ''),
                    'attempts'      => (int)($qItem['attempts'] ?? 0),
                    'enqueued_at'   => !empty($qItem['enqueued_at']) ? gmdate('c', (int)$qItem['enqueued_at']) : null,
                    'next_retry_at' => !empty($qItem['next_retry_at']) ? gmdate('c', (int)$qItem['next_retry_at']) : null,
                    'last_error'    => $this->truncateError((string)($qItem['last_error'] ?? '')),
                ];
            }

            return [
                'mode'                 => 'queue_summary',
                'pending_queue_count'  => count($pendingQueue),
                'pending_queue_items'  => $queueSummary,
            ];
        }

        $orders = $this->orderRepo->findByParentOrderRef($orderRef);
        if ($orders === [] && !isset($queueByRef[$orderRef])) {
            return [
                'found'     => false,
                'order_ref' => $orderRef,
                'lines'     => [],
                'message'   => 'Nenhum pedido DomainDrop ou entrada na fila de despacho encontrados para esta referência.',
            ];
        }

        $lines = [];
        $seenRefs = [];

        foreach ($orders as $ord) {
            if (!is_array($ord)) {
                continue;
            }
            $ref = (string)($ord['order_ref'] ?? $orderRef);
            $seenRefs[$ref] = true;
            $qItem = $queueByRef[$ref] ?? null;
            $aeOrderId = trim((string)($ord['aliexpress_order_id'] ?? ''));
            $status = (string)($ord['status'] ?? 'paid');

            $lines[] = [
                'order_ref'              => $ref,
                'product_title'          => (string)($ord['product_title'] ?? ''),
                'selected_sku'           => (string)($ord['selected_sku'] ?? ''),
                'quantity'               => max(1, (int)($ord['quantity'] ?? 1)),
                'dispatch_status'        => $status,
                'requires_manual_check'  => $status === 'dispatch_unknown',
                'has_supplier_order_id'  => $aeOrderId !== '',
                'supplier_order_id'      => $aeOrderId !== '' ? $aeOrderId : null,
                'tracking_code'          => !empty($ord['tracking_code']) ? (string)$ord['tracking_code'] : null,
                'seller_origin'          => (string)($ord['seller_origin'] ?? ''),
                'expected_delivery_days' => isset($ord['expected_delivery_days']) && is_numeric($ord['expected_delivery_days'])
                    ? (int)$ord['expected_delivery_days']
                    : null,
                'in_outbox_queue'        => $qItem !== null,
                'queue_attempts'         => $qItem !== null ? (int)($qItem['attempts'] ?? 0) : 0,
                'queue_next_retry_at'    => ($qItem !== null && !empty($qItem['next_retry_at']))
                    ? gmdate('c', (int)$qItem['next_retry_at'])
                    : null,
                'queue_last_error'       => $qItem !== null ? $this->truncateError((string)($qItem['last_error'] ?? '')) : null,
                'updated_at'             => (string)($ord['updated_at'] ?? ''),
            ];
        }

        if (!isset($seenRefs[$orderRef]) && isset($queueByRef[$orderRef])) {
            $qItem = $queueByRef[$orderRef];
            $lines[] = [
                'order_ref'              => $orderRef,
                'product_title'          => '',
                'selected_sku'           => '',
                'quantity'               => 1,
                'dispatch_status'        => 'queued',
                'requires_manual_check'  => false,
                'has_supplier_order_id'  => false,
                'supplier_order_id'      => null,
                'tracking_code'          => null,
                'seller_origin'          => '',
                'expected_delivery_days' => null,
                'in_outbox_queue'        => true,
                'queue_attempts'         => (int)($qItem['attempts'] ?? 0),
                'queue_next_retry_at'    => !empty($qItem['next_retry_at']) ? gmdate('c', (int)$qItem['next_retry_at']) : null,
                'queue_last_error'       => $this->truncateError((string)($qItem['last_error'] ?? '')),
                'updated_at'             => '',
            ];
        }

        return [
            'found'     => true,
            'mode'      => 'order_lookup',
            'order_ref' => $orderRef,
            'count'     => count($lines),
            'lines'     => $lines,
        ];
    }

    private function truncateError(string $error): ?string
    {
        $clean = trim($error);
        if ($clean === '') {
            return null;
        }
        return mb_strlen($clean, 'UTF-8') > 240
            ? mb_substr($clean, 0, 240, 'UTF-8') . '...'
            : $clean;
    }
}
