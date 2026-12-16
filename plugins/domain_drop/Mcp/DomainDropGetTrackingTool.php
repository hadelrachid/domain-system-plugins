<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Mcp;

use DomainSystem\Plugins\domain_drop\Contracts\DropshipOrderRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Tool MCP somente leitura para consultar rastreios logísticos de um pedido no DomainDrop.
 * Suporta pedidos simples (`ORD_X`) e carrinhos multi-fornecedor (`ORD_X-L#`).
 *
 * Política de privacidade: jamais expõe CPF, e-mail, telefone, endereço do comprador ou custos do fornecedor.
 */
final class DomainDropGetTrackingTool implements McpToolInterface
{
    public function __construct(
        private readonly TrackingContainerInterface $trackingContainer,
        private readonly DropshipOrderRepositoryInterface $orderRepo
    ) {
    }

    public function getName(): string
    {
        return 'domain_drop_get_tracking';
    }

    public function getDescription(): string
    {
        return 'Consulta rastreios, transportadora, origem e marcos de entrega de um pedido DomainDrop pelo order_ref (somente leitura, sem PII).';
    }

    public function getRequiredScope(): string
    {
        return 'fulfillment:read';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'required'   => ['order_ref'],
            'properties' => [
                'order_ref' => [
                    'type'        => 'string',
                    'description' => 'Código de referência do pedido (ex.: ORD_2026_ABCD12).',
                ],
            ],
        ];
    }

    public function execute(array $arguments, McpAuthContext $context): array
    {
        $orderRef = trim((string)($arguments['order_ref'] ?? ''));
        if ($orderRef === '') {
            return ['isError' => true, 'message' => 'Informe o parâmetro obrigatório "order_ref".'];
        }

        $shipments = $this->trackingContainer->getTrackingListForOrder($orderRef);
        $orders = $this->orderRepo->findByParentOrderRef($orderRef);

        if ($shipments === [] && $orders === []) {
            return [
                'found'     => false,
                'order_ref' => $orderRef,
                'shipments' => [],
                'message'   => 'Nenhum envio ou pedido DomainDrop localizado para esta referência.',
            ];
        }

        $ordersByRef = [];
        foreach ($orders as $row) {
            if (is_array($row) && !empty($row['order_ref'])) {
                $ordersByRef[(string)$row['order_ref']] = $row;
            }
        }

        $items = [];
        $seenRefs = [];

        foreach ($shipments as $s) {
            if (!is_array($s)) {
                continue;
            }
            $ref = (string)($s['order_ref'] ?? $orderRef);
            $seenRefs[$ref] = true;
            $ord = $ordersByRef[$ref] ?? null;

            $events = [];
            $rawEvents = $s['events'] ?? ($s['checkpoints'] ?? []);
            if (is_string($rawEvents) && $rawEvents !== '') {
                $decoded = json_decode($rawEvents, true);
                $rawEvents = is_array($decoded) ? $decoded : [];
            }
            if (is_array($rawEvents)) {
                foreach (array_slice($rawEvents, 0, 10) as $ev) {
                    if (!is_array($ev)) {
                        continue;
                    }
                    $events[] = [
                        'date'        => (string)($ev['date'] ?? ($ev['time'] ?? '')),
                        'status'      => (string)($ev['status'] ?? ''),
                        'description' => (string)($ev['description'] ?? ($ev['message'] ?? '')),
                        'location'    => (string)($ev['location'] ?? ''),
                    ];
                }
            }

            $items[] = [
                'order_ref'              => $ref,
                'product_title'          => (string)($s['product_title'] ?? ($ord['product_title'] ?? '')),
                'tracking_code'          => (string)($s['tracking_code'] ?? ($ord['tracking_code'] ?? '')),
                'carrier'                => (string)($s['carrier'] ?? ''),
                'provider'               => (string)($s['provider'] ?? ''),
                'tracking_status'        => (string)($s['status'] ?? ($ord['status'] ?? 'awaiting_code')),
                'seller_origin'          => (string)($ord['seller_origin'] ?? ''),
                'expected_delivery_days' => isset($ord['expected_delivery_days']) && is_numeric($ord['expected_delivery_days'])
                    ? (int)$ord['expected_delivery_days']
                    : null,
                'delivered_at'           => !empty($s['delivered_at']) ? (string)$s['delivered_at'] : (!empty($ord['sdk_delivered_at']) ? (string)$ord['sdk_delivered_at'] : null),
                'updated_at'             => (string)($s['updated_at'] ?? ($ord['updated_at'] ?? '')),
                'events'                 => $events,
            ];
        }

        // Inclui ordens existentes que ainda não entraram na esteira de rastreio
        foreach ($ordersByRef as $ref => $ord) {
            if (isset($seenRefs[$ref])) {
                continue;
            }
            $items[] = [
                'order_ref'              => $ref,
                'product_title'          => (string)($ord['product_title'] ?? ''),
                'tracking_code'          => (string)($ord['tracking_code'] ?? ''),
                'carrier'                => '',
                'provider'               => 'aliexpress_cainiao',
                'tracking_status'        => (string)($ord['status'] ?? 'paid'),
                'seller_origin'          => (string)($ord['seller_origin'] ?? ''),
                'expected_delivery_days' => isset($ord['expected_delivery_days']) && is_numeric($ord['expected_delivery_days'])
                    ? (int)$ord['expected_delivery_days']
                    : null,
                'delivered_at'           => !empty($ord['sdk_delivered_at']) ? (string)$ord['sdk_delivered_at'] : null,
                'updated_at'             => (string)($ord['updated_at'] ?? ''),
                'events'                 => [],
            ];
        }

        return [
            'found'     => true,
            'order_ref' => $orderRef,
            'count'     => count($items),
            'shipments' => $items,
        ];
    }
}
