<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\DTO;

use InvalidArgumentException;

/**
 * Contrato tipado (v1) para payloads do evento `payment.approved` consumidos pelo DomainDrop (F4 / SOLID).
 */
final class PaymentApprovedPayload
{
    /** @var list<string> */
    public const ACCEPTED_ITEM_TYPES = ['dropship_product', 'dropship'];

    /**
     * @param array<string, mixed> $shippingAddress
     */
    private function __construct(
        public readonly string $orderRef,
        public readonly int $itemId,
        public readonly string $itemType,
        public readonly int $userId,
        public readonly string $sku,
        public readonly int $quantity,
        public readonly float $unitPrice,
        public readonly float $total,
        public readonly string $originSnapshot,
        public readonly string $customerName,
        public readonly string $customerEmail,
        public readonly string $customerPhone,
        public readonly string $customerDocument,
        public readonly array $shippingAddress,
        public readonly ?string $sessionId
    ) {
    }

    /**
     * Valida e converte o array do evento `payment.approved` em DTO tipado.
     *
     * Retorna `null` apenas quando o evento pertence a outro domínio (ex.: `course` do Academy).
     * Lança `InvalidArgumentException` se for evento dropship com `order_ref` ausente (fail-loud).
     *
     * @param array<string, mixed> $payload
     */
    public static function fromArray(array $payload): ?self
    {
        $itemType = trim((string)($payload['item_type'] ?? ''));
        if (!in_array($itemType, self::ACCEPTED_ITEM_TYPES, true)) {
            return null;
        }

        $orderRef = trim((string)($payload['order_ref'] ?? ''));
        if ($orderRef === '') {
            throw new InvalidArgumentException('Evento payment.approved de dropshipping sem order_ref válido.');
        }

        $itemId = (int)($payload['item_id'] ?? ($payload['course_id'] ?? 0));
        $shippingAddress = is_array($payload['shipping_address'] ?? null) ? $payload['shipping_address'] : [];

        $sku = trim((string)($payload['sku'] ?? ($shippingAddress['sku'] ?? ($payload['selected_sku'] ?? ''))));
        $quantity = max(1, (int)($payload['quantity'] ?? ($shippingAddress['quantity'] ?? 1)));

        $rawOrigin = strtoupper(trim((string)($payload['origin_snapshot'] ?? 'UNKNOWN')));
        $originSnapshot = in_array($rawOrigin, ['BR', 'CN'], true) ? $rawOrigin : 'UNKNOWN';

        $sessionRaw = trim((string)($payload['session_id'] ?? ''));

        return new self(
            orderRef: $orderRef,
            itemId: $itemId,
            itemType: $itemType,
            userId: (int)($payload['user_id'] ?? 0),
            sku: $sku,
            quantity: $quantity,
            unitPrice: round((float)($payload['unit_price'] ?? 0.0), 2),
            total: round((float)($payload['total'] ?? 0.0), 2),
            originSnapshot: $originSnapshot,
            customerName: trim((string)($payload['customer_name'] ?? 'Cliente')),
            customerEmail: strtolower(trim((string)($payload['customer_email'] ?? ''))),
            customerPhone: trim((string)($payload['customer_phone'] ?? '')),
            customerDocument: trim((string)($payload['customer_document'] ?? '')),
            shippingAddress: $shippingAddress,
            sessionId: $sessionRaw !== '' ? $sessionRaw : null
        );
    }
}
