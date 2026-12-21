<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\tests;

use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Plugins\commerce\Contracts\PaymentGatewayInterface;
use DomainSystem\Plugins\commerce\Contracts\PaymentGatewayRegistryInterface;
use DomainSystem\Plugins\commerce\Contracts\PurchasableItemInterface;
use DomainSystem\Plugins\commerce\Contracts\PurchasableItemResolverInterface;
use DomainSystem\Plugins\commerce\Controllers\CartController;
use DomainSystem\Plugins\commerce\DTO\PaymentResult;
use DomainSystem\Plugins\commerce\Repositories\PdoCartRepository;
use DomainSystem\Plugins\commerce\Repositories\PdoOrderRepository;
use DomainSystem\Plugins\commerce\Services\CartCheckoutValidator;
use DomainSystem\Plugins\commerce\Services\PaymentApprovalCoordinator;
use DomainSystem\Plugins\commerce\Services\ShoppingCartService;
use PDO;
use PHPUnit\Framework\TestCase;

final class CartControllerTest extends TestCase
{
    private function makePdo(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    }

    private function makeSession(int $userId = 21): SessionManagerInterface
    {
        $store = ['user_id' => $userId, 'user_name' => 'Ana', 'user_email' => 'ana@teste.com'];
        $session = $this->createMock(SessionManagerInterface::class);
        $session->method('getCsrfToken')->willReturn('csrf_cart_ok');
        $session->method('get')->willReturnCallback(static function (string $k, mixed $d = null) use (&$store): mixed {
            return $store[$k] ?? $d;
        });
        $session->method('set')->willReturnCallback(static function (string $k, mixed $v) use (&$store): void {
            $store[$k] = $v;
        });
        return $session;
    }

    private function makePurchasable(int $id, string $type, string $title, float $price): PurchasableItemInterface
    {
        $item = $this->createMock(PurchasableItemInterface::class);
        $item->method('getId')->willReturn($id);
        $item->method('getItemType')->willReturn($type);
        $item->method('getTitle')->willReturn($title);
        $item->method('getPrice')->willReturn($price);
        $item->method('isAvailable')->willReturn(true);
        $item->method('getThumbnailUrl')->willReturn('https://cdn.test/' . $id . '.jpg');
        return $item;
    }

