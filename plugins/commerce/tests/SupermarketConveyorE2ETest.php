<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\tests;

use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Plugins\commerce\Contracts\CommerceSettingsInterface;
use DomainSystem\Plugins\commerce\Contracts\PaymentGatewayInterface;
use DomainSystem\Plugins\commerce\Contracts\PaymentGatewayRegistryInterface;
use DomainSystem\Plugins\commerce\Contracts\PurchasableItemInterface;
use DomainSystem\Plugins\commerce\Contracts\PurchasableItemResolverInterface;
use DomainSystem\Plugins\commerce\Contracts\SellerAwarePurchasableInterface;
use DomainSystem\Plugins\commerce\Controllers\CartController;
use DomainSystem\Plugins\commerce\Controllers\CheckoutController;
use DomainSystem\Plugins\commerce\DTO\PaymentResult;
use DomainSystem\Plugins\commerce\Repositories\PdoCartEventRepository;
use DomainSystem\Plugins\commerce\Repositories\PdoCartRepository;
use DomainSystem\Plugins\commerce\Repositories\PdoOrderRepository;
use DomainSystem\Plugins\commerce\Services\AbstractCartContainer;
use DomainSystem\Plugins\commerce\Services\CartCheckoutValidator;
use DomainSystem\Plugins\commerce\Services\MerchantEmailAlertService;
use DomainSystem\Plugins\commerce\Services\PaymentApprovalCoordinator;
use DomainSystem\Plugins\commerce\Services\ShoppingCartService;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Teste E2E completo da Esteira de Compra (Supermercado -> Carrinho -> Pagamento -> Recibo & Cópia Lojista).
 */
