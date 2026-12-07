<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\tests;

use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Plugins\commerce\Contracts\PaymentGatewayRegistryInterface;
use DomainSystem\Plugins\commerce\Controllers\CheckoutController;
use DomainSystem\Plugins\commerce\Repositories\PdoOrderRepository;
use DomainSystem\Plugins\commerce\Services\Gateways\InfinitePayGateway;
use DomainSystem\Plugins\commerce\Services\PaymentApprovalCoordinator;
use PDO;
use PHPUnit\Framework\TestCase;

final class InfinitePayGatewayTest extends TestCase
{
    public function testHandleStrippingConfigurationAndMultiItemCheckoutLinkInCents(): void
    {
        $capturedUrl = '';
        $capturedHeaders = [];
        $capturedPayload = [];

        $httpClient = static function (string $url, array $headers, array $payload) use (&$capturedUrl, &$capturedHeaders, &$capturedPayload): array {
            $capturedUrl = $url;
            $capturedHeaders = $headers;
            $capturedPayload = $payload;
            return [
                'status' => 200,
                'body'   => json_encode([
                    'url'  => 'https://checkout.infinitepay.io/sualoja/abc123',
                    'slug' => 'abc123',
                ]),
                'error'  => null,
            ];
        };

        $gw = new InfinitePayGateway(
            handle: '$sualoja',
            apiKey: 'inchk_secret_test',
            httpClient: $httpClient
        );

        $this->assertTrue($gw->isConfigured());
        $this->assertSame('infinitepay', $gw->getId());
        $this->assertSame('sualoja', $gw->getHandle());

        $result = $gw->processPayment([
            'order_ref'      => 'ORD_INF_001',
            'total'          => 245.50,
            'payer_name'     => 'Maria Silva',
            'payer_email'    => 'maria@teste.com',
            'customer_phone' => '(11) 99988-7766',
            'items'          => [
                ['title' => 'Relógio Solar', 'sku' => 'PRETO', 'quantity' => 1, 'unit_price' => 120.00],
                ['title' => 'Pulseira Aço', 'sku' => 'PRATA', 'quantity' => 2, 'unit_price' => 50.00],
            ],
        ], ['method' => 'checkout_link']);

        $this->assertTrue($result->success);
        $this->assertSame('pending', $result->status);
        $this->assertSame('https://checkout.infinitepay.io/sualoja/abc123', $result->redirectUrl);
        $this->assertSame('abc123', $result->transactionId);
        $this->assertSame('https://api.checkout.infinitepay.io/links', $capturedUrl);
        $this->assertContains('X-Api-Key: inchk_secret_test', $capturedHeaders);
        $this->assertSame('sualoja', $capturedPayload['handle']);
        $this->assertSame('ORD_INF_001', $capturedPayload['order_nsu']);
        // 12000 + 2*5000 + 2550 (frete) = 24550 centavos
        $this->assertCount(3, $capturedPayload['items']);
        $this->assertSame(12000, $capturedPayload['items'][0]['price']);
        $this->assertSame(5000, $capturedPayload['items'][1]['price']);
        $this->assertSame(2550, $capturedPayload['items'][2]['price']);
        $this->assertSame('+5511999887766', $capturedPayload['customer']['phone_number']);
    }

    public function testWebhookRequiresActivePaymentCheckVerificationBeforeApproval(): void
    {
        $calls = 0;
        $paidFlag = false;

        $httpClient = static function (string $url, array $headers, array $payload) use (&$calls, &$paidFlag): array {
            $calls++;
            return [
                'status' => 200,
                'body'   => json_encode([
                    'paid'            => $paidFlag,
                    'order_nsu'       => $payload['order_nsu'],
                    'paid_amount'     => 19990,
                    'transaction_nsu' => 'INF_TX_777',
                    'capture_method'  => 'pix',
                ]),
                'error'  => null,
            ];
        };

        $gw = new InfinitePayGateway(handle: 'sualoja', httpClient: $httpClient);

        // 1. Webhook chega alegando paid, mas payment_check diz paid=false -> NÃO aprova
        $req1 = new Request([], ['order_nsu' => 'ORD_INF_SEC', 'event' => 'paid', 'transaction_nsu' => 'INF_TX_777']);
        $this->assertNull($gw->handleWebhook($req1));
        $this->assertSame(1, $calls);

        // 2. Agora payment_check confirma paid=true -> aprova com valor em reais
        $paidFlag = true;
        $verified = $gw->handleWebhook($req1);
        $this->assertIsArray($verified);
        $this->assertSame('approved', $verified['status']);
        $this->assertSame('ORD_INF_SEC', $verified['order_ref']);
        $this->assertSame('INF_TX_777', $verified['transaction_id']);
        $this->assertSame(199.90, (float)$verified['total']);

        // 3. Evento refunded retorna status refunded
        $reqRefund = new Request([], ['order_nsu' => 'ORD_INF_SEC', 'event' => 'refunded', 'transaction_nsu' => 'INF_TX_777']);
        $refunded = $gw->handleWebhook($reqRefund);
        $this->assertIsArray($refunded);
        $this->assertSame('refunded', $refunded['status']);
    }

    public function testCheckoutControllerInfinitePaySuccessApprovesViaCoordinator(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $orderRepo = new PdoOrderRepository($pdo, true);

        $orderRepo->createOrder([
            'user_id'        => 42,
            'item_type'      => 'dropship_product',
            'item_id'        => 10,
            'total'          => 150.00,
            'status'         => 'pending',
            'gateway'        => 'infinitepay',
            'payment_method' => 'checkout_link',
            'order_ref'      => 'ORD_INF_RET_1',
        ]);

        $gw = new InfinitePayGateway(
            handle: 'sualoja',
            httpClient: static fn (string $url, array $h, array $p): array => [
                'status' => 200,
                'body'   => json_encode([
                    'paid'            => true,
                    'order_nsu'       => 'ORD_INF_RET_1',
                    'paid_amount'     => 15000,
                    'transaction_nsu' => 'INF_TX_OK_1',
                ]),
                'error'  => null,
            ]
        );

        $registry = $this->createMock(PaymentGatewayRegistryInterface::class);
        $registry->method('get')->with('infinitepay')->willReturn($gw);

        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects($this->once())->method('dispatch')->with('payment.approved', $this->isType('array'));

        $session = $this->createMock(SessionManagerInterface::class);
        $controller = new CheckoutController(
            session: $session,
            orderRepo: $orderRepo,
            gatewayRegistry: $registry,
            dispatcher: $dispatcher,
            approvalCoordinator: new PaymentApprovalCoordinator($orderRepo, $dispatcher)
        );

        $res = $controller->infinitePaySuccess(new Request([
            'order_ref'       => 'ORD_INF_RET_1',
            'transaction_nsu' => 'INF_TX_OK_1',
        ], []));

        $this->assertSame(302, $res->getStatusCode());
        $this->assertStringContainsString('/checkout/sucesso/ORD_INF_RET_1?payment_status=approved&gateway=infinitepay', (string)$res->getHeader('Location'));

        $order = $orderRepo->findByOrderRef('ORD_INF_RET_1');
        $this->assertSame('paid', $order['status']);
        $this->assertSame('done', $order['fulfillment_status']);
        $this->assertSame('INF_TX_OK_1', $order['transaction_id']);
    }
}