    public function testAddItemChecksCsrfEnforcesScopeAndProcessesMultiItemCheckout(): void
    {
        $pdo = $this->makePdo();
        $orderRepo = new PdoOrderRepository($pdo, true);
        $cartRepo = new PdoCartRepository($pdo, true);
        $cartService = new ShoppingCartService($cartRepo);

        $prod1 = $this->makePurchasable(10, 'dropship_product', 'Relógio Solar', 120.00);
        $prod2 = $this->makePurchasable(11, 'dropship_product', 'Pulseira Aço', 50.00);
        $course = $this->makePurchasable(99, 'course', 'Curso PHP', 197.00);

        $resolver = $this->createMock(PurchasableItemResolverInterface::class);
        $resolver->method('resolve')->willReturnCallback(
            static fn (string $type, int $id): ?PurchasableItemInterface => match ([$type, $id]) {
                ['dropship_product', 10] => $prod1,
                ['dropship_product', 11] => $prod2,
                ['course', 99]           => $course,
                default                  => null,
            }
        );

        $gateway = $this->createMock(PaymentGatewayInterface::class);
        $gateway->method('getId')->willReturn('mercadopago');
        $gateway->method('isConfigured')->willReturn(true);
        $gateway->method('processPayment')->willReturn(PaymentResult::approved(
            orderRef: 'ORD_MULTI',
            paymentMethod: 'credit_card',
            transactionId: 'TX_MULTI_999'
        ));
        $registry = $this->createMock(PaymentGatewayRegistryInterface::class);
        $registry->method('get')->with('mercadopago')->willReturn($gateway);

        $dispatchedPayload = null;
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects($this->once())
            ->method('dispatch')
            ->with('payment.approved', $this->callback(static function (array $payload) use (&$dispatchedPayload): bool {
                $dispatchedPayload = $payload;
                return true;
            }));

        $controller = new CartController(
            session: $this->makeSession(),
            cartService: $cartService,
            validator: new CartCheckoutValidator($resolver),
            itemResolver: $resolver,
            orderRepo: $orderRepo,
            gatewayRegistry: $registry,
            approvalCoordinator: new PaymentApprovalCoordinator($orderRepo, $dispatcher)
        );

        // 1. CSRF inválido bloqueado com 403
        $badCsrf = $controller->addItem(new Request([], ['csrf_token' => 'wrong', 'item_type' => 'dropship_product', 'item_id' => 10]));
        $this->assertSame(403, $badCsrf->getStatusCode());

        // 2. Adiciona 2 itens dropship no mesmo carrinho
        $r1 = $controller->addItem(new Request([], ['csrf_token' => 'csrf_cart_ok', 'item_type' => 'dropship_product', 'item_id' => 10, 'sku' => 'PRETO', 'quantity' => 1]));
        $this->assertSame(200, $r1->getStatusCode());
        $r2 = $controller->addItem(new Request([], ['csrf_token' => 'csrf_cart_ok', 'item_type' => 'dropship_product', 'item_id' => 11, 'sku' => 'PRATA', 'quantity' => 2]));
        $this->assertSame(200, $r2->getStatusCode());
        $b2 = json_decode((string)$r2->getContent(), true);
        $this->assertSame(220.0, (float)$b2['cart']['subtotal']);

        // 3. Tentar adicionar curso no carrinho dropship retorna 409 scope_conflict
        $conflict = $controller->addItem(new Request([], ['csrf_token' => 'csrf_cart_ok', 'item_type' => 'course', 'item_id' => 99, 'quantity' => 1]));
        $this->assertSame(409, $conflict->getStatusCode());
        $conflictBody = json_decode((string)$conflict->getContent(), true);
        $this->assertSame('scope_conflict', $conflictBody['code']);

        // 4. Checkout multi-item cria 1 pedido + 2 linhas, converte carrinho e despacha payment.approved v2
        $checkoutRes = $controller->processCartCheckout(new Request([], [
            'csrf_token'            => 'csrf_cart_ok',
            'gateway'               => 'mercadopago',
            'payment_method'        => 'credit_card',
            'customer_name'         => 'Ana Paula',
            'customer_email'        => 'ana@teste.com',
            'customer_cpf'          => '12345678901',
            'customer_phone'        => '11999998888',
            'shipping_zip'          => '01310100',
            'shipping_street'       => 'Av Paulista',
            'shipping_number'       => '1000',
            'shipping_neighborhood' => 'Bela Vista',
            'shipping_city'         => 'São Paulo',
            'shipping_state'        => 'SP',
        ]));

        $this->assertSame(200, $checkoutRes->getStatusCode());
        $checkoutData = json_decode((string)$checkoutRes->getContent(), true);
        $this->assertTrue($checkoutData['success']);
        $this->assertSame('approved', $checkoutData['status']);

        $order = $orderRepo->findByOrderRef((string)$checkoutData['order_ref']);
        $this->assertNotNull($order);
        $this->assertSame('paid', $order['status']);
        $this->assertSame('done', $order['fulfillment_status']);
        $this->assertSame(220.0, (float)$order['total']);

        $lines = $orderRepo->findOrderItems((int)$order['id']);
        $this->assertCount(2, $lines);
        $this->assertSame('PRETO', $lines[0]['sku']);
        $this->assertSame('PRATA', $lines[1]['sku']);

        $this->assertNotNull($dispatchedPayload);
        $this->assertSame(2, $dispatchedPayload['payload_version']);
        $this->assertCount(2, $dispatchedPayload['items']);
    }

