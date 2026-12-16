<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Mcp;

use DomainSystem\Plugins\commerce\Contracts\OrderRepositoryInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Tool MCP somente leitura para consultar o status financeiro/operacional de um pedido pelo `order_ref`.
 *
 * Política de privacidade & Hard-Deny financeiro:
 * - Jamais executa mutações, estornos, aprovações ou alterações de status.
 * - Jamais expõe PII sensível (CPF, e-mail, telefone, endereço de entrega, tokens ou metadata bruta de pagamento).
 */
final class CommerceGetOrderStatusTool implements McpToolInterface
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepo
    ) {
    }

    public function getName(): string
    {
        return 'commerce_get_order_status';
    }

    public function getDescription(): string
    {
        return 'Consulta o status operacional e de pagamento de um pedido no DomainCommerce pelo código order_ref (somente leitura, sem PII sensível).';
    }

    public function getRequiredScope(): string
    {
        return 'orders:read';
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

        $order = $this->orderRepo->findByOrderRef($orderRef);
        if ($order === null) {
            return [
                'found'     => false,
                'order_ref' => $orderRef,
                'message'   => 'Pedido não encontrado.',
            ];
        }

        $orderId = (int)($order['id'] ?? 0);
        $rawItems = $orderId > 0 ? $this->orderRepo->findOrderItems($orderId) : [];
        $safeItems = [];
        foreach ($rawItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $safeItems[] = [
                'line_no'    => (int)($item['line_no'] ?? 0),
                'item_type'  => (string)($item['item_type'] ?? ''),
                'item_id'    => (int)($item['item_id'] ?? 0),
                'title'      => (string)($item['title'] ?? ($item['item_title'] ?? '')),
                'sku'        => (string)($item['sku'] ?? ($item['selected_sku'] ?? '')),
                'quantity'   => max(1, (int)($item['quantity'] ?? 1)),
                'unit_price' => round((float)($item['unit_price'] ?? 0.0), 2),
                'subtotal'   => round((float)($item['subtotal'] ?? 0.0), 2),
            ];
        }

        $fulfillmentError = trim((string)($order['fulfillment_error'] ?? ''));
        if (mb_strlen($fulfillmentError, 'UTF-8') > 240) {
            $fulfillmentError = mb_substr($fulfillmentError, 0, 240, 'UTF-8') . '...';
        }

        return [
            'found' => true,
            'order' => [
                'order_ref'            => (string)($order['order_ref'] ?? $orderRef),
                'status'               => (string)($order['status'] ?? 'pending'),
                'fulfillment_status'   => (string)($order['fulfillment_status'] ?? 'pending'),
                'fulfillment_attempts' => (int)($order['fulfillment_attempts'] ?? 0),
                'fulfillment_error'    => $fulfillmentError !== '' ? $fulfillmentError : null,
                'gateway'              => (string)($order['gateway'] ?? ''),
                'payment_method'       => (string)($order['payment_method'] ?? ''),
                'currency'             => strtoupper((string)($order['currency'] ?? 'BRL')),
                'amount'               => round((float)($order['amount'] ?? ($order['total'] ?? 0.0)), 2),
                'item_type'            => (string)($order['item_type'] ?? ''),
                'items_count'          => $safeItems !== [] ? count($safeItems) : 1,
                'items'                => $safeItems,
                'created_at'           => (string)($order['created_at'] ?? ''),
                'paid_at'              => isset($order['paid_at']) && $order['paid_at'] !== '' ? (string)$order['paid_at'] : null,
                'updated_at'           => (string)($order['updated_at'] ?? ''),
            ],
        ];
    }
}
