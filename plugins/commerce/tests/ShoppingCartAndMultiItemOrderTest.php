<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\tests;

use DomainException;
use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Plugins\commerce\Contracts\PurchasableItemInterface;
use DomainSystem\Plugins\commerce\Contracts\PurchasableItemResolverInterface;
use DomainSystem\Plugins\commerce\Contracts\StockAvailabilityGuardInterface;
use DomainSystem\Plugins\commerce\Repositories\PdoCartRepository;
use DomainSystem\Plugins\commerce\Repositories\PdoOrderRepository;
use DomainSystem\Plugins\commerce\Services\CartCheckoutValidator;
use DomainSystem\Plugins\commerce\Services\OrderApprovalPayloadBuilder;
use DomainSystem\Plugins\commerce\Services\PaymentApprovalCoordinator;
use DomainSystem\Plugins\commerce\Services\ShoppingCartService;
use PDO;
use PHPUnit\Framework\TestCase;

final class ShoppingCartAndMultiItemOrderTest extends TestCase
{
    private function makePdo(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    }

    public function testCartSynchronousLifecycleAndSingleScopeRule(): void
    {
        $pdo = $this->makePdo();
        $cartRepo = new PdoCartRepository($pdo, true);
        $cartService = new ShoppingCartService($cartRepo);

        $cart = $cartService->getOrCreateCart(null, 'sess_abc_1', 'dropship_product');
        $cartId = (string)$cart['id'];

        // Adiciona item 1 (qtd 2) e soma +1 no mesmo SKU
        $cartService->addItem($cartId, 'dropship_product', 10, 'PRETO-M', 2, [
            'title'       => 'Jaqueta Impermeável',
            'unit_price'  => 150.00,
            'store_scope' => 'dropship_product',
        ]);
        $updated = $cartService->addItem($cartId, 'dropship_product', 10, 'PRETO-M', 1, [
            'title'       => 'Jaqueta Impermeável',
            'unit_price'  => 150.00,
            'store_scope' => 'dropship_product',
        ]);

        $this->assertSame(1, $updated['items_count']);
        $this->assertSame(3, $updated['total_quantity']);
        $this->assertSame(450.00, $updated['subtotal']);

        // Adiciona item 2 no mesmo escopo (estilo iFood: mesma loja aceita múltiplos itens)
        $withTwo = $cartService->addItem($cartId, 'dropship_product', 11, 'AZUL-G', 1, [
            'title'       => 'Mochila Tática',
            'unit_price'  => 99.90,
            'store_scope' => 'dropship_product',
        ]);
        $this->assertSame(2, $withTwo['items_count']);
        $this->assertSame(4, $withTwo['total_quantity']);
        $this->assertSame(549.90, $withTwo['subtotal']);

        // Tentar misturar curso com dropship no mesmo carrinho ativo deve lançar DomainException
        $this->expectException(DomainException::class);
        $cartService->addItem($cartId, 'course', 5, '', 1, [
            'title'       => 'Curso PHP',
            'unit_price'  => 197.00,
            'store_scope' => 'course',
        ]);
    }

    public function testMergeGuestCartIntoUserSumsQuantitiesAndBlocksHijacking(): void
    {
        $pdo = $this->makePdo();
        $cartRepo = new PdoCartRepository($pdo, true);
        $cartService = new ShoppingCartService($cartRepo);

        // Carrinho existente do usuário 42
        $userCart = $cartService->getOrCreateCart(42, null, 'dropship_product');
        $cartService->addItem((string)$userCart['id'], 'dropship_product', 10, 'SKU-A', 1, [
            'title'       => 'Produto A',
            'unit_price'  => 50.00,
            'store_scope' => 'dropship_product',
        ]);

        // Carrinho anônimo com o mesmo SKU-A (+2) e um novo SKU-B (+1)
        $guestCart = $cartService->getOrCreateCart(null, 'guest_sess_9', 'dropship_product');
        $cartService->addItem((string)$guestCart['id'], 'dropship_product', 10, 'SKU-A', 2, [
            'title'       => 'Produto A',
            'unit_price'  => 50.00,
            'store_scope' => 'dropship_product',
        ]);
        $cartService->addItem((string)$guestCart['id'], 'dropship_product', 20, 'SKU-B', 1, [
            'title'       => 'Produto B',
            'unit_price'  => 80.00,
            'store_scope' => 'dropship_product',
        ]);

        $merged = $cartService->mergeGuestCartIntoUser((string)$guestCart['id'], 42);
        $this->assertNotNull($merged);
        $this->assertSame((string)$userCart['id'], $merged['id']);
        $this->assertSame(2, $merged['items_count']);
        $this->assertSame(4, $merged['total_quantity']);
        $this->assertSame(230.00, $merged['subtotal']);

        $oldGuest = $cartRepo->findCartById((string)$guestCart['id']);
        $this->assertSame('abandoned', $oldGuest['status']);

        // Outro usuário (99) não pode sequestrar o carrinho do usuário 42
        $this->expectException(DomainException::class);
        $cartService->mergeGuestCartIntoUser((string)$userCart['id'], 99);
    }