    public function testCartCheckoutReturnsRealPixFieldsRecordsOwnershipAndBlocksWebhookOnlyGateways(): void
    {
        $pdo = $this->makePdo();
        $orderRepo = new PdoOrderRepository($pdo, true);
        $cartRepo = new PdoCartRepository($pdo, true);
        $cartService = new ShoppingCartService($cartRepo);

        $store = ['customer_id' => 77, 'user_name' => 'Bruno', 'user_email' => 'bruno@teste.com'];
        $session = $this->createMock(SessionManagerInterface::class);
        $session->method('getCsrfToken')->willReturn('csrf_pix_1');
        $session->method('get')->willReturnCallback(static function (string $k, mixed $d = null) use (&$store): mixed {
            return $store[$k] ?? $d;
        });
        $session->method('set')->willReturnCallback(static function (string $k, mixed $v) use (&$store): void {
            $store[$k] = $v;
        });

        $prod = $this->makePurchasable(33, 'dropship_product', 'Carregador 65W', 110.00);
        $resolver = $this->createMock(PurchasableItemResolverInterface::class);
        $resolver->method('resolve')->willReturn($prod);

        $pixGateway = $this->createMock(PaymentGatewayInterface::class);
        $pixGateway->method('getId')->willReturn('mercadopago');
        $pixGateway->method('isConfigured')->willReturn(true);
        $pixGateway->method('processPayment')->willReturn(PaymentResult::pendingPix(
            orderRef: 'ORD_PIX_CART',
            pixCopiaECola: '00020126580014br.gov.bcb.pix...',
            pixQrCode: 'BASE64_QR_IMG',
            transactionId: 'MP_PIX_555'
        ));

        $registry = $this->createMock(PaymentGatewayRegistryInterface::class);
        $registry->method('get')->with('mercadopago')->willReturn($pixGateway);

        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $controller = new CartController(
            session: $session,
            cartService: $cartService,
            validator: new CartCheckoutValidator($resolver),
            itemResolver: $resolver,
            orderRepo: $orderRepo,
            gatewayRegistry: $registry,
            approvalCoordinator: new PaymentApprovalCoordinator($orderRepo, $dispatcher)
        );

        $controller->addItem(new Request([], ['csrf_token' => 'csrf_pix_1', 'item_type' => 'dropship_product', 'item_id' => 33, 'quantity' => 1]));

        // Gateway webhook-only (hotmart) bloqueado com 422
        $blocked = $controller->processCartCheckout(new Request([], [
            'csrf_token'     => 'csrf_pix_1',
            'gateway'        => 'hotmart',
            'customer_email' => 'bruno@teste.com',
        ]));
        $this->assertSame(422, $blocked->getStatusCode());

        // PIX retorna pix_qr_code e pix_copia_e_cola reais e registra posse na sessão
        $pixRes = $controller->processCartCheckout(new Request([], [
            'csrf_token'            => 'csrf_pix_1',
            'gateway'               => 'mercadopago',
            'payment_method'        => 'pix',
            'customer_name'         => 'Bruno',
            'customer_email'        => 'bruno@teste.com',
            'customer_cpf'          => '12345678901',
            'customer_phone'        => '11999997777',
            'shipping_zip'          => '01310100',
            'shipping_street'       => 'Av Paulista',
            'shipping_number'       => '500',
            'shipping_neighborhood' => 'Bela Vista',
            'shipping_city'         => 'São Paulo',
            'shipping_state'        => 'SP',
        ]));
        $this->assertSame(200, $pixRes->getStatusCode());
        $body = json_decode((string)$pixRes->getContent(), true);
        $this->assertSame('BASE64_QR_IMG', $body['pix_qr_code']);
        $this->assertSame('00020126580014br.gov.bcb.pix...', $body['pix_copia_e_cola']);
        $this->assertContains($body['order_ref'], $store['checkout_owned_order_refs'] ?? []);

        $savedOrder = $orderRepo->findByOrderRef((string)$body['order_ref']);
        $this->assertSame(77, (int)$savedOrder['user_id']);

        // Verifica persistência do PIX no banco (metadata_json) para sobreviver a F5 / troca de dispositivo
        $savedMeta = json_decode((string)($savedOrder['metadata_json'] ?? ''), true);
        $this->assertIsArray($savedMeta);
        $this->assertSame('BASE64_QR_IMG', $savedMeta['pending_payment']['pix_qr_code'] ?? null);
        $this->assertSame('00020126580014br.gov.bcb.pix...', $savedMeta['pending_payment']['pix_copia_e_cola'] ?? null);

        // Verifica que showCartCheckout retorna ViewResponse com botões visuais (sem combobox <select>)
        $controller->addItem(new Request([], ['csrf_token' => 'csrf_pix_1', 'item_type' => 'dropship_product', 'item_id' => 33, 'quantity' => 1]));
        $registry->method('getAll')->willReturn([$pixGateway]);
        $checkoutPage = $controller->showCartCheckout(new Request([], []));
        $this->assertInstanceOf(\DomainSystem\Core\Http\Responses\ViewResponse::class, $checkoutPage);
        $html = (string)$checkoutPage->getContent();
        $this->assertStringContainsString('ds-pay-btn', $html);
        $this->assertStringContainsString('PIX Brasil', $html);
        $this->assertStringNotContainsString('<select', $html);
    }