final class SupermarketConveyorE2ETest extends TestCase
{
    public function testCompleteSupermarketConveyorFlowFromGuestCartToPaidOrderAndMerchantCopy(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $orderRepo = new PdoOrderRepository($pdo, true);
        $cartRepo = new PdoCartRepository($pdo, true);
        $eventRepo = new PdoCartEventRepository($pdo, true);

        $store = [];
        $session = $this->createMock(SessionManagerInterface::class);
        $session->method('getCsrfToken')->willReturn('csrf_e2e_ok');
        $session->method('get')->willReturnCallback(static function (string $k, mixed $d = null) use (&$store): mixed {
            return $store[$k] ?? $d;
        });
        $session->method('set')->willReturnCallback(static function (string $k, mixed $v) use (&$store): void {
            $store[$k] = $v;
        });

        $item1 = $this->createMockForIntersectionOfInterfaces([
            PurchasableItemInterface::class,
            SellerAwarePurchasableInterface::class,
        ]);
        $item1->method('getId')->willReturn(501);
        $item1->method('getItemType')->willReturn('dropship_product');
        $item1->method('getTitle')->willReturn('Secador Profissional Brushless');
        $item1->method('getPrice')->willReturn(189.90);
        $item1->method('isAvailable')->willReturn(true);
        $item1->method('getThumbnailUrl')->willReturn('https://cdn.test/501.jpg');
        $item1->method('getSellerInfo')->willReturn(['store_name' => 'Distribuidor BR #1', 'ship_from' => 'BR']);

        $item2 = $this->createMockForIntersectionOfInterfaces([
            PurchasableItemInterface::class,
            SellerAwarePurchasableInterface::class,
        ]);
        $item2->method('getId')->willReturn(502);
        $item2->method('getItemType')->willReturn('dropship_product');
        $item2->method('getTitle')->willReturn('Escova Secadora 5 em 1');
        $item2->method('getPrice')->willReturn(120.10);
        $item2->method('isAvailable')->willReturn(true);
        $item2->method('getThumbnailUrl')->willReturn('https://cdn.test/502.jpg');
        $item2->method('getSellerInfo')->willReturn(['store_name' => 'Distribuidor BR #2', 'ship_from' => 'BR']);

        $resolver = $this->createMock(PurchasableItemResolverInterface::class);
        $resolver->method('resolve')->willReturnCallback(static fn (string $t, int $id) => match ($id) {
            501 => $item1,
            502 => $item2,
            default => null,
        });

        $merchantEmailsSent = [];
        $settings = $this->createMock(CommerceSettingsInterface::class);
        $settings->method('get')->willReturnCallback(static fn (string $k, mixed $d = null): mixed => match ($k) {
            'merchant_alert_enabled'     => true,
            'merchant_alert_emails'      => 'contato@rachidd.com',
            'merchant_alert_on_approved' => true,
            'merchant_alert_on_attempt'  => true,
            'mercadopago_enabled'        => true,
            default                      => $d,
        });
        $settings->method('all')->willReturn(['mercadopago_enabled' => true]);

        $alertService = new MerchantEmailAlertService(
            settings: $settings,
            orderRepo: $orderRepo,
            smtpTransport: static function (string $to, string $subject, string $html) use (&$merchantEmailsSent): void {
                $merchantEmailsSent[] = ['to' => $to, 'subject' => $subject, 'html' => $html];
            }
        );

        $dispatchedEvents = [];
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(
            static function (string $event, mixed $payload) use (&$dispatchedEvents, $alertService): void {
                $dispatchedEvents[] = ['event' => $event, 'payload' => $payload];
                if ($event === 'payment.approved' && is_array($payload)) {
                    $alertService->notifyPaymentApproved($payload);
                }
            }
        );

        $capturedGatewayOrderData = [];
        $gateway = $this->createMock(PaymentGatewayInterface::class);
        $gateway->method('getId')->willReturn('mercadopago');
        $gateway->method('isConfigured')->willReturn(true);
        $gateway->method('processPayment')->willReturnCallback(
            static function (array $orderData, array $paymentInput) use (&$capturedGatewayOrderData): PaymentResult {
                $capturedGatewayOrderData = $orderData;
                return PaymentResult::pendingPix(
                    orderRef: (string)$orderData['order_ref'],
                    pixCopiaECola: '00020126580014br.gov.bcb.pix.E2E_CODE',
                    pixQrCode: 'https://api.qrserver.com/v1/create-qr-code/?data=E2E_PIX',
                    transactionId: 'MP_E2E_9001'
                );
            }
        );

        $registry = $this->createMock(PaymentGatewayRegistryInterface::class);
        $registry->method('get')->with('mercadopago')->willReturn($gateway);
        $registry->method('getAll')->willReturn([$gateway]);

        $cartService = new ShoppingCartService($cartRepo, $eventRepo, $dispatcher);
        $approvalCoordinator = new PaymentApprovalCoordinator($orderRepo, $dispatcher);

        $cartController = new CartController(
            session: $session,
            cartService: $cartService,
            validator: new CartCheckoutValidator($resolver),
            itemResolver: $resolver,
            orderRepo: $orderRepo,
            gatewayRegistry: $registry,
            approvalCoordinator: $approvalCoordinator,
            alertService: $alertService,
            settings: $settings,
            dispatcher: $dispatcher
        );

        // 1. Cliente anônimo coloca Produto 1 e Produto 2 na esteira do carrinho
        $r1 = $cartController->addItem(new Request([], [
            'csrf_token' => 'csrf_e2e_ok',
            'item_type'  => 'dropship_product',
            'item_id'    => 501,
            'quantity'   => 1,
        ]));
        $this->assertSame(200, $r1->getStatusCode());

        $r2 = $cartController->addItem(new Request([], [
            'csrf_token' => 'csrf_e2e_ok',
            'item_type'  => 'dropship_product',
            'item_id'    => 502,
            'sku'        => 'AZUL',
            'quantity'   => 1,
        ]));
        $this->assertSame(200, $r2->getStatusCode());

        // 2. Validação exige CSRF
        $badVal = $cartController->validateCart(new Request([], []));
        $this->assertSame(403, $badVal->getStatusCode());

        $okVal = $cartController->validateCart(new Request([], ['csrf_token' => 'csrf_e2e_ok']));
        $this->assertSame(200, $okVal->getStatusCode());
        $valData = json_decode((string)$okVal->getContent(), true);
        $this->assertSame(310.00, (float)$valData['validation']['total']);

        // 3. Cliente faz login -> carrinho anônimo é mesclado automaticamente na conta
        $store['customer_id'] = 88;
        $store['customer_name'] = 'Carlos E2E';
        $store['customer_email'] = 'carlos@cliente.test';

        // 4. Cliente finaliza checkout no container de pagamento (PIX)
        $procRes = $cartController->processCartCheckout(new Request([], [
            'csrf_token'      => 'csrf_e2e_ok',
            'gateway'         => 'mercadopago',
            'payment_method'  => 'pix',
            'customer_name'   => 'Carlos E2E',
            'customer_email'  => 'carlos@cliente.test',
            'customer_cpf'    => '12345678901',
            'customer_phone'  => '11999887766',
            'shipping_zip'          => '01310100',
            'shipping_street'       => 'Av Paulista',
            'shipping_number'       => '1500',
            'shipping_neighborhood' => 'Bela Vista',
            'shipping_city'         => 'São Paulo',
            'shipping_state'        => 'SP',
        ]));

        $this->assertSame(200, $procRes->getStatusCode());
        $procData = json_decode((string)$procRes->getContent(), true);
        $orderRef = (string)$procData['order_ref'];

        // Garante que o gateway recebeu item_type, item_id e is_cart=true (evita redirect para /checkout/curso/0)
        $this->assertSame('dropship_product', $capturedGatewayOrderData['item_type'] ?? null);
        $this->assertSame(501, $capturedGatewayOrderData['item_id'] ?? null);
        $this->assertTrue((bool)($capturedGatewayOrderData['is_cart'] ?? false));

        // 5. Confirma que o QR Code PIX ficou persistido no banco (sobrevive a F5 / troca de dispositivo)
        $pendingOrder = $orderRepo->findByOrderRef($orderRef);
        $this->assertNotNull($pendingOrder);
        $this->assertSame('pending', $pendingOrder['status']);
        $this->assertSame(310.00, (float)$pendingOrder['total']);
        $savedMeta = json_decode((string)$pendingOrder['metadata_json'], true);
        $this->assertSame('00020126580014br.gov.bcb.pix.E2E_CODE', $savedMeta['pending_payment']['pix_copia_e_cola'] ?? null);

        // 6. Simula abertura de /checkout/sucesso/{orderRef} sem a chave de sessão do PIX (somente banco!)
        unset($store['commerce_pending_payment_' . $orderRef]);
        $checkoutController = new CheckoutController(
            session: $session,
            orderRepo: $orderRepo,
            gatewayRegistry: $registry,
            dispatcher: $dispatcher,
            itemResolver: $resolver,
            approvalCoordinator: $approvalCoordinator
        );
        $successRes = $checkoutController->orderSuccess(new Request([], []), $orderRef);
        $this->assertSame(200, $successRes->getStatusCode());
        $this->assertStringContainsString('00020126580014br.gov.bcb.pix.E2E_CODE', (string)$successRes->getContent());

        // 7. Pagamento aprovado via PaymentApprovalCoordinator -> dispara payment.approved v2 e envia cópia para contato@rachidd.com
        $approval = $approvalCoordinator->approve($pendingOrder, 'MP_E2E_9001');
        $this->assertSame('approved', $approval['outcome']);

        $paidOrder = $orderRepo->findByOrderRef($orderRef);
        $this->assertSame('paid', $paidOrder['status']);
        $this->assertSame('done', $paidOrder['fulfillment_status']);

        // Verifica e-mail de cópia para o dono da loja (contato@rachidd.com) com ambos os itens
        $approvedEmails = array_values(array_filter(
            $merchantEmailsSent,
            static fn (array $m): bool => $m['to'] === 'contato@rachidd.com' && str_contains($m['html'], 'Secador Profissional Brushless') && str_contains($m['html'], 'Escova Secadora 5 em 1')
        ));
        $this->assertNotEmpty($approvedEmails, 'Cópia do recibo aprovado deve ser enviada para contato@rachidd.com com todos os itens.');

        // 8. Verifica trilha comportamental do carrinho registrada para o cliente (base do E-mail Marketing)
        $userHistory = $cartService->getUserHistory(88, 20);
        $eventTypes = array_column($userHistory, 'event_type');
        $this->assertContains(AbstractCartContainer::EVENT_CART_MERGED, $eventTypes);
        $this->assertContains(AbstractCartContainer::EVENT_CART_CONVERTED, $eventTypes);
    }

