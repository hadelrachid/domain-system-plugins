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
        public readonly ?string $sessionId,
        public readonly int $lineNo = 1,
        public readonly string $parentOrderRef = ''
    ) {
    }

    /**
     * Expande um evento `payment.approved` (v1 ou v2 com `items[]`) em 1 DTO por linha dropship.
     *
     * - Pedido com 1 item dropship: mantém `orderRef = $baseOrderRef` (100% compatível com v1).
     * - Pedido multi-item (carrinho): gera `orderRef = "{$baseOrderRef}-L{$lineNo}"` para cada linha,
     *   permitindo 1 pedido de fornecedor (AliExpress) independente por item/vendedor com idempotência atômica.
     *
     * @param array<string, mixed> $payload
     * @return list<self>
     */
    public static function fromArrayToLines(array $payload): array
    {
        $rawItems = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        $dropshipItems = [];
        foreach ($rawItems as $line) {
            if (!is_array($line)) {
                continue;
            }
            $lineType = trim((string)($line['item_type'] ?? ''));
            if (in_array($lineType, self::ACCEPTED_ITEM_TYPES, true)) {
                $dropshipItems[] = $line;
            }
        }

        if ($dropshipItems === []) {
            $single = self::fromArray($payload);
            return $single !== null ? [$single] : [];
        }

        $baseOrderRef = trim((string)($payload['order_ref'] ?? ''));
        if ($baseOrderRef === '') {
            throw new InvalidArgumentException('Evento payment.approved de dropshipping sem order_ref válido.');
        }

        $isMulti = count($dropshipItems) > 1;
        $shippingAddress = is_array($payload['shipping_address'] ?? null) ? $payload['shipping_address'] : [];
        $sessionRaw = trim((string)($payload['session_id'] ?? ''));
        $results = [];
        $seq = 1;

        foreach ($dropshipItems as $line) {
            $lineNo = isset($line['line_no']) ? max(1, (int)$line['line_no']) : $seq;
            $lineMeta = is_array($line['metadata'] ?? null) ? $line['metadata'] : [];
            $lineQty = max(1, (int)($line['quantity'] ?? 1));
            $lineUnitPrice = round((float)($line['unit_price'] ?? 0.0), 2);
            $lineTotal = isset($line['subtotal'])
                ? round((float)$line['subtotal'], 2)
                : round($lineUnitPrice * $lineQty, 2);

            $rawOrigin = strtoupper(trim((string)($lineMeta['origin_snapshot'] ?? ($payload['origin_snapshot'] ?? 'UNKNOWN'))));
            $originSnapshot = in_array($rawOrigin, ['BR', 'CN'], true) ? $rawOrigin : 'UNKNOWN';

            $lineOrderRef = $isMulti ? ($baseOrderRef . '-L' . $lineNo) : $baseOrderRef;

            $results[] = new self(
                orderRef: $lineOrderRef,
                itemId: (int)($line['item_id'] ?? 0),
                itemType: trim((string)($line['item_type'] ?? 'dropship_product')),
                userId: (int)($payload['user_id'] ?? 0),
                sku: trim((string)($line['sku'] ?? '')),
                quantity: $lineQty,
                unitPrice: $lineUnitPrice,
                total: $isMulti ? $lineTotal : round((float)($payload['total'] ?? $lineTotal), 2),
                originSnapshot: $originSnapshot,
                customerName: trim((string)($payload['customer_name'] ?? 'Cliente')),
                customerEmail: strtolower(trim((string)($payload['customer_email'] ?? ''))),
                customerPhone: trim((string)($payload['customer_phone'] ?? '')),
                customerDocument: trim((string)($payload['customer_document'] ?? '')),
                shippingAddress: $shippingAddress,
                sessionId: $sessionRaw !== '' ? $sessionRaw : null,
                lineNo: $lineNo,
                parentOrderRef: $baseOrderRef
            );
            $seq++;
        }

        return $results;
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
            sessionId: $sessionRaw !== '' ? $sessionRaw : null,
            lineNo: 1,
            parentOrderRef: $orderRef
        );
    }
}
