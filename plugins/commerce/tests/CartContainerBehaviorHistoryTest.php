<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\tests;

use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Plugins\commerce\Repositories\PdoCartEventRepository;
use DomainSystem\Plugins\commerce\Repositories\PdoCartRepository;
use DomainSystem\Plugins\commerce\Services\AbstractCartContainer;
use DomainSystem\Plugins\commerce\Services\ShoppingCartService;
use PDO;
use PHPUnit\Framework\TestCase;

final class CartContainerBehaviorHistoryTest extends TestCase
{
    public function testAbstractCartContainerRecordsFullBehavioralTimelineAndDispatchesHook(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $cartRepo = new PdoCartRepository($pdo, true);
        $eventRepo = new PdoCartEventRepository($pdo, true);

        $dispatched = [];
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(
            static function (string $event, mixed $payload) use (&$dispatched): void {
                $dispatched[] = ['event' => $event, 'payload' => $payload];
            }
        );

        $service = new ShoppingCartService($cartRepo, $eventRepo, $dispatcher);
        $this->assertInstanceOf(AbstractCartContainer::class, $service);

        // 1. Cliente autenticado cria carrinho e executa ciclo completo
        $cart = $service->getOrCreateCart(userId: 55, sessionKey: 'sess_mkt_1', storeScope: 'dropship_product');
        $cartId = (string)$cart['id'];

        $service->addItem($cartId, 'dropship_product', 101, 'PRETO', 1, [
            'title'      => 'Fone Bluetooth Pro',
            'unit_price' => 149.90,
        ]);
        $service->addItem($cartId, 'dropship_product', 102, 'AZUL', 1, [
            'title'      => 'Smartwatch Ultra',
            'unit_price' => 299.00,
        ]);
        $service->updateQuantity($cartId, 'dropship_product', 101, 'PRETO', 2);
        $service->cancelItem($cartId, 'dropship_product', 102, 'AZUL', 'troquei_de_ideia');
        $service->markConverted($cartId);

        // 2. Histórico do carrinho registra todas as 5 transições em ordem reversa (mais recente primeiro)
        $history = $service->getHistory($cartId, 20);
        $this->assertCount(5, $history);
        $types = array_column($history, 'event_type');
        $this->assertSame([
            AbstractCartContainer::EVENT_CART_CONVERTED,
            AbstractCartContainer::EVENT_ITEM_CANCELLED,
            AbstractCartContainer::EVENT_ITEM_QUANTITY_UPDATED,
            AbstractCartContainer::EVENT_ITEM_ADDED,
            AbstractCartContainer::EVENT_ITEM_ADDED,
        ], $types);

        // Verifica motivo do cancelamento preservado no metadata
        $cancelledEvent = $history[1];
        $this->assertSame('Smartwatch Ultra', $cancelledEvent['title']);
        $this->assertSame('troquei_de_ideia', $cancelledEvent['metadata']['reason'] ?? null);

        // 3. Histórico consolidado do usuário (base para E-mail Marketing / CRM)
        $userHistory = $service->getUserHistory(55, 50);
        $this->assertCount(5, $userHistory);

        // 4. Hook `commerce.cart.activity` disparado 5 vezes para plugins futuros
        $this->assertCount(5, $dispatched);
        foreach ($dispatched as $d) {
            $this->assertSame('commerce.cart.activity', $d['event']);
            $this->assertSame(55, $d['payload']['user_id']);
        }
    }
}