    public function testCartCheckoutValidatorDetectsPriceDriftAndOutOfStock(): void
    {
        $pdo = $this->makePdo();
        $cartRepo = new PdoCartRepository($pdo, true);
        $cartService = new ShoppingCartService($cartRepo);

        $cart = $cartService->getOrCreateCart(7, null, 'dropship_product');
        $cart = $cartService->addItem((string)$cart['id'], 'dropship_product', 100, 'SKU-1', 2, [
            'title'       => 'Smartwatch',
            'unit_price'  => 150.00, // Preço exibido no carrinho
            'store_scope' => 'dropship_product',
        ]);

        $resolvedItem = $this->createMock(PurchasableItemInterface::class);
        $resolvedItem->method('getId')->willReturn(100);
        $resolvedItem->method('getItemType')->willReturn('dropship_product');
        $resolvedItem->method('getTitle')->willReturn('Smartwatch');
        $resolvedItem->method('getPrice')->willReturn(170.00); // Preço subiu no catálogo
        $resolvedItem->method('isAvailable')->willReturn(true);

        $resolver = $this->createMock(PurchasableItemResolverInterface::class);
        $resolver->method('resolve')->with('dropship_product', 100)->willReturn($resolvedItem);

        $stockGuard = $this->createMock(StockAvailabilityGuardInterface::class);
        $stockGuard->method('supports')->with('dropship_product')->willReturn(true);
        $stockGuard->method('checkAvailability')->with(100, 'SKU-1', 2)->willReturn([
            'available'        => false,
            'available_stock'  => 1,
            'message'          => 'Apenas 1 unidade disponível.',
            'similar_products' => [['id' => 101, 'title' => 'Smartwatch Lite']],
        ]);

        $validator = new CartCheckoutValidator($resolver, [$stockGuard]);
        $result = $validator->validate($cart);

        $this->assertFalse($result['valid']);
        $this->assertCount(2, $result['divergences']);
        $this->assertSame('price_changed', $result['divergences'][0]['code']);
        $this->assertSame(150.00, $result['divergences'][0]['quoted_price']);
        $this->assertSame(170.00, $result['divergences'][0]['live_price']);
        $this->assertSame('out_of_stock', $result['divergences'][1]['code']);
        $this->assertSame(340.00, $result['subtotal']);
    }

    public function testMultiItemOrderPersistsLinesAndDispatchesPaymentApprovedV2(): void
    {
        $pdo = $this->makePdo();
        $migration = require dirname(__DIR__) . '/migrations/2026_12_07_000002_create_commerce_order_items_and_carts.php';
        $orderRepo = new PdoOrderRepository($pdo, true);
        $migration['up']($pdo);

        $orderId = $orderRepo->createOrder([
            'user_id'        => 15,
            'item_type'      => 'dropship_product',
            'item_id'        => 10,
            'total'          => 349.90,
            'status'         => 'pending',
            'gateway'        => 'mercadopago',
            'payment_method' => 'pix',
            'order_ref'      => 'ORD_CART_MULTI_01',
            'items'          => [
                [
                    'item_type'  => 'dropship_product',
                    'item_id'    => 10,
                    'sku'        => 'PRETO-M',
                    'title'      => 'Jaqueta',
                    'quantity'   => 1,
                    'unit_price' => 250.00,
                ],
                [
                    'item_type'  => 'dropship_product',
                    'item_id'    => 11,
                    'sku'        => 'AZUL-G',
                    'title'      => 'Mochila',
                    'quantity'   => 1,
                    'unit_price' => 99.90,
                ],
            ],
        ]);

        $savedLines = $orderRepo->findOrderItems($orderId);
        $this->assertCount(2, $savedLines);
        $this->assertSame(1, $savedLines[0]['line_no']);
        $this->assertSame(2, $savedLines[1]['line_no']);
        $this->assertSame('AZUL-G', $savedLines[1]['sku']);

        $capturedPayload = null;
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects($this->once())
            ->method('dispatch')
            ->with('payment.approved', $this->callback(static function (array $payload) use (&$capturedPayload): bool {
                $capturedPayload = $payload;
                return true;
            }));

        $coordinator = new PaymentApprovalCoordinator($orderRepo, $dispatcher);
        $res = $coordinator->approve($orderRepo->findById($orderId), 'TX_CART_01');

        $this->assertSame('approved', $res['outcome']);
        $this->assertNotNull($capturedPayload);
        $this->assertSame(2, $capturedPayload['payload_version']);
        $this->assertCount(2, $capturedPayload['items']);
        $this->assertSame('PRETO-M', $capturedPayload['items'][0]['sku']);
        $this->assertSame('AZUL-G', $capturedPayload['items'][1]['sku']);

        // Compatibilidade v1 -> v2: pedido legado de item único gera `items` com 1 linha
        $legacyPayload = OrderApprovalPayloadBuilder::fromOrder([
            'user_id'   => 9,
            'item_type' => 'course',
            'item_id'   => 3,
            'order_ref' => 'ORD_SINGLE_LEGACY',
            'total'     => 197.00,
        ]);
        $this->assertSame(2, $legacyPayload['payload_version']);
        $this->assertCount(1, $legacyPayload['items']);
        $this->assertSame(3, $legacyPayload['items'][0]['item_id']);
    }

    public function testPurgeExpiredCartsMarksAbandonedAndDeletesItems(): void
    {
        $pdo = $this->makePdo();
        $cartRepo = new PdoCartRepository($pdo, true);
        $cartService = new ShoppingCartService($cartRepo);

        $expiredId = $cartRepo->createCart([
            'session_key' => 'old_sess',
            'store_scope' => 'dropship_product',
            'expires_at'  => '2020-01-01 00:00:00',
        ]);
        $cartService->addItem($expiredId, 'dropship_product', 1, 'SKU', 1, [
            'title'       => 'Item Expirado',
            'unit_price'  => 10.00,
            'store_scope' => 'dropship_product',
        ]);

        $purged = $cartRepo->purgeExpiredCarts('2026-12-06 23:00:00');
        $this->assertSame(1, $purged);
        $this->assertSame('abandoned', $cartRepo->findCartById($expiredId)['status']);
        $this->assertSame([], $cartRepo->getItems($expiredId));
    }
}
