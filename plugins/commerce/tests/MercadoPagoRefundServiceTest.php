<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\tests;

use DomainSystem\Core\Contracts\RequestInterface;
use DomainSystem\Core\Events\EventDispatcher;
use DomainSystem\Plugins\commerce\Contracts\PaymentGatewayInterface;
use DomainSystem\Plugins\commerce\DTO\PaymentResult;
use DomainSystem\Plugins\commerce\Repositories\PdoOrderRepository;
use DomainSystem\Plugins\commerce\Repositories\PdoRefundRepository;
use DomainSystem\Plugins\commerce\Services\Gateways\MercadoPagoGateway;
use DomainSystem\Plugins\commerce\Services\PaymentGatewayRegistry;
use DomainSystem\Plugins\commerce\Services\PaymentRefundService;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MercadoPagoRefundServiceTest extends TestCase
{
    private function createRepos(): array
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $orderRepo = new PdoOrderRepository($pdo);
        $orderRepo->ensureTable();
        $refundRepo = new PdoRefundRepository($pdo);
        $refundRepo->ensureTable();
        return [$pdo, $orderRepo, $refundRepo];
    }

    public function testFullRefundApprovedMarksOrderRefundedAndDispatchesEvent(): void
    {
        [, $orderRepo, $refundRepo] = $this->createRepos();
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
                return ['id' => 99887766, 'status' => 'approved', 'amount' => 45.00];
            }
        };

        $registry = new PaymentGatewayRegistry();
        $registry->register($mpGateway);

        $dispatched = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener('payment.refunded', static function (array $p) use (&$dispatched): void {
            $dispatched[] = $p;
        });

        $svc = new PaymentRefundService($orderRepo, $registry, $dispatcher, $refundRepo);
        $res = $svc->refundOrder($orderRef, null, 'produto_danificado');

        $this->assertTrue($res['success']);
        $this->assertSame('approved', $res['status']);
        $this->assertFalse($res['is_partial']);
        $this->assertSame('99887766', $res['refund_id']);
        $this->assertEqualsWithDelta(45.00, $res['amount'], 0.001);
        $this->assertStringContainsString('/v1/payments/192812135019/refunds', $captured['url']);
        $this->assertSame([], $captured['data']);

        $updated = $orderRepo->findByOrderRef($orderRef);
        $this->assertSame('refunded', $updated['status']);
        $this->assertCount(1, $dispatched);
    }

    public function testPendingRefundDoesNotMarkOrderRefundedUntilReconciled(): void
    {
        [, $orderRepo, $refundRepo] = $this->createRepos();
        $orderRef = 'ORD_MP_REFUND_PENDING_01';
        $orderRepo->createOrder([
            'user_id'        => 8,
            'item_type'      => 'dropship_product',
            'item_id'        => 105,
            'total'          => 120.00,
            'status'         => 'paid',
            'gateway'        => 'mercadopago',
            'payment_method' => 'credit_card',
            'order_ref'      => $orderRef,
            'transaction_id' => '192812135099',
        ]);

        $phase = 'pending';
        $mpGateway = new class('APP_USR-live-token', 'APP_USR-pub', null, $phase) extends MercadoPagoGateway {
            public string $phase;
            public function __construct(string $t, string $p, $s, string &$phase)
            {
                parent::__construct($t, $p, $s);
                $this->phase = &$phase;
            }
            protected function sendHttpRequest(string $method, string $url, array $data = []): array
            {
                return [
                    'id'     => 55443322,
                    'status' => $this->phase,
                    'amount' => 120.00,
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

        $svc = new PaymentRefundService($orderRepo, $registry, $dispatcher, $refundRepo);
        $res = $svc->refundOrder($orderRef, null, 'arrependimento');

        $this->assertTrue($res['success']);
        $this->assertSame('pending', $res['status']);
        // CRÍTICO P0: pedido NÃO pode ser marcado como refunded nem disparar payment.refunded enquanto pending!
        $this->assertSame('paid', $orderRepo->findByOrderRef($orderRef)['status']);
        $this->assertCount(0, $dispatched);

        // Reconciliação quando Mercado Pago confirma `approved`
        $phase = 'approved';
        $rec = $svc->reconcilePendingRefunds(10);
        $this->assertSame(1, $rec['checked']);
        $this->assertSame(1, $rec['approved']);
        $this->assertSame('refunded', $orderRepo->findByOrderRef($orderRef)['status']);
        $this->assertCount(1, $dispatched);
    }

    public function testSuccessivePartialRefundsNeverExceedPaidTotalAndDoubleClickIsIdempotent(): void
    {
        [, $orderRepo, $refundRepo] = $this->createRepos();
        $orderRef = 'ORD_MP_PARTIAL_LEDGER_01';
        $orderRepo->createOrder([
            'user_id'        => 9,
            'item_type'      => 'dropship_product',
            'item_id'        => 106,
            'total'          => 200.00,
            'status'         => 'paid',
            'gateway'        => 'mercadopago',
            'payment_method' => 'pix',
            'order_ref'      => $orderRef,
            'transaction_id' => '192812135100',
        ]);

        $calls = 0;
        $mpGateway = new class('APP_USR-live-token', 'APP_USR-pub', null, $calls) extends MercadoPagoGateway {
            public int $calls;
            public function __construct(string $t, string $p, $s, int &$calls)
            {
                parent::__construct($t, $p, $s);
                $this->calls = &$calls;
            }
            protected function sendHttpRequest(string $method, string $url, array $data = []): array
            {
                $this->calls++;
                return ['id' => 7000 + $this->calls, 'status' => 'approved', 'amount' => (float)($data['amount'] ?? 200.00)];
            }
        };

        $registry = new PaymentGatewayRegistry();
        $registry->register($mpGateway);
        $svc = new PaymentRefundService($orderRepo, $registry, null, $refundRepo);

        // 1º parcial: R$ 100 com chave idempotente explícita
        $r1 = $svc->refundOrder($orderRef, 100.00, 'parcial_1', 'idem_click_1');
        $this->assertTrue($r1['success']);
        $this->assertSame('approved', $r1['status']);
        $this->assertSame(1, $calls);
        $this->assertSame('paid', $orderRepo->findByOrderRef($orderRef)['status']);

        // Duplo clique com mesma chave idempotente -> NÃO chama gateway novamente!
        $dup = $svc->refundOrder($orderRef, 100.00, 'parcial_1', 'idem_click_1');
        $this->assertTrue($dup['duplicate']);
        $this->assertSame(1, $calls);

        // 2º parcial legítimo: mais R$ 100 -> soma 200, completa pedido como refunded
        $r2 = $svc->refundOrder($orderRef, 100.00, 'parcial_2', 'idem_click_2');
        $this->assertTrue($r2['success']);
        $this->assertSame(2, $calls);
        $this->assertSame('refunded', $orderRepo->findByOrderRef($orderRef)['status']);

        // 3º parcial: tentativa de ultrapassar R$ 200 -> bloqueado!
        $r3 = $svc->refundOrder($orderRef, 100.00, 'parcial_3', 'idem_click_3');
        $this->assertFalse($r3['success']);
        $this->assertSame('rejected', $r3['status']);
        $this->assertSame(2, $calls);
    }

    public function testMultiItemCartLineRefundNeverRefundsWholeCart(): void
    {
        [, $orderRepo, $refundRepo] = $this->createRepos();
        $orderRef = 'ORD_CART_MULTI_01';
        $orderRepo->createOrder([
            'user_id'        => 10,
            'item_type'      => 'dropship_product',
            'item_id'        => 10,
            'total'          => 250.00,
            'status'         => 'paid',
            'gateway'        => 'mercadopago',
            'payment_method' => 'pix',
            'order_ref'      => $orderRef,
            'transaction_id' => '192812135250',
            'items'          => [
                ['line_no' => 1, 'item_type' => 'dropship_product', 'item_id' => 10, 'title' => 'Produto A', 'quantity' => 1, 'unit_price' => 100.00, 'subtotal' => 100.00],
                ['line_no' => 2, 'item_type' => 'dropship_product', 'item_id' => 11, 'title' => 'Produto B', 'quantity' => 1, 'unit_price' => 150.00, 'subtotal' => 150.00],
            ],
        ]);

        $sentPayload = null;
        $mpGateway = new class('APP_USR-live-token', 'APP_USR-pub', null, $sentPayload) extends MercadoPagoGateway {
            public mixed $sent;
            public function __construct(string $t, string $p, $s, mixed &$sent)
            {
                parent::__construct($t, $p, $s);
                $this->sent = &$sent;
            }
            protected function sendHttpRequest(string $method, string $url, array $data = []): array
            {
                $this->sent = $data;
                return ['id' => 881122, 'status' => 'approved', 'amount' => (float)($data['amount'] ?? 250.00)];
            }
        };

        $registry = new PaymentGatewayRegistry();
        $registry->register($mpGateway);
        $svc = new PaymentRefundService($orderRepo, $registry, null, $refundRepo);

        // Deixar $amount = null na linha -L1 DEVE estornar APENAS R$ 100,00 (subtotal da linha 1), NUNCA R$ 250,00!
        $res = $svc->refundOrder($orderRef . '-L1', null, 'produto_a_danificado');

        $this->assertTrue($res['success']);
        $this->assertTrue($res['is_partial']);
        $this->assertSame($orderRef . '-L1', $res['line_ref']);
        $this->assertEqualsWithDelta(100.00, $res['amount'], 0.001);
        $this->assertSame(['amount' => 100.0], $sentPayload);
        $this->assertSame('paid', $orderRepo->findByOrderRef($orderRef)['status']);

        // Tentar estornar linha 1 novamente deve ser bloqueado (saldo da linha 1 = R$ 0,00)
        $resAgain = $svc->refundOrder($orderRef . '-L1', null, 'duplicado_linha_1');
        $this->assertFalse($resAgain['success']);
        $this->assertSame('rejected', $resAgain['status']);
    }

    public function testNonRefundableGatewayAndGatewayFailureAreHandledCleanly(): void
    {
        [, $orderRepo, $refundRepo] = $this->createRepos();
        $orderRepo->createOrder([
            'user_id'        => 11,
            'item_type'      => 'dropship_product',
            'item_id'        => 12,
            'total'          => 50.00,
            'status'         => 'paid',
            'gateway'        => 'legacy_gw',
            'payment_method' => 'pix',
            'order_ref'      => 'ORD_NOREFUND_GW',
            'transaction_id' => 'TX_123',
        ]);
        $orderRepo->createOrder([
            'user_id'        => 11,
            'item_type'      => 'dropship_product',
            'item_id'        => 13,
            'total'          => 50.00,
            'status'         => 'paid',
            'gateway'        => 'mercadopago',
            'payment_method' => 'pix',
            'order_ref'      => 'ORD_GW_FAIL',
            'transaction_id' => 'TX_456',
        ]);

        $nonRefundable = new class implements PaymentGatewayInterface {
            public function getId(): string { return 'legacy_gw'; }
            public function getTitle(): string { return 'Legacy'; }
            public function isConfigured(): bool { return true; }
            public function processPayment(array $orderData, array $paymentInput): PaymentResult { return PaymentResult::failure('x', 'x'); }
            public function handleWebhook(RequestInterface $request): ?array { return null; }
        };

        $failingMp = new class('APP_USR-live-token', 'APP_USR-pub') extends MercadoPagoGateway {
            protected function sendHttpRequest(string $method, string $url, array $data = []): array
            {
                throw new RuntimeException('Timeout 504 Mercado Pago');
            }
        };

        $registry = new PaymentGatewayRegistry();
        $registry->register($nonRefundable);
        $registry->register($failingMp);
        $svc = new PaymentRefundService($orderRepo, $registry, null, $refundRepo);

        // 1. Gateway sem RefundablePaymentGatewayInterface
        $r1 = $svc->refundOrder('ORD_NOREFUND_GW', 50.00);
        $this->assertFalse($r1['success']);
        $this->assertSame('failed', $r1['status']);
        $this->assertStringContainsString('não implementa estorno automático', $r1['message']);

        // 2. Falha de comunicação com gateway libera saldo no ledger
        $r2 = $svc->refundOrder('ORD_GW_FAIL', 50.00);
        $this->assertFalse($r2['success']);
        $this->assertSame('failed', $r2['status']);
        $orderRow = $orderRepo->findByOrderRef('ORD_GW_FAIL');
        $this->assertEqualsWithDelta(0.0, $refundRepo->sumCommittedByOrder((int)$orderRow['id']), 0.001);
    }
}