    public function testCreateOrderRollsBackAtomicallyWhenSavingOrderItemFails(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $orderRepo = new PdoOrderRepository($pdo, true);

        // Duplicidade de line_no (1 e 1) viola uq_commerce_order_line e força falha na 2ª linha
        try {
            $orderRepo->createOrder([
                'user_id'        => 10,
                'item_type'      => 'dropship_product',
                'item_id'        => 501,
                'total'          => 200.00,
                'status'         => 'pending',
                'gateway'        => 'mercadopago',
                'payment_method' => 'pix',
                'order_ref'      => 'ORD_ROLLBACK_TEST_1',
                'items'          => [
                    ['line_no' => 1, 'item_type' => 'dropship_product', 'item_id' => 501, 'title' => 'Item 1', 'quantity' => 1, 'unit_price' => 100.00],
                    ['line_no' => 1, 'item_type' => 'dropship_product', 'item_id' => 502, 'title' => 'Item 2', 'quantity' => 1, 'unit_price' => 100.00],
                ],
            ]);
            $this->fail('Esperava exceção de integridade ao gravar line_no duplicado.');
        } catch (\Throwable $e) {
            // Rollback deve ter removido também o cabeçalho de commerce_orders (zero pedido órfão)
            $this->assertNull($orderRepo->findByOrderRef('ORD_ROLLBACK_TEST_1'));
        }
    }
}
