<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Services;

/**
 * Montador único e canônico do payload do evento `payment.approved` (SRP).
 * Garante que TODOS os caminhos de aprovação (Cartão, PIX Polling, Webhook,
 * Stripe, PayPal, Modo Demo e Admin) entreguem exatamente os mesmos metadados
 * (SKU, quantidade, preço unitário, origem, cliente e endereço) ao fulfillment.
 */
final class OrderApprovalPayloadBuilder
{
    /**
     * Constrói o payload completo a partir da linha `commerce_orders` + `metadata_json`,
     * permitindo overrides opcionais quando há dados frescos da requisição atual.
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function fromOrder(array $order, array $overrides = []): array
    {
        $meta = [];
        if (!empty($order['metadata_json']) && is_string($order['metadata_json'])) {
            $decoded = json_decode($order['metadata_json'], true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        } elseif (!empty($order['metadata']) && is_array($order['metadata'])) {
            $meta = $order['metadata'];
        }

        $total = round((float)($overrides['total'] ?? ($order['total'] ?? 0.0)), 2);
        $itemId = (int)($overrides['item_id'] ?? ($order['item_id'] ?? 0));
        $shippingAddress = $overrides['shipping_address']
            ?? (is_array($meta['shipping_address'] ?? null) ? $meta['shipping_address'] : []);

        return [
            'user_id'           => (int)($overrides['user_id'] ?? ($order['user_id'] ?? 0)),
            'course_id'         => $itemId,
            'item_id'           => $itemId,
            'item_type'         => (string)($overrides['item_type'] ?? ($order['item_type'] ?? 'course')),
            'order_ref'         => (string)($overrides['order_ref'] ?? ($order['order_ref'] ?? '')),
            'total'             => $total,
            'sku'               => (string)($overrides['sku'] ?? ($meta['sku'] ?? '')),
            'quantity'          => max(1, (int)($overrides['quantity'] ?? ($meta['quantity'] ?? 1))),
            'unit_price'        => round((float)($overrides['unit_price'] ?? ($meta['unit_price'] ?? $total)), 2),
            'origin_snapshot'   => (string)($overrides['origin_snapshot'] ?? ($meta['origin_snapshot'] ?? 'UNKNOWN')),
            'seller_info'       => is_array($overrides['seller_info'] ?? null)
                ? $overrides['seller_info']
                : (is_array($meta['seller_info'] ?? null) ? $meta['seller_info'] : []),
            'customer_name'     => (string)($overrides['customer_name'] ?? ($meta['customer_name'] ?? 'Cliente')),
            'customer_email'    => (string)($overrides['customer_email'] ?? ($meta['customer_email'] ?? '')),
            'customer_phone'    => (string)($overrides['customer_phone'] ?? ($meta['customer_phone'] ?? '')),
            'customer_document' => (string)($overrides['customer_document'] ?? ($meta['customer_document'] ?? '')),
            'shipping_address'  => is_array($shippingAddress) ? $shippingAddress : [],
        ];
    }
}