    public function testMerchantAlertEmailListsAllItemsOfMultiItemCart(): void
    {
        $sentBodies = [];
        $settings = $this->createMock(\DomainSystem\Plugins\commerce\Contracts\CommerceSettingsInterface::class);
        $settings->method('get')->willReturnCallback(static fn (string $k, mixed $d = null): mixed => match ($k) {
            'merchant_alert_enabled'     => true,
            'merchant_alert_emails'      => 'dono@loja.test',
            'merchant_alert_on_approved' => true,
            default                      => $d,
        });

        $alertService = new \DomainSystem\Plugins\commerce\Services\MerchantEmailAlertService(
            settings: $settings,
            smtpTransport: static function (string $to, string $subject, string $html) use (&$sentBodies): void {
                $sentBodies[] = $html;
            }
        );

        $sentCount = $alertService->notifyPaymentApproved([
            'payload_version' => 2,
            'order_ref'       => 'ORD_ALERT_MULTI_1',
            'item_type'       => 'dropship_product',
            'item_id'         => 10,
            'total'           => 270.00,
            'customer_name'   => 'Paula',
            'customer_email'  => 'paula@teste.com',
            'gateway'         => 'mercadopago',
            'payment_method'  => 'pix',
            'items'           => [
                ['item_id' => 10, 'title' => 'Relógio Solar', 'sku' => 'PRETO', 'quantity' => 1, 'unit_price' => 170.00, 'subtotal' => 170.00],
                ['item_id' => 11, 'title' => 'Pulseira Aço', 'sku' => 'PRATA', 'quantity' => 2, 'unit_price' => 50.00, 'subtotal' => 100.00],
            ],
        ]);

        $this->assertSame(1, $sentCount);
        $this->assertCount(1, $sentBodies);
        $this->assertStringContainsString('Relógio Solar', $sentBodies[0]);
        $this->assertStringContainsString('Pulseira Aço', $sentBodies[0]);
        $this->assertStringContainsString('PRETO', $sentBodies[0]);
        $this->assertStringContainsString('PRATA', $sentBodies[0]);
    }

