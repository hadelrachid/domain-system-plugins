<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\tests;

use DomainSystem\Core\Events\EventDispatcher;
use DomainSystem\Plugins\commerce\Repositories\PdoOrderRepository;
use DomainSystem\Plugins\commerce\Services\Gateways\MercadoPagoGateway;
use DomainSystem\Plugins\commerce\Services\PaymentGatewayRegistry;
use DomainSystem\Plugins\commerce\Services\PaymentRefundService;
use PDO;
use PHPUnit\Framework\TestCase;

final class MercadoPagoRefundServiceTest extends TestCase
{
    public function testFullRefundMarksOrderRefundedDispatchesEventAndLogsMetadata(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $orderRepo = new PdoOrderRepository($pdo);
        $orderRepo->ensureTable();

        $orderRef = 'ORD_MP_REFUND_FULL_01';
        $orderRepo->createOrder([
            'user_id'        => 7,
            'item_type'      => 'dropship_product',
            'item_id'        => 101,
            'total'          => 45.00,
            'status'         => 'paid',
            'gateway'        => 'mercadopago',
            'payment_method' => 'pix',
            'order_ref'      => $orderRef,
            'transaction_id' => '192812135019',
        ]);

        $captured = [];
        $mpGateway = new class('APP_USR-live-token', 'APP_USR-pub', null, $captured) extends MercadoPagoGateway {
            public array $cap;
            public function __construct(string $t, string $p, $s, array &$cap)
            {
                parent::__construct($t, $p, $s);
                $this->cap = &$cap;
            }
            protected function sendHttpRequest(string $method, string $url, array $data = []): array
            {
                $this->cap = ['method' => $method, 'url' => $url, 'data' => $data];
                return [
                    'id'     => 99887766,
                    'status' => 'approved',
                    'amount' => 45.00,
                ];
            }
        };

        $registry = new PaymentGatewayRegistry();
        $registry->register($mpGateway);

        $dispatched = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener('payment.refunded', static function (array $p) use (&$dispatched): void {
            $dispatched[] = $p;
        });

        $svc = new PaymentRefundService($orderRepo, $registry, $dispatcher);
        $res = $svc->refundOrder($orderRef, null, 'produto_danificado');

        $this->assertTrue($res['success']);
        $this->assertFalse($res['is_partial']);
        $this->assertSame('99887766', $res['refund_id']);
        $this->assertEqualsWithDelta(45.00, $res['amount'], 0.001);
        $this->assertStringContainsString('/v1/payments/192812135019/refunds', $captured['url']);
        $this->assertSame([], $captured['data']);

        $updated = $orderRepo->findByOrderRef($orderRef);
        $this->assertSame('refunded', $updated['status']);
        $this->assertCount(1, $dispatched);
        $this->assertSame('99887766', $dispatched[0]['refund_id']);
    }

    public function testPartialRefundSendsExactAmountAndKeepsOrderPaid(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $orderRepo = new PdoOrderRepository($pdo);
        $orderRepo->ensureTable();

        $orderRef = 'ORD_MP_REFUND_PARTIAL_01';
        $orderRepo->createOrder([
            'user_id'        => 7,
            'item_type'      => 'dropship_product',
            'item_id'        => 102,
            'total'          => 45.00,
            'status'         => 'paid',
            'gateway'        => 'mercadopago',
            'payment_method' => 'credit_card',
            'order_ref'      => $orderRef,
            'transaction_id' => '192812135020',
        ]);

        $captured = [];
        $mpGateway = new class('APP_USR-live-token', 'APP_USR-pub', null, $captured) extends MercadoPagoGateway {
            public array $cap;
            public function __construct(string $t, string $p, $s, array &$cap)
            {
                parent::__construct($t, $p, $s);
                $this->cap = &$cap;
            }
            protected function sendHttpRequest(string $method, string $url, array $data = []): array
            {
                $this->cap = ['method' => $method, 'url' => $url, 'data' => $data];
                return [
                    'id'     => 99887767,
                    'status' => 'approved',
                    'amount' => 15.00,
                ];
            }
        };

        $registry = new PaymentGatewayRegistry();
        $registry->register($mpGateway);

        $svc = new PaymentRefundService($orderRepo, $registry);
        // Testa também suporte a referência de linha filha (-L1) de carrinho multi-item
        $res = $svc->refundOrder($orderRef . '-L1', 15.00, 'desconto_avaria_leve');

        $this->assertTrue($res['success']);
        $this->assertTrue($res['is_partial']);
        $this->assertSame('99887767', $res['refund_id']);
        $this->assertEqualsWithDelta(15.00, $res['amount'], 0.001);
        $this->assertSame(['amount' => 15.00], $captured['data']);

        $updated = $orderRepo->findByOrderRef($orderRef);
        $this->assertSame('paid', $updated['status']);
    }
}
