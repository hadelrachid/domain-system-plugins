<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\tests;

use DomainSystem\Plugins\domain_drop\DTO\PaymentApprovedPayload;
use PHPUnit\Framework\TestCase;

final class MultiItemFulfillmentTest extends TestCase
{
    public function testSingleItemPayloadKeepsOriginalOrderRefForBackwardCompatibility(): void
    {
        $lines = PaymentApprovedPayload::fromArrayToLines([
            'payload_version' => 2,
            'order_ref'       => 'ORD_SINGLE_01',
            'user_id'         => 5,
            'item_type'       => 'dropship_product',
            'item_id'         => 10,
            'total'           => 149.90,
            'items'           => [
                [
                    'line_no'    => 1,
                    'item_type'  => 'dropship_product',
                    'item_id'    => 10,
                    'sku'        => 'SKU-10',
                    'quantity'   => 1,
                    'unit_price' => 149.90,
                    'subtotal'   => 149.90,
                ],
            ],
        ]);

        $this->assertCount(1, $lines);
        $this->assertSame('ORD_SINGLE_01', $lines[0]->orderRef);
        $this->assertSame('ORD_SINGLE_01', $lines[0]->parentOrderRef);
        $this->assertSame(1, $lines[0]->lineNo);
        $this->assertSame(149.90, $lines[0]->total);
    }

    public function testMultiItemCartPayloadSplitsIntoPerLineSupplierOrdersAndIgnoresCourses(): void
    {
        $lines = PaymentApprovedPayload::fromArrayToLines([
            'payload_version' => 2,
            'order_ref'       => 'ORD_MULTI_77',
            'user_id'         => 8,
            'item_type'       => 'dropship_product',
            'item_id'         => 10,
            'total'           => 447.00,
            'customer_name'   => 'Carlos',
            'customer_email'  => 'carlos@teste.com',
            'items'           => [
                [
                    'line_no'    => 1,
                    'item_type'  => 'dropship_product',
                    'item_id'    => 10,
                    'sku'        => 'PRETO-M',
                    'quantity'   => 1,
                    'unit_price' => 150.00,
                    'subtotal'   => 150.00,
                ],
                [
                    'line_no'    => 2,
                    'item_type'  => 'course',
                    'item_id'    => 3,
                    'sku'        => '',
                    'quantity'   => 1,
                    'unit_price' => 197.00,
                    'subtotal'   => 197.00,
                ],
                [
                    'line_no'    => 3,
                    'item_type'  => 'dropship_product',
                    'item_id'    => 22,
                    'sku'        => 'AZUL-G',
                    'quantity'   => 2,
                    'unit_price' => 50.00,
                    'subtotal'   => 100.00,
                ],
            ],
        ]);

        $this->assertCount(2, $lines);

        $this->assertSame('ORD_MULTI_77-L1', $lines[0]->orderRef);
        $this->assertSame('ORD_MULTI_77', $lines[0]->parentOrderRef);
        $this->assertSame(1, $lines[0]->lineNo);
        $this->assertSame(10, $lines[0]->itemId);
        $this->assertSame('PRETO-M', $lines[0]->sku);
        $this->assertSame(150.00, $lines[0]->total);

        $this->assertSame('ORD_MULTI_77-L3', $lines[1]->orderRef);
        $this->assertSame('ORD_MULTI_77', $lines[1]->parentOrderRef);
        $this->assertSame(3, $lines[1]->lineNo);
        $this->assertSame(22, $lines[1]->itemId);
        $this->assertSame('AZUL-G', $lines[1]->sku);
        $this->assertSame(2, $lines[1]->quantity);
        $this->assertSame(100.00, $lines[1]->total);
    }

    public function testFindByParentOrderRefMatchesAllChildLinesForRefundWithoutFalsePositives(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $repo = new \DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipOrderRepository($pdo);

        foreach (['ORD_REFUND_9-L1', 'ORD_REFUND_9-L2', 'ORD_REFUND_99-L1'] as $ref) {
            $repo->create([
                'order_ref'      => $ref,
                'customer_name'  => 'Cliente',
                'customer_email' => 'cliente@teste.com',
                'status'         => 'paid',
                'total_paid_brl' => 100.00,
            ]);
        }

        $matches = $repo->findByParentOrderRef('ORD_REFUND_9');
        $refs = array_column($matches, 'order_ref');
        $this->assertSame(['ORD_REFUND_9-L1', 'ORD_REFUND_9-L2'], $refs);
    }
}