    public function testCartCheckoutRequiresLoginAndCartApiGroupsItemsBySeller(): void
    {
        $pdo = $this->makePdo();
        $orderRepo = new PdoOrderRepository($pdo, true);
        $cartRepo = new PdoCartRepository($pdo, true);
        $cartService = new ShoppingCartService($cartRepo);

        // Sessão anônima (não logada)
        $store = [];
        $session = $this->createMock(SessionManagerInterface::class);
        $session->method('getCsrfToken')->willReturn('csrf_guest_1');
        $session->method('get')->willReturnCallback(static function (string $k, mixed $d = null) use (&$store): mixed {
            return $store[$k] ?? $d;
        });
        $session->method('set')->willReturnCallback(static function (string $k, mixed $v) use (&$store): void {
            $store[$k] = $v;
        });

        $itemA = $this->createMockForIntersectionOfInterfaces([
            PurchasableItemInterface::class,
            \DomainSystem\Plugins\commerce\Contracts\SellerAwarePurchasableInterface::class,
        ]);
        $itemA->method('getId')->willReturn(10);
        $itemA->method('getItemType')->willReturn('dropship_product');
        $itemA->method('getTitle')->willReturn('Item Loja Alpha');
        $itemA->method('getPrice')->willReturn(100.00);
        $itemA->method('isAvailable')->willReturn(true);
        $itemA->method('getThumbnailUrl')->willReturn('');
        $itemA->method('getSellerInfo')->willReturn(['store_name' => 'Loja Alpha', 'ship_from' => 'BR']);

        $itemB = $this->createMockForIntersectionOfInterfaces([
            PurchasableItemInterface::class,
            \DomainSystem\Plugins\commerce\Contracts\SellerAwarePurchasableInterface::class,
        ]);
        $itemB->method('getId')->willReturn(20);
        $itemB->method('getItemType')->willReturn('dropship_product');
        $itemB->method('getTitle')->willReturn('Item Loja Beta');
        $itemB->method('getPrice')->willReturn(75.00);
        $itemB->method('isAvailable')->willReturn(true);
        $itemB->method('getThumbnailUrl')->willReturn('');
        $itemB->method('getSellerInfo')->willReturn(['store_name' => 'Loja Beta', 'ship_from' => 'CN']);

        $resolver = $this->createMock(PurchasableItemResolverInterface::class);
        $resolver->method('resolve')->willReturnCallback(static fn (string $t, int $id) => match ($id) {
            10 => $itemA,
            20 => $itemB,
            default => null,
        });

        $registry = $this->createMock(PaymentGatewayRegistryInterface::class);
        $dispatcher = $this->createMock(EventDispatcherInterface::class);

        $controller = new CartController(
            session: $session,
            cartService: $cartService,
            validator: new CartCheckoutValidator($resolver),
            itemResolver: $resolver,
            orderRepo: $orderRepo,
            gatewayRegistry: $registry,
            approvalCoordinator: new PaymentApprovalCoordinator($orderRepo, $dispatcher)
        );

        $controller->addItem(new Request([], ['csrf_token' => 'csrf_guest_1', 'item_type' => 'dropship_product', 'item_id' => 10, 'quantity' => 2]));
        $controller->addItem(new Request([], ['csrf_token' => 'csrf_guest_1', 'item_type' => 'dropship_product', 'item_id' => 20, 'quantity' => 1]));

        // 1. API do carrinho retorna soma agrupada por vendedor
        $apiRes = $controller->getCartJson(new Request([], []));
        $apiData = json_decode((string)$apiRes->getContent(), true);
        $this->assertFalse($apiData['logged_in']);
        $this->assertCount(2, $apiData['seller_groups']);
        $this->assertSame('Loja Alpha', $apiData['seller_groups'][0]['seller_name']);
        $this->assertSame(200.0, (float)$apiData['seller_groups'][0]['seller_total']);
        $this->assertSame('Loja Beta', $apiData['seller_groups'][1]['seller_name']);
        $this->assertSame(75.0, (float)$apiData['seller_groups'][1]['seller_total']);

        // 1.1 GET /carrinho renderiza HTML 200 sem erro de Response
        $cartPage = $controller->showCart(new Request([], []));
        $this->assertSame(200, $cartPage->getStatusCode());
        $this->assertStringContainsString('Meu Carrinho', (string)$cartPage->getContent());

        // 2. GET /checkout/carrinho sem login redireciona para /entrar?redirect=...
        $showRes = $controller->showCartCheckout(new Request([], []));
        $this->assertSame(302, $showRes->getStatusCode());
        $this->assertStringContainsString('/entrar?redirect=', (string)$showRes->getHeader('Location'));

        // 3. POST /checkout/carrinho/process sem login retorna 401 requires_login
        $procRes = $controller->processCartCheckout(new Request([], ['csrf_token' => 'csrf_guest_1']));
        $this->assertSame(401, $procRes->getStatusCode());
        $procData = json_decode((string)$procRes->getContent(), true);
        $this->assertTrue($procData['requires_login']);
    }
}
